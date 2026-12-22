{{-- Cielo animado del fondo: estrellas que de vez en cuando titilan y alguna estrella fugaz.
     Posiciones y ritmos al azar en cada carga (los retrasos negativos hacen que no arranquen todas a la vez).
     Solo anima opacidad y transform: lo hace la GPU. --}}
@php
    $azar = fn ($min, $max, $dec = 1) => round($min + mt_rand() / mt_getrandmax() * ($max - $min), $dec);
@endphp
<div class="cielo" aria-hidden="true">
    @for ($i = 0; $i < 24; $i++)
        @php($dura = $azar(5, 12))
        <i class="cielo-estrella{{ $i % 2 === 0 ? ' grande' : '' }}"
           style="left: {{ $azar(2, 98) }}%; top: {{ $azar(2, 96) }}%; --dura: {{ $dura }}s; --espera: -{{ $azar(0, $dura) }}s"></i>
    @endfor
    @for ($i = 0; $i < 4; $i++)
        @php($dura = $azar(10, 28, 0))
        <span class="cielo-fugaz"
              style="left: {{ $azar(25, 105, 0) }}%; top: {{ $azar(-5, 45, 0) }}%; --ang: {{ $azar(20, 40, 0) }}deg; --dura: {{ $dura }}s; --espera: {{ $i === 0 ? $azar(2, 5) : '-' . $azar(0, $dura) }}s"><i></i></span>
    @endfor
</div>
