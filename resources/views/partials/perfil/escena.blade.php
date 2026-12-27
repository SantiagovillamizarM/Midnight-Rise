{{-- Portada animada: realista pero minimalista (pocas formas, luz y atmósfera creíbles).
     $clave = noche|galaxia|aurora|oceano|atardecer|fuego|bosque|eclipse; $uid hace únicos los id de cada copia --}}
@php
    $u = $uid ?? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $r = \App\Support\Perfil::azar(crc32($clave));
    $n1 = fn (float $v) => round($v, 1);

    // Cielo estrellado: muchas estrellas tenues y pocas brillantes (las brillantes titilan)
    $estrellas = function (int $n, float $alto, int $vivas = 12) use ($r, $n1) {
        $tonos = ['#ffffff', '#dfe8ff', '#fff1dc', '#cddbff'];
        $fijas = '';
        $titilan = '';
        for ($i = 0; $i < $n; $i++) {
            $x = $r(0, 600);
            $y = $n1($alto * pow($r(0, 1), 1.3));
            if ($i < $vivas) {
                $titilan .= '<circle cx="'.$x.'" cy="'.$y.'" r="'.$r(.7, 1.25).'" style="--d:'.$r(0, 4).'s"/>';
            } else {
                $grande = $r(0, 1) > .85;
                $fijas .= '<circle cx="'.$x.'" cy="'.$y.'" r="'.($grande ? $r(.5, .8) : $r(.22, .45)).'" fill="'.$tonos[(int) $r(0, 3.99)].'" opacity="'.($grande ? $r(.6, .9) : $r(.3, .75)).'"/>';
            }
        }

        return '<g>'.$fijas.'</g><g class="es-estrellas">'.$titilan.'</g>';
    };

    // Cresta de montaña (suma de ondas + algo de ruido), cerrada hasta abajo
    $cresta = function (float $y, float $amp, float $ruido = 1.2) use ($r, $n1) {
        [$a, $b, $c] = [$r(0, 6.28), $r(0, 6.28), $r(0, 6.28)];
        $d = 'M0 200';
        for ($x = 0; $x <= 600; $x += 6) {
            $d .= ' L'.$x.' '.$n1($y - $amp * (.55 * sin($x / 170 + $a) + .3 * sin($x / 61 + $b) + .15 * sin($x / 19 + $c)) + $r(-$ruido, $ruido));
        }

        return $d.' L600 200Z';
    };

    // Abeto con pisos de ramas caídas
    $abeto = function (float $x, float $base, float $h) use ($r, $n1) {
        $top = $base - $h;
        $n = max(3, (int) round($h / 8));
        $der = '';
        $izq = [];
        for ($i = 1; $i <= $n; $i++) {
            $f = $i / $n;
            $y = $top + $h * .9 * $f;
            $w = $h * .24 * (.22 + .78 * $f) * $r(.85, 1.12);
            $der .= ' L'.$n1($x + $w).' '.$n1($y).' L'.$n1($x + $w * .3).' '.$n1($y - $h * .035);
            $izq[] = ' L'.$n1($x - $w * .3).' '.$n1($y - $h * .035).' L'.$n1($x - $w).' '.$n1($y);
        }
        $t = max(.8, $h * .03);

        return 'M'.$n1($x).' '.$n1($top).$der.' L'.$n1($x + $t).' '.$n1($base).' L'.$n1($x - $t).' '.$n1($base).implode('', array_reverse($izq)).'Z';
    };

    // Camino de luz sobre el agua: destellos que se abren y crecen hacia el frente
    $destellos = function (float $cx, float $y0, float $y1, float $a0, float $a1, int $n, string $color) use ($r, $n1) {
        $s = '';
        for ($i = 0; $i < $n; $i++) {
            $t = pow($r(0, 1), .8);
            $y = $y0 + ($y1 - $y0) * $t;
            $ancho = $a0 + ($a1 - $a0) * $t;
            $x = $cx + $r(-1, 1) * $r(.2, 1) * $ancho;
            $w = (1.5 + 13 * $t) * $r(.4, 1.1);
            $s .= '<rect x="'.$n1($x - $w / 2).'" y="'.$n1($y).'" width="'.$n1($w).'" height="'.$n1(.5 + 1.3 * $t).'" rx=".6" fill="'.$color.'" opacity="'.$n1($r(.35, 1) * (1 - .35 * $t)).'" style="--d:'.$r(0, 3).'s"/>';
        }

        return $s;
    };

    // Lengua de fuego (base en y = 0, la punta se inclina $l)
    $lengua = fn (float $w, float $h, float $l) => 'M'.(-$w).' 0 C'.(-$w).' '.$n1(-$h * .4).' '.$n1($l * .5 - $w * .5).' '.$n1(-$h * .62).' '.$l.' '.(-$h).' C'.$n1($l * .5 + $w * .55).' '.$n1(-$h * .58).' '.$w.' '.$n1(-$h * .38).' '.$w.' 0 Q0 '.$n1($w * .55).' '.(-$w).' 0Z';

    // Ola fina que se repite cada 100 px
    $linea = function (float $y, float $a) {
        $d = 'M0 '.$y;
        for ($x = 0; $x < 1200; $x += 100) {
            $d .= ' Q'.($x + 25).' '.($y - $a).' '.($x + 50).' '.$y.' T'.($x + 100).' '.$y;
        }

        return $d;
    };

    // Textura de la superficie lunar (los "mares" oscuros)
    $textura = fn (string $id, float $frec, int $semilla) => '<filter id="'.$id.'" x="0" y="0" width="1" height="1"><feTurbulence type="fractalNoise" baseFrequency="'.$frec.'" numOctaves="4" seed="'.$semilla.'"/><feColorMatrix type="matrix" values="0 0 0 0 .38  0 0 0 0 .37  0 0 0 0 .36  2.9 0 0 0 -1.2"/><feComposite in2="SourceGraphic" operator="in"/></filter>';
