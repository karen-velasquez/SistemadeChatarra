<?php

namespace App\Http\Controllers;

use App\Models\CompensacionContrato;
use App\Models\Contrato;
use App\Models\CuentaEmpresa;
use App\Models\LotePago;
use App\Models\PagoProveedor;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\Movimiento;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RealRashid\SweetAlert\Facades\Alert;

class PagoProveedorController extends Controller
{
    use \App\Http\Controllers\Concerns\PrevenirRegistroDoble;
    use \App\Http\Controllers\Concerns\GeneraCodigoSeguimientoUnico;
    use \App\Http\Controllers\Concerns\SirveArchivoAdjunto;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $contratos = Contrato::with(['proveedor', 'pagosProveedor', 'contratoCamiones.tramos', 'usuarioCreador', 'compensacionesEntrantes', 'compensacionesSalientes'])
            ->whereNotNull('proveedor_id')
            ->whereNotNull('monto_total')
            ->orderByDesc('created_at')
            ->get();

        $proveedores = Proveedor::whereNull('deleted_at')->orderBy('nombre')->get();

        $empresas = Empresa::with('cuentas')->whereNull('deleted_at')->get();
        $idempotencyToken = $this->generarToken('pago_proveedor_store_token');

        return view('pagos.proveedores.index', compact('contratos', 'proveedores', 'empresas', 'idempotencyToken'));
    }

    public function nuevoToken()
    {
        $token = \Illuminate\Support\Str::uuid()->toString();
        session(['pago_proveedor_store_token' => $token]);
        return response()->json(['token' => $token]);
    }

    public function store(Request $request)
    {
        if (!$this->tokenValido('pago_proveedor_store_token', $request->input('_idempotency_token'))) {
            $mensaje = 'Este registro ya fue procesado. Recargue la página para registrar uno nuevo.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $mensaje], 409);
            }
            Alert::error('Solicitud duplicada', $mensaje);
            return redirect()->route('pagos.proveedores.index');
        }
        $request->validate([
            'contrato_id'        => 'required|exists:contratos,id',
            'tipo_pago'          => 'required|in:adelanto,pago_final',
            'monto'              => 'required|numeric|min:0.01',
            'moneda_pago'        => ['required', 'in:BOB,USD,EUR,BRL,ARS,PEN,CLP,PYG,COP', function ($attr, $value, $fail) use ($request) {
                $contrato = Contrato::find($request->contrato_id);
                // El pago siempre va en la misma moneda de la deuda del contrato,
                // no se puede pagar en otra — el frontend ya lo bloquea, esto cubre
                // el caso de que alguien arme el POST a mano.
                if ($contrato && $value !== ($contrato->moneda ?? 'BOB')) {
                    $fail('El pago debe registrarse en ' . ($contrato->moneda ?? 'BOB') . ', la moneda del contrato.');
                }
            }],
            'tipo_cambio'        => 'required|numeric|min:0.0001',
            'fecha_pago'         => 'required|date',
            'metodo_pago'        => 'required|in:transferencia,qr',
            'codigo_seguimiento' => ['nullable', 'string', 'max:100', function ($attr, $value, $fail) {
                if (!$this->codigoDisponible($value)) {
                    $fail('Ese código de seguimiento ya está en uso por otro pago o lote. Verifique o ingrese uno distinto.');
                }
            }],
            'numero_boleta'      => $this->reglasBoleta(),
            'cuenta_origen_id'   => 'required|exists:cuentas_empresa,id',
            'cuenta_destino_id'  => 'required|exists:cuentas_bancarias,id',
            'observaciones'      => 'nullable|string|max:500',
            'voucher'            => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], [
            'contrato_id.required'       => 'Debe seleccionar el contrato.',
            'tipo_pago.required'         => 'Debe indicar el tipo de pago.',
            'monto.required'             => 'El monto es obligatorio.',
            'monto.min'                  => 'El monto debe ser mayor a cero.',
            'moneda_pago.required'       => 'Debe indicar la moneda del pago.',
            'tipo_cambio.required'       => 'Debe indicar el tipo de cambio.',
            'tipo_cambio.min'            => 'El tipo de cambio debe ser mayor a cero.',
            'fecha_pago.required'        => 'La fecha de pago es obligatoria.',
            'cuenta_origen_id.required'  => 'Debe seleccionar la cuenta de origen.',
            'cuenta_destino_id.required' => 'Debe seleccionar la cuenta destino.',
            'metodo_pago.required' => 'Debe indicar el método de pago.',
        ]);

        // En QR no se captura código: se genera uno para poder rastrear el pago.
        $codigoSeguimiento = $request->codigo_seguimiento ?: null;
        if (!$codigoSeguimiento && $request->metodo_pago === 'qr') {
            $codigoSeguimiento = $this->generarCodigoUnico('QR');
        }

        DB::transaction(function () use ($request, $codigoSeguimiento) {
            $pago = PagoProveedor::create([
                'contrato_id'        => $request->contrato_id,
                'tipo_pago'          => $request->tipo_pago,
                'monto'              => $request->monto,
                'moneda_pago'        => $request->moneda_pago,
                'tipo_cambio'        => $request->tipo_cambio,
                'fecha_pago'         => $request->fecha_pago,
                'metodo_pago'        => $request->metodo_pago,
                'codigo_seguimiento' => $codigoSeguimiento,
                'numero_boleta'      => $request->numero_boleta ?: null,
                'cuenta_origen_id'   => $request->cuenta_origen_id ?: null,
                'cuenta_destino_id'  => $request->cuenta_destino_id ?: null,
                'observaciones'      => $request->observaciones ?: null,
                'voucher'            => $request->hasFile('voucher') ? $request->file('voucher')->store('vouchers_pago_proveedor', 'public') : null,
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]);

            // Registrar egreso en tesorería si se seleccionó cuenta origen de empresa
            if ($request->cuenta_origen_id) {
                $contrato = Contrato::find($request->contrato_id);
                $conceptoDetalle = ($contrato->proveedor->nombre ?? 'Proveedor');
                if ($contrato->numero_contrato) {
                    $conceptoDetalle .= ' - Contrato ' . $contrato->numero_contrato;
                }

                Movimiento::registrarDePago($pago, 'egreso', 'pago_proveedor', $request->cuenta_origen_id, 'Pago proveedor: ' . $conceptoDetalle, $request->observaciones);
            }
        });

        $mensaje = 'Pago al proveedor registrado correctamente.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje]);
        }
        Alert::success('Éxito', $mensaje);
        return redirect()->route('pagos.proveedores.index');
    }

    public function update(Request $request, $uuid)
    {
        $pago = PagoProveedor::where('uuid', $uuid)->firstOrFail();

        // Editable: el monto y, opcionalmente, el voucher. Moneda, tipo de cambio,
        // fecha y método se conservan tal como se registró el pago.
        $request->validate([
            'monto'   => 'required|numeric|min:0.01',
            'numero_boleta' => $this->reglasBoleta(),
            'voucher' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], [
            'monto.required' => 'El monto es obligatorio.',
            'monto.min'      => 'El monto debe ser mayor a cero.',
            'voucher.mimes'  => 'El comprobante debe ser JPG, PNG o PDF.',
            'voucher.max'    => 'El comprobante no debe superar los 5 MB.',
        ]);

        DB::transaction(function () use ($request, $pago) {
            $datos = [
                'monto'      => $request->monto,
                'updated_by' => auth()->id(),
            ];
            if ($request->has('numero_boleta')) {
                $datos['numero_boleta'] = $request->numero_boleta ?: null;
            }

            // Voucher nuevo: reemplaza al anterior y borra el archivo viejo
            if ($request->hasFile('voucher')) {
                $anterior = $pago->voucher;
                $datos['voucher'] = $request->file('voucher')->store('vouchers_pago_proveedor', 'public');
                if ($anterior) {
                    Storage::disk('public')->delete($anterior);
                }
            }

            $pago->update($datos);

            // El movimiento de tesorería debe reflejar el monto editado.
            // El hook updated() de Movimiento recalcula monto_bolivianos y ajusta el saldo.
            Movimiento::where('origen_type', PagoProveedor::class)
                ->where('origen_id', $pago->id)
                ->each(fn($m) => $m->update([
                    'monto'      => $pago->monto,
                    'updated_by' => auth()->id(),
                ]));
        });

        if ($request->expectsJson()) {
            $contrato = $pago->contrato()->first();

            return response()->json([
                'ok'              => true,
                'message'         => 'Pago actualizado y movimiento en tesorería sincronizado.',
                'tiene_voucher'   => (bool) $pago->voucher,
                'contrato_id'     => $pago->contrato_id,
                'total_pagado'    => $contrato?->total_pagado_proveedor,
                'saldo_pendiente' => $contrato?->saldo_pendiente_proveedor,
            ]);
        }

        Alert::success('Éxito', 'Pago actualizado y movimiento en tesorería sincronizado.');
        return redirect()->route('pagos.proveedores.index');
    }

    public function destroy($uuid)
    {
        $pago = PagoProveedor::where('uuid', $uuid)->firstOrFail();

        DB::transaction(function () use ($pago) {
            Movimiento::where('origen_type', PagoProveedor::class)
                ->where('origen_id', $pago->id)
                ->each(fn($m) => $m->delete());

            $pago->delete();
        });

        Alert::success('Éxito', 'Pago eliminado y movimiento en tesorería revertido.');
        return redirect()->route('pagos.proveedores.index');
    }

    // API: detalle financiero de un contrato para el modal
    public function detalle($id)
    {
        $contrato = Contrato::with([
            'proveedor',
            'pagosProveedor.cuentaDestino.banco',
            'pagosProveedor.cuentaOrigen.empresa',
            'compensacionesEntrantes.origen', 'compensacionesEntrantes.usuario',
            'compensacionesSalientes.destino', 'compensacionesSalientes.usuario',
        ])->findOrFail($id);

        // Compensaciones: + recibidas de otro contrato, - entregadas a otro contrato.
        $compensaciones = $contrato->compensacionesEntrantes->map(fn ($c) => [
                'uuid' => $c->uuid, 'monto' => $c->monto, 'fecha' => $c->fecha->format('d/m/Y'),
                'texto' => 'Saldo a favor del contrato ' . ($c->origen->numero_contrato ?? '—') . ' aplicado a este',
                'usuario' => $c->usuario->name ?? '—', 'observaciones' => $c->observaciones,
            ])
            ->concat($contrato->compensacionesSalientes->map(fn ($c) => [
                'uuid' => $c->uuid, 'monto' => -$c->monto, 'fecha' => $c->fecha->format('d/m/Y'),
                'texto' => 'Saldo a favor de este contrato aplicado al ' . ($c->destino->numero_contrato ?? '—'),
                'usuario' => $c->usuario->name ?? '—', 'observaciones' => $c->observaciones,
            ]))
            ->values();

        return response()->json([
            'id'              => $contrato->id,
            'numero'          => $contrato->numero_contrato,
            'proveedor'       => $contrato->proveedor->nombre ?? '—',
            'monto_total'     => $contrato->monto_total,
            'moneda'          => $contrato->moneda ?? 'BOB',
            'total_pagado'    => $contrato->total_pagado_proveedor,
            'saldo_pendiente' => $contrato->saldo_pendiente_proveedor,
            'saldo_neto'      => $contrato->saldo_neto_proveedor,
            'pagos_cerrados'  => $contrato->pagos_cerrados,
            'pagos_cerrados_at' => $contrato->pagos_cerrados_at?->format('d/m/Y H:i'),
            'compensaciones'  => $compensaciones,
            'pagos'           => $contrato->pagosProveedor->map(fn($p) => [
                'uuid'           => $p->uuid,
                'tipo'           => $p->tipo_pago_label,
                'monto'          => $p->monto,
                'moneda_pago'    => $p->moneda_pago,
                'tipo_cambio'    => $p->tipo_cambio,
                'fecha'          => $p->fecha_pago->format('d/m/Y'),
                'fecha_raw'      => $p->fecha_pago->format('Y-m-d'),
                'metodo'         => ucfirst($p->metodo_pago),
                'metodo_raw'     => $p->metodo_pago,
                'tipo_raw'       => $p->tipo_pago,
                'monto_bob'      => $p->monto_en_moneda_contrato,
                'codigo'         => $p->codigo_seguimiento,
                'boleta'         => $p->numero_boleta,
                'observaciones'  => $p->observaciones,
                'tiene_voucher'  => (bool) $p->voucher,
                'voucher_es_imagen' => es_imagen_archivo($p->voucher),
                'cuenta_destino' => $p->cuentaDestino ? [
                    'banco'          => $p->cuentaDestino->banco->nombre ?? '—',
                    'numero'         => $p->cuentaDestino->numero_cuenta,
                    'moneda'         => $p->cuentaDestino->moneda,
                    'alias'          => $p->cuentaDestino->alias,
                    'titular_cuenta' => $p->cuentaDestino->nombre_titular_cuenta,
                    'tipo_relacion'  => $p->cuentaDestino->tipo_relacion,
                ] : null,
                'cuenta_origen'  => $p->cuentaOrigen ? [
                    'titular' => $p->cuentaOrigen->titular?->nombre_completo ?? '—',
                    'alias'   => $p->cuentaOrigen->alias,
                ] : null,
            ]),
        ]);
    }

    // Deja el contrato saldado con el proveedor: no admite más pagos (salvo que se reabra).
    // Puede quedar con saldo a favor o en contra, que se nivela después compensando con otro contrato.
    public function cerrarPagos(string $uuid)
    {
        $contrato = Contrato::where('uuid', $uuid)->firstOrFail();

        if (!$contrato->envios_cerrados) {
            return response()->json(['message' => "Primero hay que cerrar los envíos del contrato {$contrato->numero_contrato}: mientras lleguen camiones el monto final no se conoce."], 422);
        }
        if ($contrato->pagos_cerrados) {
            return response()->json(['message' => "Los pagos del contrato {$contrato->numero_contrato} ya están cerrados."], 422);
        }

        $contrato->update(['pagos_cerrados' => true, 'pagos_cerrados_at' => now()]);

        return response()->json(['message' => "Pagos del contrato {$contrato->numero_contrato} cerrados. " . $this->textoSaldo($contrato)]);
    }

    public function reabrirPagos(string $uuid)
    {
        $contrato = Contrato::where('uuid', $uuid)->firstOrFail();
        $contrato->update(['pagos_cerrados' => false, 'pagos_cerrados_at' => null]);

        return response()->json(['message' => "Pagos del contrato {$contrato->numero_contrato} reabiertos: ya se pueden registrar o corregir pagos."]);
    }

    // Aplica (parte de) el saldo a favor de un contrato a otro del mismo proveedor que tiene
    // saldo en contra. No mueve dinero de ningún banco: solo traslada el saldo entre contratos.
    public function compensar(Request $request)
    {
        $data = $request->validate([
            'contrato_origen_id'  => 'required|exists:contratos,id',
            'contrato_destino_id' => 'required|exists:contratos,id|different:contrato_origen_id',
            'monto'               => 'required|numeric|min:0.01',
            'fecha'               => 'required|date',
            'observaciones'       => 'nullable|string|max:500',
        ], [
            'contrato_destino_id.required'  => 'Elija el contrato al que se aplica el saldo.',
            'contrato_destino_id.different' => 'El contrato destino debe ser distinto del origen.',
        ]);

        $origen  = Contrato::findOrFail($data['contrato_origen_id']);
        $destino = Contrato::findOrFail($data['contrato_destino_id']);
        $monto   = round((float) $data['monto'], 2);

        $error = match (true) {
            $origen->proveedor_id !== $destino->proveedor_id => 'Solo se puede compensar entre contratos del mismo proveedor.',
            ($origen->moneda ?? 'BOB') !== ($destino->moneda ?? 'BOB') => 'Los dos contratos deben estar en la misma moneda.',
            -$origen->saldo_neto_proveedor < $monto - 0.005 => 'El contrato ' . $origen->numero_contrato . ' solo tiene ' . number_format(max(0, -$origen->saldo_neto_proveedor), 2, ',', '.') . ' de saldo a favor.',
            $destino->saldo_neto_proveedor < $monto - 0.005 => 'Al contrato ' . $destino->numero_contrato . ' solo le falta pagar ' . number_format(max(0, $destino->saldo_neto_proveedor), 2, ',', '.') . '.',
            default => null,
        };
        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        CompensacionContrato::create([
            'contrato_origen_id'  => $origen->id,
            'contrato_destino_id' => $destino->id,
            'monto'               => $monto,
            'fecha'               => $data['fecha'],
            'observaciones'       => $data['observaciones'] ?? null,
        ]);

        $moneda = $origen->moneda ?? 'BOB';

        return response()->json([
            'message' => "Se aplicaron {$moneda} " . number_format($monto, 2, ',', '.') . " del contrato {$origen->numero_contrato} al {$destino->numero_contrato}. "
                . "{$origen->numero_contrato}: " . $this->textoSaldo($origen->fresh()) . " {$destino->numero_contrato}: " . $this->textoSaldo($destino->fresh()),
        ]);
    }

    public function anularCompensacion(string $uuid)
    {
        $compensacion = CompensacionContrato::where('uuid', $uuid)->firstOrFail();
        $compensacion->delete();

        return response()->json(['message' => 'Compensación anulada: los dos contratos vuelven a su saldo anterior.']);
    }

    private function textoSaldo(Contrato $contrato): string
    {
        $saldo  = $contrato->saldo_neto_proveedor;
        $moneda = $contrato->moneda ?? 'BOB';
        $monto  = $moneda . ' ' . number_format(abs($saldo), 2, ',', '.');

        return match (true) {
            abs($saldo) < 0.005 => 'Queda saldado (sin deuda).',
            $saldo > 0          => "Queda un saldo en contra de {$monto} (se le debe al proveedor).",
            default             => "Queda un saldo a favor de {$monto} (se le pagó de más al proveedor).",
        };
    }

    public function verVoucher($uuid)
    {
        $pago = PagoProveedor::where('uuid', $uuid)->firstOrFail();

        abort_if(!$pago->voucher, 404, 'Este pago no tiene voucher adjunto.');

        $path = Storage::disk('public')->path($pago->voucher);

        abort_if(!file_exists($path), 404, 'Archivo no encontrado.');

        return $this->responderArchivo(
            $path,
            basename($pago->voucher),
            request()->boolean('download'),
            request()->boolean('print')
        );
    }

    public function pagoMasivoView()
    {
        $contratos = Contrato::with([
                'proveedor',
                'pagosProveedor',
                'contratoCamiones.camion',
                'contratoCamiones.conductor',
                'contratoCamiones.tramos.pagosCliente',
                'contratoCamiones.tramos.cliente',
                'contratoCamiones.tramos.tramoPadre',
                'contratoCamiones.tramos.camion.marca',
                'contratoCamiones.tramos.conductor',
                'contratoCamiones.tramos.tramosHijos.tramosHijos.tramosHijos.tramosHijos',
                'contratoCamiones.tramos.tramosHijos.camion.marca',
                'contratoCamiones.tramos.tramosHijos.conductor',
                'contratoCamiones.tramos.tramosHijos.cliente',
                'contratoCamiones.tramos.tramosHijos.pagosCliente',
                'contratoCamiones.tramos.tramosHijos.contratoCamion.pagos',
                'contratoCamiones.tramos.contratoCamion.pagos',
                'contratoCamiones.pagos',
            ])
            ->whereNotNull('proveedor_id')
            ->whereNotNull('monto_total')
            ->whereRaw('monto_total > 0')
            ->where('pagos_cerrados', false)
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn($c) => $c->saldo_pendiente_proveedor > 0);

        $proveedorIds = $contratos->pluck('proveedor_id')->unique()->filter();

        $cuentasPorProveedor = CuentaBancaria::with('banco')
            ->whereNull('deleted_at')
            ->where('titular_type', 'App\Models\Proveedor')
            ->whereIn('titular_id', $proveedorIds)
            ->get()
            ->groupBy('titular_id');

        $empresas = Empresa::with('cuentas')->whereNull('deleted_at')->get();

        // Boletas registradas al entregar los camiones de cada contrato, con los pagos
        // que ya se hicieron con esa boleta: al pagar se elige a cuál queda ligado el pago.
        $boletas = $contratos->flatMap(fn($c) => $c->contratoCamiones->flatMap(
            fn($cc) => $cc->tramos->whereNotNull('numero_boleta')->map(fn($t) => [
                'contrato_id' => $c->id,
                'boleta'      => $t->numero_boleta,
                'placa'       => $t->camion->placa ?? ($cc->camion->placa ?? ''),
            ])
        ));
        $pagosPorBoleta = PagoProveedor::whereIn('numero_boleta', $boletas->pluck('boleta')->unique())
            ->get()->groupBy('numero_boleta');
        $boletasPorContrato = $boletas->groupBy('contrato_id')->map(fn($g) => $g->unique('boleta')->values()->map(fn($b) => $b + [
            'pagos' => $pagosPorBoleta->get($b['boleta'], collect())->map(fn($p) => [
                'tipo'   => $p->tipo_pago === 'pago_final' ? 'pago final' : 'adelanto',
                'monto'  => (float) $p->monto,
                'moneda' => $p->moneda_pago,
                'fecha'  => $p->fecha_pago->format('d/m/Y'),
            ])->values(),
        ]));

        // Saldo de cada proveedor sumando TODOS sus contratos (también los cerrados o pagados de más),
        // por moneda: 'favor' = lo pagado de más (compensable), 'contra' = lo que aún se le debe.
        $saldosProveedor = Contrato::with(['pagosProveedor', 'compensacionesEntrantes', 'compensacionesSalientes'])
            ->whereIn('proveedor_id', $proveedorIds)
            ->get()
            ->groupBy('proveedor_id')
            ->map(fn ($ctrs) => $ctrs->groupBy(fn ($c) => $c->moneda ?? 'BOB')->map(fn ($g) => [
                'favor'  => round(-$g->sum(fn ($c) => min(0, $c->saldo_neto_proveedor)), 2),
                'contra' => round($g->sum(fn ($c) => max(0, $c->saldo_neto_proveedor)), 2),
            ]));

        return view('pagos.proveedores.pago_masivo', compact('contratos', 'cuentasPorProveedor', 'empresas', 'boletasPorContrato', 'saldosProveedor'));
    }

    public function pagoMasivoStore(Request $request)
    {
        // Un doble clic (o reenviar el formulario) creaba un segundo lote idéntico: cada
        // carga de la pantalla trae un código que el servidor acepta una sola vez.
        if (!$request->filled('_token_lote')
            || !\Illuminate\Support\Facades\Cache::add('pago_masivo_lote:' . $request->input('_token_lote'), true, now()->addDay())) {
            Alert::error('Pago masivo ya registrado', 'Este pago masivo ya se había enviado. Revise Tesorería → Lotes de pago antes de volver a generarlo.')->persistent(true);
            return redirect()->route('pagos.proveedores.pago_masivo');
        }

        $request->validate([
            'cuenta_origen_id' => 'required|exists:cuentas_empresa,id',
            'fecha_pago'       => 'required|date',
            'metodo_pago'      => 'required|in:transferencia,qr',
            'contrato_ids'     => 'required|array|min:1',
            'contrato_ids.*'   => 'exists:contratos,id',
            // Se recibe el monto exacto (el mismo del Excel del banco), no el %:
            // recalcular desde un % redondeado registraba montos distintos al transferido.
            'monto'            => 'required|array',
            'monto.*'          => 'nullable|numeric|min:0',
            'cuenta_destino'   => 'required|array',
            'cuenta_destino.*' => 'nullable|exists:cuentas_bancarias,id',
            'vouchers'         => 'nullable|array',
            'vouchers.*'       => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:5120',
            // Un contrato puede llegar como varios pagos reales al mismo monto/cuenta
            // (ej. dos transferencias de 400 y 600 en vez de una de 1000).
            'splits'           => 'nullable|array',
            'splits.*'         => 'array',
            'splits.*.*'       => 'numeric|min:0.01',
            'split_vouchers'   => 'nullable|array',
            'split_vouchers.*.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:5120',
            'boletas.*'        => $this->reglasBoleta(),
            'split_boletas.*.*' => $this->reglasBoleta(),
        ]);


        $cuentaOrigen = CuentaEmpresa::with('empresa')->findOrFail($request->cuenta_origen_id);
        $monedaPago   = $cuentaOrigen->moneda ?? 'BOB';
        $tipoCambio   = 1;

        // Calcular total a pagar y verificar saldo suficiente
        $totalAPagar = 0;
        foreach ($request->contrato_ids as $cid) {
            $totalAPagar += round((float) ($request->monto[$cid] ?? 0), 2);
        }
        // ponytail: bloqueo de saldo insuficiente comentado a pedido del cliente,
        // mientras se ponen al día con los pagos de este mes. Restaurar cuando corresponda.
        // if ($cuentaOrigen->saldo_actual < $totalAPagar) {
        //     return back()->withInput()->withErrors([
        //         'cuenta_origen_id' => "Saldo insuficiente. Disponible: {$monedaPago} " . number_format($cuentaOrigen->saldo_actual, 2) . ", requerido: {$monedaPago} " . number_format($totalAPagar, 2) . '.',
        //     ]);
        // }

        // Código provisional del lote (compartido por todos los pagos de este lote)
        $prefijo    = $request->metodo_pago === 'qr' ? 'QR' : 'TRANS';
        $codigoLote = $this->generarCodigoUnico($prefijo);

        $resumen = DB::transaction(function () use ($request, $monedaPago, $tipoCambio, $codigoLote) {
            $lote = LotePago::create([
                'tipo'               => 'proveedor',
                'estado'             => 'pendiente',
                'codigo_provisional' => $codigoLote,
                'fecha_pago'         => $request->fecha_pago,
                'metodo_pago'        => $request->metodo_pago,
                'cuenta_origen_id'   => $request->cuenta_origen_id,
                'observaciones'      => $request->observaciones ?: null,
                'created_by'         => auth()->id(),
            ]);

            $resumen = [];

            foreach ($request->contrato_ids as $contratoId) {
                $monto     = round((float) ($request->monto[$contratoId] ?? 0), 2);
                $ctaDestId = $request->cuenta_destino[$contratoId] ?? null;

                if ($monto <= 0 || !$ctaDestId) continue;

                $contrato = Contrato::with('proveedor')->find($contratoId);
                if (!$contrato) continue;

                $saldo = $contrato->saldo_pendiente_proveedor;
                if ($monto <= 0) continue;
                $pct   = $saldo > 0 ? round($monto / $saldo * 100, 2) : 0;

                $ctaDest = CuentaBancaria::with('banco')->find($ctaDestId);
                if (!$ctaDest) continue;

                // Dejar constancia de que el pago vino de un lote masivo, se hayan
                // escrito observaciones o no.
                $notaMasivo    = 'Pago realizado mediante pago masivo (lote ' . $codigoLote . ').';
                $observaciones = trim($request->observaciones ?: '') !== ''
                    ? trim($request->observaciones) . ' — ' . $notaMasivo
                    : $notaMasivo;

                $conceptoDetalle = ($contrato->proveedor->nombre ?? 'Proveedor');
                if ($contrato->numero_contrato) {
                    $conceptoDetalle .= ' - Contrato ' . $contrato->numero_contrato;
                }

                // Un contrato puede llegar como varios pagos reales (mismo monto total,
                // misma cuenta) en vez de una sola transferencia: se crea un PagoProveedor
                // por cada sub-monto, cada uno con su propio voucher.
                $splitsContrato = $request->input("splits.$contratoId");
                $montosAPagar = $splitsContrato
                    ? array_values(array_filter($splitsContrato, fn($m) => (float) $m > 0))
                    : [$monto];

                foreach ($montosAPagar as $idxSplit => $montoPago) {
                    $montoPago = round((float) $montoPago, 2);
                    // Si el pago cubre el saldo pendiente liquida el contrato; si no, es un adelanto.
                    // Con splits, solo el último puede llegar a liquidar (se evalúa contra el saldo restante).
                    $tipoPago = $montoPago >= round($saldo, 2) ? 'pago_final' : 'adelanto';
                    $saldo   -= $montoPago;

                    $voucherFile = $splitsContrato
                        ? $request->file("split_vouchers.$contratoId.$idxSplit")
                        : $request->file("vouchers.$contratoId");
                    $voucherPath = $voucherFile ? $voucherFile->store('vouchers_pago_proveedor', 'public') : null;

                    $pago = PagoProveedor::create([
                        'lote_pago_id'       => $lote->id,
                        'contrato_id'        => $contratoId,
                        'tipo_pago'          => $tipoPago,
                        'monto'              => $montoPago,
                        'moneda_pago'        => $monedaPago,
                        'tipo_cambio'        => $tipoCambio,
                        'fecha_pago'         => $request->fecha_pago,
                        'metodo_pago'        => $request->metodo_pago,
                        'codigo_seguimiento' => $codigoLote,
                        'numero_boleta'      => ($splitsContrato
                            ? $request->input("split_boletas.$contratoId.$idxSplit")
                            : $request->input("boletas.$contratoId")) ?: null,
                        'cuenta_origen_id'   => $request->cuenta_origen_id,
                        'cuenta_destino_id'  => $ctaDest->id,
                        'voucher'            => $voucherPath,
                        'observaciones'      => $observaciones,
                        'created_by'         => auth()->id(),
                        'updated_by'         => auth()->id(),
                    ]);

                    // El movimiento de tesorería (y el descuento del saldo de la cuenta) se
                    // crea al confirmar el lote, no aquí: hasta entonces el pago es solo una
                    // orden generada, no una transferencia que el banco ya haya ejecutado.

                    $resumen[] = [
                        'proveedor'      => $contrato->proveedor->nombre ?? '—',
                        'contrato'       => $contrato->numero_contrato ?? '#' . $contrato->id,
                        'porcentaje'     => $pct,
                        'monto'          => $montoPago,
                        'moneda'         => $monedaPago,
                        'cuenta_destino' => ($ctaDest->banco->nombre ?? '') . ' ' . $ctaDest->numero_cuenta,
                    ];
                }
            }

            return $resumen;
        });

        if (empty($resumen)) {
            Alert::warning('Sin pagos', 'No se registró ningún pago. Verifique los montos y cuentas seleccionadas.');
            return back()->withInput();
        }

        $total = collect($resumen)->sum('monto');

        // Resumen como tabla: en una sola línea separada por "|" era ilegible
        $filas = collect($resumen)->map(function ($r) {
            $prov = e($r['proveedor']);
            $ctr  = e($r['contrato']);
            $cta  = e($r['cuenta_destino']);
            $mto  = $r['moneda'] . ' ' . number_format($r['monto'], 2, ',', '.');
            $pct  = rtrim(rtrim(number_format($r['porcentaje'], 2, ',', '.'), '0'), ',');

            return "<tr>
                <td style='padding:6px 8px;border-bottom:1px solid #eee'>
                    <strong>{$prov}</strong><br>
                    <span style='color:#6c757d;font-size:.85em'>{$ctr}</span>
                </td>
                <td style='padding:6px 8px;border-bottom:1px solid #eee;text-align:right;white-space:nowrap'>
                    <strong>{$mto}</strong><br>
                    <span style='color:#6c757d;font-size:.85em'>{$pct}% del saldo</span>
                </td>
                <td style='padding:6px 8px;border-bottom:1px solid #eee;font-size:.85em;color:#495057'>{$cta}</td>
            </tr>";
        })->implode('');

        $totalFmt = $monedaPago . ' ' . number_format($total, 2, ',', '.');
        $cantidad = count($resumen);

        $html = "
            <div style='text-align:left'>
                <div style='background:#f8f9fa;border-radius:6px;padding:10px;margin-bottom:12px;display:flex;justify-content:space-between;gap:12px'>
                    <span>{$cantidad} pago(s) registrado(s)</span>
                    <strong style='color:#198754'>Total: {$totalFmt}</strong>
                </div>
                <table style='width:100%;border-collapse:collapse;font-size:.9rem'>
                    <thead>
                        <tr style='background:#e9ecef'>
                            <th style='padding:6px 8px;text-align:left'>Proveedor / Contrato</th>
                            <th style='padding:6px 8px;text-align:right'>Monto</th>
                            <th style='padding:6px 8px;text-align:left'>Cuenta destino</th>
                        </tr>
                    </thead>
                    <tbody>{$filas}</tbody>
                </table>
            </div>";

        Alert::success('Pagos registrados', $html)->toHtml()->width('46rem')->persistent(true);

        return redirect()->route('pagos.proveedores.index');
    }

    // API: cuentas bancarias del proveedor para cuenta destino
    public function cuentasProveedor(Request $request)
    {
        $proveedorId = $request->proveedor_id;
        if (!$proveedorId) return response()->json([]);

        $cuentas = CuentaBancaria::with('banco')
            ->whereNull('deleted_at')
            ->where('titular_id', $proveedorId)
            ->where('titular_type', 'App\Models\Proveedor')
            ->get()
            ->map(function ($c) {
                $label = '';
                if ($c->nombre_titular_cuenta) {
                    $rel    = $c->tipo_relacion ? " ({$c->tipo_relacion})" : '';
                    $label .= "👤 {$c->nombre_titular_cuenta}{$rel} — ";
                }
                $label .= $c->banco->nombre . ' ' . $c->numero_cuenta;
                if ($c->alias) $label .= " ({$c->alias})";
                $label .= " [{$c->moneda}]";
                return ['id' => $c->id, 'label' => $label];
            });

        return response()->json($cuentas);
    }
}
