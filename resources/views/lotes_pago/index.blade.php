@extends('layouts.app')
@section('titulo', 'Lotes de Pago Masivo')
@section('content')

<div class="pagetitle">
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <h1>LOTES DE PAGO MASIVO</h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
                    <li class="breadcrumb-item active">Lotes de Pago</li>
                </ol>
            </nav>
        </div>
        <button type="button"
                class="btn btn-outline-primary btn-sm btn-iniciar-tour"
                @if($lotes->isEmpty())
                data-steps='[
                    {"intro":"📦 Un <b>Lote de Pago</b> agrupa todos los pagos que generaste en un <b>pago masivo</b> (a proveedores o camiones).<br><br>📭 Aún no hay lotes. Aparecerán aquí cuando hagas un pago masivo desde Proveedores o Transporte."}
                ]'
                @else
                data-steps='[
                    {"intro":"📦 Cada <b>lote</b> agrupa los pagos de un pago masivo. El banco da un <b>código real</b> distinto por cada transferencia, así que lo registras pago por pago desde las Opciones del lote."},
                    {"element":"#lp-tabla","intro":"📋 La lista de lotes: fecha, tipo (proveedor o camión), cuenta de origen, método y los códigos.","position":"top"},
                    {"element":"#lp-tabla thead th:nth-child(5)","intro":"🔖 El <b>código provisional</b> lo genera el sistema al crear el lote y agrupa sus pagos. La columna <b>código real</b> muestra cuántos pagos del lote ya tienen el código que dio el banco.","position":"bottom"},
                    {"element":"#lp-tabla thead th:nth-child(7)","intro":"🚦 El <b>Estado</b>: <b>Pendiente</b> si ningún pago tiene código, <b>Parcial</b> si solo algunos, <b>Confirmado</b> cuando todos los pagos del lote ya tienen su código real.","position":"bottom"},
                    {"element":"#lp-tabla tbody tr:first-child td:last-child","intro":"⚙️ El botón <b>Opciones</b> de cada lote: ver el Excel formato banco, ingresar/editar el código real, o eliminar el lote.","position":"left"}
                ]'
                @endif>
            <i class="bi bi-question-circle"></i>
        </button>
    </div>
</div>

<section class="section">
<div class="row">
<div class="col-12">
<div class="card">
  <div class="card-body">
    <h5 class="card-title">Historial de Lotes</h5>
    <p class="text-muted small mb-3">
      <i class="bi bi-info-circle me-1"></i>
      Cada lote agrupa los pagos generados en un pago masivo. Una vez que el banco confirme la transferencia,
      ingrese el <strong>código real</strong> y se actualizará en todos los registros del lote.
    </p>

    <div class="row g-2 align-items-end mb-3">
      <div class="col-md-3">
        <label class="form-label small mb-1">Tipo</label>
        <select id="lp_filtro_tipo" class="form-select form-select-sm" onchange="aplicarFiltrosLotes()">
          <option value="">Todos</option>
          <option value="proveedor" {{ $tipo === 'proveedor' ? 'selected' : '' }}>Proveedores</option>
          <option value="cliente" {{ $tipo === 'cliente' ? 'selected' : '' }}>Clientes</option>
          <option value="camion" {{ $tipo === 'camion' ? 'selected' : '' }}>Camiones</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small mb-1">N° de contrato</label>
        <input type="text" id="lp_filtro_contrato" class="form-control form-control-sm"
               placeholder="Ej: CT0926-003" value="{{ $numeroContrato }}"
               oninput="aplicarFiltrosLotesDebounced()">
      </div>
      <div class="col-md-auto">
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="limpiarFiltrosLotes()">Limpiar</button>
      </div>
    </div>

    <div id="lp-contenido">
    @if($lotes->isEmpty())
      <div class="alert alert-info py-2">
        <i class="bi bi-info-circle"></i> No se encontraron lotes de pago con esos filtros.
      </div>
    @else
    <div class="table-responsive">
      <table id="lp-tabla" class="table table-hover table-bordered table-sm align-middle">
        <thead class="table-light">
          <tr>
            <th>Fecha</th>
            <th>Tipo</th>
            <th>Contratos / Referencias</th>
            <th class="text-end">Monto total</th>
            <th>Cuenta origen</th>
            <th>Método</th>
            <th>Código provisional</th>
            <th>Código real (banco)</th>
            <th>Estado código</th>
            <th>Pago</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @foreach($lotes as $lote)
          <tr>
            <td><small>{{ $lote->fecha_pago->format('d/m/Y') }}</small></td>
            <td>
              @php
                $badgeTipo = match($lote->tipo) {
                    'proveedor' => 'bg-info text-dark',
                    'cliente'   => 'bg-success',
                    default     => 'bg-warning text-dark',
                };
                $labelTipo = match($lote->tipo) {
                    'proveedor' => 'Proveedor',
                    'cliente'   => 'Cliente',
                    default     => 'Camión',
                };
              @endphp
              <span class="badge {{ $badgeTipo }}">{{ $labelTipo }}</span>
            </td>
            <td>
              @if($lote->resumen_referencias->isEmpty())
                <span class="text-muted small">—</span>
              @else
                <small>
                  {{ $lote->resumen_referencias->take(2)->implode(' · ') }}
                  @if($lote->resumen_referencias->count() > 2)
                    <span class="text-muted">+{{ $lote->resumen_referencias->count() - 2 }} más</span>
                  @endif
                </small>
              @endif
            </td>
            <td class="text-end">
              <small class="fw-semibold">{{ $lote->resumen_moneda }} {{ number_format($lote->resumen_monto, 2, ',', '.') }}</small>
            </td>
            <td>
              <small>{{ $lote->cuentaOrigen?->empresa?->nombre ?? '—' }}</small>
              @if($lote->cuentaOrigen?->alias)
                <small class="text-muted d-block">({{ $lote->cuentaOrigen->alias }})</small>
              @endif
            </td>
            <td><small>{{ ucfirst($lote->metodo_pago) }}</small></td>
            <td><code class="small text-muted">{{ $lote->codigo_provisional }}</code></td>
            <td>
              @if($lote->con_codigo_real > 0)
                <span class="small text-success fw-bold">{{ $lote->con_codigo_real }}/{{ $lote->total_pagos }} pago(s) con código</span>
              @else
                <span class="text-muted small">—</span>
              @endif
            </td>
            <td>
              @if($lote->estado_codigo === 'confirmado')
                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Confirmado</span>
              @elseif($lote->estado_codigo === 'parcial')
                <span class="badge bg-info text-dark"><i class="bi bi-hourglass-split me-1"></i>Parcial ({{ $lote->con_codigo_real }}/{{ $lote->total_pagos }})</span>
              @else
                <span class="badge bg-warning text-dark"><i class="bi bi-clock me-1"></i>Pendiente</span>
              @endif
            </td>
            <td>
              @if($lote->tipo === 'cliente')
                <span class="text-muted small">—</span>
              @elseif($lote->estado === 'confirmado')
                <span class="badge bg-success"><i class="bi bi-bank2 me-1"></i>Confirmado</span>
              @else
                <span class="badge bg-secondary"><i class="bi bi-hourglass-split me-1"></i>Pendiente de confirmar</span>
              @endif
            </td>
            <td class="text-center">
              <div class="dropdown">
                <button class="btn btn-sm btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                  <i class="bi bi-list-ul"></i> Opciones
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                  @if($lote->tipo !== 'cliente')
                  <li>
                    <button class="dropdown-item" onclick="abrirModalExcelLote('{{ $lote->uuid }}', '{{ $labelTipo }}', '{{ $lote->fecha_pago->format('d/m/Y') }}')">
                      <i class="bi bi-file-earmark-excel text-success me-2"></i> Ver Excel
                    </button>
                  </li>
                  @endif
                  @can('lotes_pago.edit')
                  @if($lote->tipo !== 'cliente' && $lote->estado !== 'confirmado')
                  <li>
                    <button class="dropdown-item" onclick="confirmarPagoLote('{{ $lote->uuid }}', '{{ $labelTipo }}')">
                      <i class="bi bi-bank2 text-success me-2"></i> Confirmar pago
                    </button>
                  </li>
                  @endif
                  <li>
                    <button class="dropdown-item" onclick="abrirModalCodigo('{{ $lote->uuid }}', '{{ $labelTipo }}', '{{ $lote->fecha_pago->format('d/m/Y') }}', '{{ $lote->estado }}')">
                      <i class="bi bi-pencil-square text-primary me-2"></i> Editar lote
                    </button>
                  </li>
                  @if($lote->estado === 'pendiente')
                  <li>
                    <button class="dropdown-item" onclick="abrirModalFecha('{{ $lote->uuid }}', '{{ $labelTipo }}', '{{ $lote->fecha_pago->format('Y-m-d') }}')">
                      <i class="bi bi-calendar-event text-primary me-2"></i> Editar fecha global del lote
                    </button>
                  </li>
                  @endif
                  @endcan
                  @can('lotes_pago.destroy')
                  <li><hr class="dropdown-divider"></li>
                  <li>
                    <button class="dropdown-item" onclick="abrirModalEliminarLote('{{ $lote->uuid }}', '{{ $labelTipo }}', '{{ $lote->fecha_pago->format('d/m/Y') }}')">
                      <i class="bi bi-trash text-danger me-2"></i> Eliminar
                    </button>
                  </li>
                  @endcan
                </ul>
              </div>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="mt-2">{{ $lotes->links() }}</div>
    @endif
    </div>
  </div>