@endphp
<svg class="escena es-{{ $clave }}" viewBox="0 0 600 200" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
@switch($clave)
@case('galaxia')
    <defs>
        <radialGradient id="g-cielo-{{ $u }}" cx=".55" cy=".5" r=".75"><stop offset="0" stop-color="#0d0a1c"/><stop offset=".5" stop-color="#05040c"/><stop offset="1" stop-color="#010103"/></radialGradient>
        <radialGradient id="g-disco-{{ $u }}"><stop offset="0" stop-color="#fff6e0" stop-opacity=".95"/><stop offset=".08" stop-color="#ffdca6" stop-opacity=".7"/><stop offset=".3" stop-color="#c7b8ff" stop-opacity=".22"/><stop offset=".65" stop-color="#8aa2ff" stop-opacity=".08"/><stop offset="1" stop-color="#6a7cff" stop-opacity="0"/></radialGradient>
        <radialGradient id="g-bulbo-{{ $u }}"><stop offset="0" stop-color="#fffdf5"/><stop offset=".35" stop-color="#ffe7bd" stop-opacity=".85"/><stop offset="1" stop-color="#ffc98a" stop-opacity="0"/></radialGradient>
        <radialGradient id="g-sombra-{{ $u }}" cx=".72" cy=".25" r=".95"><stop offset=".35" stop-color="#000" stop-opacity="0"/><stop offset=".8" stop-color="#000" stop-opacity=".7"/><stop offset="1" stop-color="#000" stop-opacity=".92"/></radialGradient>
        <clipPath id="g-esfera-{{ $u }}"><circle cx="92" cy="150" r="17"/></clipPath>
        <filter id="g-polvo-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="30"/></filter>
    </defs>
    <rect width="600" height="200" fill="url(#g-cielo-{{ $u }})"/>
    <g filter="url(#g-polvo-{{ $u }})" opacity=".2">
        <ellipse cx="150" cy="50" rx="130" ry="36" fill="#4b2a9a"/>
        <ellipse cx="500" cy="160" rx="140" ry="34" fill="#7a1d5c"/>
    </g>
    {!! $estrellas(130, 200, 16) !!}
    {{-- Galaxia espiral inclinada: núcleo cálido, brazos azulados con polvo oscuro; gira en su plano (3D) --}}
    <g transform="translate(330 98) rotate(-18) scale(1 .36)">
        <circle r="175" fill="url(#g-disco-{{ $u }})"/>
        <g class="es-gira">
            @foreach ([0, 3.1416] as $giro)
                @for ($t = .4, $k = 0; $t < 9.6; $t += .09, $k++)
                    @php
                        $rad = 12 + $t * 14;
                        $a = $t + $giro + $r(-.2, .2);
                        $j = $r(-7, 7) * (1 + $t / 6);
                        $rosa = $r(0, 1) > .93;
                    @endphp
                    <circle cx="{{ $n1(cos($a) * ($rad + $j)) }}" cy="{{ $n1(sin($a) * ($rad + $j)) }}" r="{{ $rosa ? $r(1, 1.8) : round(max(.5, 2.1 - $t * .16) * $r(.5, 1.1), 2) }}" fill="{{ $rosa ? '#ff9bd2' : ($r(0, 1) > .5 ? '#d6e0ff' : '#fff') }}" opacity="{{ round(max(.2, .95 - $t / 11), 2) }}"/>
                    @if ($k % 3 === 0 && $t < 6.5)
                        <circle cx="{{ $n1(cos($a - .12) * ($rad - 4)) }}" cy="{{ $n1(sin($a - .12) * ($rad - 4)) }}" r="{{ $r(3, 5.5) }}" fill="#07040e" opacity="{{ $r(.1, .22) }}"/>
                    @endif
                @endfor
            @endforeach
        </g>
        <circle r="34" fill="url(#g-bulbo-{{ $u }})"/>
    </g>
    {{-- Gigante gaseoso con bandas, sombra y anillo --}}
    <g transform="rotate(-16 92 150)"><g class="es-planeta">
        <ellipse cx="92" cy="150" rx="38" ry="8" fill="none" stroke="#e8d3b4" stroke-opacity=".35" stroke-width="3"/>
        <g clip-path="url(#g-esfera-{{ $u }})">
            <rect x="70" y="130" width="44" height="40" fill="#d9b48c"/>
            <rect x="70" y="139" width="44" height="4" fill="#b98a66"/>
            <rect x="70" y="147" width="44" height="2.5" fill="#efd3ae"/>
            <rect x="70" y="153" width="44" height="5" fill="#a9785a"/>
            <rect x="70" y="161" width="44" height="3" fill="#c99e78"/>
            <circle cx="92" cy="150" r="17" fill="url(#g-sombra-{{ $u }})"/>
        </g>
        <path d="M54 150 A38 8 0 0 0 130 150" fill="none" stroke="#f3e2c8" stroke-opacity=".85" stroke-width="3"/>
        <path d="M58.5 150 A33.5 6.6 0 0 0 125.5 150" fill="none" stroke="#c9b08e" stroke-opacity=".6" stroke-width="1.2"/>
    </g></g>
    @break

