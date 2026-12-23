@extends('layouts.app')
@section('titulo','Contratos')
@section('content')

<div class="pagetitle">
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <h1>GESTIÓN DE CONTRATOS</h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
                    <li class="breadcrumb-item active">Contratos</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex gap-2">
            <button type="button"
                    class="btn btn-outline-primary btn-sm btn-iniciar-tour"
                    data-steps='[
                        {"intro":"📄 Bienvenido al módulo <b>Contratos</b>. Aquí registras y haces seguimiento a las compras y ventas de chatarra. Te muestro cómo está organizado."},
                        {"element":"#datos","intro":"📑 Esta es la lista de todos los contratos registrados. Cada fila es un contrato con su proveedor, clientes, fechas y montos.","position":"top"},
                        {"element":"#datos thead th:nth-child(2)","intro":"🏷️ La columna <b>Tipo</b> indica si el contrato es <b>Nacional</b> (dentro del país) o <b>Internacional</b>.","position":"bottom"},
                        {"element":"#datos thead th:nth-child(7)","intro":"⚖️ En <b>Toneladas</b> verás una barra de avance: en verde lo ya entregado y en celeste lo que está en tránsito.","position":"bottom"},
                        {"element":"#datos thead th:nth-child(8)","intro":"💲 El <b>Monto al Proveedor</b> es lo que se le pagará. Si dice <i>Envíos cerrados</i>, ese contrato ya no admite cambios.","position":"bottom"},
                        {"element":"#datos tbody tr:first-child .btn-group","intro":"⚙️ Con el botón <b>Opciones</b> de cada fila gestionas sus camiones, ves el detalle, editas o eliminas el contrato.","position":"left"},
                        {"element":"#btnNuevoContrato","intro":"➕ Para crear un contrato nuevo, usa este botón <b>Nuevo Contrato</b>. ¡Eso es todo!","position":"left"}
                    ]'>
                <i class="bi bi-question-circle"></i>
            </button>
            <button type="button" id="btnDescargarExcelContratos" class="btn btn-outline-success btn-sm" onclick="previsualizarExcelContratos()">
                <i class="bi bi-file-earmark-excel"></i> Descargar Excel
            </button>
            @can('contratos.create')
            <button type="button" id="btnNuevoContrato" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalContrato" onclick="resetModalContrato()">
                <i class="bi bi-plus-lg"></i> Nuevo Contrato
            </button>
            @endcan
        </div>
    </div>
</div>

