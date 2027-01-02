@extends('layouts.app')

@section('title', 'Alimentación')

@push('styles')
    <link rel="stylesheet" href="@v('/css/alimentacion.css')">
@endpush

@section('content')
<div class="al">
    {{-- ================= Portada y día ================= --}}
    <section class="al-cab">
        <div class="al-cab-txt">
            <p class="eyebrow"><span class="pulso"></span>Alimentación<button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver el tutorial"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>
            <h1 id="al-titulo">Hoy</h1>
            <p class="sub" id="al-resumen">&nbsp;</p>
        </div>
        <div class="al-acciones">
            <div class="al-dia" role="group" aria-label="Día">
                <button type="button" data-dia="-1" aria-label="Día anterior"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
                <button type="button" class="al-dia-hoy" data-dia="0">Hoy</button>
                <button type="button" data-dia="1" aria-label="Día siguiente"><svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
            </div>
            <button type="button" class="al-meta-btn" data-abrir-meta><svg aria-hidden="true"><use href="#i-ajustes"/></svg><span>Mi meta</span></button>
        </div>
    </section>

    {{-- Invitación a calcular la meta (si aún no la configuró) --}}
    <div class="al-invita" id="al-invita" hidden data-desplegable>
        <span class="al-invita-icono"><svg aria-hidden="true"><use href="#i-bascula"/></svg></span>
        <div>
            <strong>Calcula cuánto deberías comer</strong>
            <p>Con tu edad, altura, peso y objetivo te damos una meta de calorías, proteína y agua.</p>
        </div>
        <button type="button" class="al-invita-btn" data-abrir-meta>Calcular</button>
    </div>

    <div class="al-top">
        {{-- Anillo de calorías + macros --}}
        <section class="al-bloque al-balance" aria-label="Calorías del día">
            <div class="al-anillo-caja">
                <svg class="al-anillo" viewBox="0 0 120 120" aria-hidden="true">
                    <circle class="al-anillo-pista" cx="60" cy="60" r="52"/>
                    <circle class="al-anillo-valor" id="al-anillo" cx="60" cy="60" r="52"/>
                </svg>
                <div class="al-anillo-txt">
                    <strong id="al-restan">—</strong>
                    <span id="al-restan-eti">kcal restantes</span>
                </div>
            </div>
            <div class="al-balance-der">
                <div class="al-ecuacion" id="al-ecuacion"></div>
                <div class="al-macros" id="al-macros"></div>
            </div>
        </section>

        {{-- Agua --}}
        <section class="al-bloque al-agua" aria-label="Agua">
            <header class="al-bloque-cab">
                <h2><svg aria-hidden="true"><use href="#i-gota"/></svg> Agua</h2>
                <span class="al-agua-num" id="al-agua-num"></span>
            </header>
            <div class="al-vasos" id="al-vasos"></div>
            <div class="al-agua-pie">
                <button type="button" class="al-agua-menos" data-agua="-1" aria-label="Quitar un vaso"><svg aria-hidden="true"><use href="#i-menos"/></svg></button>
                <button type="button" class="al-agua-mas" data-agua="1"><svg aria-hidden="true"><use href="#i-sumar"/></svg><span>Un vaso</span></button>
            </div>
        </section>
    </div>

    {{-- Comidas del día --}}
    <div class="al-comidas" id="al-comidas">
        @foreach ([['desayuno', 'Desayuno', 'sol'], ['almuerzo', 'Almuerzo', 'cubiertos'], ['cena', 'Cena', 'luna'], ['snack', 'Snacks', 'manzana']] as $i => [$clave, $nombre, $ico])
            <section class="al-comida" data-comida="{{ $clave }}" style="--n:{{ $i }}">
                <header class="al-comida-cab">
                    <span class="al-comida-icono"><svg aria-hidden="true"><use href="#i-{{ $ico }}"/></svg></span>
                    <h2>{{ $nombre }}</h2>
                    <span class="al-comida-kcal" data-kcal></span>
                    <button type="button" class="al-comida-menu" data-menu aria-label="Más opciones de {{ $nombre }}" aria-expanded="false"><svg aria-hidden="true"><use href="#i-mas"/></svg></button>
                    <div class="al-menu" data-menu-lista hidden>
                        <button type="button" data-repetir><svg aria-hidden="true"><use href="#i-repetir"/></svg> Lo mismo del día anterior</button>
                        <button type="button" data-guardar><svg aria-hidden="true"><use href="#i-disco"/></svg> Guardar como comida</button>
                    </div>
                </header>
                <ul class="al-items" data-items></ul>
                <button type="button" class="al-anadir" data-anadir><svg aria-hidden="true"><use href="#i-sumar"/></svg> Añadir</button>
            </section>
        @endforeach
    </div>

    {{-- Últimos 7 días --}}
    <section class="al-bloque al-semana">
        <header class="al-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-grafica"/></svg> Últimos 7 días</h2>
            <div class="al-seg" role="group" aria-label="Qué ver">
                <button type="button" data-ver="kcal" aria-pressed="true">Kcal</button>
                <button type="button" data-ver="proteina" aria-pressed="false">Proteína</button>
                <button type="button" data-ver="agua" aria-pressed="false">Agua</button>
            </div>
        </header>
        <div class="al-grafica" id="al-grafica"></div>
        <div class="al-stats" id="al-stats"></div>
    </section>

    {{-- ================= Añadir alimento ================= --}}
    <dialog class="al-dlg al-dlg-buscar" id="al-dlg" aria-labelledby="al-dlg-titulo">
        {{-- Paso 1: buscar --}}
        <div class="al-paso" data-paso="buscar">
            <header class="al-dlg-cab">
                <h2 id="al-dlg-titulo">Añadir</h2>
                <button type="button" class="al-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <label class="al-buscar">
                <svg aria-hidden="true"><use href="#i-buscar"/></svg>
                <input type="search" id="al-q" placeholder="Busca: arroz, 2 huevos, media arepa…" autocomplete="off" enterkeyhint="search">
            </label>
            <div class="al-pestanas" role="tablist" id="al-pestanas">
                <button type="button" role="tab" data-pestana="frecuentes" aria-selected="true">Frecuentes</button>
                <button type="button" role="tab" data-pestana="favoritos" aria-selected="false">Favoritos</button>
                <button type="button" role="tab" data-pestana="guardadas" aria-selected="false">Mis comidas</button>
                <button type="button" role="tab" data-pestana="propios" aria-selected="false">Mis alimentos</button>
            </div>
            <ul class="al-resultados" id="al-resultados"></ul>
            <footer class="al-buscar-pie">
                <button type="button" data-crear-alimento><svg aria-hidden="true"><use href="#i-sumar"/></svg> Crear alimento</button>
                <button type="button" data-rapido><svg aria-hidden="true"><use href="#i-rayo"/></svg> Registro rápido</button>
            </footer>
        </div>

        {{-- Paso 2: cuánto --}}
        <form class="al-paso al-detalle" data-paso="detalle" id="al-detalle" hidden novalidate>
            <header class="al-dlg-cab">
                <button type="button" class="al-x" data-atras aria-label="Volver"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
                <h2 data-detalle-titulo>Cuánto</h2>
                <button type="button" class="al-x al-fav" data-fav aria-pressed="false" aria-label="Favorito"><svg aria-hidden="true"><use href="#i-estrella"/></svg></button>
            </header>
            <h3 class="al-detalle-nombre" data-nombre></h3>
            <div class="al-cantidad">
                <button type="button" data-paso-cant="-1" aria-label="Menos"><svg aria-hidden="true"><use href="#i-menos"/></svg></button>
                <label><input type="number" name="cantidad" min="0.1" step="any" inputmode="decimal" required data-falta="Escribe cuánto comiste." aria-describedby="al-unidad"><small data-unidad id="al-unidad">g</small></label>
                <button type="button" data-paso-cant="1" aria-label="Más"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
            </div>
            <div class="al-porciones" data-porciones></div>
            <div class="al-vista" data-vista></div>
            <label class="al-campo" data-mover hidden>
                <span class="al-eti">Comida</span>
                <select name="comida">
                    <option value="desayuno">Desayuno</option><option value="almuerzo">Almuerzo</option><option value="cena">Cena</option><option value="snack">Snacks</option>
                </select>
            </label>
            <p class="al-error" data-error hidden></p>
            <footer class="al-dlg-pie">
                <button type="button" class="al-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Quitar</button>
                <button type="submit" class="al-guardar" data-guardar-txt>Añadir</button>
            </footer>
        </form>

        {{-- Registro rápido (sin alimento) --}}
        <form class="al-paso" data-paso="rapido" id="al-rapido" hidden novalidate>
            <header class="al-dlg-cab">
                <button type="button" class="al-x" data-atras aria-label="Volver"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
                <h2>Registro rápido</h2>
                <span></span>
            </header>
            <label class="al-campo"><span class="al-eti">¿Qué comiste?</span><input type="text" name="nombre" maxlength="80" required data-falta="Escribe qué comiste." placeholder="Ej: Almuerzo en la oficina"></label>
            <div class="al-dos">
                <label class="al-campo"><span class="al-eti" data-eti-kcal>Calorías</span><span class="al-con-unidad"><input type="number" name="kcal" min="0" max="20000" step="any" inputmode="numeric" required data-falta="Escribe las calorías."><small>kcal</small></span></label>
                <div class="al-campo">
                    <span class="al-eti">¿Cuántos?</span>
                    <div class="al-cuantos">
                        <button type="button" data-paso-rapido="-1" aria-label="Menos"><svg aria-hidden="true"><use href="#i-menos"/></svg></button>
                        <input type="number" name="cuantos" value="1" min="0.1" max="99" step="any" inputmode="decimal" required data-falta="Escribe cuántos." aria-label="¿Cuántos?">
                        <button type="button" data-paso-rapido="1" aria-label="Más"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
                    </div>
                </div>
            </div>
            <p class="al-vista-cuenta" data-total-rapido hidden data-desplegable></p>
            <div class="al-tres">
                <label class="al-campo"><span class="al-eti">Proteína</span><span class="al-con-unidad"><input type="number" name="proteina" min="0" step="any" inputmode="decimal" placeholder="0"><small>g</small></span></label>
                <label class="al-campo"><span class="al-eti">Carbos</span><span class="al-con-unidad"><input type="number" name="carbos" min="0" step="any" inputmode="decimal" placeholder="0"><small>g</small></span></label>
                <label class="al-campo"><span class="al-eti">Grasa</span><span class="al-con-unidad"><input type="number" name="grasa" min="0" step="any" inputmode="decimal" placeholder="0"><small>g</small></span></label>
            </div>
            <label class="al-campo" data-mover hidden>
                <span class="al-eti">Comida</span>
                <select name="comida">
                    <option value="desayuno">Desayuno</option><option value="almuerzo">Almuerzo</option><option value="cena">Cena</option><option value="snack">Snacks</option>
                </select>
            </label>
            <p class="al-error" data-error hidden></p>
            <footer class="al-dlg-pie">
                <button type="button" class="al-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Quitar</button>
                <button type="submit" class="al-guardar" data-guardar-txt>Añadir</button>
            </footer>
        </form>

        {{-- Crear alimento propio --}}
        <form class="al-paso" data-paso="crear" id="al-crear" hidden novalidate>
            <header class="al-dlg-cab">
                <button type="button" class="al-x" data-atras aria-label="Volver"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
                <h2>Nuevo alimento</h2>
                <span></span>
            </header>
            <label class="al-campo"><span class="al-eti">Nombre</span><input type="text" name="nombre" maxlength="60" required data-falta="Ponle un nombre." placeholder="Ej: Galletas de avena marca X"></label>
            <div class="al-campo">
                <span class="al-eti">La etiqueta dice: por cada…</span>
                <div class="al-dos">
                    <input type="number" name="base" min="0.1" step="any" value="100" inputmode="decimal" required data-falta="Escribe la cantidad." aria-label="Cantidad">
                    <select name="unidad" aria-label="Unidad"><option value="g">gramos</option><option value="ml">mililitros</option><option value="u">unidades</option></select>
                </div>
            </div>
            <div class="al-dos">
                <label class="al-campo"><span class="al-eti">Calorías</span><span class="al-con-unidad"><input type="number" name="kcal" min="0" step="any" inputmode="decimal" required data-falta="Escribe las calorías."><small>kcal</small></span></label>
                <label class="al-campo"><span class="al-eti">Proteína</span><span class="al-con-unidad"><input type="number" name="proteina" min="0" step="any" inputmode="decimal" placeholder="0"><small>g</small></span></label>
                <label class="al-campo"><span class="al-eti">Carbohidratos</span><span class="al-con-unidad"><input type="number" name="carbos" min="0" step="any" inputmode="decimal" placeholder="0"><small>g</small></span></label>
                <label class="al-campo"><span class="al-eti">Grasa</span><span class="al-con-unidad"><input type="number" name="grasa" min="0" step="any" inputmode="decimal" placeholder="0"><small>g</small></span></label>
            </div>
            <div class="al-campo">
                <span class="al-eti">Porción (opcional)</span>
                <div class="al-dos">
                    <input type="text" name="porcion" maxlength="40" placeholder="Ej: 1 paquete" aria-label="Nombre de la porción">
                    <span class="al-con-unidad"><input type="number" name="porcion_cantidad" min="0.1" step="any" inputmode="decimal" placeholder="Cantidad" aria-label="Cantidad de la porción"><small data-unidad-crear>g</small></span>
                </div>
            </div>
            <p class="al-error" data-error hidden></p>
            <footer class="al-dlg-pie"><button type="submit" class="al-guardar">Crear y usar</button></footer>
        </form>
    </dialog>

    {{-- ================= Guardar comida ================= --}}
    <dialog class="al-dlg al-dlg-chico" id="al-dlg-guardar" aria-labelledby="al-guardar-titulo">
        <form id="al-form-guardar" novalidate>
            <header class="al-dlg-cab">
                <h2 id="al-guardar-titulo">Guardar comida</h2>
                <button type="button" class="al-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <p class="al-ayuda" data-guardar-resumen></p>
            <label class="al-campo"><span class="al-eti">Nombre</span><input type="text" name="nombre" maxlength="60" required data-falta="Ponle un nombre." placeholder="Ej: Desayuno de siempre"></label>
            <p class="al-error" data-error hidden></p>
            <footer class="al-dlg-pie"><button type="submit" class="al-guardar">Guardar</button></footer>
        </form>
    </dialog>

    {{-- ================= Mi meta ================= --}}
    <dialog class="al-dlg al-dlg-meta" id="al-dlg-meta" aria-labelledby="al-meta-titulo">
        <form id="al-form-meta" novalidate>
            <header class="al-dlg-cab">
                <h2 id="al-meta-titulo">Mi meta</h2>
                <button type="button" class="al-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>

            <fieldset class="al-grupo">
                <legend>Tú</legend>
                <div class="al-seg al-seg-ancho" role="radiogroup" aria-label="Sexo">
                    @foreach (\App\Support\GymPerfil::SEXOS as $k => $n)
                        <label><input type="radio" name="sexo" value="{{ $k }}"><span>{{ $n }}</span></label>
                    @endforeach
                </div>
                <div class="al-tres">
                    <label class="al-campo"><span class="al-eti">Nacimiento</span><input type="date" name="nacimiento" data-falta="Escribe tu fecha de nacimiento."></label>
                    <label class="al-campo"><span class="al-eti">Altura</span><span class="al-con-unidad"><input type="number" name="altura" min="100" max="250" inputmode="numeric"><small>cm</small></span></label>
                    <label class="al-campo"><span class="al-eti">Peso</span><span class="al-con-unidad"><input type="number" name="peso" min="20" max="400" step="0.1" inputmode="decimal"><small>kg</small></span></label>
                </div>
            </fieldset>

            <fieldset class="al-grupo">
                <legend>Tu día (sin contar el ejercicio)</legend>
                <div class="al-tarjetas">
                    @foreach (\App\Support\Comidas::ACTIVIDAD as $k => [$n, $d])
                        <label><input type="radio" name="actividad" value="{{ $k }}"><span><strong>{{ $n }}</strong><small>{{ $d }}</small></span></label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="al-grupo">
                <legend>Tu objetivo</legend>
                <div class="al-tarjetas">
                    @foreach (\App\Support\Comidas::OBJETIVOS as $k => [$n, $d])
                        <label><input type="radio" name="objetivo" value="{{ $k }}"><span><strong>{{ $n }}</strong><small>{{ $d }}</small></span></label>
                    @endforeach
                </div>
            </fieldset>

            {{-- Resultado (se calcula mientras cambias los datos) --}}
            <div class="al-resultado" id="al-resultado"></div>

            <details class="al-mano">
                <summary><svg aria-hidden="true"><use href="#i-lapiz"/></svg> Ajustar a mano</summary>
                <p class="al-ayuda">Déjalo vacío para usar el cálculo automático.</p>
                <div class="al-dos">
                    <label class="al-campo"><span class="al-eti">Calorías</span><span class="al-con-unidad"><input type="number" name="kcal" min="800" max="6000" inputmode="numeric"><small>kcal</small></span></label>
                    <label class="al-campo"><span class="al-eti">Proteína</span><span class="al-con-unidad"><input type="number" name="proteina" min="10" max="500" inputmode="numeric"><small>g</small></span></label>
                    <label class="al-campo"><span class="al-eti">Carbohidratos</span><span class="al-con-unidad"><input type="number" name="carbos" min="0" max="1000" inputmode="numeric"><small>g</small></span></label>
                    <label class="al-campo"><span class="al-eti">Grasa</span><span class="al-con-unidad"><input type="number" name="grasa" min="10" max="400" inputmode="numeric"><small>g</small></span></label>
                    <label class="al-campo"><span class="al-eti">Agua</span><span class="al-con-unidad"><input type="number" name="agua" min="1" max="30" inputmode="numeric"><small>vasos</small></span></label>
                    <label class="al-campo"><span class="al-eti">Tamaño del vaso</span>
                        <select name="vaso_ml">@foreach ([200, 250, 300, 350, 500] as $ml)<option value="{{ $ml }}">{{ $ml }} ml</option>@endforeach</select>
                    </label>
                </div>
            </details>

            <div class="al-interruptor">
                <div><strong>Sumar el ejercicio</strong><small>Lo que quemas en Deporte y Gym se suma a lo que puedes comer ese día.</small></div>
                <button type="button" class="al-switch" role="switch" aria-checked="true" data-switch="ejercicio" aria-label="Sumar el ejercicio"><i></i></button>
            </div>
            <div class="al-interruptor">
                <div><strong>Recordarme tomar agua</strong><small data-aviso-agua-nota>Solo si vas atrasado con tus vasos.</small></div>
                <button type="button" class="al-switch" role="switch" aria-checked="false" data-switch="aviso_agua" aria-label="Recordarme tomar agua"><i></i></button>
            </div>
            <div class="al-aviso-agua" data-aviso-agua hidden data-desplegable>
                <label>Cada <select name="aviso_horas">@foreach ([1, 2, 3, 4] as $h)<option value="{{ $h }}">{{ $h }} h</option>@endforeach</select></label>
                <label>de <select name="aviso_desde">@for ($h = 5; $h <= 14; $h++)<option value="{{ $h }}">{{ \App\Models\Event::hora12(sprintf('%02d:00', $h)) }}</option>@endfor</select></label>
                <label>a <select name="aviso_hasta">@for ($h = 15; $h <= 24; $h++)<option value="{{ $h }}">{{ $h === 24 ? '12:00 a. m.' : \App\Models\Event::hora12(sprintf('%02d:00', $h)) }}</option>@endfor</select></label>
            </div>

            <p class="al-error" data-error hidden></p>
            <footer class="al-dlg-pie"><button type="submit" class="al-guardar">Guardar</button></footer>
        </form>
    </dialog>

    @php($datosAl = [
        'catalogo' => \App\Support\Comidas::catalogo(),
        'actividad' => collect(\App\Support\Comidas::ACTIVIDAD)->map(fn ($a) => $a[2]),
    ])
    <script type="application/json" id="datos-al">@json($datosAl)</script>
</div>
@endsection

@push('scripts')
    <script src="@v('/js/porciones.js')" defer></script>
    <script src="@v('/js/alimentacion.js')" defer></script>
@endpush