@case('aurora')
    <defs>
        <linearGradient id="a-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#01030a"/><stop offset=".6" stop-color="#03111d"/><stop offset="1" stop-color="#07303a"/></linearGradient>
        <linearGradient id="a-rayo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff4f9a" stop-opacity="0"/><stop offset=".35" stop-color="#a86cff" stop-opacity=".22"/><stop offset=".72" stop-color="#3dffa8" stop-opacity=".6"/><stop offset=".94" stop-color="#c4ffe6" stop-opacity=".95"/><stop offset="1" stop-color="#3dffa8" stop-opacity="0"/></linearGradient>
        <linearGradient id="a-lago-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#03141a" stop-opacity=".35"/><stop offset="1" stop-color="#010507" stop-opacity=".9"/></linearGradient>
        <filter id="a-suave-{{ $u }}" x="-10%" y="-30%" width="120%" height="160%"><feGaussianBlur stdDeviation="1.3"/></filter>
        <clipPath id="a-agua-{{ $u }}"><rect y="158" width="600" height="42"/></clipPath>
    </defs>
    <g id="a-arriba-{{ $u }}">
        <rect width="600" height="158" fill="url(#a-cielo-{{ $u }})"/>
        {!! $estrellas(90, 140, 10) !!}
        {{-- Cortinas de aurora: rayos verticales a lo largo de una curva --}}
        <g filter="url(#a-suave-{{ $u }})">
            @foreach ([[78, 18, .011, 0, 62, '13s', '0s'], [104, 14, .015, 2.2, 48, '9s', '-4s']] as [$yb, $amp, $fr, $fase, $alto, $t, $d])
                <g class="es-cortina" style="--t:{{ $t }};--d:{{ $d }}" fill="url(#a-rayo-{{ $u }})">
                    @for ($x = -40; $x < 640; $x += 3)
                        @php $y = $yb + $amp * sin($x * $fr + $fase) + $amp * .4 * sin($x * $fr * 2.7 + $fase * 1.3); $h = $alto * $r(.6, 1.15); @endphp
                        <rect x="{{ $n1($x) }}" y="{{ $n1($y - $h) }}" width="2.6" height="{{ $n1($h) }}" opacity="{{ $r(.25, .9) }}"/>
                    @endfor
                </g>
            @endforeach
        </g>
    </g>
    <path d="{{ $cresta(148, 9, .6) }}" fill="#041319"/>
    {{-- Lago que refleja el cielo --}}
    <rect y="158" width="600" height="42" fill="#020a0e"/>
    <g clip-path="url(#a-agua-{{ $u }})" opacity=".32"><use href="#a-arriba-{{ $u }}" transform="matrix(1 0 0 -1 0 316)"/></g>
    <rect y="158" width="600" height="42" fill="url(#a-lago-{{ $u }})"/>
    <path d="M40 168H200M260 176H470M90 188H330M420 192H590" stroke="#bff6ff" stroke-opacity=".08"/>
    <path fill="#010709" d="M0 159.5 V157.5 H600 V159.5Z @for ($x = 6; $x < 600; $x += $r(9, 22)){{ $abeto($x, 159, $r(8, 22) * ($x < 170 || $x > 430 ? 1.3 : .8)) }}@endfor"/>
    @break

