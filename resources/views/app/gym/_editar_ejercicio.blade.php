{{-- Un ejercicio del entreno en el formulario de edición, con sus series --}}
<section class="tarjeta ed-ej" data-k="{{ $k }}">
    <button type="button" class="unir" data-unir aria-pressed="false"><svg aria-hidden="true"><use href="#i-cadena"/></svg><span>Superserie</span></button>
    <input type="hidden" name="ejercicios[{{ $k }}][superserie]" value="{{ ! empty($b['superserie']) ? 1 : 0 }}" data-superserie>
    <header class="ed-cabeza">
        <button type="button" class="ed-nombre" data-cambiar aria-label="Cambiar ejercicio: {{ $b['nombre'] }}">
            <strong>{{ $b['nombre'] }}</strong>
            <small>{{ \App\Models\Exercise::MUSCULOS[$b['musculo'] ?? ''] ?? 'Toca para cambiar' }}</small>
        </button>
        <input type="hidden" name="ejercicios[{{ $k }}][nombre]" value="{{ $b['nombre'] }}">
        <input type="hidden" name="ejercicios[{{ $k }}][musculo]" value="{{ $b['musculo'] ?? '' }}">
        <div class="r-mover">
            <button type="button" data-mover="-1" aria-label="Subir"><svg aria-hidden="true"><use href="#i-arriba"/></svg></button>
            <button type="button" data-mover="1" aria-label="Bajar"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
            <button type="button" data-quitar aria-label="Quitar ejercicio" class="r-quitar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
        </div>
    </header>
    <div class="ed-titulos" aria-hidden="true"><span>#</span><span>Kg</span><span></span><span>Reps</span><span title="Reps en reserva">RIR</span><span></span></div>
    <div class="ed-series">
        @foreach ($b['series'] ?? [] as $j => $s)
            @include('app.gym._editar_serie', ['k' => $k, 'j' => $j, 's' => $s])
        @endforeach
    </div>
    <button type="button" class="ed-mas" data-mas><svg aria-hidden="true"><use href="#i-sumar"/></svg> Serie</button>
    <textarea name="ejercicios[{{ $k }}][nota]" class="ed-nota" rows="1" maxlength="500" placeholder="Nota de este ejercicio (opcional)" aria-label="Nota de {{ $b['nombre'] }}">{{ $b['nota'] ?? '' }}</textarea>
</section>
