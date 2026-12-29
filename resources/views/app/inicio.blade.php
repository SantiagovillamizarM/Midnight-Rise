@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Inicio;
    use App\Support\Zona;

    $nombre = \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') ?: auth()->user()->name;
    $ahora = Zona::ahora();
    $pendientes = collect([$agenda['atrasados'], $agenda['con_hora'], $agenda['sin_hora'], $agenda['proximos'], $agenda['sin_fecha']])->flatten(1)
        ->where('tipo', 'recordatorio')->where('hecho', false)->count() + $agenda['sin_fecha_mas'];
    $vacia = $agenda['proximos']->isEmpty() && $agenda['atrasados']->isEmpty() && $agenda['con_hora']->isEmpty() && $agenda['sin_hora']->isEmpty() && $agenda['sin_fecha']->isEmpty();
    // Barras: cada valor de 0 a 1 según el más alto
    $barras = fn ($valores) => collect($valores)->map(fn ($v) => round($v / max(1, max($valores ?: [1])), 3));
@endphp

@section('title', 'Inicio')

@push('styles')
    <link rel="stylesheet" href="@v('/css/inicio.css')">
@endpush

@section('content')
    {{-- ================= Saludo: un paisaje que cambia con la hora (la fase y el astro los pone inicio.js) ================= --}}
    <section class="in-paisaje" id="in-paisaje" data-fase="noche">
        <div class="in-escena" aria-hidden="true">
            <i class="in-cielo madrugada"></i><i class="in-cielo amanecer"></i><i class="in-cielo dia"></i><i class="in-cielo atardecer"></i><i class="in-cielo noche"></i>
            <svg class="in-estrellas" viewBox="0 0 1200 300" preserveAspectRatio="xMaxYMax slice"><circle cx="533" cy="99" r="1.5" opacity="0.37"/><circle cx="963" cy="71" r="0.7" opacity="0.94"/><circle cx="241" cy="103" r="1" opacity="0.91"/><circle cx="789" cy="147" r="0.7" opacity="0.72"/><circle cx="36" cy="63" r="1" opacity="0.53"/><circle cx="807" cy="48" r="0.7" opacity="0.44"/><circle cx="921" cy="40" r="0.8" opacity="0.35"/><circle cx="20" cy="61" r="0.8" opacity="0.97"/><circle cx="349" cy="50" r="1" opacity="0.55"/><circle cx="417" cy="146" r="0.8" opacity="0.47"/><circle cx="413" cy="106" r="1" opacity="0.36"/><circle cx="859" cy="50" r="0.8" opacity="0.52"/><circle cx="689" cy="85" r="1.5" opacity="0.73"/><circle cx="702" cy="24" r="1" opacity="0.58"/><circle cx="636" cy="131" r="1" opacity="0.47"/><circle cx="977" cy="53" r="0.7" opacity="0.52"/><circle cx="56" cy="99" r="1" opacity="0.36"/><circle cx="867" cy="101" r="1" opacity="0.73"/><circle cx="28" cy="123" r="0.7" opacity="0.81"/><circle cx="412" cy="38" r="0.8" opacity="0.95"/><circle cx="956" cy="96" r="1.5" opacity="0.58"/><circle cx="1084" cy="72" r="1" opacity="0.42"/><circle cx="762" cy="83" r="0.7" opacity="0.63"/><circle cx="196" cy="61" r="1" opacity="0.68"/><circle cx="752" cy="45" r="1" opacity="0.53"/><circle cx="1126" cy="31" r="1" opacity="0.80"/><circle cx="637" cy="53" r="0.7" opacity="0.76"/><circle cx="643" cy="131" r="0.8" opacity="0.82"/><circle cx="175" cy="161" r="1.5" opacity="0.95"/><circle cx="75" cy="68" r="1.5" opacity="0.57"/><circle cx="522" cy="124" r="1" opacity="0.44"/><circle cx="77" cy="134" r="1" opacity="0.89"/><circle cx="277" cy="152" r="0.8" opacity="0.76"/><circle cx="857" cy="35" r="0.8" opacity="0.63"/><circle cx="315" cy="23" r="1" opacity="0.54"/><circle cx="938" cy="51" r="1.5" opacity="0.64"/><circle cx="1009" cy="89" r="1" opacity="0.53"/><circle cx="972" cy="111" r="0.8" opacity="0.42"/><circle cx="1099" cy="53" r="1" opacity="0.91"/><circle cx="378" cy="30" r="1" opacity="0.53"/><circle cx="1132" cy="136" r="1" opacity="0.39"/><circle cx="738" cy="158" r="0.7" opacity="0.84"/><circle cx="754" cy="151" r="1" opacity="0.89"/><circle cx="552" cy="83" r="1" opacity="0.77"/><circle cx="33" cy="129" r="1.5" opacity="0.85"/><circle cx="677" cy="78" r="1" opacity="0.54"/><circle cx="1034" cy="99" r="1" opacity="0.53"/><circle cx="717" cy="112" r="1" opacity="0.95"/><circle cx="363" cy="123" r="1" opacity="0.97"/><circle cx="1071" cy="44" r="1.5" opacity="0.99"/><circle cx="416" cy="100" r="1" opacity="0.53"/><circle cx="171" cy="114" r="0.8" opacity="0.75"/><circle cx="1067" cy="115" r="1" opacity="0.76"/><circle cx="564" cy="15" r="0.8" opacity="0.45"/><circle cx="913" cy="54" r="0.8" opacity="0.84"/><circle cx="379" cy="18" r="1" opacity="0.99"/><circle cx="349" cy="21" r="0.8" opacity="0.42"/><circle cx="381" cy="131" r="0.8" opacity="0.71"/><circle cx="860" cy="127" r="1" opacity="0.60"/><circle cx="157" cy="159" r="0.8" opacity="0.50"/><circle cx="775" cy="8" r="1" opacity="0.61"/><circle cx="580" cy="112" r="0.7" opacity="0.80"/><circle cx="1130" cy="103" r="0.7" opacity="0.71"/><circle cx="627" cy="32" r="1" opacity="0.70"/><circle cx="705" cy="156" r="1" opacity="0.97"/><circle cx="274" cy="115" r="1" opacity="0.88"/><circle cx="1112" cy="102" r="1" opacity="0.44"/><circle cx="793" cy="152" r="1" opacity="0.97"/><circle cx="282" cy="163" r="0.7" opacity="0.58"/><circle cx="11" cy="105" r="0.7" opacity="0.56"/></svg>
            <i class="in-astro"></i>
            <svg class="in-montes" viewBox="0 0 1200 300" preserveAspectRatio="xMaxYMax slice">
                <path class="lejos" d="M0 300L0 205L6 203L11 202L14 201L19 201L23 198L26 197L30 198L36 197L43 194L48 191L52 189L56 185L62 181L67 179L77 177L83 176L89 175L97 173L107 174L119 174L125 175L133 175L138 176L145 179L148 178L152 178L157 178L163 176L169 175L175 176L182 174L190 172L195 172L200 171L208 170L216 170L223 170L233 168L240 169L247 168L255 168L260 168L264 169L268 169L272 171L278 171L284 173L290 173L295 175L302 175L313 176L321 177L325 180L329 183L335 185L340 187L349 186L357 188L361 188L369 189L376 190L381 191L392 193L400 196L406 193L411 191L418 190L425 189L429 190L434 189L439 188L446 186L449 183L453 180L457 178L463 177L471 175L475 171L480 169L483 165L496 162L504 160L511 158L517 156L530 154L542 151L551 150L558 146L565 145L576 144L583 142L589 140L595 140L600 138L604 140L610 140L614 142L618 145L624 146L629 146L636 149L646 153L651 155L657 157L664 159L668 160L675 162L681 163L688 164L692 166L696 166L700 168L703 167L708 167L711 167L713 166L717 167L722 167L726 166L730 167L732 170L736 171L740 172L743 171L748 171L753 172L756 173L760 176L765 175L771 172L776 168L778 164L785 158L794 154L800 152L807 148L815 147L825 145L831 144L836 144L844 141L848 139L852 136L856 133L860 132L866 132L873 132L881 133L885 133L891 130L896 129L901 126L904 125L907 123L910 120L912 116L917 113L920 110L925 109L930 108L937 108L943 109L948 110L952 113L957 112L961 112L963 112L966 114L972 116L976 120L979 122L983 123L989 124L994 125L997 125L1001 126L1006 129L1014 130L1018 135L1023 137L1027 138L1033 139L1039 142L1042 143L1046 145L1050 147L1052 148L1055 148L1058 151L1062 153L1067 156L1070 158L1074 156L1076 153L1081 153L1086 151L1091 151L1094 151L1098 151L1102 151L1106 149L1109 148L1111 148L1113 145L1116 141L1118 138L1122 135L1125 132L1131 132L1135 130L1138 130L1142 128L1146 129L1150 131L1157 131L1163 131L1168 130L1171 128L1174 129L1177 129L1183 129L1189 130L1196 131L1200 132L1200 300Z"/>
                <path class="medio" d="M0 300L0 232L11 230L20 229L29 227L38 225L43 226L51 227L57 227L65 225L70 224L78 222L84 222L90 222L99 220L106 220L112 220L118 219L125 218L130 216L136 215L144 215L155 213L164 213L173 212L186 212L192 212L199 212L206 211L218 210L222 212L227 213L232 214L240 214L244 215L248 215L257 215L262 214L266 215L273 217L277 218L282 219L288 221L297 224L302 226L309 230L318 232L324 232L329 234L335 235L341 236L348 237L355 236L364 235L372 236L382 238L393 239L403 242L410 241L419 240L423 239L430 239L442 237L451 236L460 237L470 236L475 233L480 232L483 230L488 230L493 231L499 231L509 230L516 229L521 229L525 228L532 227L537 224L545 221L550 220L553 216L558 214L564 212L570 210L579 211L590 210L597 208L605 208L614 207L625 206L636 205L646 203L655 199L665 196L673 194L681 193L689 193L700 192L704 191L710 189L716 189L720 189L724 189L727 190L733 191L739 191L748 192L755 192L762 194L768 196L775 196L782 196L787 196L795 195L799 198L803 199L806 202L809 204L815 205L822 207L826 209L830 212L835 212L839 214L842 215L846 214L849 216L854 218L857 219L860 222L864 221L867 218L873 218L878 218L884 214L889 211L893 209L900 206L906 204L914 203L919 202L926 202L930 202L935 201L939 202L942 202L945 201L949 198L954 198L961 197L966 194L969 191L973 189L977 185L981 183L986 182L991 182L996 181L1001 180L1008 180L1015 178L1020 176L1023 178L1026 180L1030 180L1032 181L1035 184L1040 186L1046 186L1051 188L1057 188L1064 189L1068 190L1072 190L1076 190L1081 190L1086 190L1090 191L1099 192L1106 192L1113 194L1117 196L1122 198L1128 201L1133 204L1137 207L1144 209L1150 210L1160 211L1166 212L1177 212L1185 211L1191 211L1200 212L1200 300Z"/>
                <path class="cerca" d="M0 300L0 258L8 257L18 257L26 256L36 256L41 257L45 257L52 258L59 257L72 258L87 258L98 259L106 260L117 260L127 261L142 260L152 259L162 257L175 256L186 255L196 255L203 254L211 254L223 254L235 252L241 252L247 253L254 253L261 253L270 253L278 252L287 251L300 250L317 251L327 251L337 252L348 253L357 253L368 253L383 252L398 251L407 251L422 251L432 253L438 254L456 254L468 255L484 255L495 255L503 257L515 259L528 260L537 261L547 263L556 263L563 264L568 264L572 264L578 264L582 264L588 264L594 264L602 264L611 266L620 266L627 266L632 266L639 267L650 267L662 267L676 266L687 265L695 266L707 265L717 265L725 264L734 263L747 260L759 258L768 257L778 256L783 255L792 255L796 254L801 255L807 254L815 254L820 253L826 251L839 249L849 247L859 246L870 244L876 242L882 241L891 241L900 240L911 240L926 240L936 241L949 241L960 240L973 239L986 239L995 238L1002 238L1009 238L1018 239L1029 239L1039 240L1047 240L1054 241L1062 242L1071 243L1078 244L1086 245L1095 247L1105 247L1117 248L1125 248L1138 249L1144 251L1151 253L1159 253L1164 253L1173 254L1184 254L1191 255L1200 256L1200 300Z"/>
            </svg>
        </div>
        <header class="in-saludo">
            <p class="in-fecha"><span id="hoy-fecha">Hoy</span><button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver la bienvenida de Nox"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>
            <h1 id="hoy-saludo" data-nombre="{{ $nombre }}">Hola, {{ $nombre }}</h1>
            <p class="in-sigue" id="in-sigue" aria-live="polite">&nbsp;</p>
        </header>
    </section>
    {{-- Va aquí para que ni el saludo ni el cielo parpadeen. La hora sale de la zona elegida, no del servidor --}}
    <script>
        window.MRPaisaje = () => {
            const a = MRZona.ahora(), h = a.getHours() + a.getMinutes() / 60, p = document.getElementById('in-paisaje'), t = document.getElementById('hoy-saludo');
            p.dataset.fase = h < 5 ? 'madrugada' : h < 8 ? 'amanecer' : h < 17 ? 'dia' : h < 19 ? 'atardecer' : 'noche';
            // El sol va de 5:30 a 18:30 y la luna el resto: sale por la izquierda de las montañas, sube y se esconde
            const sol = h >= 5.5 && h < 18.5, av = sol ? (h - 5.5) / 13 : ((h - 18.5 + 24) % 24) / 11;
            p.classList.toggle('sol', sol);
            p.style.setProperty('--av', av.toFixed(3));
            p.style.setProperty('--alto', Math.sin(Math.PI * av).toFixed(3));
            t.textContent = `${h >= 5 && h < 12 ? 'Buenos días' : h >= 12 && h < 19 ? 'Buenas tardes' : 'Buenas noches'}, ${t.dataset.nombre}`;
            document.getElementById('hoy-fecha').textContent = a.toLocaleDateString('es', { weekday: 'long', day: 'numeric', month: 'long' });
        };
        MRPaisaje();
    </script>

    <div class="in-rejilla">
        <div class="in-col">
        {{-- ================= Tu día ================= --}}
        <section class="tarjeta in-agenda" id="in-agenda" data-fecha="{{ $ahora->toDateString() }}">
            <header class="in-cab">
                <h2>Tu día</h2>
                <p class="in-cuenta"><span><b id="in-pendientes">{{ $pendientes }}</b> por hacer</span><span><b id="in-hechos">{{ $hechosHoy }}</b> <span>{{ $hechosHoy === 1 ? 'hecho' : 'hechos' }}</span> hoy</span></p>
            </header>

            <form class="in-nuevo" id="in-nuevo" novalidate>
                <input type="text" name="title" maxlength="255" placeholder="Agregar un recordatorio para hoy" aria-label="Recordatorio para hoy" autocomplete="off" enterkeyhint="done">
                <button type="submit" aria-label="Agregar"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
            </form>
            <p class="in-error" id="in-error" role="alert" hidden data-desplegable></p>

            @if ($agenda['atrasados']->isNotEmpty())
                <h3 class="in-sub atrasado">Atrasado</h3>
                <ul class="in-filas">
                    @foreach ($agenda['atrasados']->take(4) as $f) @include('app.inicio._fila', ['f' => $f, 'atrasada' => true]) @endforeach
                </ul>
                @if ($agenda['atrasados']->count() > 4)<a class="in-mas" href="/app/recordatorios">Ver los otros {{ $agenda['atrasados']->count() - 4 }}</a>@endif
            @endif

            @if ($agenda['con_hora']->isNotEmpty())
                <h3 class="in-sub">Con hora</h3>
                <ul class="in-filas horas" id="in-horas">
                    @foreach ($agenda['con_hora'] as $f) @include('app.inicio._fila', ['f' => $f, 'conHora' => true]) @endforeach
                </ul>
            @endif

            <div id="in-dia-caja" data-desplegable @if ($agenda['sin_hora']->isEmpty()) hidden @endif>
                <h3 class="in-sub">En el día</h3>
                <ul class="in-filas" id="in-sin-hora">
                    @foreach ($agenda['sin_hora'] as $f) @include('app.inicio._fila', ['f' => $f]) @endforeach
                </ul>
            </div>

            @if ($agenda['proximos']->isNotEmpty())
                <h3 class="in-sub">Próximos días</h3>
                <ul class="in-filas">
                    @foreach ($agenda['proximos'] as $f) @include('app.inicio._fila', ['f' => $f]) @endforeach
                </ul>
            @endif

            @if ($agenda['sin_fecha']->isNotEmpty())
                <h3 class="in-sub">Sin fecha</h3>
                <ul class="in-filas">
                    @foreach ($agenda['sin_fecha'] as $f) @include('app.inicio._fila', ['f' => $f]) @endforeach
                </ul>
                @if ($agenda['sin_fecha_mas'])<a class="in-mas" href="/app/recordatorios">Ver los otros {{ $agenda['sin_fecha_mas'] }}</a>@endif
            @endif

            @if ($vacia)
                <p class="in-libre" id="in-libre" data-desplegable>Tu día está libre. Escribe arriba lo primero que quieras hacer, o planea la semana en el calendario.</p>
            @endif

            <footer class="in-pie"><a href="/app/recordatorios">Recordatorios</a><a href="/app/calendario">Calendario</a></footer>
            <template id="in-fila-nueva">@include('app.inicio._fila', ['f' => ['tipo' => 'recordatorio', 'id' => 0, 'titulo' => '', 'detalle' => '', 'hora' => null, 'fin' => null, 'color' => Inicio::LILA, 'icono' => 'check', 'url' => '/app/recordatorios', 'hecho' => false, 'repite' => false]])</template>
        </section>

        <a href="/app/musica" class="tarjeta in-mini" data-in="enfoque" style="--c: {{ Inicio::LILA }}">
            <span class="in-cab"><span class="in-h"><svg aria-hidden="true"><use href="#i-nota"/></svg>Música y enfoque</span><svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg></span>
            @if (array_sum(array_column($enfoque['semana'], 'minutos')))
                <span class="in-grande">{{ $enfoque['hoy']['minutos'] }} min</span>
                <span class="in-nota">De enfoque hoy{{ $enfoque['racha'] > 1 ? ' · '.$enfoque['racha'].' días seguidos' : '' }}</span>
                <span class="in-barras" aria-hidden="true">@foreach ($barras(array_column($enfoque['semana'], 'minutos')) as $b)<i style="--h: {{ $b }}; --n: {{ $loop->index }}"></i>@endforeach</span>
            @else
                <span class="in-grande">Concéntrate con música</span>
                <span class="in-nota">Pon una lista y empieza un bloque de enfoque.</span>
            @endif
        </a>
        </div>

        <div class="in-col">
        {{-- ================= Gym ================= --}}
        <section class="tarjeta in-gym">
            <header class="in-cab"><h2><svg aria-hidden="true"><use href="#i-pesa"/></svg>Gym</h2>
                @if ($gym['racha']['actual'])<span class="in-dato"><svg aria-hidden="true"><use href="#i-llama"/></svg>{{ $gym['racha']['actual'] }} {{ $gym['racha']['actual'] === 1 ? 'semana' : 'semanas' }}</span>@endif
            </header>
            @if ($gym['en_curso'])
                <p class="in-grande">{{ $gym['en_curso']->name ?: 'Entreno' }}</p>
                <p class="in-nota">En curso desde {{ ($e = Zona::local($gym['en_curso']->started_at))->isSameDay($ahora) ? 'las '.\App\Models\Event::hora12($e->format('H:i')) : 'el '.$e->locale('es')->translatedFormat('l j') }}</p>
                @php([$ir, $txt] = ['/app/gym/en-vivo', 'Continuar entreno'])
            @elseif (! $gym['perfil'])
                <p class="in-grande">Conoce a tu entrenador</p>
                <p class="in-nota">Nox te hace unas preguntas y ajusta el gym a ti.</p>
                @php([$ir, $txt] = ['/app/gym/perfil', 'Empezar'])
            @elseif ($gym['racha']['entrenoHoy'])
                <p class="in-grande">Ya entrenaste hoy</p>
                <p class="in-nota">{{ $gym['racha']['cumplida'] ? 'Cumpliste tu meta de la semana.' : 'Te '.($gym['racha']['faltan'] === 1 ? 'falta 1 día' : 'faltan '.$gym['racha']['faltan'].' días').' para la meta de la semana.' }}</p>
                @php([$ir, $txt] = ['/app/gym', 'Ver el gym'])
            @elseif ($gym['rutina'])
                <p class="in-grande">Hoy toca {{ $gym['rutina']->name }}</p>
                <p class="in-nota">{{ $gym['rutina']->exercises->count() }} {{ $gym['rutina']->exercises->count() === 1 ? 'ejercicio' : 'ejercicios' }} · {{ $gym['rutina']->exercises->sum('pivot.sets') }} series{{ $gym['rutina']->hora ? ' · '.$gym['rutina']->horaTexto() : '' }}</p>
                @php([$ir, $txt] = ['/app/gym', 'Ir a entrenar'])
            @elseif ($gym['rutinas'])
                <p class="in-grande">Hoy descansas</p>
                <p class="in-nota">Ninguna rutina tiene este día.</p>
                @php([$ir, $txt] = ['/app/gym', 'Ver el gym'])
            @else
                <p class="in-grande">Arma tu primera rutina</p>
                <p class="in-nota">Hay plantillas para empezar rápido.</p>
                @php([$ir, $txt] = ['/app/gym/rutinas/nueva', 'Crear rutina'])
            @endif
            <ol class="in-semana" aria-label="Días entrenados esta semana: {{ count($gym['dias']) }}">
                @foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $i => $l)
                    <li @class(['si' => in_array($i + 1, $gym['dias'], true), 'hoy' => $gym['hoy'] === $i + 1]) aria-hidden="true">{{ $l }}</li>
                @endforeach
            </ol>
            <a href="{{ $ir }}" class="in-boton">{{ $txt }}<svg aria-hidden="true"><use href="#i-flecha"/></svg></a>
        </section>

        {{-- ================= Comida y agua ================= --}}
        <section class="tarjeta in-comida" id="in-comida" data-fecha="{{ $comida['fecha'] }}" data-vasos="{{ $comida['agua'] }}" data-meta="{{ $comida['meta']['agua'] }}">
            <header class="in-cab"><h2><svg aria-hidden="true"><use href="#i-hoja"/></svg>Alimentación</h2><a href="/app/alimentacion" class="in-ir" aria-label="Abrir Alimentación"><svg aria-hidden="true"><use href="#i-flecha"/></svg></a></header>
            @if ($comida['lista'] || $comida['totales']['kcal'])
                <p class="in-grande">{{ Gym::miles($comida['totales']['kcal']) }} <small>de {{ Gym::miles($comida['meta']['kcal']) }} kcal</small></p>
                <div class="in-barra"><i style="--p: {{ round(min(1, $comida['totales']['kcal'] / max(1, $comida['meta']['kcal'])), 3) }}"></i></div>
                <p class="in-nota">Proteína: {{ (int) round($comida['totales']['proteina']) }} de {{ $comida['meta']['proteina'] }} g</p>
            @else
                <p class="in-grande">Calcula tu meta</p>
                <p class="in-nota"><a href="/app/alimentacion">Dinos tu objetivo</a> y te decimos cuánto comer al día.</p>
            @endif
            <div class="in-agua">
                <span class="in-agua-txt"><svg aria-hidden="true"><use href="#i-gota"/></svg><span><b id="in-vasos">{{ $comida['agua'] }}</b> de {{ $comida['meta']['agua'] }} vasos</span></span>
                <button type="button" data-vaso="-1" aria-label="Quitar un vaso" @disabled(! $comida['agua'])><svg aria-hidden="true"><use href="#i-menos"/></svg></button>
                <button type="button" data-vaso="1" aria-label="Agregar un vaso"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
                <div class="in-barra agua"><i id="in-agua-barra" style="--p: {{ round(min(1, $comida['agua'] / max(1, $comida['meta']['agua'])), 3) }}"></i></div>
            </div>
        </section>

        <a href="/app/dinero" class="tarjeta in-mini" data-in="dinero" style="--c: {{ Inicio::DORADO }}">
            <span class="in-cab"><span class="in-h"><svg aria-hidden="true"><use href="#i-moneda"/></svg>Dinero</span><svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg></span>
            @if ($dinero['usa'])
                <span class="in-grande">{{ $dinero['mes'] }}</span>
                <span class="in-nota">Gastado este mes · hoy {{ $dinero['hoy'] }}</span>
                <span class="in-barras" aria-hidden="true">@foreach ($barras($dinero['dias']) as $b)<i style="--h: {{ $b }}; --n: {{ $loop->index }}"></i>@endforeach</span>
            @else
                <span class="in-grande">Anota tu primer gasto</span>
                <span class="in-nota">Y mira en qué se va tu plata.</span>
            @endif
            @if ($dinero['proximo'])<span class="in-pronto">{{ $dinero['proximo']['nombre'] }}, {{ $dinero['proximo']['cuando'] }}: {{ $dinero['proximo']['monto'] }}</span>@endif
        </a>

        <a href="/app/deporte" class="tarjeta in-mini" data-in="deporte" style="--c: {{ Inicio::NARANJA }}">
            <span class="in-cab"><span class="in-h"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Deporte</span><svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg></span>
            @if ($deporte['usa'])
                <span class="in-grande">{{ $deporte['semana']['sesiones'] }} {{ $deporte['semana']['sesiones'] === 1 ? 'sesión' : 'sesiones' }}</span>
                <span class="in-nota">Esta semana{{ $deporte['semana']['segundos'] ? ' · '.\App\Support\Deportes::duracion($deporte['semana']['segundos']) : '' }}{{ $deporte['semana']['metros'] ? ' · '.\App\Support\Deportes::distancia($deporte['semana']['metros']) : '' }}</span>
                <span class="in-barras" aria-hidden="true">@foreach ($barras(array_column($deporte['semanas'], 'segundos')) as $b)<i style="--h: {{ $b }}; --n: {{ $loop->index }}"></i>@endforeach</span>
            @else
                <span class="in-grande">Registra tu primera sesión</span>
                <span class="in-nota">Correr, fútbol, bici o lo que practiques.</span>
            @endif
            @if ($deporte['proxima'])<span class="in-pronto">Sigue: {{ $deporte['proxima'] }}</span>@endif
        </a>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="@v('/js/inicio.js')"></script>
@endpush