@case('oceano')
    <defs>
        <linearGradient id="o-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#01040c"/><stop offset=".7" stop-color="#0a1d3a"/><stop offset="1" stop-color="#22436a"/></linearGradient>
        <linearGradient id="o-mar-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#14365a"/><stop offset=".25" stop-color="#0a2140"/><stop offset="1" stop-color="#020812"/></linearGradient>
        <linearGradient id="o-bruma-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#9fb8dc" stop-opacity="0"/><stop offset="1" stop-color="#9fb8dc" stop-opacity=".16"/></linearGradient>
        <radialGradient id="o-luna-{{ $u }}" cx=".42" cy=".4" r=".62"><stop offset="0" stop-color="#fbfbf7"/><stop offset=".75" stop-color="#e3e4e0"/><stop offset="1" stop-color="#b5b8bd"/></radialGradient>
        <radialGradient id="o-halo-{{ $u }}"><stop offset="0" stop-color="#dfe9ff" stop-opacity=".32"/><stop offset=".3" stop-color="#dfe9ff" stop-opacity=".1"/><stop offset="1" stop-color="#dfe9ff" stop-opacity="0"/></radialGradient>
        {!! $textura('o-tex-'.$u, .11, 4) !!}
    </defs>
    <rect width="600" height="122" fill="url(#o-cielo-{{ $u }})"/>
    {!! $estrellas(80, 104, 10) !!}
    <circle class="es-halo" cx="440" cy="46" r="90" fill="url(#o-halo-{{ $u }})"/>
    <circle cx="440" cy="46" r="13" fill="url(#o-luna-{{ $u }})"/>
    <circle cx="440" cy="46" r="13" fill="#000" filter="url(#o-tex-{{ $u }})" opacity=".55"/>
    <rect y="98" width="600" height="24" fill="url(#o-bruma-{{ $u }})"/>
    <rect y="121" width="600" height="79" fill="url(#o-mar-{{ $u }})"/>
    <g class="es-reflejo">{!! $destellos(440, 122, 200, 3, 55, 80, '#eef3ff') !!}</g>
    <path class="es-ola" style="--t:20s" d="{{ $linea(130, 1) }}" fill="none" stroke="#a9c8f0" stroke-opacity=".1"/>
    <path class="es-ola inv" style="--t:15s" d="{{ $linea(143, 1.8) }}" fill="none" stroke="#a9c8f0" stroke-opacity=".09" stroke-width="1.1"/>
    <path class="es-ola" style="--t:11s" d="{{ $linea(162, 2.8) }}" fill="none" stroke="#a9c8f0" stroke-opacity=".07" stroke-width="1.3"/>
    <path class="es-ola inv" style="--t:8s" d="{{ $linea(186, 4) }}" fill="none" stroke="#a9c8f0" stroke-opacity=".05" stroke-width="1.6"/>
    @break

