{{--
    Opciones de un módulo del menú lateral, a cualquier nivel (se incluye a sí mismo).
      $items:    opciones ya filtradas (App\Support\MenuLateral)
      $clave:    prefijo para los ids de los subgrupos que se abren y cierran
      $flotante: true en el panel del menú contraído: los subgrupos salen como títulos fijos
--}}
@foreach($items as $j => $item)
    @if(empty($item['children']))
        <a href="{{ $item['url'] }}" class="ml-opcion {{ $item['activo'] ? 'ml-activo' : '' }}">{{ $item['nombre'] }}</a>
    @elseif($flotante ?? false)
        <p class="ml-flotante-titulo">{{ $item['nombre'] }}</p>
        <div class="ml-hijos ml-hijos-flotante">
            @include('layouts.partials.menu_items', ['items' => $item['children'], 'flotante' => true])
        </div>
    @else
        @php $id = $clave . '-' . $j; @endphp
        <button type="button" class="ml-subgrupo {{ $item['activo'] ? 'ml-en-ruta' : '' }}"
                data-ml-grupo="{{ $id }}" aria-expanded="{{ $item['activo'] ? 'true' : 'false' }}">
            <i class="bi bi-chevron-right ml-flecha"></i><span>{{ $item['nombre'] }}</span>
        </button>
        <div class="ml-hijos ml-hijos-sub" id="{{ $id }}" @unless($item['activo']) hidden @endunless>
            @include('layouts.partials.menu_items', ['items' => $item['children'], 'clave' => $id])
        </div>
    @endif
@endforeach
