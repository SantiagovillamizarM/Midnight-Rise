{{--
    Selector de ejercicios: biblioteca (resources/data/gym-ejercicios.json) + los del usuario.
    Lo maneja public/js/gym-selector.js. Funciona sin internet: los datos van en la página.
--}}
@php
    use App\Models\Exercise;
    use App\Support\GymEjercicios;

    $catalogo = GymEjercicios::catalogo(auth()->user());
    $datosBiblioteca = ['musculos' => Exercise::MUSCULOS, 'equipos' => GymEjercicios::lista()['equipos'], 'ejercicios' => $catalogo];
@endphp

<dialog id="selector" class="sel" aria-labelledby="sel-titulo">
    <header class="sel-cabeza">
        <h2 id="sel-titulo">Elegir ejercicio</h2>
        <button type="button" class="sel-cerrar" data-sel-cerrar aria-label="Cerrar">
            <svg aria-hidden="true"><use href="#i-cerrar"/></svg>
        </button>
    </header>
    <label class="sel-buscar">
        <svg aria-hidden="true"><use href="#i-buscar"/></svg>
        <input type="search" id="sel-q" placeholder="Buscar: sentadilla, polea, bíceps…" aria-label="Buscar ejercicio"
               autocomplete="off" enterkeyhint="search">
    </label>
    <div class="sel-filtros" role="group" aria-label="Filtrar por músculo">
        <button type="button" data-m="" aria-pressed="true">Todos</button>
        @foreach (Exercise::MUSCULOS as $k => $m)
            <button type="button" data-m="{{ $k }}" aria-pressed="false">{{ $m }}</button>
        @endforeach
    </div>
    <ul class="sel-lista" id="sel-lista" aria-live="polite"></ul>
</dialog>

{{-- Autocompletar al escribir (con el músculo de cada uno) --}}
<datalist id="catalogo">
    @foreach ($catalogo as $e)
        <option value="{{ $e['n'] }}" data-musculo="{{ $e['m'] }}"></option>
    @endforeach
</datalist>

<script type="application/json" id="datos-biblioteca">@json($datosBiblioteca)</script>
