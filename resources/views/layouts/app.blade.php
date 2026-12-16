<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1.0" name="viewport">
  <link href='https://cdn.jsdelivr.net/npm/fullcalendar@3.10.2/dist/fullcalendar.min.css' rel='stylesheet' />
  <title>@yield('titulo')</title>
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta content="" name="description">
  <meta content="" name="keywords">

  @include('layouts.partials.styles')

<script>var url_global='{{url("/")}}';</script>
</head>
<body>
  <header id="header" class="header fixed-top d-flex align-items-center">
    <div class="d-flex align-items-center justify-content-between">
      <a href="{{ route('home') }}" class="logo d-flex align-items-center">
        <img src="{{ asset('assets/img/irca.png') }}" alt="">
        <span class="d-none d-lg-block">Sistema de Gestión de </br> Control de Chatarra</span>
      </a>
      <i class="bi bi-list toggle-sidebar-btn"></i>
    </div>
    <nav class="header-nav ms-auto">
      <ul class="d-flex align-items-center">

        @can('impresion_masiva.index')
        <li class="nav-item dropdown">
          <a class="nav-link nav-icon" href="#" data-bs-toggle="dropdown" id="notif_impresion_toggle" title="Impresiones masivas">
            <i class="bi bi-bell"></i>
            <span class="badge badge-number d-none" id="notif_impresion_badge"></span>
          </a>
          <ul class="dropdown-menu dropdown-menu-end dropdown-menu-arrow notifications" style="min-width:300px;">
            <li class="dropdown-header">Impresiones masivas (últimas 24 h)</li>
            <li><hr class="dropdown-divider"></li>
            <li id="notif_impresion_lista">
              <div class="px-3 py-2 small text-muted">Sin impresiones recientes.</div>
            </li>
          </ul>
        </li>
        @endcan

        <li class="nav-item dropdown pe-3">
          <a class="nav-link nav-profile d-flex align-items-center pe-0" href="#" data-bs-toggle="dropdown">
            <span class="d-none d-md-block dropdown-toggle ps-2">{{ Auth::user()->name }}</span> 
          </a>
          <ul class="dropdown-menu dropdown-menu-end dropdown-menu-arrow profile">
            <li class="dropdown-header">
              <h6>{{ auth()->user()->name }}</h6>
              <span></span><br>
              <span></span><br>
              <span></span>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item d-flex align-items-center" href="{{route('users.show',auth()->user()->uuid)}}">
                <i class="bi bi-person"></i>
                <span>Mis Datos</span>
              </a>
            </li> <hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item d-flex align-items-center text-danger" href="{{ route('logout') }}" onclick="event.preventDefault();
              document.getElementById('logout-form').submit();">
                <i class="bi bi-box-arrow-right"></i>
                <span>Salir</span>
              </a>
              <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                @csrf
            </form>
            </li>
          </ul>
        </li>
      </ul>
    </nav>
  </header>
  @include('layouts.partials.menu')
  <main id="main" class="main"> @yield('content')</main>
  <footer id="footer" class="footer"></footer>
  @include('layouts.partials.scripts')
