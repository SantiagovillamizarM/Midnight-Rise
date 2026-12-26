@extends('layouts.app')

@section('title', 'Recordatorios')

@push('styles')
    <link rel="stylesheet" href="@v('/css/recordatorios.css')">
@endpush

@section('content')
<div class="rc">
    {{-- ================= Portada: lo de hoy + anillo del día ================= --}}
    <section class="rc-portada">
        <div class="rc-portada-txt">
            <p class="eyebrow"><span class="pulso"></span>Recordatorios<span class="rc-fecha"> · {{ \App\Support\Zona::ahora()->translatedFormat('l j \d\e F') }}</span></p>
            <h1><span class="rc-brillo">Lo que tienes pendiente</span></h1>
            <p class="sub" id="counter">Cargando…</p>
        </div>
        <div class="rc-anillo" id="rc-anillo" aria-hidden="true">
            <svg viewBox="0 0 120 120">
                <defs>
                    <linearGradient id="rc-grad" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#c9cfff"/><stop offset="1" stop-color="#7fe0a8"/>
                    </linearGradient>
                </defs>
                <circle class="rc-anillo-guia" cx="60" cy="60" r="52"/>
                <circle class="rc-anillo-fondo" cx="60" cy="60" r="44"/>
                <circle class="rc-anillo-v" cx="60" cy="60" r="44" pathLength="100"/>
            </svg>
            <div class="rc-anillo-centro"><strong id="rc-anillo-n">–</strong><span id="rc-anillo-txt">hoy</span></div>
        </div>
    </section>

    {{-- Cifras: vencidos, próximo y semana (las llena tasks.js) --}}
    <div class="rc-cifras" id="rc-cifras"></div>

    {{-- ================= Nuevo recordatorio ================= --}}
    <form id="task-form" class="rc-nuevo" autocomplete="off">
        <div class="rc-nuevo-fila">
            <span class="rc-nuevo-icono" aria-hidden="true"><svg><use href="#i-sumar"/></svg></span>
            <input id="task-input" type="text" data-falta="Escribe qué tienes que hacer." placeholder="¿Qué tienes que hacer?" maxlength="255" required aria-label="Nuevo recordatorio">
            <button type="submit" class="rc-nuevo-boton" aria-label="Agregar">Agregar <svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
        </div>
        <div class="rec-opciones">
            <div class="rec-op-grupo rec-op-cuando" role="group" aria-labelledby="eti-cuando">
                <span class="rec-op-eti" id="eti-cuando">Cuándo</span>
                <div class="rec-seg">
                    <button type="button" class="rec-seg-op" data-cuando="" aria-pressed="true">Sin fecha</button>
                    <button type="button" class="rec-seg-op" data-cuando="hoy" aria-pressed="false">Hoy</button>
                    <button type="button" class="rec-seg-op" data-cuando="manana" aria-pressed="false">Mañana</button>
                    <label class="rec-seg-op rec-fecha"><svg aria-hidden="true"><use href="#i-calendario"/></svg><span data-fecha-txt>Otro día</span><input type="date" id="nueva-fecha" data-sel-propio aria-label="Elegir otro día"></label>
                </div>
            </div>
            <div class="rec-op-grupo" role="group" aria-labelledby="eti-hora">
                <span class="rec-op-eti" id="eti-hora">Hora</span>
                <label class="rec-campo rec-hora"><svg aria-hidden="true"><use href="#i-reloj"/></svg><input type="time" id="nueva-hora" aria-label="Hora"></label>
            </div>
            <div class="rec-op-grupo" role="group" aria-labelledby="eti-repetir">
                <span class="rec-op-eti" id="eti-repetir">Repetir</span>
                <label class="rec-campo rec-repetir">
                    <svg aria-hidden="true"><use href="#i-repetir"/></svg>
                    <select id="nueva-repetir" aria-labelledby="eti-repetir">
                        <option value="">No se repite</option>
                        @foreach (\App\Models\Task::REPETIR as $k => $nombre)
                            <option value="{{ $k }}">{{ $nombre }}</option>
                        @endforeach
                    </select>
                    <svg class="rec-campo-flecha" aria-hidden="true"><use href="#i-abajo"/></svg>
                </label>
            </div>
            <div class="rec-op-extras">
                <button type="button" class="rec-chip rec-estrella" id="nueva-importante" aria-pressed="false" title="Los importantes te avisan con más insistencia"><svg aria-hidden="true"><use href="#i-estrella"/></svg><span>Importante</span></button>
                <label class="rec-chip rec-imagen-chip" title="Adjuntar imágenes (se achican antes de subir)"><svg aria-hidden="true"><use href="#i-imagen"/></svg><span data-imagen-txt>Imagen</span><input type="file" id="nueva-imagen" accept="image/*" multiple hidden></label>
                <button type="button" class="rec-chip rec-sonar" id="nueva-alarma" aria-pressed="true" title="Cambiar si suena con tono o solo notifica"><svg aria-hidden="true"><use href="#i-sonido"/></svg><span>Con tono</span></button>
            </div>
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
            <button type="button" class="rec-avisos-sec" data-flotante aria-pressed="false" hidden
                    title="Una ventanita que se queda encima de todo (juegos, otros programas) y te muestra el recordatorio cuando llega su hora"><svg aria-hidden="true"><use href="#i-campana"/></svg><span>Ventana flotante</span></button>
            <button type="button" class="rec-avisos-sec rec-avisos-sonido" data-sonido aria-expanded="false" aria-controls="rec-sonido"><svg aria-hidden="true"><use href="#i-ajustes"/></svg><span>Ajustes</span></button>
        </div>
    </section>
    {{-- Grupos de avisos (recordatorios, gym) y cómo suenan (lo maneja avisos.js) --}}
    <section class="rec-sonido" id="rec-sonido" aria-label="Ajustes de los avisos" data-desplegable hidden></section>

    <nav class="rec-listas" id="rec-listas" aria-label="Grupos de recordatorios"></nav>
    {{-- El grupo que se está viendo y su racha (lo llena tasks.js) --}}
    <div class="rec-grupo-cab" id="rec-grupo-cab" data-desplegable hidden></div>

    <p id="status" class="aviso" role="status" hidden></p>
    <div id="hecho" class="rec-hecho" role="status" hidden></div>

    <div id="task-list" class="rec-grupos"></div>

    <div id="empty" class="rc-vacio" hidden>
        <div class="rc-vacio-orbita" aria-hidden="true"><i></i><i></i><span><svg><use href="#i-chulo"/></svg></span></div>
        <strong id="empty-titulo">Nada pendiente</strong>
        <p id="empty-texto">Escribe arriba lo próximo que tengas que hacer.</p>
    </div>
