@extends('layouts.app')
@section('titulo', 'Estado de Resultados mes a mes')

@php
    $C = \App\Http\Controllers\ContabilidadController::class;
    $cols = array_merge(array_keys($C::MESES), ['total']);
    $num  = fn ($n) => abs($n) < 0.005 ? '—' : number_format($n, 0, ',', '.');
    // Rango de fechas de cada columna: el mes, o el año completo para "Total".
    $rango = function ($col) use ($anio) {
        if ($col === 'total') return ["{$anio}-01-01", "{$anio}-12-31"];
        $inicio = \Carbon\Carbon::create($anio, $col, 1);
        return [$inicio->format('Y-m-d'), $inicio->copy()->endOfMonth()->format('Y-m-d')];
    };
    $urlDetalle = function ($seccion, $linea, $col) use ($rango, $empresaId) {
        [$desde, $hasta] = $rango($col);
        return route('contabilidad.detalle', compact('desde', 'hasta', 'seccion', 'linea') + ['empresa_id' => $empresaId]);
    };
@endphp

@section('content')
<style>
    .tabla-mensual th, .tabla-mensual td { white-space: nowrap; font-size: .82rem; }
    .tabla-mensual .col-concepto { position: sticky; left: 0; background: #fff; z-index: 1; min-width: 230px; }
    .tabla-mensual tr.table-light .col-concepto { background: #f8f9fa; }
    .tabla-mensual tr.table-warning .col-concepto { background: #fff3cd; }
    .tabla-mensual tr.table-primary .col-concepto { background: #cfe2ff; }
    .tabla-mensual tr.table-success .col-concepto { background: #d1e7dd; }
    .tabla-mensual tr.table-danger .col-concepto { background: #f8d7da; }
    .tabla-mensual .col-total { border-left: 2px solid #dee2e6; font-weight: 600; }
</style>

<div class="pagetitle">
    <h1>ESTADO DE RESULTADOS — MES A MES</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
            <li class="breadcrumb-item">Contabilidad</li>
            <li class="breadcrumb-item active">Mes a mes</li>
        </ol>
    </nav>
</div>

<section class="section">
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link" href="{{ route('contabilidad.estado_resultados', ['empresa_id' => $empresaId]) }}">Por periodo</a></li>
        <li class="nav-item"><a class="nav-link active" href="{{ route('contabilidad.mensual') }}">Mes a mes</a></li>
    </ul>

    <div class="card">
        <div class="card-body pt-3">
            <form method="GET" action="{{ route('contabilidad.mensual') }}" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Año</label>
                    <select name="anio" class="form-select">
                        @foreach($anios as $a)
                            <option value="{{ $a }}" {{ $a === $anio ? 'selected' : '' }}>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Empresa</label>
                    <select name="empresa_id" class="form-select">
                        <option value="">Todas las empresas</option>
                        @foreach($empresas as $e)
                            <option value="{{ $e->id }}" {{ (string) $empresaId === (string) $e->id ? 'selected' : '' }}>{{ $e->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Ver</button>
                </div>
                <div class="col-md-4 text-md-end">
                    <a href="{{ route('contabilidad.mensual.excel', ['anio' => $anio, 'empresa_id' => $empresaId]) }}" class="btn btn-success">
                        <i class="bi bi-file-earmark-excel me-1"></i>Exportar Excel
                    </a>
                </div>
            </form>
            <p class="text-muted small mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>
                Montos en bolivianos, sin decimales (el Excel los incluye). Haga clic en cualquier monto para ver los movimientos de ese mes.
            </p>
        </div>
    </div>

    @if($sinClasificarCant > 0)
        <div class="alert alert-warning small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>{{ $sinClasificarCant }} {{ $sinClasificarCant === 1 ? 'categoría' : 'categorías' }} sin clasificar</strong> (en amarillo): por ahora se cuentan como gasto operativo.
            @can('contabilidad.clasificar')
                <a href="{{ route('contabilidad.clasificacion') }}" class="alert-link">Clasificar categorías</a>
            @endcan
        </div>
    @endif

    <div class="card">
        <div class="card-body pt-3">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 tabla-mensual">
                    <thead>
                        <tr>
                            <th class="col-concepto">Concepto</th>
                            @foreach($C::MESES as $mes)
                                <th class="text-end">{{ $mes }}</th>
                            @endforeach
                            <th class="text-end col-total">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($C::SECCIONES + ['fuera' => 'Fuera del resultado'] as $clave => $titulo)
                            @continue($clave === 'fuera' && empty($secciones['fuera']))
                            <tr class="table-light">
                                <td class="col-concepto fw-bold text-uppercase">{{ $titulo }}</td>
                                <td colspan="13"></td>
                            </tr>
                            @foreach($secciones[$clave] as $linea => $dato)
                                <tr class="{{ $dato['sin_clasificar'] ? 'table-warning' : '' }}">
                                    <td class="col-concepto ps-3" title="{{ $linea }}">{{ \Illuminate\Support\Str::limit($linea, 34) }}</td>
                                    @foreach($cols as $col)
                                        @php $v = $dato['montos'][$col] ?? 0; @endphp
                                        <td class="text-end {{ $col === 'total' ? 'col-total' : '' }} {{ $v < 0 ? 'text-danger' : '' }}">
                                            @if(abs($v) >= 0.005)
                                                <a href="#" class="js-detalle text-reset" data-url="{{ $urlDetalle($clave, $linea, $col) }}">{{ $num($v) }}</a>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            @if($clave !== 'fuera')
                                <tr class="fw-semibold">
                                    <td class="col-concepto ps-3">Total {{ mb_strtolower($titulo) }}</td>
                                    @foreach($cols as $col)
                                        <td class="text-end {{ $col === 'total' ? 'col-total' : '' }}">{{ $num($totales[$clave][$col]) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                            @if($clave === 'costos')
                                <tr class="table-primary fw-bold">
                                    <td class="col-concepto">UTILIDAD BRUTA</td>
                                    @foreach($cols as $col)
                                        <td class="text-end {{ $col === 'total' ? 'col-total' : '' }}">{{ $num($totales['utilidad_bruta'][$col]) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                            @if($clave === 'impuestos')
                                <tr class="{{ $totales['utilidad_neta']['total'] >= 0 ? 'table-success' : 'table-danger' }} fw-bold">
                                    <td class="col-concepto">UTILIDAD NETA</td>
                                    @foreach($cols as $col)
                                        <td class="text-end {{ $col === 'total' ? 'col-total' : '' }} {{ $totales['utilidad_neta'][$col] < 0 ? 'text-danger' : '' }}">{{ $num($totales['utilidad_neta'][$col]) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

@include('contabilidad._modal_detalle')
@endsection
