@extends('layouts.app')

@section('title', 'Pegar rutina')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Pegar rutina</p>
        <h1 id="pg-titulo">Pega tu rutina</h1>
        <p class="sub" id="pg-sub">Cópiala de donde la tengas: WhatsApp, tus notas, ChatGPT o una tabla. Pueden ser varios días a la vez.</p>
    </header>

    @if ($errors->any())
        <p class="aviso" role="alert" data-pg-error>{{ $errors->first() }}</p>
    @endif

    {{-- Paso 1: el texto --}}
    <section class="pg-paso" id="pg-texto">
        <label class="pg-caja">
            
            <textarea id="pg-entrada" aria-label="Tu rutina" rows="13" maxlength="20000" spellcheck="false" placeholder="Lunes - Pecho&#10;Press banca 4x8-12 descanso 2 min&#10;Aperturas 3x12 descanso 90 seg&#10;&#10;Miércoles - Espalda&#10;Dominadas 4x8&#10;Remo con barra 4x10"></textarea>
        </label>
        <p class="pg-cuenta" id="pg-cuenta" role="status">Un ejercicio por línea, con series y repeticiones. También puedes decir los descansos: "Descanso hombro 1 min".</p>
        <div class="pg-botones">
            <button type="button" class="g-boton" id="pg-revisar">Revisar <svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
            <button type="button" class="boton" id="pg-pegar" hidden><svg aria-hidden="true"><use href="#i-apunte"/></svg> Pegar lo copiado</button>
            <button type="button" class="boton" id="pg-ejemplo">Ver un ejemplo</button>
        </div>
    </section>

    {{-- Paso 2: revisar y guardar --}}
    <form method="POST" action="/app/gym/rutinas/varias" class="r-form pg-paso" id="pg-revision" hidden>
        @csrf
        <div class="pg-sobran" id="pg-sobran" hidden></div>
        {{-- A dónde van, y si cambian a las que ya están --}}
        @php
            $usuario = auth()->user();
            $grupos = \App\Support\GymGrupos::lista($usuario);
            $elegido = (string) old('grupo', request('grupo', $usuario->routine_group_id));
            $porGrupo = $grupos->isEmpty() ? [] : $usuario->routines()->get(['id', 'routine_group_id'])->countBy('routine_group_id')->all();
        @endphp
        <div class="pg-destino" data-total="{{ $usuario->routines()->count() }}">
            @if (\App\Support\GymGrupos::listo())
                <label class="r-campo">
                    <span>Guardar en</span>
                    <select name="grupo" id="pg-grupo" data-elige-grupo>
                        @foreach ($grupos as $g)
                            <option value="{{ $g->id }}" data-tiene="{{ $porGrupo[$g->id] ?? 0 }}" @selected($elegido === (string) $g->id)>{{ $g->name }}{{ $g->id === (int) $usuario->routine_group_id ? ' (activo)' : '' }}</option>
                        @endforeach
                        @if ($grupos->isEmpty())<option value="">{{ \App\Support\GymGrupos::PRIMERO }}</option>@endif
                        <option value="nuevo" data-tiene="0" @selected($elegido === 'nuevo')>Un grupo nuevo…</option>
                    </select>
                </label>
                <label class="r-campo" id="pg-grupo-nuevo" hidden>
                    <span>Nombre del grupo</span>
                    <input type="text" name="grupo_nuevo" value="{{ old('grupo_nuevo') }}" maxlength="40" placeholder="Gym grande" autocomplete="off" disabled>
                </label>
            @endif
            <label class="pg-reemplazar" id="pg-reemplazar" hidden>
                <input type="checkbox" name="reemplazar" value="1">
                <span><strong>Reemplazar las que ya están</strong><small></small></span>
            </label>
        </div>
        @include('app.gym._descansos', ['en' => '#pg-rutinas'])
        <div class="pg-rutinas" id="pg-rutinas"></div>
        <div class="pg-botones r-acciones">
            <button type="submit" class="g-boton" id="pg-guardar">Crear rutinas</button>
            <button type="button" class="boton" id="pg-volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Corregir el texto</button>
        </div>
    </form>

    {{-- Una rutina de la revisión: el JS cambia __r__ por su número --}}
    <template id="pg-rutina">
        <section class="pg-rutina">
            <header class="pg-rutina-cab">
                <input type="text" name="rutinas[__r__][nombre]" maxlength="60" required aria-label="Nombre de la rutina" data-falta="Ponle un nombre a la rutina.">
                <button type="button" class="pg-quitar" data-quitar-rutina aria-label="No crear esta rutina"><svg aria-hidden="true"><use href="#i-basura"/></svg></button>
            </header>
            <div class="r-dias" role="group" aria-label="Días que toca">
                @foreach (\App\Models\Routine::DIAS as $n => $dia)
                    <label><input type="checkbox" name="rutinas[__r__][dias][]" value="{{ $n }}"><span>{{ $dia }}</span></label>
                @endforeach
            </div>
            <div class="r-cabeza-lista" aria-hidden="true"><span>Ejercicio</span><span>Series</span><span>Reps</span><span></span></div>
            <ol class="r-lista"></ol>
            <button type="button" class="r-agregar" data-agregar><svg aria-hidden="true"><use href="#i-sumar"/></svg> Agregar ejercicio</button>
        </section>
    </template>
    <template id="fila-vacia">
        @include('app.gym._fila', ['i' => '__i__', 'f' => ['nombre' => '', 'musculo' => '', 'series' => 3, 'reps' => '8-12']])
    </template>

    @include('app.gym._selector')
@endsection

@push('scripts')
    <script src="@v('/js/gym-selector.js')"></script>
    <script src="@v('/js/gym-superseries.js')"></script>
    <script src="@v('/js/gym-filas.js')"></script>
    <script src="@v('/js/gym-leer.js')"></script>
    <script src="@v('/js/gym-pegar.js')"></script>
@endpush
