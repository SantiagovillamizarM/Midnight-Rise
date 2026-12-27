{{-- Portada animada, minimalista y con volumen (esferas con luz y sombra, galaxia en 3D).
     $clave = noche|galaxia|aurora|oceano|atardecer|fuego|bosque|eclipse; $uid hace únicos los id de cada copia --}}
@php
    $u = $uid ?? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $r = \App\Support\Perfil::azar(crc32($clave));
    // Pino sencillo (un triángulo)
    $pino = fn (float $x, float $base, float $alto) => 'M'.round($x - $alto * .26, 1).' '.$base.'L'.$x.' '.round($base - $alto, 1).'L'.round($x + $alto * .26, 1).' '.$base.'Z';
    // Línea de ola que se repite cada 100 px (se mueve sin que se note el corte)
    $linea = function (float $y, float $a) {
        $d = 'M0 '.$y;
        for ($x = 0; $x < 1200; $x += 100) {
            $d .= ' Q'.($x + 25).' '.($y - $a).' '.($x + 50).' '.$y.' T'.($x + 100).' '.$y;
        }

        return $d;
    };
    // Gota de fuego (base en y = 0)
    $gota = fn (float $w, float $h) => 'M0 0 C'.(-$w).' 0 '.(-$w * .95).' '.(-$h * .45).' 0 '.(-$h).' C'.($w * .95).' '.(-$h * .45).' '.$w.' 0 0 0 Z';
