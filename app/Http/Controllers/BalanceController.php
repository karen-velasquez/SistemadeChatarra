<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use App\Models\ContratoCamion;
use App\Models\CuentaEmpresa;
use App\Models\Empresa;
use App\Models\Movimiento;
use App\Models\PlanCuenta;
use App\Models\RegistroPatrimonio;
use App\Models\Tramo;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Balance General por empresa a una fecha de corte, con los códigos del PUCT.
// No es contabilidad de doble partida: cada cuenta se calcula con lo que el sistema
// ya registra (tesorería, entregas, contratos, fletes) y el patrimonio registrado a mano.
// Las cuentas usadas son una propuesta provisional, pendiente de revisión del contador.
class BalanceController extends Controller
{
    use Concerns\CalculaEstadoResultados;

    private const BANCOS               = '1.1.1.002';
    private const CUENTAS_POR_COBRAR   = '1.1.2.001';
    private const ANTICIPOS_POR_COBRAR = '1.1.2.011';
    private const CUENTAS_POR_PAGAR    = '2.1.2.001';
    private const INGRESOS_DIFERIDOS   = '2.1.6.001';
    private const UTILIDAD_GESTION     = '3.1.4.001.001';
    private const PERDIDA_GESTION      = '3.1.4.002.001';

    private string $corte;
    private Collection $tc;
    private array $monedasUsadas = [];
    private array $monedasSinTc = [];
    private array $analiticas = [];   // código de cuenta principal => [[nombre, monto], ...]
    private array $directos = [];     // código del PUCT => monto (patrimonio y resultado)

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $empresas    = Empresa::orderBy('nombre')->get(['id', 'nombre']);
        $empresaId   = (int) ($request->input('empresa_id') ?: $empresas->first()?->id);
        $this->corte = $request->input('corte', now()->format('Y-m-d'));
        $this->tc    = $this->tiposDeCambioSugeridos()->merge(
            collect((array) $request->input('tc', []))->filter(fn ($v) => is_numeric($v) && $v > 0)->map(fn ($v) => (float) $v)
        );

        $this->bancos($empresaId);
        $this->clientes($empresaId);
        $sinEmpresa = $this->proveedoresYFletes($empresaId);
        $this->patrimonio($empresaId);

        [$filas, $totales] = $this->armarFilas();
        $diferencia = ($totales['1'] ?? 0) - ($totales['2'] ?? 0) - ($totales['3'] ?? 0);

