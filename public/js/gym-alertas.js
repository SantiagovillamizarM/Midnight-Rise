// Notificaciones de malos hábitos del gym (las reglas están en resources/data/gym-malos-habitos.json).
// Uso: MRAlertas.mostrar([{ id, nivel, titulo, mensaje, consejo }, ...])
window.MRAlertas = (() => {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const ICONO = { alto: 'alerta', medio: 'alerta', bajo: 'bombillo' };
  const NOMBRE = { alto: 'Cuidado', medio: 'Ojo', bajo: 'Tip' };
  let pila = null;

  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function contenedor() {
    if (!pila) {
      pila = document.createElement('div');
      pila.className = 'alertas';
      pila.setAttribute('aria-live', 'assertive');
      document.body.append(pila);
    }
    return pila;
  }

  function cerrar(el) {
    el.classList.add('saliendo');
    setTimeout(() => el.remove(), 250);
  }

  function una(a) {
    const el = document.createElement('div');
    el.className = `alerta nivel-${a.nivel}`;
    el.setAttribute('role', a.nivel === 'alto' ? 'alertdialog' : 'status');
    el.innerHTML = `
      <span class="alerta-icono"><svg aria-hidden="true"><use href="#i-${ICONO[a.nivel] || 'alerta'}"/></svg></span>
      <div class="alerta-cuerpo">
        <p class="alerta-nivel">${NOMBRE[a.nivel] || 'Aviso'}</p>
        <strong>${escapar(a.titulo)}</strong>
        <p>${escapar(a.mensaje)}</p>
        ${a.consejo ? `<p class="alerta-consejo"><b>Qué hacer:</b> ${escapar(a.consejo)}</p>` : ''}
        <div class="alerta-acciones">
          <button type="button" data-cerrar>Entendido</button>
          <button type="button" data-silenciar>No volver a mostrar</button>
        </div>
      </div>`;

    el.addEventListener('click', async (e) => {
      if (e.target.closest('[data-cerrar]')) cerrar(el);
      if (e.target.closest('[data-silenciar]')) {
        cerrar(el);
        try {
          await fetch(`/app/gym/alertas/${encodeURIComponent(a.id)}/silenciar`, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
          });
        } catch {}
      }
    });

    // Las de riesgo alto se quedan hasta que las cierre; las demás se van solas
    if (a.nivel !== 'alto') setTimeout(() => el.isConnected && cerrar(el), a.nivel === 'medio' ? 20000 : 12000);
    return el;
  }

  function mostrar(lista) {
    if (!lista?.length) return;
    const c = contenedor();
    lista.forEach((a) => c.prepend(una(a)));
    if (navigator.vibrate && lista.some((a) => a.nivel === 'alto')) navigator.vibrate([80, 60, 80]);
  }

  return { mostrar };
})();