@case('atardecer')
    <defs>
        <linearGradient id="t-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1a1d48"/><stop offset=".35" stop-color="#553878"/><stop offset=".62" stop-color="#c6577a"/><stop offset=".84" stop-color="#ff8f5c"/><stop offset="1" stop-color="#ffcf8a"/></linearGradient>
        <radialGradient id="t-sol-{{ $u }}" cx=".5" cy=".45" r=".55"><stop offset="0" stop-color="#fffef6"/><stop offset=".6" stop-color="#ffeab0"/><stop offset="1" stop-color="#ffb46a"/></radialGradient>
        <radialGradient id="t-halo-{{ $u }}"><stop offset="0" stop-color="#fff0c2" stop-opacity=".75"/><stop offset=".2" stop-color="#ffc583" stop-opacity=".35"/><stop offset="1" stop-color="#ff8a5c" stop-opacity="0"/></radialGradient>
        <linearGradient id="t-nube-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5b2f63"/><stop offset=".55" stop-color="#9c4a6e"/><stop offset="1" stop-color="#ffb27c"/></linearGradient>
        <linearGradient id="t-mar-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#a24c62"/><stop offset=".3" stop-color="#4a1e3c"/><stop offset="1" stop-color="#120716"/></linearGradient>
        <clipPath id="t-arriba-{{ $u }}"><rect width="600" height="139"/></clipPath>
    </defs>
    <rect width="600" height="139" fill="url(#t-cielo-{{ $u }})"/>
    <ellipse class="es-halo" cx="300" cy="136" rx="240" ry="130" fill="url(#t-halo-{{ $u }})"/>
    <ellipse cx="300" cy="137" rx="24" ry="21.5" fill="url(#t-sol-{{ $u }})" clip-path="url(#t-arriba-{{ $u }})"/>
    <g class="es-nubes">
        <path d="M70 84 C120 78 210 77 290 82 C230 86 130 88 70 84Z" fill="url(#t-nube-{{ $u }})" opacity=".85"/>
        <path d="M360 104 C410 99 480 99 540 103 C490 107 410 108 360 104Z" fill="url(#t-nube-{{ $u }})" opacity=".75"/>
        <path d="M180 112 C210 110 250 110 280 112 C250 114 210 114 180 112Z" fill="url(#t-nube-{{ $u }})" opacity=".6"/>
    </g>
    <path d="M440 139 C470 133 500 130 530 131 C560 132 585 135 600 134 V139Z" fill="#3b1c40" opacity=".9"/>
    <rect y="139" width="600" height="61" fill="url(#t-mar-{{ $u }})"/>
    <g class="es-reflejo">{!! $destellos(300, 140, 200, 10, 85, 90, '#ffdca6') !!}</g>
    <g class="es-aves">
        <path class="es-ave" d="M0 0 q4 -4 8 0 q4 -4 8 0" fill="none" stroke="#2c1230" stroke-width="1.3" stroke-linecap="round"/>
        <path class="es-ave" style="--d:.2s" d="M20 7 q3 -3 6 0 q3 -3 6 0" fill="none" stroke="#2c1230" stroke-width="1.1" stroke-linecap="round"/>
    </g>
    @break

