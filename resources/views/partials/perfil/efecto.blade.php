{{-- Efecto que se mueve sobre toda la tarjeta (partículas con CSS). --}}
@php
    $r = \App\Support\Perfil::azar(crc32($clave ?? 'x'));
    $cantidad = ['fugaces' => 4, 'nieve' => 26, 'luciernagas' => 16, 'petalos' => 14, 'burbujas' => 14, 'chispas' => 16, 'corazones' => 12][$clave ?? ''] ?? 0;
@endphp
@if ($cantidad)
<div class="ef ef-{{ $clave }}" aria-hidden="true">
    @for ($i = 0; $i < $cantidad; $i++)
        <i style="--x:{{ $r(0, 100) }}%;--y:{{ $r(0, 100) }}%;--d:{{ $r(-12, 0) }}s;--t:{{ $r(5, 11) }}s;--s:{{ $r(-30, 30) }}px;--e:{{ $r(.6, 1.3) }};--g:{{ $r(-180, 180) }}deg"></i>
    @endfor
</div>
@endif
