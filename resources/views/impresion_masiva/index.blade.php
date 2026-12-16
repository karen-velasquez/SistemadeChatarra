@extends('layouts.app')
@section('titulo','Impresión Masiva')

@section('content')
<div class="pagetitle">
    <h1>IMPRESIÓN MASIVA DE DOCUMENTOS</h1>
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item">
                <a href="{{ route('home') }}">Inicio</a>
            </li>
            <li class="breadcrumb-item active">Impresión Masiva</li>
        </ol>
    </nav>
</div>

<section class="section">
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Generar paquete de documentos para imprimir</h5>
            <p class="text-muted small">
                Selecciona un rango de fechas y los tipos de documento a incluir. Se generará un
                único PDF con una portada/índice y todos los documentos adjuntos encontrados —
                las imágenes se convierten automáticamente a PDF — listo para enviar directo a imprimir.
            </p>

            @if ($errors->any())
                <div class="alert alert-danger">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div id="im_alerta" class="alert d-none" role="alert"></div>

            <form id="formImpresionMasiva" action="{{ route('impresion_masiva.buscar') }}" method="POST">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Desde</label>
                        <input type="date" class="form-control" name="desde" value="{{ old('desde') }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Hasta</label>
                        <input type="date" class="form-control" name="hasta" value="{{ old('hasta') }}" required>
                    </div>
                </div>

                <div class="mt-4">
                    <label class="form-label d-block">Tipos de documento a incluir</label>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tipos[]" value="contratos" id="tipo_contratos">
                        <label class="form-check-label" for="tipo_contratos">Contratos (documento adjunto)</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tipos[]" value="documentos_entrega" id="tipo_entrega">
                        <label class="form-check-label" for="tipo_entrega">Documentos de entrega (tramos)</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tipos[]" value="vouchers_proveedor" id="tipo_vp">
                        <label class="form-check-label" for="tipo_vp">Vouchers de pago a proveedores</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tipos[]" value="vouchers_cliente" id="tipo_vc">
                        <label class="form-check-label" for="tipo_vc">Vouchers de cobro a clientes</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tipos[]" value="vouchers_camion" id="tipo_vf">
                        <label class="form-check-label" for="tipo_vf">Vouchers de pago de flete (camiones)</label>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary" id="im_btn_generar">
                        <i class="bi bi-printer me-1"></i>Generar PDF para imprimir
                    </button>
                </div>
            </form>
        </div>
    </div>
</section>

@push('scripts')
<script>
(function () {
    const form = document.getElementById('formImpresionMasiva');
    const btn = document.getElementById('im_btn_generar');
    const alerta = document.getElementById('im_alerta');
    let intervalo = null;

    function mostrarAlerta(tipo, mensaje) {
        alerta.className = 'alert alert-' + tipo;
        alerta.innerHTML = mensaje;
        alerta.classList.remove('d-none');
    }

    function detenerPolling() {
        if (intervalo) clearInterval(intervalo);
        intervalo = null;
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-printer me-1"></i>Generar PDF para imprimir';
    }

    function consultarEstado(uuid) {
        fetch('{{ url('impresion-masiva/estado') }}/' + uuid, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(r => r.json())
            .then(data => {
                if (data.estado === 'listo') {
                    detenerPolling();
                    mostrarAlerta('success', 'El PDF está listo. '
                        + '<a href="' + data.url + '" target="_blank" class="btn btn-outline-primary btn-sm ms-2"><i class="bi bi-eye me-1"></i>Abrir</a>'
                        + '<a href="' + data.url + '?download=1" class="btn btn-outline-success btn-sm ms-1"><i class="bi bi-download me-1"></i>Descargar</a>');
                } else if (data.estado === 'sin_documentos') {
                    detenerPolling();
                    mostrarAlerta('warning', 'No se encontraron documentos adjuntos en ese rango de fechas.');
                } else if (data.estado === 'error') {
                    detenerPolling();
                    mostrarAlerta('danger', 'Ocurrió un error al generar el PDF. Intente de nuevo.');
                } else if (window.htmlProgresoImpresion) {
                    mostrarAlerta('info', window.htmlProgresoImpresion(data)
                        + '<div class="small mt-2"><i class="bi bi-bell me-1"></i>Puede seguir usando el sistema: la campanita de arriba le avisará en verde cuando esté lista.</div>');
                }
            })
            .catch(() => {
                detenerPolling();
                mostrarAlerta('danger', 'No se pudo consultar el estado de la generación. Intente de nuevo.');
            });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generando, esto puede tardar unos minutos...';
        alerta.classList.add('d-none');

        fetch(form.action, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('input[name=_token]').value,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
            body: new FormData(form),
        })
            .then(r => {
                if (r.status === 419 || r.redirected) {
                    throw new Error('sesion_expirada');
                }
                return r.json().then(data => ({ ok: r.ok, data }));
            })
            .then(({ ok, data }) => {
                if (!ok) {
                    const primerError = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'No se pudo iniciar la generación.');
                    detenerPolling();
                    mostrarAlerta('danger', primerError);
                    return;
                }
                window.dispatchEvent(new Event('impresion-masiva:iniciada'));
                mostrarAlerta('info', '<i class="bi bi-bell me-1"></i>Se está generando en segundo plano. Puede seguir usando el sistema: la campanita de arriba le avisará en verde cuando esté lista.');
                intervalo = setInterval(() => consultarEstado(data.uuid), 4000);
            })
            .catch((err) => {
                detenerPolling();
                if (err.message === 'sesion_expirada') {
                    mostrarAlerta('warning', 'Tu sesión expiró. Recarga la página e inicia sesión de nuevo.');
                } else {
                    mostrarAlerta('danger', 'No se pudo iniciar la generación del PDF.');
                }
            });
    });
}());
</script>
@endpush
@endsection
