@extends('layouts.app')

@section('title', 'Deporte')

@push('styles')
    <link rel="stylesheet" href="@v('/css/deporte.css')">
@endpush

@section('content')
<div class="dp">
    {{-- ================= Portada ================= --}}
    <section class="dp-cab">
        <div class="dp-cab-txt">
            <p class="eyebrow"><span class="pulso"></span>Deporte<span class="dp-fecha"> · {{ \App\Support\Zona::ahora()->translatedFormat('l j \d\e F') }}</span><button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver el tutorial"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>
            <h1>Tu semana en movimiento</h1>
            <p class="sub" id="dp-resumen">&nbsp;</p>
        </div>
        <div class="dp-acciones">
            <button type="button" class="dp-empezar" data-crono><svg aria-hidden="true"><use href="#i-crono"/></svg><span>Empezar sesión</span></button>
            <button type="button" class="dp-registrar" data-registrar><svg aria-hidden="true"><use href="#i-sumar"/></svg><span>Registrar</span></button>
        </div>
    </section>

    {{-- Esta semana: sesiones, tiempo y distancia (las llena deporte.js) --}}
    <div class="dp-cifras" id="dp-cifras"></div>

    <div class="dp-grid">
        {{-- Gráfica de las últimas semanas --}}
        <section class="dp-bloque dp-semanas">
            <header class="dp-bloque-cab">
                <h2>Últimas 8 semanas</h2>
                <div class="dp-seg" role="group" aria-label="Ver">
                    <button type="button" data-metrica="segundos" aria-pressed="true">Tiempo</button>
                    <button type="button" data-metrica="metros" aria-pressed="false">Km</button>
                    <button type="button" data-metrica="sesiones" aria-pressed="false">Sesiones</button>
                    <button type="button" data-metrica="calorias" aria-pressed="false">Kcal</button>
                </div>
            </header>
            <div class="dp-grafica" id="dp-grafica" role="img" aria-label="Gráfica de las últimas semanas"></div>
        </section>

        {{-- Metas de la semana --}}
        <section class="dp-bloque dp-metas">
            <header class="dp-bloque-cab">
                <h2>Metas de la semana</h2>
                <button type="button" class="dp-mini" data-nueva-meta><svg aria-hidden="true"><use href="#i-sumar"/></svg> Meta</button>
            </header>
            <ul class="dp-metas-lista" id="dp-metas"></ul>
        </section>
    </div>

    {{-- Agendados y los que faltan por anotar --}}
    <section class="dp-bloque dp-proximos" id="dp-proximos-caja" hidden data-desplegable>
        <header class="dp-bloque-cab"><h2>Agendados</h2></header>
        <ul class="dp-lista" id="dp-proximos"></ul>
    </section>

    {{-- Mejores marcas --}}
    <section class="dp-bloque dp-marcas-caja">
        <header class="dp-bloque-cab"><h2><svg aria-hidden="true"><use href="#i-trofeo"/></svg> Mejores marcas</h2></header>
        <div class="dp-marcas" id="dp-marcas"></div>
    </section>

    {{-- Historial --}}
    <section class="dp-historial">
        <header class="dp-bloque-cab dp-historial-cab">
            <h2>Historial</h2>
            <div class="dp-filtros" id="dp-filtros" role="group" aria-label="Filtrar por deporte"></div>
        </header>
        <div id="dp-historial"></div>
    </section>

    {{-- ================= Registrar / editar sesión ================= --}}
    <dialog class="dp-dlg" id="dp-dlg" aria-labelledby="dp-dlg-titulo">
        <form id="dp-form" class="dp-form" novalidate>
            <header class="dp-dlg-cab">
                <h2 id="dp-dlg-titulo">Registrar sesión</h2>
                <button type="button" class="dp-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>

            <fieldset class="dp-deportes" id="dp-deportes">
                <legend class="dp-eti">Deporte</legend>
                <div class="dp-deportes-lista" id="dp-deportes-lista"></div>
            </fieldset>

            <div class="dp-seg dp-seg-ancho" role="group" aria-label="¿Ya lo hiciste?">
                <button type="button" data-plan="0" aria-pressed="true"><svg aria-hidden="true"><use href="#i-chulo"/></svg> Ya lo hice</button>
                <button type="button" data-plan="1" aria-pressed="false"><svg aria-hidden="true"><use href="#i-calendario"/></svg> Agendar</button>
            </div>

            <div class="dp-dos">
                <label class="dp-campo"><span class="dp-eti">Fecha</span><input type="date" name="fecha" required></label>
                <label class="dp-campo"><span class="dp-eti">Hora</span><span class="dp-hora-caja"><input type="time" name="hora" aria-label="Hora"></span></label>
            </div>

            {{-- Solo deportes de equipo --}}
            <div class="dp-equipo" data-solo="equipo" hidden>
                <div class="dp-seg dp-seg-ancho" role="group" aria-label="Tipo">
                    <button type="button" data-partido="1" aria-pressed="true"><svg aria-hidden="true"><use href="#i-trofeo"/></svg> Partido</button>
                    <button type="button" data-partido="0" aria-pressed="false"><svg aria-hidden="true"><use href="#i-rayo"/></svg> Entreno</button>
                </div>
                <label class="dp-campo" data-solo-partido><span class="dp-eti">Rival</span><input type="text" name="rival" maxlength="80" placeholder="Ej: Los Tigres"></label>
                <div class="dp-marcador" data-solo-partido data-solo-hecho>
                    <span class="dp-eti">Marcador</span>
                    <div class="dp-marcador-fila">
                        <div class="dp-paso"><button type="button" data-menos="a_favor" aria-label="Menos">−</button><input type="number" name="a_favor" min="0" max="999" inputmode="numeric" placeholder="0" aria-label="Tu equipo"><button type="button" data-mas="a_favor" aria-label="Más">+</button><small>Tu equipo</small></div>
                        <span class="dp-guion">–</span>
                        <div class="dp-paso"><button type="button" data-menos="en_contra" aria-label="Menos">−</button><input type="number" name="en_contra" min="0" max="999" inputmode="numeric" placeholder="0" aria-label="Rival"><button type="button" data-mas="en_contra" aria-label="Más">+</button><small>Rival</small></div>
                    </div>
                </div>
                <div class="dp-tres" data-solo-hecho>
                    <label class="dp-campo"><span class="dp-eti">Goles / puntos</span><div class="dp-paso dp-paso-chico"><button type="button" data-menos="goles" aria-label="Menos">−</button><input type="number" name="goles" min="0" max="999" inputmode="numeric" placeholder="0"><button type="button" data-mas="goles" aria-label="Más">+</button></div></label>
                    <label class="dp-campo"><span class="dp-eti">Asistencias</span><div class="dp-paso dp-paso-chico"><button type="button" data-menos="asistencias" aria-label="Menos">−</button><input type="number" name="asistencias" min="0" max="999" inputmode="numeric" placeholder="0"><button type="button" data-mas="asistencias" aria-label="Más">+</button></div></label>
                    <label class="dp-campo"><span class="dp-eti">Minutos jugados</span><input type="number" name="minutos" min="0" max="600" inputmode="numeric" placeholder="Ej: 90"></label>
                </div>
                <label class="dp-campo"><span class="dp-eti">Posición</span><input type="text" name="posicion" maxlength="40" placeholder="Ej: Delantero"></label>
            </div>

            {{-- Tiempo y distancia (lo hecho) --}}
            <div class="dp-medidas" data-solo-hecho>
                <div class="dp-campo">
                    <span class="dp-eti">Duración</span>
                    <div class="dp-duracion">
                        <label><input type="number" name="dur_h" min="0" max="48" inputmode="numeric" placeholder="0" aria-label="Horas"><small>h</small></label>
                        <label><input type="number" name="dur_m" min="0" max="59" inputmode="numeric" placeholder="0" aria-label="Minutos"><small>min</small></label>
                        <label><input type="number" name="dur_s" min="0" max="59" inputmode="numeric" placeholder="0" aria-label="Segundos"><small>s</small></label>
                    </div>
                </div>
                <label class="dp-campo" data-solo="distancia" hidden>
                    <span class="dp-eti">Distancia</span>
                    <span class="dp-con-unidad"><input type="number" name="distancia" min="0" step="0.01" inputmode="decimal" placeholder="0"><small data-unidad>km</small></span>
                </label>
                <p class="dp-ritmo" data-ritmo hidden></p>
                <div class="dp-kcal">
                    <label class="dp-kcal-fila">
                        <span class="dp-kcal-eti"><svg aria-hidden="true"><use href="#i-llama"/></svg> Calorías</span>
                        <span class="dp-con-unidad"><input type="number" name="calorias" min="1" max="20000" inputmode="numeric" placeholder="—"><small>kcal</small></span>
                    </label>
                    <p class="dp-kcal-nota" data-kcal-nota></p>
                </div>
            </div>

            <div class="dp-vueltas" data-vueltas hidden></div>

            {{-- Agendado: aviso --}}
            <label class="dp-campo" data-solo-plan hidden>
                <span class="dp-eti"><svg aria-hidden="true"><use href="#i-campana"/></svg> Aviso</span>
                <select name="aviso">
                    <option value="">Sin aviso</option>
                    @foreach (\App\Models\Event::AVISOS as $k => $n)<option value="{{ $k }}" @selected($k === 60)>{{ $n }}</option>@endforeach
                </select>
            </label>

            <label class="dp-campo"><span class="dp-eti">Nombre (opcional)</span><input type="text" name="title" maxlength="255" placeholder="Ej: Fondo largo"></label>
            <textarea name="notas" rows="2" maxlength="2000" placeholder="Notas: cómo te sentiste, qué mejorar… (opcional)" aria-label="Notas"></textarea>

            <p class="dp-error" data-error hidden></p>

            <footer class="dp-dlg-pie">
                <button type="button" class="dp-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Eliminar</button>
                <button type="button" class="boton" data-cerrar>Cancelar</button>
                <button type="submit" class="dp-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Nueva meta ================= --}}
    <dialog class="dp-dlg dp-dlg-chico" id="dp-dlg-meta" aria-labelledby="dp-meta-titulo">
        <form id="dp-form-meta" class="dp-form" novalidate>
            <header class="dp-dlg-cab">
                <h2 id="dp-meta-titulo">Nueva meta semanal</h2>
                <button type="button" class="dp-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <div class="dp-meta-frase">
                <span>Cada semana quiero hacer</span>
                <input type="number" name="meta" min="1" max="10000" required inputmode="numeric" value="3" aria-label="Cantidad" data-falta="Escribe la cantidad.">
                <select name="metrica" aria-label="Medida">
                    @foreach (\App\Models\SportGoal::METRICAS as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                </select>
                <span>de</span>
                <select name="sport" id="dp-meta-sport" aria-label="Deporte"><option value="">cualquier deporte</option></select>
            </div>
            <p class="dp-error" data-error hidden></p>
            <footer class="dp-dlg-pie">
                <button type="button" class="boton" data-cerrar>Cancelar</button>
                <button type="submit" class="dp-guardar">Crear meta</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Deporte propio ================= --}}
    <dialog class="dp-dlg dp-dlg-chico" id="dp-dlg-deporte" aria-labelledby="dp-deporte-titulo">
        <form id="dp-form-deporte" class="dp-form" novalidate>
            <header class="dp-dlg-cab">
                <h2 id="dp-deporte-titulo">Otro deporte</h2>
                <button type="button" class="dp-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <label class="dp-campo"><span class="dp-eti">Nombre</span><input type="text" name="nombre" maxlength="40" required placeholder="Ej: Escalada, Patinaje, Pádel" data-falta="Ponle un nombre al deporte."></label>
            <fieldset class="dp-tipos">
                <legend class="dp-eti">¿Qué quieres anotar?</legend>
                @foreach (\App\Support\Deportes::TIPOS as $k => $n)
                    <label><input type="radio" name="tipo" value="{{ $k }}" @checked($k === 'generico')><span><strong>{{ $n }}</strong><small>{{ ['distancia' => 'Tiempo, distancia y ritmo', 'equipo' => 'Partidos, marcador, goles y asistencias', 'generico' => 'Tiempo y notas'][$k] }}</small></span></label>
                @endforeach
            </fieldset>
            <p class="dp-error" data-error hidden></p>
            <footer class="dp-dlg-pie">
                <button type="button" class="boton" data-cerrar>Cancelar</button>
                <button type="submit" class="dp-guardar">Crear deporte</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Cronómetro en vivo ================= --}}
    <div class="dp-crono" id="dp-crono" hidden role="dialog" aria-modal="true" aria-label="Cronómetro">
        <header class="dp-crono-cab">
            <button type="button" class="dp-x" data-crono-minimizar aria-label="Minimizar"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
            <span class="dp-crono-estado" id="dp-crono-estado">Listo para empezar</span>
            <button type="button" class="dp-x" data-crono-descartar aria-label="Descartar"><svg aria-hidden="true"><use href="#i-basura"/></svg></button>
        </header>
        <div class="dp-crono-deportes" id="dp-crono-deportes" role="group" aria-label="Deporte"></div>
        <div class="dp-crono-reloj" id="dp-crono-reloj" aria-live="off">0:00<small>.0</small></div>
        <div class="dp-crono-kcal" id="dp-crono-kcal"><svg aria-hidden="true"><use href="#i-llama"/></svg><b>0</b> kcal</div>
        <div class="dp-crono-vuelta" id="dp-crono-vuelta"></div>
        <div class="dp-crono-botones">
            <button type="button" class="dp-crono-sec" data-crono-vuelta disabled><svg aria-hidden="true"><use href="#i-repetir"/></svg><span>Vuelta</span></button>
            <button type="button" class="dp-crono-play" data-crono-play aria-label="Empezar"><svg aria-hidden="true"><use href="#i-play"/></svg></button>
            <button type="button" class="dp-crono-sec" data-crono-terminar disabled><svg aria-hidden="true"><use href="#i-chulo"/></svg><span>Terminar</span></button>
        </div>
        <ol class="dp-crono-vueltas" id="dp-crono-vueltas"></ol>
    </div>
    <button type="button" class="dp-crono-pildora" id="dp-crono-pildora" hidden data-crono><i></i><span></span></button>

    @php($datosDp = [
        'hoy' => \App\Support\Zona::ahora()->toDateString(),
        'avisos' => \App\Models\Event::AVISOS,
    ])
    <script type="application/json" id="datos-dp">@json($datosDp)</script>
</div>
@endsection

@push('scripts')
    <script src="@v('/js/deporte.js')" defer></script>
@endpush
