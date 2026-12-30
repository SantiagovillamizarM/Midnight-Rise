@extends('layouts.app')

@section('title', 'Dinero')

@push('styles')
    <link rel="stylesheet" href="@v('/css/dinero.css')">
@endpush

@section('content')
<div class="dn">
    {{-- ================= Portada y mes ================= --}}
    <section class="dn-cab">
        <div class="dn-cab-txt">
            <p class="eyebrow"><span class="pulso"></span>Dinero<button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver el tutorial"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>
            <div class="dn-mes">
                <button type="button" data-mes="-1" aria-label="Mes anterior"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
                <h1 id="dn-titulo">&nbsp;</h1>
                <button type="button" data-mes="1" aria-label="Mes siguiente"><svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
            </div>
            <p class="sub" id="dn-resumen">&nbsp;</p>
        </div>
        <div class="dn-acciones">
            <button type="button" class="dn-btn gasto" data-nuevo="gasto"><svg aria-hidden="true"><use href="#i-menos"/></svg><span>Gasto</span></button>
            <button type="button" class="dn-btn ingreso" data-nuevo="ingreso"><svg aria-hidden="true"><use href="#i-sumar"/></svg><span>Ingreso</span></button>
            <button type="button" class="dn-btn icono" data-nuevo="transferencia" aria-label="Pasar entre cuentas" title="Pasar entre cuentas"><svg aria-hidden="true"><use href="#i-transferir"/></svg></button>
        </div>
    </section>

    {{-- Cifras del mes --}}
    <div class="dn-cifras" id="dn-cifras"></div>

    {{-- Cuentas --}}
    <section class="dn-cuentas-caja">
        <header class="dn-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-billetera"/></svg> Cuentas</h2>
            <button type="button" class="dn-mini" data-nueva-cuenta><svg aria-hidden="true"><use href="#i-sumar"/></svg> Cuenta</button>
        </header>
        <div class="dn-cuentas" id="dn-cuentas"></div>
    </section>

    {{-- Estrategias de ahorro (textos y cuentas en dinero-ahorro.js) --}}
    <section class="dn-bloque dn-ahorro">
        <header class="dn-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-bombillo"/></svg> Ahorra más</h2>
            <button type="button" class="dn-mini" data-ver-estrategias>Ver todas <svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
        </header>
        <div class="dn-salud" id="dn-salud"></div>
        <div class="dn-recos" id="dn-recos"></div>
        <div class="dn-sigo" id="dn-sigo" data-desplegable hidden></div>
    </section>

    <div class="dn-grid">
        {{-- En qué se va la plata --}}
        <section class="dn-bloque dn-dona-caja">
            <header class="dn-bloque-cab">
                <h2><svg aria-hidden="true"><use href="#i-grafica"/></svg> En qué se va</h2>
                <button type="button" class="dn-mini" data-categorias><svg aria-hidden="true"><use href="#i-ajustes"/></svg> Presupuestos</button>
            </header>
            <div class="dn-dona-fila">
                <div class="dn-dona">
                    <svg viewBox="0 0 120 120" id="dn-dona" aria-hidden="true"></svg>
                    <div class="dn-dona-txt"><small>Gastado</small><strong id="dn-dona-total">—</strong></div>
                </div>
                <ul class="dn-leyenda" id="dn-leyenda"></ul>
            </div>
        </section>

        {{-- Día a día --}}
        <section class="dn-bloque dn-diario-caja">
            <header class="dn-bloque-cab">
                <h2><svg aria-hidden="true"><use href="#i-calendario"/></svg> Día a día</h2>
            </header>
            <div class="dn-diario" id="dn-diario"></div>
            <div class="dn-diario-datos" id="dn-diario-datos"></div>
        </section>
    </div>

    <div class="dn-grid">
        {{-- Pagos fijos --}}
        <section class="dn-bloque">
            <header class="dn-bloque-cab">
                <h2><svg aria-hidden="true"><use href="#i-repetir"/></svg> Pagos fijos</h2>
                <button type="button" class="dn-mini" data-nuevo-fijo><svg aria-hidden="true"><use href="#i-sumar"/></svg> Pago fijo</button>
            </header>
            <ul class="dn-lista" id="dn-fijos"></ul>
        </section>

        {{-- Metas de ahorro --}}
        <section class="dn-bloque">
            <header class="dn-bloque-cab">
                <h2><svg aria-hidden="true"><use href="#i-alcancia"/></svg> Metas de ahorro</h2>
                <button type="button" class="dn-mini" data-nueva-meta><svg aria-hidden="true"><use href="#i-sumar"/></svg> Meta</button>
            </header>
            <div class="dn-metas" id="dn-metas"></div>
        </section>
    </div>

    {{-- Deudas --}}
    <section class="dn-bloque dn-deudas-caja">
        <header class="dn-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-mano"/></svg> Deudas y préstamos</h2>
            <button type="button" class="dn-mini" data-nueva-deuda><svg aria-hidden="true"><use href="#i-sumar"/></svg> Deuda</button>
        </header>
        <div class="dn-deudas" id="dn-deudas"></div>
    </section>

    {{-- Últimos meses --}}
    <section class="dn-bloque dn-meses-caja">
        <header class="dn-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-grafica"/></svg> Ingresos y gastos</h2>
            <div class="dn-leyenda-mini"><span class="ingreso">Ingresos</span><span class="gasto">Gastos</span></div>
        </header>
        <div class="dn-meses" id="dn-meses"></div>
    </section>

    {{-- Movimientos del mes --}}
    <section class="dn-movs-caja">
        <header class="dn-bloque-cab dn-movs-cab">
            <h2><svg aria-hidden="true"><use href="#i-nota"/></svg> Movimientos</h2>
            <div class="dn-filtros">
                <div class="dn-seg" role="group" aria-label="Tipo">
                    <button type="button" data-filtro="" aria-pressed="true">Todos</button>
                    <button type="button" data-filtro="gasto" aria-pressed="false">Gastos</button>
                    <button type="button" data-filtro="ingreso" aria-pressed="false">Ingresos</button>
                </div>
                <label class="dn-buscar"><svg aria-hidden="true"><use href="#i-buscar"/></svg><input type="search" id="dn-q" placeholder="Buscar" aria-label="Buscar movimientos"></label>
            </div>
        </header>
        <div id="dn-movs"></div>
    </section>

    {{-- ================= Movimiento ================= --}}
    <dialog class="dn-dlg" id="dn-dlg-mov" aria-labelledby="dn-mov-titulo">
        <form id="dn-form-mov" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-mov-titulo">Nuevo gasto</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <div class="dn-seg dn-seg-ancho dn-tipos" role="group" aria-label="Tipo">
                <button type="button" data-tipo="gasto">Gasto</button>
                <button type="button" data-tipo="ingreso">Ingreso</button>
                <button type="button" data-tipo="transferencia">Entre cuentas</button>
            </div>
            <label class="dn-monto"><span data-simbolo>$</span><input type="text" name="monto" inputmode="decimal" autocomplete="off" placeholder="0" required data-falta="Escribe el monto." data-monto></label>
            <div class="dn-campo" data-solo-cat>
                <span class="dn-eti">Categoría</span>
                <div class="dn-cats" data-cats></div>
            </div>
            <div class="dn-dos">
                <label class="dn-campo"><span class="dn-eti" data-cuenta-eti>Cuenta</span><select name="cuenta" data-cuentas></select></label>
                <label class="dn-campo" data-solo-transfer hidden><span class="dn-eti">Pasa a</span><select name="destino" data-cuentas></select></label>
                <label class="dn-campo"><span class="dn-eti">Fecha</span><input type="date" name="fecha" required></label>
            </div>
            <label class="dn-campo"><span class="dn-eti">Nota (opcional)</span><input type="text" name="nota" maxlength="120" placeholder="Ej: Almuerzo con amigos"></label>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie">
                <button type="button" class="dn-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button>
                <button type="submit" class="dn-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Cuenta ================= --}}
    <dialog class="dn-dlg dn-dlg-chico" id="dn-dlg-cuenta" aria-labelledby="dn-cuenta-titulo">
        <form id="dn-form-cuenta" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-cuenta-titulo">Nueva cuenta</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <label class="dn-campo"><span class="dn-eti">Nombre</span><input type="text" name="nombre" maxlength="40" required data-falta="Ponle un nombre a la cuenta." placeholder="Ej: Nequi, Bancolombia"></label>
            <div class="dn-campo">
                <span class="dn-eti">Tipo</span>
                <div class="dn-chips">
                    @foreach (\App\Models\MoneyAccount::TIPOS as $k => [$n, $ico])
                        <label><input type="radio" name="tipo" value="{{ $k }}" @checked($k === 'banco')><span><svg aria-hidden="true"><use href="#i-{{ $ico }}"/></svg>{{ $n }}</span></label>
                    @endforeach
                </div>
            </div>
            <label class="dn-campo"><span class="dn-eti" data-inicial-eti>Saldo actual</span><span class="dn-con-simbolo"><span data-simbolo>$</span><input type="text" name="inicial" inputmode="decimal" autocomplete="off" placeholder="0" data-monto data-negativo></span></label>
            <div class="dn-campo"><span class="dn-eti">Color</span><div class="dn-colores" data-colores="color"></div></div>
            <div class="dn-interruptor" data-archivar hidden>
                <div><strong>Archivar</strong><small>Se esconde de las listas, pero sus movimientos se quedan.</small></div>
                <button type="button" class="dn-switch" role="switch" aria-checked="false" data-switch="archivada" aria-label="Archivar"><i></i></button>
            </div>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie">
                <button type="button" class="dn-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button>
                <button type="submit" class="dn-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Categorías y presupuestos ================= --}}
    <dialog class="dn-dlg" id="dn-dlg-cats" aria-labelledby="dn-cats-titulo">
        <div class="dn-dlg-cuerpo">
            <header class="dn-dlg-cab">
                <h2 id="dn-cats-titulo">Categorías y presupuestos</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <p class="dn-ayuda">Ponle un tope mensual a las categorías de gasto: te avisamos al llegar al 80 % y si te pasas.</p>
            <div class="dn-seg dn-seg-ancho" role="group" aria-label="Tipo de categoría">
                <button type="button" data-cats-tipo="gasto" aria-pressed="true">Gastos</button>
                <button type="button" data-cats-tipo="ingreso" aria-pressed="false">Ingresos</button>
            </div>
            <ul class="dn-cats-lista" id="dn-cats-lista"></ul>
            <button type="button" class="dn-anadir" data-nueva-cat><svg aria-hidden="true"><use href="#i-sumar"/></svg> Nueva categoría</button>
            <label class="dn-campo dn-moneda"><span class="dn-eti">Moneda</span>
                <select id="dn-moneda" data-buscar="Moneda" data-pista="Busca por país, nombre o código">
