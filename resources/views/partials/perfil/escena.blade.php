{{-- Portada animada. $clave = noche|galaxia|aurora|oceano|atardecer|fuego|bosque|eclipse; $uid hace únicos los id de cada copia --}}
@php
    $u = $uid ?? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $r = \App\Support\Perfil::azar(crc32($clave));
    // Pinos: triángulos apilados
    $pino = function (float $x, float $base, float $alto) {
        $w = $alto * .32;
        $p = '';
        foreach ([[0, 1], [.28, .78], [.52, .55]] as [$sube, $ancho]) {
            $y = $base - $alto * $sube;
            $p .= 'M'.round($x - $w * $ancho, 1).' '.round($y, 1).'L'.round($x, 1).' '.round($y - $alto * .52, 1).'L'.round($x + $w * $ancho, 1).' '.round($y, 1).'Z';
        }

        return $p.'M'.round($x - 1.2, 1).' '.round($base, 1).'h2.4v6h-2.4Z';
    };
    // Olas que se repiten cada 100 px (para moverlas sin que se note el corte)
    $ola = function (float $y, float $a) {
        $d = 'M0 '.$y;
        for ($x = 0; $x < 1200; $x += 100) {
            $d .= ' Q'.($x + 25).' '.($y - $a).' '.($x + 50).' '.$y.' T'.($x + 100).' '.$y;
        }

        return $d.' V200 H0 Z';
    };
