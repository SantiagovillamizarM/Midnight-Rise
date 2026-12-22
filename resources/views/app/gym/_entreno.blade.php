{{--
    Una fila de entreno (inicio del gym, historial y calendario).
    $w: el entreno (con sets.exercise). $max: el volumen más alto de la lista, para la barra.
    $formatoDia: formato del día bajo el número ('M' = mes, 'D' = día de la semana). $ejercicios: mostrar los nombres.
--}}
@php
    $local = \App\Support\Zona::local($w->started_at);
    $hechas = $w->sets->where('done', true)->where('warmup', false);
    $volumen = $w->volumen();
    $musculos = $hechas->groupBy(fn ($s) => $s->exercise?->muscle ?: 'otro')->map->count()->sortDesc();
@endphp
<li @if (! empty($id)) id="{{ $id }}" @endif>
    <a href="/app/gym/entrenos/{{ $w->id }}" class="g-entreno">
        <span class="g-fecha">
            <strong>{{ $local->translatedFormat('d') }}</strong>
            <small>{{ $local->translatedFormat($formatoDia ?? 'M') }}</small>
        </span>
        <span class="g-lista-txt">
            <strong>{{ $w->name }}</strong>
            <small>{{ $w->minutos() }} min · {{ $hechas->count() }} series · {{ \App\Support\Gym::miles($volumen) }} kg</small>
            @if (! empty($ejercicios))
                <small class="g-lista-ej">{{ $w->sets->pluck('exercise.name')->filter()->unique()->implode(' · ') }}</small>
            @endif
            <span class="g-musculos" aria-hidden="true">
                @foreach ($musculos as $m => $n)
                    <i data-musculo="{{ $m }}" style="flex: {{ $n }}"></i>
                @endforeach
            </span>
        </span>
        <span class="g-vol" title="Volumen" aria-hidden="true"><i style="--v: {{ $max > 0 ? round($volumen / $max, 3) : 0 }}"></i></span>
        <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
    </a>
</li>
