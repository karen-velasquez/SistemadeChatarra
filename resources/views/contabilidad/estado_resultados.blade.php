@extends('layouts.app')
@section('titulo', 'Estado de Resultados')

@php
    $bs  = fn ($n) => 'Bs ' . number_format($n, 2, ',', '.');
    $ing = $totales['ingresos']['total'];
    $pct = fn ($n) => $ing > 0 ? number_format($n / $ing * 100, 1, ',', '.') . '%' : '—';
    $urlDetalle = fn ($seccion, $linea) => route('contabilidad.detalle', [
        'desde' => $desde, 'hasta' => $hasta, 'empresa_id' => $empresaId, 'seccion' => $seccion, 'linea' => $linea,
    ]);
@endphp

@section('content')
<div class="pagetitle">
    <h1>ESTADO DE RESULTADOS</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
            <li class="breadcrumb-item">Contabilidad</li>
            <li class="breadcrumb-item active">Estado de Resultados</li>
        </ol>
    </nav>
</div>

<section class="section">
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link active" href="{{ route('contabilidad.estado_resultados') }}">Por periodo</a></li>
        <li class="nav-item"><a class="nav-link" href="{{ route('contabilidad.mensual', ['empresa_id' => $empresaId]) }}">Mes a mes</a></li>
    </ul>

    <div class="card">
        <div class="card-body pt-3">
            <form method="GET" action="{{ route('contabilidad.estado_resultados') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Desde</label>
                    <input type="date" name="desde" class="form-control" value="{{ $desde }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Hasta</label>
                    <input type="date" name="hasta" class="form-control" value="{{ $hasta }}">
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
            </form>
            <p class="text-muted small mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>
                Criterio de caja: cada ingreso o gasto cuenta en la fecha en que el dinero entró o salió de una cuenta de la empresa.
                Montos en bolivianos, al tipo de cambio de cada movimiento. <strong>Haga clic en cualquier línea para ver los movimientos que la forman.</strong>
            </p>
        </div>
    </div>

    @if($sinClasificarCant > 0)
        <div class="alert alert-warning d-flex gap-3 align-items-start">
            <i class="bi bi-exclamation-triangle-fill fs-4"></i>
            <div>
                <strong>{{ $sinClasificarCant }} {{ $sinClasificarCant === 1 ? 'categoría' : 'categorías' }} sin clasificar ({{ $bs($sinClasificarMonto) }}).</strong>
                Por ahora se cuentan como gasto operativo y aparecen marcadas en amarillo. Si alguna no es un gasto real
                (por ejemplo un préstamo, un dividendo o una transferencia entre cuentas), la utilidad cambia.
                @can('contabilidad.clasificar')
                    <a href="{{ route('contabilidad.clasificacion') }}" class="alert-link">Clasificar categorías</a>
                @endcan
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-9">
            <div class="card">
                <div class="card-body pt-3">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Concepto</th>
                                <th class="text-end">Monto</th>
                                <th class="text-end" style="width:110px">% de ingresos</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(\App\Http\Controllers\ContabilidadController::SECCIONES as $clave => $titulo)
                                <tr class="table-light">
                                    <td colspan="3" class="fw-bold text-uppercase small">{{ $titulo }}</td>
                                </tr>
                                @forelse($secciones[$clave] as $linea => $dato)
                                    <tr class="{{ $dato['sin_clasificar'] ? 'table-warning' : '' }}">
                                        <td class="ps-4">
                                            <a href="#" class="js-detalle text-reset" data-url="{{ $urlDetalle($clave, $linea) }}">
                                                {{ $linea }} <i class="bi bi-search small text-muted"></i>
                                            </a>
                                            @if($dato['sin_clasificar'])
                                                <span class="badge bg-warning text-dark ms-1">sin clasificar</span>
                                            @endif
                                        </td>
                                        <td class="text-end">{{ $bs($dato['montos']['total']) }}</td>
                                        <td class="text-end text-muted small">{{ $pct($dato['montos']['total']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="ps-4 text-muted small">Sin movimientos en el periodo.</td></tr>
                                @endforelse
                                <tr class="fw-semibold">
                                    <td class="ps-4">Total {{ mb_strtolower($titulo) }}</td>
                                    <td class="text-end">{{ $bs($totales[$clave]['total']) }}</td>
                                    <td class="text-end text-muted small">{{ $pct($totales[$clave]['total']) }}</td>
                                </tr>

                                @if($clave === 'costos')
                                    <tr class="table-primary fw-bold">
                                        <td>UTILIDAD BRUTA</td>
                                        <td class="text-end">{{ $bs($totales['utilidad_bruta']['total']) }}</td>
                                        <td class="text-end small">{{ $pct($totales['utilidad_bruta']['total']) }}</td>
                                    </tr>
                                @endif
                            @endforeach
                            <tr class="{{ $totales['utilidad_neta']['total'] >= 0 ? 'table-success' : 'table-danger' }} fw-bold fs-6">
                                <td>UTILIDAD NETA</td>
                                <td class="text-end">{{ $bs($totales['utilidad_neta']['total']) }}</td>
                                <td class="text-end small">{{ $pct($totales['utilidad_neta']['total']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-3">
            <div class="card">
                <div class="card-body pt-3">
                    <h6 class="fw-bold mb-1">Fuera del resultado</h6>
                    <p class="text-muted small">Dinero que entró o salió pero no es ganancia ni gasto.</p>
                    @forelse($secciones['fuera'] as $linea => $dato)
                        <div class="d-flex justify-content-between small border-bottom py-1">
                            <a href="#" class="js-detalle text-reset" data-url="{{ $urlDetalle('fuera', $linea) }}">{{ $linea }}</a>
                            <span class="{{ $dato['montos']['total'] < 0 ? 'text-danger' : 'text-success' }} text-nowrap ms-2">{{ $bs($dato['montos']['total']) }}</span>
                        </div>
                    @empty
                        <div class="text-muted small">Nada en el periodo.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</section>

@include('contabilidad._modal_detalle')
@endsection
