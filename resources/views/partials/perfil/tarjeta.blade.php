{{-- Tarjeta de perfil (estilo Discord). $t = Perfil::tarjeta($user); $tam = grande|mini; $editable = la foto y la portada abren sus editores. perfil.js la repinta con [data-t-*]. --}}
@php
    $e = $t['estado'];
    $tema = $t['estilo']['tema'];
    $tam = $tam ?? 'mini';
@endphp
<div class="tj tj-{{ $tam }} {{ $tema ? 'con-tema' : '' }}" data-tarjeta
     @if ($tema) style="--h1:{{ $tema[0] }};--h2:{{ $tema[1] }};--s:{{ $tema[2] }}" @endif>
    <div class="tj-portada" data-t-portada="{{ $t['portada'] === 'propia' ? 'propia:'.$t['banner'] : $t['portada'] }}">
        @if ($t['portada'] === 'propia')
            <img class="tj-banner" src="{{ $t['banner'] }}" alt="" loading="lazy">
        @else
            @include('partials.perfil.escena', ['clave' => $t['portada']])
        @endif
    </div>
    @if (! empty($editable))
        <button type="button" class="tj-portada-btn" data-ir="perfil" data-enfocar="portada"><svg aria-hidden="true"><use href="#i-pincel"/></svg><span>Portada</span></button>
    @endif
    <div class="tj-cuerpo">
        @if (! empty($editable))
            <button type="button" class="tj-avatar-caja" data-abrir-foto aria-label="Cambiar la foto de perfil">
        @else
            <span class="tj-avatar-caja">
        @endif
            <span class="tj-avatar" data-t-avatar>
                <b>{{ $t['inicial'] }}</b>
                @if ($t['foto']) <img src="{{ $t['foto'] }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()"> @endif
            </span>
            <span class="tj-deco" data-t-deco="{{ $t['estilo']['deco'] }}">@include('partials.perfil.deco', ['clave' => $t['estilo']['deco']])</span>
            @if (! empty($editable)) <span class="tj-cam"><svg aria-hidden="true"><use href="#i-camara"/></svg></span> @endif
        @if (! empty($editable)) </button> @else </span> @endif
        <div class="tj-info">
            <strong class="tj-nombre nf-{{ $t['estilo']['fuente'] }} ne-{{ $t['estilo']['nombre'] }}" data-t-nombre>{{ $t['nombre'] }}</strong>
            <span class="tj-arroba" data-t-arroba>
                <span data-t-usuario @class(['sin' => ! $t['usuario']])>{{ $t['usuario'] ? '@'.$t['usuario'] : 'Sin nombre de usuario' }}</span>
                <span class="tj-pron" data-t-pron @unless ($t['pronombres']) hidden @endunless>{{ $t['pronombres'] }}</span>
            </span>
            <p class="tj-estado" data-t-estado @unless ($e['emoji'] || $e['texto']) hidden @endunless><span data-t-emoji>{{ $e['emoji'] }}</span><span data-t-texto>{{ $e['texto'] }}</span></p>
            <div class="tj-sobre" data-t-sobre @unless ($t['bio']) hidden @endunless>
                <small>Sobre mí</small>
                <p data-t-bio>{{ $t['bio'] }}</p>
            </div>
            <small class="tj-desde" data-t-desde="{{ $t['desde'] }}">En Midnight Rise desde {{ $t['desde'] ? \Illuminate\Support\Carbon::parse($t['desde'])->locale('es')->translatedFormat('F \d\e Y') : '' }}</small>
        </div>
    </div>
    <div class="tj-efecto" data-t-efecto="{{ $t['estilo']['efecto'] }}">@include('partials.perfil.efecto', ['clave' => $t['estilo']['efecto']])</div>
</div>
