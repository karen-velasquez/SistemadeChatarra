<?php

namespace App\Http\Controllers;

use App\Exports\ArrayExport;
use App\Models\Empresa;
use App\Models\GastoExtra;
use App\Models\Movimiento;
use App\Models\Parametro;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use RealRashid\SweetAlert\Facades\Alert;

// Módulo contable básico, de gestión (sin plan de cuentas ni doble partida):
// usa la tabla movimientos de Tesorería como libro diario, criterio de CAJA
// (un ingreso o gasto cuenta cuando el dinero entra o sale de una cuenta).
class ContabilidadController extends Controller
{
    use Concerns\CalculaEstadoResultados;

    // Del total facturado (cobrado) a clientes, solo el 87% es ingreso de la empresa:
    // el 13% es IVA débito fiscal, que se le debe a Impuestos.
    public const IVA = 0.13;

    public const CLASIFICACIONES = [
        'costo'        => 'Costo de operación',
        'gasto'        => 'Gasto operativo',
        'impuesto'     => 'Impuesto',
        'no_resultado' => 'No afecta resultados (préstamo, dividendo, transferencia)',
    ];

    public const SECCIONES = [
        'ingresos'  => 'Ingresos',
        'costos'    => 'Costo de operación',
        'gastos'    => 'Gastos operativos',
        'impuestos' => 'Impuestos',
    ];

    public const MESES = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    // Categorías personalizables por el usuario (Parámetros) que se clasifican a mano.
    private const TIPOS_CATEGORIA = [
        'categoria_gasto_extra' => 'Gasto Extra',
        'categoria_movimiento'  => 'Movimiento manual',
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function estadoResultados(Request $request)
    {
        $desde     = $request->input('desde', now()->startOfYear()->format('Y-m-d'));
        $hasta     = $request->input('hasta', now()->format('Y-m-d'));
        $empresaId = $request->input('empresa_id');

        $resultado = $this->armar(
            $this->clasificar($this->movimientos($desde, $hasta, $empresaId)),
            ['total'],
            fn ($m) => ['total']
        );

        return view('contabilidad.estado_resultados', $resultado + [
            'desde'     => $desde,
            'hasta'     => $hasta,
            'empresaId' => $empresaId,
            'empresas'  => Empresa::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function mensual(Request $request)
    {
        $anio      = (int) $request->input('anio', now()->year);
        $empresaId = $request->input('empresa_id');

        return view('contabilidad.mensual', $this->datosMensual($anio, $empresaId) + [
            'anio'      => $anio,
            'anios'     => $this->aniosDisponibles(),
            'empresaId' => $empresaId,
            'empresas'  => Empresa::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function exportarMensual(Request $request)
    {
        $anio      = (int) $request->input('anio', now()->year);
        $empresaId = $request->input('empresa_id');
        $d         = $this->datosMensual($anio, $empresaId);
        $cols      = array_merge(array_keys(self::MESES), ['total']);

        $filas = [];
        $tipos = [];
        $fila  = function (string $concepto, array $montos, string $tipo) use (&$filas, &$tipos, $cols) {
            $filas[] = array_merge([$concepto], array_map(fn ($c) => round($montos[$c] ?? 0, 2), $cols));
            $tipos[] = $tipo;
        };

        foreach (self::SECCIONES as $clave => $titulo) {
            $filas[] = [mb_strtoupper($titulo)];
            $tipos[] = 'seccion';
            foreach ($d['secciones'][$clave] as $linea => $dato) {
                $fila('   ' . $linea . ($dato['sin_clasificar'] ? ' (sin clasificar)' : ''), $dato['montos'], 'dato');
            }
            $fila('Total ' . mb_strtolower($titulo), $d['totales'][$clave], 'total');
            if ($clave === 'costos') {
                $fila('UTILIDAD BRUTA', $d['totales']['utilidad_bruta'], 'total');
            }
        }
        $fila('UTILIDAD NETA', $d['totales']['utilidad_neta'], 'total');

        if (!empty($d['secciones']['fuera'])) {
            $filas[] = ['FUERA DEL RESULTADO (préstamos, dividendos, transferencias)'];
            $tipos[] = 'seccion';
            foreach ($d['secciones']['fuera'] as $linea => $dato) {
                $fila('   ' . $linea, $dato['montos'], 'dato');
            }
        }

        $filtros = [
            'Año'      => $anio,
            'Empresa'  => $empresaId ? (Empresa::find($empresaId)->nombre ?? $empresaId) : 'Todas',
            'Criterio' => 'Caja (montos en Bs)',
        ];
        $columnas     = array_merge(['Concepto'], array_values(self::MESES), ['Total']);
        $tiposColumna = array_merge(['texto'], array_fill(0, 13, 'numero'));

        return Excel::download(
            new ArrayExport('Estado de Resultados ' . $anio, $filtros, $columnas, $filas, [], $tiposColumna, $tipos),
            'estado_resultados_' . $anio . '.xlsx'
        );
    }

    // Lista los movimientos que forman una línea del Estado de Resultados (se abre en un modal).
    public function detalle(Request $request)
    {
        $data = $request->validate([
            'desde'      => 'required|date',
            'hasta'      => 'required|date',
            'empresa_id' => 'nullable|integer',
            'seccion'    => 'required|string',
            'linea'      => 'required|string',
        ]);

        $movimientos = $this->clasificar($this->movimientos($data['desde'], $data['hasta'], $data['empresa_id'] ?? null))
            ->filter(fn ($m) => $m->seccion === $data['seccion'] && $m->linea === $data['linea'])
            ->sortBy('fecha')
            ->values();

        return view('contabilidad._detalle', [
            'movimientos' => $movimientos,
            'linea'       => $data['linea'],
            'desde'       => $data['desde'],
            'hasta'       => $data['hasta'],
        ]);
    }

    public function clasificacion()
    {
        $resumen = fn ($query) => $query
            ->selectRaw('UPPER(TRIM(categoria)) AS cat, COUNT(*) AS n, SUM(monto_bolivianos) AS total')
            ->groupBy('cat')->get()->keyBy('cat');

        $usos = [
            'categoria_gasto_extra' => $resumen(GastoExtra::where('estado', 'PAGADO')),
            'categoria_movimiento'  => $resumen(Movimiento::query()),
        ];

        // Primero las que faltan clasificar, y entre ellas las de más dinero: así el
        // cliente responde primero lo que más mueve el resultado.
        $categorias = Parametro::whereIn('tipo', array_keys(self::TIPOS_CATEGORIA))
            ->get()
            ->map(function ($p) use ($usos) {
                $uso = $usos[$p->tipo][$this->normalizar($p->valor)] ?? null;
                $p->usos     = (int) ($uso->n ?? 0);
                $p->total_bs = (float) ($uso->total ?? 0);
                return $p;
            })
            ->sortByDesc(fn ($p) => [is_null($p->clasificacion_contable), $p->total_bs])
            ->values();

        return view('contabilidad.clasificacion', [
            'categorias'      => $categorias,
            'clasificaciones' => self::CLASIFICACIONES,
            'tipos'           => self::TIPOS_CATEGORIA,
        ]);
    }

    public function guardarClasificacion(Request $request)
    {
        $data = $request->validate([
            'clasificacion'   => 'array',
            'clasificacion.*' => ['nullable', Rule::in(array_keys(self::CLASIFICACIONES))],
        ]);

        $nuevas = $data['clasificacion'] ?? [];

        // Uno por uno (no un update masivo) para que quede en la auditoría de Parámetros.
        Parametro::whereIn('tipo', array_keys(self::TIPOS_CATEGORIA))
            ->whereKey(array_keys($nuevas))
            ->get()
            ->each(function ($p) use ($nuevas) {
                $valor = $nuevas[$p->id] ?: null;
                if ($p->clasificacion_contable !== $valor) {
                    $p->update(['clasificacion_contable' => $valor]);
                }
            });

        Alert::success('Guardado', 'Clasificación contable actualizada.');
        return redirect()->route('contabilidad.clasificacion');
    }

    private function datosMensual(int $anio, $empresaId): array
    {
        return $this->armar(
            $this->clasificar($this->movimientos("{$anio}-01-01", "{$anio}-12-31", $empresaId)),
            array_merge(array_keys(self::MESES), ['total']),
            fn ($m) => [(int) $m->fecha->month, 'total']
        );
    }

    private function aniosDisponibles(): array
    {
        $primero = Movimiento::min('fecha');
        $desde   = $primero ? (int) substr($primero, 0, 4) : now()->year;
        return range(now()->year, min($desde, now()->year));
    }
}
