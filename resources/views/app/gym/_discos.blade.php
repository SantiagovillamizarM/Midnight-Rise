{{-- Calculadora de discos (public/js/gym-discos.js). Funciona sin señal. --}}
<dialog id="discos" class="g-dialogo dsc" aria-labelledby="dsc-titulo">
    <header class="dsc-cabeza">
        <div>
            <h2 id="dsc-titulo">Calculadora de discos</h2>
            <small id="dsc-sub"></small>
        </div>
        <button type="button" class="ej-cerrar" data-dsc-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
    </header>

    <div class="dsc-series" id="dsc-series" role="group" aria-label="Series de hoy" hidden></div>

    <label class="dsc-peso">
        <span>Peso total</span>
        <input type="text" id="dsc-total" inputmode="decimal" autocomplete="off" placeholder="Ej: 80">
        <small>kg</small>
    </label>

    <div class="dsc-barra-dibujo" id="dsc-dibujo" aria-hidden="true"></div>
    <p class="dsc-resultado" id="dsc-resultado" role="status"></p>
    <div class="dsc-cerca" id="dsc-cerca" hidden></div>

    <details class="dsc-ajustes">
        <summary>Barra y discos de tu gym</summary>
        <p class="dsc-eti">Barra</p>
        <div class="dsc-chips" id="dsc-barras" role="radiogroup" aria-label="Peso de la barra"></div>
        <p class="dsc-eti">Discos que hay <small>(toca para quitar o poner)</small></p>
        <div class="dsc-chips" id="dsc-lista" role="group" aria-label="Discos disponibles"></div>
    </details>
</dialog>
