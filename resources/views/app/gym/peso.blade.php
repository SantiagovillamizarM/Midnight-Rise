@extends('layouts.app')

@php
    use App\Http\Controllers\Gym\BodyWeightController;
    use App\Support\Gym;
    use Illuminate\Support\Carbon;

    $kg = fn ($n) => Gym::kg(round($n, 1));
    $conSigno = fn ($n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')).Gym::kg(abs(round($n, 1)));
@endphp

@section('title', 'Peso corporal')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Peso corporal</p>
        <h1>{{ $ultimo ? $kg($ultimo['tendencia']).' kg' : 'Anota tu peso' }}</h1>
        <p class="sub">
            @if ($ultimo)
                Tendencia (promedio de 7 días). Pésate en las mismas condiciones: en la mañana, después del baño y antes de comer.
            @else
                Pésate en las mismas condiciones (en la mañana, antes de comer) unas veces por semana y aquí verás hacia dónde vas.
            @endif
        </p>
    </header>

    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif
    @if ($errors->any())
        <p class="aviso" role="alert">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="/app/gym/peso" class="tarjeta p-form campos">
        @csrf
        <label class="r-campo">
            <span>Peso <small>(kg)</small></span>
            <input type="text" name="peso" inputmode="decimal" maxlength="6" required autocomplete="off"
                   value="{{ old('peso', $deHoy ? Gym::kg($deHoy['peso']) : '') }}" placeholder="{{ $ultimo ? Gym::kg($ultimo['peso']) : 'Ej: 72,5' }}">
        </label>
        <label class="r-campo">
            <span>Fecha</span>
            <input type="date" name="fecha" value="{{ old('fecha', $hoy) }}" max="{{ $hoy }}" required>
        </label>
        <button type="submit" class="g-boton">{{ $deHoy ? 'Cambiar el de hoy' : 'Anotar' }}</button>
    </form>

    @if ($ultimo)
        <dl class="g-cifras tarjeta p-cifras">
            <div><dt>Último</dt><dd>{{ $kg($ultimo['peso']) }}<small> kg</small></dd><small class="p-sub">{{ Carbon::parse($ultimo['fecha'])->locale('es')->translatedFormat('j M') }}</small></div>
            <div><dt>30 días</dt><dd>{{ $cambio30 === null ? '—' : $conSigno($cambio30) }}@if ($cambio30 !== null)<small> kg</small>@endif</dd></div>
            <div><dt>Por semana</dt><dd>{{ $ritmo === null ? '—' : $conSigno($ritmo) }}@if ($ritmo !== null)<small> kg</small>@endif</dd>
                @if ($ritmo === null)<small class="p-sub">faltan datos</small>@endif</div>
        </dl>
    @endif

    @if ($consejo)
        <p class="p-consejo p-{{ $consejo['nivel'] }}">{{ $consejo['texto'] }}</p>
    @endif

    @if ($total >= 2)
        <section class="tarjeta g-revelar grafica p-grafica">
            <div class="p-grafica-cabeza">
                <p class="t-titulo">Peso y tendencia</p>
                <nav class="p-rangos" aria-label="Rango de la gráfica">
                    @foreach (BodyWeightController::RANGOS as $k => [$nombre])
                        <a href="/app/gym/peso?rango={{ $k }}" @if ($k === $rango) aria-current="true" @endif>{{ $nombre }}</a>
                    @endforeach
                </nav>
            </div>
            @if ($grafica)
                <div class="p-lienzo">
                <svg viewBox="0 0 600 220" preserveAspectRatio="none" class="grafica-svg" role="img"
                     aria-label="Peso de {{ $kg($grafica['min']) }} a {{ $kg($grafica['max']) }} kg">
                    <defs>
                        <linearGradient id="p-area" x1="0" x2="0" y1="0" y2="1">
                            <stop offset="0" stop-color="#9aa6ff" stop-opacity=".22"/>
                            <stop offset="1" stop-color="#9aa6ff" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                    <polygon points="{{ $grafica['area'] }}" fill="url(#p-area)" stroke="none"/>
                    <polyline points="{{ $grafica['tendencia'] }}" fill="none" stroke="#9aa6ff" stroke-width="2.5" vector-effect="non-scaling-stroke"/>
                </svg>
                <div class="grafica-puntos p-puntos">
                    @foreach ($grafica['puntos'] as $p)
                        <span style="left: {{ $p['x'] / 6 }}%; top: {{ $p['y'] / 2.2 }}%" title="{{ $p['fecha'] }}: {{ $kg($p['peso']) }} kg"></span>
                    @endforeach
                </div>
                </div>
                <div class="grafica-ejes">
                    <span>{{ $grafica['puntos']->first()['fecha'] }}</span>
                    <span>{{ $kg($grafica['min']) }}–{{ $kg($grafica['max']) }} kg</span>
                    <span>{{ $grafica['puntos']->last()['fecha'] }}</span>
                </div>
                <p class="p-leyenda"><i class="p-l-punto"></i> lo que anotaste <i class="p-l-linea"></i> tendencia</p>
            @else
                <p class="t-vacio">En este rango hay menos de 2 registros.</p>
            @endif
        </section>
    @endif

    @if ($lista->isNotEmpty())
        <h2 class="seccion">Registros</h2>
        <ul class="p-lista">
            @foreach ($lista as $i => $r)
                @php($antes = $lista[$i + 1] ?? null)
                <li>
                    <span class="p-fecha">{{ Carbon::parse($r['fecha'])->locale('es')->translatedFormat('D j M') }}</span>
                    <strong>{{ $kg($r['peso']) }} <small>kg</small></strong>
                    <span class="p-dif">{{ $antes ? $conSigno($r['peso'] - $antes['peso']) : '' }}</span>
                    <form method="POST" action="/app/gym/peso/{{ $r['id'] }}" onsubmit="return confirm('¿Borrar este registro?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" aria-label="Borrar el registro del {{ $r['fecha'] }}"><svg aria-hidden="true"><use href="#i-basura"/></svg></button>
                    </form>
                </li>
            @endforeach
        </ul>
        @if ($total > 30)
            <p class="t-vacio">Se muestran los últimos 30 de {{ $total }} registros.</p>
        @endif
        <p class="p-exportar"><a href="/app/gym/exportar/peso.csv" download><svg aria-hidden="true"><use href="#i-descargar"/></svg> Descargar todo en CSV (Excel)</a></p>
    @endif
@endsection
