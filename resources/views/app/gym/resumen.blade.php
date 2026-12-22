@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Zona;

    $hechas = $entreno->sets->where('done', true);
    $inicio = Zona::local($entreno->started_at);
    $super = $entreno->etiquetasSuperserie();
@endphp

@section('title', $entreno->name)

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>{{ $recien ? 'Entreno terminado' : $inicio->translatedFormat('l j \d\e F · H:i') }}</p>
        <h1>{{ $recien ? '¡Buen trabajo!' : $entreno->name }}</h1>
        <p class="sub">
            @if ($recien)
                {{ $entreno->name }} quedó guardado.
                @if ($records) Y rompiste {{ count($records) === 1 ? 'un récord' : count($records).' récords' }}. @endif
            @else
                {{ $inicio->diffForHumans() }}
            @endif
        </p>
    </header>

    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif

    <dl class="g-cifras g-cifras-grandes tarjeta g-cifras-iconos">
        <div><dt><svg aria-hidden="true"><use href="#i-reloj"/></svg>Duración</dt><dd>{{ $entreno->minutos() }}<small> min</small></dd></div>
        <div><dt><svg aria-hidden="true"><use href="#i-pesa"/></svg>Series</dt><dd>{{ $hechas->where('warmup', false)->count() }}</dd></div>
        <div><dt><svg aria-hidden="true"><use href="#i-grafica"/></svg>Volumen</dt><dd>{{ Gym::miles($entreno->volumen()) }}<small> kg</small></dd></div>
    </dl>

    @if ($entreno->note)
        <p class="r-nota"><b>Nota del entreno</b>{!! nl2br(e($entreno->note)) !!}</p>
    @endif

    {{-- Malos hábitos detectados al terminar (saltarse pierna, estancado…) --}}
    @if ($alertas)
        <h2 class="seccion">Para tener en cuenta</h2>
        <div class="avisos-final">
            @foreach ($alertas as $a)
                <article class="alerta alerta-fija nivel-{{ $a['nivel'] }}">
                    <span class="alerta-icono"><svg aria-hidden="true"><use href="#i-{{ $a['nivel'] === 'bajo' ? 'bombillo' : 'alerta' }}"/></svg></span>
                    <div class="alerta-cuerpo">
                        <strong>{{ $a['titulo'] }}</strong>
                        <p>{{ $a['mensaje'] }}</p>
                        @if ($a['consejo']) <p class="alerta-consejo"><b>Qué hacer:</b> {{ $a['consejo'] }}</p> @endif
                    </div>
                </article>
            @endforeach
        </div>
        <h2 class="seccion">Tus series</h2>
    @endif

    <div class="r-resumen">
        @foreach ($hechas->groupBy('position') as $series)
            @php($ej = $series->first()->exercise)
            @php($sup = $super[(int) $series->first()->position] ?? null)
            @php($tope = $series->where('warmup', false)->max(fn ($s) => (float) $s->weight) ?: null)
            @php($topeReps = $series->max('reps') ?: 1)
            <section @class(['tarjeta', 'r-bloque', 'en-super' => $sup]) data-musculo="{{ $ej->muscle ?: 'otro' }}">
                <div class="t-cabeza">
                    @if ($sup)<span class="super-tag" title="Superserie">{{ $sup }}</span>@endif
                    <a href="/app/gym/ejercicios/{{ $ej->id }}" class="t-titulo">{{ $ej->name }}</a>
                    @isset($records[$ej->id])
                        <span class="record"><svg aria-hidden="true"><use href="#i-trofeo"/></svg> Récord {{ Gym::kg($records[$ej->id]) }} kg</span>
                    @endisset
                </div>
                <ol class="r-series">
                    @foreach ($series as $s)
                        <li @class(['calent' => $s->warmup, 'top' => ! $s->warmup && isset($records[$ej->id]) && (float) $s->weight === $records[$ej->id]])
                            style="--w: {{ round($tope ? min(1, (float) $s->weight / $tope) : $s->reps / $topeReps, 3) }}">
                            {{ Gym::serie($s->weight, $s->reps) }}@if ($s->rir !== null && ! $s->warmup)<span class="r-rir" title="Reps en reserva">RIR {{ $s->rir >= 5 ? '5+' : $s->rir }}</span>@endif
                        </li>
                    @endforeach
                </ol>
                @if ($nota = $entreno->notaDe((int) $series->first()->position))
                    <p class="r-nota-ej"><svg aria-hidden="true"><use href="#i-apunte"/></svg>{!! nl2br(e($nota)) !!}</p>
                @endif
            </section>
        @endforeach
    </div>

    <div class="e-final">
        <a href="/app/gym" class="g-boton">Volver al gym</a>
        <a href="/app/gym/entrenos/{{ $entreno->id }}/editar" class="boton e-editar">
            <svg aria-hidden="true"><use href="#i-lapiz"/></svg> Editar entreno
        </a>
        <form method="POST" action="/app/gym/entrenos/{{ $entreno->id }}" onsubmit="return confirm('¿Eliminar este entreno del historial?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="e-descartar">Eliminar entreno</button>
        </form>
    </div>
@endsection