@case('fuego')
    <defs>
        <linearGradient id="f-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#030204"/><stop offset=".7" stop-color="#0d0606"/><stop offset="1" stop-color="#1a0a06"/></linearGradient>
        <radialGradient id="f-luz-{{ $u }}" cx=".5" cy=".85" r=".6"><stop offset="0" stop-color="#ff8a35" stop-opacity=".5"/><stop offset=".4" stop-color="#ff5a1a" stop-opacity=".16"/><stop offset="1" stop-color="#ff3d00" stop-opacity="0"/></radialGradient>
        <radialGradient id="f-suelo-{{ $u }}" cx=".5" cy=".2" r=".6"><stop offset="0" stop-color="#4a200e"/><stop offset=".5" stop-color="#1c0c07"/><stop offset="1" stop-color="#080404"/></radialGradient>
        <linearGradient id="f-roja-{{ $u }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#ff6a1c"/><stop offset=".6" stop-color="#e2380e"/><stop offset="1" stop-color="#9e1c08" stop-opacity=".7"/></linearGradient>
        <linearGradient id="f-naranja-{{ $u }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#ffd24a"/><stop offset="1" stop-color="#ff8a12"/></linearGradient>
        <linearGradient id="f-blanca-{{ $u }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#fffdf0"/><stop offset="1" stop-color="#ffe58a"/></linearGradient>
        <linearGradient id="f-lena-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2a140c"/><stop offset="1" stop-color="#6b2e12"/></linearGradient>
        <radialGradient id="f-piedra-{{ $u }}" cx=".5" cy=".1" r=".9"><stop offset="0" stop-color="#8a4a2a"/><stop offset=".6" stop-color="#2c1a14"/><stop offset="1" stop-color="#120a08"/></radialGradient>
    </defs>
    <rect width="600" height="200" fill="url(#f-cielo-{{ $u }})"/>
    {!! $estrellas(40, 90, 6) !!}
    <path d="{{ $cresta(152, 8, .8) }}" fill="#0a0505"/>
    <path d="M0 168 C150 162 450 162 600 168 V200 H0Z" fill="url(#f-suelo-{{ $u }})"/>
    <rect class="es-calor" width="600" height="200" fill="url(#f-luz-{{ $u }})"/>
    {{-- Leña en tipi --}}
    <g fill="url(#f-lena-{{ $u }})">
        <rect x="296" y="140" width="7" height="46" rx="3" transform="rotate(-38 300 184)"/>
        <rect x="296" y="140" width="7" height="46" rx="3" transform="rotate(38 300 184)"/>
        <rect x="296" y="146" width="6" height="40" rx="3" transform="rotate(-14 300 184)"/>
        <rect x="296" y="146" width="6" height="40" rx="3" transform="rotate(16 300 184)"/>
    </g>
    {{-- Llamas: lenguas de fuera hacia dentro --}}
    <g transform="translate(300 182)">
        @foreach ([[-24, 8, 44, -12, '1s', '-.4s'], [24, 8, 40, 12, '.95s', '-.1s'], [-14, 12, 70, -8, '1.3s', '-.2s'], [14, 11, 62, 9, '1.15s', '-.7s'], [0, 17, 96, 3, '1.5s', '0s']] as [$dx, $w, $h, $l, $t, $d])
            <g transform="translate({{ $dx }} 0)"><path class="es-llama" style="--t:{{ $t }};--d:{{ $d }}" d="{{ $lengua($w, $h, $l) }}" fill="url(#f-roja-{{ $u }})"/></g>
        @endforeach
        @foreach ([[-7, 10, 52, -5, '1.05s', '-.3s'], [8, 9, 46, 6, '.9s', '-.6s'], [0, 12, 64, 2, '1.2s', '-.1s']] as [$dx, $w, $h, $l, $t, $d])
            <g transform="translate({{ $dx }} 0)"><path class="es-llama" style="--t:{{ $t }};--d:{{ $d }}" d="{{ $lengua($w, $h, $l) }}" fill="url(#f-naranja-{{ $u }})"/></g>
        @endforeach
        <path class="es-llama" style="--t:.8s;--d:-.2s" d="{{ $lengua(7, 30, 1) }}" fill="url(#f-blanca-{{ $u }})"/>
    </g>
    {{-- Piedras alrededor --}}
    @foreach ([[248, 187, 11, 6], [268, 191, 10, 5.5], [290, 193, 10, 5], [312, 193, 10, 5], [333, 191, 10, 5.5], [352, 187, 11, 6]] as [$x, $y, $rx, $ry])
        <ellipse cx="{{ $x }}" cy="{{ $y }}" rx="{{ $rx }}" ry="{{ $ry }}" fill="url(#f-piedra-{{ $u }})"/>
    @endforeach
    <g class="es-brasas">
        @for ($i = 0; $i < 18; $i++)<circle cx="{{ $r(280, 320) }}" cy="{{ $r(110, 165) }}" r="{{ $r(.5, 1.4) }}" style="--d:{{ $r(-6, 0) }}s;--t:{{ $r(3.5, 6.5) }}s;--x:{{ $r(-45, 45) }}px"/>@endfor
    </g>
    @break