        return view('contabilidad.balance', [
            'empresas'     => $empresas,
            'empresaId'    => $empresaId,
            'corte'        => $this->corte,
            'filas'        => $filas,
            'activo'       => $totales['1'] ?? 0,
            'pasivo'       => $totales['2'] ?? 0,
            'patrimonio'   => $totales['3'] ?? 0,
            'diferencia'   => $diferencia,
            'monedas'      => collect(array_keys($this->monedasUsadas))->mapWithKeys(fn ($m) => [$m => $this->tc[$m] ?? null]),
            'monedasSinTc' => $this->monedasSinTc,
            'sinEmpresa'   => $sinEmpresa,
            'hayPatrimonio' => RegistroPatrimonio::where('empresa_id', $empresaId)->exists(),
        ]);
    }

    // 1.1.1.002 BANCOS: saldo de cada cuenta de la empresa a la fecha de corte.
    private function bancos(int $empresaId): void
    {
        $netos = Movimiento::where('fecha', '<=', $this->corte)
            ->selectRaw("cuenta_empresa_id, SUM(CASE WHEN tipo = 'ingreso' THEN monto_bolivianos ELSE -monto_bolivianos END) AS neto")
            ->groupBy('cuenta_empresa_id')
            ->pluck('neto', 'cuenta_empresa_id');

        CuentaEmpresa::where('empresa_id', $empresaId)->whereNull('deleted_at')->orderBy('id')->get()
            ->each(fn ($c) => $this->analitica(self::BANCOS, $c->nombre_cuenta, (float) $c->saldo_inicial + (float) ($netos[$c->id] ?? 0)));
    }

    // Lo que cada cliente debe por entregas facturadas por esta empresa (1.1.2.001), o lo que
    // pagó por adelantado (2.1.6.001). Incluye el 13% de IVA: el cliente debe la factura completa.
    private function clientes(int $empresaId): void
    {
        $pagosHastaCorte = fn ($q) => $q->whereNull('deleted_at')->where('fecha_pago', '<=', $this->corte);

        $tramos = Tramo::with(['cliente:id,nombre', 'pagosCliente' => $pagosHastaCorte])
            ->where('activo', true)
            ->whereNotNull('cliente_id')
            ->where('empresa_facturadora_id', $empresaId)
            ->where(fn ($q) => $q
                ->where(fn ($e) => $e->where('estado', 'Entregado')->whereDate('fecha_llegada', '<=', $this->corte))
                ->orWhereHas('pagosCliente', $pagosHastaCorte))
            ->get();

        $porCliente = [];
        foreach ($tramos as $t) {
            $entregado = $t->estado === 'Entregado' && $t->fecha_llegada && $t->fecha_llegada->format('Y-m-d') <= $this->corte;
            $moneda    = $t->moneda_venta ?? 'BOB';
            $saldo     = $this->aBs(($entregado ? $t->monto_deuda_cliente : 0) - $this->pagadoEn($t->pagosCliente, $moneda), $moneda);
            if ($saldo !== null) {
                $nombre = $t->cliente->nombre ?? 'SIN CLIENTE';
                $porCliente[$nombre] = ($porCliente[$nombre] ?? 0) + $saldo;
            }
        }

        ksort($porCliente);
        foreach (array_filter($porCliente, fn ($s) => abs($s) >= 0.005) as $nombre => $saldo) {
            $saldo > 0
                ? $this->analitica(self::CUENTAS_POR_COBRAR, $nombre, $saldo)
                : $this->analitica(self::INGRESOS_DIFERIDOS, 'Anticipo de ' . $nombre, -$saldo);
        }
    }

    // Deuda con proveedores (pactado − pagado, 2.1.2.001) y fletes por pagar. Lo pagado de
    // más es un anticipo (1.1.2.011). Contratos y fletes no tienen empresa: se asignan a la
    // que más pagos les hizo; si no tienen pagos, a la que facturó sus entregas.
    private function proveedoresYFletes(int $empresaId): array
    {
        $sinEmpresa = ['cantidad' => 0, 'monto' => 0.0];

        $empresaDeContrato = $this->empresaPorMayoria(
            DB::table('pagos_proveedor as p')->join('cuentas_empresa as c', 'c.id', '=', 'p.cuenta_origen_id')
                ->whereNull('p.deleted_at')->select('p.contrato_id as id', 'c.empresa_id'),
            DB::table('tramos as t')->join('contrato_camiones as cc', 'cc.id', '=', 't.contrato_camion_id')
                ->whereNotNull('t.empresa_facturadora_id')->select('cc.contrato_id as id', 't.empresa_facturadora_id as empresa_id'),
        );

        $pagosHastaCorte = fn ($q) => $q->whereNull('deleted_at')->where('fecha_pago', '<=', $this->corte);

        $porProveedor = [];
        // Las compensaciones trasladan saldo entre contratos del mismo proveedor (ya en la moneda del contrato).
        $compHastaCorte = fn ($q) => $q->whereDate('fecha', '<=', $this->corte);

        Contrato::with(['proveedor:id,nombre', 'pagosProveedor' => $pagosHastaCorte,
                'compensacionesEntrantes' => $compHastaCorte, 'compensacionesSalientes' => $compHastaCorte])
            ->whereNotNull('proveedor_id')
            ->where(fn ($q) => $q->whereDate('fecha_inicio', '<=', $this->corte)->orWhereHas('pagosProveedor', $pagosHastaCorte))
            ->get()
            ->each(function ($c) use ($empresaDeContrato, $empresaId, &$porProveedor, &$sinEmpresa) {
                $empresa = $empresaDeContrato[$c->id] ?? null;
                if ($empresa !== null && $empresa !== $empresaId) return;

                $moneda  = $c->moneda ?? 'BOB';
                $pactado = $c->fecha_inicio && $c->fecha_inicio->format('Y-m-d') <= $this->corte ? (float) $c->monto_total : 0;
                $saldo   = $pactado - $this->pagadoEn($c->pagosProveedor, $moneda)
                    - $c->compensacionesEntrantes->sum('monto') + $c->compensacionesSalientes->sum('monto');
                if (abs($saldo) < 0.005) return;

                if ($empresa === null) {
                    $this->contarSinEmpresa($sinEmpresa, $saldo, $moneda);
                    return;
                }
                $saldo = $this->aBs($saldo, $moneda);
                if ($saldo === null) return;
                $nombre = $c->proveedor->nombre ?? 'SIN PROVEEDOR';
                $porProveedor[$nombre] = ($porProveedor[$nombre] ?? 0) + $saldo;
            });

        ksort($porProveedor);
        foreach (array_filter($porProveedor, fn ($s) => abs($s) >= 0.005) as $nombre => $saldo) {
            $saldo > 0
                ? $this->analitica(self::CUENTAS_POR_PAGAR, $nombre, $saldo)
                : $this->analitica(self::ANTICIPOS_POR_COBRAR, 'Anticipo a proveedor ' . $nombre, -$saldo);
        }

        $empresaDeFlete = $this->empresaPorMayoria(
            DB::table('pagos_camion as p')->join('cuentas_empresa as c', 'c.id', '=', 'p.cuenta_origen_id')
                ->whereNull('p.deleted_at')->select('p.contrato_camion_id as id', 'c.empresa_id'),
        );

        $porPagar = 0.0;
        $anticipos = 0.0;
        ContratoCamion::with(['pagos' => $pagosHastaCorte])
            ->where('activo', true)
            ->where(fn ($q) => $q->whereDate('fecha_asignacion', '<=', $this->corte)->orWhereHas('pagos', $pagosHastaCorte))
            ->get()
            ->each(function ($cc) use ($empresaDeFlete, $empresaDeContrato, $empresaId, &$porPagar, &$anticipos, &$sinEmpresa) {
                $empresa = $empresaDeFlete[$cc->id] ?? $empresaDeContrato[$cc->contrato_id] ?? null;
                if ($empresa !== null && $empresa !== $empresaId) return;

                $moneda   = $cc->moneda_flete ?? 'BOB';
                $acordado = $cc->fecha_asignacion && $cc->fecha_asignacion->format('Y-m-d') <= $this->corte ? $cc->monto_neto : 0;
                $saldo    = $acordado - $this->pagadoEn($cc->pagos, $moneda);
                if (abs($saldo) < 0.005) return;

                if ($empresa === null) {
                    $this->contarSinEmpresa($sinEmpresa, $saldo, $moneda);
                    return;
                }
                $saldo = $this->aBs($saldo, $moneda);
                if ($saldo === null) return;
                if ($saldo > 0) {
                    $porPagar += $saldo;
                } else {
                    $anticipos -= $saldo;
                }
            });

        if ($porPagar > 0) $this->analitica(self::CUENTAS_POR_PAGAR, 'FLETES POR PAGAR (transportistas)', $porPagar);
        if ($anticipos > 0) $this->analitica(self::ANTICIPOS_POR_COBRAR, 'Anticipos a transportistas', $anticipos);

        return $sinEmpresa;
    }

    // Clase 3: lo registrado a mano + la utilidad o pérdida de la gestión (del 1 de enero a la fecha de corte).
    private function patrimonio(int $empresaId): void
    {
        RegistroPatrimonio::where('empresa_id', $empresaId)->where('fecha', '<=', $this->corte)->get()
            ->each(fn ($r) => $this->directos[$r->cuenta_codigo] = ($this->directos[$r->cuenta_codigo] ?? 0) + $r->monto);

        $resultado = $this->utilidadNeta(substr($this->corte, 0, 4) . '-01-01', $this->corte, $empresaId);
        if (abs($resultado) >= 0.005) {
            $this->directos[$resultado >= 0 ? self::UTILIDAD_GESTION : self::PERDIDA_GESTION] = $resultado;
        }
    }

    // Arma las filas del balance: cada cuenta del PUCT con saldo (sumando hacia arriba
    // subgrupos, grupos y clases) y, debajo de su cuenta principal, las analíticas del sistema.
    private function armarFilas(): array
    {
        $plan    = PlanCuenta::where(fn ($q) => $q->where('codigo', 'like', '1%')->orWhere('codigo', 'like', '2%')->orWhere('codigo', 'like', '3%'))
            ->get(['codigo', 'nombre', 'nivel', 'padre'])->keyBy('codigo');
        $totales = [];
        $sumar   = function (?string $codigo, float $monto) use (&$totales, $plan) {
            while ($codigo) {
                $totales[$codigo] = ($totales[$codigo] ?? 0) + $monto;
                $codigo = $plan[$codigo]->padre ?? null;
            }
        };

        $filas = [];
        foreach ($this->analiticas as $cuentaPrincipal => $lineas) {
            foreach (array_values($lineas) as $i => [$nombre, $monto]) {
                if (abs($monto) < 0.005) continue;
                $sumar($cuentaPrincipal, $monto);
                $filas[] = ['codigo' => $cuentaPrincipal . '.' . str_pad($i + 1, 3, '0', STR_PAD_LEFT), 'nombre' => $nombre, 'nivel' => 5, 'monto' => $monto];
            }
        }
        foreach ($this->directos as $codigo => $monto) {
            $sumar($codigo, $monto);
        }

        foreach ($totales as $codigo => $monto) {
            if (abs($monto) >= 0.005 && isset($plan[$codigo])) {
                $filas[] = ['codigo' => $codigo, 'nombre' => $plan[$codigo]->nombre, 'nivel' => $plan[$codigo]->nivel, 'monto' => $monto];
            }
        }

        usort($filas, fn ($a, $b) => PlanCuenta::compararCodigos($a['codigo'], $b['codigo']));

        return [$filas, $totales];
    }

    // Un saldo sin empresa no pertenece a ningún balance: solo se cuenta para el aviso, y no
    // marca su moneda como "falta tipo de cambio" (si no, el aviso saldría en todas las empresas).
    private function contarSinEmpresa(array &$sinEmpresa, float $saldo, string $moneda): void
    {
        $sinEmpresa['cantidad']++;
        $sinEmpresa['monto'] += $moneda === 'BOB' ? $saldo : $saldo * ($this->tc[$moneda] ?? 0);
    }

    private function analitica(string $cuentaPrincipal, string $nombre, float $monto): void
    {
        $this->analiticas[$cuentaPrincipal][] = [$nombre, $monto];
    }

    // Igual que los accessors de Contrato/ContratoCamion/Tramo, pero sobre pagos ya
    // filtrados a la fecha de corte.
    private function pagadoEn(Collection $pagos, string $moneda): float
    {
        return (float) $pagos->sum(function ($p) use ($moneda) {
            $monto = (float) $p->monto;
            $tc    = (float) $p->tipo_cambio ?: 1;
            if (($p->moneda_pago ?? 'BOB') === $moneda) return $monto;
            if ($moneda !== 'BOB' && ($p->moneda_pago ?? 'BOB') === 'BOB') return $tc > 0 ? $monto / $tc : 0;
            return round($monto * $tc, 2);
        });
    }

    // null si falta el tipo de cambio de esa moneda (la deuda queda fuera y se avisa en pantalla).
    private function aBs(float $monto, string $moneda): ?float
    {
        if ($moneda === 'BOB') return $monto;
        $this->monedasUsadas[$moneda] = true;
        if (empty($this->tc[$moneda])) {
            $this->monedasSinTc[$moneda] = ($this->monedasSinTc[$moneda] ?? 0) + 1;
            return null;
        }
        return $monto * $this->tc[$moneda];
    }

    // Último tipo de cambio usado en Tesorería para cada moneda extranjera.
    private function tiposDeCambioSugeridos(): Collection
    {
        return Movimiento::where('moneda', '!=', 'BOB')->where('tipo_cambio', '>', 0)
            ->orderBy('fecha')->get(['moneda', 'tipo_cambio'])
            ->pluck('tipo_cambio', 'moneda')->map(fn ($v) => (float) $v);
    }

    // Para registros sin empresa propia (contratos, fletes): la empresa que más aparece
    // en cada fuente, en orden; la primera fuente que tiene dato manda.
    private function empresaPorMayoria(Builder ...$fuentes): array
    {
        $resultado = [];
        foreach ($fuentes as $fuente) {
            foreach ($fuente->get()->groupBy('id') as $id => $filas) {
                $resultado[$id] ??= (int) $filas->countBy('empresa_id')->sortDesc()->keys()->first();
            }
        }
        return $resultado;
    }
}
