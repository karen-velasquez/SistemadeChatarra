@extends('layouts.app')
@section('titulo', 'Balance General')

@php
    $bs = fn ($n) => number_format($n, 2, ',', '.');
    $estiloNivel = [
        1 => 'table-primary fw-bold text-uppercase',
        2 => 'fw-bold',
        3 => 'fw-semibold',
        4 => '',
        5 => 'small text-muted',
    ];
    $nombreEmpresa = $empresas->firstWhere('id', $empresaId)->nombre ?? '';
@endphp

@section('content')
<div class="pagetitle">
    <h1>BALANCE GENERAL</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
            <li class="breadcrumb-item">Contabilidad</li>
            <li class="breadcrumb-item active">Balance General</li>
        </ol>
    </nav>
</div>

<section class="section">
    <div class="card">
        <div class="card-body pt-3">
            <form method="GET" action="{{ route('contabilidad.balance') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Empresa</label>
                    <select name="empresa_id" class="form-select">
                        @foreach($empresas as $e)
                            <option value="{{ $e->id }}" {{ $empresaId === $e->id ? 'selected' : '' }}>{{ $e->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Fecha de corte</label>
                    <input type="date" name="corte" class="form-control" value="{{ $corte }}">
                </div>
                @foreach($monedas as $moneda => $tc)
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Tipo de cambio {{ $moneda }}</label>
                        <input type="number" step="0.0001" min="0" name="tc[{{ $moneda }}]" value="{{ $tc }}"
                               class="form-control {{ $tc ? '' : 'is-invalid' }}" placeholder="Bs por 1 {{ $moneda }}">
                    </div>
                @endforeach
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Ver</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Avisos: lo que todavía no está completo, para revisar con el contador --}}
    @if(!$hayPatrimonio)
        <div class="alert alert-warning small mb-2">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>{{ $nombreEmpresa }} no tiene patrimonio registrado</strong> (capital, aportes, reservas...).
            @can('contabilidad.patrimonio')
                <a href="{{ route('contabilidad.patrimonio.index', ['empresa_id' => $empresaId]) }}" class="alert-link">Registrar patrimonio</a>
            @endcan
        </div>
    @endif
    @if($monedasSinTc)
        <div class="alert alert-warning small mb-2">
            <i class="bi bi-currency-exchange me-1"></i>
            Falta el tipo de cambio de <strong>{{ implode(', ', array_keys($monedasSinTc)) }}</strong>:
            {{ array_sum($monedasSinTc) }} {{ array_sum($monedasSinTc) === 1 ? 'saldo no se incluye' : 'saldos no se incluyen' }} en el balance. Ingréselo arriba y presione Ver.
        </div>
    @endif
    @if($sinEmpresa['cantidad'] > 0)
        <div class="alert alert-secondary small mb-2">
            <i class="bi bi-info-circle me-1"></i>
            {{ $sinEmpresa['cantidad'] }} contratos o fletes (Bs {{ $bs($sinEmpresa['monto']) }}) no tienen pagos ni entregas que indiquen a qué empresa pertenecen, y no se incluyen en ningún balance.
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card h-100 mb-0"><div class="card-body pt-3">
            <div class="text-muted small">1 ACTIVO</div><div class="fs-5 fw-bold">Bs {{ $bs($activo) }}</div>
        </div></div></div>
        <div class="col-md-3"><div class="card h-100 mb-0"><div class="card-body pt-3">
            <div class="text-muted small">2 PASIVO</div><div class="fs-5 fw-bold">Bs {{ $bs($pasivo) }}</div>
        </div></div></div>
        <div class="col-md-3"><div class="card h-100 mb-0"><div class="card-body pt-3">
            <div class="text-muted small">3 PATRIMONIO</div><div class="fs-5 fw-bold">Bs {{ $bs($patrimonio) }}</div>
        </div></div></div>
        <div class="col-md-3"><div class="card h-100 mb-0 {{ abs($diferencia) >= 0.01 ? 'border-warning' : 'border-success' }}"><div class="card-body pt-3">
            <div class="text-muted small">Activo − (Pasivo + Patrimonio)</div>
            <div class="fs-5 fw-bold {{ abs($diferencia) >= 0.01 ? 'text-warning' : 'text-success' }}">
                {{ abs($diferencia) >= 0.01 ? 'Bs ' . $bs($diferencia) : 'Cuadra' }}
            </div>
        </div></div></div>
    </div>

    <div class="card">
        <div class="card-body pt-3">
            <h5 class="card-title pb-0 mb-0">{{ $nombreEmpresa }}</h5>
            <p class="text-muted small">Balance General al {{ \Carbon\Carbon::parse($corte)->format('d/m/Y') }} · expresado en bolivianos</p>

            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width:150px">Código</th>
                        <th>Cuenta</th>
                        <th class="text-end" style="width:180px">Bs</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($filas as $f)
                        <tr class="{{ $estiloNivel[$f['nivel']] }}">
                            <td><code class="{{ $f['nivel'] === 5 ? 'text-muted' : '' }}">{{ $f['codigo'] }}</code></td>
                            <td style="padding-left: {{ ($f['nivel'] - 1) * 1.2 }}rem">{{ $f['nombre'] }}</td>
                            <td class="text-end {{ $f['monto'] < 0 ? 'text-danger' : '' }}">{{ $bs($f['monto']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">Sin saldos a la fecha de corte.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="fw-bold border-top border-2">
                        <td colspan="2" class="text-end">TOTAL ACTIVO</td>
                        <td class="text-end">{{ $bs($activo) }}</td>
                    </tr>
                    <tr class="fw-bold">
                        <td colspan="2" class="text-end">TOTAL PASIVO + PATRIMONIO</td>
                        <td class="text-end">{{ $bs($pasivo + $patrimonio) }}</td>
                    </tr>
                    @if(abs($diferencia) >= 0.01)
                        <tr class="table-warning fw-bold">
                            <td colspan="2" class="text-end">DIFERENCIA POR REGULARIZAR</td>
                            <td class="text-end">{{ $bs($diferencia) }}</td>
                        </tr>
                    @endif
                </tfoot>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-body pt-3 small text-muted">
            <p class="fw-semibold text-body mb-1"><i class="bi bi-info-circle me-1"></i>Cómo se calcula (provisional, a revisar por el contador)</p>
            <ul class="mb-2">
                <li><strong>1.1.1.002 Bancos:</strong> saldo de cada cuenta de la empresa en Tesorería a la fecha de corte.</li>
                <li><strong>1.1.2.001 Cuentas por cobrar:</strong> entregas facturadas por esta empresa (monto completo, incluye IVA) menos lo cobrado. Lo cobrado de más va a <strong>2.1.6.001 Ingresos diferidos</strong>.</li>
                <li><strong>2.1.2.001 Cuentas por pagar:</strong> lo pactado con cada proveedor menos lo pagado, y los fletes pendientes con transportistas. Lo pagado de más va a <strong>1.1.2.011 Anticipos por cobrar</strong>. Los contratos y fletes se asignan a la empresa que más pagos les hizo (o, si no tienen pagos, a la que facturó sus entregas).</li>
                <li><strong>3 Patrimonio:</strong> lo registrado en la pantalla Patrimonio, más la utilidad o pérdida de la gestión (Estado de Resultados del 1 de enero a la fecha de corte).</li>
            </ul>
            <p class="mb-0">
                <strong>La diferencia por regularizar</strong> aparece porque el sistema no lleva contabilidad de doble partida: incluye, entre otros, el patrimonio aún no registrado,
                los resultados de gestiones anteriores, el IVA débito fiscal (13% de las ventas) que todavía no figura como deuda fiscal,
                y los gastos que no son resultado (dividendos, préstamos a terceros). A medida que se registren y clasifiquen, la diferencia se reduce.
            </p>
        </div>
    </div>
</section>
@endsection
