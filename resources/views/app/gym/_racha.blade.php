{{-- Racha por semanas (GymRacha::calcular). $enlace: mostrar "Ver calendario". --}}
@php
    $r = $racha;
    $dias = fn ($n) => $n === 1 ? '1 día' : "{$n} días";
    if ($r['cumplida']) {
        $estado = $r['semana'] > $r['meta'] ? '¡Semana cumplida y de sobra! La racha sigue.' : '¡Semana cumplida! La racha sigue.';
    } elseif ($r['perdida']) {
        $estado = 'Esta semana ya no alcanza para la meta: la racha vuelve a empezar el lunes.';
    } elseif ($r['enRiesgo']) {
        $estado = $r['faltan'] === 1 ? 'Para no perder la racha tienes que entrenar hoy.' : "Para no perder la racha tienes que entrenar los {$r['faltan']} días que quedan.";
    } else {
        $estado = 'Te '.($r['faltan'] === 1 ? 'falta 1 día' : "faltan {$r['faltan']} días").' esta semana para cumplir.';
    }
@endphp
<section @class(['tarjeta', 'g-racha', 'viva' => $r['actual'] > 0, 'riesgo' => $r['enRiesgo']])>
    @php($avance = $r['meta'] ? min(1, $r['semana'] / $r['meta']) : 0)
    <div class="g-racha-cifra">
        <span class="g-anillo" style="--p: {{ round($avance * 100) }}" aria-hidden="true">
            <svg viewBox="0 0 64 64"><circle cx="32" cy="32" r="28" pathLength="100"/><circle class="g-anillo-v" cx="32" cy="32" r="28" pathLength="100"/></svg>
            <svg class="g-llama"><use href="#i-llama"/></svg>
        </span>
        <p><strong>{{ $r['actual'] }}</strong> <span>{{ $r['actual'] === 1 ? 'semana' : 'semanas' }} de racha</span></p>
    </div>
    <div class="g-racha-semana" aria-label="Esta semana: {{ $r['semana'] }} de {{ $r['meta'] }} días">
        @for ($i = 1; $i <= max($r['meta'], $r['semana']); $i++)
            <i @class(['si' => $i <= $r['semana']])></i>
        @endfor
        <small>{{ $r['semana'] }} de {{ $dias($r['meta']) }} esta semana</small>
    </div>
    <p class="g-racha-estado">{{ $estado }}</p>
    <p class="g-racha-pie">
        Mejor racha: {{ $r['mejor'] }} {{ $r['mejor'] === 1 ? 'semana' : 'semanas' }}
        @if ($enlace ?? false)
            · <a href="/app/gym/calendario">Ver calendario</a>
        @endif
    </p>
</section>