@endphp
<svg class="escena es-{{ $clave }}" viewBox="0 0 600 200" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
@switch($clave)
@case('galaxia')
    <defs>
        <linearGradient id="g-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#04010b"/><stop offset=".6" stop-color="#12062a"/><stop offset="1" stop-color="#1e0b3c"/></linearGradient>
        <filter id="g-borro-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="22"/></filter>
        <radialGradient id="g-disco-{{ $u }}"><stop offset="0" stop-color="#ffe9fb" stop-opacity=".9"/><stop offset=".25" stop-color="#d59bff" stop-opacity=".45"/><stop offset="1" stop-color="#6a2bd9" stop-opacity="0"/></radialGradient>
        <radialGradient id="g-planeta-{{ $u }}" cx=".35" cy=".3"><stop offset="0" stop-color="#ffd2b0"/><stop offset=".6" stop-color="#c25a7c"/><stop offset="1" stop-color="#3a1240"/></radialGradient>
    </defs>
    <rect width="600" height="200" fill="url(#g-cielo-{{ $u }})"/>
    <g class="es-nebulosa" filter="url(#g-borro-{{ $u }})">
        <ellipse cx="130" cy="70" rx="120" ry="48" fill="#7b2ff7" opacity=".5"/>
        <ellipse cx="430" cy="150" rx="160" ry="50" fill="#e0109a" opacity=".32"/>
        <ellipse cx="320" cy="55" rx="110" ry="38" fill="#00b7ff" opacity=".22"/>
        <ellipse cx="540" cy="45" rx="90" ry="32" fill="#8a3bff" opacity=".4"/>
    </g>
    <g class="es-estrellas">
        @for ($i = 0; $i < 120; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 200) }}" r="{{ $r(.3, 1.2) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <g transform="translate(305 98) rotate(-16) scale(1 .4)">
        <g class="es-gira">
            <circle r="105" fill="url(#g-disco-{{ $u }})"/>
            @foreach ([0, 180] as $giro)
                @php
                    $pts = [];
                    for ($t = 0; $t <= 9.4; $t += .25) { $rad = 10 + $t * 10; $pts[] = round(cos($t + deg2rad($giro)) * $rad, 1).','.round(sin($t + deg2rad($giro)) * $rad, 1); }
                @endphp
                <polyline points="{{ implode(' ', $pts) }}" fill="none" stroke="#e6c4ff" stroke-opacity=".35" stroke-width="9" stroke-linecap="round"/>
                <polyline points="{{ implode(' ', $pts) }}" fill="none" stroke="#fff" stroke-opacity=".6" stroke-width="2" stroke-linecap="round"/>
            @endforeach
            @for ($i = 0; $i < 40; $i++)<circle cx="{{ $r(-95, 95) }}" cy="{{ $r(-95, 95) }}" r="{{ $r(.6, 1.6) }}" fill="#fff" opacity="{{ $r(.3, .9) }}"/>@endfor
            <circle r="13" fill="#fff8fe"/>
        </g>
    </g>
    <g class="es-planeta">
        <circle cx="92" cy="148" r="16" fill="url(#g-planeta-{{ $u }})"/>
        <ellipse cx="92" cy="148" rx="31" ry="7" fill="none" stroke="#ffd9bd" stroke-opacity=".75" stroke-width="2" transform="rotate(-16 92 148)"/>
    </g>
    @break

@case('aurora')
    <defs>
        <linearGradient id="a-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#010309"/><stop offset=".6" stop-color="#03141d"/><stop offset="1" stop-color="#0a2b36"/></linearGradient>
        @foreach (['v' => '#3dffb0', 'c' => '#2ad8ff', 'm' => '#b28cff'] as $k => $col)
            <linearGradient id="a-{{ $k }}-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $col }}" stop-opacity="0"/><stop offset=".55" stop-color="{{ $col }}" stop-opacity=".5"/><stop offset="1" stop-color="{{ $col }}" stop-opacity="0"/></linearGradient>
        @endforeach
        <pattern id="a-rayos-{{ $u }}" width="5" height="200" patternUnits="userSpaceOnUse"><rect width="1.4" height="200" fill="#fff" opacity=".22"/></pattern>
    </defs>
    <rect width="600" height="200" fill="url(#a-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 70; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 150) }}" r="{{ $r(.3, 1.1) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    @php
        $cortinas = [
        ['m', 'M-60 20 C80 0 170 60 300 32 S520 8 660 40 L660 120 C520 96 400 135 300 112 S80 104 -60 124 Z', 11],
        ['c', 'M-60 50 C60 30 200 90 320 58 S540 40 660 70 L660 140 C540 120 420 160 320 136 S60 128 -60 148 Z', 8],
        ['v', 'M-60 40 C100 70 200 20 330 52 S520 90 660 50 L660 150 C520 170 420 130 300 150 S90 160 -60 140 Z', 9.5],
        ];
    @endphp
    @foreach ($cortinas as $n => [$col, $d, $dur])
        <g class="es-cortina" style="--t:{{ $dur }}s;--d:{{ -$n * 2.3 }}s">
            <path d="{{ $d }}" fill="url(#a-{{ $col }}-{{ $u }})"/>
            <path d="{{ $d }}" fill="url(#a-rayos-{{ $u }})" opacity=".22"/>
        </g>
    @endforeach
    <path d="M0 168 Q150 150 300 163 T600 156 V200 H0Z" fill="#11303d"/>
    <path d="M0 168 Q150 150 300 163 T600 156" fill="none" stroke="#9fe8f5" stroke-opacity=".28" stroke-width="1.2"/>
    <path fill="#01080c" d="@for ($x = -10; $x < 620; $x += $r(14, 26)){{ $pino($x, 172 + $r(-3, 4), $r(16, 38)) }}@endfor"/>
    @break

@case('oceano')
    <defs>
        <linearGradient id="o-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#020716"/><stop offset=".7" stop-color="#0a2850"/><stop offset="1" stop-color="#1d5683"/></linearGradient>
        <linearGradient id="o-mar-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0b3561"/><stop offset="1" stop-color="#010916"/></linearGradient>
        <radialGradient id="o-halo-{{ $u }}"><stop offset="0" stop-color="#e9f2ff" stop-opacity=".5"/><stop offset="1" stop-color="#e9f2ff" stop-opacity="0"/></radialGradient>
    </defs>
    <rect width="600" height="122" fill="url(#o-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 50; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 100) }}" r="{{ $r(.3, 1.1) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle cx="430" cy="46" r="60" fill="url(#o-halo-{{ $u }})"/>
    <circle cx="430" cy="46" r="15" fill="#f3f1e4"/>
    <circle cx="425" cy="42" r="3" fill="#dcd9c8"/><circle cx="436" cy="51" r="2" fill="#dcd9c8"/>
    <rect y="120" width="600" height="80" fill="url(#o-mar-{{ $u }})"/>
    <g class="es-reflejo">
        @for ($y = 124; $y < 196; $y += 5)<rect x="{{ 430 - ($w = $r(6, 22) + ($y - 120) * .25) / 2 }}" y="{{ $y }}" width="{{ $w }}" height="1.6" rx=".8" fill="#f3f1e4" style="--d:{{ $r(0, 2) }}s"/>@endfor
    </g>
    <g class="es-barco"><path d="M140 124 h26 l-4 5 h-18 Z" fill="#020b18"/><path d="M152 123 V100 L166 121 Z" fill="#d9e6ff" opacity=".85"/><path d="M151 123 V104 L141 121 Z" fill="#9fb6dd" opacity=".7"/></g>
    <path class="es-ola" style="--t:14s" d="{{ $ola(134, 3) }}" fill="#0d3c6b" opacity=".75"/>
    <path class="es-ola inv" style="--t:10s" d="{{ $ola(152, 4) }}" fill="#082c52" opacity=".85"/>
    <path class="es-ola" style="--t:7s" d="{{ $ola(172, 5) }}" fill="#04172f"/>
    @break

@case('atardecer')
    <defs>
        <linearGradient id="t-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1c0a2e"/><stop offset=".35" stop-color="#5a1e58"/><stop offset=".62" stop-color="#c3416b"/><stop offset=".85" stop-color="#ff8a5c"/><stop offset="1" stop-color="#ffcf8c"/></linearGradient>
        <linearGradient id="t-sol-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff4c9"/><stop offset="1" stop-color="#ff9558"/></linearGradient>
        <radialGradient id="t-halo-{{ $u }}"><stop offset="0" stop-color="#ffc27a" stop-opacity=".65"/><stop offset="1" stop-color="#ff7a5a" stop-opacity="0"/></radialGradient>
        <linearGradient id="t-mar-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8a3358"/><stop offset="1" stop-color="#1a0820"/></linearGradient>
    </defs>
    <rect width="600" height="142" fill="url(#t-cielo-{{ $u }})"/>
    <g class="es-estrellas tenues">
        @for ($i = 0; $i < 18; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 45) }}" r="{{ $r(.3, .9) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle class="es-halo" cx="300" cy="140" r="120" fill="url(#t-halo-{{ $u }})"/>
    <circle cx="300" cy="140" r="48" fill="url(#t-sol-{{ $u }})"/>
    <g class="es-nubes">
        <ellipse cx="120" cy="62" rx="90" ry="5" fill="#ffb3c1" opacity=".35"/>
        <ellipse cx="170" cy="70" rx="60" ry="4" fill="#ffc8b0" opacity=".3"/>
        <ellipse cx="450" cy="88" rx="110" ry="5" fill="#ff9fb0" opacity=".3"/>
        <ellipse cx="380" cy="100" rx="70" ry="3.5" fill="#ffd2a8" opacity=".35"/>
    </g>
    <rect y="140" width="600" height="60" fill="url(#t-mar-{{ $u }})"/>
    <g class="es-reflejo">
        @for ($y = 144; $y < 198; $y += 4.5)<rect x="{{ 300 - ($w = 90 - ($y - 140) * $r(.6, 1.1)) / 2 }}" y="{{ $y }}" width="{{ max(8, $w) }}" height="1.8" rx=".9" fill="#ffd08a" style="--d:{{ $r(0, 2) }}s"/>@endfor
    </g>
    <path d="M0 142 Q40 118 90 128 T170 142 Z" fill="#2a0c24"/>
    <path d="M430 142 Q480 112 540 122 T600 118 V142 Z" fill="#2a0c24"/>
    <g class="es-aves">
        @foreach ([[0, 0, 1], [16, 7, .8], [30, -3, .9]] as [$dx, $dy, $e])
            <path class="es-ave" style="--d:{{ $dx / 40 }}s" d="M{{ $dx }} {{ $dy }} q{{ 4 * $e }} {{ -4 * $e }} {{ 8 * $e }} 0 q{{ 4 * $e }} {{ -4 * $e }} {{ 8 * $e }} 0" fill="none" stroke="#2a0c22" stroke-width="1.4" stroke-linecap="round"/>
        @endforeach
    </g>
    @break

@case('fuego')
    <defs>
        <linearGradient id="f-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#060101"/><stop offset=".6" stop-color="#200603"/><stop offset="1" stop-color="#541206"/></linearGradient>
        <radialGradient id="f-brillo-{{ $u }}" cy="1"><stop offset="0" stop-color="#ff6a1a" stop-opacity=".7"/><stop offset="1" stop-color="#ff3d00" stop-opacity="0"/></radialGradient>
    </defs>
    <rect width="600" height="200" fill="url(#f-cielo-{{ $u }})"/>
    <ellipse class="es-calor" cx="300" cy="210" rx="380" ry="150" fill="url(#f-brillo-{{ $u }})"/>
    @foreach ([['#b8200a', 70, 115, .9], ['#ff6a00', 50, 85, .95], ['#ffc934', 28, 55, 1]] as $n => [$col, $hmin, $hmax, $op])
        <g fill="{{ $col }}" opacity="{{ $op }}">
            @for ($x = -20 + $n * 12; $x < 640; $x += $r(30, 46))
                @php $h = $r($hmin, $hmax); @endphp
                @php $w = $r(14, 22); @endphp
                <path class="es-llama" style="--d:{{ $r(-2, 0) }}s;--t:{{ $r(.9, 1.7) }}s" d="M{{ $x - $w }} 202 C{{ $x - $w }} {{ 202 - $h * .45 }} {{ $x - $w * .2 }} {{ 202 - $h * .6 }} {{ $x + $r(-4, 4) }} {{ 202 - $h }} C{{ $x + $w * .3 }} {{ 202 - $h * .55 }} {{ $x + $w }} {{ 202 - $h * .45 }} {{ $x + $w }} 202 Z"/>
            @endfor
        </g>
    @endforeach
    <g class="es-brasas">
        @for ($i = 0; $i < 30; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(150, 195) }}" r="{{ $r(.7, 2) }}" style="--d:{{ $r(-6, 0) }}s;--t:{{ $r(3.5, 7) }}s;--x:{{ $r(-30, 30) }}px"/>@endfor
    </g>
    @break

@case('bosque')
    <defs>
        <linearGradient id="b-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#020907"/><stop offset=".55" stop-color="#0a2219"/><stop offset="1" stop-color="#173f2e"/></linearGradient>
        <radialGradient id="b-luna-{{ $u }}"><stop offset="0" stop-color="#e6ffe9" stop-opacity=".35"/><stop offset="1" stop-color="#e6ffe9" stop-opacity="0"/></radialGradient>
    </defs>
    <rect width="600" height="200" fill="url(#b-cielo-{{ $u }})"/>
    <g class="es-estrellas tenues">
        @for ($i = 0; $i < 35; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 90) }}" r="{{ $r(.3, 1) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle cx="470" cy="42" r="80" fill="url(#b-luna-{{ $u }})"/>
    <circle cx="470" cy="42" r="13" fill="#eef8e6"/>
    <path fill="#15493a" d="@for ($x = -10; $x < 620; $x += $r(12, 20)){{ $pino($x, 150 + $r(-4, 4), $r(30, 55)) }}@endfor"/>
    <ellipse class="es-niebla" style="--t:26s" cx="200" cy="150" rx="260" ry="14" fill="#cfe9dc" opacity=".08"/>
    <path fill="#0b2e22" d="@for ($x = -10; $x < 620; $x += $r(16, 28)){{ $pino($x, 172 + $r(-4, 4), $r(45, 75)) }}@endfor"/>
    <ellipse class="es-niebla inv" style="--t:34s" cx="420" cy="172" rx="280" ry="16" fill="#cfe9dc" opacity=".07"/>
    <path fill="#03120c" d="@for ($x = -20; $x < 640; $x += $r(30, 60)){{ $pino($x, 205, $r(70, 110)) }}@endfor"/>
    <g class="es-luciernagas">
        @for ($i = 0; $i < 18; $i++)
            <g style="--d:{{ $r(-6, 0) }}s;--t:{{ $r(4, 8) }}s;--x:{{ $r(-18, 18) }}px;--y:{{ $r(-14, 14) }}px">
                <circle cx="{{ $cx = $r(10, 590) }}" cy="{{ $cy = $r(100, 190) }}" r="4" fill="#e4ff8a" opacity=".22"/>
                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="1.3" fill="#f2ffc2"/>
            </g>
        @endfor
    </g>
    @break

@case('eclipse')
    <defs>
        <radialGradient id="e-cielo-{{ $u }}" cx=".5" cy=".47" r=".7"><stop offset="0" stop-color="#1d1609"/><stop offset=".3" stop-color="#08070b"/><stop offset="1" stop-color="#000"/></radialGradient>
        <radialGradient id="e-corona-{{ $u }}"><stop offset=".36" stop-color="#fff6dc" stop-opacity=".95"/><stop offset=".45" stop-color="#ffd27a" stop-opacity=".45"/><stop offset="1" stop-color="#ff9a3d" stop-opacity="0"/></radialGradient>
        <filter id="e-borro-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="2.2"/></filter>
        <linearGradient id="e-borde-{{ $u }}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ff9a4d" stop-opacity="0"/><stop offset=".5" stop-color="#ffb070" stop-opacity=".7"/><stop offset="1" stop-color="#ff9a4d" stop-opacity="0"/></linearGradient>
    </defs>
    <rect width="600" height="200" fill="url(#e-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 90; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 180) }}" r="{{ $r(.3, 1.1) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <g transform="translate(300 92)">
        <circle class="es-pulso" r="125" fill="url(#e-corona-{{ $u }})"/>
        <g class="es-gira lento" filter="url(#e-borro-{{ $u }})" stroke="#fff1c9" stroke-linecap="round">
            @for ($a = 0; $a < 360; $a += 7.5)
                @php $l = $r(60, 100); @endphp
                <line x1="{{ round(cos(deg2rad($a)) * 46, 1) }}" y1="{{ round(sin(deg2rad($a)) * 46, 1) }}" x2="{{ round(cos(deg2rad($a)) * $l, 1) }}" y2="{{ round(sin(deg2rad($a)) * $l, 1) }}" stroke-width="{{ $r(.6, 1.8) }}" stroke-opacity="{{ $r(.15, .4) }}"/>
            @endfor
        </g>
        <circle r="47" fill="none" stroke="#fffaf0" stroke-width="3" filter="url(#e-borro-{{ $u }})"/>
        <circle r="45" fill="#000"/>
        <g transform="translate(36 -29)"><g class="es-diamante">
            <circle r="9" fill="#fff" opacity=".35" filter="url(#e-borro-{{ $u }})"/>
            <circle r="3" fill="#fff"/>
            <path d="M-14 0H14M0 -14V14" stroke="#fff" stroke-width=".8" opacity=".8"/>
        </g></g>
    </g>
    <path d="M0 178 Q90 165 170 174 T330 170 T470 176 T600 168 V200 H0Z" fill="#030304"/>
    <path d="M0 178 Q90 165 170 174 T330 170 T470 176 T600 168" fill="none" stroke="url(#e-borde-{{ $u }})" stroke-width="1.2"/>
    @break

@default {{-- noche: Medianoche --}}
    <defs>
        <linearGradient id="n-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#02040d"/><stop offset=".55" stop-color="#0d1540"/><stop offset="1" stop-color="#29337a"/></linearGradient>
        <radialGradient id="n-halo-{{ $u }}"><stop offset="0" stop-color="#d4dcff" stop-opacity=".45"/><stop offset="1" stop-color="#d4dcff" stop-opacity="0"/></radialGradient>
        <mask id="n-luna-{{ $u }}"><rect width="600" height="200" fill="#fff"/><circle cx="488" cy="49" r="22" fill="#000"/></mask>
        <linearGradient id="n-fugaz-{{ $u }}" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/></linearGradient>
    </defs>
    <rect width="600" height="200" fill="url(#n-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 85; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 150) }}" r="{{ $r(.3, 1.3) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle cx="476" cy="58" r="72" fill="url(#n-halo-{{ $u }})"/>
    <circle cx="476" cy="58" r="23" fill="#f6f1dc" mask="url(#n-luna-{{ $u }})"/>
    <g class="es-fugaz"><line x1="0" y1="0" x2="70" y2="0" stroke="url(#n-fugaz-{{ $u }})" stroke-width="1.6" stroke-linecap="round"/></g>
    <g class="es-nubes">
        <ellipse cx="150" cy="78" rx="90" ry="9" fill="#c9d3ff" opacity=".06"/>
        <ellipse cx="195" cy="71" rx="55" ry="8" fill="#c9d3ff" opacity=".06"/>
        <ellipse cx="380" cy="104" rx="80" ry="7" fill="#c9d3ff" opacity=".05"/>
    </g>
    <path d="M0 150 L60 118 L110 140 L170 98 L240 145 L300 120 L360 150 L430 106 L500 142 L560 114 L600 134 V200 H0Z" fill="#232d6e"/>
    <path d="M170 98 L184 108 L176 108 L168 114 L160 106 Z M430 106 L442 115 L434 114 L428 119 L421 113 Z" fill="#c9d3ff" opacity=".35"/>
    <path d="M0 172 L80 140 L150 166 L230 134 L320 172 L400 146 L470 168 L540 140 L600 160 V200 H0Z" fill="#080b23"/>
@endswitch
</svg>