@case('bosque')
    <defs>
        <linearGradient id="b-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#020807"/><stop offset=".65" stop-color="#0b2a22"/><stop offset="1" stop-color="#2a5a4a"/></linearGradient>
        <radialGradient id="b-luna-{{ $u }}" cx=".42" cy=".4" r=".62"><stop offset="0" stop-color="#fbfff6"/><stop offset=".75" stop-color="#e2ecdc"/><stop offset="1" stop-color="#aebda8"/></radialGradient>
        <radialGradient id="b-halo-{{ $u }}"><stop offset="0" stop-color="#e6ffe9" stop-opacity=".28"/><stop offset=".3" stop-color="#e6ffe9" stop-opacity=".08"/><stop offset="1" stop-color="#e6ffe9" stop-opacity="0"/></radialGradient>
        <linearGradient id="b-niebla-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#cfeee0" stop-opacity="0"/><stop offset=".5" stop-color="#cfeee0" stop-opacity=".13"/><stop offset="1" stop-color="#cfeee0" stop-opacity="0"/></linearGradient>
        {!! $textura('b-tex-'.$u, .13, 9) !!}
    </defs>
    <rect width="600" height="200" fill="url(#b-cielo-{{ $u }})"/>
    {!! $estrellas(50, 80, 8) !!}
    <circle class="es-halo" cx="470" cy="40" r="80" fill="url(#b-halo-{{ $u }})"/>
    <circle cx="470" cy="40" r="11" fill="url(#b-luna-{{ $u }})"/>
    <circle cx="470" cy="40" r="11" fill="#000" filter="url(#b-tex-{{ $u }})" opacity=".5"/>
    {{-- Capas de bosque: más claras y pequeñas al fondo (perspectiva atmosférica), con niebla entre ellas --}}
    @foreach ([[128, 8, 10, 8, 18, '#2b5d4d'], [142, 10, 9, 16, 28, '#1b4538'], [158, 15, 13, 24, 40, '#0f2e25']] as $n => [$base, $paso0, $paso, $h0, $h1, $color])
        <path fill="{{ $color }}" d="M0 200 V{{ $base + 2 }} H600 V200Z @for ($x = $r(0, $paso0); $x < 606; $x += $r($paso0, $paso + $paso0)){{ $abeto($x, $n1($base + 1 + (5 - $n) * 2.2 * sin($x / (70 + $n * 30) + $n * 2)), $r($h0, $h1) * (.75 + .35 * abs(sin($x / 47 + $n)))) }}@endfor"/>
        <rect class="es-niebla{{ $n % 2 ? ' inv' : '' }}" style="--t:{{ 26 + $n * 8 }}s" x="-60" y="{{ $base - 8 }}" width="720" height="22" fill="url(#b-niebla-{{ $u }})"/>
    @endforeach
    <path fill="#04140f" d="M0 200 V185 H600 V200Z @foreach ([[30, 64], [58, 48], [92, 72], [510, 70], [540, 52], [575, 78]] as [$x, $h]){{ $abeto($x, 186, $h) }}@endforeach"/>
    <g class="es-luciernagas">
        @for ($i = 0; $i < 9; $i++)
            <g style="--d:{{ $r(-6, 0) }}s;--t:{{ $r(4, 8) }}s;--x:{{ $r(-16, 16) }}px;--y:{{ $r(-12, 12) }}px">
                <circle cx="{{ $cx = $r(40, 560) }}" cy="{{ $cy = $r(150, 190) }}" r="4" fill="#e4ff8a" opacity=".18"/>
                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="1.1" fill="#f2ffc2"/>
            </g>
        @endfor
    </g>
    @break

@case('eclipse')
    <defs>
        <linearGradient id="e-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#010209"/><stop offset=".55" stop-color="#07102a"/><stop offset=".82" stop-color="#1d2346"/><stop offset=".94" stop-color="#6b4250"/><stop offset="1" stop-color="#c07646"/></linearGradient>
        <radialGradient id="e-corona-{{ $u }}"><stop offset=".22" stop-color="#ffffff" stop-opacity=".9"/><stop offset=".3" stop-color="#f4f1ff" stop-opacity=".35"/><stop offset=".55" stop-color="#cfd6ff" stop-opacity=".1"/><stop offset="1" stop-color="#cfd6ff" stop-opacity="0"/></radialGradient>
        <radialGradient id="e-luna-{{ $u }}" cx=".6" cy=".4" r=".7"><stop offset="0" stop-color="#0c0d14"/><stop offset="1" stop-color="#010103"/></radialGradient>
        <filter id="e-borro-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="3"/></filter>
        <filter id="e-fino-{{ $u }}" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="1.2"/></filter>
    </defs>
    <rect width="600" height="200" fill="url(#e-cielo-{{ $u }})"/>
    {!! $estrellas(45, 150, 8) !!}
    <g transform="translate(300 84)">
        <circle class="es-pulso" r="140" fill="url(#e-corona-{{ $u }})"/>
        {{-- Serpentinas de la corona solar --}}
        <g filter="url(#e-borro-{{ $u }})" fill="#f2f0ff">
            @for ($i = 0; $i < 22; $i++)
                @php $a = $i / 22 * 6.283 + $r(-.12, .12); $l = $r(45, 105) * (abs(cos($a)) * .6 + .5); $w = $r(.05, .12); @endphp
                <path d="M{{ $n1(cos($a - $w) * 28) }} {{ $n1(sin($a - $w) * 28) }} Q{{ $n1(cos($a) * $l * .7) }} {{ $n1(sin($a) * $l * .7) }} {{ $n1(cos($a) * $l) }} {{ $n1(sin($a) * $l) }} Q{{ $n1(cos($a) * $l * .7) }} {{ $n1(sin($a) * $l * .7) }} {{ $n1(cos($a + $w) * 28) }} {{ $n1(sin($a + $w) * 28) }}Z" opacity="{{ $r(.18, .4) }}"/>
            @endfor
        </g>
        <circle r="31.2" fill="none" stroke="#fffaf2" stroke-width="2.4" filter="url(#e-fino-{{ $u }})"/>
        <g fill="#ff5f86" filter="url(#e-fino-{{ $u }})">
            <ellipse cx="-26" cy="-17" rx="3" ry="1.6" transform="rotate(-33 -26 -17)"/>
            <ellipse cx="22" cy="22" rx="2.4" ry="1.3" transform="rotate(45 22 22)"/>
        </g>
        <circle r="30" fill="url(#e-luna-{{ $u }})"/>
        <g transform="translate(24 -19)"><g class="es-diamante">
            <circle r="9" fill="#fff" opacity=".35" filter="url(#e-borro-{{ $u }})"/>
            <path d="M-12 0H12M0 -8V8" stroke="#fff" stroke-opacity=".7" stroke-width=".6"/>
            <circle r="2.4" fill="#fff"/>
        </g></g>
    </g>
    <path d="{{ $cresta(188, 4, .5) }}" fill="#04040a"/>
    @break

