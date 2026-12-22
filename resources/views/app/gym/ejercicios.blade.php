@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Zona;
    use Illuminate\Support\Carbon;
@endphp

@section('title', 'Ejercicios')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Progreso</p>
        <h1>Tus ejercicios</h1>
        <p class="sub">Toca uno para ver tu récord y cómo has avanzado.</p>
    </header>

    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif

    @if ($ejercicios->isEmpty())
        <p class="t-vacio">Aún no tienes ejercicios. Se crean solos al armar una rutina o al entrenar.</p>
    @else
        @foreach ($ejercicios->groupBy(fn ($e) => $e->musculo()) as $musculo => $grupo)
            <h2 class="seccion g-seccion-m" data-musculo="{{ $grupo->first()->muscle ?: 'otro' }}">{{ $musculo }} <small>{{ $grupo->count() }}</small></h2>
            <ul class="g-lista">
                @foreach ($grupo as $e)
                    @php($r = $resumen[$e->id] ?? null)
                    <li>
                        <a href="/app/gym/ejercicios/{{ $e->id }}" data-musculo="{{ $e->muscle ?: 'otro' }}">
                            <span class="icono g-icono-m"><svg aria-hidden="true"><use href="#i-pesa"/></svg></span>
                            <span class="g-lista-txt">
                                <strong>{{ $e->name }}</strong>
                                <small>
                                    @if ($r)
                                        Mejor: {{ $r->mejor ? Gym::kg((float) $r->mejor).' kg' : 'peso corporal' }}
                                        · {{ $r->veces }} {{ $r->veces == 1 ? 'vez' : 'veces' }}
                                        · {{ Zona::local(Carbon::parse($r->ultima, 'UTC'))->diffForHumans() }}
                                    @else
                                        Aún sin series
                                    @endif
                                </small>
                            </span>
                            <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    @endif
@endsection