</div>
</div>
</div>
</section>

{{-- Modal de edición de fecha del lote --}}
<div class="modal fade" id="modalFecha" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-calendar-event me-2"></i>Editar fecha global del lote</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="form_fecha" method="POST">
        @csrf
        <div class="modal-body">
          <p class="small text-muted mb-3" id="lbl_info_lote_fecha"></p>
          <div class="alert alert-warning small py-2 mb-3">
            <i class="bi bi-info-circle me-1"></i>
            Se cambiará la fecha de <strong>todos</strong> los pagos del lote. Para cambiar solo un pago, usa «Editar lote». Solo disponible mientras el lote está pendiente.
          </div>
          <label class="form-label">Nueva fecha <span class="text-danger">(*)</span></label>
          <input type="date" name="fecha_pago" id="input_fecha_lote" class="form-control" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i>Guardar
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

{{-- Modal para ingresar/editar el código real por cada pago del lote --}}
<div class="modal fade" id="modalCodigo" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Editar lote</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="form_codigo" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="modal-body">
          <p class="small text-muted mb-2" id="lbl_info_lote"></p>
          <p class="small text-muted mb-3">
            <i class="bi bi-info-circle me-1"></i>
            El banco entrega un código distinto por cada transferencia. Ingresa el que corresponda a cada pago
            y adjunta su voucher si lo tienes; los que dejes vacíos quedan pendientes y puedes completarlos después.
            Mientras el lote esté pendiente, también puedes corregir el monto de cada pago.
          </p>
          <div id="codigo_body">
            <div class="text-center text-muted py-3">
              <span class="spinner-border spinner-border-sm me-1"></span>Cargando pagos del lote...
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </form>
    </div>
  </div>
</div>

{{-- Modal de confirmación para eliminar lote --}}
<div class="modal fade" id="modalEliminarLote" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i>Eliminar lote de pago</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2" id="del_lbl_info_lote"></p>
        <div id="del_body">
          <div class="text-center text-muted py-3">
            <span class="spinner-border spinner-border-sm me-1"></span>Cargando pagos del lote...
          </div>
        </div>
        <div class="alert alert-warning small py-2 mb-0 mt-3">
          <i class="bi bi-info-circle me-1"></i>
          Se eliminarán todos los pagos listados y se revertirán sus movimientos en tesorería. Esta acción no se puede deshacer desde aquí.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
        <form id="form_eliminar_lote" method="POST">
          @csrf
          @method('DELETE')
          <button type="submit" class="btn btn-danger" id="btn_confirmar_eliminar_lote">
            <i class="bi bi-trash me-1"></i>Sí, eliminar lote
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

{{-- Modal de vista previa / descarga del Excel formato banco --}}
<div class="modal fade" id="modalExcelLote" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-success text-white">
        <h5 class="modal-title"><i class="bi bi-file-earmark-excel me-2"></i>Excel del lote</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-2" id="excel_lbl_info_lote"></p>
        <div class="mb-3">
          <button class="btn btn-outline-success btn-sm" id="btn_descargar_excel_lote" onclick="descargarExcelLote()" disabled>
            <i class="bi bi-download me-1"></i>Descargar Excel
          </button>
        </div>
        <div id="excel_body">
          <div class="text-center text-muted py-3">
            <span class="spinner-border spinner-border-sm me-1"></span>Cargando datos del lote...
          </div>
        </div>
        <div class="mt-2 text-end" id="excel_lbl_total"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

@endsection

