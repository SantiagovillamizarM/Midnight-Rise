@extends('layouts.app')

{{-- Entreno en vivo: lo dibuja public/js/gym-entreno.js. Funciona sin internet (ver gym-sync.js). --}}
@section('title', $datos['servidor']['nombre'] ?? 'Entreno')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <header class="cabeza e-cabeza">
        <p class="eyebrow"><span class="pulso"></span>En curso · <span id="cronometro">00:00</span></p>
        <h1 id="titulo">{{ $datos['servidor']['nombre'] ?? 'Entreno' }}</h1>
        <p class="sub" id="progreso">Toca ✓ al terminar cada serie.</p>
    </header>

    <div class="e-avance" aria-hidden="true"><i id="avance"></i></div>

    <p id="estado" class="e-estado" role="status" hidden></p>

    <div id="ejercicios" class="e-lista"></div>

    {{-- Agregar un ejercicio al entreno --}}
    <form id="nuevo-ejercicio" class="e-nuevo tarjeta" autocomplete="off">
        <p class="t-titulo">Agregar ejercicio</p>
        <button type="button" class="e-elegir" id="elegir-ejercicio">
            <svg aria-hidden="true"><use href="#i-buscar"/></svg>
            <span>Elegir de la lista <small>{{ count(\App\Support\GymEjercicios::lista()['ejercicios']) }} ejercicios</small></span>
        </button>
        <p class="e-o">o escríbelo</p>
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
        <label class="e-nota-entreno">
            <span>Nota del entreno <small>opcional</small></span>
            <textarea id="nota-entreno" rows="2" maxlength="1000" placeholder="Ej: dormí mal, poca energía"></textarea>
        </label>
        <button type="button" class="g-boton" id="terminar">Terminar entreno</button>
        <button type="button" class="e-descartar" id="descartar">Descartar entreno</button>
        <label class="e-rir-pref">
            <input type="checkbox" id="rir-pref" checked>
            Preguntar las reps en reserva (RIR) al marcar cada serie
        </label>
        <label class="e-rir-pref" id="aviso-pref-campo" hidden>
            <input type="checkbox" id="aviso-pref">
            Avisarme cuando termine el descanso, aunque el celular esté bloqueado
        </label>
        <p class="e-aviso-nota" id="aviso-nota" hidden></p>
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
        <div class="descanso-pedir" id="descanso-pedir" hidden>
            <svg aria-hidden="true"><use href="#i-campana"/></svg>
            <span>¿Te aviso cuando termine, aunque bloquees el celular?</span>
            <button type="button" data-aviso="si">Sí, avísame</button>
            <button type="button" data-aviso="no" aria-label="No, gracias">No</button>
        </div>
    </div>

    @include('app.gym._selector')
    @include('app.gym._discos')

    <script type="application/json" id="datos-entreno">@json($datos)</script>
@endsection

@push('scripts')
    <script src="@v('/js/gym-alertas.js')"></script>
    <script src="@v('/js/gym-selector.js')"></script>
    <script src="@v('/js/gym-discos.js')"></script>
    <script src="@v('/js/gym-superseries.js')"></script>
    <script src="@v('/js/gym-entreno.js')"></script>
@endpush
