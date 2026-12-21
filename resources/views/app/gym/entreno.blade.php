@extends('layouts.app')

{{-- Entreno en vivo: lo dibuja public/js/gym-entreno.js con los datos de abajo --}}
@section('title', $entreno->name)

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
@endpush

@section('content')
    <header class="cabeza e-cabeza">
        <p class="eyebrow"><span class="pulso"></span>En curso · <span id="cronometro">00:00</span></p>
        <h1>{{ $entreno->name }}</h1>
        <p class="sub" id="progreso">Toca ✓ al terminar cada serie.</p>
    </header>

    <p id="estado" class="aviso" role="status" hidden></p>

    <div id="ejercicios" class="e-lista"></div>

    {{-- Agregar un ejercicio al entreno --}}
    <form id="nuevo-ejercicio" class="e-nuevo tarjeta" autocomplete="off">
        <p class="t-titulo">Agregar ejercicio</p>
        <div class="e-nuevo-campos">
            <input type="text" name="nombre" list="catalogo" maxlength="80" placeholder="Ej: Hip thrust" required aria-label="Nombre del ejercicio">
            <select name="musculo" aria-label="Grupo muscular">
                <option value="">Músculo…</option>
                @foreach ($datos['musculos'] as $k => $m)
                    <option value="{{ $k }}">{{ $m }}</option>
                @endforeach
            </select>
            <button type="submit" aria-label="Agregar ejercicio"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
        </div>
    </form>

    <div class="e-final">
        <form method="POST" action="/app/gym/entrenos/{{ $entreno->id }}/terminar" id="terminar">
            @csrf
            <button type="submit" class="g-boton">Terminar entreno</button>
        </form>
        <form method="POST" action="/app/gym/entrenos/{{ $entreno->id }}" id="descartar">
            @csrf
            @method('DELETE')
            <button type="submit" class="e-descartar">Descartar entreno</button>
        </form>
    </div>

    {{-- Descanso entre series --}}
    <div id="descanso" class="descanso" hidden>
        <div class="descanso-barra"><i id="descanso-barra"></i></div>
        <div class="descanso-fila">
            <svg aria-hidden="true"><use href="#i-reloj"/></svg>
            <span>Descanso</span>
            <strong id="descanso-tiempo">1:30</strong>
            <button type="button" data-descanso="-15">−15</button>
            <button type="button" data-descanso="15">+15</button>
            <button type="button" data-descanso="saltar" class="saltar">Saltar</button>
        </div>
    </div>

    <datalist id="catalogo">
        @foreach ($datos['catalogo'] as $e)
            <option value="{{ $e->name }}" data-musculo="{{ $e->muscle }}"></option>
        @endforeach
    </datalist>

    <script type="application/json" id="datos-entreno">@json($datos)</script>
@endsection

@push('scripts')
    <script src="@v('/js/gym-alertas.js')"></script>
    <script src="@v('/js/gym-entreno.js')"></script>
@endpush
