@extends('layouts.app')

@php
    use App\Models\Exercise;
    use App\Support\Gym;
@endphp

@section('title', $ejercicio->name)

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-ui.js')" defer></script>
@endpush

@section('content')
    <a href="/app/gym/ejercicios" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Ejercicios</a>

    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span>{{ $ejercicio->musculo() }}</p>
        <h1>{{ $ejercicio->name }}</h1>
        <p class="sub">
            @if ($sesiones->isEmpty())
                Aún no tienes series de este ejercicio.
            @else
                Lo has hecho {{ $sesiones->count() }} {{ $sesiones->count() === 1 ? 'vez' : 'veces' }}.
            @endif
        </p>
        <button type="button" class="ej-editar" id="ej-abrir">
            <svg aria-hidden="true"><use href="#i-lapiz"/></svg> Editar ejercicio
        </button>
    </header>

    @if (session('aviso'))
        <p class="nota" role="status">{{ session('aviso') }}</p>
    @endif
    @if ($errors->any())
        <p class="aviso" role="alert">{{ $errors->first() }}</p>
    @endif

    {{-- Cambió el nombre a uno que ya tiene: ofrecer unirlos --}}
    @if ($unir = $otros->firstWhere('id', session('unir_con')))
        <section class="tarjeta ej-unir" role="alert">
            <p>Ya tienes un ejercicio llamado <strong>«{{ $unir->name }}»</strong>. ¿Quieres unirlos?
               Las series y rutinas de «{{ $ejercicio->name }}» pasarán a «{{ $unir->name }}».</p>
            <form method="POST" action="/app/gym/ejercicios/{{ $ejercicio->id }}/unir">
                @csrf
                <input type="hidden" name="destino" value="{{ $unir->id }}">
                <button type="submit" class="boton ej-unir-si">Unir con «{{ $unir->name }}»</button>
                <a href="/app/gym/ejercicios/{{ $ejercicio->id }}" class="boton">Cancelar</a>
            </form>
        </section>
    @endif

    @if ($ejercicio->note)
        <p class="e-nota e-nota-fija g-nota-fija"><svg aria-hidden="true"><use href="#i-pin"/></svg><span>{!! nl2br(e($ejercicio->note)) !!}</span></p>
    @endif

    @if ($record)
        <dl class="g-cifras g-cifras-grandes tarjeta">
            <div><dt>Récord</dt><dd>{{ $record->weight ? Gym::kg($record->weight) : '—' }}<small> kg × {{ $record->reps }}</small></dd></div>
            <div><dt>1RM estimado</dt><dd>{{ $unaRep ? Gym::kg(round($unaRep, 1)) : '—' }}<small> kg</small></dd></div>
            <div><dt>Última vez</dt><dd class="dd-texto">{{ $sesiones->first()['fecha']->diffForHumans() }}</dd></div>
        </dl>
    @endif

    @if ($sugerencia)
        <div class="e-sug e-sug-{{ $sugerencia['accion'] }} g-sug">
            <span class="e-sug-icono"><svg aria-hidden="true"><use href="#i-{{ ['subir' => 'arriba', 'bajar' => 'abajo'][$sugerencia['accion']] ?? 'rayo' }}"/></svg></span>
            <p><strong>Próxima vez: {{ $sugerencia['titulo'] }}</strong><small>{{ $sugerencia['porque'] }}</small></p>
        </div>
    @endif

    @if ($grafica)
        <section class="tarjeta g-revelar grafica">
            <p class="t-titulo">Mejor peso por entreno</p>
            <svg viewBox="0 0 600 220" preserveAspectRatio="none" class="grafica-svg" role="img"
                 aria-label="Gráfica del mejor peso por entreno, de {{ Gym::kg($grafica['min']) }} a {{ Gym::kg($grafica['max']) }} kg">
                <defs>
                    <linearGradient id="g-area" x1="0" x2="0" y1="0" y2="1">
                        <stop offset="0" stop-color="#9aa6ff" stop-opacity=".28"/>
                        <stop offset="1" stop-color="#9aa6ff" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <polygon points="{{ $grafica['area'] }}" fill="url(#g-area)" stroke="none"/>
                <polyline points="{{ $grafica['linea'] }}" fill="none" stroke="#9aa6ff" stroke-width="2" vector-effect="non-scaling-stroke"/>
            </svg>
            {{-- Puntos aparte (en HTML) para que no se deformen con el ancho --}}
            <div class="grafica-puntos">
                @foreach ($grafica['puntos'] as $p)
                    <span style="left: {{ $p['x'] / 6 }}%; top: {{ $p['y'] / 2.2 }}%" title="{{ $p['fecha'] }}: {{ Gym::kg($p['peso']) }} kg"></span>
                @endforeach
            </div>
            <div class="grafica-ejes">
                <span>{{ $grafica['puntos']->first()['fecha'] }}</span>
                <span>{{ Gym::kg($grafica['puntos']->last()['peso']) }} kg</span>
                <span>{{ $grafica['puntos']->last()['fecha'] }}</span>
            </div>
        </section>
    @elseif ($sesiones->count() === 1)
        <p class="t-vacio">La gráfica aparece desde el segundo entreno con este ejercicio.</p>
    @endif

    @if ($tecnica)
        <section class="tarjeta g-como como">
            <p class="t-titulo">Cómo se hace</p>
            <ol>
                @foreach ($tecnica['pasos'] as $paso)
                    <li>{{ $paso }}</li>
                @endforeach
            </ol>
            @if ($tecnica['ojo'])
                <p class="como-ojo"><strong>Ojo:</strong> {{ $tecnica['ojo'] }}</p>
            @endif
        </section>
    @endif

    @if ($sesiones->isNotEmpty())
        <h2 class="seccion">Historial</h2>
        <ul class="g-lista g-lista-series">
            @foreach ($sesiones as $s)
                <li>
                    <a href="/app/gym/entrenos/{{ $s['workout'] }}">
                        <span class="g-fecha">
                            <strong>{{ $s['fecha']->translatedFormat('d') }}</strong>
                            <small>{{ $s['fecha']->translatedFormat('M') }}</small>
                        </span>
                        <span class="g-lista-txt">
                            <strong>{!! $s['series']->map(fn ($x) => '<span>'.e(Gym::serie($x->weight, $x->reps)).'</span>')->implode(' · ') !!}</strong>
                            <small>{{ $s['entreno'] }} · {{ Gym::miles($s['volumen']) }} kg</small>
                            @if ($s['nota'])
                                <small class="g-lista-nota"><svg aria-hidden="true"><use href="#i-apunte"/></svg>{{ $s['nota'] }}</small>
                            @endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
    <dialog id="ej-dialogo" class="g-dialogo ej-dialogo" aria-labelledby="ej-titulo">
        <h2 id="ej-titulo">Editar ejercicio</h2>
        <form method="POST" action="/app/gym/ejercicios/{{ $ejercicio->id }}" class="ej-form campos">
            @csrf
            @method('PUT')
            <label class="r-campo">
                <span>Nombre</span>
                <input type="text" name="nombre" value="{{ old('nombre', $ejercicio->name) }}" maxlength="80" required autocomplete="off">
            </label>
            <label class="r-campo">
                <span>Músculo</span>
                <select name="musculo">
                    @foreach (Exercise::MUSCULOS as $k => $m)
                        <option value="{{ $k }}" @selected(old('musculo', $ejercicio->muscle) === $k)>{{ $m }}</option>
                    @endforeach
                </select>
            </label>
            <label class="r-campo">
                <span>Nota fija <small>(se ve siempre en el entreno)</small></span>
                <textarea name="nota" rows="2" maxlength="300" placeholder="Ej: asiento en 4, agarre ancho">{{ old('nota', $ejercicio->note) }}</textarea>
            </label>
            <button type="submit" class="g-boton">Guardar</button>
        </form>

        @if ($otros->isNotEmpty())
            <form method="POST" action="/app/gym/ejercicios/{{ $ejercicio->id }}/unir" class="ej-form campos ej-seccion"
                  data-nombre="{{ $ejercicio->name }}"
                  onsubmit="const o = this.destino.selectedOptions[0].text; return confirm(`¿Unir «${this.dataset.nombre}» con «${o}»? Todo su historial pasa a «${o}» y este ejercicio desaparece.`)">
                @csrf
                <p class="ej-ayuda"><strong>¿Es el mismo que otro?</strong> Por ejemplo, si lo escribiste de dos formas. Al unirlos, el historial queda junto.</p>
                <div class="ej-fila">
                    <select name="destino" required aria-label="Unir con">
                        <option value="">Unir con…</option>
                        @foreach ($otros as $o)
                            <option value="{{ $o->id }}">{{ $o->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="boton">Unir</button>
                </div>
            </form>
        @endif

        @php
            $cuenta = $totalSeries === 1 ? '1 serie' : "{$totalSeries} series";
            $detalle = $totalSeries ? " Se borrarán sus {$cuenta}" : '';
            if ($enRutinas->isNotEmpty()) {
                $detalle .= ($detalle ? ' y se' : ' Se').' quitará de '.($enRutinas->count() === 1 ? 'la rutina «'.$enRutinas->first().'»' : $enRutinas->count().' rutinas');
            }
            $detalle .= $detalle ? '.' : '';
        @endphp
        <form method="POST" action="/app/gym/ejercicios/{{ $ejercicio->id }}" class="r-borrar ej-seccion"
              data-confirmar="¿Eliminar «{{ $ejercicio->name }}»?{{ $detalle }} No se puede deshacer."
              onsubmit="return confirm(this.dataset.confirmar)">
            @csrf
            @method('DELETE')
            <button type="submit"><svg aria-hidden="true"><use href="#i-basura"/></svg> Eliminar ejercicio</button>
        </form>

        <button type="button" class="ej-cerrar" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
    </dialog>
@endsection

@push('scripts')
    <script>
        (() => {
            const d = document.getElementById('ej-dialogo');
            document.getElementById('ej-abrir').addEventListener('click', () => d.showModal());
            d.querySelector('[data-cerrar]').addEventListener('click', () => d.close());
            d.addEventListener('click', (e) => { if (e.target === d) d.close(); });
            @if ($errors->has('nombre') || $errors->has('musculo') || $errors->has('nota')) d.showModal(); @endif
        })();
    </script>
@endpush
