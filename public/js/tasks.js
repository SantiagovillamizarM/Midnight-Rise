// Recordatorios: habla con la API de Laravel (/api/tasks).
// Se agrupan por fecha según la hora de este celular/PC: vencidos, hoy, mañana, próximos y sin fecha.
(() => {
  const form = document.getElementById('task-form');
  const input = document.getElementById('task-input');
  const list = document.getElementById('task-list');
  const empty = document.getElementById('empty');
  const status = document.getElementById('status');
  const hecho = document.getElementById('hecho');
  const counter = document.getElementById('counter');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const REPETIR = JSON.parse(document.getElementById('datos-rec').textContent).repetir;

  let tasks = [];
  let editando = null; // id del que está abierto para editar
  let posponiendo = null; // id con el menú de posponer abierto
  let verHechos = false;
  const nuevo = { fecha: null, hora: null, repeat: null, important: false };

  // ---------- Utilidades ----------
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const dos = (n) => String(n).padStart(2, '0');
  const ymd = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const masDias = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return ymd(d); };
  const hoy = () => ymd(new Date());
  const ahoraHM = () => { const d = new Date(); return `${dos(d.getHours())}:${dos(d.getMinutes())}`; };
  const fechaDe = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };

  function textoHora(h) {
    const [hh, mm] = h.split(':').map(Number);
    return new Date(2000, 0, 1, hh, mm).toLocaleTimeString('es-CO', { hour: 'numeric', minute: '2-digit' });
  }

  function textoFecha(f) {
    const dias = Math.round((fechaDe(f) - fechaDe(hoy())) / 864e5);
    if (dias === 0) return 'Hoy';
    if (dias === 1) return 'Mañana';
    if (dias === -1) return 'Ayer';
    const d = fechaDe(f);
    if (dias > 1 && dias < 7) return d.toLocaleDateString('es-CO', { weekday: 'long' }).replace(/^./, (c) => c.toUpperCase());
    const opciones = { day: 'numeric', month: 'short', ...(d.getFullYear() !== new Date().getFullYear() ? { year: 'numeric' } : {}) };
    return d.toLocaleDateString('es-CO', { weekday: 'short', ...opciones });
  }

  const vencido = (t) => !t.done && t.fecha && (t.fecha < hoy() || (t.fecha === hoy() && t.hora && t.hora < ahoraHM()));

  function grupo(t) {
    if (t.done) return 'hechos';
    if (!t.fecha) return 'sin';
    if (vencido(t)) return 'vencidos';
    if (t.fecha === hoy()) return 'hoy';
    if (t.fecha === masDias(1)) return 'manana';
    return 'proximos';
  }
  const GRUPOS = [['vencidos', 'Vencidos'], ['hoy', 'Hoy'], ['manana', 'Mañana'], ['proximos', 'Próximos'], ['sin', 'Sin fecha'], ['hechos', 'Hechos']];

  // Por fecha y hora (los de todo el día primero), luego importantes, luego los más nuevos
  function ordenar(a, b) {
    if (a.done !== b.done) return a.done - b.done;
    if (a.done) return String(b.done_at).localeCompare(String(a.done_at));
    const fa = (a.fecha ?? '9999') + (a.hora ?? '');
    const fb = (b.fecha ?? '9999') + (b.hora ?? '');
    return fa.localeCompare(fb) || b.important - a.important || String(b.created_at).localeCompare(String(a.created_at));
  }

  // ---------- API ----------
  async function api(method, url, body) {
    const res = await fetch(url, {
      method,
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: body ? JSON.stringify(body) : undefined,
    });
    if (res.status === 401) {
      location.href = '/app/entrar'; // la sesión se cerró
      throw new Error('Sin sesión');
    }
    if (res.status === 419) {
      location.reload(); // token vencido: se recarga
      throw new Error('Sesión expirada');
    }
    if (res.status === 422) throw Object.assign(new Error('Datos'), { mensaje: Object.values((await res.json()).errors ?? {})[0]?.[0] });
    if (!res.ok) throw new Error(`Error ${res.status}`);
    return res.status === 204 ? null : res.json();
  }

  function showStatus(msg) {
    status.textContent = msg;
    status.hidden = !msg;
  }

  // Aviso de abajo ("Hecho", "Eliminado"…), con "Deshacer" si se puede
  let relojHecho = null;
  let deshacer = null;
  function avisarHecho(msg, alDeshacer = null) {
    clearTimeout(relojHecho);
    deshacer = alDeshacer;
    hecho.innerHTML = msg ? `<span>${escapar(msg)}</span>${alDeshacer ? '<button type="button" data-deshacer>Deshacer</button>' : ''}` : '';
    hecho.hidden = !msg;
    hecho.classList.remove('sale');
    if (msg) relojHecho = setTimeout(cerrarAviso, alDeshacer ? 6000 : 3500);
  }
  function cerrarAviso() {
    hecho.classList.add('sale');
    relojHecho = setTimeout(() => { hecho.hidden = true; deshacer = null; }, 250);
  }
  hecho.addEventListener('click', (e) => {
    if (!e.target.closest('[data-deshacer]') || !deshacer) return;
    const f = deshacer;
    deshacer = null;
    cerrarAviso();
    f();
  });

  const cuandoTexto = (t) => (t.fecha ? textoFecha(t.fecha) + (t.hora ? ' · ' + textoHora(t.hora) : '') : '');
  const POSPONER = [['10m', '10 min'], ['1h', '1 hora'], ['3h', '3 horas'], ['manana', 'Mañana 9:00']];

  // ---------- Dibujar ----------
  function meta(t) {
    const partes = [];
    if (t.fecha) partes.push(`<span class="rec-cuando">${icono(t.hora ? 'reloj' : 'calendario')}${escapar(textoFecha(t.fecha))}${t.hora ? ' · ' + escapar(textoHora(t.hora)) : ''}</span>`);
    if (t.repeat) partes.push(`<span>${icono('repetir')}${escapar(REPETIR[t.repeat] ?? '')}</span>`);
    if (t.notes) partes.push(`<span class="rec-nota-icono">${icono('apunte')}Nota</span>`);
    return partes.length ? `<span class="task-meta">${partes.join('')}</span>` : '';
  }

  function editor(t) {
    const opciones = Object.entries(REPETIR).map(([k, n]) => `<option value="${k}" ${t.repeat === k ? 'selected' : ''}>${escapar(n)}</option>`).join('');
    return `
      <form class="rec-editor" data-id="${t.id}">
        <input type="text" name="title" value="${escapar(t.title)}" maxlength="255" required aria-label="Recordatorio">
        <textarea name="notes" rows="2" maxlength="2000" placeholder="Nota (opcional)" aria-label="Nota">${escapar(t.notes ?? '')}</textarea>
        <div class="rec-editor-fila">
          <label>Fecha <input type="date" name="fecha" value="${t.fecha ?? ''}"></label>
          <label>Hora <input type="time" name="hora" value="${t.hora ?? ''}"></label>
          <label>Repetir <select name="repeat"><option value="">No</option>${opciones}</select></label>
        </div>
        <div class="rec-editor-pie">
          <button type="button" class="rec-borrar" data-borrar>${icono('basura')} Eliminar</button>
          <button type="button" class="boton" data-cancelar>Cancelar</button>
          <button type="submit" class="rec-guardar">Guardar</button>
        </div>
      </form>`;
  }

  const puedePosponer = (t) => !t.done && !!t.fecha;

  function menuPosponer(t) {
    return `
      <div class="rec-posponer" role="group" aria-label="Posponer «${escapar(t.title)}»">
        <span>${icono('reloj')} Posponer</span>
        ${POSPONER.map(([k, n]) => `<button type="button" data-posponer="${k}">${n}</button>`).join('')}
      </div>`;
  }

  function item(t) {
    const clases = ['task', t.done && 'done', vencido(t) && 'vencido', t.important && 'importante'].filter(Boolean).join(' ');
    return `
      <li class="${clases}" data-id="${t.id}">
        <div class="task-fondo" aria-hidden="true">
          <span class="fondo-hecho">${icono('chulo')} ${t.done ? 'Pendiente' : 'Hecho'}</span>
          <span class="fondo-acciones">
            ${puedePosponer(t) ? `<button type="button" tabindex="-1" data-abrir-posponer>${icono('reloj')}Posponer</button>` : ''}
            <button type="button" tabindex="-1" data-borrar>${icono('basura')}Eliminar</button>
          </span>
        </div>
        <div class="task-frente">
          <button type="button" class="check" data-check aria-label="${t.done ? 'Marcar como pendiente' : t.repeat ? 'Hecho (pasa a la próxima fecha)' : 'Marcar como hecho'}">${icono('chulo')}</button>
          <button type="button" class="task-cuerpo" data-editar aria-expanded="${editando === t.id}">
            <span class="title">${escapar(t.title)}</span>${meta(t)}
          </button>
          ${puedePosponer(t) ? `<button type="button" class="rec-icono-item rec-posponer-item" data-abrir-posponer aria-expanded="${posponiendo === t.id}" aria-label="Posponer" title="Posponer">${icono('reloj')}</button>` : ''}
          <button type="button" class="rec-icono-item rec-estrella-item" data-estrella aria-pressed="${t.important}" aria-label="Importante" title="Importante">${icono('estrella')}</button>
        </div>
        ${posponiendo === t.id ? menuPosponer(t) : ''}
        ${editando === t.id ? editor(t) : ''}
      </li>`;
  }

  function render() {
    tasks.sort(ordenar);
    const porGrupo = Object.groupBy ? Object.groupBy(tasks, grupo) : tasks.reduce((m, t) => ((m[grupo(t)] ??= []).push(t), m), {});
    list.innerHTML = GRUPOS.filter(([k]) => porGrupo[k]?.length).map(([k, nombre]) => {
      const lista = `<ul class="tareas">${porGrupo[k].map(item).join('')}</ul>`;
      const titulo = `${nombre} <small>${porGrupo[k].length}</small>`;
      return k === 'hechos'
        ? `<details class="rec-grupo rec-hechos" ${verHechos ? 'open' : ''}><summary class="seccion">${titulo}</summary>${lista}</details>`
        : `<section class="rec-grupo rec-${k}"><h2 class="seccion">${titulo}</h2>${lista}</section>`;
    }).join('');

    const pendientes = tasks.filter((t) => !t.done);
    const vencidos = pendientes.filter(vencido).length;
    const paraHoy = pendientes.filter((t) => t.fecha === hoy()).length;
    counter.textContent = !tasks.length ? 'Aún no tienes recordatorios.'
      : !pendientes.length ? 'Todo al día. Buen trabajo.'
      : [`${pendientes.length} pendiente${pendientes.length === 1 ? '' : 's'}`,
         vencidos && `${vencidos} vencido${vencidos === 1 ? '' : 's'}`,
         paraHoy && `${paraHoy} para hoy`].filter(Boolean).join(' · ');
    empty.hidden = tasks.length > 0;
  }

  // ---------- Acciones ----------
  async function load() {
    if (editando) return; // no se pierde lo que está escribiendo
    try {
      tasks = await api('GET', '/api/tasks');
      showStatus('');
      render();
    } catch {
      showStatus('No se pudo conectar. Revisa tu internet.');
    }
  }

  function reemplazar(t) {
    const i = tasks.findIndex((x) => x.id === t.id);
    if (i >= 0) tasks[i] = t;
    else tasks.push(t);
  }

  async function cambiar(t, datos, error = 'No se pudo guardar el cambio.') {
    try {
      const r = await api('PATCH', `/api/tasks/${t.id}`, datos);
      reemplazar(r);
      render();
      return r;
    } catch (e) {
      showStatus(e.mensaje || error);
      return null;
    }
  }

  // Completar (o volver a pendiente), con "Deshacer"
  async function completar(t) {
    const antes = { fecha: t.fecha, hora: t.hora };
    const r = await cambiar(t, { done: !t.done });
    if (!r) return;
    if (r.repetido) {
      avisarHecho(`Listo. Se repite: ${cuandoTexto(r)}`, () => cambiar(r, antes, 'No se pudo deshacer.'));
    } else if (r.done) {
      avisarHecho('Hecho.', () => cambiar(r, { done: false }, 'No se pudo deshacer.'));
    }
  }

  // Eliminar: desaparece al instante y se borra de verdad a los segundos (si no se deshace)
  const porBorrar = new Map(); // id → { t, reloj }
  function borrarDeVerdad(id) {
    const p = porBorrar.get(id);
    if (!p) return;
    clearTimeout(p.reloj);
    porBorrar.delete(id);
    fetch(`/api/tasks/${id}`, { method: 'DELETE', keepalive: true, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
      .then((r) => { if (!r.ok && r.status !== 404) throw new Error(); })
      .catch(() => { tasks.push(p.t); render(); showStatus('No se pudo eliminar.'); });
  }
  function eliminar(t) {
    tasks = tasks.filter((x) => x.id !== t.id);
    if (editando === t.id) editando = null;
    render();
    porBorrar.set(t.id, { t, reloj: setTimeout(() => borrarDeVerdad(t.id), 6000) });
    avisarHecho(`Eliminado: ${t.title}`, () => {
      const p = porBorrar.get(t.id);
      if (!p) return;
      clearTimeout(p.reloj);
      porBorrar.delete(t.id);
      tasks.push(p.t);
      render();
    });
  }
  // Si cierra la app antes de tiempo, se borra igual
  addEventListener('pagehide', () => [...porBorrar.keys()].forEach(borrarDeVerdad));

  async function posponer(t, cuanto) {
    posponiendo = null;
    try {
      const antes = { fecha: t.fecha, hora: t.hora };
      const r = await api('POST', `/api/tasks/${t.id}/posponer`, { cuanto });
      reemplazar(r);
      render();
      avisarHecho(`Pospuesto: ${cuandoTexto(r)}`, () => cambiar(r, antes, 'No se pudo deshacer.'));
    } catch (e) {
      render();
      showStatus(e.mensaje || 'No se pudo posponer.');
    }
  }

  list.addEventListener('click', async (ev) => {
    if (recienDeslizado) { ev.preventDefault(); ev.stopPropagation(); return; }
    const li = ev.target.closest('li[data-id]');
    if (!li) return;
    const t = tasks.find((x) => x.id === +li.dataset.id);
    if (!t) return;

    if (ev.target.closest('[data-check]')) return completar(t);
    if (ev.target.closest('[data-abrir-posponer]')) {
      posponiendo = posponiendo === t.id ? null : t.id;
      editando = null;
      render();
      list.querySelector(`li[data-id="${t.id}"] [data-posponer]`)?.focus();
      return;
    }
    if (ev.target.closest('[data-posponer]')) return posponer(t, ev.target.closest('[data-posponer]').dataset.posponer);
    if (ev.target.closest('[data-estrella]')) return cambiar(t, { important: !t.important });
    if (ev.target.closest('[data-editar]')) {
      editando = editando === t.id ? null : t.id;
      posponiendo = null;
      render();
      list.querySelector(`.rec-editor[data-id="${t.id}"] [name=title]`)?.focus();
      return;
    }
    if (ev.target.closest('[data-cancelar]')) {
      editando = null;
      return render();
    }
    if (ev.target.closest('[data-borrar]')) return eliminar(t);
  });

  // ---------- Deslizar (celular) ----------
  // Derecha: hecho. Izquierda: muestra Posponer y Eliminar; hasta el fondo: elimina.
  const ACCIONES = 172; // ancho de los botones de atrás
  let gesto = null;
  let abierto = null; // li con los botones de atrás a la vista
  let recienDeslizado = false;

  function mover(li, x, animar) {
    const frente = li.querySelector('.task-frente');
    frente.style.transition = animar ? 'transform .32s cubic-bezier(.2, .8, .2, 1)' : 'none';
    frente.style.transform = x ? `translateX(${x}px)` : '';
    li.dataset.lado = x > 0 ? 'hecho' : x < 0 ? 'acciones' : '';
  }
  function cerrarAcciones() {
    if (abierto?.isConnected) mover(abierto, 0, true);
    abierto = null;
  }

  list.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'mouse' || e.button) return;
    const frente = e.target.closest('.task-frente');
    if (abierto && (!frente || frente.closest('li') !== abierto) && !e.target.closest('.fondo-acciones')) cerrarAcciones();
    if (!frente) return;
    const li = frente.closest('li');
    if (editando === +li.dataset.id) return;
    gesto = { li, x: e.clientX, y: e.clientY, base: li === abierto ? -ACCIONES : 0, dx: 0, activo: false, id: e.pointerId };
  });

  list.addEventListener('pointermove', (e) => {
    if (!gesto || e.pointerId !== gesto.id) return;
    const dx = e.clientX - gesto.x, dy = e.clientY - gesto.y;
    if (!gesto.activo) {
      if (Math.abs(dy) > 10 && Math.abs(dy) > Math.abs(dx)) { gesto = null; return; } // está haciendo scroll
      if (Math.abs(dx) < 12) return;
      gesto.activo = true;
      gesto.li.querySelector('.task-frente').setPointerCapture(e.pointerId);
      gesto.li.classList.add('deslizando');
    }
    const ancho = gesto.li.offsetWidth;
    let x = gesto.base + dx;
    // Más allá del final cuesta (resistencia), como en las apps nativas
    if (x > ancho * 0.5) x = ancho * 0.5 + (x - ancho * 0.5) * 0.5;
    gesto.dx = Math.max(-ancho, Math.min(ancho, x));
    mover(gesto.li, gesto.dx, false);
    const pasa = gesto.dx > ancho * 0.32 || gesto.dx < -ancho * 0.62;
    if (pasa !== gesto.li.classList.contains('pasa')) {
      gesto.li.classList.toggle('pasa', pasa);
      navigator.vibrate?.(8);
    }
  });

  function soltarGesto(e) {
    if (!gesto || e.pointerId !== gesto.id) return;
    const { li, dx, activo } = gesto;
    gesto = null;
    if (!activo) return;
    li.classList.remove('deslizando', 'pasa');
    recienDeslizado = true;
    setTimeout(() => { recienDeslizado = false; }, 60);
    const t = tasks.find((x) => x.id === +li.dataset.id);
    const ancho = li.offsetWidth;
    if (!t) return;

    if (dx > ancho * 0.32) {
      mover(li, ancho, true);
      abierto = null;
      setTimeout(() => completar(t), 220);
    } else if (dx < -ancho * 0.62) {
      mover(li, -ancho, true);
      abierto = null;
      li.classList.add('saliendo');
      setTimeout(() => eliminar(t), 260);
    } else if (dx < -56) {
      mover(li, -ACCIONES, true);
      abierto = li;
    } else {
      mover(li, 0, true);
      if (abierto === li) abierto = null;
    }
  }
  list.addEventListener('pointerup', soltarGesto);
  list.addEventListener('pointercancel', (e) => {
    if (gesto?.activo) { mover(gesto.li, 0, true); gesto.li.classList.remove('deslizando', 'pasa'); }
    gesto = null;
  });

  list.addEventListener('toggle', (ev) => {
    if (ev.target.matches('.rec-hechos')) verHechos = ev.target.open;
  }, true);

  list.addEventListener('submit', async (ev) => {
    const f = ev.target.closest('.rec-editor');
    if (!f) return;
    ev.preventDefault();
    const t = tasks.find((x) => x.id === +f.dataset.id);
    const datos = {
      title: f.title.value.trim(),
      notes: f.notes.value.trim() || null,
      fecha: f.fecha.value || null,
      hora: f.hora.value || null,
      repeat: f.repeat.value || null,
    };
    editando = null;
    if (!(await cambiar(t, datos))) editando = t.id;
    render();
  });

  // ---------- Nuevo ----------
  const chips = [...form.querySelectorAll('[data-cuando]')];
  const nuevaFecha = document.getElementById('nueva-fecha');
  const nuevaHora = document.getElementById('nueva-hora');
  const nuevaRepetir = document.getElementById('nueva-repetir');
  const nuevaImportante = document.getElementById('nueva-importante');

  function pintarNuevo() {
    const cuando = nuevo.fecha === hoy() ? 'hoy' : nuevo.fecha === masDias(1) ? 'manana' : nuevo.fecha ? 'otra' : '';
    chips.forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.cuando === cuando)));
    nuevaFecha.value = nuevo.fecha ?? '';
    nuevaFecha.closest('label').classList.toggle('activo', cuando === 'otra');
    nuevaHora.value = nuevo.hora ?? '';
    nuevaHora.closest('label').classList.toggle('activo', !!nuevo.hora);
    nuevaRepetir.value = nuevo.repeat ?? '';
    nuevaRepetir.classList.toggle('activo', !!nuevo.repeat);
    nuevaImportante.setAttribute('aria-pressed', String(nuevo.important));
  }

  form.addEventListener('click', (ev) => {
    const c = ev.target.closest('[data-cuando]');
    if (c) {
      nuevo.fecha = c.dataset.cuando === 'hoy' ? hoy() : c.dataset.cuando === 'manana' ? masDias(1) : null;
      if (!nuevo.fecha) { nuevo.hora = null; nuevo.repeat = null; }
      pintarNuevo();
    }
    if (ev.target.closest('#nueva-importante')) {
      nuevo.important = !nuevo.important;
      pintarNuevo();
    }
  });
  nuevaFecha.addEventListener('change', () => { nuevo.fecha = nuevaFecha.value || null; pintarNuevo(); });
  nuevaHora.addEventListener('change', () => { nuevo.hora = nuevaHora.value || null; if (nuevo.hora && !nuevo.fecha) nuevo.fecha = hoy(); pintarNuevo(); });
  nuevaRepetir.addEventListener('change', () => { nuevo.repeat = nuevaRepetir.value || null; if (nuevo.repeat && !nuevo.fecha) nuevo.fecha = hoy(); pintarNuevo(); });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const title = input.value.trim();
    if (!title) return;
    try {
      const task = await api('POST', '/api/tasks', { title, ...nuevo });
      tasks.push(task);
      input.value = '';
      Object.assign(nuevo, { fecha: null, hora: null, repeat: null, important: false });
      pintarNuevo();
      showStatus('');
      render();
    } catch (err) {
      showStatus(err.mensaje || 'No se pudo guardar el recordatorio.');
    }
  });

  // Al volver a la app (por ejemplo, después de usarla en el PC) recarga; cada minuto, los vencidos
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') load();
  });
  setInterval(() => { if (!editando && !posponiendo && !gesto && !abierto && document.visibilityState === 'visible') render(); }, 60000);

  // Un aviso llegó o se resolvió desde la notificación (hecho / posponer): se recarga la lista
  navigator.serviceWorker?.addEventListener('message', (e) => {
    if (e.data?.tipo === 'recordatorios' && !editando) load();
  });

  pintarNuevo();
  load();
})();
