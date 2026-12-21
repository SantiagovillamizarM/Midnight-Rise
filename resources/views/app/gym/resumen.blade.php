@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Zona;

    $hechas = $entreno->sets->where('done', true);
    $inicio = Zona::local($entreno->started_at);
@endphp

@section('title', $entreno->name)

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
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

    <dl class="g-cifras g-cifras-grandes tarjeta">
        <div><dt>Duración</dt><dd>{{ $entreno->minutos() }}<small> min</small></dd></div>
        <div><dt>Series</dt><dd>{{ $hechas->count() }}</dd></div>
        <div><dt>Volumen</dt><dd>{{ Gym::miles($entreno->volumen()) }}<small> kg</small></dd></div>
    </dl>

    <div class="r-resumen">
        @foreach ($hechas->groupBy('position') as $series)
            @php($ej = $series->first()->exercise)
            <section class="tarjeta">
                <div class="t-cabeza">
                    <a href="/app/gym/ejercicios/{{ $ej->id }}" class="t-titulo">{{ $ej->name }}</a>
                    @isset($records[$ej->id])
                        <span class="record"><svg aria-hidden="true"><use href="#i-trofeo"/></svg> Récord {{ Gym::kg($records[$ej->id]) }} kg</span>
                    @endisset
                </div>
                <ol class="r-series">
                    @foreach ($series as $s)
                        <li @class(['top' => isset($records[$ej->id]) && (float) $s->weight === $records[$ej->id]])>
                            {{ Gym::serie($s->weight, $s->reps) }}
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach
    </div>

    <div class="e-final">
        <a href="/app/gym" class="g-boton">Volver al gym</a>
        <form method="POST" action="/app/gym/entrenos/{{ $entreno->id }}" onsubmit="return confirm('¿Eliminar este entreno del historial?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="e-descartar">Eliminar entreno</button>
        </form>
    </div>
@endsection
