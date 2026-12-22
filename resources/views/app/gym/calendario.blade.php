@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\Zona;
    use Illuminate\Support\Carbon;

    $nombreMes = fn (Carbon $m) => mb_convert_case($m->translatedFormat('F Y'), MB_CASE_TITLE);
@endphp

@section('title', 'Calendario')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
@endpush

@section('content')
    <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>Calendario</p>
        <h1>Tu constancia</h1>
        <p class="sub">La racha cuenta semanas seguidas cumpliendo tu meta. Los días de descanso no la rompen.</p>
    </header>

    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif

    @include('app.gym._racha', ['racha' => $racha])

    <form method="POST" action="/app/gym/meta" class="cal-meta" id="cal-meta">
        @csrf
        @method('PUT')
        <label for="meta">Meta</label>
        <select name="meta" id="meta" onchange="this.form.requestSubmit()">
            <option value="0" @selected(! $metaElegida)>Automática ({{ $racha['meta'] }} {{ $racha['meta'] === 1 ? 'día' : 'días' }}, según tus rutinas)</option>
            @for ($n = 1; $n <= 7; $n++)
                <option value="{{ $n }}" @selected($metaElegida === $n)>{{ $n }} {{ $n === 1 ? 'día' : 'días' }} por semana</option>
            @endfor
        </select>
        <noscript><button type="submit" class="boton">Guardar</button></noscript>
    </form>

    <section class="tarjeta cal">
        <nav class="cal-nav" aria-label="Cambiar de mes">
            <a href="/app/gym/calendario?mes={{ $anterior }}" aria-label="Mes anterior"><svg aria-hidden="true"><use href="#i-volver"/></svg></a>
            <h2>{{ $nombreMes($mes) }}</h2>
            @if ($siguiente)
                <a href="/app/gym/calendario?mes={{ $siguiente }}" aria-label="Mes siguiente"><svg aria-hidden="true"><use href="#i-flecha"/></svg></a>
            @else
                <span class="cal-nav-vacio"></span>
            @endif
        </nav>
        <div class="cal-grilla" role="grid" aria-label="{{ $nombreMes($mes) }}">
            <div class="cal-fila cal-titulos" role="row">
                @foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $d)
                    <span role="columnheader">{{ $d }}</span>
                @endforeach
            </div>
            @foreach ($semanas as $semana)
                <div class="cal-fila" role="row">
                    @foreach ($semana as $d)
                        @php
                            $titulo = $d['entrenos']
                                ? implode(', ', $d['entrenos'])." · {$d['series']} series"
                                : ($d['toca'] ? 'Toca: '.implode(', ', $d['toca']) : '');
                            $clases = ['cal-dia', "nivel-{$d['nivel']}", 'fuera' => ! $d['delMes'], 'hoy' => $d['hoy'], 'toca' => (bool) $d['toca'], 'futuro' => $d['futuro']];
                        @endphp
                        @if ($d['entrenos'] && $d['delMes'])
                            <a href="#d-{{ $d['fecha'] }}" @class($clases) role="gridcell" title="{{ $titulo }}" aria-label="{{ $d['n'] }}: {{ $titulo }}">{{ $d['n'] }}</a>
                        @else
                            <span @class($clases) role="gridcell" @if ($titulo) title="{{ $titulo }}" aria-label="{{ $d['n'] }}: {{ $titulo }}" @endif>{{ $d['n'] }}</span>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
        <p class="cal-leyenda" aria-hidden="true">
            <span>Menos</span><i class="cal-dia nivel-1"></i><i class="cal-dia nivel-2"></i><i class="cal-dia nivel-3"></i><span>Más series</span>
            <i class="cal-dia toca"></i><span>Toca rutina</span>
        </p>
    </section>

    <dl class="g-cifras tarjeta cal-cifras">
        <div><dt>Días</dt><dd>{{ $cifras['dias'] }}</dd></div>
        <div><dt>Entrenos</dt><dd>{{ $cifras['entrenos'] }}</dd></div>
        <div><dt>Series</dt><dd>{{ $cifras['series'] }}</dd></div>
        <div><dt>Volumen</dt><dd>{{ Gym::miles($cifras['volumen']) }}<small> kg</small></dd></div>
    </dl>

    @if ($porDia->isEmpty())
        <p class="t-vacio">No entrenaste en {{ mb_strtolower($nombreMes($mes)) }}.</p>
    @else
        <h2 class="seccion">Entrenos del mes</h2>
        <ul class="g-lista">
            @foreach ($porDia->reverse() as $fecha => $delDia)
                @foreach ($delDia as $w)
                    <li @if ($loop->first) id="d-{{ $fecha }}" @endif>
                        <a href="/app/gym/entrenos/{{ $w->id }}">
                            <span class="g-fecha">
                                <strong>{{ Zona::local($w->started_at)->translatedFormat('d') }}</strong>
                                <small>{{ Zona::local($w->started_at)->translatedFormat('D') }}</small>
                            </span>
                            <span class="g-lista-txt">
                                <strong>{{ $w->name }}</strong>
                                <small>{{ $w->minutos() }} min · {{ $w->sets->where('done', true)->where('warmup', false)->count() }} series · {{ Gym::miles($w->volumen()) }} kg</small>
                            </span>
                            <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
                        </a>
                    </li>
                @endforeach
            @endforeach
        </ul>
    @endif
@endsection
