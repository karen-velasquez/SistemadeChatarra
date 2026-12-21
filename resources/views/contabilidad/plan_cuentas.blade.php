@extends('layouts.app')
@section('titulo', 'Plan de Cuentas')

@section('content')
<div class="pagetitle">
    <h1>PLAN DE CUENTAS (PUCT)</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
            <li class="breadcrumb-item">Contabilidad</li>
            <li class="breadcrumb-item active">Plan de Cuentas</li>
        </ol>
    </nav>
</div>

<section class="section">
    <div class="card">
        <div class="card-body pt-3">
            <p class="text-muted small">
                Plan Único de Cuentas Tributario del Servicio de Impuestos Nacionales: clase, grupo, subgrupo, cuenta principal y cuenta analítica.
                El Balance General y el Estado de Resultados usan estos códigos.
            </p>
            <form method="GET" action="{{ route('contabilidad.plan_cuentas') }}" class="row g-2 align-items-end mb-3">
                <div class="col-md-5">
                    <input type="text" name="buscar" class="form-control" value="{{ $buscar }}" placeholder="Buscar por código (ej. 1.1.1) o nombre (ej. bancos)">
                </div>
                <div class="col-md-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="comercial" value="1" id="soloComercial" {{ $soloComercial ? 'checked' : '' }}>
                        <label class="form-check-label" for="soloComercial">Solo cuentas que aplican a actividad comercial</label>
                    </div>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Buscar</button>
                    <a href="{{ route('contabilidad.plan_cuentas') }}" class="btn btn-outline-secondary">Limpiar</a>
                </div>
            </form>

            <div class="small text-muted mb-2">{{ $cuentas->count() }} cuentas</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width:170px">Código</th>
                            <th>Nombre</th>
                            <th>Nivel</th>
                            <th class="text-center">Comercial</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cuentas as $c)
                            <tr class="{{ $c->nivel <= 2 ? 'table-light fw-bold' : ($c->nivel === 3 ? 'fw-semibold' : '') }}">
                                <td><code>{{ $c->codigo }}</code></td>
                                <td style="padding-left: {{ ($c->nivel - 1) * 1.2 }}rem">{{ $c->nombre }}</td>
                                <td class="small text-muted">{{ \App\Models\PlanCuenta::NIVELES[$c->nivel] }}</td>
                                <td class="text-center">
                                    @if($c->aplica_comercial)<i class="bi bi-check-lg text-success"></i>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection
