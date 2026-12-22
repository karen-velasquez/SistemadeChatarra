@php
    $modulosMenu = \App\Support\MenuLateral::modulos();
    $claveMenu   = 'menu-lateral:' . auth()->id();
@endphp

{{-- Antes de dibujar el menú: si el usuario lo dejó contraído, se aplica ya (sin parpadeo). --}}
<script>
    try {
        if (JSON.parse(localStorage.getItem(@json($claveMenu)) || 'null')?.contraido) {
            document.body.classList.add('ml-contraido');
        }
    } catch (e) { /* sin almacenamiento: el menú funciona igual, solo no recuerda */ }
</script>

<aside id="sidebar" class="sidebar ml-sidebar">
    <div class="ml-buscar-caja">
        <button type="button" class="ml-buscar" id="mlBuscarBoton" title="Buscar pantalla (Ctrl+K)">
            <i class="bi bi-search"></i>
            <span class="ml-texto ml-crece">Buscar pantalla</span>
            <kbd class="ml-texto">Ctrl K</kbd>
        </button>
    </div>

    <nav class="ml-nav" id="mlNav">
        @foreach($modulosMenu as $i => $mod)
            @if(empty($mod['children']))
                <a href="{{ $mod['url'] }}" class="ml-modulo {{ $mod['activo'] ? 'ml-activo' : '' }}" title="{{ $mod['nombre'] }}" style="--ml-color: {{ $mod['color'] }}">
                    <i class="bi {{ $mod['icono'] }}"></i>
                    <span class="ml-texto">{{ $mod['nombre'] }}</span>
                </a>
            @else
                <div class="ml-grupo" style="--ml-color: {{ $mod['color'] }}">
                    <button type="button" class="ml-modulo {{ $mod['activo'] ? 'ml-en-ruta' : '' }}"
                            data-ml-grupo="m{{ $i }}" aria-expanded="{{ $mod['activo'] ? 'true' : 'false' }}">
                        <i class="bi {{ $mod['icono'] }}"></i>
                        <span class="ml-texto ml-crece">{{ $mod['nombre'] }}</span>
                        <i class="bi bi-chevron-right ml-flecha ml-texto"></i>
                    </button>
                    <div class="ml-hijos" id="m{{ $i }}" @unless($mod['activo']) hidden @endunless>
                        @include('layouts.partials.menu_items', ['items' => $mod['children'], 'clave' => "m{$i}"])
                    </div>
                    {{-- Lo que muestra el panel flotante al pasar el mouse con el menú contraído --}}
                    <template>
                        <p class="ml-flotante-nombre">{{ $mod['nombre'] }}</p>
                        @include('layouts.partials.menu_items', ['items' => $mod['children'], 'flotante' => true])
                    </template>
                </div>
            @endif
        @endforeach
    </nav>

    <button type="button" class="ml-contraer" id="mlContraer" title="Contraer / expandir el menú">
        <i class="bi bi-chevron-double-left"></i>
    </button>
</aside>

<div class="ml-flotante" id="mlFlotante" hidden></div>

{{-- Buscador de pantallas (Ctrl+K) --}}
<div class="modal fade" id="mlBuscador" tabindex="-1" aria-label="Buscar pantalla">
    <div class="modal-dialog ml-buscador-dialogo">
        <div class="modal-content">
            <div class="p-3 border-bottom">
                <div class="position-relative">
                    <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left: .85rem"></i>
                    <input type="text" id="mlBuscarTexto" class="form-control ps-5" placeholder="Escriba el nombre de la pantalla" autocomplete="off">
                </div>
            </div>
            <ul class="ml-resultados" id="mlResultados" role="listbox"></ul>
            <div class="border-top px-3 py-2 small text-muted d-flex gap-3">
                <span>↑↓ Elegir</span><span>Enter Abrir</span><span>Esc Cerrar</span>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const body      = document.body;
    const nav       = document.getElementById('mlNav');
    const flotante  = document.getElementById('mlFlotante');
    const CLAVE     = @json($claveMenu);
    const PANTALLAS = @json(\App\Support\MenuLateral::pantallas($modulosMenu));

    // En celular el menú se abre y cierra entero (comportamiento de la plantilla): no se contrae a íconos.
    const contraido = () => body.classList.contains('ml-contraido') && window.innerWidth >= 992;

    // ---- Grupos y subgrupos que se abren y cierran ----
    document.querySelectorAll('#sidebar [data-ml-grupo]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            if (boton.classList.contains('ml-modulo') && contraido()) return; // contraído: lo maneja el panel flotante
            const panel = document.getElementById(boton.dataset.mlGrupo);
            panel.hidden = !panel.hidden;
            boton.setAttribute('aria-expanded', String(!panel.hidden));
        });
    });

    // ---- Contraer / expandir (se recuerda por usuario en este navegador) ----
    document.getElementById('mlContraer').addEventListener('click', function () {
        body.classList.toggle('ml-contraido');
        cerrarFlotante();
        try { localStorage.setItem(CLAVE, JSON.stringify({ contraido: body.classList.contains('ml-contraido') })); } catch (e) {}
    });

    // ---- Panel flotante: con el menú contraído, las pantallas del módulo salen al costado ----
    let cierre;
    function abrirFlotante(grupo) {
        if (!contraido()) return;
        clearTimeout(cierre);
        const boton = grupo.querySelector('.ml-modulo');
        const top = boton.getBoundingClientRect().top;
        flotante.innerHTML = grupo.querySelector('template').innerHTML;
        flotante.style.setProperty('--ml-color', grupo.style.getPropertyValue('--ml-color'));
        flotante.style.top = top + 'px';
        flotante.style.maxHeight = 'calc(100vh - ' + top + 'px - 1rem)';
        flotante.hidden = false;
    }
    function programarCierre() { clearTimeout(cierre); cierre = setTimeout(cerrarFlotante, 180); }
    function cerrarFlotante() { flotante.hidden = true; }

    document.querySelectorAll('#sidebar .ml-grupo').forEach(function (grupo) {
        const boton = grupo.querySelector('.ml-modulo');
        ['mouseenter', 'focus', 'click'].forEach(ev => boton.addEventListener(ev, () => abrirFlotante(grupo)));
        boton.addEventListener('mouseleave', programarCierre);
    });
    flotante.addEventListener('mouseenter', () => clearTimeout(cierre));
    flotante.addEventListener('mouseleave', programarCierre);

    // ---- Al cargar, la pantalla actual queda a la vista dentro del menú ----
    const actual = nav.querySelector('.ml-activo');
    if (actual) nav.scrollTop = actual.offsetTop - nav.clientHeight / 2;

    // ---- Buscador de pantallas: sin tildes ni mayúsculas, varias palabras en cualquier orden ----
    const modal      = document.getElementById('mlBuscador');
    const texto      = document.getElementById('mlBuscarTexto');
    const lista      = document.getElementById('mlResultados');
    let resultados   = [];
    let indice       = 0;

    const normalizar = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const escapar    = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    function buscar() {
        const palabras = normalizar(texto.value).split(/\s+/).filter(Boolean);
        resultados = PANTALLAS.filter(p => {
            const t = normalizar(p.nombre + ' ' + p.ruta.join(' '));
            return palabras.every(w => t.includes(w));
        });
        indice = 0;
        pintar();
    }

    function pintar() {
        if (!resultados.length) {
            lista.innerHTML = '<li class="ml-sin-resultados"><i class="bi bi-inbox fs-3 d-block mb-1"></i>No se encontraron pantallas.</li>';
            return;
        }
        lista.innerHTML = resultados.map((p, i) =>
            '<li role="option" data-i="' + i + '" class="ml-resultado' + (i === indice ? ' ml-elegido' : '') + '">' +
                '<div class="fw-medium">' + escapar(p.nombre) + '</div>' +
                (p.ruta.length ? '<div class="small ml-resultado-ruta">' + escapar(p.ruta.join(' › ')) + '</div>' : '') +
            '</li>'
        ).join('');
        lista.querySelector('.ml-elegido')?.scrollIntoView({ block: 'nearest' });
    }

    function abrirPantalla(p) { if (p) window.location.href = p.url; }

    texto.addEventListener('input', buscar);
    texto.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' && resultados.length) { e.preventDefault(); indice = (indice + 1) % resultados.length; pintar(); }
        else if (e.key === 'ArrowUp' && resultados.length) { e.preventDefault(); indice = (indice - 1 + resultados.length) % resultados.length; pintar(); }
        else if (e.key === 'Enter') { e.preventDefault(); abrirPantalla(resultados[indice]); }
    });
    lista.addEventListener('mousemove', function (e) {
        const li = e.target.closest('[data-i]');
        if (li && Number(li.dataset.i) !== indice) { indice = Number(li.dataset.i); pintar(); }
    });
    lista.addEventListener('click', function (e) {
        const li = e.target.closest('[data-i]');
        if (li) abrirPantalla(resultados[Number(li.dataset.i)]);
    });

    function abrirBuscador() {
        texto.value = '';
        buscar();
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
    modal.addEventListener('shown.bs.modal', () => texto.focus());
    document.getElementById('mlBuscarBoton').addEventListener('click', abrirBuscador);
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            modal.classList.contains('show') ? bootstrap.Modal.getInstance(modal).hide() : abrirBuscador();
        }
    });
}());
</script>
@endpush
