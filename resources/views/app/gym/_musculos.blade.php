{{--
    Barra de colores con el reparto de series por músculo.
    $ejercicios: ejercicios de una rutina (con pivot.sets). $leyenda: mostrar los nombres debajo.
--}}
@php
    $porMusculo = collect($ejercicios)->groupBy(fn ($e) => $e->muscle ?: 'otro')
        ->map(fn ($g) => $g->sum('pivot.sets'))->sortDesc();
@endphp
@if ($porMusculo->sum() > 0)
    <span class="g-mbarra" role="img" aria-label="Series por músculo: {{ $porMusculo->map(fn ($n, $m) => (\App\Models\Exercise::MUSCULOS[$m] ?? $m).' '.$n)->implode(', ') }}">
        @foreach ($porMusculo as $m => $n)
            <i data-musculo="{{ $m }}" style="flex: {{ $n }}"></i>
        @endforeach
    </span>
    @if (! empty($leyenda))
        <span class="g-mleyenda" aria-hidden="true">
            @foreach ($porMusculo as $m => $n)
                <span data-musculo="{{ $m }}">{{ \App\Models\Exercise::MUSCULOS[$m] ?? $m }} <b>{{ $n }}</b></span>
            @endforeach
        </span>
    @endif
@endif
