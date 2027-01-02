@extends('layouts.app')

@php
    use App\Models\Exercise;
    use App\Models\Routine;

    $editando = $rutina->exists;
    // Filas del formulario: lo que se escribió (si volvió con errores) o lo guardado
    $filas = old('ejercicios', $rutina->exercises->map(fn ($e) => [
        'nombre' => $e->name,
        'musculo' => $e->muscle,
        'series' => $e->pivot->sets,
        'reps' => $e->pivot->reps,
        'superserie' => $e->pivot->superset,
        'descanso' => $e->pivot->rest,
    ])->all());
    $dias = array_map('intval', old('dias', $rutina->days ?? []));
@endphp

@section('title', $editando ? 'Editar rutina' : 'Nueva rutina')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>{{ $editando ? 'Editar rutina' : 'Nueva rutina' }}</p>
        <h1>{{ $editando ? $rutina->name : 'Arma tu rutina' }}</h1>
        <p class="sub">Los ejercicios, cuántas series y repeticiones, y qué días toca. Toca <strong>Superserie</strong> entre dos ejercicios para alternarlos sin descanso.</p>
    </header>

    @if ($errors->any())
        <p class="aviso" role="alert">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ $editando ? '/app/gym/rutinas/'.$rutina->id : '/app/gym/rutinas' }}" class="r-form" id="rutina">
        @csrf
        @if ($editando) @method('PUT') @endif

        <label class="r-campo">
            <span>Nombre</span>
            <input type="text" name="nombre" value="{{ old('nombre', $rutina->name) }}" maxlength="60" required
                   placeholder="Pierna, Empuje, Full body…">
        </label>

        @include('app.gym._grupo', ['suyo' => $rutina->routine_group_id])

        <fieldset class="r-campo">
            <legend>Días que toca <small>(opcional)</small></legend>
            <div class="r-dias">
                @foreach (Routine::DIAS as $n => $dia)
                    <label>
                        <input type="checkbox" name="dias[]" value="{{ $n }}" @checked(in_array($n, $dias, true))>
                        <span>{{ $dia }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        {{-- Grupo de avisos "Gym": "prepárate para entrenar" un rato antes --}}
        @php($usuario = auth()->user())
        <div class="r-campo r-hora">
            <label for="r-hora">Hora de entrenar <small>(opcional)</small></label>
            <div class="r-hora-fila">
                <span class="r-hora-input"><input type="time" id="r-hora" name="hora" value="{{ old('hora', $rutina->hora) }}"></span>
                <p class="r-hora-nota">
                    @if ($usuario->aviso_gym)
                        <svg aria-hidden="true"><use href="#i-campana"/></svg>
                        Te avisamos <strong>{{ $usuario->aviso_gym_min }} min antes</strong> los días que toca: «Prepárate para entrenar».
                    @else
                        <svg aria-hidden="true"><use href="#i-campana"/></svg>
                        Los avisos del gym están apagados.
                    @endif
                    <a href="/app/recordatorios#ajustes-avisos">Cambiar</a>
                </p>
            </div>
        </div>

        @unless ($editando)
            <div class="r-plantillas" id="plantillas">
                <span>Plantillas:</span>
                <button type="button" data-plantilla="pierna">Pierna</button>
                <button type="button" data-plantilla="empuje">Empuje</button>
                <button type="button" data-plantilla="jalon">Jalón</button>
                <button type="button" data-plantilla="full">Full body</button>
                <a href="/app/gym/rutinas/pegar"><svg aria-hidden="true"><use href="#i-apunte"/></svg> ¿Ya la tienes escrita? Pégala</a>
            </div>
        @endunless

        @include('app.gym._descansos', ['en' => '#filas'])

        <div class="r-cabeza-lista" aria-hidden="true">
            <span>Ejercicio</span><span>Series</span><span>Reps</span><span></span>
        </div>
        <ol class="r-lista" id="filas">
            @foreach ($filas as $i => $f)
                @include('app.gym._fila', ['i' => $i, 'f' => $f])
            @endforeach
        </ol>

        <button type="button" class="r-agregar" id="agregar">
            <svg aria-hidden="true"><use href="#i-sumar"/></svg> Agregar ejercicio
            <small>{{ count(\App\Support\GymEjercicios::lista()['ejercicios']) }} ejercicios para elegir</small>
        </button>

        <div class="r-acciones">
            <button type="submit" class="g-boton">Guardar rutina</button>
        </div>
    </form>

    @if ($editando)
        <form method="POST" action="/app/gym/rutinas/{{ $rutina->id }}" class="r-borrar"
              onsubmit="return confirm('¿Eliminar la rutina «{{ addslashes($rutina->name) }}»? Tus entrenos anteriores no se borran.')">
            @csrf
            @method('DELETE')
            <button type="submit"><svg aria-hidden="true"><use href="#i-basura"/></svg> Eliminar rutina</button>
        </form>
    @endif

    {{-- Fila vacía que el JS copia al tocar "Agregar ejercicio" --}}
    <template id="fila-vacia">
        @include('app.gym._fila', ['i' => '__i__', 'f' => ['nombre' => '', 'musculo' => '', 'series' => 3, 'reps' => '8-12']])
    </template>

    @include('app.gym._selector')
@endsection

@push('scripts')
    <script src="@v('/js/gym-selector.js')"></script>
    <script src="@v('/js/gym-superseries.js')"></script>
    <script src="@v('/js/gym-filas.js')"></script>
    <script src="@v('/js/gym-rutina.js')"></script>
@endpush