@stack('scripts')
@can('impresion_masiva.index')
<script>
// Campanita de Impresión Masiva: el PDF se genera en background (job en cola),
// así que el aviso tiene que vivir en el layout y no solo en esa pantalla —
// el usuario puede irse a otro módulo y aun así ver cuándo terminó.
(function () {
    const badge = document.getElementById('notif_impresion_badge');
    const lista = document.getElementById('notif_impresion_lista');
    const toggle = document.getElementById('notif_impresion_toggle');
    const CLAVE_VISTOS = 'impresion_masiva_vistos';
    let timer = null;
    let ultimos = [];

    // Texto + barra de avance de una impresión en curso. Global para que la
    // pantalla de Impresión Masiva muestre exactamente lo mismo que la campanita.
    window.htmlProgresoImpresion = function (i) {
        if (i.estado === 'pendiente') {
            return '<span class="text-warning">En cola, iniciando...</span>';
        }
        if (!i.total) {
            return '<span class="text-warning">Buscando documentos...</span>';
        }
        const pct = Math.round(i.procesados / i.total * 100);
        let estimado = 'calculando tiempo...';
        if (i.segundos_restantes !== null && i.segundos_restantes !== undefined) {
            const s = i.segundos_restantes;
            estimado = s < 60 ? 'faltan menos de 1 min' : `faltan ~${Math.ceil(s / 60)} min`;
        }
        return `<span class="text-warning">Generando ${i.procesados} de ${i.total} documentos · ${estimado}</span>
                <div class="progress mt-1" style="height:6px;">
                    <div class="progress-bar bg-warning" style="width:${pct}%"></div>
                </div>`;
    };

    function leerVistos() {
        try { return JSON.parse(localStorage.getItem(CLAVE_VISTOS) || '[]'); } catch (_) { return []; }
    }
    function guardarVistos(uuids) {
        try { localStorage.setItem(CLAVE_VISTOS, JSON.stringify(uuids.slice(-20))); } catch (_) {}
    }

    function render(items) {
        ultimos = items;
        const enProceso = items.filter(i => i.estado === 'pendiente' || i.estado === 'procesando');
        const vistos = leerVistos();
        const terminadasSinVer = items.filter(i => ['listo', 'error', 'sin_documentos'].includes(i.estado) && !vistos.includes(i.uuid));

        if (enProceso.length) {
            badge.className = 'badge badge-number bg-warning';
            badge.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:.6rem;height:.6rem;"></span>';
        } else if (terminadasSinVer.length) {
            badge.className = 'badge badge-number bg-success';
            badge.textContent = terminadasSinVer.length;
        } else {
            badge.className = 'badge badge-number d-none';
        }

        if (!items.length) {
            lista.innerHTML = '<div class="px-3 py-2 small text-muted">Sin impresiones recientes.</div>';
            return;
        }

        lista.innerHTML = items.map(i => {
            let icono, texto, extra = '';
            if (i.estado === 'listo') {
                icono = '<i class="bi bi-check-circle-fill text-success"></i>';
                texto = '<span class="text-success fw-semibold">Lista para descargar</span>';
                extra = `<div class="d-flex gap-1 mt-1">
                            <a href="${i.url}" target="_blank" class="btn btn-outline-primary btn-sm py-0"><i class="bi bi-eye me-1"></i>Abrir</a>
                            <a href="${i.url}?download=1" class="btn btn-outline-success btn-sm py-0"><i class="bi bi-download me-1"></i>Descargar</a>
                         </div>`;
            } else if (i.estado === 'error') {
                icono = '<i class="bi bi-x-circle-fill text-danger"></i>';
                texto = '<span class="text-danger">Error al generar</span>';
            } else if (i.estado === 'sin_documentos') {
                icono = '<i class="bi bi-exclamation-circle-fill text-secondary"></i>';
                texto = '<span class="text-muted">Sin documentos en ese rango</span>';
            } else {
                icono = '<span class="spinner-border spinner-border-sm text-warning"></span>';
                texto = window.htmlProgresoImpresion(i);
            }
            return `<div class="d-flex gap-2 align-items-start px-3 py-2 border-bottom">
                        <div class="pt-1">${icono}</div>
                        <div class="small flex-grow-1">
                            <div>${texto}</div>
                            <div class="text-muted">${i.rango} · ${i.hora}</div>
                            ${extra}
                        </div>
                    </div>`;
        }).join('');

        if (enProceso.length) programar(); else detener();
    }

    function consultar() {
        fetch('{{ route('impresion_masiva.recientes') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(r => r.ok ? r.json() : Promise.reject())
            .then(render)
            .catch(detener);
    }
    function programar() { if (!timer) timer = setInterval(consultar, 5000); }
    function detener() { clearInterval(timer); timer = null; }

    // Abrir la campanita marca como vistas las ya terminadas (apaga el badge verde).
    toggle.addEventListener('click', function () {
        const terminadas = ultimos.filter(i => !['pendiente', 'procesando'].includes(i.estado)).map(i => i.uuid);
        guardarVistos([...new Set([...leerVistos(), ...terminadas])]);
        render(ultimos);
    });

    // La pantalla de Impresión Masiva avisa cuando se lanza una nueva.
    window.addEventListener('impresion-masiva:iniciada', consultar);

    consultar();
}());
</script>
@endcan
</body>

</html>