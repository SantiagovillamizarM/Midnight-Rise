@extends('layouts.app')

@section('title', 'Calendario')

@push('styles')
    <link rel="stylesheet" href="@v('/css/calendario.css')">
@endpush

@section('content')
<div class="cal">
    {{-- ================= Cabecera: mes y navegación ================= --}}
    <section class="cal-cab">
        <div>
            <p class="eyebrow"><span class="pulso"></span>Calendario<span class="cal-hoy-txt"> · {{ \App\Support\Zona::ahora()->translatedFormat('l j \d\e F') }}</span><button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver el tutorial"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>
            <h1 class="cal-titulo" id="cal-titulo" aria-live="polite">&nbsp;</h1>
        </div>
        <div class="cal-nav">
            <div class="cal-flechas">
                <button type="button" class="cal-flecha" data-ir="-1" aria-label="Mes anterior"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
                <button type="button" class="cal-ir-hoy" data-ir-hoy>Hoy</button>
                <button type="button" class="cal-flecha cal-flecha-der" data-ir="1" aria-label="Mes siguiente"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
            </div>
            <button type="button" class="cal-nuevo" data-nuevo><svg aria-hidden="true"><use href="#i-sumar"/></svg><span>Nuevo evento</span></button>
        </div>
    </section>

    <div class="cal-cuerpo">
        {{-- ================= Mes ================= --}}
        <section class="cal-mes" aria-label="Mes">
            <div class="cal-semana" aria-hidden="true">
                @foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d)<span>{{ $d }}</span>@endforeach
            </div>
            <div class="cal-dias" id="cal-dias" role="grid"></div>
            <div class="cal-leyenda" aria-hidden="true">
                <span><i class="ev"></i>Eventos</span>
                <span><i class="rec"></i>Recordatorios</span>
                <span><i class="gym"></i>Gym</span>
                <span><i class="dep"></i>Deporte</span>
                <span><i class="pago"></i>Pagos</span>
            </div>
        </section>

        {{-- ================= Agenda del día elegido ================= --}}
        <aside class="cal-agenda" aria-live="polite">
            <header class="cal-agenda-cab">
                <div>
                    <p class="cal-agenda-sem" id="cal-agenda-sem"></p>
                    <h2 id="cal-agenda-dia"></h2>
                </div>
                <button type="button" class="cal-agregar" data-nuevo aria-label="Agregar evento este día"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
            </header>
            <ul class="cal-lista" id="cal-lista"></ul>
        </aside>
    </div>

    {{-- ================= Crear / editar evento ================= --}}
    <dialog class="cal-dlg" id="cal-dlg" aria-labelledby="cal-dlg-titulo">
        <form method="dialog" id="cal-form" class="cal-form" novalidate>
            <header class="cal-dlg-cab">
                <h2 id="cal-dlg-titulo">Nuevo evento</h2>
                <button type="button" class="cal-dlg-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>

            <input type="text" name="title" class="cal-in-titulo" maxlength="255" required placeholder="Nombre del evento" aria-label="Nombre del evento" data-falta="Ponle un nombre al evento.">

            <label class="cal-switch">
                <span><svg aria-hidden="true"><use href="#i-reloj"/></svg> Todo el día</span>
                <input type="checkbox" name="todo_dia"><i aria-hidden="true"></i>
            </label>

            <div class="cal-fechas">
                <div class="cal-fila">
                    <span class="cal-eti">Empieza</span>
                    <input type="date" name="inicio" required aria-label="Fecha de inicio">
                    <span class="cal-hora-caja"><input type="time" name="hora" aria-label="Hora de inicio"></span>
                </div>
                <div class="cal-fila">
                    <span class="cal-eti">Termina</span>
                    <input type="date" name="fin" aria-label="Fecha de fin">
                    <span class="cal-hora-caja"><input type="time" name="hora_fin" aria-label="Hora de fin"></span>
                </div>
            </div>

            <label class="cal-campo cal-con-icono">
                <svg aria-hidden="true"><use href="#i-pin"/></svg>
                <input type="text" name="location" maxlength="255" placeholder="Ubicación (opcional)" aria-label="Ubicación">
            </label>

            <fieldset class="cal-colores">
                <legend>Color</legend>
                @foreach (\App\Models\TaskList::COLORES as $clave => $color)
                    <label style="--c: {{ $color }}"><input type="radio" name="color" value="{{ $clave }}" aria-label="{{ ucfirst($clave) }}"><i></i></label>
                @endforeach
            </fieldset>

            <div class="cal-dos">
                <label class="cal-campo">
                    <span class="cal-eti">Repetir</span>
                    <select name="repeat">
                        <option value="">No se repite</option>
                        @foreach (\App\Models\Task::REPETIR as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                    </select>
                </label>
                <label class="cal-campo" data-solo-repite hidden>
                    <span class="cal-eti">Hasta</span>
                    <input type="date" name="hasta" aria-label="Repetir hasta">
                </label>
            </div>

            <div class="cal-aviso">
                <label class="cal-campo">
                    <span class="cal-eti"><svg aria-hidden="true"><use href="#i-campana"/></svg> Aviso</span>
                    <select name="aviso">
                        <option value="">Sin aviso</option>
                        @foreach (\App\Models\Event::AVISOS as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                    </select>
                </label>
                <div class="cal-toggles" data-solo-aviso hidden>
                    <button type="button" class="cal-toggle" data-toggle="alarma" aria-pressed="true"><svg aria-hidden="true"><use href="#i-sonido"/></svg> Con tono</button>
                    <button type="button" class="cal-toggle cal-toggle-oro" data-toggle="importante" aria-pressed="false"><svg aria-hidden="true"><use href="#i-estrella"/></svg> Importante</button>
                </div>
            </div>

            <textarea name="notes" rows="2" maxlength="2000" placeholder="Notas (opcional)" aria-label="Notas"></textarea>

            <p class="cal-nota-repite" data-nota-repite hidden><svg aria-hidden="true"><use href="#i-repetir"/></svg> Este evento se repite: los cambios aplican a todas las repeticiones.</p>
            <p class="cal-error" data-error hidden></p>

            <footer class="cal-dlg-pie">
                <button type="button" class="cal-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Eliminar</button>
                <button type="button" class="boton" data-cerrar>Cancelar</button>
                <button type="submit" class="cal-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    @php($datosCal = [
        'colores' => \App\Models\TaskList::COLORES,
        'repetir' => \App\Models\Task::REPETIR,
        'avisos' => \App\Models\Event::AVISOS,
        'hoy' => \App\Support\Zona::ahora()->toDateString(),
    ])
    <script type="application/json" id="datos-cal">@json($datosCal)</script>
</div>
@endsection

@push('scripts')
    <script src="@v('/js/calendario.js')" defer></script>
@endpush
