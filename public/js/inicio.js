// Inicio: mueve el cielo con la hora, dice qué sigue, marca y agrega recordatorios y cuenta el agua.
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  if (!$('#in-paisaje')) return;
  const agenda = $('#in-agenda');
  const csrf = $('meta[name="csrf-token"]').content;
  const dos = (n) => String(n).padStart(2, '0');
  const aMin = (v) => { const [h, m] = v.split(':').map(Number); return h * 60 + m; };
  const hora12 = (v) => { const [h, m] = v.split(':').map(Number); return `${h % 12 || 12}:${dos(m)} ${h >= 12 ? 'p. m.' : 'a. m.'}`; };
  const saltar = (el) => { el.classList.remove('salta'); void el.offsetWidth; el.classList.add('salta'); };

  async function api(metodo, url, cuerpo) {
    const r = await fetch(url, { method: metodo, credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(cuerpo) })
      .catch(() => { throw new Error('Sin conexión. Inténtalo de nuevo.'); });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(r.status === 419 || r.status === 401 ? 'Tu sesión se cerró. Recarga la página.' : Object.values(d.errors ?? {})[0]?.[0] || 'No se pudo guardar. Inténtalo de nuevo.');
    return d;
  }
  let apagar = 0;
  function error(texto) {
    const p = $('#in-error');
    p.textContent = texto;
    p.hidden = false;
    clearTimeout(apagar);
    apagar = setTimeout(() => { p.hidden = true; }, 5000);
  }

  // ---------- La hora: el cielo, lo que ya pasó y lo que sigue ----------
  const falta = (min) => { const h = Math.floor(min / 60); const m = min % 60; return min < 60 ? `${min} min` : m ? `${h} h ${m} min` : `${h} h`; };

  function reloj() {
    const a = MRZona.ahora();
    // Cambió el día con la app abierta: todo lo de hoy es otro
    const otroDia = `${a.getFullYear()}-${dos(a.getMonth() + 1)}-${dos(a.getDate())}` !== agenda.dataset.fecha && !document.hidden && !$('#in-nuevo input').value;
    if (otroDia && window.MROff?.deAqui) rearmar(); // sin internet, con lo que hay en el dispositivo
    else if (otroDia) {
      if (sessionStorage.getItem('mr-in-dia') !== a.toDateString()) { sessionStorage.setItem('mr-in-dia', a.toDateString()); (window.MRNav?.ir ?? ((u) => location.replace(u)))('/app', { reemplazar: true }); return; }
    }
    const min = a.getHours() * 60 + a.getMinutes();
    MRPaisaje();

    let sigue = null;
    let ahora = null;
    agenda.querySelectorAll('.in-fila[data-hora]').forEach((f) => {
      const ini = aMin(f.dataset.hora);
      const fin = f.dataset.fin ? aMin(f.dataset.fin) : ini;
      const hecho = f.classList.contains('hecho');
      const recordatorio = f.dataset.tipo === 'recordatorio';
      const enCurso = !hecho && ini <= min && min < fin;
      f.classList.toggle('ahora', enCurso);
      f.classList.toggle('tarde', recordatorio && !hecho && ini < min);
      f.classList.toggle('paso', !hecho && !recordatorio && !enCurso && !f.classList.contains('en-curso') && fin < min);
      if (enCurso) ahora ??= f;
      if (!hecho && ini >= min) sigue ??= f;
    });
    const p = $('#in-sigue');
    const partes = [];
    const negrita = (t) => { const b = document.createElement('b'); b.textContent = t; return b; };
    if (sigue) {
      const m = aMin(sigue.dataset.hora) - min;
      partes.push('Sigue ', negrita(sigue.dataset.titulo), m ? ` en ${falta(m)}, a las ${hora12(sigue.dataset.hora)}` : ' ahora mismo');
    } else if (ahora) partes.push('Ahora: ', negrita(ahora.dataset.titulo), `, hasta las ${hora12(ahora.dataset.fin)}`);
    else {
      const n = +$('#in-pendientes').textContent;
      partes.push(n ? `No queda nada con hora. ${n === 1 ? 'Tienes 1 cosa' : `Tienes ${n} cosas`} por hacer.` : 'No tienes nada pendiente.');
    }
    const antes = p.textContent;
    p.replaceChildren(...partes);
    if (antes.trim() && antes !== p.textContent) saltar(p);
  }
  reloj();
  const cada = setInterval(reloj, 20000);
  document.addEventListener('visibilitychange', reloj);
  window.MRNav?.alSalir(() => clearInterval(cada));

  // ---------- Recordatorios ----------
  function sumar(id, n) {
    const b = $(id);
    b.textContent = Math.max(0, +b.textContent + n);
    if (id === '#in-hechos') b.nextElementSibling.textContent = b.textContent === '1' ? 'hecho' : 'hechos';
    saltar(b);
  }
  agenda.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-marcar]');
    if (!b || b.dataset.espera) return;
    const fila = b.closest('.in-fila');
    const hecho = b.getAttribute('aria-pressed') !== 'true';
    const pintar = (h) => { b.setAttribute('aria-pressed', String(h)); fila.classList.toggle('hecho', h); sumar('#in-pendientes', h ? -1 : 1); sumar('#in-hechos', h ? 1 : -1); reloj(); };
    b.dataset.espera = '1';
    pintar(hecho);
    try {
      // Uno que se repite pasó a su próxima fecha: para deshacer hay que devolverlo a la de hoy
      const vuelta = 'repite' in b.dataset ? { fecha: b.dataset.fecha, hora: b.dataset.horaReal || null } : {};
      await api('PATCH', `/api/tasks/${b.dataset.marcar}`, hecho ? { done: true } : { done: false, deshacer: true, ...vuelta });
    } catch (er) { pintar(!hecho); error(er.message); } finally { delete b.dataset.espera; }
  });

  const form = $('#in-nuevo');
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const campo = form.elements.title;
    const boton = form.querySelector('button');
    if (!campo.value.trim()) return campo.focus();
    if (boton.disabled) return;
    boton.disabled = true;
    try {
      const t = await api('POST', '/api/tasks', { title: campo.value.trim(), fecha: agenda.dataset.fecha });
      const li = $('#in-fila-nueva').content.firstElementChild.cloneNode(true);
      li.dataset.titulo = t.title;
      li.querySelector('strong').textContent = t.title;
      const check = li.querySelector('[data-marcar]');
      check.dataset.marcar = t.id;
      check.setAttribute('aria-label', `Marcar como hecho: ${t.title}`);
      li.classList.add('nueva');
      $('#in-sin-hora').prepend(li);
      $('#in-dia-caja').hidden = false;
      const libre = $('#in-libre');
      if (libre) libre.hidden = true;
      campo.value = '';
      sumar('#in-pendientes', 1);
      reloj();
    } catch (er) { error(er.message); } finally { boton.disabled = false; campo.focus(); }
  });

  // ---------- Sin internet: la página viene de una copia y se rehace con los datos del dispositivo ----------
  const crear = (html) => { const t = document.createElement('template'); t.innerHTML = html; return t.content; };
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  function filaDe(f, { atrasada = false, conHora = false } = {}) { // igual a inicio/_fila.blade.php
    const datos = f.repite ? ` data-fecha="${f.fecha}" data-hora-real="${f.hora_real ?? ''}" data-repite` : '';
    return `<li class="in-fila${f.hecho ? ' hecho' : ''}${atrasada ? ' atrasada' : ''}${f.en_curso ? ' en-curso' : ''}" style="--c: ${f.color}" data-tipo="${f.tipo}" data-titulo="${escapar(f.titulo)}"${f.hora ? ` data-hora="${f.hora}"` : ''}${f.fin ? ` data-fin="${f.fin}"` : ''}>
      ${conHora ? `<time class="in-hora">${hora12(f.hora)}</time>` : ''}
      ${f.tipo === 'recordatorio' ? `<button type="button" class="in-check" data-marcar="${f.id}" aria-pressed="${f.hecho}" aria-label="Marcar como hecho: ${escapar(f.titulo)}"${datos}>${icono('chulo')}</button>` : `<span class="in-ico">${icono(f.icono)}</span>`}
      <a href="${f.url}" class="in-txt"><strong>${escapar(f.titulo)}</strong>${f.detalle ? `<small>${escapar(f.detalle)}</small>` : ''}</a></li>`;
  }
  const barrasDe = (v) => { const m = Math.max(1, ...v); return `<span class="in-barras" aria-hidden="true">${v.map((x, i) => `<i style="--h: ${(x / m).toFixed(3)}; --n: ${i}"></i>`).join('')}</span>`; };
  function tarjeta(cual, grande, nota, valores, pronto) {
    const t = $(`[data-in="${cual}"]`);
    [...t.children].slice(1).forEach((x) => x.remove());
    t.append(crear(`<span class="in-grande">${escapar(grande)}</span><span class="in-nota">${escapar(nota)}</span>${valores ? barrasDe(valores) : ''}${pronto ? `<span class="in-pronto">${escapar(pronto)}</span>` : ''}`));
  }
  async function rearmar() {
    const W = await MROff.mundo();
    if (!W) return;
    const X = W.inicio();
    const A = X.agenda;
    agenda.dataset.fecha = X.hoy;
    const lista = (l, op) => l.map((f) => filaDe(f, op)).join('');
    const bloque = (titulo, l, op = {}, clase = '') => (l.length ? `<h3 class="in-sub${op.atrasada ? ' atrasado' : ''}">${titulo}</h3><ul class="in-filas${clase}">${lista(l, op)}</ul>` : '');
    const mas = (n) => (n > 0 ? `<a class="in-mas" href="/app/recordatorios">Ver los otros ${n}</a>` : '');
    const vacia = !['atrasados', 'con_hora', 'sin_hora', 'proximos', 'sin_fecha'].some((k) => A[k].length);
    const pie = agenda.querySelector('.in-pie');
    for (let x = $('#in-error').nextElementSibling; x && x !== pie;) { const s = x.nextElementSibling; x.remove(); x = s; }
    pie.before(crear(bloque('Atrasado', A.atrasados.slice(0, 4), { atrasada: true }) + mas(A.atrasados.length - 4) + bloque('Con hora', A.con_hora, { conHora: true }, ' horas')
      + `<div id="in-dia-caja" data-desplegable${A.sin_hora.length ? '' : ' hidden'}><h3 class="in-sub">En el día</h3><ul class="in-filas" id="in-sin-hora">${lista(A.sin_hora)}</ul></div>`
      + bloque('Próximos días', A.proximos) + bloque('Sin fecha', A.sin_fecha) + mas(A.sin_fecha_mas)
      + (vacia ? '<p class="in-libre" id="in-libre" data-desplegable>Tu día está libre. Escribe arriba lo primero que quieras hacer, o planea la semana en el calendario.</p>' : '')));
    const recs = Object.values(A).filter(Array.isArray).flat().filter((f) => f.tipo === 'recordatorio' && !f.hecho).length + A.sin_fecha_mas;
    $('#in-pendientes').textContent = recs;
    $('#in-hechos').textContent = X.hechos;
    $('#in-hechos').nextElementSibling.textContent = X.hechos === 1 ? 'hecho' : 'hechos';

    // Comida y agua
    const C = X.comida;
    const miles = (n) => String(Math.round(n)).replace(/\B(?=(\d{3})+$)/g, '.');
    const grande = comida.querySelector('.in-grande');
    const nota = comida.querySelector('.in-nota');
    if (C.lista || C.totales.kcal) {
      grande.innerHTML = `${miles(C.totales.kcal)} <small>de ${miles(C.meta.kcal)} kcal</small>`;
      if (!comida.querySelector('.in-barra:not(.agua)')) grande.after(crear('<div class="in-barra"><i></i></div>'));
      comida.querySelector('.in-barra:not(.agua) i').style.setProperty('--p', Math.min(1, C.totales.kcal / Math.max(1, C.meta.kcal)));
      nota.textContent = `Proteína: ${Math.round(C.totales.proteina)} de ${C.meta.proteina} g`;
    }
    comida.dataset.fecha = X.hoy;
    comida.dataset.meta = C.meta.agua;
    if (!espera && vasos !== C.agua) { vasos = guardados = C.agua; pintarAgua(); }

    const N = X.dinero;
    const pago = N.proximo ? `${N.proximo.nombre}, ${N.proximo.cuando}: ${N.proximo.monto}` : '';
    if (N.usa) tarjeta('dinero', N.mes, `Gastado este mes · hoy ${N.hoy}`, N.dias, pago);
    const S = X.deporte;
    if (S.usa) tarjeta('deporte', `${S.semana.sesiones} ${S.semana.sesiones === 1 ? 'sesión' : 'sesiones'}`, `Esta semana${S.semana.segundos ? ` · ${S.duracion}` : ''}${S.semana.metros ? ` · ${S.distancia}` : ''}`, S.semanas.map((s) => s.segundos), S.proxima ? `Sigue: ${S.proxima}` : '');
    const E = X.enfoque;
    if (E.semana.some((d) => d.minutos)) tarjeta('enfoque', `${E.hoy.minutos} min`, `De enfoque hoy${E.racha > 1 ? ` · ${E.racha} días seguidos` : ''}`, E.semana.map((d) => d.minutos));
    reloj();
  }

  // ---------- Agua ----------
  const comida = $('#in-comida');
  let vasos = +comida.dataset.vasos;
  let guardados = vasos;
  let espera = 0;
  function pintarAgua() {
    $('#in-vasos').textContent = vasos;
    saltar($('#in-vasos'));
    $('#in-agua-barra').style.setProperty('--p', Math.min(1, vasos / Math.max(1, +comida.dataset.meta)));
    comida.querySelector('[data-vaso="-1"]').disabled = vasos === 0;
  }
  async function guardarAgua() {
    clearTimeout(espera);
    espera = 0;
    const v = vasos;
    if (v === guardados) return;
    try { await api('PUT', '/api/alimentacion/agua', { fecha: comida.dataset.fecha, vasos: v }); guardados = v; } catch (er) { if (vasos === v) { vasos = guardados; pintarAgua(); } error(er.message); }
  }
  comida.addEventListener('click', (e) => {
    const b = e.target.closest('[data-vaso]');
    if (!b) return;
    vasos = Math.min(40, Math.max(0, vasos + +b.dataset.vaso));
    pintarAgua();
    clearTimeout(espera);
    espera = setTimeout(guardarAgua, 350); // varios toques seguidos se guardan una sola vez
  });
  // Si se va antes de que se guarde, se guarda ya
  const alIrse = () => { if (espera) fetch('/api/alimentacion/agua', { method: 'PUT', keepalive: true, credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ fecha: comida.dataset.fecha, vasos }) }).catch(() => {}); clearTimeout(espera); espera = 0; };
  window.addEventListener('pagehide', alIrse);
  window.MRNav?.alSalir(alIrse);

  if (window.MROff?.deAqui) rearmar();
})();
