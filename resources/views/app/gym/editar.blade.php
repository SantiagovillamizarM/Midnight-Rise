@extends('layouts.app')

@php
    use App\Models\Exercise;

    // Lo que se escribió (si volvió con errores) o lo guardado
    $bloques = old('ejercicios', $bloques);
    $vacio = ['nombre' => '__nombre__', 'musculo' => '', 'superserie' => 0, 'series' => [['id' => '', 'peso' => '', 'reps' => '', 'rir' => '']]];
@endphp

@section('title', 'Editar entreno')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym/entrenos/{{ $entreno->id }}" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Resumen</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Editar entreno</p>
        <h1>{{ $entreno->name }}</h1>
        <p class="sub">Corrige pesos, repeticiones o ejercicios. Las series en blanco no se guardan. Toca el número de una serie para marcarla como calentamiento (C).</p>
    </header>

    @if ($errors->any())
        <p class="aviso" role="alert">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="/app/gym/entrenos/{{ $entreno->id }}" class="ed-form campos" id="editar">
        @csrf
        @method('PUT')

        <label class="r-campo">
            <span>Nombre</span>
            <input type="text" name="nombre" value="{{ old('nombre', $entreno->name) }}" maxlength="60" required>
        </label>

        <div class="ed-cuando">
            <label class="r-campo">
                <span>Fecha</span>
                <input type="date" name="fecha" value="{{ old('fecha', $fecha) }}" max="{{ $hoy }}" required>
            </label>
            <label class="r-campo">
                <span>Empezó</span>
                <input type="time" name="hora" value="{{ old('hora', $hora) }}" required>
            </label>
            <label class="r-campo">
                <span>Duración <small>(min)</small></span>
                <input type="number" name="duracion" value="{{ old('duracion', $duracion) }}" min="1" max="600" inputmode="numeric" required>
            </label>
        </div>

        <label class="r-campo">
            <span>Nota del entreno <small>(opcional)</small></span>
            <textarea name="nota" rows="2" maxlength="1000" placeholder="Ej: dormí mal, poca energía">{{ old('nota', $entreno->note) }}</textarea>
        </label>

        <div id="bloques" class="ed-bloques">
            @foreach ($bloques as $k => $b)
                @include('app.gym._editar_ejercicio', ['k' => $k, 'b' => $b])
            @endforeach
        </div>

        <button type="button" class="r-agregar" id="agregar">
            <svg aria-hidden="true"><use href="#i-sumar"/></svg> Agregar ejercicio
        </button>

        <div class="r-acciones ed-acciones">
            <button type="submit" class="g-boton">Guardar cambios</button>
            <a href="/app/gym/entrenos/{{ $entreno->id }}" class="ed-cancelar">Cancelar</a>
        </div>
    </form>

    {{-- Lo que el JS copia: un ejercicio nuevo y una serie nueva --}}
    <template id="bloque-vacio">
        @include('app.gym._editar_ejercicio', ['k' => '__k__', 'b' => $vacio])
    </template>
    <template id="serie-vacia">
        @include('app.gym._editar_serie', ['k' => '__k__', 'j' => '__j__', 's' => ['id' => '', 'peso' => '', 'reps' => '', 'rir' => '']])
    </template>

    @include('app.gym._selector')
@endsection

@push('scripts')
    <script src="@v('/js/gym-selector.js')"></script>
    <script src="@v('/js/gym-superseries.js')"></script>
    <script src="@v('/js/gym-editar.js')"></script>
@endpush
