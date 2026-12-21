@extends('layouts.app')

@section('title', 'Recordatorios')

@section('content')
    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Recordatorios</p>
        <h1>Lo que tienes pendiente</h1>
        <p class="sub" id="counter">Cargando…</p>
    </header>

    <form id="task-form" class="nueva" autocomplete="off">
        <input id="task-input" type="text" placeholder="¿Qué tienes que hacer?" maxlength="255" required aria-label="Nuevo recordatorio">
        <button type="submit" aria-label="Agregar">
            <svg aria-hidden="true"><use href="#i-sumar"/></svg>
        </button>
    </form>

    <p id="status" class="aviso" role="status" hidden></p>

    <ul id="task-list" class="tareas"></ul>

    <div id="empty" class="vacio" hidden>
        <span class="icono"><svg aria-hidden="true"><use href="#i-check"/></svg></span>
        <p>Nada pendiente. Escribe arriba lo próximo que tengas que hacer.</p>
    </div>
@endsection

@push('scripts')
    <script src="@v('/js/tasks.js')"></script>
@endpush