@foreach (\App\Support\Dinero::MONEDAS as $region => $lista)
<optgroup label="{{ $region }}">@foreach ($lista as $cod => $m)<option value="{{ $cod }}" data-corto="{{ $cod }} · {{ $m[0] }}" data-s="{{ $cod }}" data-pais="{{ substr($cod, 0, 2) }}" data-busca="{{ $m[2] ?? '' }}" data-der="{{ $m[1] }}">{{ $m[0] }}</option>@endforeach</optgroup>
@endforeach
                </select>
                <small class="dn-ayuda">Cambia el símbolo; no convierte los montos que ya anotaste.</small>
            </label>
        </div>
    </dialog>

    {{-- ================= Categoría ================= --}}
    <dialog class="dn-dlg dn-dlg-chico" id="dn-dlg-cat" aria-labelledby="dn-cat-titulo">
        <form id="dn-form-cat" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-cat-titulo">Categoría</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <label class="dn-campo"><span class="dn-eti">Nombre</span><input type="text" name="nombre" maxlength="30" required data-falta="Ponle un nombre." placeholder="Ej: Mascotas"></label>
            <div class="dn-campo"><span class="dn-eti">Ícono</span><div class="dn-iconos" data-iconos></div></div>
            <div class="dn-campo"><span class="dn-eti">Color</span><div class="dn-colores" data-colores="color"></div></div>
            <label class="dn-campo" data-solo-gasto><span class="dn-eti">Presupuesto mensual (opcional)</span><span class="dn-con-simbolo"><span data-simbolo>$</span><input type="text" name="presupuesto" inputmode="decimal" autocomplete="off" placeholder="Sin tope" data-monto></span></label>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie">
                <button type="button" class="dn-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button>
                <button type="submit" class="dn-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Pago fijo ================= --}}
    <dialog class="dn-dlg" id="dn-dlg-fijo" aria-labelledby="dn-fijo-titulo">
        <form id="dn-form-fijo" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-fijo-titulo">Pago fijo</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <div class="dn-seg dn-seg-ancho" role="group" aria-label="Tipo">
                <button type="button" data-fijo-tipo="gasto" aria-pressed="true">Pago</button>
                <button type="button" data-fijo-tipo="ingreso" aria-pressed="false">Ingreso (salario…)</button>
            </div>
            <label class="dn-campo"><span class="dn-eti">Nombre</span><input type="text" name="nombre" maxlength="60" required data-falta="Ponle un nombre (ej. Arriendo)." placeholder="Ej: Arriendo, Netflix, Internet"></label>
            <label class="dn-monto dn-monto-chico"><span data-simbolo>$</span><input type="text" name="monto" inputmode="decimal" autocomplete="off" placeholder="0" required data-falta="Escribe el monto." data-monto></label>
            <div class="dn-dos">
                <label class="dn-campo"><span class="dn-eti">Próxima fecha</span><input type="date" name="fecha" required data-falta="Elige la próxima fecha."></label>
                <label class="dn-campo"><span class="dn-eti">Se repite</span><select name="frecuencia">@foreach (\App\Models\RecurringPayment::FRECUENCIAS as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
                <label class="dn-campo"><span class="dn-eti">Categoría</span><select name="categoria" data-cat-select></select></label>
                <label class="dn-campo"><span class="dn-eti">Cuenta</span><select name="cuenta" data-cuentas></select></label>
                <label class="dn-campo"><span class="dn-eti">Avisarme</span><select name="aviso"><option value="">Sin aviso</option>@foreach (\App\Models\RecurringPayment::AVISOS as $k => $n)<option value="{{ $k }}" @selected($k === 2)>{{ $n }}</option>@endforeach</select></label>
            </div>
            <div class="dn-interruptor">
                <div><strong>Anotarlo solo</strong><small>El día que toca se registra sin que hagas nada (ideal para débitos automáticos y suscripciones).</small></div>
                <button type="button" class="dn-switch" role="switch" aria-checked="false" data-switch="auto" aria-label="Anotarlo solo"><i></i></button>
            </div>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie">
                <button type="button" class="dn-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button>
                <button type="submit" class="dn-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Meta de ahorro ================= --}}
    <dialog class="dn-dlg dn-dlg-chico" id="dn-dlg-meta" aria-labelledby="dn-meta-titulo">
        <form id="dn-form-meta" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-meta-titulo">Meta de ahorro</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <label class="dn-campo"><span class="dn-eti">¿Para qué ahorras?</span><input type="text" name="nombre" maxlength="40" required data-falta="Ponle un nombre (ej. Viaje)." placeholder="Ej: Viaje, moto, fondo de emergencia"></label>
            <label class="dn-monto dn-monto-chico"><span data-simbolo>$</span><input type="text" name="meta" inputmode="decimal" autocomplete="off" placeholder="¿Cuánto?" required data-falta="Escribe cuánto quieres ahorrar." data-monto></label>
            <label class="dn-campo"><span class="dn-eti">¿Para cuándo? (opcional)</span><input type="date" name="fecha"></label>
            <div class="dn-campo"><span class="dn-eti">Color</span><div class="dn-colores" data-colores="color"></div></div>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie">
                <button type="button" class="dn-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button>
                <button type="submit" class="dn-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Aportar / abonar (mismo formulario) ================= --}}
    <dialog class="dn-dlg dn-dlg-chico" id="dn-dlg-aporte" aria-labelledby="dn-aporte-titulo">
        <form id="dn-form-aporte" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-aporte-titulo">Aportar</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <p class="dn-aporte-quien" data-quien></p>
            <div class="dn-seg dn-seg-ancho" role="group" aria-label="Aportar o retirar" data-solo-meta>
                <button type="button" data-retirar="0" aria-pressed="true">Aportar</button>
                <button type="button" data-retirar="1" aria-pressed="false">Retirar</button>
            </div>
            <label class="dn-monto"><span data-simbolo>$</span><input type="text" name="monto" inputmode="decimal" autocomplete="off" placeholder="0" required data-falta="Escribe el monto." data-monto></label>
            <div class="dn-dos">
                <label class="dn-campo"><span class="dn-eti" data-aporte-cuenta>Sale de</span><select name="cuenta" data-cuentas></select></label>
                <label class="dn-campo"><span class="dn-eti">Fecha</span><input type="date" name="fecha" required></label>
            </div>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie">
                <button type="button" class="dn-borrar" data-editar-meta hidden><svg aria-hidden="true"><use href="#i-lapiz"/></svg> Editar meta</button>
                <button type="button" class="dn-borrar" data-borrar-deuda hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar deuda</button>
                <button type="submit" class="dn-guardar">Guardar</button>
            </footer>
        </form>
    </dialog>

    {{-- ================= Deuda ================= --}}
    <dialog class="dn-dlg dn-dlg-chico" id="dn-dlg-deuda" aria-labelledby="dn-deuda-titulo">
        <form id="dn-form-deuda" novalidate>
            <header class="dn-dlg-cab">
                <h2 id="dn-deuda-titulo">Nueva deuda</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <div class="dn-seg dn-seg-ancho" role="group" aria-label="Tipo">
                <button type="button" data-deuda-tipo="debo" aria-pressed="true">Yo debo</button>
                <button type="button" data-deuda-tipo="medeben" aria-pressed="false">Me deben</button>
            </div>
            <label class="dn-campo"><span class="dn-eti" data-persona-eti>¿A quién?</span><input type="text" name="persona" maxlength="60" required data-falta="Escribe con quién es." placeholder="Ej: Mamá, banco, Juan"></label>
            <label class="dn-monto dn-monto-chico"><span data-simbolo>$</span><input type="text" name="monto" inputmode="decimal" autocomplete="off" placeholder="0" required data-falta="Escribe el monto." data-monto></label>
            <div class="dn-dos">
                <label class="dn-campo"><span class="dn-eti">Fecha límite (opcional)</span><input type="date" name="fecha"></label>
                <label class="dn-campo"><span class="dn-eti" data-deuda-cuenta>La plata entró a</span><select name="cuenta" data-cuentas data-opcional></select></label>
            </div>
            <label class="dn-campo"><span class="dn-eti">Nota (opcional)</span><input type="text" name="nota" maxlength="200" placeholder="Ej: Para la matrícula"></label>
            <p class="dn-error" data-error hidden></p>
            <footer class="dn-dlg-pie"><button type="submit" class="dn-guardar">Guardar</button></footer>
        </form>
    </dialog>

    {{-- ================= Estrategias de ahorro ================= --}}
    <dialog class="dn-dlg dn-dlg-ahorro" id="dn-dlg-ahorro" aria-labelledby="dn-ahorro-titulo">
        <div class="dn-dlg-cuerpo">
            <header class="dn-dlg-cab">
                <h2 id="dn-ahorro-titulo">Estrategias de ahorro</h2>
                <button type="button" class="dn-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
            </header>
            <div class="dn-grupos" id="dn-grupos" role="group" aria-label="Tipo de estrategia"></div>
            <ul class="dn-estrategias" id="dn-estrategias"></ul>
            <p class="dn-ayuda">Son cálculos con lo que has anotado y consejos generales. No reemplazan a un asesor financiero.</p>
        </div>
    </dialog>

    @php($datosDn = [
        'iconos' => \App\Support\Dinero::ICONOS,
        'colores' => \App\Support\Dinero::COLORES,
        'tiposCuenta' => collect(\App\Models\MoneyAccount::TIPOS)->map(fn ($t) => ['nombre' => $t[0], 'icono' => $t[1]]),
        'avisos' => \App\Models\RecurringPayment::AVISOS,
        'sinDecimales' => \App\Support\Dinero::SIN_DECIMALES,
        'simbolos' => \App\Support\Dinero::simbolos(),
    ])
    <script type="application/json" id="datos-dn">@json($datosDn)</script>
</div>
@endsection

@push('scripts')
    <script src="@v('/js/buscador.js')" defer></script>
    <script src="@v('/js/dinero-ahorro.js')" defer></script>
    <script src="@v('/js/dinero.js')" defer></script>
@endpush
