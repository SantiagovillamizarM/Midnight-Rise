    {{-- Avisos en este dispositivo (lo maneja avisos.js) --}}
    <section class="rec-avisos" id="avisos" data-estado="cargando" aria-live="polite">
        <span class="icono"><svg aria-hidden="true"><use href="#i-campana"/></svg></span>
        <div class="rec-avisos-txt">
            <strong data-titulo>Avisos</strong>
            <p data-texto>Revisando…</p>
        </div>
        <div class="rec-avisos-botones">
            <button type="button" class="rec-avisos-activar" data-activar hidden>Activar</button>
            <button type="button" class="rec-avisos-sec" data-probar hidden>Probar</button>
            <button type="button" class="rec-avisos-sec" data-quitar hidden>Desactivar</button>
            <button type="button" class="rec-avisos-sec" data-flotante aria-pressed="false" hidden
                    title="Una ventanita que se queda encima de todo (juegos, otros programas) y te muestra el recordatorio cuando llega su hora"><svg aria-hidden="true"><use href="#i-campana"/></svg><span>Ventana flotante</span></button>
            <button type="button" class="rec-avisos-sec rec-avisos-sonido" data-sonido aria-expanded="false" aria-controls="rec-sonido"><svg aria-hidden="true"><use href="#i-ajustes"/></svg><span>Ajustes</span></button>
        </div>
    </section>
    {{-- Grupos de avisos (recordatorios, gym) y cómo suenan (lo maneja avisos.js) --}}
    <section class="rec-sonido" id="rec-sonido" aria-label="Ajustes de los avisos" data-desplegable hidden></section>
