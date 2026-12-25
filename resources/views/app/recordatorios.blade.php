@extends('layouts.app')

@section('title', 'Recordatorios')

@push('styles')
    <link rel="stylesheet" href="@v('/css/recordatorios.css')">
@endpush

@section('content')
    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Recordatorios</p>
        <h1>Lo que tienes pendiente</h1>
        <p class="sub" id="counter">Cargando…</p>
    </header>

    <form id="task-form" class="nueva-rec" autocomplete="off">
        <div class="nueva">
            <input id="task-input" type="text" placeholder="¿Qué tienes que hacer?" maxlength="255" required aria-label="Nuevo recordatorio">
            <button type="submit" aria-label="Agregar">
                <svg aria-hidden="true"><use href="#i-sumar"/></svg>
            </button>
        </div>
        <div class="rec-opciones" role="group" aria-label="Cuándo">
            <button type="button" class="rec-chip" data-cuando="" aria-pressed="true">Sin fecha</button>
            <button type="button" class="rec-chip" data-cuando="hoy" aria-pressed="false">Hoy</button>
            <button type="button" class="rec-chip" data-cuando="manana" aria-pressed="false">Mañana</button>
            <label class="rec-chip rec-fecha"><svg aria-hidden="true"><use href="#i-calendario"/></svg><input type="date" id="nueva-fecha" aria-label="Fecha"></label>
            <label class="rec-chip rec-hora"><svg aria-hidden="true"><use href="#i-reloj"/></svg><input type="time" id="nueva-hora" aria-label="Hora"></label>
            <select class="rec-chip" id="nueva-repetir" aria-label="Repetir">
                <option value="">No repetir</option>
                @foreach (\App\Models\Task::REPETIR as $k => $nombre)
                    <option value="{{ $k }}">{{ $nombre }}</option>
                @endforeach
            </select>
            <button type="button" class="rec-chip rec-estrella" id="nueva-importante" aria-pressed="false" aria-label="Importante"><svg aria-hidden="true"><use href="#i-estrella"/></svg></button>
        </div>
    </form>

    {{-- Avisos en este dispositivo (lo maneja avisos.js) --}}
    <section class="rec-avisos" id="avisos" data-estado="cargando" aria-live="polite">
        <span class="icono"><svg aria-hidden="true"><use href="#i-campana"/></svg></span>
        <div class="rec-avisos-txt">
            <strong data-titulo>Avisos</strong>
            <p data-texto>Revisando…</p>
        </div>
        <div class="rec-avisos-botones">
            <button type="button" class="rec-avisos-activar" data-activar hidden>Activar</button>
            <button type="button" class="rec-avisos-sec" data-probar hidden>Probar</button>
            <button type="button" class="rec-avisos-sec" data-quitar hidden>Desactivar</button>
        </div>
    </section>

    <p id="status" class="aviso" role="status" hidden></p>
    <p id="hecho" class="nota rec-hecho" role="status" hidden></p>

    <div id="task-list" class="rec-grupos"></div>

    <div id="empty" class="vacio" hidden>
        <span class="icono"><svg aria-hidden="true"><use href="#i-check"/></svg></span>
        <p>Nada pendiente. Escribe arriba lo próximo que tengas que hacer.</p>
    </div>

    <script type="application/json" id="datos-avisos">@json(['clave' => \App\Support\Push::clavePublica()])</script>
    <script type="application/json" id="datos-rec">@json(['repetir' => \App\Models\Task::REPETIR])</script>
@endsection

@push('scripts')
    <script src="@v('/js/tasks.js')"></script>
    <script src="@v('/js/avisos.js')" defer></script>
@endpush
