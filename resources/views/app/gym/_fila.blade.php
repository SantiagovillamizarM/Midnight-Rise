{{-- Una fila de ejercicio en el formulario de rutina --}}
<li class="r-fila">
    <button type="button" class="unir" data-unir aria-pressed="false"><svg aria-hidden="true"><use href="#i-cadena"/></svg><span>Superserie</span></button>
    <input type="hidden" name="ejercicios[{{ $i }}][superserie]" value="{{ ! empty($f['superserie']) ? 1 : 0 }}" data-superserie>
    <span class="r-num" aria-hidden="true"></span>
    <div class="r-ej">
        <div class="r-nombre">
            <input type="text" name="ejercicios[{{ $i }}][nombre]" value="{{ $f['nombre'] }}" list="catalogo" maxlength="80"
                   placeholder="Ej: Sentadilla" required aria-label="Ejercicio" autocomplete="off">
            <button type="button" class="r-elegir" data-elegir aria-label="Elegir de la lista de ejercicios">
                <svg aria-hidden="true"><use href="#i-buscar"/></svg>
            </button>
        </div>
        <select name="ejercicios[{{ $i }}][musculo]" aria-label="Grupo muscular">
            <option value="">Músculo…</option>
            @foreach (\App\Models\Exercise::MUSCULOS as $k => $m)
                <option value="{{ $k }}" @selected(($f['musculo'] ?? '') === $k)>{{ $m }}</option>
            @endforeach
        </select>
        @php($desc = (int) ($f['descanso'] ?? 0))
        <select name="ejercicios[{{ $i }}][descanso]" aria-label="Descanso" title="Descanso después de cada serie">
            <option value="">Descanso…</option>
            @foreach (\App\Support\GymDescanso::opciones($desc) as $s)
                <option value="{{ $s }}" @selected($desc === $s)>{{ \App\Support\GymDescanso::texto($s) }}</option>
            @endforeach
        </select>
    </div>
    <input type="number" name="ejercicios[{{ $i }}][series]" value="{{ $f['series'] }}" min="1" max="10" inputmode="numeric" required aria-label="Series" class="r-series">
    <input type="text" name="ejercicios[{{ $i }}][reps]" value="{{ $f['reps'] }}" maxlength="7" inputmode="numeric" pattern="\d{1,3}(-\d{1,3})?" required aria-label="Repeticiones" class="r-reps" placeholder="8-12">
    <div class="r-mover">
        <button type="button" data-mover="-1" aria-label="Subir"><svg aria-hidden="true"><use href="#i-arriba"/></svg></button>
        <button type="button" data-mover="1" aria-label="Bajar"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
        <button type="button" data-quitar aria-label="Quitar ejercicio" class="r-quitar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
    </div>
</li>
