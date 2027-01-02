{{-- A qué grupo va la rutina. Solo sale si hay de dónde elegir --}}
@php
    $grupos = \App\Support\GymGrupos::lista(auth()->user());
    $elegido = (int) old('grupo', request('grupo', ($suyo ?? null) ?: auth()->user()->routine_group_id));
@endphp
@if ($grupos->count() > 1)
    <label class="r-campo">
        <span>Grupo</span>
        <select name="grupo" data-elige-grupo>
            @foreach ($grupos as $g)
                <option value="{{ $g->id }}" @selected($elegido === $g->id)>{{ $g->name }}{{ $g->id === (int) auth()->user()->routine_group_id ? ' (activo)' : '' }}</option>
            @endforeach
        </select>
    </label>
@endif
