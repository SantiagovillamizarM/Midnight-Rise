{{-- Decoración alrededor de la foto. Caja 140×140; la foto es el círculo del centro (r = 50). --}}
@php
    $u = $uid ?? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $pt = fn ($ang, $rad) => [round(70 + cos(deg2rad($ang)) * $rad, 2), round(70 + sin(deg2rad($ang)) * $rad, 2)];
    $chispa = 'M0 -6 Q.9 -.9 6 0 Q.9 .9 0 6 Q-.9 .9 -6 0 Q-.9 -.9 0 -6Z';
@endphp
@if (($clave ?? 'ninguna') !== 'ninguna')
<svg class="deco dc-{{ $clave }}" viewBox="0 0 140 140" aria-hidden="true" focusable="false">
@switch($clave)
@case('orbita')
    <circle cx="70" cy="70" r="62" fill="none" stroke="#cdd5ff" stroke-opacity=".5" stroke-width="1.1" stroke-dasharray="1.4 4.6"/>
    <g class="dc-gira">
        <g transform="translate(70 8)">
            <circle r="11" fill="#f6f1dc" opacity=".22"/>
            <path d="M-2 -8 A8 8 0 1 0 7 4 A6.5 6.5 0 1 1 -2 -8 Z" fill="#f6f1dc"/>
        </g>
        <path transform="translate(70 132) scale(.9)" d="{{ $chispa }}" fill="#fff"/>
        <circle cx="8" cy="70" r="1.8" fill="#cdd5ff"/><circle cx="132" cy="70" r="1.4" fill="#fff"/>
    </g>
    @break
@case('destellos')
    @foreach ([[-62, 1.3, '#fff'], [-20, .8, '#ffe8a3'], [28, 1, '#cdd5ff'], [85, .7, '#fff'], [150, 1.15, '#ffe8a3'], [205, .8, '#fff'], [248, 1, '#cdd5ff']] as $i => [$a, $e, $c])
        @php [$x, $y] = $pt($a, 60); @endphp
        <g transform="translate({{ $x }} {{ $y }}) scale({{ $e }})"><path class="dc-destello" style="--d:{{ $i * .35 }}s" d="{{ $chispa }}" fill="{{ $c }}"/></g>
    @endforeach
    @break
@case('llamas')
    @for ($a = 0; $a <= 180; $a += 15)
        @php
            [$x, $y] = $pt($a, 50);
            $h = 13 + abs(cos(deg2rad($a))) * 18;
        @endphp
        <g transform="translate({{ $x }} {{ $y }})">
            <path class="dc-flama" style="--d:{{ -($a % 45) / 50 }}s" d="M-6 2 C-7 {{ -$h * .4 }} -2 {{ -$h * .6 }} 0 {{ -$h }} C2 {{ -$h * .6 }} 7 {{ -$h * .4 }} 6 2 Z" fill="#ff5a1f"/>
            <path class="dc-flama" style="--d:{{ -($a % 30) / 40 }}s" d="M-3.4 2 C-4 {{ -$h * .3 }} -1 {{ -$h * .4 }} 0 {{ -$h * .62 }} C1 {{ -$h * .4 }} 4 {{ -$h * .3 }} 3.4 2 Z" fill="#ffd23f"/>
        </g>
    @endfor
    @break
@case('aurora')
    <defs><linearGradient id="dca-{{ $u }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3dffb0"/><stop offset=".35" stop-color="#2ad8ff"/><stop offset=".7" stop-color="#b28cff"/><stop offset="1" stop-color="#ff7ad9"/></linearGradient></defs>
    <g class="dc-gira">
        <circle cx="70" cy="70" r="57" fill="none" stroke="url(#dca-{{ $u }})" stroke-width="10" opacity=".28"/>
        <circle cx="70" cy="70" r="57" fill="none" stroke="url(#dca-{{ $u }})" stroke-width="4"/>
    </g>
    @break
@case('laurel')
    <g class="dc-mece">
        @foreach ([1, -1] as $lado)
            @for ($a = 100; $a <= 235; $a += 13)
                @php
                    $ang = $lado === 1 ? $a : 180 - $a;
                    [$x, $y] = $pt($ang, 59);
                    $rot = $ang + 90 + ($lado === 1 ? 25 : -25) * -1;
                @endphp
                <ellipse cx="{{ $x }}" cy="{{ $y }}" rx="7.5" ry="3" fill="{{ $a % 26 ? '#f5c46b' : '#e0a93f' }}" transform="rotate({{ round($rot, 1) }} {{ $x }} {{ $y }})"/>
            @endfor
        @endforeach
        <circle cx="70" cy="128" r="3" fill="#ff8fa3"/><circle cx="64" cy="126" r="2.2" fill="#ff8fa3"/><circle cx="76" cy="126" r="2.2" fill="#ff8fa3"/>
    </g>
    @break
@case('neon')
    <g class="dc-neon">
        <circle cx="70" cy="70" r="59" fill="none" stroke="#ff4fd8" stroke-width="7" opacity=".25"/>
        <circle cx="70" cy="70" r="59" fill="none" stroke="#ff8ae6" stroke-width="2.2"/>
        <circle cx="70" cy="70" r="65" fill="none" stroke="#4fe3ff" stroke-width="5" opacity=".2"/>
        <circle cx="70" cy="70" r="65" fill="none" stroke="#9af0ff" stroke-width="1.3"/>
    </g>
    @break
@case('cometa')
    <defs><linearGradient id="dcc-{{ $u }}" gradientUnits="userSpaceOnUse" x1="24" y1="108.6" x2="70" y2="10"><stop offset="0" stop-color="#9aa6ff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/></linearGradient></defs>
    <circle cx="70" cy="70" r="60" fill="none" stroke="#fff" stroke-opacity=".08" stroke-width="1"/>
    <g class="dc-gira rapido">
        <path d="M24.04 108.57 A60 60 0 0 1 70 10" fill="none" stroke="url(#dcc-{{ $u }})" stroke-width="3.2" stroke-linecap="round"/>
        <circle cx="70" cy="10" r="7" fill="#cdd5ff" opacity=".3"/>
        <circle cx="70" cy="10" r="3.4" fill="#fff"/>
    </g>
    @break
@case('orejas')
    @foreach ([1, -1] as $lado)
        @php $m = fn ($x) => $lado === 1 ? $x : 140 - $x; @endphp
        <g class="dc-oreja {{ $lado === 1 ? 'izq' : 'der' }}">
            <path d="M{{ $m(27) }} 46 L{{ $m(22) }} 9 L{{ $m(58) }} 22 Z" fill="#1c1e30" stroke="#1c1e30" stroke-width="7" stroke-linejoin="round"/>
            <path d="M{{ $m(31) }} 39 L{{ $m(28) }} 17 L{{ $m(50) }} 25 Z" fill="#ff9ec7" stroke="#ff9ec7" stroke-width="3" stroke-linejoin="round"/>
        </g>
    @endforeach
    @break
@endswitch
</svg>
@endif