@section('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script>
// Filtro de lotes por tipo/contrato vía AJAX: solo recarga la tabla, no toda la página.
let _lpFiltroDebounce = null;
function aplicarFiltrosLotesDebounced() {
    clearTimeout(_lpFiltroDebounce);
    _lpFiltroDebounce = setTimeout(aplicarFiltrosLotes, 400);
}

function aplicarFiltrosLotes(url) {
    const tipo = document.getElementById('lp_filtro_tipo')?.value || '';
    const numeroContrato = document.getElementById('lp_filtro_contrato')?.value || '';
    const target = url || `${url_global}/lotes-pago?tipo=${encodeURIComponent(tipo)}&numero_contrato=${encodeURIComponent(numeroContrato)}`;

    fetch(target)
        .then(r => r.text())
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nuevo = doc.getElementById('lp-contenido');
            const actual = document.getElementById('lp-contenido');
            if (nuevo && actual) actual.innerHTML = nuevo.innerHTML;
        });
}

function limpiarFiltrosLotes() {
    document.getElementById('lp_filtro_tipo').value = '';
    document.getElementById('lp_filtro_contrato').value = '';
    aplicarFiltrosLotes();
}

// Paginación del listado por AJAX para no recargar toda la vista
document.getElementById('lp-contenido')?.addEventListener('click', function(e) {
    const link = e.target.closest('.pagination a[href]');
    if (!link) return;
    e.preventDefault();
    aplicarFiltrosLotes(link.href);
});

