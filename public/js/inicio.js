// Inicio: mueve el astro por el arco del día, dice qué sigue, marca y agrega recordatorios y cuenta el agua.
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const dia = $('#in-dia');
  if (!dia) return;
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

  // ---------- La hora: astro, lo que ya pasó y lo que sigue ----------
  // La misma curva que App\Support\Inicio::enArco
  const enArco = (min) => { const t = min / 1440; return [3 + t * 94, 96 - Math.sin(Math.PI * t) ** 0.55 * 88]; };
  const falta = (min) => { const h = Math.floor(min / 60); const m = min % 60; return min < 60 ? `${min} min` : m ? `${h} h ${m} min` : `${h} h`; };

  function reloj() {
    const a = MRZona.ahora();
    // Cambió el día con la app abierta: todo lo de hoy es otro
    if (`${a.getFullYear()}-${dos(a.getMonth() + 1)}-${dos(a.getDate())}` !== agenda.dataset.fecha && !document.hidden && !$('#in-nuevo input').value) {
      if (sessionStorage.getItem('mr-in-dia') !== a.toDateString()) { sessionStorage.setItem('mr-in-dia', a.toDateString()); (window.MRNav?.ir ?? ((u) => location.replace(u)))('/app', { reemplazar: true }); return; }
    }
    const min = a.getHours() * 60 + a.getMinutes();
    const [x, y] = enArco(min);
    dia.style.setProperty('--x', x.toFixed(2));
    dia.style.setProperty('--y', y.toFixed(2));
    dia.classList.toggle('dia', min >= 360 && min < 1110);
    dia.querySelectorAll('.in-punto').forEach((p) => p.classList.toggle('paso', +p.dataset.min < min));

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
})();