@default {{-- noche: Medianoche --}}
    <defs>
        <linearGradient id="n-cielo-{{ $u }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#02030a"/><stop offset=".55" stop-color="#080d28"/><stop offset=".85" stop-color="#151d4a"/><stop offset="1" stop-color="#2b3266"/></linearGradient>
        <radialGradient id="n-luna-{{ $u }}" cx=".42" cy=".4" r=".62"><stop offset="0" stop-color="#fdfbf3"/><stop offset=".72" stop-color="#e8e4d6"/><stop offset="1" stop-color="#b3ad9e"/></radialGradient>
        <radialGradient id="n-fase-{{ $u }}" cx=".8" cy=".22" r="1.1"><stop offset=".5" stop-color="#050716" stop-opacity="0"/><stop offset=".82" stop-color="#050716" stop-opacity=".55"/><stop offset="1" stop-color="#050716" stop-opacity=".85"/></radialGradient>
        <radialGradient id="n-halo-{{ $u }}"><stop offset="0" stop-color="#d4dcff" stop-opacity=".34"/><stop offset=".25" stop-color="#d4dcff" stop-opacity=".1"/><stop offset="1" stop-color="#d4dcff" stop-opacity="0"/></radialGradient>
        <linearGradient id="n-fugaz-{{ $u }}" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/></linearGradient>
        {!! $textura('n-tex-'.$u, .075, 7) !!}
    </defs>
    <rect width="600" height="200" fill="url(#n-cielo-{{ $u }})"/>
    {!! $estrellas(120, 150, 14) !!}
    <circle class="es-halo" cx="465" cy="62" r="120" fill="url(#n-halo-{{ $u }})"/>
    {{-- Luna: esfera con sus mares (textura de ruido), un cráter brillante y algo de sombra --}}
    <circle cx="465" cy="62" r="23" fill="url(#n-luna-{{ $u }})"/>
    <circle cx="465" cy="62" r="23" fill="#000" filter="url(#n-tex-{{ $u }})" opacity=".5"/>
    <circle cx="458" cy="74" r="1.6" fill="#fff" opacity=".7"/>
    <circle cx="465" cy="62" r="23" fill="url(#n-fase-{{ $u }})"/>
    <g class="es-fugaz"><line x1="0" y1="0" x2="70" y2="0" stroke="url(#n-fugaz-{{ $u }})" stroke-width="1.2" stroke-linecap="round"/></g>
    {{-- Cordilleras: la lejana más clara por la atmósfera --}}
    <path d="{{ $cresta(138, 20, 1) }}" fill="#121842"/>
    <path d="{{ $cresta(158, 14, 1) }}" fill="#0a0e2c"/>
    <path d="{{ $cresta(180, 8, .8) }}" fill="#04061a"/>
@endswitch
</svg>
