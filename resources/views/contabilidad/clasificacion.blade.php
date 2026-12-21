@extends('layouts.app')
@section('titulo', 'Clasificación de categorías')

@section('content')
<div class="pagetitle">
    <h1>CLASIFICACIÓN DE CATEGORÍAS</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
            <li class="breadcrumb-item">Contabilidad</li>
            <li class="breadcrumb-item active">Clasificación de categorías</li>
        </ol>
    </nav>
</div>

<section class="section">
    <div class="alert alert-info small">
        <p class="mb-2">Indique dónde va cada categoría en el <strong>Estado de Resultados</strong>. Se define una sola vez por categoría y se aplica a todos sus registros, pasados y futuros.</p>
        <ul class="mb-0">
            <li><strong>Costo de operación:</strong> gastos que existen por cada venta o envío (aduana, trámites de exportación, transporte de carga).</li>
            <li><strong>Gasto operativo:</strong> gastos del funcionamiento del negocio (sueldos, alquiler, luz, combustible, refrigerios, comisiones bancarias).</li>
            <li><strong>Impuesto:</strong> pagos de impuestos (IT, IVA, IUE...).</li>
            <li><strong>No afecta resultados:</strong> dinero que sale pero no es un gasto: préstamos a terceros o sus devoluciones, dividendos o retiros de los dueños, transferencias entre cuentas propias.</li>
        </ul>
    </div>

    <form method="POST" action="{{ route('contabilidad.clasificacion.guardar') }}">
        @csrf
        <div class="card">
            <div class="card-body pt-3">
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>Categoría</th>
                                <th>Origen</th>
                                <th class="text-end">Registros</th>
                                <th class="text-end">Monto total</th>
                                <th style="width:340px">Clasificación</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($categorias as $cat)
                                <tr class="{{ $cat->clasificacion_contable ? '' : 'table-warning' }}">
                                    <td class="fw-semibold">{{ $cat->valor }}</td>
                                    <td class="small text-muted">{{ $tipos[$cat->tipo] }}</td>
                                    <td class="text-end">{{ $cat->usos }}</td>
                                    <td class="text-end">Bs {{ number_format($cat->total_bs, 2, ',', '.') }}</td>
                                    <td>
                                        <select name="clasificacion[{{ $cat->id }}]" class="form-select form-select-sm">
                                            <option value="">— Sin clasificar —</option>
                                            @foreach($clasificaciones as $valor => $etiqueta)
                                                <option value="{{ $valor }}" {{ $cat->clasificacion_contable === $valor ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted">No hay categorías de gasto registradas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Los montos son el total histórico de gastos pagados en cada categoría.</span>
                    <div class="d-flex gap-2">
                        @can('contabilidad.index')
                            <a href="{{ route('contabilidad.estado_resultados') }}" class="btn btn-outline-secondary">
                                <i class="bi bi-graph-up me-1"></i>Ver Estado de Resultados
                            </a>
                        @endcan
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Guardar clasificación</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</section>
@endsection
