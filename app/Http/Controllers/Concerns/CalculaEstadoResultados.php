<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Controllers\ContabilidadController as C;
use App\Models\GastoExtra;
use App\Models\Movimiento;
use App\Models\Parametro;
use Illuminate\Support\Collection;

// Cálculo del Estado de Resultados (criterio de caja), compartido por el Estado de
// Resultados, la vista mensual, el detalle de líneas y el Balance General.
trait CalculaEstadoResultados
{
    protected function utilidadNeta(string $desde, string $hasta, $empresaId): float
    {
        return $this->armar($this->clasificar($this->movimientos($desde, $hasta, $empresaId)), ['total'], fn ($m) => ['total'])
            ['totales']['utilidad_neta']['total'];
    }

    protected function movimientos(string $desde, string $hasta, $empresaId): Collection
    {
        return Movimiento::with('cuentaEmpresa.empresa')
            ->whereBetween('fecha', [$desde, $hasta])
            ->when($empresaId, fn ($q) => $q->whereHas('cuentaEmpresa', fn ($c) => $c->where('empresa_id', $empresaId)))
            ->get();
    }

    // Único lugar que decide a qué sección y línea del Estado de Resultados va cada
    // movimiento. Un cobro a clientes se parte en dos: 87% ingreso y 13% IVA (fuera del resultado).
    protected function clasificar(Collection $movimientos): Collection
    {
        // El movimiento de un gasto extra solo dice "gasto_extra"; la categoría real
        // (SUELDOS, LUZ, DIVIDENDOS...) está en el gasto que lo originó.
        $categoriaDeGasto = GastoExtra::withTrashed()
            ->whereIn('id', $movimientos->where('categoria', 'gasto_extra')->pluck('origen_id'))
            ->pluck('categoria', 'id');

        $clasificaciones = Parametro::whereIn('tipo', ['categoria_gasto_extra', 'categoria_movimiento'])
            ->get(['tipo', 'valor', 'clasificacion_contable'])
            ->mapWithKeys(fn ($p) => [$p->tipo . '|' . $this->normalizar($p->valor) => $p->clasificacion_contable]);

        return $movimientos->flatMap(function ($m) use ($categoriaDeGasto, $clasificaciones) {
            $monto     = (float) $m->monto_bolivianos;
            $esIngreso = $m->tipo === 'ingreso';
            $ubicar    = function (string $seccion, string $linea, bool $sinClasificar = false, ?float $importe = null) use ($m, $monto, $esIngreso) {
                $m->seccion        = $seccion;
                $m->linea          = $linea;
                $m->sin_clasificar = $sinClasificar;
                // "Fuera del resultado" lleva signo (entradas +, salidas −); el resto, el monto tal cual.
                $m->importe = $importe ?? ($seccion === 'fuera' && !$esIngreso ? -$monto : $monto);
                return [$m];
            };

            switch ($m->categoria) {
                case 'pago_cliente':
                case 'anticipo_cliente':
                    $iva = $m->replicate();
                    $iva->seccion        = 'fuera';
                    $iva->linea          = 'IVA débito fiscal (13% de lo cobrado a clientes)';
                    $iva->sin_clasificar = false;
                    $iva->importe        = round($monto * C::IVA, 2);
                    $linea = $m->categoria === 'pago_cliente' ? 'Ventas cobradas a clientes (87%)' : 'Anticipos de clientes (87%)';
                    // Ingreso = cobrado − IVA (no 87% redondeado aparte), para que los dos sumen exacto lo cobrado.
                    return array_merge($ubicar('ingresos', $linea, false, $monto - $iva->importe), [$iva]);
                case 'pago_proveedor':       return $ubicar('costos', 'Pagos a proveedores (chatarra)');
                case 'pago_camion':          return $ubicar('costos', 'Fletes (pagos a camiones)');
                case 'mantenimiento_camion': return $ubicar('gastos', 'Mantenimiento de camiones');
                case 'pago_sueldo':          return $ubicar('gastos', 'Sueldos');
                case 'prestamo_otorgado':
                case 'prestamo_recibido':
                case 'devolucion_prestamo':
                    // Préstamos entre cuentas propias: mueven dinero, no generan ganancia ni pérdida.
                    return $ubicar('fuera', 'Préstamos internos — ' . ($esIngreso ? 'entradas' : 'salidas'));
                case 'otro':
                    return $esIngreso ? $ubicar('ingresos', 'Otros ingresos') : $ubicar('gastos', 'Otros egresos');
            }

            if ($m->categoria === 'gasto_extra') {
                $nombre = $this->normalizar($categoriaDeGasto[$m->origen_id] ?? 'SIN CATEGORÍA');
                $clase  = $clasificaciones['categoria_gasto_extra|' . $nombre] ?? null;
            } else { // categoría personalizada de un movimiento manual
                $nombre = $this->normalizar($m->categoria);
                $clase  = $clasificaciones['categoria_movimiento|' . $nombre] ?? null;
            }

            // Lo que no tiene clasificación se cuenta como gasto operativo (igual
            // que los reportes actuales), pero marcado para que se vea que falta decidirlo.
            return match (true) {
                $clase === 'no_resultado' => $ubicar('fuera', $nombre),
                $esIngreso                => $ubicar('ingresos', $nombre, $clase === null),
                $clase === 'costo'        => $ubicar('costos', $nombre),
                $clase === 'impuesto'     => $ubicar('impuestos', $nombre),
                $clase === 'gasto'        => $ubicar('gastos', $nombre),
                default                   => $ubicar('gastos', $nombre, true),
            };
        });
    }

    // Suma los movimientos clasificados por sección, línea y columna (el periodo
    // completo, o cada mes + total), y calcula totales y utilidades por columna.
    protected function armar(Collection $clasificados, array $columnas, callable $columnasDe): array
    {
        $secciones = array_fill_keys(array_merge(array_keys(C::SECCIONES), ['fuera']), []);

        foreach ($clasificados as $m) {
            foreach ($columnasDe($m) as $col) {
                $secciones[$m->seccion][$m->linea]['montos'][$col] = ($secciones[$m->seccion][$m->linea]['montos'][$col] ?? 0) + $m->importe;
            }
            $secciones[$m->seccion][$m->linea]['sin_clasificar'] = $m->sin_clasificar;
        }

        foreach ($secciones as &$lineas) {
            uasort($lineas, fn ($a, $b) => abs($b['montos']['total']) <=> abs($a['montos']['total']));
        }
        unset($lineas);

        $totales = [];
        foreach (array_keys(C::SECCIONES) as $s) {
            foreach ($columnas as $col) {
                $totales[$s][$col] = array_sum(array_map(fn ($l) => $l['montos'][$col] ?? 0, $secciones[$s]));
            }
        }
        foreach ($columnas as $col) {
            $totales['utilidad_bruta'][$col] = $totales['ingresos'][$col] - $totales['costos'][$col];
            $totales['utilidad_neta'][$col]  = $totales['utilidad_bruta'][$col] - $totales['gastos'][$col] - $totales['impuestos'][$col];
        }

        $sinClasificar = collect($secciones)->flatMap(fn ($l) => $l)->filter(fn ($l) => $l['sin_clasificar']);

        return [
            'secciones'          => $secciones,
            'totales'            => $totales,
            'sinClasificarMonto' => $sinClasificar->sum(fn ($l) => $l['montos']['total']),
            'sinClasificarCant'  => $sinClasificar->count(),
        ];
    }

    protected function normalizar(?string $valor): string
    {
        return mb_strtoupper(trim((string) $valor));
    }
}
