@extends('layouts.app')
@section('titulo', 'Patrimonio')

@section('content')
<div class="pagetitle">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h1>PATRIMONIO</h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
                    <li class="breadcrumb-item">Contabilidad</li>
                    <li class="breadcrumb-item active">Patrimonio</li>
                </ol>
            </nav>
        </div>
        <button type="button" class="btn btn-primary btn-sm" onclick="abrirRegistroPatrimonio()">
            <i class="bi bi-plus-lg"></i> Nuevo registro
        </button>
    </div>
</div>

<section class="section">
    <div class="alert alert-info small">
        <i class="bi bi-info-circle me-1"></i>
        El sistema no conoce el capital ni las reservas de cada empresa: se registran aquí y forman la clase
        <strong>3 PATRIMONIO</strong> del Balance General. La <strong>utilidad o pérdida de la gestión</strong> (3.1.4)
        no se registra: el sistema la calcula a partir del Estado de Resultados. Use montos negativos para retiros o reducciones de capital.
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="card">
        <div class="card-body pt-3">
            <form method="GET" action="{{ route('contabilidad.patrimonio.index') }}" class="row g-2 align-items-end mb-3">
                <div class="col-md-5">
                    <label class="form-label fw-semibold">Empresa</label>
                    <select name="empresa_id" class="form-select" onchange="this.form.submit()">
                        @foreach($empresas as $e)
                            <option value="{{ $e->id }}" {{ $empresaId === $e->id ? 'selected' : '' }}>{{ $e->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Cuenta</th>
                            <th>Concepto</th>
                            <th class="text-end">Monto (Bs)</th>
                            <th class="text-center">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($registros as $r)
                            <tr>
                                <td>{{ $r->fecha->format('d/m/Y') }}</td>
                                <td><code>{{ $r->cuenta_codigo }}</code> {{ $r->cuenta->nombre ?? '' }}</td>
                                <td>{{ $r->concepto }}</td>
                                <td class="text-end {{ $r->monto < 0 ? 'text-danger' : '' }}">{{ number_format($r->monto, 2, ',', '.') }}</td>
                                <td class="text-center text-nowrap">
                                    @php
                                        $datosRegistro = ['uuid' => $r->uuid, 'cuenta_codigo' => $r->cuenta_codigo, 'fecha' => $r->fecha->format('Y-m-d'), 'monto' => $r->monto, 'concepto' => $r->concepto];
                                    @endphp
                                    <button type="button" class="btn btn-sm btn-outline-secondary" title="Editar"
                                            onclick='abrirRegistroPatrimonio(@json($datosRegistro))'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Eliminar"
                                            onclick="eliminarRegistroPatrimonio('{{ $r->uuid }}')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Esta empresa todavía no tiene patrimonio registrado.</td></tr>
                        @endforelse
                    </tbody>
                    @if($registros->isNotEmpty())
                        <tfoot>
                            <tr class="fw-bold">
                                <td colspan="3" class="text-end">Total registrado</td>
                                <td class="text-end">{{ number_format($registros->sum('monto'), 2, ',', '.') }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</section>

{{-- Modal crear / editar --}}
<div class="modal fade" id="modalPatrimonio" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="formPatrimonio" action="{{ route('contabilidad.patrimonio.store') }}">
                @csrf
                <input type="hidden" name="_method" id="patrimonioMetodo" value="POST">
                <input type="hidden" name="empresa_id" value="{{ $empresaId }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="patrimonioTitulo">Nuevo registro de patrimonio</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Empresa</label>
                        <input type="text" class="form-control" value="{{ $empresas->firstWhere('id', $empresaId)->nombre ?? '' }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Cuenta (PUCT) <span class="text-danger">(*)</span></label>
                        <select name="cuenta_codigo" id="patrimonioCuenta" class="form-select" required>
                            @foreach($cuentas as $c)
                                <option value="{{ $c->codigo }}" {{ $c->codigo === '3.1.1.001' ? 'selected' : '' }}>{{ $c->codigo }} — {{ $c->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Fecha <span class="text-danger">(*)</span></label>
                            <input type="date" name="fecha" id="patrimonioFecha" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Monto (Bs) <span class="text-danger">(*)</span></label>
                            <input type="number" step="0.01" name="monto" id="patrimonioMonto" class="form-control" required>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Concepto <span class="text-danger">(*)</span></label>
                        <input type="text" name="concepto" id="patrimonioConcepto" class="form-control" maxlength="255" required placeholder="Ej: Capital inicial según escritura de constitución">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form method="POST" id="formEliminarPatrimonio" class="d-none">
    @csrf
    @method('DELETE')
</form>
@endsection

@push('scripts')
<script>
function abrirRegistroPatrimonio(r) {
    const form = document.getElementById('formPatrimonio');
    const editar = !!r;
    form.action = editar ? `${url_global}/contabilidad/patrimonio/${r.uuid}` : '{{ route('contabilidad.patrimonio.store') }}';
    document.getElementById('patrimonioMetodo').value = editar ? 'PUT' : 'POST';
    document.getElementById('patrimonioTitulo').textContent = editar ? 'Editar registro de patrimonio' : 'Nuevo registro de patrimonio';
    document.getElementById('patrimonioCuenta').value = editar ? r.cuenta_codigo : '3.1.1.001';
    document.getElementById('patrimonioFecha').value = editar ? r.fecha : new Date().toISOString().slice(0, 10);
    document.getElementById('patrimonioMonto').value = editar ? r.monto : '';
    document.getElementById('patrimonioConcepto').value = editar ? r.concepto : '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPatrimonio')).show();
}

function eliminarRegistroPatrimonio(uuid) {
    Swal.fire({
        title: '¿Eliminar este registro?',
        text: 'El Balance General dejará de considerarlo.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
    }).then(res => {
        if (!res.isConfirmed) return;
        const form = document.getElementById('formEliminarPatrimonio');
        form.action = `${url_global}/contabilidad/patrimonio/${uuid}`;
        form.submit();
    });
}
</script>
@endpush
