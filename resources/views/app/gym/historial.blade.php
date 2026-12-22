@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Zona;
@endphp

@section('title', 'Historial')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Historial</p>
        <h1>Tus entrenos</h1>
        <p class="sub">{{ $entrenos->total() }} {{ $entrenos->total() === 1 ? 'entreno' : 'entrenos' }} en total.</p>
    </header>

    @if ($entrenos->isEmpty())
        <p class="t-vacio">Aún no has terminado ningún entreno.</p>
    @else
        <ul class="g-lista">
            @foreach ($entrenos as $w)
                <li>
                    <a href="/app/gym/entrenos/{{ $w->id }}">
                        <span class="g-fecha">
                            <strong>{{ Zona::local($w->started_at)->translatedFormat('d') }}</strong>
                            <small>{{ Zona::local($w->started_at)->translatedFormat('M') }}</small>
                        </span>
                        <span class="g-lista-txt">
                            <strong>{{ $w->name }}</strong>
                            <small>{{ $w->minutos() }} min · {{ $w->sets->where('warmup', false)->count() }} series · {{ Gym::miles($w->volumen()) }} kg</small>
                            <small class="g-lista-ej">{{ $w->sets->pluck('exercise.name')->unique()->implode(' · ') }}</small>
                        </span>
                        <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($entrenos->hasPages())
            <nav class="paginas">
                @if ($entrenos->previousPageUrl()) <a href="{{ $entrenos->previousPageUrl() }}" class="boton">Más recientes</a> @endif
                @if ($entrenos->nextPageUrl()) <a href="{{ $entrenos->nextPageUrl() }}" class="boton">Más antiguos</a> @endif
            </nav>
        @endif
    @endif
@endsection
