// Tus rutinas por grupos: cambiar de grupo, crear/editar grupos y elegir varias rutinas para eliminarlas o moverlas.
// Nada de esto recarga la página: se envía por detrás y solo se cambia lo que quedó distinto (ver "Guardar sin recargar").
(function empezar(primera = true) {
  const celda = document.getElementById('g-rutinas-celda');
  if (!celda) return;
  const paneles = [...celda.querySelectorAll('.g-panel')];
  const abierto = () => paneles.find((p) => !p.hidden);
  const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;

  // Pegar y Nueva llevan al grupo que se está viendo
  function enlaces() {
    const g = abierto()?.dataset.panel;
    celda.querySelectorAll('[data-con-grupo]').forEach((a) => { const u = a.getAttribute('href').split('?')[0]; a.setAttribute('href', g ? `${u}?grupo=${g}` : u); });
  }

  // ---------- Ver otro grupo ----------
  function ver(id) {
    const nuevo = paneles.find((p) => p.dataset.panel === id);
    if (!nuevo || nuevo === abierto()) return;
    const antes = celda.offsetHeight;
    paneles.forEach((p) => { p.hidden = p !== nuevo; p.classList.remove('entra'); });
    celda.querySelectorAll('[data-grupo]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.grupo === id));
    nuevo.classList.add('entra');
    limpiar();
    enlaces();
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) celda.animate([{ height: `${antes}px` }, { height: `${celda.offsetHeight}px` }], { duration: 350, easing: 'cubic-bezier(.2,.8,.2,1)' });
  }

  // ---------- Elegir varias ----------
  const boton = celda.querySelector('[data-elegir-rutinas]');
  const form = document.getElementById('g-varias');
  const mover = form.querySelector('[data-mover-a]');
  const casillas = () => [...abierto().querySelectorAll('.g-elegir input')];
  const elegidas = () => casillas().filter((c) => c.checked);
  const eligiendo = () => celda.classList.contains('eligiendo');

  function contar() {
    const n = elegidas().length;
    const todas = casillas().length;
    casillas().forEach((c) => c.closest('.g-rutina').classList.toggle('elegida', c.checked));
    form.querySelector('[data-cuantas]').textContent = n ? plural(n, 'elegida', 'elegidas') : todas ? 'Toca las que quieras' : 'No hay rutinas aquí';
    form.querySelector('[data-todas]').textContent = n && n === todas ? 'Ninguna' : 'Todas';
    form.querySelector('.g-eliminar').disabled = !n;
    if (mover) {
      mover.disabled = !n;
      mover.value = '';
      [...mover.options].forEach((o) => { o.hidden = o.disabled = !!o.value && o.value === abierto().dataset.panel; });
    }
  }
  function limpiar() {
    celda.querySelectorAll('.g-elegir input').forEach((c) => { c.checked = false; c.closest('.g-rutina').classList.remove('elegida'); });
    contar();
  }
  function modo(si) {
    celda.classList.toggle('eligiendo', si);
    form.inert = !si;
    form.setAttribute('aria-hidden', !si);
    boton.setAttribute('aria-pressed', si);
    boton.querySelector('span').textContent = si ? 'Listo' : 'Elegir';
    celda.querySelectorAll('.g-elegir input').forEach((c) => { c.tabIndex = si ? 0 : -1; });
    limpiar();
  }
  boton?.addEventListener('click', () => modo(!eligiendo()));
  celda.addEventListener('change', (e) => { if (e.target.closest('.g-elegir')) contar(); });

  celda.addEventListener('click', (e) => {
    const g = e.target.closest('[data-grupo]');
    if (g) return ver(g.dataset.grupo);
    const fila = e.target.closest('.g-rutina');
    if (!fila || !eligiendo() || e.target.closest('.g-elegir')) return;
    e.preventDefault(); // eligiendo, tocar la rutina la marca en vez de abrirla
    const c = fila.querySelector('.g-elegir input');
    c.checked = !c.checked;
    contar();
  });
  form.querySelector('[data-todas]').addEventListener('click', () => {
    const si = elegidas().length < casillas().length;
    casillas().forEach((c) => { c.checked = si; });
    contar();
  });

  function enviar(accion, grupo) {
    const f = form.querySelector(`[data-varias="${accion}"]`);
    f.querySelectorAll('[name="ids[]"]').forEach((x) => x.remove());
    f.elements.grupo.value = grupo;
    elegidas().forEach((c) => f.insertAdjacentHTML('beforeend', `<input type="hidden" name="ids[]" value="${+c.value}">`));
    f.requestSubmit();
  }
  mover?.addEventListener('change', () => { if (mover.value && elegidas().length) enviar('mover', mover.value); });
  form.querySelector('.g-eliminar').addEventListener('click', () => {
    const n = elegidas().length;
    if (n && confirm(`¿Eliminar ${plural(n, 'rutina', 'rutinas')}? Tus entrenos anteriores no se borran.`)) enviar('eliminar', abierto().dataset.panel);
  });

  // ---------- Crear o editar un grupo ----------
  const dlg = document.getElementById('g-grupo-dlg');
  if (dlg) {
    const [f, borrar] = dlg.querySelectorAll('form');
    const abrir = (g) => {
      f.action = g ? `/app/gym/grupos/${g.id}` : '/app/gym/grupos';
      f.elements._method.disabled = !g;
      f.elements.nombre.value = g?.nombre ?? '';
      f.querySelector('[type="submit"]').textContent = g ? 'Guardar' : 'Crear grupo';
      dlg.querySelector('h2').textContent = g ? 'Editar grupo' : 'Nuevo grupo';
      dlg.querySelector('[data-grupo-texto]').hidden = !!g;
      borrar.hidden = !g || paneles.length < 2; // siempre queda uno
      if (g) { borrar.action = `/app/gym/grupos/${g.id}`; borrar.dataset.pregunta = `¿Eliminar «${g.nombre}»${g.rutinas ? ` y ${g.rutinas === 1 ? 'su rutina' : `sus ${g.rutinas} rutinas`}` : ''}? Tus entrenos anteriores no se borran.`; }
      dlg.showModal();
      f.elements.nombre.focus();
    };
    celda.querySelector('[data-nuevo-grupo]').addEventListener('click', () => abrir(null));
    celda.querySelectorAll('[data-editar-grupo]').forEach((b) => b.addEventListener('click', () => abrir({ id: b.dataset.editarGrupo, nombre: b.dataset.nombre, rutinas: +b.dataset.rutinas })));
    dlg.querySelector('[data-cerrar]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    borrar.addEventListener('submit', (e) => { if (!confirm(borrar.dataset.pregunta)) e.preventDefault(); });
    dlg.addEventListener('submit', () => setTimeout(() => dlg.close(), 0));
  }

  // Sin internet la página guardada no sabe qué grupo se pidió: se abre aquí
  const pedido = primera && new URLSearchParams(location.search).get('grupo');
  if (pedido) ver(pedido);
  enlaces();
  contar();

  // ---------- Guardar sin recargar ----------
  // navegar.js avisa con 'mr-enviar' justo antes de enviar (después de sin-red.js, que se encarga si no hay internet)
  let ocupado = false;
  async function guardar(e) {
    e.preventDefault();
    if (ocupado) return;
    ocupado = true;
    celda.setAttribute('aria-busy', 'true');
    let doc;
    try {
      const r = await fetch(e.target.getAttribute('action'), { method: 'POST', body: e.detail.datos, credentials: 'same-origin', headers: { Accept: 'text/html' } });
      doc = r.ok ? new DOMParser().parseFromString(await r.text(), 'text/html') : null;
    } catch {
      ocupado = false;
      celda.removeAttribute('aria-busy');
      return window.MROff?.avisar('No hay conexión. Inténtalo otra vez.', true);
    }
    if (!celda.isConnected) return; // ya se fue a otra pantalla
    if (!doc?.getElementById('g-rutinas-celda')) return location.assign('/app/gym'); // venció la sesión o el grupo ya no existe
    cambiar(doc);
  }
  [celda, dlg].forEach((x) => x?.addEventListener('mr-enviar', guardar));

  /** Pone solo lo que cambió: esta celda, lo de hoy, la semana y la racha. Lo demás ni se entera. */
  function cambiar(doc) {
    const quieto = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const nueva = document.importNode(doc.getElementById('g-rutinas-celda'), true);
    const [alto, arriba] = [celda.offsetHeight, celda.getBoundingClientRect().top];
    const conFoco = celda.contains(document.activeElement) || !!dlg?.contains(document.activeElement);
    const raiz = document.documentElement;
    raiz.style.overflowAnchor = 'none'; // el lugar se cuida aquí, para que no salte si arriba cambia el alto

    for (const s of ['.g-hoy:not(#g-local)', '.g-orbita', '.g-celda-racha']) {
      const [viejo, otro] = [document.querySelector(s), doc.querySelector(s)];
      if (!viejo || !otro) continue;
      const n = document.importNode(otro, true);
      // Las llaves de los formularios y lo que ya se animó no cuentan como cambio
      const igual = (x) => { const c = x.cloneNode(true); c.hidden = false; c.querySelectorAll('[name="_token"]').forEach((t) => t.remove()); [c, ...c.querySelectorAll('.g-visto')].forEach((y) => y.classList.remove('g-visto', 'llega')); return c.textContent.replace(/\s+/g, ' ') + [...c.querySelectorAll('[style], a')].map((y) => y.getAttribute('style') + y.getAttribute('href')).join(); };
      if (igual(viejo) === igual(n)) continue;
      n.hidden = viejo.hidden;
      vistos(n);
      n.classList.add('llega');
      viejo.replaceWith(n);
    }
    vistos(nueva);
    nueva.classList.add('recien');
    // Si no se pudo (nombre repetido…), sigue a la vista el grupo en el que estaba
    const estaba = nueva.querySelector('.aviso') && abierto()?.dataset.panel;
    if (estaba && nueva.querySelector(`[data-panel="${estaba}"]`)) {
      nueva.querySelectorAll('.g-panel').forEach((p) => { p.hidden = p.dataset.panel !== estaba; });
      nueva.querySelectorAll('[data-grupo]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.grupo === estaba));
    }
    celda.replaceWith(nueva);
    const otroDlg = doc.getElementById('g-grupo-dlg');
    if (dlg && otroDlg) dlg.replaceWith(document.importNode(otroDlg, true));
    empezar(false);

    scrollBy({ top: nueva.getBoundingClientRect().top - arriba, behavior: 'instant' });
    requestAnimationFrame(() => { raiz.style.overflowAnchor = ''; });
    if (!quieto && nueva.offsetHeight !== alto) nueva.animate([{ height: `${alto}px` }, { height: `${nueva.offsetHeight}px` }], { duration: 350, easing: 'cubic-bezier(.2,.8,.2,1)' });
    if (conFoco) nueva.querySelector('[data-grupo][aria-pressed="true"]')?.focus({ preventScroll: true });
    const aviso = doc.querySelector('.g-inicio > .nota[role="status"]')?.textContent.trim();
    if (aviso) window.MROff?.avisar(aviso);
  }
  // Las gráficas ya se vieron: que no se vuelvan a dibujar desde cero
  function vistos(el) { [el, ...el.querySelectorAll('.g-mbarra, .g-racha, .g-vol')].forEach((x) => x.classList.add('g-visto')); }
})();
