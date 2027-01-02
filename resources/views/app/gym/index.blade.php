@extends('layouts.app')

@php
    use App\Models\Routine;
    use App\Support\Gym;

    $primera = $hoyToca->first();
    $r = $racha;

    // Órbita: avance de la semana (días entrenados / meta) y los 7 días alrededor
    $avance = $r['meta'] ? min(1, $r['semana'] / $r['meta']) : 0;
    $nodos = collect(Routine::DIAS)->map(function ($nombre, $n) use ($semana, $hoyDia) {
        $centro = -90 + ($n - 1) * 360 / 7;
        $punto = fn ($grados, $radio) => round(cos(deg2rad($grados)) * $radio, 2).' '.round(sin(deg2rad($grados)) * $radio, 2);
        $tx = cos(deg2rad($centro)) * 176;
        $ty = sin(deg2rad($centro)) * 176;

        return [
            'letra' => mb_substr($nombre, 0, 1),
            'nombre' => $nombre,
            'arco' => 'M '.$punto($centro - 22, 152).' A 152 152 0 0 1 '.$punto($centro + 22, 152),
            'tx' => round($tx, 2), 'ty' => round($ty, 2),
            'hecho' => in_array($n, $semana['dias']),
            'hoy' => $n === $hoyDia,
            'i' => $n - 1,
        ];
    });

    // Anillo de actividad: un rayo por día de las últimas 8 semanas
    $maxSeries = max(1, $actividad->max('series'));
    $nRayos = $actividad->count();
    $rayos = $actividad->values()->map(function ($d, $i) use ($nRayos, $maxSeries) {
        $ang = deg2rad(-90 + $i * 360 / $nRayos);
        $largo = $d['series'] ? 16 + 66 * $d['series'] / $maxSeries : 5;

        return [
            'x1' => round(cos($ang) * 64, 2), 'y1' => round(sin($ang) * 64, 2),
            'x2' => round(cos($ang) * (64 + $largo), 2), 'y2' => round(sin($ang) * (64 + $largo), 2),
            'si' => $d['series'] > 0,
            'op' => round(.35 + .65 * ($i + 1) / $nRayos, 2),
            'titulo' => $d['fecha']->translatedFormat('D j M').': '.($d['series'] ? $d['series'].' series' : 'descanso'),
        ];
    });
    $entrenosOcho = $porRutina->sum();
    $maxVol = max(1, $semanas->max('volumen'));

    // Curva del peso (tendencia de las últimas semanas)
    $curva = null;
    if ($pesoSerie->count() >= 2) {
        $min = $pesoSerie->min(); $max = $pesoSerie->max(); $rango = max(.4, $max - $min);
        $pts = $pesoSerie->values()->map(fn ($v, $i) => [
            round($i * 200 / ($pesoSerie->count() - 1), 1),
            round(52 - ($v - $min) / $rango * 44, 1),
        ]);
        $linea = $pts->map(fn ($p) => "{$p[0]},{$p[1]}")->implode(' ');
        $curva = ['linea' => $linea, 'area' => "0,60 {$linea} 200,60"];
    }
@endphp

