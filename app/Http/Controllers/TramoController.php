<?php

namespace App\Http\Controllers;

use App\Models\Tramo;
use App\Models\ContratoCamion;
use App\Models\Empresa;
use App\Models\Contrato;
use App\Models\PagoProveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use RealRashid\SweetAlert\Facades\Alert;

class TramoController extends Controller
{
    use \App\Http\Controllers\Concerns\PrevenirRegistroDoble;
    use \App\Http\Controllers\Concerns\SirveArchivoAdjunto;

    public function __construct()
    {
        $this->middleware('auth');
    }

    // Registrar llegada de un tramo y decidir qué pasa
    public function registrarLlegada(Request $request, $uuid)
    {
        $tramo = Tramo::where('uuid', $uuid)->firstOrFail();

        $desdeSegimiento = $request->input('origen') === 'seguimiento';
        $rutaRetorno = $desdeSegimiento
            ? redirect()->route('seguimiento.index')
            : redirect()->route('contratos.camiones', $tramo->contratoCamion->contrato->uuid);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'peso_llegada'            => 'required|numeric|min:0.001',
            'fecha_llegada'           => 'required|date|after_or_equal:' . $tramo->fecha_salida->format('Y-m-d'),
            'accion'                  => 'required|in:entregado,frontera,transbordo,div_carga',
            'tipo_chatarra'           => 'required_if:accion,entregado,div_carga|nullable|in:Chatarra,Fundido',
            'cliente_id'              => 'required_if:accion,entregado,div_carga|nullable|exists:clientes,id',
            'empresa_facturadora_id'  => 'required_if:accion,entregado,div_carga|nullable|exists:empresas,id',
            'precio_por_tonelada'     => 'nullable|numeric|min:0',
            'moneda_venta'            => 'nullable|in:BOB,USD,EUR,BRL,ARS,PEN,CLP,PYG,COP',
            'descuento_porcentaje'    => 'nullable|numeric|min:0|max:60',
            'observaciones_llegada'   => 'nullable|string|max:500',
            'tn_parcial'              => 'required_if:accion,div_carga|nullable|numeric|min:0.001',
            'destino_nuevo_tramo'     => 'required_if:accion,div_carga|nullable|string|max:150',
            'camion_nuevo_id'         => 'nullable|exists:camiones,id',
            'conductor_nuevo_id'      => 'nullable|exists:operadores_transporte,id',
            'fecha_salida_nuevo_tramo'=> 'nullable|date',
            'tipo_tramo_nuevo'        => 'nullable|in:Internacional,Nacional',
            'documento_entrega'       => 'nullable|file|mimes:pdf,png,jpg,jpeg|max:20480',
            'numero_boleta'           => ['nullable', 'regex:/^[A-Za-z0-9_.\/#-]{5,20}$/'],
            'lote_entrega_id'         => 'required|exists:lotes_entrega,id',
        ], [
            'peso_llegada.required'               => 'Debe ingresar el peso que llegó al destino.',
            'peso_llegada.min'                    => 'El peso debe ser mayor a 0.',
            'fecha_llegada.required'              => 'Debe ingresar la fecha en que llegó la carga.',
            'fecha_llegada.after_or_equal'        => 'La fecha de llegada no puede ser anterior a la fecha de salida (' . $tramo->fecha_salida->format('d/m/Y') . ').',
            'accion.required'                     => 'Debe indicar qué ocurrió cuando llegó la carga.',
            'tipo_chatarra.required_if'           => 'Debe indicar si la carga entregada es chatarra o fundido.',
            'cliente_id.required_if'              => 'Debe seleccionar el cliente al que se entregó la carga.',
            'empresa_facturadora_id.required_if'  => 'Debe seleccionar la empresa que facturará esta entrega.',
            'tn_parcial.required_if'              => 'Debe indicar las toneladas entregadas al primer cliente.',
            'tn_parcial.min'                      => 'Las toneladas entregadas deben ser mayores a 0.',
            'destino_nuevo_tramo.required_if'     => 'Debe indicar el destino del nuevo tramo.',
            'descuento_porcentaje.min'            => 'El descuento no puede ser negativo.',
            'descuento_porcentaje.max'            => 'El descuento no puede superar el 60%.',
            'lote_entrega_id.required'            => 'Debe seleccionar el lote de entrega semanal.',
            'lote_entrega_id.exists'              => 'El lote de entrega seleccionado no es válido.',
            'numero_boleta.regex'                 => 'El número de boleta debe tener entre 5 y 20 caracteres (letras, números y - _ . / #).',
        ]);

        if ($validator->fails()) {
            return $rutaRetorno
                ->withErrors($validator, 'llegada')
                ->withInput()
                ->with('abrirModalLlegada', $uuid);
        }

        $esDivision = $request->accion === 'div_carga';

        $nuevoEstado = match($request->accion) {
            'entregado'  => 'Entregado',
            'div_carga'  => 'Div. Carga',
            'frontera'   => 'Transbordando',
            'transbordo' => 'Transbordando',
        };

        $contratoUuidLlegada = $tramo->contratoCamion->contrato->uuid;
        $desdeSegimiento = $request->input('origen') === 'seguimiento';

        $rutaDocumento = null;
        if ($request->hasFile('documento_entrega')) {
            if ($tramo->documento_entrega) {
                Storage::disk('public')->delete($tramo->documento_entrega);
            }
            $rutaDocumento = $request->file('documento_entrega')->store('documentos-entrega', 'public');
        }

        // Validar división de carga
        if ($esDivision) {
            $tnParcial   = (float) $request->tn_parcial;
            $pesoLlegada = (float) $request->peso_llegada;
            if ($tnParcial <= 0 || $tnParcial >= $pesoLlegada) {
                Alert::error('Error', 'Las TN entregadas al cliente 1 deben ser mayor a 0 y menores al total que llegó (' . $pesoLlegada . ' t).');
                return $desdeSegimiento
                    ? redirect()->route('seguimiento.index')
                    : redirect()->route('contratos.camiones', $contratoUuidLlegada);
            }
        }

        // El padre registra el peso total que llegó y queda como Div. Carga (nodo de distribución)
        // o como Entregado/Transbordando según la acción
        $tramo->update([
            'peso_llegada'           => (float) $request->peso_llegada,
            'fecha_llegada'          => $request->fecha_llegada,
            'estado'                 => $nuevoEstado,
            'tipo_chatarra'          => in_array($request->accion, ['entregado', 'div_carga']) ? $request->tipo_chatarra : null,
            'cliente_id'             => in_array($request->accion, ['entregado', 'div_carga']) ? $request->cliente_id : null,
            'direccion_entrega'      => in_array($request->accion, ['entregado', 'div_carga']) ? ($request->direccion_entrega ?: null) : null,
            'empresa_facturadora_id' => in_array($request->accion, ['entregado', 'div_carga']) ? ($request->empresa_facturadora_id ?: null) : null,
            'precio_por_tonelada'    => $nuevoEstado === 'Entregado' ? ($request->precio_por_tonelada ?: null) : null,
            'moneda_venta'           => $nuevoEstado === 'Entregado' ? ($request->moneda_venta ?: 'BOB') : null,
            'descuento_porcentaje'   => $request->descuento_porcentaje ?: null,
            'observaciones_llegada'  => $request->observaciones_llegada,
            'documento_entrega'      => $rutaDocumento ?? $tramo->documento_entrega,
            'numero_boleta'          => $nuevoEstado === 'Entregado' ? ($request->numero_boleta ?: null) : null,
            'lote_entrega_id'        => $request->lote_entrega_id,
        ]);

        if ($nuevoEstado === 'Entregado') {
            Empresa::actualizarPrecioReferencia(
                $request->empresa_facturadora_id ?: null,
                $request->precio_por_tonelada ? (float) $request->precio_por_tonelada : null
            );
        }

        // División de carga: generar dos hijos automáticamente
        if ($esDivision) {
            $tnCliente1 = (float) $request->tn_parcial;
            $tnCliente2 = round((float) $request->peso_llegada - $tnCliente1, 3);
            $camionNuevo    = $request->camion_nuevo_id ?: $tramo->camion_id;
            $conductorNuevo = $request->conductor_nuevo_id ?: $tramo->conductor_id;
            $monedaFlete    = $tramo->contratoCamion->moneda_flete ?? 'BOB';
            $fechaSalida    = $request->fecha_salida_nuevo_tramo ?? $request->fecha_llegada;

            $cc = $tramo->contratoCamion;

            // Hijo 1 — hereda el CC del padre (incluye el flete acordado)
            Tramo::create([
                'contrato_camion_id'     => $tramo->contrato_camion_id,
                'tramo_padre_id'         => $tramo->id,
                'camion_id'              => $tramo->camion_id,
                'conductor_id'           => $tramo->conductor_id,
                'origen'                 => $tramo->origen,
                'destino'                => $tramo->destino,
                'tipo_tramo'             => $tramo->tipo_tramo,
                'peso_salida'            => $tnCliente1,
                'peso_llegada'           => $tnCliente1,
                'tipo_chatarra'          => $request->tipo_chatarra,
                'fecha_salida'           => $tramo->fecha_salida,
                'fecha_llegada'          => $request->fecha_llegada,
                'estado'                 => 'Entregado',
                'cliente_id'             => $request->cliente_id,
                'direccion_entrega'      => $request->direccion_entrega ?: null,
                'empresa_facturadora_id' => $request->empresa_facturadora_id ?: null,
                'precio_por_tonelada'    => $request->precio_por_tonelada ?: null,
                'moneda_venta'           => $request->moneda_venta ?: 'BOB',
                'descuento_porcentaje'   => $request->descuento_porcentaje ?: null,
                'observaciones_llegada'  => 'División de carga — Entrega cliente 1',
                'documento_entrega'      => $rutaDocumento,
                'lote_entrega_id'        => $request->lote_entrega_id,
                'created_by'             => auth()->id(),
                'updated_by'             => auth()->id(),
            ]);

            Empresa::actualizarPrecioReferencia(
                $request->empresa_facturadora_id ?: null,
                $request->precio_por_tonelada ? (float) $request->precio_por_tonelada : null
            );

            // Hijo 2 — nuevo CC propio con flete vacío (el usuario lo confirmará después)
            $cc2 = ContratoCamion::create([
                'contrato_id'      => $cc->contrato_id,
                'camion_id'        => $camionNuevo,
                'conductor_id'     => $conductorNuevo,
                'toneladas'        => $tnCliente2,
                'monto_acordado'   => null,
                'moneda_flete'     => $monedaFlete,
                'fecha_asignacion' => $fechaSalida,
                'estado_entrega'   => 'Pendiente',
                'activo'           => true,
                'created_by'       => auth()->id(),
                'updated_by'       => auth()->id(),
            ]);

            Tramo::create([
                'contrato_camion_id' => $cc2->id,
                'tramo_padre_id'     => $tramo->id,
                'camion_id'          => $camionNuevo,
                'conductor_id'       => $conductorNuevo,
                'origen'             => $tramo->destino,
                'destino'            => $request->destino_nuevo_tramo,
                'tipo_tramo'         => $request->tipo_tramo_nuevo ?? $tramo->tipo_tramo,
                'peso_salida'        => $tnCliente2,
                'fecha_salida'       => $fechaSalida,
                'estado'             => 'En ruta',
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]);

            // Recalcular el padre por si ambos hijos ya estuvieran entregados
            $this->recalcularEstadoPadre($tramo->id);

            // Actualizar estado_entrega del ContratoCamion padre
            // Refrescar la relación para incluir los tramos recién creados
            $cc->refresh();

            // Verificar si todos los tramos hojas están entregados (excluyendo "Div. Carga")
            $todosEntregados = $cc->tramos()
                ->whereDoesntHave('tramosHijos')
                ->where('estado', '!=', 'Div. Carga')
                ->whereNotIn('estado', ['Entregado', 'Desactivado'])
                ->doesntExist();

            if ($todosEntregados) {
                $cc->update(['estado_entrega' => 'Entregado']);
            }

            Alert::success('División de Carga', "Se generaron 2 tramos: {$tnCliente1} t entregadas al cliente 1 y {$tnCliente2} t en ruta al destino siguiente.");
            return $desdeSegimiento
                ? redirect()->route('seguimiento.index')
                : redirect()->route('contratos.camiones', $contratoUuidLlegada);
        }

        // Si fue entregado, recalcular hacia arriba
        if ($nuevoEstado === 'Entregado') {
            $this->recalcularEstadoPadre($tramo->tramo_padre_id);

            $cc = $tramo->contratoCamion;
            // Verificar si todos los tramos hojas (sin hijos) están entregados
            // Excluir tramos con "Div. Carga" porque son nodos de distribución, no entregas finales
            $todosEntregados = $cc->tramos()
                ->whereDoesntHave('tramosHijos')
                ->where('estado', '!=', 'Div. Carga')
                ->whereNotIn('estado', ['Entregado', 'Desactivado'])
                ->doesntExist();

            if ($todosEntregados) {
                $cc->update(['estado_entrega' => 'Entregado']);
            }

            Alert::success('Entregado', 'Carga entregada al cliente. Peso final: ' . $request->peso_llegada . ' t');
        } elseif ($nuevoEstado === 'Transbordando') {
            Alert::success('Transbordando', 'Llegada registrada. Agrega los camiones de transbordo.');
        }

        return $desdeSegimiento
            ? redirect()->route('seguimiento.index')
            : redirect()->route('contratos.camiones', $contratoUuidLlegada);
    }

    // Entrega masiva: varios tramos "En ruta" del mismo proveedor se marcan
    // Entregado de una sola vez, con cliente/empresa/tipo/precio/lote comunes
    // y un peso de llegada propio por tramo. Solo cubre entrega simple
    // (no Div. Carga): un tramo = un cliente.
    public function entregaMasiva(Request $request)
    {
        $desdeSegimiento = $request->input('origen') === 'seguimiento';
        $rutaRetorno = $desdeSegimiento
            ? redirect()->route('seguimiento.index')
            : redirect()->back();

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'tramos'                 => 'required|array|min:2',
            'tramos.*.uuid'          => 'required|distinct|exists:tramos,uuid',
            'tramos.*.peso_llegada'  => 'required|numeric|min:0.001',
            'fecha_llegada'          => 'required|date',
            'cliente_id'             => 'required|exists:clientes,id',
            'empresa_facturadora_id' => 'required|exists:empresas,id',
            'tipo_chatarra'          => 'required|in:Chatarra,Fundido',
            'precio_por_tonelada'    => 'nullable|numeric|min:0',
            'moneda_venta'           => 'nullable|in:BOB,USD,EUR,BRL,ARS,PEN,CLP,PYG,COP',
            'descuento_porcentaje'   => 'nullable|numeric|min:0|max:60',
            'reasignar_camion'       => 'nullable|boolean',
            'camion_nuevo_id'        => 'required_if:reasignar_camion,1|nullable|exists:camiones,id',
            'conductor_nuevo_id'     => 'required_if:reasignar_camion,1|nullable|exists:operadores_transporte,id',
        ], [
            'tramos.required'             => 'Debe seleccionar al menos dos tramos.',
            'tramos.min'                  => 'La entrega masiva requiere al menos dos tramos.',
            'tramos.*.peso_llegada.required' => 'Debe ingresar el peso de llegada de cada tramo.',
            'fecha_llegada.required'      => 'Debe ingresar la fecha de llegada.',
            'cliente_id.required'         => 'Debe seleccionar el cliente que recibe la carga.',
            'empresa_facturadora_id.required' => 'Debe seleccionar la empresa que facturará.',
            'tipo_chatarra.required'      => 'Debe indicar si es chatarra o fundido.',
            'camion_nuevo_id.required_if'    => 'Debe seleccionar el camión que recoge la carga.',
            'conductor_nuevo_id.required_if' => 'Debe seleccionar el conductor que recoge la carga.',
        ]);

        if ($validator->fails()) {
            return $rutaRetorno->withErrors($validator, 'entregaMasiva')->withInput();
        }

        $tramos = Tramo::whereIn('uuid', collect($request->tramos)->pluck('uuid'))
            ->with('contratoCamion.contrato')
            ->get();

        if ($tramos->count() !== count($request->tramos)) {
            Alert::error('Error', 'Alguno de los tramos seleccionados ya no existe.');
            return $rutaRetorno;
        }

        if ($tramos->contains(fn ($t) => $t->estado !== 'En ruta')) {
            Alert::error('Error', 'Todos los tramos seleccionados deben estar "En ruta".');
            return $rutaRetorno;
        }

        $pesosPorUuid = collect($request->tramos)->pluck('peso_llegada', 'uuid');
        $reasignar    = (bool) $request->reasignar_camion;

        // Reasignar cambia camion_id/conductor_id también en el ContratoCamion (de ahí
        // sale el flete). Si ese CC tiene otros tramos no incluidos en este lote, cambiar
        // el camión afectaría el flete de un tramo ajeno a esta operación.
        if ($reasignar) {
            $ccConOtrosTramos = $tramos->contains(function ($t) use ($tramos) {
                return $t->contratoCamion->tramos()
                    ->whereNotIn('uuid', $tramos->pluck('uuid'))
                    ->exists();
            });
            if ($ccConOtrosTramos) {
                Alert::error('Error', 'No se puede reasignar el camión: alguno de los tramos comparte su contrato de camión con otro tramo que no está en esta entrega masiva.');
                return $rutaRetorno;
            }
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($tramos, $pesosPorUuid, $reasignar, $request) {
            foreach ($tramos as $tramo) {
                // El lote de entrega es por proveedor: al no exigir un único proveedor
                // en el lote masivo, cada tramo toma el último lote de SU proveedor
                // (o se crea el de la semana actual). Se puede corregir después
                // desde la pestaña Entregados.
                $proveedorId = $tramo->contratoCamion->contrato->proveedor_id;
                $lote = \App\Models\LoteEntrega::where('proveedor_id', $proveedorId)
                    ->orderByDesc('anio')->orderByDesc('numero_semana')
                    ->first() ?? \App\Models\LoteEntrega::obtenerOCrearSemanaActual($proveedorId);

                $tramo->update([
                    'peso_llegada'           => (float) $pesosPorUuid[$tramo->uuid],
                    'fecha_llegada'          => $request->fecha_llegada,
                    'estado'                 => 'Entregado',
                    'tipo_chatarra'          => $request->tipo_chatarra,
                    'cliente_id'             => $request->cliente_id,
                    'direccion_entrega'      => $request->direccion_entrega ?: null,
                    'empresa_facturadora_id' => $request->empresa_facturadora_id,
                    'precio_por_tonelada'    => $request->precio_por_tonelada ?: null,
                    'moneda_venta'           => $request->moneda_venta ?: 'BOB',
                    'descuento_porcentaje'   => $request->descuento_porcentaje ?: null,
                    'lote_entrega_id'        => $lote->id,
                    'camion_id'              => $reasignar ? $request->camion_nuevo_id : $tramo->camion_id,
                    'conductor_id'           => $reasignar ? $request->conductor_nuevo_id : $tramo->conductor_id,
                ]);

                // El flete se calcula sobre el ContratoCamion: al reasignar el camión
                // que recoge la carga acumulada, el CC del tramo debe reflejar quién
                // efectivamente hizo/terminó el recorrido, para pagarle a él.
                if ($reasignar) {
                    $tramo->contratoCamion->update([
                        'camion_id'    => $request->camion_nuevo_id,
                        'conductor_id' => $request->conductor_nuevo_id,
                    ]);
                }

                $this->recalcularEstadoPadre($tramo->tramo_padre_id);

                $cc = $tramo->contratoCamion;
                $todosEntregados = $cc->tramos()
                    ->whereDoesntHave('tramosHijos')
                    ->where('estado', '!=', 'Div. Carga')
                    ->whereNotIn('estado', ['Entregado', 'Desactivado'])
                    ->doesntExist();

                if ($todosEntregados) {
                    $cc->update(['estado_entrega' => 'Entregado']);
                }
            }
        });

        if ($request->precio_por_tonelada) {
            Empresa::actualizarPrecioReferencia($request->empresa_facturadora_id, (float) $request->precio_por_tonelada);
        }

        Alert::success('Entrega masiva', 'Se registraron ' . $tramos->count() . ' tramos como entregados.');

        return $rutaRetorno;
    }

    // Corregir el lote de entrega de un tramo ya entregado (p.ej. después de
    // una entrega masiva, donde el lote se asigna automáticamente por proveedor).
    public function actualizarLote(Request $request, $uuid)
    {
        $tramo = Tramo::where('uuid', $uuid)->firstOrFail();

        $request->validate([
            'lote_entrega_id' => 'required|exists:lotes_entrega,id',
        ], [
            'lote_entrega_id.required' => 'Debe seleccionar un lote de entrega.',
        ]);

        $tramo->update(['lote_entrega_id' => $request->lote_entrega_id]);

        $mensaje = 'Lote de entrega actualizado.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje]);
        }

        Alert::success('Éxito', $mensaje);

        return $request->input('origen') === 'seguimiento'
            ? redirect()->route('seguimiento.index')
            : redirect()->route('contratos.camiones', $tramo->contratoCamion->contrato->uuid);
    }

    // Deshacer una llegada ya registrada, volviendo el tramo a "En ruta" para
    // corregir datos. Solo se permite en el caso simple: sin cobro al cliente,
    // sin pago de flete en su ContratoCamion, y sin haber dividido la carga
    // (Div. Carga genera tramos/CC hijos con vida propia — no es revertible
    // de forma segura desde aquí).
    /**
     * Entregas al cliente de un contrato, con su número de boleta, para
     * editarlas desde "Ver contratos" → Opciones → Editar boletas.
     */
    public function entregasContrato($uuid)
    {
        $contrato = Contrato::where('uuid', $uuid)->firstOrFail();

        $entregas = Tramo::with(['camion', 'cliente'])
            ->whereHas('contratoCamion', fn($q) => $q->where('contrato_id', $contrato->id))
            ->where('estado', 'Entregado')
            ->orderBy('fecha_llegada')
            ->get()
            ->map(fn($t) => [
                'uuid'    => $t->uuid,
                'fecha'   => $t->fecha_llegada?->format('d/m/Y') ?? '—',
                'placa'   => $t->camion->placa ?? '—',
                'cliente' => $t->cliente->nombre ?? '—',
                'peso'    => (float) $t->peso_llegada,
                'boleta'  => $t->numero_boleta,
            ]);

        return response()->json(['entregas' => $entregas]);
    }

    /**
     * Corrige el número de boleta de una entrega. Los pagos al proveedor de ese
     * contrato que estaban ligados a la boleta anterior pasan a la nueva, para
     * que la corrección no los deje sueltos.
     */
    public function actualizarBoleta(Request $request, $uuid)
    {
        $tramo = Tramo::with('contratoCamion')->where('uuid', $uuid)->firstOrFail();

        $request->validate([
            'numero_boleta' => ['nullable', 'regex:/^[A-Za-z0-9_.\/#-]{5,20}$/'],
        ], [
            'numero_boleta.regex' => 'El número de boleta debe tener entre 5 y 20 caracteres (letras, números y - _ . / #).',
        ]);

        $anterior = $tramo->numero_boleta;
        $nueva    = $request->numero_boleta ?: null;

        \Illuminate\Support\Facades\DB::transaction(function () use ($tramo, $anterior, $nueva) {
            $tramo->update(['numero_boleta' => $nueva, 'updated_by' => auth()->id()]);

            if ($anterior && $nueva && $anterior !== $nueva) {
                PagoProveedor::where('contrato_id', $tramo->contratoCamion->contrato_id)
                    ->where('numero_boleta', $anterior)
                    ->update(['numero_boleta' => $nueva]);
            }
        });

        return response()->json(['message' => 'Número de boleta actualizado.', 'boleta' => $nueva]);
    }

    public function deshacerLlegada($uuid)
    {
        $tramo = Tramo::where('uuid', $uuid)->firstOrFail();
        $desdeSegimiento = request('origen') === 'seguimiento';
        $contratoUuid = $tramo->contratoCamion->contrato->uuid;
        $rutaRetorno = $desdeSegimiento
            ? redirect()->route('seguimiento.index')
            : redirect()->route('contratos.camiones', $contratoUuid);

        if ($tramo->estado !== 'Entregado') {
            Alert::error('No permitido', 'Solo se puede deshacer la llegada de un tramo Entregado.');
            return $rutaRetorno;
        }

        if ($tramo->tramosHijos()->exists()) {
            Alert::error('No permitido', 'Este tramo tiene sub-tramos generados (división de carga o transbordo). No se puede deshacer desde aquí.');
            return $rutaRetorno;
        }

        if ($tramo->pagosCliente()->whereNull('deleted_at')->exists()) {
            Alert::error('No permitido', 'Este tramo ya tiene cobros registrados al cliente. No se puede deshacer la llegada.');
            return $rutaRetorno;
        }

        $cc = $tramo->contratoCamion;
        if ($cc->pagos()->whereNull('deleted_at')->exists()) {
            Alert::error('No permitido', 'Ya hay pagos de flete registrados para este camión. No se puede deshacer la llegada.');
            return $rutaRetorno;
        }

        $tramo->update([
            'estado'                 => 'En ruta',
            'peso_llegada'           => null,
            'fecha_llegada'          => null,
            'cliente_id'             => null,
            'direccion_entrega'      => null,
            'empresa_facturadora_id' => null,
            'precio_por_tonelada'    => null,
            'moneda_venta'           => null,
            'descuento_porcentaje'   => null,
            'observaciones_llegada'  => null,
        ]);

        if ($cc->estado_entrega === 'Entregado') {
            $cc->update(['estado_entrega' => 'Pendiente']);
        }

        Alert::success('Deshecho', 'La llegada fue revertida. El camión vuelve a estar "En ruta" para registrar la llegada de nuevo.');
        return $rutaRetorno;
    }

    // Crear tramo hijo (transbordo desde un tramo en frontera)
    public function store(Request $request)
    {
        if (!$this->tokenValido('tramo_transbordo_store_token', $request->input('_idempotency_token'))) {
            Alert::error('Solicitud duplicada', 'Este registro ya fue procesado. Recargue la página para registrar uno nuevo.');
            return redirect()->back();
        }

        $tramoPadre = Tramo::findOrFail($request->tramo_padre_id);

        $request->validate([
            'tramo_padre_id' => 'required|exists:tramos,id',
            'camion_id'      => 'required|exists:camiones,id',
            'conductor_id'   => 'required|exists:operadores_transporte,id',
            'destino'        => 'required|string|max:150',
            'tipo_tramo'     => 'required|in:Internacional,Nacional',
            'peso_salida'    => 'required|numeric|min:0.001',
            'fecha_salida'   => 'required|date|after_or_equal:' . $tramoPadre->fecha_llegada->format('Y-m-d'),
            'observaciones'  => 'nullable|string|max:500',
        ], [
            'tramo_padre_id.required'     => 'El tramo padre es obligatorio para un transbordo.',
            'camion_id.required'          => 'Debe seleccionar un camión.',
            'conductor_id.required'       => 'Debe seleccionar un conductor.',
            'destino.required'            => 'El destino es obligatorio.',
            'peso_salida.required'        => 'El peso de salida es obligatorio.',
            'fecha_salida.required'       => 'La fecha de salida es obligatoria.',
            'fecha_salida.after_or_equal' => 'La fecha de salida del transbordo no puede ser anterior a la fecha en que llegó el camión anterior (' . $tramoPadre->fecha_llegada->format('d/m/Y') . ').',
        ]);

        $desdeSegimiento = $request->input('origen') === 'seguimiento';

        if ($tramoPadre->estado !== 'Transbordando') {
            Alert::error('No permitido', 'Solo se puede agregar transbordo a un tramo que está transbordando.');
            return $desdeSegimiento
                ? redirect()->route('seguimiento.index')
                : redirect()->route('contratos.camiones', $tramoPadre->contratoCamion->contrato->uuid);
        }

        // Verificar que el total de transbordos activos no supere el peso que llegó al padre
        $yaAsignado   = (float) $tramoPadre->tramosHijos()->where('activo', true)->sum('peso_salida');
        $disponible   = (float) $tramoPadre->peso_llegada - $yaAsignado;
        $pesoSolicitado = (float) $request->peso_salida;

        if ($pesoSolicitado > $disponible) {
            Alert::error(
                'Peso excedido',
                "Solo quedan {$disponible} t disponibles para transbordo (llegaron {$tramoPadre->peso_llegada} t, ya asignadas {$yaAsignado} t). No puedes asignar {$pesoSolicitado} t a este camión."
            );
            return $desdeSegimiento
                ? redirect()->route('seguimiento.index')
                : redirect()->route('contratos.camiones', $tramoPadre->contratoCamion->contrato->uuid);
        }

        // Cada camión de transbordo tiene su propio flete independiente
        $ccPadre = $tramoPadre->contratoCamion;
        $ccHijo  = ContratoCamion::create([
            'contrato_id'      => $ccPadre->contrato_id,
            'camion_id'        => $request->camion_id,
            'conductor_id'     => $request->conductor_id,
            'toneladas'        => $request->peso_salida,
            'monto_acordado'   => null,
            'moneda_flete'     => $ccPadre->moneda_flete ?? 'BOB',
            'fecha_asignacion' => $request->fecha_salida,
            'estado_entrega'   => 'Pendiente',
            'activo'           => true,
            'created_by'       => auth()->id(),
            'updated_by'       => auth()->id(),
        ]);

        Tramo::create([
            'contrato_camion_id' => $ccHijo->id,
            'tramo_padre_id'     => $request->tramo_padre_id,
            'camion_id'          => $request->camion_id,
            'conductor_id'       => $request->conductor_id,
            'origen'             => $tramoPadre->destino,
            'destino'            => $request->destino,
            'tipo_tramo'         => $request->tipo_tramo,
            'peso_salida'        => $request->peso_salida,
            'fecha_salida'       => $request->fecha_salida,
            'estado'             => 'En ruta',
            'observaciones'      => $request->observaciones,
            'created_by'         => auth()->id(),
            'updated_by'         => auth()->id(),
        ]);

        // Recalcular estado del padre y ancestros
        $this->recalcularEstadoPadre($tramoPadre->id);

        Alert::success('Éxito', 'Tramo de transbordo registrado.');
        return $desdeSegimiento
            ? redirect()->route('seguimiento.index')
            : redirect()->route('contratos.camiones', $tramoPadre->contratoCamion->contrato->uuid);
    }

    public function notaEntrega($uuid)
    {
        $tramo = Tramo::with(['camion', 'conductor', 'contratoCamion.contrato.cliente', 'contratoCamion.contrato.proveedor', 'tramosHijos', 'cliente'])
            ->where('uuid', $uuid)
            ->firstOrFail();

        abort_if($tramo->estado === 'Div. Carga', 403, 'Este tramo tiene carga dividida entre dos clientes. Use las notas de entrega de cada tramo hijo.');

        $pdf = Pdf::loadView('contratos.partials.nota-entrega-pdf', compact('tramo'))
            ->setPaper('letter', 'portrait')
            ->setOption('isPhpEnabled', true)
            ->setOption('margin_top', 56.7)
            ->setOption('margin_bottom', 56.7)
            ->setOption('margin_left', 56.7)
            ->setOption('margin_right', 56.7);

        $fecha = $tramo->fecha_llegada?->format('Y-m-d') ?? $tramo->fecha_salida?->format('Y-m-d') ?? now()->format('Y-m-d');

        return $pdf->stream('nota-entrega-' . $tramo->camion->placa . '-' . $fecha . '.pdf');
    }

    public function verDocumentoEntrega($uuid)
    {
        $tramo = Tramo::where('uuid', $uuid)->firstOrFail();

        abort_if(!$tramo->documento_entrega, 404, 'Este tramo no tiene documento de entrega adjunto.');

        $path = Storage::disk('public')->path($tramo->documento_entrega);

        abort_if(!file_exists($path), 404, 'Archivo no encontrado.');

        return $this->responderArchivo(
            $path,
            basename($tramo->documento_entrega),
            request()->boolean('download'),
            request()->boolean('print')
        );
    }

    // Devuelve los datos del tramo para poblar el modal de edición
    public function edit($uuid)
    {
        $tramo = Tramo::where('uuid', $uuid)->firstOrFail();

        abort_if($tramo->estado !== 'En ruta', 403, 'Solo se puede editar un tramo mientras está en ruta.');

        return response()->json([
            'uuid'           => $tramo->uuid,
            'camion_id'      => $tramo->camion_id,
            'camion_uuid'    => $tramo->camion->uuid,
            'conductor_id'   => $tramo->conductor_id,
            'origen'         => $tramo->origen,
            'destino'        => $tramo->destino,
            'tipo_tramo'     => $tramo->tipo_tramo,
            'peso_salida'    => $tramo->peso_salida ?? $tramo->peso_declarado,
            'fecha_salida'   => $tramo->fecha_salida?->format('Y-m-d'),
            'observaciones'  => $tramo->observaciones,
            'es_raiz'        => is_null($tramo->tramo_padre_id),
        ]);
    }

    // Editar un tramo mientras está en ruta (antes de registrar su llegada)
    public function update(Request $request, $uuid)
    {
        $tramo        = Tramo::where('uuid', $uuid)->firstOrFail();
        $contratoUuid = $tramo->contratoCamion->contrato->uuid;

        if ($tramo->estado !== 'En ruta') {
            Alert::error('No permitido', 'Solo se puede editar un tramo que está en ruta.');
            return redirect()->route('contratos.camiones', $contratoUuid);
        }

        $esRaiz = is_null($tramo->tramo_padre_id);
        $fechaMin = $esRaiz ? null : $tramo->tramoPadre->fecha_llegada?->format('Y-m-d');

        $request->validate([
            'camion_id'     => 'required|exists:camiones,id',
            'conductor_id'  => 'required|exists:operadores_transporte,id',
            'origen'        => 'required|string|max:150',
            'destino'       => 'required|string|max:150',
            'tipo_tramo'    => 'required|in:Internacional,Nacional',
            'peso_salida'   => 'required|numeric|min:0.001',
            'fecha_salida'  => 'required|date' . ($fechaMin ? "|after_or_equal:$fechaMin" : ''),
            'observaciones' => 'nullable|string|max:500',
        ]);

        $tramo->update([
            'camion_id'     => $request->camion_id,
            'conductor_id'  => $request->conductor_id,
            'origen'        => $request->origen,
            'destino'       => $request->destino,
            'tipo_tramo'    => $request->tipo_tramo,
            'peso_salida'   => $request->peso_salida,
            'peso_declarado'=> $esRaiz ? $request->peso_salida : $tramo->peso_declarado,
            'fecha_salida'  => $request->fecha_salida,
            'observaciones' => $request->observaciones,
            'updated_by'    => auth()->id(),
        ]);

        Alert::success('Tramo actualizado', 'Los datos del tramo en ruta se actualizaron con éxito.');
        return redirect()->route('contratos.camiones', $contratoUuid);
    }

    public function toggleActivo($uuid)
    {
        $tramo        = Tramo::where('uuid', $uuid)->firstOrFail();
        $contratoUuid = $tramo->contratoCamion->contrato->uuid;

        // Solo se puede desactivar si está en ruta y no tiene hijos activos; reactivar siempre está permitido
        if ($tramo->activo) {
            if ($tramo->estado !== 'En ruta') {
                Alert::error('No permitido', 'Solo se puede desactivar un tramo que está en ruta.');
                return redirect()->route('contratos.camiones', $contratoUuid);
            }
            if ($tramo->tramosHijos()->where('activo', true)->exists()) {
                Alert::error('No permitido', 'No se puede desactivar un tramo que tiene camiones de transbordo activos.');
                return redirect()->route('contratos.camiones', $contratoUuid);
            }
        }

        $desactivando = $tramo->activo;
        $estadoAnterior = $tramo->estado;

        $tramo->update([
            'activo'     => !$tramo->activo,
            'estado'     => $desactivando ? 'Desactivado' : 'En ruta',
            'updated_by' => auth()->id(),
        ]);

        // Recalcular estado hacia arriba en toda la cadena
        $this->recalcularEstadoPadre($tramo->tramo_padre_id);

        $msg = $desactivando ? 'Tramo desactivado. El registro se conserva en el historial.' : 'Tramo reactivado.';
        Alert::success('Listo', $msg);
        return redirect()->route('contratos.camiones', $contratoUuid);
    }

    // Recalcula recursivamente el estado de un tramo y sus ancestros
    private function recalcularEstadoPadre(?int $tramoPadreId): void
    {
        if (!$tramoPadreId) return;

        $padre = Tramo::find($tramoPadreId);
        if (!$padre) return;

        // Si el padre es "Div. Carga", mantener ese estado sin importar los hijos
        // Los tramos con división de carga permanecen en ese estado como nodo de distribución
        if ($padre->estado === 'Div. Carga') {
            // No hacer nada, mantener el estado "Div. Carga"
            return;
        }

        // Para otros estados (Transbordando, Transbordado), recalcular según los hijos
        $hijosActivos = $padre->tramosHijos()->where('activo', true)->count();

        if ($hijosActivos === 0) {
            $padre->update(['estado' => 'Transbordando']);
        } else {
            $disponible = round((float) $padre->peso_llegada - (float) $padre->tramosHijos()->where('activo', true)->sum('peso_salida'), 3);
            $padre->update(['estado' => $disponible <= 0 ? 'Transbordado' : 'Transbordando']);
        }

        // Subir al siguiente nivel
        $this->recalcularEstadoPadre($padre->tramo_padre_id);
    }
}
