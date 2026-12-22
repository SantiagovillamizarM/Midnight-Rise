{{-- Una serie (peso × repeticiones) en el formulario de edición --}}
<div @class(['ed-serie', 'calentamiento' => ! empty($s['calentamiento'])])>
    <button type="button" class="ed-n" data-tipo title="Toca para marcarla como calentamiento o serie normal"></button>
    <input type="hidden" name="ejercicios[{{ $k }}][series][{{ $j }}][id]" value="{{ $s['id'] ?? '' }}">
    <input type="hidden" name="ejercicios[{{ $k }}][series][{{ $j }}][calentamiento]" value="{{ ! empty($s['calentamiento']) ? 1 : 0 }}" data-calentamiento>
    <input type="text" name="ejercicios[{{ $k }}][series][{{ $j }}][peso]" value="{{ $s['peso'] ?? '' }}" inputmode="decimal"
           maxlength="7" placeholder="kg" aria-label="Peso en kg" autocomplete="off">
    <span class="ed-x" aria-hidden="true">×</span>
    <input type="number" name="ejercicios[{{ $k }}][series][{{ $j }}][reps]" value="{{ $s['reps'] ?? '' }}" inputmode="numeric"
           min="1" max="500" placeholder="reps" aria-label="Repeticiones" autocomplete="off">
    <input type="number" name="ejercicios[{{ $k }}][series][{{ $j }}][rir]" value="{{ $s['rir'] ?? '' }}" inputmode="numeric"
           min="0" max="5" placeholder="–" aria-label="Reps en reserva (RIR)" class="ed-rir" autocomplete="off">
    <button type="button" class="ed-quitar" data-quitar-serie aria-label="Quitar serie"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
</div>