@section('title', 'Gym')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
<div class="g-inicio">
    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif
    @if (session('perfil'))
        <aside class="g-bienvenida" role="status">
            <span class="icono"><svg aria-hidden="true"><use href="#i-check"/></svg></span>
            <div>
                <strong>{{ session('perfilNuevo') ? '¡Listo! La app ya te conoce' : 'Perfil actualizado' }}</strong>
                <ul>
                    @foreach (session('perfil') as $ajuste)
                        <li>{{ $ajuste }}</li>
                    @endforeach
                </ul>
            </div>
        </aside>
    @endif

    {{-- ================= Portada: lo de hoy + la órbita de la semana ================= --}}
    <section class="g-portada">
        <div class="g-portada-txt">
            <p class="eyebrow"><span class="pulso"></span>Gym<span class="g-dia-hoy"> · {{ \App\Support\Zona::ahora()->translatedFormat('l j \d\e F') }}</span><button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver el tutorial"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>

            {{-- Lo que vive solo en el celular (entreno empezado sin señal): lo muestra gym-inicio.js --}}
            <a href="/app/gym/en-vivo" class="g-hoy g-encurso" id="g-local" hidden>
                <span class="en-vivo">En curso</span>
                <h1 id="g-local-nombre">Entreno</h1>
                <span class="g-boton">Continuar entreno <svg aria-hidden="true"><use href="#i-flecha"/></svg></span>
            </a>
            <p class="nota g-pendientes" id="g-pendientes" role="status" hidden></p>

            @if ($enCurso)
                <div class="g-hoy">
                    <span class="en-vivo">En curso</span>
                    <h1>Tienes un entreno en curso</h1>
                    <p class="sub">{{ $enCurso->name }} · empezaste hace {{ $enCurso->minutos() }} min.</p>
                    <a href="/app/gym/en-vivo" class="g-boton">Continuar entreno <svg aria-hidden="true"><use href="#i-flecha"/></svg></a>
                </div>
            @elseif ($primera)
                <div class="g-hoy">
                    <h1>Hoy toca <span class="g-brillo">{{ $primera->name }}</span></h1>
                    <p class="sub">{{ $primera->exercises->count() }} ejercicios · {{ $primera->exercises->sum('pivot.sets') }} series. A darle.</p>
                    @include('app.gym._musculos', ['ejercicios' => $primera->exercises, 'leyenda' => true])
                    <ol class="g-ejercicios">
                        @foreach ($primera->exercises as $e)
                            <li data-musculo="{{ $e->muscle ?: 'otro' }}"><span>{{ $e->name }}</span><small>{{ $e->pivot->sets }} × {{ $e->pivot->reps }}</small></li>
                        @endforeach
                    </ol>
                    <div class="g-portada-botones">
                        <form method="POST" action="/app/gym/entrenos" data-empezar>
                            @csrf
                            <input type="hidden" name="rutina" value="{{ $primera->id }}">
                            <button type="submit" class="g-boton">Empezar entreno <svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
                        </form>
                        <a href="/app/gym/rutinas/{{ $primera->id }}" class="boton g-editar-rutina" aria-label="Editar {{ $primera->name }}" title="Editar rutina"><svg aria-hidden="true"><use href="#i-lapiz"/></svg></a>
                    </div>
                </div>
            @elseif ($rutinas->isEmpty())
                <div class="g-hoy">
                    <h1>Arma tu primera rutina</h1>
                    <p class="sub">Crea tus rutinas una vez y después solo tocas "Empezar". Hay plantillas para empezar rápido.</p>
                    <div class="g-portada-botones">
                        <a href="/app/gym/rutinas/nueva" class="g-boton"><svg aria-hidden="true"><use href="#i-sumar"/></svg> Crear rutina</a>
                        <a href="/app/gym/rutinas/pegar" class="boton g-pegar"><svg aria-hidden="true"><use href="#i-apunte"/></svg> Pegar rutina</a>
                    </div>
                </div>
            @else
                <div class="g-hoy">
                    <h1>Hoy es día libre</h1>
                    <p class="sub">Ninguna rutina tiene asignado este día. Puedes empezar cualquiera de abajo o un entreno libre.</p>
                </div>
            @endif

            @unless ($enCurso)
                <form method="POST" action="/app/gym/entrenos" class="g-libre" data-empezar>
                    @csrf
                    <button type="submit" class="g-libre-boton">
                        <svg aria-hidden="true"><use href="#i-rayo"/></svg> Entreno libre (sin rutina)
                    </button>
                </form>
            @endunless
        </div>

        {{-- Órbita: anillo = días de la meta, nodos = días de la semana --}}
        <div class="g-orbita" role="img" aria-label="Esta semana: {{ $r['semana'] }} de {{ $r['meta'] }} días entrenados. Racha de {{ $r['actual'] }} {{ $r['actual'] === 1 ? 'semana' : 'semanas' }}.">
            {{-- El anillo que gira va en su propia capa: lo mueve la GPU sin redibujar el resto --}}
            <svg class="g-orb-gira" viewBox="-200 -200 400 400" aria-hidden="true">
                <circle class="g-orb-punteada" r="194"/>
                <circle class="g-orb-luz" cx="0" cy="-194" r="3"/>
            </svg>
            <svg viewBox="-200 -200 400 400" aria-hidden="true">
                <defs>
                    <radialGradient id="g-halo" cx="0" cy="0" r="130" gradientUnits="userSpaceOnUse">
                        <stop offset=".5" stop-color="#fff" stop-opacity=".7"/>
                        <stop offset=".6" stop-color="#d6dbff" stop-opacity=".28"/>
                        <stop offset=".8" stop-color="#9aa6ff" stop-opacity=".07"/>
                        <stop offset="1" stop-color="#9aa6ff" stop-opacity="0"/>
                    </radialGradient>
                    <linearGradient id="g-arco" x1="0" y1="-136" x2="0" y2="136" gradientUnits="userSpaceOnUse">
                        <stop offset="0" stop-color="#fff"/>
                        <stop offset="1" stop-color="#9aa6ff"/>
                    </linearGradient>
                </defs>
                <g class="g-orb-cruz">
                    <line x1="-200" y1="0" x2="-74" y2="0"/><line x1="74" y1="0" x2="200" y2="0"/>
                    <line x1="0" y1="-200" x2="0" y2="-74"/><line x1="0" y1="74" x2="0" y2="200"/>
                </g>
                <circle class="g-orb-halo" r="130" fill="url(#g-halo)"/>
                <g class="g-orb-ticks">
                    @for ($i = 0; $i < 84; $i++)
                        @php($a = deg2rad(-90 + $i * 360 / 84))
                        @php($largo = $i % 12 === 0 ? 126 : 122)
                        <line @class(['largo' => $i % 12 === 0]) x1="{{ round(cos($a) * 117, 2) }}" y1="{{ round(sin($a) * 117, 2) }}"
                              x2="{{ round(cos($a) * $largo, 2) }}" y2="{{ round(sin($a) * $largo, 2) }}"/>
                    @endfor
                </g>
                <circle class="g-orb-pista" r="136"/>
                <circle class="g-orb-arco" r="136" pathLength="100" transform="rotate(-90)" style="--p: {{ round($avance * 100) }}"/>
                @foreach ($nodos as $nodo)
                    <path @class(['g-orb-dia', 'hecho' => $nodo['hecho'], 'hoy' => $nodo['hoy']]) d="{{ $nodo['arco'] }}" style="--i: {{ $nodo['i'] }}">
                        <title>{{ $nodo['nombre'] }}{{ $nodo['hecho'] ? ': entrenaste' : '' }}</title>
                    </path>
                    <text @class(['g-orb-letra', 'hecho' => $nodo['hecho'], 'hoy' => $nodo['hoy']]) x="{{ $nodo['tx'] }}" y="{{ $nodo['ty'] }}">{{ $nodo['letra'] }}</text>
                @endforeach
                <circle class="g-orb-nucleo" r="70"/>
            </svg>
            <div class="g-orb-centro">
                <strong>{{ $r['semana'] }}<small>/{{ $r['meta'] }}</small></strong>
                <span>días esta semana</span>
            </div>
        </div>
    </section>

    {{-- ================= Mosaico ================= --}}
    <div class="g-bento">
        {{-- Actividad de 8 semanas: un rayo por día --}}
        <section class="g-celda g-actividad">
            <header class="g-celda-cabeza">
                <h2>Tu actividad</h2>
                <span class="g-pastilla">8 semanas</span>
            </header>
            <div class="g-actividad-cuerpo">
                <div class="g-rayos" role="img" aria-label="{{ $entrenosOcho }} entrenos en las últimas 8 semanas">
                    <svg viewBox="-150 -150 300 300" aria-hidden="true">
                        <circle class="g-rayos-guia" r="58"/>
                        @foreach ($rayos as $i => $ry)
                            <line @class(['si' => $ry['si'], 'hoy' => $loop->last]) x1="{{ $ry['x1'] }}" y1="{{ $ry['y1'] }}" x2="{{ $ry['x2'] }}" y2="{{ $ry['y2'] }}"
                                  style="--i: {{ $i }}; --op: {{ $ry['op'] }}"><title>{{ $ry['titulo'] }}</title></line>
                        @endforeach
                    </svg>
                    <div class="g-rayos-centro"><strong>{{ $entrenosOcho }}</strong><span>entrenos</span></div>
                </div>
                @if ($porRutina->isNotEmpty())
                    <ul class="g-reparto">
                        @foreach ($porRutina->take(4) as $nombre => $n)
                            <li>
                                <span class="g-reparto-nombre">{{ $nombre }}</span>
                                <span class="g-reparto-n">{{ $n }}</span>
                                <span class="g-reparto-pct">{{ round($n / $entrenosOcho * 100) }}%</span>
                                <span class="g-reparto-barra" aria-hidden="true"><i style="--v: {{ round($n / $entrenosOcho, 3) }}"></i></span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="t-vacio">Cuando termines entrenos, aquí verás cada día de las últimas 8 semanas.</p>
                @endif
            </div>
        </section>

        {{-- Esta semana: cifras + volumen de las últimas 8 semanas --}}
        <section class="g-celda g-semana-celda">
            <header class="g-celda-cabeza">
                <h2>Esta semana</h2>
                <span class="g-pastilla">{{ $semana['entrenos'] }} {{ $semana['entrenos'] === 1 ? 'entreno' : 'entrenos' }}</span>
            </header>
            <dl class="g-cifras">
                <div><dt>Series</dt><dd>{{ $semana['series'] }}</dd></div>
                <div><dt>Volumen</dt><dd>{{ Gym::miles($semana['volumen']) }}<small> kg</small></dd></div>
            </dl>
            <div class="g-barras" role="img" aria-label="Volumen de las últimas 8 semanas">
                @foreach ($semanas as $s)
                    <span @class(['actual' => $loop->last]) style="--h: {{ round($s['volumen'] / $maxVol, 3) }}; --i: {{ $loop->index }}"
                          title="Semana del {{ $s['inicio']->translatedFormat('j M') }}: {{ Gym::miles($s['volumen']) }} kg"><i></i></span>
                @endforeach
            </div>
            <p class="g-barras-pie"><span>hace 8 sem.</span><span>volumen</span><span>esta</span></p>
        </section>

        {{-- Racha --}}
        <div class="g-celda-racha">
            @include('app.gym._racha', ['racha' => $racha, 'enlace' => true])
        </div>

        {{-- Rutinas --}}
        <section class="g-celda g-rutinas-celda">
            <header class="g-celda-cabeza">
                <h2>Tus rutinas</h2>
                <span class="g-links">
                    <a href="/app/gym/rutinas/pegar" class="g-link" data-pegar-rutina><svg aria-hidden="true"><use href="#i-apunte"/></svg> Pegar</a>
                    <a href="/app/gym/rutinas/nueva" class="g-link"><svg aria-hidden="true"><use href="#i-sumar"/></svg> Nueva</a>
                </span>
            </header>
            @if ($rutinas->isEmpty())
                <p class="t-vacio">Aún no tienes rutinas.</p>
            @else
                <ul class="g-rutinas">
                    @foreach ($rutinas as $rt)
                        @php($principal = $rt->exercises->groupBy('muscle')->map->count()->sortDesc()->keys()->first() ?: 'otro')
                        <li class="g-rutina" data-musculo="{{ $principal }}">
                            <a href="/app/gym/rutinas/{{ $rt->id }}" class="g-rutina-info">
                                <span class="g-rutina-icono" aria-hidden="true"><svg><use href="#i-pesa"/></svg></span>
                                <span class="g-rutina-txt">
                                    <strong>{{ $rt->name }}</strong>
                                    <small>{{ $rt->exercises->count() }} ejercicios · {{ $rt->exercises->sum('pivot.sets') }} series @if ($rt->hora && $rt->days)· a las {{ $rt->horaTexto() }}@endif</small>
                                    @include('app.gym._musculos', ['ejercicios' => $rt->exercises, 'leyenda' => false])
                                </span>
                                <span class="g-chips">
                                    @forelse ($rt->days ?? [] as $d)
                                        <span @class(['chip', 'hoy' => $d === $hoyDia])>{{ Routine::DIAS[$d] }}</span>
                                    @empty
                                        <span class="chip vacio">Sin día fijo</span>
                                    @endforelse
                                </span>
                            </a>
                            @unless ($enCurso)
                                <form method="POST" action="/app/gym/entrenos" data-empezar>
                                    @csrf
                                    <input type="hidden" name="rutina" value="{{ $rt->id }}">
                                    <button type="submit" class="g-play" aria-label="Empezar {{ $rt->name }}">
                                        <svg aria-hidden="true"><use href="#i-play"/></svg>
                                    </button>
                                </form>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Peso corporal con su curva --}}
        <a href="/app/gym/peso" class="g-celda g-peso-celda">
            <header class="g-celda-cabeza">
                <h2>Peso corporal</h2>
                <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
            </header>
            @if ($peso)
                <p class="g-peso-cifra"><strong>{{ Gym::kg(round($peso['tendencia'], 1)) }}</strong> kg</p>
                <p class="g-peso-ritmo">
                    @if ($ritmoPeso !== null)
                        {{ $ritmoPeso > 0.05 ? 'Subiendo' : ($ritmoPeso < -0.05 ? 'Bajando' : 'Estable') }}@if (abs($ritmoPeso) > 0.05) · {{ $ritmoPeso > 0 ? '+' : '−' }}{{ Gym::kg(abs(round($ritmoPeso, 1))) }} kg por semana @endif
                    @else
                        Último: {{ \Illuminate\Support\Carbon::parse($peso['fecha'])->locale('es')->translatedFormat('j M') }}
                    @endif
                </p>
                @if ($curva)
                    <svg class="g-curva" viewBox="0 0 200 60" preserveAspectRatio="none" aria-hidden="true">
                        <defs>
                            <linearGradient id="g-curva-area" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0" stop-color="#fff" stop-opacity=".16"/>
                                <stop offset="1" stop-color="#fff" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <polygon points="{{ $curva['area'] }}" fill="url(#g-curva-area)"/>
                        <polyline points="{{ $curva['linea'] }}" vector-effect="non-scaling-stroke"/>
                    </svg>
                @endif
            @else
                <p class="g-peso-ritmo">Anótalo unas veces por semana y mira tu tendencia.</p>
            @endif
        </a>

        {{-- Últimos entrenos --}}
        <section class="g-celda g-recientes">
            <header class="g-celda-cabeza">
                <h2>Últimos entrenos</h2>
                @if ($recientes->isNotEmpty())
                    <a href="/app/gym/historial" class="g-link">Historial <svg aria-hidden="true"><use href="#i-flecha"/></svg></a>
                @endif
            </header>
            @if ($recientes->isEmpty())
                <p class="t-vacio">Cuando termines tu primer entreno aparecerá aquí.</p>
            @else
                @php($max = $recientes->max(fn ($w) => $w->volumen()))
                <ul class="g-lista">
                    @foreach ($recientes as $w)
                        @include('app.gym._entreno', ['w' => $w, 'max' => $max, 'formatoDia' => 'M', 'ejercicios' => false, 'id' => null])
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Herramientas --}}
        <div class="g-herramientas">
            <a href="/app/gym/ejercicios" class="g-celda g-herramienta">
                <span class="icono"><svg aria-hidden="true"><use href="#i-grafica"/></svg></span>
                <strong>Ejercicios y progreso</strong>
                <small>Récords, 1RM y gráfica de cada uno.</small>
            </a>
            <a href="/app/gym/calendario" class="g-celda g-herramienta">
                <span class="icono"><svg aria-hidden="true"><use href="#i-calendario"/></svg></span>
                <strong>Calendario</strong>
                <small>Tus días entrenados, mes a mes.</small>
            </a>
            <button type="button" class="g-celda g-herramienta" id="abrir-discos">
                <span class="icono"><svg aria-hidden="true"><use href="#i-disco"/></svg></span>
                <strong>Calculadora de discos</strong>
                <small>Qué poner a cada lado de la barra.</small>
            </button>
            <a href="/app/gym/perfil" class="g-celda g-herramienta">
                <span class="icono"><svg aria-hidden="true"><use href="#i-apunte"/></svg></span>
                <strong>Tu perfil</strong>
                <small>Edad, peso, objetivo y molestias.</small>
            </a>
        </div>

        {{-- Consejo del día (malos hábitos que la app no puede detectar sola) --}}
        @php($consejo = \App\Support\GymAlertas::consejoDelDia(auth()->user()))
        <aside class="g-celda g-consejo">
            <span class="icono"><svg aria-hidden="true"><use href="#i-bombillo"/></svg></span>
            <div>
                <p class="g-consejo-eti">Consejo del día</p>
                <strong>{{ $consejo['titulo'] }}</strong>
                <p>{{ $consejo['mensaje'] }}</p>
            </div>
        </aside>
    </div>

    @unless ($enCurso)
        {{-- Al tocar "Entreno libre": recomienda organizarse con una rutina (gym-inicio.js) --}}
        <dialog id="g-libre-aviso" class="g-dialogo" aria-labelledby="g-libre-titulo">
            <span class="icono"><svg aria-hidden="true"><use href="#i-bombillo"/></svg></span>
            <h2 id="g-libre-titulo">Mejor con una rutina</h2>
            <p>
                Con una rutina sabes qué toca cada día, ves lo que hiciste la vez pasada y la app puede avisarte
                si te saltas músculos o dejas de progresar.
                @if ($rutinas->isEmpty())
                    Armarla toma un minuto y hay plantillas para empezar rápido.
                @else
                    Puedes empezar una de tus rutinas o armar una nueva.
                @endif
            </p>
            <div class="g-dialogo-botones">
                <a href="/app/gym/rutinas/nueva" class="g-boton">
                    <svg aria-hidden="true"><use href="#i-sumar"/></svg> Crear rutina
                </a>
                <button type="button" class="boton" data-libre="igual">Empezar libre igual</button>
            </div>
            <label class="g-dialogo-check"><input type="checkbox" data-libre="no-mostrar"> No volver a recomendarlo</label>
        </dialog>
    @endunless

    @include('app.gym._discos')
    <script type="application/json" id="datos-gym">@json($offline)</script>
</div>
@endsection

@push('scripts')
    <script src="@v('/js/gym-inicio.js')"></script>
    <script src="@v('/js/gym-discos.js')"></script>
    <script>document.getElementById('abrir-discos').addEventListener('click', () => window.MRDiscos?.abrir());</script>
@endpush
