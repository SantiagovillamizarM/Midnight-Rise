@extends('layouts.app')

@php
    use App\Models\Routine;
    use App\Support\Gym;
    use App\Support\Zona;

    $primera = $hoyToca->first();
@endphp

@section('title', 'Gym')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
@endpush

@section('content')
    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Gym</p>
        @if ($enCurso)
            <h1>Tienes un entreno en curso</h1>
            <p class="sub">{{ $enCurso->name }} · empezaste hace {{ $enCurso->minutos() }} min.</p>
        @elseif ($primera)
            <h1>Hoy toca {{ $primera->name }}</h1>
            <p class="sub">{{ $primera->exercises->count() }} ejercicios · {{ $primera->exercises->sum('pivot.sets') }} series. A darle.</p>
        @elseif ($rutinas->isEmpty())
            <h1>Arma tu primera rutina</h1>
            <p class="sub">Crea tus rutinas una vez y después solo tocas "Empezar".</p>
        @else
            <h1>Hoy es día libre</h1>
            <p class="sub">Ninguna rutina tiene asignado este día. Puedes empezar cualquiera o un entreno libre.</p>
        @endif
    </header>

    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif

    {{-- Lo que vive solo en el celular (entreno empezado o terminado sin señal): lo muestra gym-inicio.js --}}
    <a href="/app/gym/en-vivo" class="tarjeta g-hoy g-encurso" id="g-local" hidden>
        <div class="t-cabeza">
            <span class="icono"><svg aria-hidden="true"><use href="#i-pesa"/></svg></span>
            <span class="t-titulo" id="g-local-nombre">Entreno</span>
            <span class="en-vivo">En curso</span>
        </div>
        <span class="g-boton">Continuar entreno <svg aria-hidden="true"><use href="#i-flecha"/></svg></span>
    </a>
    <p class="nota g-pendientes" id="g-pendientes" role="status" hidden></p>

    {{-- Lo principal: continuar, empezar la de hoy, o crear la primera --}}
    @if ($enCurso)
        <a href="/app/gym/en-vivo" class="tarjeta g-hoy g-encurso">
            <div class="t-cabeza">
                <span class="icono"><svg aria-hidden="true"><use href="#i-pesa"/></svg></span>
                <span class="t-titulo">{{ $enCurso->name }}</span>
                <span class="en-vivo">En curso</span>
            </div>
            <span class="g-boton">Continuar entreno <svg aria-hidden="true"><use href="#i-flecha"/></svg></span>
        </a>
    @elseif ($primera)
        <div class="tarjeta g-hoy">
            <div class="t-cabeza">
                <span class="icono"><svg aria-hidden="true"><use href="#i-pesa"/></svg></span>
                <span class="t-titulo">{{ $primera->name }}</span>
                <a href="/app/gym/rutinas/{{ $primera->id }}" class="g-editar">Editar</a>
            </div>
            <ol class="g-ejercicios">
                @foreach ($primera->exercises as $e)
                    <li><span>{{ $e->name }}</span><small>{{ $e->pivot->sets }} × {{ $e->pivot->reps }}</small></li>
                @endforeach
            </ol>
            <form method="POST" action="/app/gym/entrenos" data-empezar>
                @csrf
                <input type="hidden" name="rutina" value="{{ $primera->id }}">
                <button type="submit" class="g-boton">Empezar entreno <svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
            </form>
        </div>
    @elseif ($rutinas->isEmpty())
        <a href="/app/gym/rutinas/nueva" class="tarjeta g-hoy g-crear">
            <span class="icono"><svg aria-hidden="true"><use href="#i-sumar"/></svg></span>
            <strong>Crear rutina</strong>
            <small>Pierna, empuje, jalón… o la que quieras. Hay plantillas para empezar rápido.</small>
        </a>
    @endif

    {{-- Esta semana --}}
    <h2 class="seccion">Esta semana</h2>
    @include('app.gym._racha', ['racha' => $racha, 'enlace' => true])
    <div class="g-semana tarjeta">
        <div class="g-dias" aria-label="Días que entrenaste esta semana">
            @foreach (Routine::DIAS as $n => $dia)
                <span @class(['hecho' => in_array($n, $semana['dias']), 'hoy' => $n === $hoyDia])>
                    <small>{{ mb_substr($dia, 0, 1) }}</small>
                    <i></i>
                </span>
            @endforeach
        </div>
        <dl class="g-cifras">
            <div><dt>Entrenos</dt><dd>{{ $semana['entrenos'] }}</dd></div>
            <div><dt>Series</dt><dd>{{ $semana['series'] }}</dd></div>
            <div><dt>Volumen</dt><dd>{{ Gym::miles($semana['volumen']) }}<small> kg</small></dd></div>
        </dl>
    </div>

    {{-- Rutinas --}}
    <div class="g-titulo">
        <h2 class="seccion">Tus rutinas</h2>
        <a href="/app/gym/rutinas/nueva" class="g-link"><svg aria-hidden="true"><use href="#i-sumar"/></svg> Nueva</a>
    </div>

    @if ($rutinas->isEmpty())
        <p class="t-vacio">Aún no tienes rutinas.</p>
    @else
        <div class="g-rutinas">
            @foreach ($rutinas as $r)
                <article class="g-rutina">
                    <a href="/app/gym/rutinas/{{ $r->id }}" class="g-rutina-info">
                        <strong>{{ $r->name }}</strong>
                        <small>{{ $r->exercises->count() }} ejercicios · {{ $r->exercises->sum('pivot.sets') }} series</small>
                        <span class="g-chips">
                            @forelse ($r->days ?? [] as $d)
                                <span @class(['chip', 'hoy' => $d === $hoyDia])>{{ Routine::DIAS[$d] }}</span>
                            @empty
                                <span class="chip vacio">Sin día fijo</span>
                            @endforelse
                        </span>
                    </a>
                    @unless ($enCurso)
                        <form method="POST" action="/app/gym/entrenos" data-empezar>
                            @csrf
                            <input type="hidden" name="rutina" value="{{ $r->id }}">
                            <button type="submit" class="g-play" aria-label="Empezar {{ $r->name }}">
                                <svg aria-hidden="true"><use href="#i-play"/></svg>
                            </button>
                        </form>
                    @endunless
                </article>
            @endforeach
        </div>
    @endif

    @unless ($enCurso)
        <form method="POST" action="/app/gym/entrenos" class="g-libre" data-empezar>
            @csrf
            <button type="submit" class="boton">
                <svg aria-hidden="true"><use href="#i-rayo"/></svg>
                Entreno libre (sin rutina)
            </button>
        </form>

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

    {{-- Últimos entrenos --}}
    <div class="g-titulo">
        <h2 class="seccion">Últimos entrenos</h2>
        @if ($recientes->isNotEmpty())
            <a href="/app/gym/historial" class="g-link">Historial <svg aria-hidden="true"><use href="#i-flecha"/></svg></a>
        @endif
    </div>
    @if ($recientes->isEmpty())
        <p class="t-vacio">Cuando termines tu primer entreno aparecerá aquí.</p>
    @else
        <ul class="g-lista">
            @foreach ($recientes as $w)
                <li>
                    <a href="/app/gym/entrenos/{{ $w->id }}">
                        <span class="g-fecha">
                            <strong>{{ Zona::local($w->started_at)->translatedFormat('d') }}</strong>
                            <small>{{ Zona::local($w->started_at)->translatedFormat('M') }}</small>
                        </span>
                        <span class="g-lista-txt">
                            <strong>{{ $w->name }}</strong>
                            <small>{{ $w->minutos() }} min · {{ $w->sets->where('done', true)->where('warmup', false)->count() }} series · {{ Gym::miles($w->volumen()) }} kg</small>
                        </span>
                        <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Consejo del día (malos hábitos que la app no puede detectar sola) --}}
    @php($consejo = \App\Support\GymAlertas::consejoDelDia())
    <aside class="tarjeta g-consejo">
        <span class="icono"><svg aria-hidden="true"><use href="#i-bombillo"/></svg></span>
        <div>
            <p class="g-consejo-eti">Consejo del día</p>
            <strong>{{ $consejo['titulo'] }}</strong>
            <p>{{ $consejo['mensaje'] }}</p>
        </div>
    </aside>

    <a href="/app/gym/ejercicios" class="tarjeta g-progreso">
        <span class="icono"><svg aria-hidden="true"><use href="#i-grafica"/></svg></span>
        <span>
            <strong>Tus ejercicios y progreso</strong>
            <small>Récords, 1RM estimado y gráfica de cada ejercicio.</small>
        </span>
        <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
    </a>

    <a href="/app/gym/peso" class="tarjeta g-progreso g-peso">
        <span class="icono"><svg aria-hidden="true"><use href="#i-bascula"/></svg></span>
        <span>
            <strong>Peso corporal @if ($peso)<b>{{ Gym::kg(round($peso['tendencia'], 1)) }} kg</b>@endif</strong>
            <small>
                @if (! $peso)
                    Anótalo unas veces por semana y mira tu tendencia.
                @elseif ($ritmoPeso !== null)
                    {{ $ritmoPeso > 0.05 ? 'Subiendo' : ($ritmoPeso < -0.05 ? 'Bajando' : 'Estable') }}@if (abs($ritmoPeso) > 0.05): {{ $ritmoPeso > 0 ? '+' : '−' }}{{ Gym::kg(abs(round($ritmoPeso, 1))) }} kg por semana @endif · toca para anotar
                @else
                    Último: {{ \Illuminate\Support\Carbon::parse($peso['fecha'])->locale('es')->translatedFormat('j M') }} · toca para anotar
                @endif
            </small>
        </span>
        <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
    </a>

    <button type="button" class="tarjeta g-progreso g-peso g-discos" id="abrir-discos">
        <span class="icono"><svg aria-hidden="true"><use href="#i-disco"/></svg></span>
        <span>
            <strong>Calculadora de discos</strong>
            <small>Qué discos poner a cada lado de la barra.</small>
        </span>
        <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
    </button>
    @include('app.gym._discos')

    <script type="application/json" id="datos-gym">@json($offline)</script>
@endsection

@push('scripts')
    <script src="@v('/js/gym-inicio.js')"></script>
    <script src="@v('/js/gym-discos.js')"></script>
    <script>document.getElementById('abrir-discos').addEventListener('click', () => window.MRDiscos?.abrir());</script>
@endpush