<section class="section">
    <div class="row">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Contratos Registrados</h5>
                    <p class="text-muted small mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Registra y hace seguimiento a los contratos de compra y venta de chatarra celebrados con clientes y proveedores.
                        Cada contrato puede tener camiones asignados para la entrega del material y un documento PDF adjunto como respaldo legal.
                    </p>

                    {{-- ===== FILTROS ===== --}}
                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1"><i class="bi bi-search"></i> N° Contrato</label>
                            <input type="text" class="form-control" id="filtro_numero_contrato"
                                   placeholder="Ej: CT0926-066" oninput="aplicarFiltrosContratos()">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1"><i class="bi bi-tag"></i> Tipo</label>
                            <select class="form-select" id="filtro_tipo" onchange="aplicarFiltrosContratos()">
                                <option value="">— Todos —</option>
                                <option value="Nacional">Nacional</option>
                                <option value="Internacional">Internacional</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1"><i class="bi bi-box-seam"></i> Proveedor</label>
                            <select class="form-select" id="filtro_proveedor_contrato" onchange="aplicarFiltrosContratos()">
                                <option value="">— Todos —</option>
                                @foreach($proveedores as $prov)
                                    <option value="{{ $prov->id }}">{{ $prov->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1"><i class="bi bi-people"></i> Cliente</label>
                            <select class="form-select" id="filtro_cliente_contrato" onchange="aplicarFiltrosContratos()">
                                <option value="">— Todos —</option>
                                @foreach($clientes as $cli)
                                    <option value="{{ $cli->id }}">{{ $cli->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold mb-1"><i class="bi bi-truck"></i> Envíos</label>
                            <select class="form-select" id="filtro_envios_contrato" onchange="aplicarFiltrosContratos()">
                                <option value="">— Todos —</option>
                                <option value="con">Con envíos</option>
                                <option value="sin">Sin envíos</option>
                            </select>
                        </div>
                        <div class="col-auto">
                            <button class="btn btn-outline-secondary btn-sm" onclick="limpiarFiltrosContratos()">
                                <i class="bi bi-x-circle"></i> Limpiar
                            </button>
                        </div>
                        <div class="col-auto ms-auto">
                            <small class="text-muted">
                                Mostrando <span id="lbl_count_contratos">{{ $contratos->count() }}</span> contrato(s)
                                — generado el {{ now()->format('d/m/Y H:i') }}
                            </small>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table id="datos" class="table table-hover table-bordered table-sm">
                            <thead>
                                <tr>
                                    <th style="white-space:nowrap; width:1%;">N° Contrato</th>
                                    <th>Tipo</th>
                                    <th>Proveedor</th>
                                    <th style="max-width:180px;">Clientes</th>
                                    <th>Material</th>
                                    <th>Fecha Inicio</th>
                                    <th>Fecha Fin</th>
                                    <th>Toneladas</th>
                                    <th>Monto al Proveedor</th>
                                    <th>Fecha Registro</th>
                                    <th>Registrado por</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($contratos as $c)
                                @php $clientesEntregados = $c->clientes_entregados; @endphp
                                <tr data-tipo="{{ $c->tipo_contrato }}" data-proveedor-id="{{ $c->proveedor_id }}" data-clientes-ids="{{ $clientesEntregados->pluck('id')->implode(',') }}" data-numero-contrato="{{ $c->numero_contrato }}" data-tiene-envios="{{ $c->contratoCamiones->isNotEmpty() ? 'con' : 'sin' }}">
                                    <td style="white-space:nowrap;"><span class="fw-bold text-primary">{{ $c->numero_contrato }}</span></td>
                                    <td>
                                        @if($c->tipo_contrato === 'Nacional')
                                            <span class="badge bg-info text-dark">Nacional</span>
                                        @else
                                            <span class="badge bg-primary">Internacional</span>
                                        @endif
                                    </td>
                                    <td>{{ $c->proveedor->nombre }} <small class="text-muted">({{ $c->proveedor->pais->valor ?? '-' }})</small></td>
                                    <td style="max-width:180px;">
                                        @forelse($clientesEntregados as $cli)
                                            <span class="badge bg-light text-dark border d-inline-block text-truncate"
                                                  style="max-width:160px; vertical-align:middle;"
                                                  title="{{ $cli->nombre }}"
                                                  data-bs-toggle="tooltip">{{ $cli->nombre }}</span>
                                        @empty
                                            <small class="text-muted">—</small>
                                        @endforelse
                                    </td>
                                    <td>
                                        @forelse($c->tipos_chatarra_entregados as $tipo)
                                            <span class="badge bg-{{ $tipo === 'Fundido' ? 'dark' : 'secondary' }}">
                                                <i class="bi bi-fire"></i> {{ $tipo }}
                                            </span>
                                        @empty
                                            <small class="text-muted">—</small>
                                        @endforelse
                                    </td>
                                    <td>{{ $c->fecha_inicio?->format('d/m/Y') ?? '-' }}</td>
                                    <td>{{ $c->fecha_fin?->format('d/m/Y') ?? '-' }}</td>
                                    <td class="text-center">
                                        @if($c->toneladas_contrato)
                                            @php
                                                $total      = (float) $c->toneladas_contrato;
                                                $entregadas = $c->toneladas_entregadas;
                                                $enTransito = $c->toneladas_en_transito;
                                                $pctEnt     = min(100, round(($entregadas / $total) * 100, 1));
                                                $pctTra     = min(100 - $pctEnt, round(($enTransito / $total) * 100, 1));
                                                $tPendiente = max(0, $total - $entregadas - $enTransito);
                                            @endphp
                                            <div class="progress" style="height:16px; min-width:90px;">
                                                @if($pctEnt > 0)
                                                <div class="progress-bar bg-success" style="width:{{ $pctEnt }}%">
                                                    @if($pctEnt >= 15){{ $pctEnt }}%@endif
                                                </div>
                                                @endif
                                                @if($pctTra > 0)
                                                <div class="progress-bar" style="width:{{ $pctTra }}%; background:#38bdf8;">
                                                    @if($pctTra >= 15){{ $pctTra }}%@endif
                                                </div>
                                                @endif
                                            </div>
                                            <small class="text-muted">
                                                @if($entregadas > 0)
                                                    <span class="text-success fw-semibold">{{ number_format($entregadas,2,',','.') }}t</span> /
                                                @endif
                                                <span style="color:#0ea5e9;">{{ number_format($enTransito,2,',','.') }}t</span>
                                                @if($tPendiente > 0)
                                                    / <span>{{ number_format($tPendiente,2,',','.') }}t pend.</span>
                                                @endif
                                            </small>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $c->moneda }} {{ number_format($c->monto_total, 2, ',', '.') }}
                                        @if($c->envios_cerrados)
                                            <br><span class="badge bg-danger mt-1" style="font-size:.65rem">
                                                <i class="bi bi-lock-fill me-1"></i>Envíos cerrados
                                            </span>
                                        @endif
                                        @if($c->pagos_cerrados)
                                            <br><span class="badge bg-dark mt-1" style="font-size:.65rem">
                                                <i class="bi bi-lock-fill me-1"></i>Pagos cerrados
                                            </span>
                                        @endif
                                    </td>
                                    <td style="white-space:nowrap;">{{ $c->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>{{ $c->usuarioCreador->name ?? '—' }}</td>
                                    <td class="text-center">
                                        <div class="btn-group">
                                            <button class="btn btn-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">Opciones</button>
                                            <ul class="dropdown-menu">
                                                @can('contratos.index')
                                                <li>
                                                    <a class="dropdown-item" href="{{ route('contratos.camiones', $c->uuid) }}">
                                                        <i class="bi bi-truck"></i>
                                                        {{ $c->envios_cerrados ? 'Ver Camiones' : 'Gestionar Camiones' }}
                                                    </a>
                                                </li>
                                                @endcan
                                                @can('tramo.edit')
                                                <li>
                                                    <a class="dropdown-item" href="#" onclick="abrirModalBoletas('{{ $c->uuid }}', '{{ $c->numero_contrato }}'); return false;">
                                                        <i class="bi bi-receipt"></i> Editar boletas
                                                    </a>
                                                </li>
                                                @endcan
                                                @can('contratos.cerrar')
                                                @if(!$c->envios_cerrados)
                                                <li>
                                                    <a class="dropdown-item text-warning" href="{{ route('contratos.cerrar', $c->uuid) }}"
                                                        onclick="return confirm('¿Cerrar envíos del contrato {{ $c->numero_contrato }}? Ya no se podrán agregar más camiones.')">
                                                        <i class="bi bi-lock"></i> Cierre de Envíos
                                                    </a>
                                                </li>
                                                @else
                                                <li>
                                                    <a class="dropdown-item text-success" href="{{ route('contratos.descerrar', $c->uuid) }}"
                                                        onclick="return confirm('¿Reabrir los envíos del contrato {{ $c->numero_contrato }}? Volverá a estar editable y saldrá de la liquidación de envíos.')">
                                                        <i class="bi bi-unlock"></i> Reabrir Envíos
                                                    </a>
                                                </li>
                                                @endif
                                                @endcan
                                                @can('pagos_proveedores.cerrar')
                                                @if($c->pagos_cerrados)
                                                <li>
                                                    <a class="dropdown-item text-success" href="#" onclick="accionPagosContrato('{{ $c->uuid }}', 'reabrir-pagos', '¿Reabrir los pagos del contrato {{ $c->numero_contrato }}?'); return false;">
                                                        <i class="bi bi-unlock"></i> Reabrir Pagos
                                                    </a>
                                                </li>
                                                @elseif($c->envios_cerrados)
                                                <li>
                                                    <a class="dropdown-item text-dark" href="#" onclick="accionPagosContrato('{{ $c->uuid }}', 'cerrar-pagos', '¿Cerrar los pagos del contrato {{ $c->numero_contrato }}? Ya no se podrán registrar, editar ni eliminar pagos.'); return false;">
                                                        <i class="bi bi-lock"></i> Cierre de Pagos
                                                    </a>
                                                </li>
                                                @endif
                                                @endcan
                                                @can('contratos.index')
                                                @forelse($c->documentos as $doc)
                                                <li>
                                                    <a class="dropdown-item text-danger" href="{{ route('contratos.documento', $doc->uuid) }}{{ es_imagen_archivo($doc->archivo) ? '?print=1' : '' }}" target="_blank" title="Ver documento adjunto del contrato">
                                                        <i class="bi bi-eye"></i> Ver {{ $doc->nombre_original ?: 'documento' }}
                                                    </a>
                                                </li>
                                                <li>
                                                    <a class="dropdown-item" href="{{ route('contratos.documento', $doc->uuid) }}?download=1" title="Descargar documento adjunto del contrato">
                                                        <i class="bi bi-download"></i> Descargar {{ $doc->nombre_original ?: 'documento' }}
                                                    </a>
                                                </li>
                                                @can('contratos.edit')
                                                <li>
                                                    <a class="dropdown-item" href="{{ route('contratos.documento.destroy', $doc->uuid) }}"
                                                       onclick="return confirm('¿Eliminar este documento del contrato?')" title="Eliminar documento">
                                                        <i class="bi bi-x-circle"></i> Quitar {{ $doc->nombre_original ?: 'documento' }}
                                                    </a>
                                                </li>
                                                @endcan
                                                @empty
                                                @endforelse
                                                @endcan
                                                @if($c->envios_cerrados)
                                                    @can('contratos.index')
                                                    <li>
                                                        <a class="dropdown-item" href="#" onclick="verContrato({{ $c->id }}, '{{ $c->uuid }}')">
                                                            <i class="bi bi-eye"></i> Ver información
                                                        </a>
                                                    </li>
                                                    @endcan
                                                @else
                                                    @can('contratos.edit')
                                                    <li>
                                                        <a class="dropdown-item" href="#" onclick="editarContrato({{ $c->id }}, '{{ $c->uuid }}')">
                                                            <i class="bi bi-pencil"></i> Modificar
                                                        </a>
                                                    </li>
                                                    @endcan
                                                @endif
                                                @can('contratos.destroy')
                                                <li>
                                                    <a class="dropdown-item text-danger" href="{{ route('contratos.destroy', $c->uuid) }}"
                                                        onclick="return confirm('¿Eliminar el contrato {{ $c->numero_contrato }}?\n\nEsta acción eliminará también todos los camiones asignados, tramos y pagos asociados. Esta acción no se puede deshacer.')">
                                                        <i class="bi bi-trash"></i> Eliminar
                                                    </a>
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
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ===== MODAL CONTRATO ===== --}}
<div class="modal fade" id="modalContrato" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header position-relative">
                <h5 class="modal-title"><i class="bi bi-file-earmark-text"></i> <span id="tituloContrato">Nuevo Contrato</span></h5>
                <div class="d-flex align-items-center gap-2 position-absolute top-0 end-0 mt-2 me-3">
                    <button type="button"
                            class="btn btn-outline-primary btn-sm btn-iniciar-tour"
                            data-tour-modal="#modalContrato"
                            data-steps='[
                                {"intro":"📝 Este es el formulario para registrar un <b>contrato</b>. Te explico qué va en cada campo. Los marcados con <span style=\"color:#dc3545\">(*)</span> son obligatorios."},
                                {"element":"#numero_contrato_display","intro":"🔢 El <b>N° de Contrato</b> se genera <b>automáticamente</b>. No necesitas escribirlo.","position":"bottom"},
                                {"element":"#tipo_contrato","intro":"🌎 Elige el <b>Tipo</b>: <b>Nacional</b> (dentro del país) o <b>Internacional</b>.","position":"bottom"},
                                {"element":"#proveedor_id","intro":"📦 Selecciona el <b>Proveedor</b> al que le compras la chatarra. La lista viene de tus proveedores registrados.","position":"bottom"},
                                {"element":"#fecha_inicio","intro":"📅 <b>Fecha de Inicio</b> del contrato. Es obligatoria.","position":"bottom"},
                                {"element":"#fecha_fin","intro":"📅 <b>Fecha de Fin</b> (opcional): hasta cuándo rige el contrato.","position":"bottom"},
                                {"element":"#toneladas_contrato","intro":"⚖️ <b>Total de Toneladas</b> pactadas en el contrato. Acepta decimales (ej: 500.000).","position":"top"},
                                {"element":"#monto_total","intro":"💲 <b>Monto total a pagar</b> al proveedor. A la izquierda eliges la <b>moneda</b> (BOB, USD, etc.).","position":"top"},
                                {"element":"#costo_unitario_display","intro":"🧮 <b>Costo Unitario</b>: se calcula automáticamente al ingresar toneladas y monto. También puedes ingresarlo directamente — si tienes toneladas, el monto se calculará solo.","position":"top"},
                                {"element":"#documento_pdf","intro":"📎 Adjunta el <b>documento del contrato</b> firmado (PDF o imagen) como respaldo (opcional, máx. 30 MB).","position":"top"},
                                {"element":"#btnContrato","intro":"💾 Cuando todo esté listo, pulsa <b>Registrar</b> para guardar el contrato.","position":"top"}
                            ]'>
                        <i class="bi bi-question-circle"></i>
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <form id="formContrato" method="POST" action="{{ route('contratos.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_method" id="methodContrato" value="POST">
                <input type="hidden" name="numero_contrato" id="numero_contrato" value="{{ $numeroSiguiente }}">
                <input type="hidden" name="_idempotency_token" id="idempotencyToken" value="{{ $idempotencyToken }}">
                <div class="modal-body">
                    <p>Los campos con <strong class="text-danger">(*)</strong> son obligatorios.</p>
                    <div class="row g-3">

                        {{-- Fila 1: N° Contrato | Tipo | Proveedor --}}
                        <div class="col-md-3">
                            <label class="form-label">N° Contrato</label>
                            <input type="text" class="form-control bg-light fw-bold text-primary"
                                id="numero_contrato_display" value="{{ $numeroSiguiente }}" readonly>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Tipo de Contrato <span class="text-danger">(*)</span></label>
                            <select class="form-select @error('tipo_contrato') is-invalid @enderror"
                                name="tipo_contrato" id="tipo_contrato" required>
                                <option value="">-- Seleccione --</option>
                                <option value="Nacional">Nacional</option>
                                <option value="Internacional">Internacional</option>
                            </select>
                            @error('tipo_contrato')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Proveedor <span class="text-danger">(*)</span></label>
                            <select class="form-select @error('proveedor_id') is-invalid @enderror"
                                name="proveedor_id" id="proveedor_id" required>
                                <option value="">-- Seleccione proveedor --</option>
                                @foreach($proveedores as $pv)
                                    <option value="{{ $pv->id }}">
                                        {{ $pv->nombre }} — {{ $pv->pais->valor ?? '-' }}
                                        @if($pv->nit) (NIT: {{ $pv->nit }}) @endif
                                    </option>
                                @endforeach
                            </select>
                            @error('proveedor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Fila 2: Fecha Inicio | Fecha Fin --}}
                        <div class="col-md-6">
                            <label class="form-label">Fecha Inicio <span class="text-danger">(*)</span></label>
                            <input type="date" class="form-control @error('fecha_inicio') is-invalid @enderror"
                                name="fecha_inicio" id="fecha_inicio" required>
                            @error('fecha_inicio')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Fecha Fin</label>
                            <input type="date" class="form-control @error('fecha_fin') is-invalid @enderror"
                                name="fecha_fin" id="fecha_fin">
                            @error('fecha_fin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Fila 3: Toneladas | Costo Unitario | Moneda+Monto Total --}}
                        <div class="col-md-4">
                            <label class="form-label">Total Toneladas <span class="text-danger">(*)</span></label>
                            <input type="text" inputmode="numeric"
                                class="form-control @error('toneladas_contrato') is-invalid @enderror"
                                id="toneladas_contrato_display" placeholder="0,00" autocomplete="off" required>
                            <input type="hidden" name="toneladas_contrato" id="toneladas_contrato">
                            <small class="text-muted">Toneladas pactadas en el contrato.</small>
                            @error('toneladas_contrato')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Costo Unitario por Tonelada <span class="text-danger">(*)</span></label>
                            <div class="input-group">
                                <span class="input-group-text" id="costoUnitarioMonedaLabel">BOB</span>
                                <input type="text" inputmode="numeric" class="form-control @error('costo_unitario') is-invalid @enderror"
                                    id="costo_unitario_display" placeholder="0,00" autocomplete="off" required>
                                <input type="hidden" name="costo_unitario" id="costo_unitario">
                                <span class="input-group-text">/t</span>
                            </div>
                            <small class="text-muted">Se calcula solo o ingréselo para calcular el monto.</small>
                            @error('costo_unitario')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Monto Total a Pagar al Proveedor <span class="text-danger">(*)</span></label>
                            <div class="input-group">
                                <select class="form-select flex-grow-0" style="width:90px;"
                                    name="moneda" id="moneda" required>
                                    <option value="BOB" selected>BOB</option>
                                    <option value="USD">USD</option>
                                    <option value="EUR">EUR</option>
                                    <option value="BRL">BRL</option>
                                    <option value="ARS">ARS</option>
                                    <option value="PEN">PEN</option>
                                    <option value="CLP">CLP</option>
                                    <option value="PYG">PYG</option>
                                    <option value="COP">COP</option>
                                </select>
                                <input type="text" inputmode="numeric" class="form-control @error('monto_total') is-invalid @enderror"
                                    id="monto_total_display" placeholder="0,00" autocomplete="off">
                                <input type="hidden" name="monto_total" id="monto_total">
                            </div>
                            @error('moneda')<div class="text-danger small">{{ $message }}</div>@enderror
                            @error('monto_total')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>

                        {{-- Solo aplica si la moneda del contrato no es BOB: TC aproximado del
                             día, referencia para convertir toda la línea de venta a bolivianos
                             en el Excel y comparar luego contra el TC real de cada pago. --}}
                        <div class="col-md-4" id="row_tipo_cambio_contrato" style="display:none;">
                            <label class="form-label">Tipo de Cambio aproximado <span class="text-danger">(*)</span></label>
                            <div class="input-group">
                                <span class="input-group-text">1 <span id="tcContratoMonedaLabel">USD</span> =</span>
                                <input type="text" inputmode="numeric" class="form-control @error('tipo_cambio') is-invalid @enderror"
                                    id="tipo_cambio_contrato_display" placeholder="0,00" autocomplete="off">
                                <input type="hidden" name="tipo_cambio" id="tipo_cambio_contrato">
                                <span class="input-group-text">BOB</span>
                            </div>
                            <small class="text-muted">Cambio del día, para seguimiento de ganancia/pérdida cambiaria frente a los pagos.</small>
                            @error('tipo_cambio')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Documentos del contrato (PDF o imagen, varios) --}}
                        <div class="col-md-12">
                            <label class="form-label">Documentos del Contrato</label>
                            <div id="docsActualesInfo" class="mb-2 d-none"></div>
                            <div id="documentosContainer">
                                <div class="input-group mb-2">
                                    <input type="file" class="form-control @error('documentos.0') is-invalid @enderror"
                                        name="documentos[]" accept=".pdf,.png,.jpg,.jpeg">
                                    <button type="button" class="btn btn-outline-secondary" onclick="agregarCampoDocumento()" title="Agregar otro documento">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted">Archivos PDF, PNG, JPG o JPEG. Tamaño máximo: 30 MB cada uno. Se van acumulando, no reemplazan los anteriores.</small>
                            @error('documentos.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnContrato">Registrar</button>
                </div>
            </form>
            <script>
                document.getElementById('formContrato').addEventListener('submit', function(e) {
                    const btn = document.getElementById('btnContrato');
                    if (btn.disabled) { e.preventDefault(); return; }
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';
                });
            </script>
        </div>
    </div>
</div>

{{-- Modal: número de boleta de cada entrega del contrato --}}
<div class="modal fade" id="modalBoletas" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-receipt me-2"></i>Boletas de las entregas — <span id="boletas_contrato"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="boletas_body"></div>
      <div class="modal-footer">
        <small class="text-muted me-auto">Letras, números y - _ . / # (5 a 20). Cada fila se guarda con su botón ✓.</small>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

@endsection

@section('scripts')
<script src="{{ asset('assets/js/tablas/basica.js') }}" type="text/javascript"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script>
    // ── Descargar lista de contratos en Excel (valores numéricos limpios para fórmulas) ──
    const _contratosExcelData = @json($contratosExcelData);
    const _gastosExtraGeneralesPorCategoria = @json($gastosExtraGeneralesPorCategoria);

    // Arma cols/dataRows/rowStyles/tituloLineas a partir de los contratos
    // visibles según los filtros activos — fuente única usada tanto por la
    // vista previa (pestaña nueva) como por la descarga directa del .xlsx.
    function _construirDatosExcelContratos() {
        // Solo los contratos visibles según los filtros activos (Tipo/Proveedor/Cliente),
        // igual que se ven en pantalla — no todos los contratos registrados.
        const numerosVisibles = new Set(
            tablaContratos.rows({ search: 'applied' }).nodes().toArray()
                .map(tr => tr.dataset.numeroContrato)
        );
        const visibles = _contratosExcelData.filter(c => numerosVisibles.has(c.numero_contrato));

        // TIPO DE CAMBIO: junto a cada monto que puede venir en moneda distinta a BOB
        // (Gasto Extra, Cobro Cliente, Pago Proveedor) — 1 si el pago fue en BOB,
        // vacío en filas que no son de pago (entregas, subtotal ya viene convertido).
        const cols = ['N° CONTRATO','FECHA DE CONTRATO','TIPO','PROVEEDOR','PLACA','EMPRESA FACTURADORA','CLIENTE','MONEDA','TN ENTREGADAS','PRECIO DE VENTA','TIPO DE CAMBIO CONTRATO','FECHA DE ENTREGA','FECHA DE FACTURA','TOTAL VENTAS','PRECIO DE COMPRA','IMPORTE COMPRA','UTILIDAD BRUTA','IT 3%','COMISIÓN 1','COMISIÓN 2 ZPL (1,1%)','COSTO ADICIONAL','GASTOS EXTRA','CÓDIGO GASTO EXTRA','TIPO DE CAMBIO GASTO EXTRA','FECHA PAGO GASTO EXTRA','UTILIDAD NETA','ESTADO ENVÍOS','MONTO COBRADO CLIENTE (BS)','TIPO DE CAMBIO COBRO','CÓDIGO COBRO CLIENTE','FECHA COBRO CLIENTE','MONTO PAGADO PROVEEDOR (BS)','TIPO DE CAMBIO PAGO','CÓDIGO PAGO PROVEEDOR','FECHA PAGO PROVEEDOR','MONTO PAGADO FLETE (BS)','TIPO DE CAMBIO FLETE','CÓDIGO PAGO FLETE','FECHA PAGO FLETE','ESTADO TRÁNSITO','PESO SALIDA','FECHA SALIDA','FECHA Y HORA DE REGISTRO','REGISTRADO POR','FECHA Y HORA DE EDICIÓN','EDITADO POR'];

        // En la fila SUBTOTAL, N° CONTRATO/TIPO/PROVEEDOR se reemplazan por el
        // texto "SUBTOTAL {número}" en la primera columna y se agrega el estado
        // de envíos al final. Una fila en blanco después separa visualmente el
        // subtotal del siguiente contrato.
        const dataRows = [];
        const rowStyles = [];
        const ventasEntregas = [];
        const toneladasEntregas = [];
        const importeCompraEntregas = [];
        const utilidadBrutaEntregas = [];
        const itEntregas = [];
        const comision1Entregas = [];
        const comision2Entregas = [];
        const costoAdicionalEntregas = [];
        const gastoExtraContratos = [];
        const utilidadNetaContratos = [];
        const montoCobradoContratos = [];
        const montoPagadoContratos = [];
        const montoPagadoFleteContratos = [];
        visibles.forEach(c => {
            if (c.es_subtotal) {
                dataRows.push([
                    c.cliente, '', '', '', c.placa, '', '', c.moneda,
                    c.tn_entregadas, c.precio_venta, c.tipo_cambio_contrato ?? '', '', '', c.total_ventas, c.precio_compra, c.importe_compra, c.utilidad_bruta,
                    c.it_3, c.comision_1_3, c.comision_2_zpl, c.costo_adicional,
                    c.gasto_extra, '', '', '', c.utilidad_neta,
                    c.estado_envios,
                    c.monto_cobrado_cliente, '', '', '',
                    c.monto_pagado_proveedor, '', '', '',
                    c.monto_pagado_flete, '', '', '',
                    '', '', '',
                    '', '', '', '',
                ]);
                rowStyles.push(
                    c.estado_envios === 'Envíos cerrados' ? 'subtotal_cerrado' :
                    (c.estado_envios && c.estado_envios.includes('SIN ENVIOS') ? 'subtotal_sin_envios' : 'subtotal_abierto')
                );
                if (typeof c.gasto_extra === 'number') gastoExtraContratos.push(c.gasto_extra);
                if (typeof c.utilidad_neta === 'number') utilidadNetaContratos.push(c.utilidad_neta);
                if (typeof c.monto_cobrado_cliente === 'number') montoCobradoContratos.push(c.monto_cobrado_cliente);
                if (typeof c.monto_pagado_proveedor === 'number') montoPagadoContratos.push(c.monto_pagado_proveedor);
                if (typeof c.monto_pagado_flete === 'number') montoPagadoFleteContratos.push(c.monto_pagado_flete);
                dataRows.push(cols.map(() => ''));
                rowStyles.push(null);
            } else {
                dataRows.push([
                    c.numero_contrato, c.fecha_contrato, c.tipo_contrato, c.proveedor, c.placa, c.empresa_facturadora, c.cliente, c.moneda,
                    c.tn_entregadas, c.precio_venta, c.tipo_cambio_contrato ?? '', c.fecha_entrega, '', c.total_ventas, c.precio_compra, c.importe_compra, c.utilidad_bruta,
                    c.it_3, c.comision_1_3, c.comision_2_zpl, c.costo_adicional,
                    c.gasto_extra ?? '', c.codigo_gasto_extra ?? '', c.tipo_cambio_gasto_extra ?? '', c.fecha_pago_gasto_extra ?? '', c.utilidad_neta,
                    '',
                    c.es_pago_proveedor ? '' : c.monto_cobrado_cliente,
                    c.es_pago_proveedor ? '' : c.tipo_cambio_cobro,
                    c.es_pago_proveedor ? '' : c.codigo_cobro_cliente,
                    c.es_pago_proveedor ? '' : c.fecha_cobro_cliente,
                    c.es_pago_proveedor ? c.monto_pagado_proveedor : '',
                    c.es_pago_proveedor ? c.tipo_cambio_pago : '',
                    c.es_pago_proveedor ? c.codigo_pago_proveedor : '',
                    c.es_pago_proveedor ? c.fecha_pago_proveedor : '',
                    c.es_pago_flete ? c.monto_pagado_flete : '',
                    c.es_pago_flete ? c.tipo_cambio_flete : '',
                    c.es_pago_flete ? c.codigo_pago_flete : '',
                    c.es_pago_flete ? c.fecha_pago_flete : '',
                    c.estado_tramo ?? '',
                    c.peso_salida ?? '',
                    c.fecha_salida ?? '',
                    c.fecha_registro, c.registrado_por, c.fecha_edicion, c.editado_por,
                ]);
                rowStyles.push(c.es_pago_proveedor ? 'pago_proveedor' : (c.es_pago_flete ? 'pago_proveedor' : (c.estado_tramo ? 'en_transito' : (c.gasto_extra ? 'gasto_extra' : null))));
                if (typeof c.total_ventas === 'number') ventasEntregas.push(c.total_ventas);
                if (typeof c.tn_entregadas === 'number') toneladasEntregas.push(c.tn_entregadas);
                if (typeof c.importe_compra === 'number') importeCompraEntregas.push(c.importe_compra);
                if (typeof c.utilidad_bruta === 'number') utilidadBrutaEntregas.push(c.utilidad_bruta);
                if (typeof c.it_3 === 'number') itEntregas.push(c.it_3);
                if (typeof c.comision_1_3 === 'number') comision1Entregas.push(c.comision_1_3);
                if (typeof c.comision_2_zpl === 'number') comision2Entregas.push(c.comision_2_zpl);
                if (typeof c.costo_adicional === 'number') costoAdicionalEntregas.push(c.costo_adicional);
            }
        });

        // Gastos extra generales (sin contrato, ya PAGADOS): un bloque final
        // agrupado por categoría, con una fila por gasto y su subtotal.
        if (_gastosExtraGeneralesPorCategoria.length > 0) {
            dataRows.push(cols.map(() => ''));
            rowStyles.push(null);

            const filaTituloBloque = cols.map(() => '');
            filaTituloBloque[0] = 'GASTOS EXTRA GENERALES (SIN CONTRATO)';
            dataRows.push(filaTituloBloque);
            rowStyles.push('subtotal_cerrado');

            _gastosExtraGeneralesPorCategoria.forEach(grupo => {
                dataRows.push(cols.map(() => ''));
                rowStyles.push(null);

                grupo.items.forEach(item => {
                    const fila = cols.map(() => '');
                    fila[0]  = grupo.categoria;
                    fila[6]  = item.concepto + (item.fecha ? ' (' + item.fecha + ')' : '');
                    fila[21] = item.monto;
                    fila[22] = item.codigo;
                    fila[23] = item.tipo_cambio;
                    fila[24] = item.fecha_iso;
                    fila[42] = item.fecha_registro;
                    fila[43] = item.registrado_por;
                    fila[44] = item.fecha_edicion;
                    fila[45] = item.editado_por;
                    dataRows.push(fila);
                    rowStyles.push('gasto_extra');
                });

                const filaSubtotal = cols.map(() => '');
                filaSubtotal[0]  = 'SUBTOTAL ' + grupo.categoria;
                filaSubtotal[21] = grupo.subtotal;
                dataRows.push(filaSubtotal);
                rowStyles.push('subtotal_cerrado');
            });
        }

        // Fila final: total de Total Ventas y de Toneladas de todas las entregas
        // visibles — va al final de todo, después de los gastos extra generales.
        if (ventasEntregas.length > 0) {
            const sumar = arr => Math.round(arr.reduce((a, b) => a + b, 0) * 100) / 100;

            dataRows.push(cols.map(() => ''));
            rowStyles.push(null);

            const filaTotal = cols.map(() => '');
            filaTotal[0]  = 'TOTAL VENTAS GENERAL';
            filaTotal[8]  = sumar(toneladasEntregas);
            filaTotal[13] = sumar(ventasEntregas);
            filaTotal[15] = sumar(importeCompraEntregas);
            filaTotal[16] = sumar(utilidadBrutaEntregas);
            filaTotal[17] = sumar(itEntregas);
            filaTotal[18] = sumar(comision1Entregas);
            filaTotal[19] = sumar(comision2Entregas);
            filaTotal[20] = sumar(costoAdicionalEntregas);
            filaTotal[21] = sumar(gastoExtraContratos);
            filaTotal[25] = sumar(utilidadNetaContratos);
            filaTotal[27] = sumar(montoCobradoContratos);
            filaTotal[31] = sumar(montoPagadoContratos);
            filaTotal[35] = sumar(montoPagadoFleteContratos);
            dataRows.push(filaTotal);
            rowStyles.push('subtotal_cerrado');
        }

        const tituloLineas = [
            'REGISTRO DE CONTRATOS',
            'Descargado por: {{ addslashes(auth()->user()->name ?? '') }}',
            'Descargado el: {{ now()->format('d/m/Y H:i') }}',
        ];

        return { cols, dataRows, rowStyles, tituloLineas };
    }

    function descargarExcelContratos() {
        const { cols, dataRows, rowStyles, tituloLineas } = _construirDatosExcelContratos();
        _exportarXlsx(cols, dataRows, 'Contratos', `contratos_{{ date('Ymd_His') }}.xlsx`, tituloLineas, rowStyles);
    }

    // Vista previa en pestaña nueva antes de descargar: misma tabla que iría
    // al Excel, con el botón de descarga real dentro de esa pestaña.
    function previsualizarExcelContratos() {
        const { cols, dataRows, tituloLineas } = _construirDatosExcelContratos();

        const th = cols.map(c => `<th style="background:#1a6b2f;color:#fff;padding:6px 10px;white-space:nowrap;position:sticky;top:0">${c}</th>`).join('');
        const tr_html = dataRows.map((row, i) => {
            const bg = row.every(v => v === '') ? 'transparent' : (i % 2 === 0 ? '#fff' : '#f5f5f5');
            const td = row.map(v => `<td style="padding:5px 10px;border:1px solid #ddd;white-space:nowrap">${v ?? ''}</td>`).join('');
            return `<tr style="background:${bg}">${td}</tr>`;
        }).join('');

        const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>Vista previa — Contratos</title></head>
            <body style="font-family:Arial,sans-serif;font-size:12px;margin:0;padding:16px">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
                    <div>
                        <h3 style="margin:0">${tituloLineas[0]}</h3>
                        <small style="color:#666">${tituloLineas.slice(1).join(' — ')}</small>
                    </div>
                    <button onclick="window.opener && window.opener.descargarExcelContratos()"
                            style="background:#1a6b2f;color:#fff;border:0;padding:8px 16px;border-radius:4px;cursor:pointer;font-size:13px">
                        ⬇ Descargar Excel
                    </button>
                </div>
                <div style="overflow:auto;max-height:calc(100vh - 90px)">
                    <table style="border-collapse:collapse;width:100%">
                        <thead><tr>${th}</tr></thead>
                        <tbody>${tr_html}</tbody>
                    </table>
                </div>
            </body></html>`;

        const w = window.open('', '_blank');
        if (!w) {
            alert('El navegador bloqueó la ventana de vista previa. Permite ventanas emergentes para este sitio e inténtalo de nuevo.');
            return;
        }
        w.document.write(html);
        w.document.close();
    }

    // ---- Generador XLSX con cabecera estilizada (fondo verde oscuro + texto blanco + negrita) ----
    // tituloLineas (opcional): filas de texto libre antes de la cabecera de columnas
    // (ej. título del reporte, quién y cuándo lo descargó).
    function _exportarXlsx(headers, rows, sheetName, filename, tituloLineas, rowStyles) {
        tituloLineas = tituloLineas || [];
        rowStyles = rowStyles || [];
        const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

        const styleXml = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>
  <fonts count="4">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><name val="Calibri"/></font>
  </fonts>
  <fills count="11">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1A6B2F"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFCCE9F5"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFC6E7C6"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF17A2B8"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF808080"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFE8730E"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFCE4D0"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFE6D9F5"/></patternFill></fill>
  </fills>
  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="23">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1">
      <alignment horizontal="center" vertical="center" wrapText="1"/>
    </xf>
    <xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1">
      <alignment horizontal="right" vertical="center"/>
    </xf>
    <xf numFmtId="0" fontId="3" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    <xf numFmtId="0" fontId="3" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    <xf numFmtId="0" fontId="3" fillId="5" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    <xf numFmtId="0" fontId="1" fillId="6" borderId="0" xfId="0" applyFont="1" applyFill="1">
      <alignment horizontal="center" vertical="center" wrapText="1"/>
    </xf>
    <xf numFmtId="0" fontId="1" fillId="7" borderId="0" xfId="0" applyFont="1" applyFill="1">
      <alignment horizontal="center" vertical="center" wrapText="1"/>
    </xf>
    <xf numFmtId="0" fontId="1" fillId="8" borderId="0" xfId="0" applyFont="1" applyFill="1">
      <alignment horizontal="center" vertical="center" wrapText="1"/>
    </xf>
    <xf numFmtId="0" fontId="0" fillId="9" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="0" fillId="10" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="3" fillId="10" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    <xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="2" fontId="3" fillId="3" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>
    <xf numFmtId="2" fontId="3" fillId="4" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>
    <xf numFmtId="2" fontId="3" fillId="5" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>
    <xf numFmtId="2" fontId="0" fillId="9" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="2" fontId="0" fillId="10" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="164" fontId="3" fillId="3" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>
    <xf numFmtId="164" fontId="3" fillId="4" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>
    <xf numFmtId="164" fontId="3" fillId="5" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>
    <xf numFmtId="164" fontId="0" fillId="9" borderId="0" xfId="0" applyNumberFormat="1"/>
  </cellXfs>
</styleSheet>`;

        const colLetter = i => { let s='', n=i+1; while(n>0){s=String.fromCharCode(65+(n-1)%26)+s;n=Math.floor((n-1)/26);} return s; };

        // Convierte una fecha "YYYY-MM-DD" al número serial que usa Excel
        // internamente (días desde 1899-12-30), para que la celda sea una
        // fecha real filtrable/ordenable, no texto. Devuelve null si no matchea.
        const fechaISOaSerial = v => {
            if (typeof v !== 'string') return null;
            const m = v.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!m) return null;
            const utcMs = Date.UTC(+m[1], +m[2] - 1, +m[3]);
            return Math.round((utcMs - Date.UTC(1899, 11, 30)) / 86400000);
        };
        // Columnas que deben tratarse como fecha real de Excel.
        const colsFecha = [1, 11, 12, 24, 30, 34, 38, 41];

        // La primera columna también aloja el título del reporte (ya no
        // combinado a lo ancho de la tabla), así que su ancho mínimo
        // considera también el largo de esa primera línea de título.
        // "Fecha y hora de..." lleva fecha + hora (ej. "02/09/2026 14:30"),
        // más ancha que su propio encabezado, así que se le da un mínimo aparte.
        // Anchos fijos acordados con el cliente (medidos en Excel en píxeles y
        // convertidos a la unidad de caracteres del formato XLSX).
        const anchosPorColumna = {
            'N° CONTRATO': 20.71,
            'FECHA DE CONTRATO': 14.29,
            'TIPO': 8,
            'PROVEEDOR': 16.43,
            'PLACA': 11.29,
            'EMPRESA FACTURADORA': 13,
            'CLIENTE': 8.43,
            'MONEDA': 4.29,
            'TN ENTREGADAS': 7.71,
            'PRECIO DE VENTA': 11.57,
            'TIPO DE CAMBIO CONTRATO': 10.14,
            'FECHA DE ENTREGA': 10.43,
            'FECHA DE FACTURA': 9.86,
            'TOTAL VENTAS': 11.86,
            'PRECIO DE COMPRA': 10.29,
            'IMPORTE COMPRA': 11.43,
            'UTILIDAD BRUTA': 10.71,
            'IT 3%': 9.86,
            'COMISIÓN 1': 11.57,
            'COMISIÓN 2 ZPL (1,1%)': 11.57,
            'COSTO ADICIONAL': 10.71,
            'GASTOS EXTRA': 10.43,
            'FECHA PAGO GASTO EXTRA': 10.43,
            'UTILIDAD NETA': 10.71,
            'ESTADO ENVÍOS': 10.71,
            'MONTO COBRADO CLIENTE': 11.57,
            'CÓDIGO COBRO CLIENTE': 10.14,
            'MONTO PAGADO FLETE (BS)': 11.57,
            'CÓDIGO PAGO FLETE': 10.14,
            'ESTADO TRÁNSITO': 11.29,
            'PESO SALIDA': 8.43,
            'FECHA SALIDA': 10.43,
            'FECHA Y HORA DE REGISTRO': 6.43,
            'REGISTRADO POR': 6.43,
            'FECHA Y HORA DE EDICIÓN': 6.43,
            'EDITADO POR': 6.43,
        };
        const anchoDefault = 13.57;
        const colWidths = headers.map((h, ci) => {
            return anchosPorColumna[h] ?? anchoDefault;
        });
        let colsXml = '<cols>';
        colWidths.forEach((w, ci) => { colsXml += `<col min="${ci+1}" max="${ci+1}" width="${w}" customWidth="1"/>`; });
        colsXml += '</cols>';

        // Fila donde caerá el encabezado real (N° CONTRATO, PROVEEDOR, etc.):
        // 3 filas vacías + una fila por cada línea de título, luego el header.
        // Se congela ahí (freeze panes) para que quede fijo al bajar en la hoja.
        const filaCabeceraCalc = 3 + tituloLineas.length + 1;

        let sheetData = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetViews>
    <sheetView workbookViewId="0" zoomScale="80" zoomScaleNormal="80">
      <pane ySplit="${filaCabeceraCalc}" topLeftCell="A${filaCabeceraCalc + 1}" activePane="bottomLeft" state="frozen"/>
    </sheetView>
  </sheetViews>
  ${colsXml}
  <sheetData>`;

        let filaActual = 1;

        // 3 filas vacías antes del título del reporte.
        for (let i = 0; i < 3; i++) {
            sheetData += `<row r="${filaActual}"></row>`;
            filaActual++;
        }

        tituloLineas.forEach((linea, li) => {
            // Solo la primera línea (el título del reporte) lleva estilo grande;
            // las siguientes van planas. Ya no se combina (merge) a lo ancho de
            // la tabla: cada celda queda separada, con el mismo fondo/estilo.
            const esTitulo = li === 0;
            if (esTitulo) {
                sheetData += `<row r="${filaActual}">`;
                sheetData += `<c r="A${filaActual}" t="inlineStr" s="2"><is><t>${esc(linea)}</t></is></c>`;
                for (let ci = 1; ci < headers.length; ci++) {
                    sheetData += `<c r="${colLetter(ci)}${filaActual}" s="2"/>`;
                }
                sheetData += `</row>`;
            } else {
                sheetData += `<row r="${filaActual}"><c r="A${filaActual}" t="inlineStr"><is><t>${esc(linea)}</t></is></c></row>`;
            }
            filaActual++;
        });

        // Columnas con color de cabecera distinto al verde estándar (s="1"):
        // celeste = IT/comisiones/costo adicional, plomo = cobro cliente, naranja = pago proveedor.
        // (gastos extra -lila- nunca tuvo estilo propio definido en cellXfs, se deja con el verde estándar)
        const colsCeleste = [16, 17, 18, 19, 20];
        const colsPlomo   = [27, 28, 29, 30];
        const colsNaranja = [31, 32, 33, 34];

        const filaCabecera = filaActual;
        sheetData += `<row r="${filaCabecera}">`;
        headers.forEach((h, ci) => {
            const s = colsCeleste.includes(ci) ? '6' : colsPlomo.includes(ci) ? '7' : colsNaranja.includes(ci) ? '8' : '1';
            sheetData += `<c r="${colLetter(ci)}${filaCabecera}" t="inlineStr" s="${s}"><is><t>${esc(h)}</t></is></c>`;
        });
        sheetData += `</row>`;
        filaActual++;

        // Cada fila usa dos estilos: uno de texto (color de fondo por tipo de
        // fila) y su variante con formato numérico "0.00" para que los montos
        // siempre salgan con dos decimales, aunque el valor sea un entero exacto.
        rows.forEach((row, ri) => {
            const sTexto = rowStyles[ri] === 'subtotal_cerrado' ? '4' :
                (rowStyles[ri] === 'subtotal_abierto' ? '3' :
                (rowStyles[ri] === 'subtotal_sin_envios' ? '5' :
                (rowStyles[ri] === 'pago_proveedor' ? '9' : '0')));
            const sNumero = rowStyles[ri] === 'subtotal_cerrado' ? '14' :
                (rowStyles[ri] === 'subtotal_abierto' ? '13' :
                (rowStyles[ri] === 'subtotal_sin_envios' ? '15' :
                (rowStyles[ri] === 'pago_proveedor' ? '16' : '12')));
            const sFecha = rowStyles[ri] === 'subtotal_cerrado' ? '20' :
                (rowStyles[ri] === 'subtotal_abierto' ? '19' :
                (rowStyles[ri] === 'subtotal_sin_envios' ? '21' :
                (rowStyles[ri] === 'pago_proveedor' ? '22' : '18')));
            sheetData += `<row r="${filaActual}">`;
            row.forEach((val, ci) => {
                const serial = colsFecha.includes(ci) ? fechaISOaSerial(val) : null;
                if (serial !== null) {
                    sheetData += `<c r="${colLetter(ci)}${filaActual}" s="${sFecha}"><v>${serial}</v></c>`;
                } else if (typeof val === 'number') {
                    sheetData += `<c r="${colLetter(ci)}${filaActual}" s="${sNumero}"><v>${val}</v></c>`;
                } else {
                    sheetData += `<c r="${colLetter(ci)}${filaActual}" s="${sTexto}" t="inlineStr"><is><t>${esc(val)}</t></is></c>`;
                }
            });
            sheetData += `</row>`;
            filaActual++;
        });
        // Autofiltro (flechitas de ordenar/filtrar) en la fila de encabezados,
        // cubriendo todas las columnas de la tabla.
        const rangoFiltro = `A${filaCabecera}:${colLetter(headers.length - 1)}${filaCabecera}`;
        sheetData += `</sheetData><autoFilter ref="${rangoFiltro}"/></worksheet>`;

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
<script>
    // ── Buscador en el select de Proveedor del filtro de la tabla ──
    $('#filtro_proveedor_contrato').select2({
        placeholder: '— Todos —',
        allowClear: true,
        width: '100%',
        language: {
            noResults: () => 'No se encontró ningún proveedor.',
            searching: () => 'Buscando...'
        }
    });

    // ── Buscador en el select de Proveedor del modal Nuevo/Editar Contrato ──
    // Se inicializa al abrir el modal porque Select2 necesita el elemento visible,
    // y con dropdownParent para que el desplegable no quede detrás del modal.
    $('#modalContrato').on('shown.bs.modal', function () {
        if (!$('#proveedor_id').data('select2')) {
            $('#proveedor_id').select2({
                placeholder: '-- Seleccione proveedor --',
                width: '100%',
                dropdownParent: $('#modalContrato'),
                language: {
                    noResults: () => 'No se encontró ningún proveedor.',
                    searching: () => 'Buscando...'
                }
            });
        }
        // El valor y el estado disabled se fijan por JS antes de abrir el modal:
        // hay que avisarle a Select2 para que refleje ambos.
        $('#proveedor_id').trigger('change.select2');
    });
</script>
<script>
    // Reabrir modal si hay errores de validación
    @if($errors->any())
        document.addEventListener('DOMContentLoaded', function () {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalContrato')).show();
        });
    @endif

    // ===== Filtros de la tabla (integrados con la paginación de DataTables) =====
    const tablaContratos = $('#datos').DataTable();

    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
        if (settings.nTable.id !== 'datos') return true;
        const fila         = tablaContratos.row(dataIndex).node();
        const numeroContrato = (document.getElementById('filtro_numero_contrato').value || '').trim().toUpperCase();
        const tipo         = document.getElementById('filtro_tipo').value;
        const proveedorId  = document.getElementById('filtro_proveedor_contrato').value;
        const clienteId    = document.getElementById('filtro_cliente_contrato').value;
        const envios       = document.getElementById('filtro_envios_contrato').value;

        const okNumero    = !numeroContrato || (fila.dataset.numeroContrato || '').toUpperCase().includes(numeroContrato);
        const okTipo      = !tipo || fila.dataset.tipo === tipo;
        const okProveedor = !proveedorId || fila.dataset.proveedorId === proveedorId;
        const clientesIds = (fila.dataset.clientesIds || '').split(',');
        const okCliente   = !clienteId || clientesIds.includes(clienteId);
        const okEnvios    = !envios || fila.dataset.tieneEnvios === envios;

        return okNumero && okTipo && okProveedor && okCliente && okEnvios;
    });

    tablaContratos.on('draw', function () {
        document.getElementById('lbl_count_contratos').textContent = tablaContratos.rows({ search: 'applied' }).count();
    });

    function aplicarFiltrosContratos() {
        tablaContratos.draw();
    }

    function limpiarFiltrosContratos() {
        document.getElementById('filtro_numero_contrato').value    = '';
        document.getElementById('filtro_tipo').value               = '';
        document.getElementById('filtro_proveedor_contrato').value = '';
        document.getElementById('filtro_cliente_contrato').value   = '';
        document.getElementById('filtro_envios_contrato').value    = '';
        aplicarFiltrosContratos();
    }

    // Agrega un nuevo input de archivo al formulario, para subir varios documentos a la vez
    function agregarCampoDocumento() {
        const cont = document.getElementById('documentosContainer');
        const div = document.createElement('div');
        div.className = 'input-group mb-2';
        div.innerHTML = `
            <input type="file" class="form-control" name="documentos[]" accept=".pdf,.png,.jpg,.jpeg">
            <button type="button" class="btn btn-outline-danger" onclick="this.closest('.input-group').remove()" title="Quitar este campo">
                <i class="bi bi-dash-lg"></i>
            </button>`;
        cont.appendChild(div);
    }

    // Deja un solo input de archivo vacío (al abrir el modal de nuevo/editar)
    function resetCamposDocumento() {
        const cont = document.getElementById('documentosContainer');
        cont.innerHTML = `
            <div class="input-group mb-2">
                <input type="file" class="form-control" name="documentos[]" accept=".pdf,.png,.jpg,.jpeg">
                <button type="button" class="btn btn-outline-secondary" onclick="agregarCampoDocumento()" title="Agregar otro documento">
                    <i class="bi bi-plus-lg"></i>
                </button>
            </div>`;
    }

    // Lista los documentos ya cargados del contrato (modo edición), con link para verlos y para quitarlos
    function mostrarDocumentosActuales(documentos) {
        const info = document.getElementById('docsActualesInfo');
        if (!documentos || documentos.length === 0) {
            info.classList.add('d-none');
            info.innerHTML = '';
            return;
        }
        info.classList.remove('d-none');
        info.innerHTML = '<small class="text-muted d-block mb-1">Documentos ya cargados:</small>' +
            documentos.map(d => `
                <div class="d-flex align-items-center gap-2 mb-1">
                    <a href="${url_global}/contrato-documento/${d.uuid}" target="_blank" class="small text-success">
                        <i class="bi bi-file-earmark-check"></i> ${d.nombre_original || 'Documento'}
                    </a>
                    <a href="${url_global}/contrato-documento/${d.uuid}/destroy" class="small text-danger"
                       onclick="return confirm('¿Eliminar este documento del contrato?')">
                        <i class="bi bi-x-circle"></i> Quitar
                    </a>
                </div>`).join('');
    }

    function resetModalContrato() {
        document.getElementById('tituloContrato').innerText  = 'Nuevo Contrato';
        const btn = document.getElementById('btnContrato');
        btn.innerText     = 'Registrar';
        btn.style.display = '';
        btn.disabled      = true;
        document.getElementById('methodContrato').value      = 'POST';
        document.getElementById('formContrato').action       = '{{ route("contratos.store") }}';
        document.getElementById('numero_contrato_display').value = '{{ $numeroSiguiente }}';
        document.getElementById('numero_contrato').value         = '{{ $numeroSiguiente }}';
        fetch('{{ route("contratos.nuevo-token") }}')
            .then(r => { if (!r.ok) throw new Error(); return r.json(); })
            .then(d => {
                document.getElementById('idempotencyToken').value = d.token;
                document.getElementById('btnContrato').disabled = false;
            })
            .catch(() => { document.getElementById('btnContrato').disabled = false; });
        document.getElementById('formContrato').reset();
        document.getElementById('moneda').value = 'BOB';
        document.getElementById('monto_total_display').value = '';
        document.getElementById('monto_total').value = '';
        document.getElementById('toneladas_contrato_display').value = '';
        document.getElementById('toneladas_contrato').value = '';
        resetCamposDocumento();
        mostrarDocumentosActuales([]);
        document.getElementById('costo_unitario_display').value = '';
        document.getElementById('costo_unitario').value = '';
        const lbl = document.getElementById('costoUnitarioMonedaLabel');
        if (lbl) lbl.textContent = 'BOB';
        document.getElementById('tipo_cambio_contrato_display').value = '';
        document.getElementById('tipo_cambio_contrato').value = '';
        document.getElementById('row_tipo_cambio_contrato').style.display = 'none';
        // Quitar disabled de todos los campos por si venían de modo solo-ver
        ['tipo_contrato','proveedor_id','fecha_inicio','fecha_fin','toneladas_contrato_display','moneda','monto_total_display','costo_unitario_display'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.removeAttribute('disabled');
        });
    }

    function _cargarContrato(uuid, soloVer) {
        fetch(url_global + '/contrato/' + uuid + '/edit')
            .then(r => r.json())
            .then(c => {
                const readonly = soloVer;
                document.getElementById('tituloContrato').innerText = soloVer ? 'Información del Contrato' : 'Editar Contrato';
                const btn = document.getElementById('btnContrato');
                btn.style.display = soloVer ? 'none' : '';
                btn.disabled      = false;
                btn.innerText     = 'Guardar';
                document.getElementById('methodContrato').value      = 'PUT';
                document.getElementById('formContrato').action       = url_global + '/contrato/' + c.id;
                document.getElementById('numero_contrato').value     = c.numero_contrato ?? '';
                document.getElementById('idempotencyToken').value    = '';

                const campos = ['tipo_contrato','proveedor_id','fecha_inicio','fecha_fin','moneda'];
                const camposFecha = ['fecha_inicio','fecha_fin'];
                campos.forEach(id => {
                    const el = document.getElementById(id);
                    if (!el) return;
                    let valor = c[id] ?? '';
                    // Un input type="date" solo acepta "YYYY-MM-DD". El backend
                    // devuelve la fecha como ISO ("2026-06-08T00:00:00...."),
                    // así que tomamos solo los primeros 10 caracteres.
                    if (camposFecha.includes(id) && valor) {
                        valor = String(valor).substring(0, 10);
                    }
                    el.value = valor;
                    readonly ? el.setAttribute('disabled', true) : el.removeAttribute('disabled');
                });
                // Cargar toneladas con formato visual
                toneladasCargar(c.toneladas_contrato ?? 0);
                const tonDisplay = document.getElementById('toneladas_contrato_display');
                readonly ? tonDisplay.setAttribute('disabled', true) : tonDisplay.removeAttribute('disabled');
                // Cargar monto con formato visual
                montoCargar(c.monto_total ?? 0);
                const displayEl = document.getElementById('monto_total_display');
                readonly ? displayEl.setAttribute('disabled', true) : displayEl.removeAttribute('disabled');
                document.getElementById('numero_contrato_display').value = c.numero_contrato;
                document.getElementById('numero_contrato_display').setAttribute('disabled', true);
                resetCamposDocumento();
                mostrarDocumentosActuales(c.documentos ?? []);

                // Cargar costo unitario guardado en BD
                const monedaLbl = document.getElementById('costoUnitarioMonedaLabel');
                if (monedaLbl) monedaLbl.textContent = c.moneda ?? 'BOB';
                costoUnitarioCargar(c.costo_unitario ?? 0);
                const costoDisp = document.getElementById('costo_unitario_display');
                if (costoDisp) readonly ? costoDisp.setAttribute('disabled', true) : costoDisp.removeAttribute('disabled');
                document.getElementById('costo_unitario').disabled = readonly;

                // Tipo de cambio: visible solo si la moneda no es BOB (mismo criterio que al crear)
                _sincronizarMoneda();
                _cargarCampo('tipo_cambio_contrato_display', 'tipo_cambio_contrato', c.tipo_cambio ?? 0, 2);
                const tcDisp = document.getElementById('tipo_cambio_contrato_display');
                if (tcDisp) readonly ? tcDisp.setAttribute('disabled', true) : tcDisp.removeAttribute('disabled');

                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalContrato')).show();
            });
    }

    function editarContrato(id, uuid) {
        _cargarContrato(uuid, false);
    }

    function verContrato(id, uuid) {
        _cargarContrato(uuid, true);
    }

    // ===== Utilidades formato cajero (boliviano: 1.234,56) =====
    function _parse(txt) {
        return parseFloat((txt || '').replace(/\./g, '').replace(',', '.')) || 0;
    }

    function _fmt(valor, decimales) {
        if (!valor && valor !== 0) return '';
        return new Intl.NumberFormat('es-BO', {
            minimumFractionDigits: decimales ?? 2,
            maximumFractionDigits: decimales ?? 2
        }).format(valor);
    }

    // Aplica formato cajero a un input display y escribe el valor numérico en el hidden.
    // maxDec: máximo de decimales permitidos (2 para monto/costo, 3 para toneladas)
    function _cajeroOnInput(e, hiddenId, maxDec, onChangeCb) {
        const input = e.target;
        let raw = input.value.replace(/[^0-9,]/g, '');
        const partes = raw.split(',');
        if (partes.length > 2) raw = partes[0] + ',' + partes.slice(1).join('');
        const [ent, dec] = raw.split(',');
        if (dec !== undefined && dec.length > maxDec) raw = ent + ',' + dec.substring(0, maxDec);
        const [e2, d2] = raw.split(',');
        const entF  = (e2 || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const nuevo = d2 !== undefined ? entF + ',' + d2 : entF;
        const diff  = nuevo.length - input.value.length;
        const pos   = input.selectionStart + diff;
        input.value = nuevo;
        try { input.setSelectionRange(pos, pos); } catch (_) {}
        const hidden = document.getElementById(hiddenId);
        if (hidden) hidden.value = _parse(nuevo) || '';
        if (typeof onChangeCb === 'function') onChangeCb();
    }

    function _cajeroBlur(displayId, hiddenId, decimales) {
        const num = parseFloat(document.getElementById(hiddenId)?.value) || 0;
        if (num) document.getElementById(displayId).value = _fmt(num, decimales);
    }

    // Carga un valor numérico en el par display/hidden con formato correcto
    function _cargarCampo(displayId, hiddenId, valor, decimales) {
        const num = parseFloat(valor) || 0;
        document.getElementById(displayId).value = num ? _fmt(num, decimales) : '';
        document.getElementById(hiddenId).value  = num || '';
    }

    // ===== Lógica bidireccional =====
    // Flag para evitar bucles: cuando uno recalcula a los otros no vuelven a disparar
    let _recalculating = false;

    function _sincronizarMoneda() {
        const moneda = document.getElementById('moneda').value;
        const label  = document.getElementById('costoUnitarioMonedaLabel');
        if (label) label.textContent = moneda;

        const esBob     = moneda === 'BOB';
        const rowTc      = document.getElementById('row_tipo_cambio_contrato');
        const inpTc      = document.getElementById('tipo_cambio_contrato_display');
        const tcLabel    = document.getElementById('tcContratoMonedaLabel');
        if (rowTc) rowTc.style.display = esBob ? 'none' : '';
        if (inpTc) inpTc.required      = !esBob;
        if (tcLabel) tcLabel.textContent = moneda;
        if (esBob) {
            if (inpTc) inpTc.value = '';
            document.getElementById('tipo_cambio_contrato').value = '';
        }
    }

    // Recalcula costo_unitario = monto / toneladas (se llama cuando cambia monto o toneladas)
    function _recalcCostoDesdeMontoyTon() {
        if (_recalculating) return;
        const monto = _parse(document.getElementById('monto_total_display').value);
        const ton   = _parse(document.getElementById('toneladas_contrato_display').value);
        if (monto > 0 && ton > 0) {
            _recalculating = true;
            const costo = monto / ton;
            document.getElementById('costo_unitario_display').value = _fmt(costo, 2);
            document.getElementById('costo_unitario').value         = costo;
            _recalculating = false;
        }
    }

    // Recalcula monto_total = costo * toneladas (se llama cuando cambia costo o toneladas con costo ya ingresado)
    function _recalcMontoDesdeCostoyTon() {
        if (_recalculating) return;
        const costo = _parse(document.getElementById('costo_unitario_display').value);
        const ton   = _parse(document.getElementById('toneladas_contrato_display').value);
        if (costo > 0 && ton > 0) {
            _recalculating = true;
            const monto = costo * ton;
            document.getElementById('monto_total_display').value = _fmt(monto, 2);
            document.getElementById('monto_total').value         = monto;
            _recalculating = false;
        }
    }

    // Al cambiar toneladas: si hay costo → recalcula monto; si hay monto → recalcula costo
    function _onToneladasChange() {
        const costo = _parse(document.getElementById('costo_unitario_display').value);
        if (costo > 0) {
            _recalcMontoDesdeCostoyTon();
        } else {
            _recalcCostoDesdeMontoyTon();
        }
    }

    // Compatibilidad con llamadas legacy que existan en el código
    function actualizarCostoUnitario() { _recalcCostoDesdeMontoyTon(); }

    function montoCargar(valor) {
        _cargarCampo('monto_total_display', 'monto_total', valor, 2);
    }

    function toneladasCargar(valor) {
        _cargarCampo('toneladas_contrato_display', 'toneladas_contrato', valor, 2);
    }

    function costoUnitarioCargar(valor) {
        _cargarCampo('costo_unitario_display', 'costo_unitario', valor, 2);
    }

    document.addEventListener('DOMContentLoaded', function () {

        // Monto total
        document.getElementById('monto_total_display').addEventListener('input', function (e) {
            _cajeroOnInput(e, 'monto_total', 2, _recalcCostoDesdeMontoyTon);
        });
        document.getElementById('monto_total_display').addEventListener('blur', function () {
            _cajeroBlur('monto_total_display', 'monto_total', 2);
            _recalcCostoDesdeMontoyTon();
        });

        // Toneladas
        document.getElementById('toneladas_contrato_display').addEventListener('input', function (e) {
            _cajeroOnInput(e, 'toneladas_contrato', 2, _onToneladasChange);
        });
        document.getElementById('toneladas_contrato_display').addEventListener('blur', function () {
            _cajeroBlur('toneladas_contrato_display', 'toneladas_contrato', 2);
            _onToneladasChange();
        });

        // Costo unitario
        document.getElementById('costo_unitario_display').addEventListener('input', function (e) {
            _cajeroOnInput(e, 'costo_unitario', 2, _recalcMontoDesdeCostoyTon);
        });
        document.getElementById('costo_unitario_display').addEventListener('blur', function () {
            _cajeroBlur('costo_unitario_display', 'costo_unitario', 2);
            _recalcMontoDesdeCostoyTon();
        });

        // Moneda
        document.getElementById('moneda').addEventListener('change', _sincronizarMoneda);

        // Tipo de cambio aproximado del contrato (4 decimales, igual que en pagos)
        document.getElementById('tipo_cambio_contrato_display').addEventListener('input', function (e) {
            _cajeroOnInput(e, 'tipo_cambio_contrato', 2);
        });
        document.getElementById('tipo_cambio_contrato_display').addEventListener('blur', function () {
            _cajeroBlur('tipo_cambio_contrato_display', 'tipo_cambio_contrato', 2);
        });

        // Inicializar tooltips de Bootstrap
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
</script>
<script>
// ── Editar el número de boleta de cada entrega del contrato ──
function _escB(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function abrirModalBoletas(contratoUuid, numeroContrato) {
    document.getElementById('boletas_contrato').textContent = numeroContrato;
    const body = document.getElementById('boletas_body');
    body.innerHTML = '<div class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm me-1"></span>Cargando entregas...</div>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalBoletas')).show();

    fetch(`${url_global}/api/contrato/${contratoUuid}/entregas`, { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(d => {
            if (!d.entregas.length) {
                body.innerHTML = '<div class="alert alert-info py-2 mb-0">Este contrato todavía no tiene entregas al cliente registradas.</div>';
                return;
            }
            let html = `<div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Fecha llegada</th><th>Camión</th><th>Cliente</th><th class="text-end">Peso (t)</th><th style="width:230px">N° boleta</th><th style="width:50px"></th></tr></thead><tbody>`;
            d.entregas.forEach(e => {
                html += `<tr>
                    <td><small>${_escB(e.fecha)}</small></td>
                    <td><small class="fw-semibold">${_escB(e.placa)}</small></td>
                    <td><small>${_escB(e.cliente)}</small></td>
                    <td class="text-end"><small>${e.peso.toLocaleString('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 3})}</small></td>
                    <td><input type="text" class="form-control form-control-sm" id="boleta_tramo_${e.uuid}" value="${_escB(e.boleta)}"
                               maxlength="20" placeholder="Sin boleta" oninput="this.value = this.value.replace(/[^A-Za-z0-9_.\/#-]/g, '')"></td>
                    <td class="text-center">
                        <button type="button" class="btn btn-success btn-sm" title="Guardar boleta de esta entrega" onclick="guardarBoletaTramo('${e.uuid}', this)">
                            <i class="bi bi-check-lg"></i>
                        </button>
                    </td>
                </tr>`;
            });
            body.innerHTML = html + '</tbody></table></div>';
        })
        .catch(() => {
            body.innerHTML = '<div class="alert alert-danger py-2 mb-0">No se pudieron cargar las entregas del contrato.</div>';
        });
}

function guardarBoletaTramo(tramoUuid, btn) {
    const datos = new FormData();
    datos.append('numero_boleta', document.getElementById(`boleta_tramo_${tramoUuid}`).value.trim());
    const icono = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    fetch(`${url_global}/tramo/${tramoUuid}/boleta`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
        body: datos,
    })
        .then(r => {
            if (r.status === 419 || r.redirected) return Promise.reject('sesion_expirada');
            return r.json().then(d => ({ ok: r.ok, d }));
        })
        .then(({ ok, d }) => {
            btn.disabled = false;
            btn.innerHTML = icono;
            if (!ok) {
                const msg = d.errors ? Object.values(d.errors).flat().join(' ') : (d.message || 'No se pudo guardar.');
                Swal.fire('No se pudo guardar', msg, 'error');
                return;
            }
            Swal.fire({ title: 'Guardado', text: d.message, icon: 'success', timer: 1500, showConfirmButton: false });
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = icono;
            if (err === 'sesion_expirada') {
                Swal.fire({ title: 'Sesión expirada', text: 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo.', icon: 'warning', confirmButtonText: 'Recargar' })
                    .then(() => window.location.reload());
                return;
            }
            Swal.fire('Error', 'Error al guardar la boleta. Intente de nuevo.', 'error');
        });
}
</script>
<script>
// Cierre / reapertura de pagos: misma ruta que en Pagos a proveedores (responde JSON).
function accionPagosContrato(uuid, accion, pregunta) {
    Swal.fire({ title: pregunta, icon: 'question', showCancelButton: true, confirmButtonText: 'Sí', cancelButtonText: 'Cancelar' })
    .then(res => {
        if (!res.isConfirmed) return;
        fetch(`${url_global}/pagos/proveedores/contrato/${uuid}/${accion}`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
        })
        .then(r => {
            if (r.status === 419 || r.redirected) return Promise.reject('sesion_expirada');
            return r.json().then(d => ({ ok: r.ok, d }));
        })
        .then(({ ok, d }) => Swal.fire(ok ? 'Listo' : 'No se pudo completar', d.message, ok ? 'success' : 'error')
            .then(() => { if (ok) window.location.reload(); }))
        .catch(err => Swal.fire(err === 'sesion_expirada' ? 'Sesión expirada' : 'Error',
            err === 'sesion_expirada' ? 'Recarga la página e inicia sesión de nuevo.' : 'Intente de nuevo.', 'warning'));
    });
}
</script>
@endsection