</div>

    <script type="application/json" id="datos-avisos">@json(['clave' => \App\Support\Push::clavePublica(), 'rutinas' => $rutinasConHora])</script>
    {{-- Crear / editar un grupo de recordatorios --}}
    <dialog id="dlg-lista" class="rec-dialogo" aria-labelledby="dlg-lista-titulo">
        <form method="dialog" autocomplete="off">
            <h2 id="dlg-lista-titulo" data-titulo-lista>Crear grupo de recordatorios</h2>
            <label class="rec-dlg-campo">
                <span>Nombre</span>
                <input type="text" name="name" maxlength="40" required placeholder="Ej: Trabajo, Compras, Casa">
            </label>
            <fieldset class="rec-colores">
                <legend>Color</legend>
                @foreach (\App\Models\TaskList::COLORES as $clave => $color)
                    <label style="--c: {{ $color }}"><input type="radio" name="color" value="{{ $clave }}" aria-label="{{ ucfirst($clave) }}"><i></i></label>
                @endforeach
            </fieldset>
            <label class="rec-dlg-racha">
                <input type="checkbox" name="racha">
                <span class="rec-dlg-racha-txt"><strong><svg aria-hidden="true"><use href="#i-llama"/></svg> Racha</strong><small>Cuenta los días seguidos que completas algo de este grupo.</small></span>
                <i aria-hidden="true"></i>
            </label>
            <p class="aviso" data-error-lista hidden></p>
            <div class="rec-dlg-pie">
                <button type="button" class="rec-borrar" data-borrar-lista hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Eliminar</button>
                <button type="button" class="boton" data-cerrar-lista>Cancelar</button>
                <button type="submit" class="rec-guardar">Guardar</button>
            </div>
        </form>
    </dialog>

    @php($datosRec = [
        'repetir' => \App\Models\Task::REPETIR,
        'colores' => \App\Models\TaskList::COLORES,
        'maxImagenes' => \App\Models\Task::MAX_IMAGENES,
        'listas' => auth()->user()->taskLists()->orderBy('position')->orderBy('id')->get()->map->json(),
        'resumen' => \App\Support\Recordatorios::resumen(auth()->user()),
    ])
    <script type="application/json" id="datos-rec">@json($datosRec)</script>
@endsection

@push('scripts')
    <script src="@v('/js/tasks.js')"></script>
    <script src="@v('/js/avisos.js')" defer></script>
@endpush
