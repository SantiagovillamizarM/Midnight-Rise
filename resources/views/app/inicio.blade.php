@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Inicio;
    use App\Support\Zona;

    $nombre = \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') ?: auth()->user()->name;
    $ahora = Zona::ahora();
    [$x, $y] = Inicio::enArco($ahora->hour * 60 + $ahora->minute);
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
    {{-- ================= El arco del día: de medianoche a medianoche ================= --}}
    <section class="in-dia" id="in-dia" style="--x: {{ $x }}; --y: {{ $y }}">
        <div class="in-arco" aria-hidden="true">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none">
                <defs>
                    <linearGradient id="in-cielo" x1="3" x2="97" y1="0" y2="0" gradientUnits="userSpaceOnUse">
                        <stop offset="0" stop-color="#5a63c8"/><stop offset=".19" stop-color="#8e86e6"/><stop offset=".25" stop-color="#ffb88a"/>
                        <stop offset=".34" stop-color="#ffe3b8"/><stop offset=".5" stop-color="#fff"/><stop offset=".66" stop-color="#ffe3b8"/>
                        <stop offset=".75" stop-color="#ff9a7d"/><stop offset=".81" stop-color="#a585e8"/><stop offset="1" stop-color="#5a63c8"/>
                    </linearGradient>
                </defs>
                <path class="in-pista" d="{{ $trazo = Inicio::trazo() }}"/>
                <path class="in-pasado" d="{{ $trazo }}"/>
            </svg>
            @foreach ($puntos as $p)
                @php([$px, $py] = Inicio::enArco($p['min']))
                <i class="in-punto" data-min="{{ $p['min'] }}" title="{{ $p['titulo'] }}" style="--x: {{ $px }}; --y: {{ $py }}; --c: {{ $p['color'] }}; --n: {{ $loop->index }}">{{ $p['n'] > 1 ? $p['n'] : '' }}</i>
            @endforeach
            <i class="in-astro" id="in-astro"></i>
            <span class="in-marca ini">12 a. m.</span><span class="in-marca fin">12 a. m.</span>
        </div>
        <header class="in-saludo">
            <p class="in-fecha" id="hoy-fecha">Hoy</p>
            <h1 id="hoy-saludo" data-nombre="{{ $nombre }}">Hola, {{ $nombre }}</h1>
            <p class="in-sigue" id="in-sigue" aria-live="polite">&nbsp;</p>
        </header>
    </section>
    {{-- Va aquí para que el saludo no parpadee. La hora sale de la zona elegida, no del servidor --}}
    <script>
        (() => {
            const a = MRZona.ahora(), h = a.getHours(), t = document.getElementById('hoy-saludo');
            t.textContent = `${h >= 6 && h < 12 ? 'Buenos días' : h >= 12 && h < 19 ? 'Buenas tardes' : 'Buenas noches'}, ${t.dataset.nombre}`;
            document.getElementById('hoy-fecha').textContent = a.toLocaleDateString('es', { weekday: 'long', day: 'numeric', month: 'long' });
        })();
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

        <a href="/app/musica" class="tarjeta in-mini" style="--c: {{ Inicio::LILA }}">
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

        <a href="/app/dinero" class="tarjeta in-mini" style="--c: {{ Inicio::DORADO }}">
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

        <a href="/app/deporte" class="tarjeta in-mini" style="--c: {{ Inicio::NARANJA }}">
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
