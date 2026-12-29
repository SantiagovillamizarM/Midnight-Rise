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
  const DATOS = JSON.parse(document.getElementById('datos-rec').textContent);
  const REPETIR = DATOS.repetir;
  const COLORES = DATOS.colores;
  const barraListas = document.getElementById('rec-listas');
  const RES = DATOS.resumen; // { semana: [{fecha, dia, n}] (hoy al final), grupos: {id: {dias (sin hoy), hoy}} }
  RES.grupos = Array.isArray(RES.grupos) ? {} : (RES.grupos || {});
  const cabGrupo = document.getElementById('rec-grupo-cab');
  const cifras = document.getElementById('rc-cifras');
  const anillo = document.getElementById('rc-anillo');
  let primeraVez = true;
  let recienCreado = null;
  const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
  const dlgLista = document.getElementById('dlg-lista');

  let tasks = [];
  let listas = DATOS.listas;
  // Lista que se está viendo: 'todos' o el id de una lista (se recuerda en este dispositivo)
  let activa = (() => { const v = localStorage.getItem('mr-rec-lista'); return v && v !== 'todos' ? +v : 'todos'; })();
  if (activa !== 'todos' && !listas.some((l) => l.id === activa)) activa = 'todos';
  let editando = null; // id del que está abierto para editar
  let posponiendo = null; // id con el menú de posponer abierto
  // "Hechos" se ve desplegado; si la persona lo cierra, se recuerda en este dispositivo
  let verHechos = localStorage.getItem('mr-rec-hechos') !== '0';
  const nuevo = { fecha: null, hora: null, repeat: null, important: false, alarma: null };
  // Preferencia de sonido (la cambia el panel "Sonido"): null en un recordatorio = usar esta
  let PREF = JSON.parse(document.getElementById('datos-tono')?.textContent || '{"alarma":true}');
  const suena = (t) => t.alarma ?? PREF.alarma;

  // ---------- Utilidades ----------
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const dos = (n) => String(n).padStart(2, '0');
  const ymd = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const masDias = (n) => { const d = MRZona.ahora(); d.setDate(d.getDate() + n); return ymd(d); };
  const hoy = () => ymd(MRZona.ahora());
  const ahoraHM = () => { const d = MRZona.ahora(); return `${dos(d.getHours())}:${dos(d.getMinutes())}`; };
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
    const opciones = { day: 'numeric', month: 'short', ...(d.getFullYear() !== MRZona.ahora().getFullYear() ? { year: 'numeric' } : {}) };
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
    if (res.status === 422) {
      const j = await res.json().catch(() => ({}));
      throw Object.assign(new Error('Datos'), { mensaje: Object.values(j.errors ?? {})[0]?.[0] ?? j.message });
    }
    if (!res.ok) throw new Error(`Error ${res.status}`);
    // La alarma (alarma.js) vuelve a leer los recordatorios para sonar a tiempo
    if (method !== 'GET') dispatchEvent(new CustomEvent('mr-tareas-cambiaron'));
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
    if (t.pasos?.length) {
      const hechos = t.pasos.filter((x) => x.d).length;
      partes.push(`<span class="rec-pasos-meta ${hechos === t.pasos.length ? 'completos' : ''}">${icono('check')}${hechos}/${t.pasos.length}</span>`);
    }
    if (t.notes) partes.push(`<span class="rec-nota-icono">${icono('apunte')}Nota</span>`);
    const l = activa === 'todos' && t.lista && listaDe(t.lista);
    if (l) partes.push(`<span class="rec-lista-meta" style="--c:${COLORES[l.color]}"><i></i>${escapar(l.name)}</span>`);
    return partes.length ? `<span class="task-meta">${partes.join('')}</span>` : '';
  }

  const listaDe = (id) => listas.find((l) => l.id === id);

  // ---------- Imágenes ----------
  const MAX_IMG = DATOS.maxImagenes || 4;
  // Se achica antes de subir (máx. 1600 px, WEBP o JPG): sube rápido y no gasta espacio
  async function achicar(archivo) {
    if (archivo.type === 'image/gif') return archivo; // las animadas se dejan igual
    try {
      const bmp = await createImageBitmap(archivo);
      const escala = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
      const c = document.createElement('canvas');
      c.width = Math.round(bmp.width * escala);
      c.height = Math.round(bmp.height * escala);
      c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      const tipo = c.toDataURL('image/webp').startsWith('data:image/webp') ? 'image/webp' : 'image/jpeg';
      const blob = await new Promise((ok) => c.toBlob(ok, tipo, 0.85));
      return blob ? new File([blob], `imagen.${tipo === 'image/webp' ? 'webp' : 'jpg'}`, { type: tipo }) : archivo;
    } catch {
      return archivo;
    }
  }
  async function subirImagen(id, archivo) {
    const datos = new FormData();
    datos.append('imagen', await achicar(archivo));
    const res = await fetch(`/api/tasks/${id}/imagenes`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: datos });
    if (!res.ok) {
      const j = await res.json().catch(() => ({}));
      throw Object.assign(new Error('imagen'), { mensaje: Object.values(j.errors ?? {})[0]?.[0] ?? j.message ?? 'No se pudo subir la imagen.' });
    }
    dispatchEvent(new CustomEvent('mr-tareas-cambiaron'));
    return res.json();
  }
  const miniaturas = (t) => (t.imagenes?.length
    ? `<div class="rec-imgs">${t.imagenes.map((im) => `<button type="button" class="rec-img" data-ver-imagen="${escapar(im.url)}" aria-label="Ver imagen"><img src="${escapar(im.url)}" alt="" loading="lazy" decoding="async"></button>`).join('')}</div>`
    : '');
  function imagenesEditor(t) {
    const ims = t.imagenes || [];
    return `${ims.map((im) => `<span class="rec-img rec-img-editor"><img src="${escapar(im.url)}" alt="" loading="lazy" data-ver-imagen="${escapar(im.url)}"><button type="button" data-quitar-imagen="${escapar(im.nombre)}" aria-label="Quitar imagen">${icono('cerrar')}</button></span>`).join('')}
      ${ims.length < MAX_IMG ? `<label class="rec-img-agregar">${icono('imagen')}<span>Agregar imagen</span><input type="file" accept="image/*" multiple data-subir-imagen hidden></label>` : ''}`;
  }
  // Ver una imagen en grande
  function verImagen(url) {
    let v = document.getElementById('rec-visor');
    if (!v) {
      v = document.createElement('dialog');
      v.id = 'rec-visor';
      v.className = 'rec-visor';
      v.innerHTML = `<img alt=""><button type="button" class="rec-visor-cerrar" aria-label="Cerrar">${icono('cerrar')}</button>`;
      v.addEventListener('click', () => v.close());
      document.body.append(v);
    }
    v.querySelector('img').src = url;
    v.showModal();
  }

  function pasosHtml(t) {
    const pasos = t.pasos ?? [];
    const hechos = pasos.filter((x) => x.d).length;
    return `
      <div class="rec-pasos-cabeza"><span>Pasos</span>${pasos.length ? `<small>${hechos} de ${pasos.length}</small><span class="rec-pasos-barra"><i style="width:${(hechos / pasos.length) * 100}%"></i></span>` : ''}</div>
      <ul>${pasos.map((x, i) => `
        <li class="${x.d ? 'hecho' : ''}">
          <button type="button" class="rec-paso-check" data-paso-check="${i}" aria-pressed="${x.d}" aria-label="${x.d ? 'Desmarcar' : 'Marcar'} «${escapar(x.t)}»">${icono('chulo')}</button>
          <span>${escapar(x.t)}</span>
          <button type="button" class="rec-paso-quitar" data-paso-quitar="${i}" aria-label="Quitar paso">${icono('cerrar')}</button>
        </li>`).join('')}</ul>
      <div class="rec-paso-nuevo">
        <input type="text" data-paso-input maxlength="200" placeholder="${pasos.length ? 'Otro paso' : 'Dividirlo en pasos (opcional)'}" aria-label="Nuevo paso" ${pasos.length >= 30 ? 'disabled' : ''}>
        <button type="button" data-paso-agregar aria-label="Agregar paso">${icono('sumar')}</button>
      </div>`;
  }

  function editor(t) {
    const opciones = Object.entries(REPETIR).map(([k, n]) => `<option value="${k}" ${t.repeat === k ? 'selected' : ''}>${escapar(n)}</option>`).join('');
    return `
      <form class="rec-editor" data-id="${t.id}">
        <p class="rec-editor-titulo">${icono('lapiz')} Editar recordatorio</p>
        <input type="text" name="title" value="${escapar(t.title)}" maxlength="255" required aria-label="Recordatorio">
        <textarea name="notes" rows="2" maxlength="2000" placeholder="Nota (opcional)" aria-label="Nota">${escapar(t.notes ?? '')}</textarea>
        <div class="rec-editor-fila">
          <label>Fecha <input type="date" name="fecha" value="${t.fecha ?? ''}"></label>
          <label>Hora <input type="time" name="hora" value="${t.hora ?? ''}"></label>
          <label>Repetir <select name="repeat"><option value="">No</option>${opciones}</select></label>
          <label>Al llegar la hora <select name="alarma"><option value="1" ${suena(t) ? 'selected' : ''}>Tono y notificación</option><option value="0" ${suena(t) ? '' : 'selected'}>Solo notificación</option></select></label>
          ${listas.length ? `<label>Grupo <select name="lista"><option value="">Sin grupo</option>${listas.map((l) => `<option value="${l.id}" ${t.lista === l.id ? 'selected' : ''}>${escapar(l.name)}</option>`).join('')}</select></label>` : ''}
        </div>
        <div class="rec-pasos" data-pasos>${pasosHtml(t)}</div>
        <div class="rec-editor-imgs" data-imagenes>${imagenesEditor(t)}</div>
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
    const clases = ['task', t.done && 'done', vencido(t) && 'vencido', t.important && 'importante', recienCreado === t.id && 'nuevo'].filter(Boolean).join(' ');
    const l = t.lista && listaDe(t.lista);
    return `
      <li class="${clases}" data-id="${t.id}" style="--n:${indice++}${l ? `;--c:${COLORES[l.color]}` : ''}">
        <div class="task-fila">
        <div class="task-fondo" aria-hidden="true">
          <span class="fondo-hecho">${icono('chulo')} ${t.done ? 'Pendiente' : 'Hecho'}</span>
          <span class="fondo-acciones">
            <button type="button" tabindex="-1" data-editar>${icono('lapiz')}Editar</button>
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
          <button type="button" class="rec-icono-item rec-editar-item" data-editar aria-label="Editar «${escapar(t.title)}»" title="Editar">${icono('lapiz')}</button>
          <button type="button" class="rec-icono-item rec-estrella-item" data-estrella aria-pressed="${t.important}" aria-label="Importante" title="Importante">${icono('estrella')}</button>
        </div>
        </div>
        ${editando === t.id ? '' : miniaturas(t)}
        ${posponiendo === t.id ? menuPosponer(t) : ''}
        ${editando === t.id ? editor(t) : ''}
      </li>`;
  }

  // Racha de un grupo: días seguidos completando algo de ese grupo (hoy suma si ya completó algo)
  const rachaDe = (id) => { const g = RES.grupos[id] || { dias: 0, hoy: 0 }; return { n: g.dias + (g.hoy > 0 ? 1 : 0), hoy: g.hoy > 0 }; };

  // Pestañas: Todos, cada grupo y "Crear grupo de recordatorios"
  function renderListas() {
    const cuenta = (id) => tasks.filter((t) => !t.done && (id === 'todos' || t.lista === id)).length;
    const pestana = (id, nombre, color) => `
      <button type="button" class="rec-lista ${activa === id ? 'activa' : ''}" data-lista="${id}" ${color ? `style="--c:${COLORES[color]}"` : ''} aria-pressed="${activa === id}">
        ${color ? '<i></i>' : ''}<span>${escapar(nombre)}</span><small>${cuenta(id) || ''}</small>
        ${listaDe(id)?.racha ? `<b class="rec-lista-racha ${rachaDe(id).hoy ? 'hoy' : ''}" title="Racha del grupo">${icono('llama')}${rachaDe(id).n}</b>` : ''}
        ${activa === id && id !== 'todos' ? `<span class="rec-lista-editar" data-editar-lista aria-label="Editar grupo" title="Editar grupo">${icono('lapiz')}</span>` : ''}
      </button>`;
    barraListas.innerHTML = pestana('todos', 'Todos')
      + listas.map((l) => pestana(l.id, l.name, l.color)).join('')
      + `<button type="button" class="rec-lista rec-lista-nueva" data-nueva-lista>${icono('sumar')}<span>Crear grupo de recordatorios</span></button>`;
    renderCabGrupo();
  }

  // Cabecera del grupo que se está viendo, con su botón de racha
  function renderCabGrupo() {
    const l = activa === 'todos' ? null : listaDe(activa);
    cabGrupo.hidden = !l;
    if (!l) { cabGrupo.innerHTML = ''; return; }
    const r = rachaDe(l.id);
    const texto = !l.racha ? 'Activar racha'
      : `${r.n} día${r.n === 1 ? '' : 's'}`;
    const nota = !l.racha ? 'Cuenta los días seguidos que completas algo de este grupo.'
      : r.hoy ? 'Hoy ya sumaste. Sigue así.' : r.n ? 'Completa uno hoy para no perderla.' : 'Completa uno hoy para empezarla.';
    cabGrupo.style.setProperty('--c', COLORES[l.color]);
    cabGrupo.innerHTML = `
      <div class="rec-grupo-cab-txt"><i></i><strong>${escapar(l.name)}</strong><small>${nota}</small></div>
      <button type="button" class="rec-racha ${l.racha ? 'activa' : ''} ${l.racha && r.hoy ? 'hoy' : ''}" data-racha aria-pressed="${l.racha}"
        title="${l.racha ? 'Desactivar la racha de este grupo' : 'Activar la racha de este grupo'}">${icono('llama')}<span>${texto}</span></button>`;
  }
  cabGrupo.addEventListener('click', async (e) => {
    if (!e.target.closest('[data-racha]')) return;
    const l = listaDe(activa);
    if (!l) return;
    if (l.racha && !confirm(`¿Desactivar la racha de «${l.name}»? Lo que ya completaste no se pierde: si la vuelves a activar, sigue contando.`)) return;
    try {
      const r = await api('PATCH', `/api/listas/${l.id}`, { racha: !l.racha });
      Object.assign(l, r);
      renderListas();
    } catch {
      showStatus('No se pudo cambiar la racha.');
    }
  });

  // ---------- Resumen: anillo del día y cifras ----------
  function falta(t) {
    const [y, m, d] = t.fecha.split('-').map(Number);
    const [hh, mm] = t.hora.split(':').map(Number);
    const min = Math.round((new Date(y, m - 1, d, hh, mm) - MRZona.ahora()) / 60000);
    if (min < 60) return `en ${Math.max(min, 1)} min`;
    if (min < 24 * 60) return `en ${Math.floor(min / 60)} h${min % 60 ? ` ${min % 60} min` : ''}`;
    return cuandoTexto(t);
  }

  function renderResumen() {
    const pendientes = tasks.filter((t) => !t.done);
    const hoyN = RES.semana[6].n;
    const vencidos = pendientes.filter(vencido);
    const paraHoy = pendientes.filter((t) => vencido(t) || t.fecha === hoy()).length;
    const total = hoyN + paraHoy;

    // Anillo: lo hecho hoy de todo lo que tocaba hoy (incluye lo atrasado)
    const pct = total ? (hoyN / total) * 100 : 100;
    anillo.style.setProperty('--pct', pct.toFixed(1));
    anillo.classList.toggle('completo', total > 0 && !paraHoy);
    anillo.classList.toggle('libre', !total);
    document.getElementById('rc-anillo-n').innerHTML = total ? `${hoyN}<small>/${total}</small>` : icono('chulo');
    document.getElementById('rc-anillo-txt').textContent = !total ? 'nada para hoy' : !paraHoy ? '¡todo listo!' : 'hechos hoy';

    // Próximo con hora (lo que viene)
    const ahora = hoy() + ahoraHM();
    const proximo = pendientes.filter((t) => t.fecha && t.hora && t.fecha + t.hora >= ahora).sort(ordenar)[0];
    const semanaTotal = RES.semana.reduce((a, d) => a + d.n, 0);
    const max = Math.max(1, ...RES.semana.map((d) => d.n));

    cifras.innerHTML = `
      <button type="button" class="rc-cifra rc-c-vencidos ${vencidos.length ? 'alerta' : ''}" data-ir="vencidos" ${vencidos.length ? '' : 'disabled'}>
        <span class="rc-cifra-eti">${icono('alerta')}Vencidos</span>
        <strong>${vencidos.length}</strong>
        <small>${vencidos.length ? 'Ponte al día' : 'Nada atrasado'}</small>
      </button>
      <div class="rc-cifra rc-c-proximo">
        <span class="rc-cifra-eti">${icono('reloj')}Próximo</span>
        ${proximo ? `<strong class="rc-proximo-cuando">${escapar(falta(proximo))}</strong><small>${escapar(proximo.title)}</small>` : '<strong class="rc-proximo-cuando">—</strong><small>Nada con hora</small>'}
      </div>
      <div class="rc-cifra rc-c-semana">
        <span class="rc-cifra-eti">${icono('grafica')}Semana</span>
        <div class="rc-barras">${RES.semana.map((d, i) => `<span class="${i === 6 ? 'hoy' : ''}" style="--h:${(d.n / max) * 100}%;--i:${i}" title="${d.n}"><i></i><b>${d.dia}</b></span>`).join('')}</div>
        <small><b>${semanaTotal}</b> completado${semanaTotal === 1 ? '' : 's'}</small>
      </div>`;
  }
  cifras.addEventListener('click', (e) => {
    if (!e.target.closest('[data-ir="vencidos"]')) return;
    if (activa !== 'todos') elegirLista('todos');
    list.querySelector('.rec-vencidos')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  let indice = 0;
  function render() {
    tasks.sort(ordenar);
    renderListas();
    renderResumen();
    indice = 0;
    const visibles = activa === 'todos' ? tasks : tasks.filter((t) => t.lista === activa);
    const porGrupo = Object.groupBy ? Object.groupBy(visibles, grupo) : visibles.reduce((m, t) => ((m[grupo(t)] ??= []).push(t), m), {});
    list.innerHTML = GRUPOS.filter(([k]) => porGrupo[k]?.length).map(([k, nombre]) => {
      const lista = `<ul class="tareas">${porGrupo[k].map(item).join('')}</ul>`;
      const titulo = `${nombre} <small>${porGrupo[k].length}</small>`;
      return k === 'hechos'
        ? `<details class="rec-grupo rec-hechos" ${verHechos ? 'open' : ''}><summary class="seccion">${titulo}</summary>${lista}</details>`
        : `<section class="rec-grupo rec-${k}"><h2 class="seccion">${titulo}</h2>${lista}</section>`;
    }).join('');

    const pendientes = visibles.filter((t) => !t.done);
    const vencidos = pendientes.filter(vencido).length;
    const paraHoy = pendientes.filter((t) => t.fecha === hoy()).length;
    counter.textContent = !visibles.length ? (activa === 'todos' ? 'Aún no tienes recordatorios.' : 'Este grupo está vacío.')
      : !pendientes.length ? 'Todo al día. Buen trabajo.'
      : [`${pendientes.length} pendiente${pendientes.length === 1 ? '' : 's'}`,
         vencidos && `${vencidos} vencido${vencidos === 1 ? '' : 's'}`,
         paraHoy && `${paraHoy} para hoy`].filter(Boolean).join(' · ');
    empty.hidden = visibles.length > 0;
    if (!visibles.length) {
      document.getElementById('empty-titulo').textContent = activa === 'todos' ? 'Nada pendiente' : 'Este grupo está vacío';
      document.getElementById('empty-texto').textContent = activa === 'todos' ? 'Escribe arriba lo próximo que tengas que hacer.' : 'Escribe arriba: lo nuevo se guarda en este grupo.';
    }
    recienCreado = null;
    // La entrada escalonada solo la primera vez (no en cada cambio)
    if (primeraVez && tasks.length) {
      primeraVez = false;
      list.classList.add('rc-entra');
      setTimeout(() => list.classList.remove('rc-entra'), 1600);
    }
  }

  // ---------- Acciones ----------
  async function load() {
    if (editando) return; // no se pierde lo que está escribiendo
    try {
      [tasks, listas] = await Promise.all([api('GET', '/api/tasks'), api('GET', '/api/listas')]);
      // Sin internet la página viene de la copia: el resumen y las rachas se rehacen con lo que hay aquí
      const W = window.MROff?.deAqui && await MROff.mundo();
      if (W) Object.assign(RES, W.resumen());
      if (activa !== 'todos' && !listas.some((l) => l.id === activa)) elegirLista('todos', false);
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
  async function completar(t, li = null) {
    const antes = { fecha: t.fecha, hora: t.hora };
    const marcando = !t.done;
    // El círculo se llena y el texto se tacha antes de que se mueva a su nuevo lugar
    if (marcando && li) {
      li.classList.add('completando');
      navigator.vibrate?.(12);
    }
    let r;
    try {
      [r] = await Promise.all([api('PATCH', `/api/tasks/${t.id}`, { done: !t.done }), marcando && li ? espera(520) : null]);
    } catch (e) {
      li?.classList.remove('completando');
      showStatus(e.mensaje || 'No se pudo guardar el cambio.');
      return;
    }
    reemplazar(r);
    const grupoDe = t.lista ? (RES.grupos[t.lista] ??= { dias: 0, hoy: 0 }) : null;
    if (marcando) { RES.semana[6].n++; if (grupoDe) grupoDe.hoy++; }
    render();
    if (!marcando) return;
    const deshacerlo = async (datos) => {
      if (await cambiar(r, { ...datos, deshacer: true }, 'No se pudo deshacer.')) {
        RES.semana[6].n = Math.max(0, RES.semana[6].n - 1);
        if (grupoDe) grupoDe.hoy = Math.max(0, grupoDe.hoy - 1);
        render();
      }
    };
    if (r.repetido) avisarHecho(`Listo. Se repite: ${cuandoTexto(r)}`, () => deshacerlo(antes));
    else avisarHecho('Hecho.', () => deshacerlo({ done: false }));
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

    const ver = ev.target.closest('[data-ver-imagen]');
    if (ver) { ev.preventDefault(); return verImagen(ver.dataset.verImagen); }
    const quitar = ev.target.closest('[data-quitar-imagen]');
    if (quitar) {
      ev.preventDefault();
      quitar.disabled = true;
      try {
        const r = await api('DELETE', `/api/tasks/${t.id}/imagenes/${encodeURIComponent(quitar.dataset.quitarImagen)}`);
        reemplazar(r);
        li.querySelector('[data-imagenes]').innerHTML = imagenesEditor(r);
      } catch {
        quitar.disabled = false;
        showStatus('No se pudo quitar la imagen.');
      }
      return;
    }
    if (ev.target.closest('.rec-img-agregar')) return;

    if (ev.target.closest('[data-check]')) return completar(t, li);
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
      abierto = null;
      render();
      const f = list.querySelector(`.rec-editor[data-id="${t.id}"]`);
      if (f) {
        f.querySelector('[name=title]').focus({ preventScroll: true });
        f.closest('li').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
      return;
    }
    if (ev.target.closest('[data-cancelar]')) {
      editando = null;
      return render();
    }
    if (ev.target.closest('[data-borrar]')) return eliminar(t);
  });

  // ---------- Pasos (dentro del editor: se guardan al instante, sin tocar lo demás que esté escribiendo) ----------
  async function guardarPasos(t, pasos, caja) {
    const antes = t.pasos;
    t.pasos = pasos;
    caja.innerHTML = pasosHtml(t);
    try {
      const r = await api('PATCH', `/api/tasks/${t.id}`, { pasos });
      t.pasos = r.pasos;
    } catch (e) {
      t.pasos = antes;
      showStatus(e.mensaje || 'No se pudo guardar el paso.');
    }
    caja.innerHTML = pasosHtml(t);
    return caja;
  }
  function agregarPaso(t, caja) {
    const input = caja.querySelector('[data-paso-input]');
    const texto = input.value.trim();
    if (!texto) return;
    guardarPasos(t, [...(t.pasos ?? []), { t: texto, d: false }], caja).then((c) => c.querySelector('[data-paso-input]')?.focus());
  }
  list.addEventListener('click', (ev) => {
    const caja = ev.target.closest('[data-pasos]');
    if (!caja) return;
    ev.stopPropagation();
    const t = tasks.find((x) => x.id === +caja.closest('li[data-id]').dataset.id);
    const check = ev.target.closest('[data-paso-check]');
    const quitar = ev.target.closest('[data-paso-quitar]');
    if (check) {
      const i = +check.dataset.pasoCheck;
      guardarPasos(t, t.pasos.map((x, k) => (k === i ? { ...x, d: !x.d } : x)), caja);
    } else if (quitar) {
      guardarPasos(t, t.pasos.filter((_, k) => k !== +quitar.dataset.pasoQuitar), caja);
    } else if (ev.target.closest('[data-paso-agregar]')) {
      agregarPaso(t, caja);
    }
  }, true);
  list.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Enter' || !ev.target.matches('[data-paso-input]')) return;
    ev.preventDefault(); // no guardar todo el formulario
    const caja = ev.target.closest('[data-pasos]');
    agregarPaso(tasks.find((x) => x.id === +caja.closest('li[data-id]').dataset.id), caja);
  });

  // ---------- Grupos (en la API se llaman listas) ----------
  function elegirLista(id, pintar = true) {
    activa = id;
    localStorage.setItem('mr-rec-lista', String(id));
    editando = null;
    posponiendo = null;
    if (!pintar) return;
    render();
    const b = barraListas.querySelector('.activa');
    if (b) barraListas.scrollTo({ left: b.offsetLeft - barraListas.offsetLeft - 16, behavior: 'smooth' });
  }

  function abrirLista(l = null) {
    const f = dlgLista.querySelector('form');
    f.reset();
    f.dataset.id = l?.id ?? '';
    dlgLista.querySelector('[data-titulo-lista]').textContent = l ? 'Editar grupo' : 'Crear grupo de recordatorios';
    f.elements.name.value = l?.name ?? '';
    f.elements.racha.checked = !!l?.racha;
    (f.querySelector(`[name=color][value="${l?.color ?? Object.keys(COLORES)[listas.length % Object.keys(COLORES).length]}"]`) || f.color[0]).checked = true;
    dlgLista.querySelector('[data-borrar-lista]').hidden = !l;
    dlgLista.querySelector('[data-error-lista]').hidden = true;
    dlgLista.showModal();
    f.elements.name.focus();
  }

  barraListas.addEventListener('click', (ev) => {
    if (ev.target.closest('[data-nueva-lista]')) return abrirLista();
    const b = ev.target.closest('[data-lista]');
    if (!b) return;
    const id = b.dataset.lista === 'todos' ? 'todos' : +b.dataset.lista;
    if (ev.target.closest('[data-editar-lista]') || (id === activa && id !== 'todos')) return abrirLista(listaDe(id));
    elegirLista(id);
  });

  dlgLista.addEventListener('click', async (ev) => {
    if (ev.target === dlgLista || ev.target.closest('[data-cerrar-lista]')) return dlgLista.close();
    if (!ev.target.closest('[data-borrar-lista]')) return;
    const f = dlgLista.querySelector('form');
    const l = listaDe(+f.dataset.id);
    const cuantos = tasks.filter((t) => t.lista === l.id && !t.done).length;
    if (!confirm(`¿Eliminar el grupo «${l.name}»?${cuantos ? ` Sus ${cuantos} recordatorio${cuantos === 1 ? '' : 's'} no se borra${cuantos === 1 ? '' : 'n'}: queda${cuantos === 1 ? '' : 'n'} sin grupo.` : ''}`)) return;
    try {
      await api('DELETE', `/api/listas/${l.id}`);
      listas = listas.filter((x) => x.id !== l.id);
      tasks.forEach((t) => { if (t.lista === l.id) t.lista = null; });
      dlgLista.close();
      elegirLista('todos');
    } catch {
      showStatus('No se pudo eliminar el grupo.');
    }
  });

  dlgLista.querySelector('form').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const f = ev.target;
    const datos = { name: f.elements.name.value.trim(), color: f.color.value, racha: f.elements.racha.checked };
    const error = dlgLista.querySelector('[data-error-lista]');
    try {
      const l = f.dataset.id ? await api('PATCH', `/api/listas/${f.dataset.id}`, datos) : await api('POST', '/api/listas', datos);
      const i = listas.findIndex((x) => x.id === l.id);
      if (i >= 0) listas[i] = l; else listas.push(l);
      RES.grupos[l.id] ??= { dias: 0, hoy: 0 };
      dlgLista.close();
      elegirLista(l.id);
    } catch (e) {
      error.textContent = e.mensaje || 'No se pudo guardar el grupo.';
      error.hidden = false;
    }
  });

  // ---------- Deslizar (celular) ----------
  // Derecha: hecho. Izquierda: muestra Posponer y Eliminar; hasta el fondo: elimina.
  // Ancho de los botones de atrás (Editar, Posponer si tiene fecha, Eliminar)
  const accionesDe = (li) => li.querySelectorAll('.fondo-acciones button').length * 86;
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
    gesto = { li, x: e.clientX, y: e.clientY, base: li === abierto ? -accionesDe(li) : 0, dx: 0, activo: false, id: e.pointerId };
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
      mover(li, -accionesDe(li), true);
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
    if (ev.target.matches('.rec-hechos')) { verHechos = ev.target.open; localStorage.setItem('mr-rec-hechos', verHechos ? '1' : '0'); }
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
      // Solo se guarda si se cambió: si no, sigue lo que diga la preferencia
      ...(f.alarma.value === '1' !== suena(t) || t.alarma !== null ? { alarma: f.alarma.value === '1' } : {}),
      ...(f.lista ? { lista: f.lista.value ? +f.lista.value : null } : {}),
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
  const nuevaAlarma = document.getElementById('nueva-alarma');
  const nuevaImagen = document.getElementById('nueva-imagen');
  let archivosNuevos = []; // imágenes elegidas antes de crear el recordatorio
  const pintarImagenNueva = () => {
    const chip = nuevaImagen.closest('label');
    chip.classList.toggle('activo', archivosNuevos.length > 0);
    chip.querySelector('[data-imagen-txt]').textContent = archivosNuevos.length ? `${archivosNuevos.length} imagen${archivosNuevos.length === 1 ? '' : 'es'}` : 'Imagen';
  };
  nuevaImagen.addEventListener('change', () => {
    archivosNuevos = [...archivosNuevos, ...nuevaImagen.files].slice(0, MAX_IMG);
    nuevaImagen.value = '';
    pintarImagenNueva();
  });

  // Agregar imágenes desde el editor (se suben al momento)
  list.addEventListener('change', async (ev) => {
    const campo = ev.target.closest('[data-subir-imagen]');
    if (!campo) return;
    const li = campo.closest('li[data-id]');
    let t = tasks.find((x) => x.id === +li.dataset.id);
    const caja = li.querySelector('[data-imagenes]');
    const archivos = [...campo.files].slice(0, MAX_IMG - (t.imagenes?.length || 0));
    caja.classList.add('subiendo');
    for (const a of archivos) {
      try { t = await subirImagen(t.id, a); reemplazar(t); } catch (e) { showStatus(e.mensaje || 'No se pudo subir la imagen.'); break; }
    }
    caja.classList.remove('subiendo');
    if (li.isConnected) caja.innerHTML = imagenesEditor(t);
  });

  function pintarNuevo() {
    const cuando = nuevo.fecha === hoy() ? 'hoy' : nuevo.fecha === masDias(1) ? 'manana' : nuevo.fecha ? 'otra' : '';
    chips.forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.cuando === cuando)));
    nuevaFecha.value = nuevo.fecha ?? '';
    nuevaFecha.closest('label').classList.toggle('activo', cuando === 'otra');
    nuevaFecha.closest('label').querySelector('[data-fecha-txt]').textContent = cuando === 'otra' ? textoFecha(nuevo.fecha) : 'Otro día';
    nuevaHora.value = nuevo.hora ?? '';
    nuevaHora.closest('label').classList.toggle('activo', !!nuevo.hora);
    nuevaRepetir.value = nuevo.repeat ?? '';
    nuevaRepetir.closest('label').classList.toggle('activo', !!nuevo.repeat);
    nuevaImportante.setAttribute('aria-pressed', String(nuevo.important));
    const conTono = nuevo.alarma ?? PREF.alarma;
    nuevaAlarma.setAttribute('aria-pressed', String(conTono));
    nuevaAlarma.querySelector('span').textContent = conTono ? 'Con tono' : 'Solo notificación';
    nuevaAlarma.querySelector('use').setAttribute('href', conTono ? '#i-sonido' : '#i-campana');
  }

  form.addEventListener('click', (ev) => {
    const c = ev.target.closest('[data-cuando]');
    if (c) {
      nuevo.fecha = c.dataset.cuando === 'hoy' ? hoy() : c.dataset.cuando === 'manana' ? masDias(1) : null;
      if (!nuevo.fecha) { nuevo.hora = null; nuevo.repeat = null; }
      pintarNuevo();
    }
    if (ev.target.closest('#nueva-alarma')) {
      const valor = !(nuevo.alarma ?? PREF.alarma);
      nuevo.alarma = valor === PREF.alarma ? null : valor;
      pintarNuevo();
    }
    if (ev.target.closest('#nueva-importante')) {
      nuevo.important = !nuevo.important;
      pintarNuevo();
    }
  });
  // El calendario se abre al tocar el chip (el campo de fecha está escondido detrás del texto)
  nuevaFecha.closest('label').addEventListener('click', (e) => {
    if (e.target === nuevaFecha) return;
    e.preventDefault();
    try { nuevaFecha.showPicker(); } catch { nuevaFecha.focus(); }
  });
  nuevaFecha.addEventListener('change', () => { nuevo.fecha = nuevaFecha.value || null; pintarNuevo(); });
  nuevaHora.addEventListener('change', () => { nuevo.hora = nuevaHora.value || null; if (nuevo.hora && !nuevo.fecha) nuevo.fecha = hoy(); pintarNuevo(); });
  nuevaRepetir.addEventListener('change', () => { nuevo.repeat = nuevaRepetir.value || null; if (nuevo.repeat && !nuevo.fecha) nuevo.fecha = hoy(); pintarNuevo(); });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const title = input.value.trim();
    if (!title) return;
    try {
      const task = await api('POST', '/api/tasks', { title, ...nuevo, ...(activa !== 'todos' ? { lista: activa } : {}) });
      tasks.push(task);
      recienCreado = task.id;
      input.value = '';
      // Las imágenes elegidas se suben después de crearlo
      const porSubir = archivosNuevos;
      archivosNuevos = [];
      pintarImagenNueva();
      if (porSubir.length) {
        (async () => {
          let t = task;
          for (const a of porSubir) {
            try { t = await subirImagen(t.id, a); } catch (er) { showStatus(er.mensaje || 'No se pudo subir una imagen.'); break; }
          }
          reemplazar(t);
          if (editando !== t.id) render();
        })();
      }
      Object.assign(nuevo, { fecha: null, hora: null, repeat: null, important: false, alarma: null });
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

  // La alarma se atendió en esta misma ventana, o cambió la preferencia de sonido
  addEventListener('mr-recordatorios', () => { if (!editando) load(); });

  // Ventana flotante: se queda encima de todo (juegos, otros programas) y muestra los recordatorios al llegar su hora
  // Apagada: el botón nunca llegó a mostrarse (este archivo corre antes que alarma.js) y le faltan estilos
  const CON_FLOTANTE = false;
  const botonFlotante = document.querySelector('[data-flotante]');
  if (CON_FLOTANTE && botonFlotante && window.MRAlarma?.puedeFlotar) {
    const pintarFlotante = () => {
      const abierta = window.MRAlarma.flotanteAbierta();
      botonFlotante.querySelector('span').textContent = abierta ? 'Cerrar ventana flotante' : 'Ventana flotante';
      botonFlotante.setAttribute('aria-pressed', String(abierta));
    };
    botonFlotante.hidden = false;
    botonFlotante.addEventListener('click', async () => {
      if (window.MRAlarma.flotanteAbierta()) window.MRAlarma.cerrarFlotante();
      else if (!(await window.MRAlarma.abrirFlotante())) showStatus('Tu navegador no permitió abrir la ventana flotante.');
      pintarFlotante();
    });
    addEventListener('mr-flotante', pintarFlotante);
    pintarFlotante();
  }
  addEventListener('mr-tono', (e) => { PREF = e.detail; pintarNuevo(); });

  pintarNuevo();
  load();
  addEventListener('mr-sincronizado', load); // se subió lo hecho sin internet (sin-red.js)
})();
