@extends('layouts.app')

@php
    use App\Support\Gym;
@endphp

@section('title', $ejercicio->name)

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
@endpush

@section('content')
    <a href="/app/gym/ejercicios" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Ejercicios</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>{{ $ejercicio->musculo() }}</p>
        <h1>{{ $ejercicio->name }}</h1>
        <p class="sub">
            @if ($sesiones->isEmpty())
                Aún no tienes series de este ejercicio.
            @else
                Lo has hecho {{ $sesiones->count() }} {{ $sesiones->count() === 1 ? 'vez' : 'veces' }}.
            @endif
        </p>
    </header>

    @if ($record)
        <dl class="g-cifras g-cifras-grandes tarjeta">
            <div><dt>Récord</dt><dd>{{ $record->weight ? Gym::kg($record->weight) : '—' }}<small> kg × {{ $record->reps }}</small></dd></div>
            <div><dt>1RM estimado</dt><dd>{{ $unaRep ? Gym::kg(round($unaRep, 1)) : '—' }}<small> kg</small></dd></div>
            <div><dt>Última vez</dt><dd class="dd-texto">{{ $sesiones->first()['fecha']->diffForHumans() }}</dd></div>
        </dl>
    @endif

    @if ($grafica)
        <section class="tarjeta grafica">
            <p class="t-titulo">Mejor peso por entreno</p>
            <svg viewBox="0 0 600 220" preserveAspectRatio="none" class="grafica-svg" role="img"
                 aria-label="Gráfica del mejor peso por entreno, de {{ Gym::kg($grafica['min']) }} a {{ Gym::kg($grafica['max']) }} kg">
                <defs>
                    <linearGradient id="g-area" x1="0" x2="0" y1="0" y2="1">
                        <stop offset="0" stop-color="#9aa6ff" stop-opacity=".28"/>
                        <stop offset="1" stop-color="#9aa6ff" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <polygon points="{{ $grafica['area'] }}" fill="url(#g-area)" stroke="none"/>
                <polyline points="{{ $grafica['linea'] }}" fill="none" stroke="#9aa6ff" stroke-width="2" vector-effect="non-scaling-stroke"/>
            </svg>
            {{-- Puntos aparte (en HTML) para que no se deformen con el ancho --}}
            <div class="grafica-puntos">
                @foreach ($grafica['puntos'] as $p)
                    <span style="left: {{ $p['x'] / 6 }}%; top: {{ $p['y'] / 2.2 }}%" title="{{ $p['fecha'] }}: {{ Gym::kg($p['peso']) }} kg"></span>
                @endforeach
            </div>
            <div class="grafica-ejes">
                <span>{{ $grafica['puntos']->first()['fecha'] }}</span>
                <span>{{ Gym::kg($grafica['puntos']->last()['peso']) }} kg</span>
                <span>{{ $grafica['puntos']->last()['fecha'] }}</span>
            </div>
        </section>
    @elseif ($sesiones->count() === 1)
        <p class="t-vacio">La gráfica aparece desde el segundo entreno con este ejercicio.</p>
    @endif

    @if ($tecnica)
        <section class="tarjeta g-como como">
            <p class="t-titulo">Cómo se hace</p>
            <ol>
                @foreach ($tecnica['pasos'] as $paso)
                    <li>{{ $paso }}</li>
                @endforeach
            </ol>
            @if ($tecnica['ojo'])
                <p class="como-ojo"><strong>Ojo:</strong> {{ $tecnica['ojo'] }}</p>
            @endif
        </section>
    @endif

    @if ($sesiones->isNotEmpty())
        <h2 class="seccion">Historial</h2>
        <ul class="g-lista g-lista-series">
            @foreach ($sesiones as $s)
                <li>
                    <a href="/app/gym/entrenos/{{ $s['workout'] }}">
                        <span class="g-fecha">
                            <strong>{{ $s['fecha']->translatedFormat('d') }}</strong>
                            <small>{{ $s['fecha']->translatedFormat('M') }}</small>
                        </span>
                        <span class="g-lista-txt">
                            <strong>{{ $s['series']->map(fn ($x) => Gym::serie($x->weight, $x->reps))->implode('  ·  ') }}</strong>
                            <small>{{ $s['entreno'] }} · {{ Gym::miles($s['volumen']) }} kg</small>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
