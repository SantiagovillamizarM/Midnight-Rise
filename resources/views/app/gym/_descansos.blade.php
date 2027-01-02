{{-- Poner el mismo descanso a varios ejercicios de una vez (lo maneja public/js/gym-filas.js) --}}
<div class="r-descansos" data-descansos="{{ $en }}">
    <span class="r-descansos-eti"><svg aria-hidden="true"><use href="#i-crono"/></svg> Descanso</span>
    <select data-de aria-label="A qué ejercicios">
        <option value="">de todos</option>
        @foreach (\App\Models\Exercise::MUSCULOS as $k => $m)
            <option value="{{ $k }}">de {{ mb_strtolower($m) }}</option>
        @endforeach
    </select>
    <select data-tiempo aria-label="Cuánto descanso">
        @foreach (\App\Support\GymDescanso::OPCIONES as $s)
            <option value="{{ $s }}" @selected($s === 60)>{{ \App\Support\GymDescanso::texto($s) }}</option>
        @endforeach
        <option value="">el de siempre</option>
    </select>
    <button type="button" data-poner>Poner</button>
    <small role="status" data-dice></small>
</div>
