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

  let relojHecho = null;
  function avisarHecho(msg) {
    hecho.textContent = msg;
    hecho.hidden = !msg;
    clearTimeout(relojHecho);
    if (msg) relojHecho = setTimeout(() => { hecho.hidden = true; }, 4000);
  }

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

  function item(t) {
    const clases = ['task', t.done && 'done', vencido(t) && 'vencido', t.important && 'importante'].filter(Boolean).join(' ');
    return `
      <li class="${clases}" data-id="${t.id}">
        <button type="button" class="check" data-check aria-label="${t.done ? 'Marcar como pendiente' : t.repeat ? 'Hecho (pasa a la próxima fecha)' : 'Marcar como hecho'}">${icono('chulo')}</button>
        <button type="button" class="task-cuerpo" data-editar aria-expanded="${editando === t.id}">
          <span class="title">${escapar(t.title)}</span>${meta(t)}
        </button>
        <button type="button" class="rec-estrella-item" data-estrella aria-pressed="${t.important}" aria-label="Importante">${icono('estrella')}</button>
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

  list.addEventListener('click', async (ev) => {
    const li = ev.target.closest('li[data-id]');
    if (!li) return;
    const t = tasks.find((x) => x.id === +li.dataset.id);
    if (!t) return;

    if (ev.target.closest('[data-check]')) {
      const r = await cambiar(t, { done: !t.done });
      if (r?.repetido) avisarHecho(`Listo. Se repite: ${textoFecha(r.fecha)}${r.hora ? ' · ' + textoHora(r.hora) : ''}`.replace(/\.?$/, '.'));
      else if (r?.done) avisarHecho('Hecho.');
      return;
    }
    if (ev.target.closest('[data-estrella]')) return cambiar(t, { important: !t.important });
    if (ev.target.closest('[data-editar]')) {
      editando = editando === t.id ? null : t.id;
      render();
      list.querySelector(`.rec-editor[data-id="${t.id}"] [name=title]`)?.focus();
      return;
    }
    if (ev.target.closest('[data-cancelar]')) {
      editando = null;
      return render();
    }
    if (ev.target.closest('[data-borrar]')) {
      if (!confirm(`¿Eliminar «${t.title}»?`)) return;
      try {
        await api('DELETE', `/api/tasks/${t.id}`);
        tasks = tasks.filter((x) => x.id !== t.id);
        editando = null;
        render();
      } catch {
        showStatus('No se pudo eliminar.');
      }
    }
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
  setInterval(() => { if (!editando && document.visibilityState === 'visible') render(); }, 60000);

  // Un aviso llegó o se resolvió desde la notificación (hecho / posponer): se recarga la lista
  navigator.serviceWorker?.addEventListener('message', (e) => {
    if (e.data?.tipo === 'recordatorios' && !editando) load();
  });

  pintarNuevo();
  load();
})();