function confirmarPagoLote(uuid, tipo) {
    Swal.fire({
        title: '¿Confirmar lote?',
        html: `¿Confirmar que el banco ya ejecutó este lote <strong>${tipo}</strong>?<br><br>
               Se registrarán los movimientos en tesorería y se descontará el saldo de la cuenta origen.
               Esta acción no se puede deshacer desde aquí.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, confirmar',
        cancelButtonText: 'Cancelar',
    }).then((result) => {
        if (!result.isConfirmed) return;

        fetch(`${url_global}/lotes-pago/${uuid}/confirmar`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
        })
            .then(r => {
                if (r.status === 419 || r.redirected) return Promise.reject('sesion_expirada');
                return r.json().then(d => ({ ok: r.ok, d }));
            })
            .then(({ ok, d }) => {
                if (!ok) {
                    Swal.fire('No se pudo confirmar', d.message || 'No se pudo confirmar el lote.', 'error');
                    return;
                }
                aplicarFiltrosLotes();
                Swal.fire({ title: 'Lote confirmado', text: d.message, icon: 'success', timer: 2000, showConfirmButton: false });
            })
            .catch((err) => {
                if (err === 'sesion_expirada') {
                    Swal.fire({
                        title: 'Sesión expirada',
                        text: 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo para continuar.',
                        icon: 'warning',
                        confirmButtonText: 'Recargar',
                    }).then(() => window.location.reload());
                    return;
                }
                Swal.fire('Error', 'Error al confirmar el lote. Intente de nuevo.', 'error');
            });
    });
}

function abrirModalFecha(uuid, tipo, fechaISO) {
    document.getElementById('form_fecha').action = `${url_global}/lotes-pago/${uuid}/fecha`;
    document.getElementById('lbl_info_lote_fecha').textContent = `Lote ${tipo}`;
    document.getElementById('input_fecha_lote').value = fechaISO;

    new bootstrap.Modal(document.getElementById('modalFecha')).show();
}

document.getElementById('form_fecha').addEventListener('submit', function (e) {
    e.preventDefault();
    const form = e.target;
    const btn = form.querySelector('button[type="submit"]');
    const iconoOriginal = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';

    fetch(form.action, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: new FormData(form),
    })
        .then(r => {
            if (r.status === 419 || r.redirected) return Promise.reject('sesion_expirada');
            return r.json().then(d => ({ ok: r.ok, d }));
        })
        .then(({ ok, d }) => {
            btn.disabled = false;
            btn.innerHTML = iconoOriginal;
            if (!ok) {
                Swal.fire('No se pudo guardar', d.message || 'No se pudo actualizar la fecha.', 'error');
                return;
            }
            bootstrap.Modal.getInstance(document.getElementById('modalFecha'))?.hide();
            aplicarFiltrosLotes();
            Swal.fire({ title: 'Fecha actualizada', text: d.message, icon: 'success', timer: 2000, showConfirmButton: false });
        })
        .catch((err) => {
            btn.disabled = false;
            btn.innerHTML = iconoOriginal;
            if (err === 'sesion_expirada') {
                Swal.fire({
                    title: 'Sesión expirada',
                    text: 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo para continuar.',
                    icon: 'warning',
                    confirmButtonText: 'Recargar',
                }).then(() => window.location.reload());
                return;
            }
            Swal.fire('Error', 'Error al actualizar la fecha. Intente de nuevo.', 'error');
        });
});

function abrirModalCodigo(uuid, tipo, fecha, estado) {
    document.getElementById('lbl_info_lote').textContent = `Lote ${tipo} — ${fecha}`;

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCodigo')).show();

    cargarDetalleLoteModal(uuid, estado);
}

// Recarga solo el contenido del modal (tabla de pagos) sin tocar su visibilidad —
// se usa tanto al abrirlo por primera vez como al refrescarlo tras agregar/quitar
// un pago, para no volver a invocar .show() sobre un modal que ya está abierto
// (eso duplicaba el backdrop y dejaba la pantalla oscurecida al cerrar con la X).
// Select de boleta: las registradas en las entregas del camión/contrato del pago.
// Si el pago ya tenía una boleta que no está en la lista, se conserva como "(actual)".
function _escLote(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function _opcionesBoletaLote(p) {
    const lista = (p.boletas || []).slice();
    if (p.boleta && !lista.some(b => b.boleta === p.boleta)) lista.unshift({ boleta: p.boleta, placa: '', actual: true });
    let html = `<option value="">${lista.length ? '— Sin boleta —' : '— Sin boletas registradas —'}</option>`;
    lista.forEach(b => {
        html += `<option value="${_escLote(b.boleta)}" ${b.boleta === p.boleta ? 'selected' : ''}>${_escLote(b.boleta)}${b.placa ? ' · ' + _escLote(b.placa) : ''}${b.actual ? ' (actual)' : ''}</option>`;
    });
    return html;
}

function cargarDetalleLoteModal(uuid, estado) {
    const montoEditable = estado === 'pendiente';
    document.getElementById('codigo_body').innerHTML = `
        <div class="text-center text-muted py-3">
            <span class="spinner-border spinner-border-sm me-1"></span>Cargando pagos del lote...
        </div>`;
    fetch(`${url_global}/api/lotes-pago/${uuid}/detalle`)
        .then(r => r.json())
        .then(d => {
            if (d.pagos.length === 0) {
                document.getElementById('codigo_body').innerHTML = '<div class="alert alert-info py-2 mb-0">Este lote no tiene pagos.</div>';
                return;
            }
            let html = '';
            if (montoEditable && (d.tipo === 'proveedor' || d.tipo === 'camion')) {
                html += `<div id="bloque_agregar_pago" class="mb-3"></div>`;
            }
            html += `<div class="table-responsive"><table class="table table-sm table-bordered mb-0">
                <thead class="table-light"><tr><th>Referencia</th><th class="text-end" style="width:140px">Monto</th><th style="width:150px">Fecha</th><th style="width:220px">Código real</th><th style="width:240px">N° boleta</th><th style="width:140px">Voucher</th><th style="width:110px">Acciones</th></tr></thead>
                <tbody>`;
            let totalMonto = 0;
            const moneda = d.pagos[0]?.moneda ?? '';
            d.pagos.forEach((p, i) => {
                totalMonto += Number(p.monto);
                const celdaMonto = montoEditable
                    ? `<input type="hidden" name="codigos[${i}][monto]" value="${Number(p.monto).toFixed(2)}">
                       <input type="text" inputmode="decimal" class="form-control form-control-sm text-end monto-lote-display"
                              value="${_fmtMontoLote(p.monto)}"
                              oninput="_onInputMontoLote(this)" onblur="_onBlurMontoLote(this)">`
                    : _fmtLote(p.monto, p.moneda);
                html += `<tr id="fila_pago_lote_${p.uuid}">
                    <td>${p.referencia}</td>
                    <td class="text-end">${celdaMonto}</td>
                    <td>${montoEditable ? `<input type="date" class="form-control form-control-sm" name="codigos[${i}][fecha]" value="${p.fecha_iso}" required>` : p.fecha}</td>
                    <td>
                        <input type="hidden" name="codigos[${i}][pago_uuid]" value="${p.uuid}">
                        <input type="text" class="form-control form-control-sm" name="codigos[${i}][codigo_real]"
                               value="${p.codigo ?? ''}" placeholder="Ej: TRF-2026052500123" maxlength="100">
                    </td>
                    <td>
                        <select class="form-select form-select-sm rounded-3" style="min-width:220px" name="codigos[${i}][boleta]" title="Boleta de la entrega a la que corresponde este pago">
                            ${_opcionesBoletaLote(p)}
                        </select>
                    </td>
                    <td>
                        <input type="file" class="form-control form-control-sm" name="codigos[${i}][voucher]" accept=".jpg,.jpeg,.png,.pdf">
                    </td>
                    <td class="text-center">
                        <div class="d-flex gap-1 justify-content-center">
                            <button type="button" class="btn btn-success btn-sm" title="Guardar código/monto/fecha/voucher de este pago"
                                    onclick="guardarFilaLote('${uuid}', '${p.uuid}')">
                                <i class="bi bi-check-lg"></i>
                            </button>
                            ${p.tiene_voucher ? `
                                <a href="${p.voucher_url}${p.voucher_es_imagen ? '?print=1' : ''}" target="_blank" class="btn btn-outline-success btn-sm" title="Ver voucher"><i class="bi bi-file-earmark-check"></i></a>
                                <a href="${p.voucher_url}?download=1" class="btn btn-outline-secondary btn-sm" title="Descargar voucher"><i class="bi bi-download"></i></a>
                            ` : ''}
                            ${montoEditable ? `
                                <button type="button" class="btn btn-outline-danger btn-sm" title="Quitar este pago del lote"
                                        onclick="quitarPagoDeLote('${uuid}', '${p.uuid}', '${p.referencia.replace(/'/g, "\\'")}')">
                                    <i class="bi bi-trash"></i>
                                </button>
                            ` : ''}
                        </div>
                    </td>
                </tr>`;
            });
            html += `<tr class="table-light fw-bold">
                    <td class="text-end">TOTAL</td>
                    <td class="text-end" id="lbl_total_lote" data-moneda="${moneda}">${_fmtLote(totalMonto, moneda)}</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>`;
            html += `</tbody></table></div>`;
            if (montoEditable) {
                html += `<p class="small text-warning mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>
                    Este lote aún está pendiente: puedes corregir los montos antes de confirmar el pago.</p>`;
            }
            document.getElementById('codigo_body').innerHTML = html;
            if (montoEditable && d.tipo === 'proveedor') {
                renderBloqueAgregarPago(uuid);
            }
            if (montoEditable && d.tipo === 'camion') {
                renderBloqueAgregarPagoFlete(uuid);
            }
        })
        .catch(() => {
            document.getElementById('codigo_body').innerHTML = '<div class="alert alert-danger py-2 mb-0">Error al cargar los pagos del lote.</div>';
        });
}

// Formato de dinero del lote: coma para decimales, punto para miles (igual al resto del sistema)
function _fmtMontoLote(n) {
    return new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
}
function _txt2numLote(v) {
    return parseFloat((v || '').replace(/\./g, '').replace(',', '.')) || 0;
}
function _onInputMontoLote(disp) {
    const hidden = disp.previousElementSibling;
    let raw = disp.value.replace(/[^0-9,]/g, '');
    let partes = raw.split(',');
    if (partes.length > 2) raw = partes[0] + ',' + partes.slice(1).join('');
    partes = raw.split(',');
    if (partes[1] !== undefined) partes[1] = partes[1].slice(0, 2);
    const entF  = (partes[0] || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const nuevo = partes[1] !== undefined ? entF + ',' + partes[1] : entF;
    const diff  = nuevo.length - disp.value.length;
    const pos   = (disp.selectionStart || 0) + diff;
    disp.value = nuevo;
    try { disp.setSelectionRange(pos, pos); } catch (_) {}
    hidden.value = _txt2numLote(nuevo) || '';
    recalcularTotalLote();
}
function _onBlurMontoLote(disp) {
    const hidden = disp.previousElementSibling;
    const n = _txt2numLote(disp.value);
    disp.value = n > 0 ? _fmtMontoLote(n) : '';
    hidden.value = n > 0 ? n : '';
    recalcularTotalLote();
}

function recalcularTotalLote() {
    const lbl = document.getElementById('lbl_total_lote');
    if (!lbl) return;
    const inputs = document.querySelectorAll('#codigo_body input[name^="codigos"][name$="[monto]"]');
    let total = 0;
    inputs.forEach(inp => total += Number(inp.value || 0));
    lbl.textContent = _fmtLote(total, lbl.dataset.moneda);
}

// Guarda solo la fila de un pago (código real, monto, fecha y/o voucher) sin tocar
// las demás filas del lote — así una fila sin código no bloquea ni reporta
// error por las que sí se llenaron.
function guardarFilaLote(loteUuid, pagoUuid) {
    const fila = document.getElementById(`fila_pago_lote_${pagoUuid}`);
    if (!fila) return;

    const btn = fila.querySelector('button[onclick^="guardarFilaLote"]');
    const codigoInput = fila.querySelector('input[name$="[codigo_real]"]');
    const voucherInput = fila.querySelector('input[type="file"][name$="[voucher]"]');
    const montoHidden = fila.querySelector('input[type="hidden"][name$="[monto]"]');
    const fechaInput = fila.querySelector('input[type="date"][name$="[fecha]"]');
    const boletaInput = fila.querySelector('[name$="[boleta]"]');

    const formData = new FormData();
    formData.append('codigos[0][pago_uuid]', pagoUuid);
    formData.append('codigos[0][codigo_real]', codigoInput?.value ?? '');
    if (montoHidden) formData.append('codigos[0][monto]', montoHidden.value ?? '');
    if (fechaInput?.value) formData.append('codigos[0][fecha]', fechaInput.value);
    if (boletaInput) formData.append('codigos[0][boleta]', boletaInput.value);
    if (voucherInput?.files?.[0]) formData.append('codigos[0][voucher]', voucherInput.files[0]);

    const iconoOriginal = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    fetch(`${url_global}/lotes-pago/${loteUuid}/codigo`, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: formData,
    })
        .then(r => {
            if (r.status === 419 || r.redirected) {
                return Promise.reject('sesion_expirada');
            }
            return r.json().then(d => ({ ok: r.ok, d }));
        })
        .then(({ ok, d }) => {
            btn.disabled = false;
            btn.innerHTML = iconoOriginal;
            if (!ok) {
                Swal.fire('No se pudo guardar', d.message || 'No se pudo guardar este pago.', 'error');
                return;
            }
            if (voucherInput) voucherInput.value = '';
            Swal.fire({ title: 'Guardado', text: d.message, icon: 'success', timer: 1800, showConfirmButton: false });
            // Refresca el bloque de voucher (Ver/Descargar) de esta fila si cambió
            const pagoActualizado = d.pagos?.[0];
            if (pagoActualizado?.tiene_voucher) {
                const celdaAcciones = fila.querySelector('td:last-child .d-flex');
                const yaTieneLinks = celdaAcciones.querySelector('a[title="Ver voucher"]');
                if (!yaTieneLinks) {
                    celdaAcciones.insertAdjacentHTML('beforeend', `
                        <a href="${pagoActualizado.voucher_url}${pagoActualizado.voucher_es_imagen ? '?print=1' : ''}" target="_blank" class="btn btn-outline-success btn-sm" title="Ver voucher"><i class="bi bi-file-earmark-check"></i></a>
                        <a href="${pagoActualizado.voucher_url}?download=1" class="btn btn-outline-secondary btn-sm" title="Descargar voucher"><i class="bi bi-download"></i></a>`);
                }
            }
        })
        .catch((err) => {
            btn.disabled = false;
            btn.innerHTML = iconoOriginal;
            if (err === 'sesion_expirada') {
                Swal.fire({
                    title: 'Sesión expirada',
                    text: 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo para continuar.',
                    icon: 'warning',
                    confirmButtonText: 'Recargar',
                }).then(() => window.location.reload());
                return;
            }
            Swal.fire('Error', 'Error al guardar este pago. Intente de nuevo.', 'error');
        });
}

function quitarPagoDeLote(loteUuid, pagoUuid, referencia) {
    Swal.fire({
        title: '¿Quitar este pago?',
        html: `El pago de <strong>"${referencia}"</strong> se quitará del lote. Esta acción no se puede deshacer.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, quitar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
    }).then((result) => {
        if (!result.isConfirmed) return;

        const fila = document.getElementById(`fila_pago_lote_${pagoUuid}`);
        const btn = fila?.querySelector('button');
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }

        fetch(`${url_global}/lotes-pago/${loteUuid}/pago/${pagoUuid}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
        })
            .then(r => {
                // Si la sesión expiró, Laravel redirige a /login (status 419 o
                // una respuesta que ya no es JSON) en vez de devolver el JSON
                // esperado — se detecta aparte para dar un mensaje claro.
                if (r.status === 419 || r.redirected) {
                    return Promise.reject('sesion_expirada');
                }
                return r.json().catch(() => ({})).then(d => ({ ok: r.ok, d }));
            })
            .then(({ ok, d }) => {
                if (!ok) {
                    Swal.fire('No se pudo quitar', d.message || 'No se pudo quitar el pago.', 'error');
                    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-trash"></i>'; }
                    return;
                }
                fila?.remove();
                recalcularTotalLote();
                Swal.fire({
                    title: 'Pago quitado',
                    text: d.message || 'El pago fue quitado del lote.',
                    icon: 'success',
                    timer: 2000,
                    showConfirmButton: false,
                });
            })
            .catch((err) => {
                if (err === 'sesion_expirada') {
                    Swal.fire({
                        title: 'Sesión expirada',
                        text: 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo para continuar.',
                        icon: 'warning',
                        confirmButtonText: 'Recargar',
                    }).then(() => window.location.reload());
                    return;
                }
                Swal.fire('Error', 'Error al quitar el pago. Intente de nuevo.', 'error');
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-trash"></i>'; }
            });
    });
}

// ===== Agregar pago a un lote de proveedor pendiente =====
function renderBloqueAgregarPago(loteUuid) {
    const cont = document.getElementById('bloque_agregar_pago');
    if (!cont) return;
    cont.innerHTML = `
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="abrirFormAgregarPago('${loteUuid}')">
            <i class="bi bi-plus-lg me-1"></i>Agregar pago
        </button>`;
}

function abrirFormAgregarPago(loteUuid) {
    const cont = document.getElementById('bloque_agregar_pago');
    cont.innerHTML = `
        <div class="border rounded p-3 bg-light">
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small mb-1">Contrato</label>
                    <select id="ap_contrato" class="form-select form-select-sm">
                        <option value="">Cargando contratos...</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Monto</label>
                    <input type="hidden" id="ap_monto_hidden">
                    <input type="text" inputmode="decimal" id="ap_monto_display" class="form-control form-control-sm text-end"
                           placeholder="0,00" oninput="_onInputMontoLote(this); actualizarSaldoRestanteContrato();" onblur="_onBlurMontoLoteSinTotal(this); actualizarSaldoRestanteContrato();" disabled>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Cuenta destino</label>
                    <select id="ap_cuenta_destino" class="form-select form-select-sm" disabled>
                        <option value="">—</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-success btn-sm" title="Guardar" onclick="guardarPagoNuevo('${loteUuid}')">
                        <i class="bi bi-check-lg"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" title="Cancelar" onclick="renderBloqueAgregarPago('${loteUuid}')">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
            <small id="ap_saldo_info" class="text-muted d-block mt-1"></small>
        </div>`;

    fetch(`${url_global}/api/lotes-pago/${loteUuid}/contratos-disponibles`)
        .then(r => r.json())
        .then(d => {
            window._apContratos = d.contratos;
            window._apCuentasPorProveedor = d.cuentas_por_proveedor;
            const sel = document.getElementById('ap_contrato');
            if (d.contratos.length === 0) {
                sel.innerHTML = '<option value="">No hay contratos con saldo pendiente</option>';
                return;
            }
            sel.innerHTML = '<option value="">— Seleccione —</option>' +
                d.contratos.map(c => `<option value="${c.id}">${c.label} (saldo ${c.moneda} ${_fmtMontoLote(c.saldo_pendiente)})</option>`).join('');
            $(sel).select2({
                placeholder: '— Seleccione —',
                dropdownParent: $('#modalCodigo'),
                width: '100%',
                language: { noResults: () => 'No se encontró ningún contrato.', searching: () => 'Buscando...' },
            }).on('change', onCambiarContratoAgregarPago);
        })
        .catch(() => {
            document.getElementById('ap_contrato').innerHTML = '<option value="">Error al cargar</option>';
        });
}

function onCambiarContratoAgregarPago() {
    const sel = document.getElementById('ap_contrato');
    const contratoId = sel.value;
    const montoDisp = document.getElementById('ap_monto_display');
    const cuentaSel = document.getElementById('ap_cuenta_destino');
    const info = document.getElementById('ap_saldo_info');

    if (!contratoId) {
        montoDisp.disabled = true;
        cuentaSel.disabled = true;
        cuentaSel.innerHTML = '<option value="">—</option>';
        info.textContent = '';
        return;
    }

    const contrato = (window._apContratos || []).find(c => String(c.id) === contratoId);
    window._apContratoActual = contrato || null;
    montoDisp.disabled = false;
    montoDisp.value = '';
    document.getElementById('ap_monto_hidden').value = '';
    actualizarSaldoRestanteContrato();

    const cuentas = (window._apCuentasPorProveedor || {})[contrato?.proveedor_id] || [];
    cuentaSel.disabled = false;
    cuentaSel.innerHTML = cuentas.length
        ? '<option value="">— Seleccione —</option>' + cuentas.map(c => `<option value="${c.id}">${c.label}</option>`).join('')
        : '<option value="">Sin cuentas registradas</option>';
}

// Resta en vivo el monto que se va escribiendo del saldo pendiente del contrato elegido
function actualizarSaldoRestanteContrato() {
    const info = document.getElementById('ap_saldo_info');
    const contrato = window._apContratoActual;
    if (!info || !contrato) { if (info) info.textContent = ''; return; }

    const monto = _txt2numLote(document.getElementById('ap_monto_display')?.value || '');
    const restante = contrato.saldo_pendiente - monto;
    info.innerHTML = monto > 0
        ? `Saldo pendiente: ${contrato.moneda} ${_fmtMontoLote(contrato.saldo_pendiente)} &rarr; quedará `
            + `<span class="${restante < 0 ? 'text-danger fw-semibold' : ''}">${contrato.moneda} ${_fmtMontoLote(restante)}</span>`
        : `Saldo pendiente: ${contrato.moneda} ${_fmtMontoLote(contrato.saldo_pendiente)}`;
}

// Variante de _onBlurMontoLote sin recalcular el total del lote (el pago aún no se guardó)
function _onBlurMontoLoteSinTotal(disp) {
    const hidden = document.getElementById('ap_monto_hidden');
    const n = _txt2numLote(disp.value);
    disp.value = n > 0 ? _fmtMontoLote(n) : '';
    hidden.value = n > 0 ? n : '';
}

function guardarPagoNuevo(loteUuid) {
    const contratoId = document.getElementById('ap_contrato').value;
    const monto = document.getElementById('ap_monto_hidden').value;
    const cuentaDestinoId = document.getElementById('ap_cuenta_destino').value;

    if (!contratoId || !monto || !cuentaDestinoId) {
        Swal.fire('Datos incompletos', 'Seleccione el contrato, ingrese el monto y elija la cuenta destino.', 'warning');
        return;
    }

    fetch(`${url_global}/lotes-pago/${loteUuid}/pago`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: JSON.stringify({ contrato_id: contratoId, monto: monto, cuenta_destino_id: cuentaDestinoId }),
    })
        .then(r => r.json().then(d => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
            if (!ok) {
                Swal.fire('No se pudo agregar', d.message || 'No se pudo agregar el pago.', 'error');
                return;
            }
            cargarDetalleLoteModal(loteUuid, 'pendiente');
            Swal.fire({ title: 'Pago agregado', text: d.message, icon: 'success', timer: 2000, showConfirmButton: false });
        })
        .catch(() => {
            Swal.fire('Error', 'Error al agregar el pago. Intente de nuevo.', 'error');
        });
}

// ===== Agregar pago a un lote de camión (flete) pendiente ---------=====
function renderBloqueAgregarPagoFlete(loteUuid) {
    const cont = document.getElementById('bloque_agregar_pago');
    if (!cont) return;
    cont.innerHTML = `
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="abrirFormAgregarPagoFlete('${loteUuid}')">
            <i class="bi bi-plus-lg me-1"></i>Agregar pago
        </button>`;
}

function abrirFormAgregarPagoFlete(loteUuid) {
    const cont = document.getElementById('bloque_agregar_pago');
    cont.innerHTML = `
        <div class="border rounded p-3 bg-light">
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small mb-1">Flete</label>
                    <select id="apf_flete" class="form-select form-select-sm">
                        <option value="">Cargando fletes...</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Monto</label>
                    <input type="hidden" id="apf_monto_hidden">
                    <input type="text" inputmode="decimal" id="apf_monto_display" class="form-control form-control-sm text-end"
                           placeholder="0,00" oninput="_onInputMontoLote(this); actualizarSaldoRestanteFlete();" onblur="_onBlurMontoLoteSinTotalFlete(this); actualizarSaldoRestanteFlete();" disabled>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Cuenta destino</label>
                    <select id="apf_cuenta_destino" class="form-select form-select-sm" disabled>
                        <option value="">—</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-success btn-sm" title="Guardar" onclick="guardarPagoFleteNuevo('${loteUuid}')">
                        <i class="bi bi-check-lg"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" title="Cancelar" onclick="renderBloqueAgregarPagoFlete('${loteUuid}')">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
            <small id="apf_saldo_info" class="text-muted d-block mt-1"></small>
        </div>`;

    fetch(`${url_global}/api/lotes-pago/${loteUuid}/fletes-disponibles`)
        .then(r => r.json())
        .then(d => {
            window._apfFletes = d.fletes;
            const sel = document.getElementById('apf_flete');
            if (d.fletes.length === 0) {
                sel.innerHTML = '<option value="">No hay fletes con saldo pendiente</option>';
                return;
            }
            sel.innerHTML = '<option value="">— Seleccione —</option>' +
                d.fletes.map(f => `<option value="${f.id}">${f.label} (saldo ${_fmtMontoLote(f.saldo_pendiente)})</option>`).join('');
            $(sel).select2({
                placeholder: '— Seleccione —',
                dropdownParent: $('#modalCodigo'),
                width: '100%',
                language: { noResults: () => 'No se encontró ningún flete.', searching: () => 'Buscando...' },
            }).on('change', onCambiarFleteAgregarPago);
        })
        .catch(() => {
            document.getElementById('apf_flete').innerHTML = '<option value="">Error al cargar</option>';
        });
}

function onCambiarFleteAgregarPago() {
    const sel = document.getElementById('apf_flete');
    const fleteId = sel.value;
    const montoDisp = document.getElementById('apf_monto_display');
    const cuentaSel = document.getElementById('apf_cuenta_destino');
    const info = document.getElementById('apf_saldo_info');

    if (!fleteId) {
        montoDisp.disabled = true;
        cuentaSel.disabled = true;
        cuentaSel.innerHTML = '<option value="">—</option>';
        info.textContent = '';
        return;
    }

    const flete = (window._apfFletes || []).find(f => String(f.id) === fleteId);
    window._apfFleteActual = flete || null;
    montoDisp.disabled = false;
    montoDisp.value = '';
    document.getElementById('apf_monto_hidden').value = '';
    actualizarSaldoRestanteFlete();

    const cuentas = flete?.cuentas || [];
    cuentaSel.disabled = false;
    cuentaSel.innerHTML = cuentas.length
        ? '<option value="">— Sin cuenta destino —</option>' + cuentas.map(c => `<option value="${c.id}">${c.label}</option>`).join('')
        : '<option value="">Sin cuentas registradas</option>';
}

// Resta en vivo el monto que se va escribiendo del saldo pendiente del flete elegido
function actualizarSaldoRestanteFlete() {
    const info = document.getElementById('apf_saldo_info');
    const flete = window._apfFleteActual;
    if (!info || !flete) { if (info) info.textContent = ''; return; }

    const monto = _txt2numLote(document.getElementById('apf_monto_display')?.value || '');
    const restante = flete.saldo_pendiente - monto;
    info.innerHTML = monto > 0
        ? `Saldo pendiente: ${_fmtMontoLote(flete.saldo_pendiente)} &rarr; quedará `
            + `<span class="${restante < 0 ? 'text-danger fw-semibold' : ''}">${_fmtMontoLote(restante)}</span>`
        : `Saldo pendiente: ${_fmtMontoLote(flete.saldo_pendiente)}`;
}

// Variante de _onBlurMontoLote sin recalcular el total del lote (el pago aún no se guardó)
function _onBlurMontoLoteSinTotalFlete(disp) {
    const hidden = document.getElementById('apf_monto_hidden');
    const n = _txt2numLote(disp.value);
    disp.value = n > 0 ? _fmtMontoLote(n) : '';
    hidden.value = n > 0 ? n : '';
}

function guardarPagoFleteNuevo(loteUuid) {
    const fleteId = document.getElementById('apf_flete').value;
    const monto = document.getElementById('apf_monto_hidden').value;
    const cuentaDestinoId = document.getElementById('apf_cuenta_destino').value;

    if (!fleteId || !monto) {
        Swal.fire('Datos incompletos', 'Seleccione el flete e ingrese el monto.', 'warning');
        return;
    }

    fetch(`${url_global}/lotes-pago/${loteUuid}/pago-flete`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: JSON.stringify({ contrato_camion_id: fleteId, monto: monto, cuenta_destino_id: cuentaDestinoId || null }),
    })
        .then(r => r.json().then(d => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
            if (!ok) {
                Swal.fire('No se pudo agregar', d.message || 'No se pudo agregar el pago.', 'error');
                return;
            }
            cargarDetalleLoteModal(loteUuid, 'pendiente');
            Swal.fire({ title: 'Pago agregado', text: d.message, icon: 'success', timer: 2000, showConfirmButton: false });
        })
        .catch(() => {
            Swal.fire('Error', 'Error al agregar el pago. Intente de nuevo.', 'error');
        });
}

// ===== Eliminar lote: modal con detalle de pagos antes de confirmar =====
const _fmtLote = (n, mon) => `${mon} ${new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n)}`;

function abrirModalEliminarLote(uuid, tipo, fecha) {
    document.getElementById('del_lbl_info_lote').textContent = `Lote ${tipo} — ${fecha}`;
    document.getElementById('form_eliminar_lote').action = `${url_global}/lotes-pago/${uuid}`;
    document.getElementById('del_body').innerHTML = `
        <div class="text-center text-muted py-3">
            <span class="spinner-border spinner-border-sm me-1"></span>Cargando pagos del lote...
        </div>`;
    document.getElementById('btn_confirmar_eliminar_lote').disabled = true;

    new bootstrap.Modal(document.getElementById('modalEliminarLote')).show();

    fetch(`${url_global}/api/lotes-pago/${uuid}/detalle`)
        .then(r => r.json())
        .then(d => {
            let html = `<p class="small text-muted mb-2">Se eliminarán <strong>${d.total_pagos}</strong> pago(s):</p>`;
            if (d.pagos.length > 0) {
                html += `<div class="table-responsive" style="max-height:300px;overflow-y:auto;">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light"><tr><th>Referencia</th><th class="text-end">Monto</th><th>Fecha</th></tr></thead>
                        <tbody>`;
                d.pagos.forEach(p => {
                    html += `<tr><td>${p.referencia}</td><td class="text-end">${_fmtLote(p.monto, p.moneda)}</td><td>${p.fecha}</td></tr>`;
                });
                html += `</tbody></table></div>`;
            }
            document.getElementById('del_body').innerHTML = html;
            document.getElementById('btn_confirmar_eliminar_lote').disabled = false;
        })
        .catch(() => {
            document.getElementById('del_body').innerHTML = '<div class="alert alert-danger py-2 mb-0">Error al cargar el detalle del lote.</div>';
        });
}

document.getElementById('form_eliminar_lote').addEventListener('submit', function (e) {
    e.preventDefault();
    const form = e.target;
    const btn = document.getElementById('btn_confirmar_eliminar_lote');
    const iconoOriginal = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Eliminando...';

    fetch(form.action, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
    })
        .then(r => {
            if (r.status === 419 || r.redirected) return Promise.reject('sesion_expirada');
            return r.json().then(d => ({ ok: r.ok, d }));
        })
        .then(({ ok, d }) => {
            btn.disabled = false;
            btn.innerHTML = iconoOriginal;
            if (!ok) {
                Swal.fire('No se pudo eliminar', d.message || 'No se pudo eliminar el lote.', 'error');
                return;
            }
            bootstrap.Modal.getInstance(document.getElementById('modalEliminarLote'))?.hide();
            aplicarFiltrosLotes();
            Swal.fire({ title: 'Lote eliminado', text: d.message, icon: 'success', timer: 2000, showConfirmButton: false });
        })
        .catch((err) => {
            btn.disabled = false;
            btn.innerHTML = iconoOriginal;
            if (err === 'sesion_expirada') {
                Swal.fire({
                    title: 'Sesión expirada',
                    text: 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo para continuar.',
                    icon: 'warning',
                    confirmButtonText: 'Recargar',
                }).then(() => window.location.reload());
                return;
            }
            Swal.fire('Error', 'Error al eliminar el lote. Intente de nuevo.', 'error');
        });
});

// ===== Ver / descargar Excel formato banco de un lote (proveedor o camión) =====
let _excelLoteCols  = [];
let _excelLoteFilas = [];
let _excelLoteNombre = '';

function abrirModalExcelLote(uuid, tipo, fecha) {
    document.getElementById('excel_lbl_info_lote').textContent = `Lote ${tipo} — ${fecha}`;
    document.getElementById('excel_body').innerHTML = `
        <div class="text-center text-muted py-3">
            <span class="spinner-border spinner-border-sm me-1"></span>Cargando datos del lote...
        </div>`;
    document.getElementById('excel_lbl_total').textContent = '';
    document.getElementById('btn_descargar_excel_lote').disabled = true;
    _excelLoteNombre = `lote_${tipo.toLowerCase()}_${fecha.replace(/\//g, '')}`;

    new bootstrap.Modal(document.getElementById('modalExcelLote')).show();

    fetch(`${url_global}/api/lotes-pago/${uuid}/excel`)
        .then(r => r.json())
        .then(d => {
            _excelLoteCols  = d.cols;
            _excelLoteFilas = d.filas;

            let html = `<div class="table-responsive"><table class="table table-bordered table-sm" style="font-size:.8rem">
                <thead><tr style="background:#1d7a3a;color:#fff;white-space:nowrap">`;
            d.cols.forEach(c => html += `<th>${c}</th>`);
            html += `</tr></thead><tbody>`;
            d.filas.forEach(fila => {
                html += '<tr>' + fila.map(v => `<td>${v ?? ''}</td>`).join('') + '</tr>';
            });
            html += `</tbody></table></div>`;

            document.getElementById('excel_body').innerHTML = html;
            document.getElementById('excel_lbl_total').innerHTML = `<strong>Total: <span class="text-success">${_fmtLote(d.total, d.moneda)}</span></strong>`;
            document.getElementById('btn_descargar_excel_lote').disabled = d.filas.length === 0;
        })
        .catch(() => {
            document.getElementById('excel_body').innerHTML = '<div class="alert alert-danger py-2 mb-0">Error al cargar el Excel del lote.</div>';
        });
}

function descargarExcelLote() {
    _exportarXlsxLote(_excelLoteCols, _excelLoteFilas, 'Hoja 1', `${_excelLoteNombre}.xlsx`);
}

// ---- Generador XLSX con cabecera estilizada (fondo verde oscuro + texto blanco + negrita) ----
function _exportarXlsxLote(headers, rows, sheetName, filename) {
    const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

    const styleXml = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1A6B2F"/></patternFill></fill>
  </fills>
  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="2">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1">
      <alignment horizontal="center" vertical="center"/>
    </xf>
  </cellXfs>
</styleSheet>`;

    const colLetter = i => { let s='', n=i+1; while(n>0){s=String.fromCharCode(65+(n-1)%26)+s;n=Math.floor((n-1)/26);} return s; };

    const colWidths = [20.6, 23.6, 23.9, 40.4, 25.6, 20.6, 22.6, 22.4, 24.1, 24.6, 25.7, 20.3, 22.0, 19.0, 25.9, 25.9, 25.9];
    let colsXml = '<cols>';
    colWidths.forEach((w, ci) => { colsXml += `<col min="${ci+1}" max="${ci+1}" width="${w}" customWidth="1"/>`; });
    colsXml += '</cols>';

    let sheetData = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  ${colsXml}
  <sheetData>
    <row r="1">`;
    headers.forEach((h, ci) => {
        sheetData += `<c r="${colLetter(ci)}1" t="inlineStr" s="1"><is><t>${esc(h)}</t></is></c>`;
    });
    sheetData += `</row>`;
    rows.forEach((row, ri) => {
        sheetData += `<row r="${ri+2}">`;
        row.forEach((val, ci) => {
            sheetData += `<c r="${colLetter(ci)}${ri+2}" t="inlineStr"><is><t>${esc(val)}</t></is></c>`;
        });
        sheetData += `</row>`;
    });
    sheetData += `</sheetData></worksheet>`;

    const wb = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets><sheet name="${esc(sheetName)}" sheetId="1" r:id="rId1"/></sheets>
</workbook>`;

    const rels = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>`;

    const contentTypes = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>`;

    const rootRels = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>`;

    const zip = new JSZip();
    zip.file('[Content_Types].xml', contentTypes);
    zip.folder('_rels').file('.rels', rootRels);
    const xl = zip.folder('xl');
    xl.file('workbook.xml', wb);
    xl.file('styles.xml', styleXml);
    xl.folder('_rels').file('workbook.xml.rels', rels);
    xl.folder('worksheets').file('sheet1.xml', sheetData);

    zip.generateAsync({ type: 'blob', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
       .then(blob => {
           const url = URL.createObjectURL(blob);
           const a = document.createElement('a');
           a.href = url; a.download = filename; a.click();
           URL.revokeObjectURL(url);
       });
}
</script>
@endsection