@endphp
<svg class="escena es-{{ $clave }}" viewBox="0 0 600 200" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
@switch($clave)
@case('galaxia')
    <defs>
        <radialGradient id="g-cielo-{{ $u }}" cx=".5" cy=".5" r=".75"><stop offset="0" stop-color="#1c1036"/><stop offset=".45" stop-color="#0a0616"/><stop offset="1" stop-color="#020106"/></radialGradient>
        <radialGradient id="g-nucleo-{{ $u }}"><stop offset="0" stop-color="#fff" stop-opacity=".95"/><stop offset=".12" stop-color="#ffe6fb" stop-opacity=".8"/><stop offset=".4" stop-color="#b48cff" stop-opacity=".28"/><stop offset="1" stop-color="#6a3cff" stop-opacity="0"/></radialGradient>
        <radialGradient id="g-planeta-{{ $u }}" cx=".32" cy=".28" r=".8"><stop offset="0" stop-color="#ffe2cc"/><stop offset=".45" stop-color="#d56a86"/><stop offset="1" stop-color="#22091f"/></radialGradient>
        <filter id="g-suave-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="26"/></filter>
    </defs>
    <rect width="600" height="200" fill="url(#g-cielo-{{ $u }})"/>
    <g filter="url(#g-suave-{{ $u }})" opacity=".35">
        <ellipse cx="170" cy="60" rx="120" ry="40" fill="#6b2fd9"/>
        <ellipse cx="460" cy="150" rx="140" ry="40" fill="#c2187e"/>
    </g>
    <g class="es-estrellas">
        @for ($i = 0; $i < 40; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 200) }}" r="{{ $r(.3, 1) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    {{-- Disco inclinado: gira en su plano, así se ve en 3D --}}
    <g transform="translate(320 100) rotate(-14) scale(1 .34)">
        <circle r="150" fill="url(#g-nucleo-{{ $u }})"/>
        <g class="es-gira medio">
            @for ($i = 0; $i < 70; $i++)
                @php $a = $r(0, 6.283); $d = $r(40, 150); @endphp
                <circle cx="{{ round(cos($a) * $d, 1) }}" cy="{{ round(sin($a) * $d, 1) }}" r="{{ $r(.6, 1.6) }}" fill="#cfd8ff" opacity="{{ $r(.2, .55) }}"/>
            @endfor
        </g>
        <g class="es-gira">
            @foreach ([0, 3.1416] as $giro)
                @for ($t = .3; $t < 9.4; $t += .11)
                    @php
                        $rad = 10 + $t * 13;
                        $a = $t + $giro + $r(-.18, .18);
                        $j = $r(-6, 6);
                        $col = $r() > .7 ? '#ffd9f4' : ($r() > .5 ? '#bcd0ff' : '#fff');
                    @endphp
                    <circle cx="{{ round(cos($a) * ($rad + $j), 1) }}" cy="{{ round(sin($a) * ($rad + $j), 1) }}" r="{{ round(max(.6, 2.6 - $t * .2) * $r(.6, 1.2), 2) }}" fill="{{ $col }}" opacity="{{ round(max(.25, 1 - $t / 11), 2) }}"/>
                @endfor
            @endforeach
        </g>
        <circle r="9" fill="#fff"/>
    </g>
    {{-- Planeta con anillo (la mitad de atrás del anillo va detrás) --}}
    <g transform="rotate(-18 92 152)"><g class="es-planeta">
        <path d="M58 152 A34 8 0 0 1 126 152" fill="none" stroke="#ffd7bd" stroke-opacity=".45" stroke-width="2.4"/>
        <circle cx="92" cy="152" r="16" fill="url(#g-planeta-{{ $u }})"/>
        <path d="M58 152 A34 8 0 0 0 126 152" fill="none" stroke="#ffe3cf" stroke-opacity=".85" stroke-width="2.4"/>
    </g></g>
    @break

@case('aurora')
    <defs>
        <linearGradient id="a-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#02050c"/><stop offset=".6" stop-color="#051826"/><stop offset="1" stop-color="#0a2d3d"/></linearGradient>
        <linearGradient id="a-v-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3dffb0" stop-opacity="0"/><stop offset=".6" stop-color="#3dffb0" stop-opacity=".55"/><stop offset="1" stop-color="#2ad8ff" stop-opacity="0"/></linearGradient>
        <linearGradient id="a-m-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b28cff" stop-opacity="0"/><stop offset=".6" stop-color="#b28cff" stop-opacity=".38"/><stop offset="1" stop-color="#ff7ad9" stop-opacity="0"/></linearGradient>
        <filter id="a-suave-{{ $u }}" x="-20%" y="-50%" width="140%" height="200%"><feGaussianBlur stdDeviation="5"/></filter>
    </defs>
    <rect width="600" height="200" fill="url(#a-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 24; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 110) }}" r="{{ $r(.3, .9) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <g filter="url(#a-suave-{{ $u }})">
        <g class="es-cortina" style="--t:12s"><path d="M-40 34 C100 8 230 70 340 40 S530 14 640 44 L640 70 C520 44 430 92 330 66 S110 50 -40 74 Z" fill="url(#a-m-{{ $u }})"/></g>
        <g class="es-cortina" style="--t:9s;--d:-3s"><path d="M-40 66 C90 40 220 104 330 70 S520 46 640 78 L640 112 C520 84 420 136 320 106 S100 92 -40 118 Z" fill="url(#a-v-{{ $u }})"/></g>
    </g>
    <path d="M0 166 C140 152 260 162 380 156 S540 150 600 158 V200 H0Z" fill="#0b2531"/>
    <path d="M0 166 C140 152 260 162 380 156 S540 150 600 158" fill="none" stroke="#bff3ff" stroke-opacity=".18"/>
    <path fill="#020a0e" d="{{ $pino(478, 160, 22) }}{{ $pino(494, 159, 30) }}{{ $pino(512, 159, 18) }}{{ $pino(96, 164, 20) }}{{ $pino(110, 163, 14) }}"/>
    @break

@case('oceano')
    <defs>
        <linearGradient id="o-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#030918"/><stop offset="1" stop-color="#123a68"/></linearGradient>
        <linearGradient id="o-mar-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0b2f57"/><stop offset="1" stop-color="#020914"/></linearGradient>
        <radialGradient id="o-luna-{{ $u }}" cx=".36" cy=".32" r=".75"><stop offset="0" stop-color="#ffffff"/><stop offset=".55" stop-color="#e2e6f0"/><stop offset="1" stop-color="#8d95ab"/></radialGradient>
        <radialGradient id="o-halo-{{ $u }}"><stop offset="0" stop-color="#dfe9ff" stop-opacity=".4"/><stop offset="1" stop-color="#dfe9ff" stop-opacity="0"/></radialGradient>
        <linearGradient id="o-reflejo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3f5ff" stop-opacity=".32"/><stop offset="1" stop-color="#f3f5ff" stop-opacity="0"/></linearGradient>
    </defs>
    <rect width="600" height="122" fill="url(#o-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 20; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 95) }}" r="{{ $r(.3, .9) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle class="es-halo" cx="440" cy="54" r="60" fill="url(#o-halo-{{ $u }})"/>
    <circle cx="440" cy="54" r="17" fill="url(#o-luna-{{ $u }})"/>
    <rect y="121" width="600" height="79" fill="url(#o-mar-{{ $u }})"/>
    <path d="M0 121.5 H600" stroke="#fff" stroke-opacity=".14"/>
    <rect class="es-columna" x="432" y="123" width="16" height="72" rx="8" fill="url(#o-reflejo-{{ $u }})"/>
    <path class="es-ola" style="--t:16s" d="{{ $linea(140, 2.5) }}" fill="none" stroke="#9cc7ff" stroke-opacity=".14" stroke-width="1.2"/>
    <path class="es-ola inv" style="--t:11s" d="{{ $linea(162, 3.5) }}" fill="none" stroke="#9cc7ff" stroke-opacity=".1" stroke-width="1.4"/>
    <path class="es-ola" style="--t:8s" d="{{ $linea(184, 4.5) }}" fill="none" stroke="#9cc7ff" stroke-opacity=".07" stroke-width="1.6"/>
    @break

@case('atardecer')
    <defs>
        <linearGradient id="t-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2a1240"/><stop offset=".55" stop-color="#b4466f"/><stop offset="1" stop-color="#ffa36d"/></linearGradient>
        <radialGradient id="t-sol-{{ $u }}" cx=".42" cy=".36" r=".7"><stop offset="0" stop-color="#fffbe6"/><stop offset=".5" stop-color="#ffc98a"/><stop offset="1" stop-color="#ff7d5c"/></radialGradient>
        <radialGradient id="t-halo-{{ $u }}"><stop offset="0" stop-color="#ffc483" stop-opacity=".6"/><stop offset="1" stop-color="#ff7a5a" stop-opacity="0"/></radialGradient>
        <linearGradient id="t-mar-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7a2d57"/><stop offset="1" stop-color="#1c0a26"/></linearGradient>
        <clipPath id="t-arriba-{{ $u }}"><rect width="600" height="138"/></clipPath>
    </defs>
    <rect width="600" height="138" fill="url(#t-cielo-{{ $u }})"/>
    <circle class="es-halo" cx="300" cy="138" r="130" fill="url(#t-halo-{{ $u }})"/>
    <circle cx="300" cy="138" r="46" fill="url(#t-sol-{{ $u }})" clip-path="url(#t-arriba-{{ $u }})"/>
    <g class="es-nubes"><rect x="90" y="70" width="170" height="3" rx="1.5" fill="#ffd0c4" opacity=".35"/><rect x="380" y="92" width="130" height="2.5" rx="1.25" fill="#ffd0c4" opacity=".3"/></g>
    <rect y="138" width="600" height="62" fill="url(#t-mar-{{ $u }})"/>
    <g class="es-reflejo">
        @foreach ([[146, 70], [154, 54], [162, 40], [171, 28], [181, 18], [191, 10]] as $n => [$y, $w])<rect x="{{ 300 - $w / 2 }}" y="{{ $y }}" width="{{ $w }}" height="2" rx="1" fill="#ffd9a3" style="--d:{{ $n * .3 }}s"/>@endforeach
    </g>
    <g class="es-aves">
        <path class="es-ave" d="M0 0 q4 -4 8 0 q4 -4 8 0" fill="none" stroke="#3a1530" stroke-width="1.4" stroke-linecap="round"/>
        <path class="es-ave" style="--d:.2s" d="M20 7 q3 -3 6 0 q3 -3 6 0" fill="none" stroke="#3a1530" stroke-width="1.2" stroke-linecap="round"/>
    </g>
    @break

@case('fuego')
    <defs>
        <radialGradient id="f-cielo-{{ $u }}" cx=".5" cy="1" r=".9"><stop offset="0" stop-color="#43100a"/><stop offset=".5" stop-color="#140403"/><stop offset="1" stop-color="#050101"/></radialGradient>
        <radialGradient id="f-brillo-{{ $u }}"><stop offset="0" stop-color="#ff7a2a" stop-opacity=".55"/><stop offset="1" stop-color="#ff3d00" stop-opacity="0"/></radialGradient>
        <linearGradient id="f-1-{{ $u }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#ff5a14"/><stop offset="1" stop-color="#c81e0a"/></linearGradient>
        <linearGradient id="f-2-{{ $u }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#ffd23f"/><stop offset="1" stop-color="#ff8a00"/></linearGradient>
        <linearGradient id="f-3-{{ $u }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#fffbe0"/><stop offset="1" stop-color="#ffe17a"/></linearGradient>
    </defs>
    <rect width="600" height="200" fill="url(#f-cielo-{{ $u }})"/>
    <ellipse class="es-halo" cx="300" cy="180" rx="200" ry="70" fill="url(#f-brillo-{{ $u }})"/>
    <g transform="translate(300 180)">
        <path class="es-llama" style="--t:1.5s" d="{{ $gota(34, 118) }}" fill="url(#f-1-{{ $u }})"/>
        <path class="es-llama" style="--t:1.1s;--d:-.4s" d="{{ $gota(24, 84) }}" fill="url(#f-2-{{ $u }})"/>
        <path class="es-llama" style="--t:.8s;--d:-.2s" d="{{ $gota(12, 44) }}" fill="url(#f-3-{{ $u }})"/>
    </g>
    <g fill="#1d0c07"><rect x="262" y="178" width="76" height="9" rx="4.5" transform="rotate(-9 300 182)"/><rect x="262" y="178" width="76" height="9" rx="4.5" transform="rotate(9 300 182)"/></g>
    <g class="es-brasas">
        @for ($i = 0; $i < 14; $i++)<circle cx="{{ $r(270, 330) }}" cy="{{ $r(120, 170) }}" r="{{ $r(.7, 1.8) }}" style="--d:{{ $r(-6, 0) }}s;--t:{{ $r(3.5, 6.5) }}s;--x:{{ $r(-50, 50) }}px"/>@endfor
    </g>
    @break

@case('bosque')
    <defs>
        <linearGradient id="b-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#030f0a"/><stop offset="1" stop-color="#18412f"/></linearGradient>
        <radialGradient id="b-luna-{{ $u }}" cx=".36" cy=".32" r=".75"><stop offset="0" stop-color="#fbfff4"/><stop offset=".6" stop-color="#dbe9d2"/><stop offset="1" stop-color="#8ea58a"/></radialGradient>
        <radialGradient id="b-halo-{{ $u }}"><stop offset="0" stop-color="#e6ffe9" stop-opacity=".3"/><stop offset="1" stop-color="#e6ffe9" stop-opacity="0"/></radialGradient>
    </defs>
    <rect width="600" height="200" fill="url(#b-cielo-{{ $u }})"/>
    <g class="es-estrellas tenues">
        @for ($i = 0; $i < 16; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 80) }}" r="{{ $r(.3, .8) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle class="es-halo" cx="468" cy="46" r="56" fill="url(#b-halo-{{ $u }})"/>
    <circle cx="468" cy="46" r="13" fill="url(#b-luna-{{ $u }})"/>
    <path d="M0 136 C120 118 240 132 360 122 S540 114 600 124 V200 H0Z" fill="#1a4a39"/>
    <path fill="#143d2f" d="{{ $pino(150, 130, 26) }}{{ $pino(166, 131, 18) }}{{ $pino(420, 121, 24) }}"/>
    <ellipse class="es-niebla" style="--t:30s" cx="300" cy="146" rx="300" ry="10" fill="#d8f2e4" opacity=".07"/>
    <path d="M0 158 C140 144 260 158 380 148 S540 142 600 152 V200 H0Z" fill="#0d2e23"/>
    <path fill="#0a251c" d="{{ $pino(70, 154, 40) }}{{ $pino(92, 155, 28) }}{{ $pino(330, 152, 34) }}{{ $pino(520, 147, 44) }}{{ $pino(544, 148, 30) }}"/>
    <path d="M0 182 C160 172 300 184 420 176 S560 172 600 180 V200 H0Z" fill="#04140d"/>
    <g class="es-luciernagas">
        @for ($i = 0; $i < 8; $i++)
            <g style="--d:{{ $r(-6, 0) }}s;--t:{{ $r(4, 8) }}s;--x:{{ $r(-16, 16) }}px;--y:{{ $r(-12, 12) }}px">
                <circle cx="{{ $cx = $r(40, 560) }}" cy="{{ $cy = $r(130, 185) }}" r="4" fill="#e4ff8a" opacity=".2"/>
                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="1.2" fill="#f2ffc2"/>
            </g>
        @endfor
    </g>
    @break

@case('eclipse')
    <defs>
        <radialGradient id="e-cielo-{{ $u }}" cx=".5" cy=".47" r=".7"><stop offset="0" stop-color="#17130b"/><stop offset=".35" stop-color="#07070b"/><stop offset="1" stop-color="#000"/></radialGradient>
        <radialGradient id="e-corona-{{ $u }}"><stop offset=".35" stop-color="#fff6dc" stop-opacity=".9"/><stop offset=".44" stop-color="#ffd27a" stop-opacity=".35"/><stop offset="1" stop-color="#ff9a3d" stop-opacity="0"/></radialGradient>
        <radialGradient id="e-luna-{{ $u }}" cx=".62" cy=".38" r=".7"><stop offset="0" stop-color="#14141a"/><stop offset="1" stop-color="#000"/></radialGradient>
        <filter id="e-borro-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="2"/></filter>
    </defs>
    <rect width="600" height="200" fill="url(#e-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 36; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 200) }}" r="{{ $r(.3, .9) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <g transform="translate(300 100)">
        <circle class="es-pulso" r="118" fill="url(#e-corona-{{ $u }})"/>
        <circle r="45.5" fill="none" stroke="#fffaf0" stroke-width="2.6" filter="url(#e-borro-{{ $u }})"/>
        <circle r="44" fill="url(#e-luna-{{ $u }})"/>
        <g transform="translate(35 -28)"><g class="es-diamante">
            <circle r="8" fill="#fff" opacity=".35" filter="url(#e-borro-{{ $u }})"/>
            <circle r="2.6" fill="#fff"/>
        </g></g>
    </g>
    @break

@default {{-- noche: Medianoche --}}
    <defs>
        <linearGradient id="n-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#04060f"/><stop offset=".6" stop-color="#0d1336"/><stop offset="1" stop-color="#1e2660"/></linearGradient>
        <radialGradient id="n-luna-{{ $u }}" cx=".66" cy=".34" r=".9" fx=".7" fy=".3"><stop offset="0" stop-color="#fffdf2"/><stop offset=".4" stop-color="#ebe4c9"/><stop offset=".75" stop-color="#8e8872"/><stop offset="1" stop-color="#2e2c3a"/></radialGradient>
        <radialGradient id="n-crater-{{ $u }}" cx=".4" cy=".35"><stop offset="0" stop-color="#cfc8ac"/><stop offset="1" stop-color="#e7e0c6"/></radialGradient>
        <radialGradient id="n-halo-{{ $u }}"><stop offset="0" stop-color="#d4dcff" stop-opacity=".35"/><stop offset="1" stop-color="#d4dcff" stop-opacity="0"/></radialGradient>
        <linearGradient id="n-fugaz-{{ $u }}" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/></linearGradient>
        <clipPath id="n-disco-{{ $u }}"><circle cx="460" cy="70" r="30"/></clipPath>
    </defs>
    <rect width="600" height="200" fill="url(#n-cielo-{{ $u }})"/>
    <g class="es-estrellas">
        @for ($i = 0; $i < 30; $i++)<circle cx="{{ $r(0, 600) }}" cy="{{ $r(0, 150) }}" r="{{ $r(.3, 1) }}" style="--d:{{ $r(0, 4) }}s"/>@endfor
    </g>
    <circle class="es-halo" cx="460" cy="70" r="90" fill="url(#n-halo-{{ $u }})"/>
    {{-- Luna: esfera con cráteres y la sombra de su fase --}}
    <g clip-path="url(#n-disco-{{ $u }})">
        <circle cx="460" cy="70" r="30" fill="url(#n-luna-{{ $u }})"/>
        <circle cx="470" cy="60" r="6" fill="url(#n-crater-{{ $u }})"/>
        <circle cx="452" cy="80" r="4" fill="#6f6a5a" opacity=".35"/>
        <circle cx="476" cy="80" r="2.6" fill="url(#n-crater-{{ $u }})"/>
    </g>
    <g class="es-fugaz"><line x1="0" y1="0" x2="70" y2="0" stroke="url(#n-fugaz-{{ $u }})" stroke-width="1.4" stroke-linecap="round"/></g>
    <path d="M0 158 C130 140 240 152 340 146 S520 136 600 148 V200 H0Z" fill="#141a45"/>
    <path d="M0 176 C150 162 290 176 410 168 S560 162 600 170 V200 H0Z" fill="#070a1f"/>
@endswitch
</svg>
