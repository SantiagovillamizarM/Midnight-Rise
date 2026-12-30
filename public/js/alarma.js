// Alarma de los recordatorios. Mientras la app está abierta en este dispositivo (aunque sea en
// otra pestaña o detrás de otras ventanas), ella misma vigila la hora de cada recordatorio: al
// llegar suena el tono elegido y aparece una tarjeta con "Hecho" / "En 10 min" / "Silenciar".
// No depende de los avisos push (si están activos, también llegan y no se repite la alarma).
// Los importantes ocupan toda la pantalla, insisten hasta que se atienden, muestran una
// notificación del sistema que no se va sola y, si está abierta, salen en la ventana flotante
// (siempre encima de las demás ventanas, p. ej. mientras juegas).
// Con la app cerrada, el sistema muestra la notificación push con su propio sonido.
// Los tonos de la app se generan con Web Audio; el propio se descarga y se decodifica.
(() => {
  const nodoDatos = document.getElementById('datos-tono');
  if (!nodoDatos) return;
  let ajustes = JSON.parse(nodoDatos.textContent);
  const DURACION = 60; // segundos que suena si nadie lo atiende
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const dos = (n) => String(n).padStart(2, '0');
  const hora12 = (hhmm) => { const [h, m] = hhmm.split(':').map(Number); return new Date(2000, 0, 1, h, m).toLocaleTimeString('es-CO', { hour: 'numeric', minute: '2-digit' }); };

  // ---------- Audio ----------
  let ctx = null;
  const contexto = () => {
    if (!ctx) {
      const AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) return null;
      ctx = new AC();
    }
    return ctx;
  };
  // El navegador solo deja sonar después de que la persona tocó la página: se "despierta"
  // el audio con el primer toque, y así luego puede sonar aunque la pestaña esté de fondo
  const despertar = () => { const c = contexto(); if (c && c.state === 'suspended') c.resume().catch(() => {}); };
  ['pointerdown', 'keydown'].forEach((t) => addEventListener(t, despertar, { capture: true, passive: true }));

  // Cada tono: notas [frecuencia, inicio, duración, forma, volumen, frecuencia final] y largo del ciclo
  const TONOS = {
    campana: { largo: 2.2, notas: [[1318.5, 0, 1.3, 'sine', 0.32], [2637, 0, 0.5, 'sine', 0.08], [1046.5, 0.42, 1.5, 'sine', 0.3], [2093, 0.42, 0.5, 'sine', 0.07]] },
    digital: { largo: 1.5, notas: [0, 0.15, 0.3, 0.45].map((t) => [1975, t, 0.09, 'square', 0.07]) },
    suave: { largo: 2.6, notas: [[523.25, 0, 0.7], [659.25, 0.2, 0.7], [783.99, 0.4, 0.7], [1046.5, 0.6, 1.1]].map((n) => [...n, 'triangle', 0.26]) },
    pulso: { largo: 1.6, notas: [[660, 0, 0.32, 'triangle', 0.28, 990], [660, 0.4, 0.32, 'triangle', 0.28, 990]] },
  };

  const buferes = new Map(); // url → AudioBuffer del tono propio
  async function bufer(url) {
    if (!buferes.has(url)) {
      buferes.set(url, (async () => {
        const r = await fetch(url, { credentials: 'same-origin' });
        if (!r.ok) throw new Error('tono');
        const datos = await r.arrayBuffer();
        return new Promise((ok, mal) => contexto().decodeAudioData(datos, ok, mal));
      })().catch((e) => { buferes.delete(url); throw e; }));
    }
    return buferes.get(url);
  }

  let sonando = null; // { parar }

  /** Suena `tono` (o el propio) durante `segundos`; devuelve una función para pararlo. */
  async function tocar(tono, segundos) {
    parar();
    const c = contexto();
    if (!c) return false;
    if (c.state === 'suspended') await c.resume().catch(() => {});
    if (c.state !== 'running') return false;

    const salida = c.createGain();
    salida.connect(c.destination);
    const fuentes = [];
    const t0 = c.currentTime + 0.05;
    const fin = t0 + segundos;

    if (tono === 'propio' && ajustes.propio) {
      try {
        const b = await bufer(ajustes.propio.url);
        const s = c.createBufferSource();
        s.buffer = b;
        s.loop = b.duration < segundos;
        s.connect(salida);
        s.start(t0);
        s.stop(fin);
        fuentes.push(s);
      } catch {
        return tocar('campana', segundos);
      }
    } else {
      const def = TONOS[tono] || TONOS.campana;
      // Se programa todo de una vez en el reloj del audio: así no depende de los temporizadores,
      // que el navegador frena en las pestañas de fondo
      for (let ciclo = t0; ciclo < fin; ciclo += def.largo) {
        for (const [f, ini, dur, forma = 'sine', vol = 0.25, hasta] of def.notas) {
          const t = ciclo + ini;
          if (t >= fin) continue;
          const o = c.createOscillator();
          const g = c.createGain();
          o.type = forma;
          o.frequency.setValueAtTime(f, t);
          if (hasta) o.frequency.exponentialRampToValueAtTime(hasta, t + dur);
          g.gain.setValueAtTime(0.0001, t);
          g.gain.exponentialRampToValueAtTime(vol, t + 0.012);
          g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
          o.connect(g).connect(salida);
          o.start(t);
          o.stop(t + dur + 0.02);
          fuentes.push(o);
        }
      }
    }

    const yo = {
      parar() {
        if (sonando === yo) sonando = null;
        window.MRMusica?.spotify.subirPorAlarma(0);
        const ahora = c.currentTime;
        salida.gain.setTargetAtTime(0, ahora, 0.04);
        setTimeout(() => { fuentes.forEach((s) => { try { s.stop(); } catch {} }); salida.disconnect(); }, 250);
      },
    };
    sonando = yo;
    window.MRMusica?.spotify.subirPorAlarma(segundos * 1000); // si el volumen de Spotify está bajo, que se oiga
    setTimeout(() => { if (sonando === yo) sonando = null; }, segundos * 1000 + 300);
    return true;
  }

  function parar() { sonando?.parar(); }

  // ---------- Tarjeta de la alarma ----------
  let tarjeta = null;
  let actual = null; // aviso que se está mostrando

  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

  function cerrarNotificacion(tag) {
    navigator.serviceWorker?.ready
      .then((reg) => reg.getNotifications({ tag }))
      .then((ns) => ns.forEach((n) => n.close()))
      .catch(() => {});
  }

  // Texto de estado en la tarjeta y en la ventana flotante
  function estado(texto) {
    tarjeta?.querySelector('.alarma-estado') && (tarjeta.querySelector('.alarma-estado').textContent = texto);
    const f = flotante?.document.querySelector('.f-estado');
    if (f) f.textContent = texto;
  }

  function cerrar() {
    parar();
    insistir(false);
    const eraActual = actual;
    setTimeout(() => { if (!actual && eraActual) pintarFlotante(); }, 0);
    if (!tarjeta) return;
    const t = tarjeta;
    tarjeta = null;
    actual = null;
    t.classList.add('saliendo');
    setTimeout(() => t.remove(), 260);
  }

  // Hecho / En 10 min desde una alarma de la propia app (con la sesión, sin enlaces firmados)
  async function accionLocal(a, cual) {
    const url = cual === 'hecho' ? `/api/tasks/${a.local.id}` : `/api/tasks/${a.local.id}/posponer`;
    const r = await fetch(url, {
      method: cual === 'hecho' ? 'PATCH' : 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(cual === 'hecho' ? { done: true } : { cuanto: '10m' }),
    }).catch(() => null);
    if (!r?.ok) return null;
    const t = await r.json().catch(() => ({}));
    return { aviso: cual === 'posponer' && t.hora ? hora12(t.hora) : null };
  }

  async function accion(cual) {
    const a = actual;
    if (!a) return;
    const url = a.data?.[cual];
    parar();
    insistir(false);
    if (a.local && (cual === 'hecho' || cual === 'posponer')) {
      const botones = [tarjeta, flotante?.document].flatMap((d) => d ? [...d.querySelectorAll(`[data-alarma="${cual}"]`)] : []);
      botones.forEach((b) => { b.disabled = true; });
      const j = await accionLocal(a, cual);
      if (!j) {
        botones.forEach((b) => { b.disabled = false; });
        estado('No se pudo guardar. Revisa tu conexión.');
        return;
      }
      if (cual === 'posponer' && j.aviso) { estado(`Te lo recuerdo a las ${j.aviso}`); setTimeout(cerrar, 1200); } else cerrar();
      dispatchEvent(new CustomEvent('mr-recordatorios'));
      cargar();
      cerrarNotificacion(a.tag);
      return;
    }
    if (url) {
      const boton = tarjeta.querySelector(`[data-alarma="${cual}"]`);
      boton.disabled = true;
      const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => null);
      if (!r?.ok) {
        boton.disabled = false;
        tarjeta.querySelector('.alarma-estado').textContent = 'No se pudo guardar. Revisa tu conexión.';
        return;
      }
      const j = await r.json().catch(() => ({}));
      if (cual === 'posponer' && j.aviso) {
        tarjeta.querySelector('.alarma-estado').textContent = `Te lo recuerdo a las ${j.aviso}`;
        setTimeout(cerrar, 1200);
      } else {
        cerrar();
      }
      dispatchEvent(new CustomEvent('mr-recordatorios'));
    } else {
      cerrar();
    }
    cerrarNotificacion(a.tag);
  }

  async function mostrar(aviso) {
    if (tarjeta) tarjeta.remove();
    actual = aviso;
    tarjeta = document.createElement('div');
    tarjeta.className = `alarma${aviso.importante ? ' importante' : ''}`;
    tarjeta.setAttribute('role', 'alertdialog');
    tarjeta.setAttribute('aria-modal', 'false');
    tarjeta.setAttribute('aria-labelledby', 'alarma-titulo');
    const conBotones = aviso.data?.hecho;
    tarjeta.innerHTML = `
      <div class="alarma-caja">
        <div class="alarma-icono" aria-hidden="true"><i></i><i></i>${icono('campana')}</div>
        <p class="alarma-eyebrow">${aviso.importante ? '★ Importante' : aviso.tipo === 'evento' ? 'Evento' : 'Recordatorio'}</p>
        <strong id="alarma-titulo">${escapar(aviso.importante ? String(aviso.title).replace(/^★ /, '') : aviso.title)}</strong>
        ${aviso.body ? `<p class="alarma-cuerpo">${escapar(aviso.body)}</p>` : ''}
        ${aviso.imagenes?.length ? `<div class="alarma-imgs">${aviso.imagenes.slice(0, 2).map((im) => `<img src="${escapar(im.url)}" alt="">`).join('')}</div>` : ''}
        <p class="alarma-estado" aria-live="polite"></p>
        <div class="alarma-botones">
          ${conBotones ? `<button type="button" class="alarma-hecho" data-alarma="hecho">${icono('chulo')} Hecho</button>
          <button type="button" data-alarma="posponer">${icono('reloj')} En 10 min</button>` : ''}
          <button type="button" data-alarma="silenciar">${conBotones ? 'Silenciar' : 'Cerrar'}</button>
        </div>
      </div>`;
    document.body.append(tarjeta);
    tarjeta.addEventListener('click', (e) => {
      const b = e.target.closest('[data-alarma]');
      if (!b) {
        // Si el navegador no dejó sonar, tocar la tarjeta lo arranca
        if (tarjeta.dataset.mudo) arrancar();
        return;
      }
      if (b.dataset.alarma === 'silenciar') {
        if (sonando) { parar(); b.textContent = 'Cerrar'; b.dataset.alarma = 'cerrar'; } else cerrar();
        return;
      }
      if (b.dataset.alarma === 'cerrar') return cerrar();
      accion(b.dataset.alarma);
    });
    tarjeta.querySelector('button')?.focus({ preventScroll: true });
    pintarFlotante();
    if (aviso.importante) {
      // Que se note aunque estés en otra cosa: notificación que no se va sola y se intenta traer la ventana al frente
      try { window.focus(); } catch {}
      if (document.hidden || !document.hasFocus()) notificar(aviso);
    }
    if (aviso.alarma === false) { estado(''); return; }
    await arrancar();
    if (aviso.importante) insistir(true);
  }

  // Los importantes vuelven a sonar cada 2 minutos (hasta 5 veces) mientras nadie los atienda
  let relojInsiste = null;
  function insistir(si) {
    clearInterval(relojInsiste);
    relojInsiste = null;
    if (!si) return;
    let veces = 0;
    relojInsiste = setInterval(() => {
      if (!tarjeta || !actual || ++veces > 5) return insistir(false);
      if (!sonando) arrancar();
      if (document.hidden || !document.hasFocus()) notificar(actual);
    }, 120000);
  }

  // Notificación del sistema desde la propia app (si dio permiso): sale encima de lo que estés haciendo
  function notificar(aviso) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    navigator.serviceWorker?.ready.then((reg) => reg.showNotification(aviso.title, {
      body: aviso.body || '', tag: aviso.tag, renotify: true, requireInteraction: true,
      vibrate: [700, 250, 700, 250, 700], icon: '/app-icons/icon-192.png', badge: '/app-icons/icon-192.png',
      data: { url: '/app/recordatorios' },
    })).catch(() => {});
  }

  async function arrancar() {
    if (!tarjeta || !actual) return;
    const t = tarjeta;
    const ok = await tocar(ajustes.tono, DURACION);
    if (t !== tarjeta) return;
    if (ok) {
      delete t.dataset.mudo;
      t.querySelector('.alarma-estado').textContent = '';
    } else {
      t.dataset.mudo = '1';
      t.querySelector('.alarma-estado').textContent = 'Toca aquí para escuchar el tono.';
    }
  }

  addEventListener('keydown', (e) => { if (e.key === 'Escape' && tarjeta) cerrar(); });

  // El service worker le pasa el aviso a una sola ventana abierta (la que esté a la vista)
  navigator.serviceWorker?.addEventListener('message', (e) => {
    const d = e.data;
    if (d?.tipo !== 'alarma' || !d.aviso) return;
    dispatchEvent(new CustomEvent('mr-recordatorios'));
    // Si la propia app ya sonó por este recordatorio hace poco, no se repite
    const tag = String(d.aviso.tag || '');
    const id = tag.startsWith('rec-') ? Number(tag.slice(4)) : tag; // eventos: "ev-ID-fecha"
    if (id && Date.now() - (ultimos()[id] || 0) < 10 * 60000) return;
    if (id) anotar(id);
    if (d.aviso.alarma) mostrar(d.aviso);
  });

  // ---------- La app vigila la hora de cada recordatorio ----------
  const ULTIMOS = 'mr-alarmas';
  const abierta = Date.now();
  let pendientes = [];
  let eventos = []; // avisos de eventos del calendario de las próximas horas
  const ultimos = () => { try { return JSON.parse(localStorage.getItem(ULTIMOS) || '{}'); } catch { return {}; } };
  function anotar(id) {
    const u = ultimos();
    u[id] = Date.now();
    // Se guardan solo los de los últimos 2 días
    Object.keys(u).forEach((k) => { if (Date.now() - u[k] > 2 * 864e5) delete u[k]; });
    try { localStorage.setItem(ULTIMOS, JSON.stringify(u)); } catch {}
  }
  const vence = (t) => { const [y, mo, d] = t.fecha.split('-').map(Number); const [h, mi] = (t.hora || '08:00').split(':').map(Number); return MRZona.instante(y, mo, d, h, mi); };

  async function cargar() {
    try {
      const r = await fetch('/api/tasks', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!r.ok) return;
      pendientes = (await r.json()).filter((t) => !t.done && t.fecha).map((t) => ({ ...t, cuando: vence(t) }));
      const re = await fetch('/api/calendario/alarmas', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (re.ok) eventos = (await re.json()).map((e) => ({ ...e, ms: Date.parse(e.cuando) }));
      pintarFlotante();
    } catch {}
  }

  function vigilar() {
    const ahora = Date.now();
    // Suenan los que llegaron a su hora con la app abierta (o máximo 2 min antes de abrirla)
    const desde = Math.max(abierta - 2 * 60000, ahora - 90 * 60000);
    for (const t of pendientes) {
      const ms = t.cuando.getTime();
      if (ms > ahora || ms < desde) continue;
      if ((ultimos()[t.id] || 0) >= ms - 60000) continue; // ya sonó por esta vez
      anotar(t.id);
      const cuando = t.hora ? `Ahora · ${hora12(t.hora)}` : 'Hoy';
      mostrar({
        title: (t.important ? '★ ' : '') + t.title,
        body: cuando + (t.notes ? ` · ${t.notes.slice(0, 120)}` : ''),
        tag: `rec-${t.id}`,
        alarma: t.alarma ?? ajustes.alarma ?? true,
        importante: !!t.important,
        data: { hecho: true },
        local: { id: t.id },
        imagenes: t.imagenes || [],
      });
      if (!t.important && (document.hidden || !document.hasFocus())) notificar({ title: t.title, body: cuando, tag: `rec-${t.id}` });
      pintarFlotante(true);
      return; // uno a la vez
    }
    // Eventos del calendario con aviso
    for (const e of eventos) {
      if (e.ms > ahora || e.ms < desde) continue;
      if ((ultimos()[e.clave] || 0) >= e.ms - 60000) continue;
      anotar(e.clave);
      mostrar({ title: (e.importante ? '★ ' : '') + e.title, body: e.body, tag: e.clave, alarma: e.alarma, importante: !!e.importante, tipo: 'evento' });
      if (!e.importante && (document.hidden || !document.hasFocus())) notificar({ title: e.title, body: e.body, tag: e.clave });
      break;
    }
    pintarFlotante(true);
  }

  cargar();
  setInterval(vigilar, 15000);
  setInterval(cargar, 5 * 60000);
  // Cuando la lista cambia (se crea, edita o completa algo) se vuelve a leer
  addEventListener('mr-tareas-cambiaron', () => setTimeout(cargar, 300));
  addEventListener('mr-recordatorios', () => setTimeout(cargar, 300));
  addEventListener('mr-eventos-cambiaron', () => setTimeout(cargar, 300));
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { cargar().then(vigilar); } });

  // ---------- Ventana flotante (siempre encima de las demás ventanas) ----------
  // Usa "Picture-in-Picture de documento" (Chrome y Edge de escritorio). Solo se puede abrir con un
  // toque de la persona; una vez abierta se queda encima aunque cambies de programa o estés jugando.
  let flotante = null;
  const puedeFlotar = 'documentPictureInPicture' in window;
  const ESTILO_FLOTANTE = `
    *{box-sizing:border-box}html,body{margin:0;height:100%}
    body{display:grid;place-items:center;padding:12px;background:#05060a;color:#f2f3f8;font:14px/1.4 system-ui,-apple-system,'Segoe UI',sans-serif;overflow:hidden}
    .f{width:100%;display:grid;gap:8px;text-align:center}
    .f-nox{width:46px;height:40px;margin:0 auto}.f-nox polygon{fill:#f7f7fb}.f-nox .ojo{fill:#000}
    .f-eti{font:600 10px/1 ui-monospace,monospace;letter-spacing:.2em;text-transform:uppercase;color:#9aa6ff}
    .f-titulo{font-size:16px;font-weight:700;overflow-wrap:anywhere}
    .f-sub{font-size:12px;color:#a3a6b8}
    .f-botones{display:flex;gap:6px;justify-content:center;flex-wrap:wrap}
    .f-botones button{height:34px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.16);background:rgba(255,255,255,.06);color:#fff;font:inherit;font-size:13px;font-weight:600;cursor:pointer}
    .f-botones .hecho{background:#fff;color:#000;border-color:#fff}
    .f-estado{min-height:1em;font-size:12px;color:#9aa6ff}
    body.alarma{background:radial-gradient(120% 120% at 50% 0%,rgba(122,138,255,.35),#05060a 70%);animation:f-late 1.2s ease-in-out infinite}
    body.importante{background:radial-gradient(120% 120% at 50% 0%,rgba(245,196,107,.45),#05060a 70%)}
    body.importante .f-eti{color:#f5c46b}
    @keyframes f-late{50%{box-shadow:inset 0 0 0 3px rgba(255,255,255,.5)}}`;
  const noxFlotante = '<svg class="f-nox" viewBox="44 -2 160 120" aria-hidden="true"><polygon points="104,3 103,37 168,3 145,49 195,39 161,63 175,78 151,79 161,95 143,87 134,103 115,108 104,105 94,105 92,92 80,90 87,82 52,62 82,63 67,54 88,52"/><polygon class="ojo" points="95,81 116,90 113,94 103,90"/><polygon class="ojo" points="142,81 121,90 124,94 134,90"/></svg>';

  function pintarFlotante(soloTiempo = false) {
    if (!flotante) return;
    const d = flotante.document;
    if (actual) {
      if (soloTiempo && d.body.classList.contains('alarma')) return;
      const a = actual;
      d.body.className = `alarma${a.importante ? ' importante' : ''}`;
      d.body.innerHTML = `<div class="f">${noxFlotante}
        <div class="f-eti">${a.importante ? '★ Importante' : a.tipo === 'evento' ? 'Evento' : 'Recordatorio'}</div>
        <div class="f-titulo">${escapar(String(a.title).replace(/^★ /, ''))}</div>
        ${a.body ? `<div class="f-sub">${escapar(a.body)}</div>` : ''}
        <div class="f-estado"></div>
        <div class="f-botones">
          ${a.data?.hecho ? '<button type="button" class="hecho" data-alarma="hecho">Hecho</button><button type="button" data-alarma="posponer">En 10 min</button>' : ''}
          <button type="button" data-alarma="cerrar">${a.data?.hecho ? 'Silenciar' : 'Cerrar'}</button>
        </div></div>`;
      return;
    }
    const ahora = Date.now();
    const proximo = pendientes.filter((t) => t.cuando.getTime() > ahora).sort((x, y) => x.cuando - y.cuando)[0];
    let falta = '';
    if (proximo) {
      const min = Math.round((proximo.cuando - ahora) / 60000);
      falta = min < 60 ? `en ${Math.max(min, 1)} min` : min < 1440 ? `en ${Math.floor(min / 60)} h ${min % 60 ? `${min % 60} min` : ''}` : MRZona.local(proximo.cuando).toLocaleDateString('es-CO', { weekday: 'short', day: 'numeric', month: 'short' });
    }
    d.body.className = '';
    d.body.innerHTML = `<div class="f">${noxFlotante}
      <div class="f-eti">Nox vigilando</div>
      ${proximo ? `<div class="f-titulo">${escapar(proximo.title)}</div><div class="f-sub">${proximo.hora ? hora12(proximo.hora) + ' · ' : ''}${escapar(falta)}</div>`
        : '<div class="f-sub">No tienes recordatorios con fecha pendientes.</div>'}
      <div class="f-sub">Si llega uno, te aviso aquí encima de todo.</div></div>`;
  }

  async function abrirFlotante() {
    if (!puedeFlotar) return false;
    if (flotante) { flotante.focus(); return true; }
    try {
      flotante = await window.documentPictureInPicture.requestWindow({ width: 320, height: 210 });
    } catch { flotante = null; return false; }
    const st = flotante.document.createElement('style');
    st.textContent = ESTILO_FLOTANTE;
    flotante.document.head.append(st);
    flotante.document.title = 'Midnight Rise · Recordatorios';
    flotante.document.addEventListener('click', (e) => {
      const b = e.target.closest('[data-alarma]');
      if (!b) return;
      if (b.dataset.alarma === 'cerrar') return cerrar();
      accion(b.dataset.alarma);
    });
    flotante.addEventListener('pagehide', () => { flotante = null; dispatchEvent(new CustomEvent('mr-flotante', { detail: false })); });
    pintarFlotante();
    dispatchEvent(new CustomEvent('mr-flotante', { detail: true }));
    return true;
  }
  setInterval(() => pintarFlotante(true), 30000);
  addEventListener('mr-sincronizado', cargar);

  // Para la pantalla de ajustes (avisos.js)
  window.MRAlarma = {
    ajustes: () => ajustes,
    actualizar(nuevos) {
      if (nuevos.propio?.url !== ajustes.propio?.url) buferes.clear();
      ajustes = nuevos;
      dispatchEvent(new CustomEvent('mr-tono', { detail: nuevos }));
    },
    probar: (tono) => tocar(tono, tono === 'propio' ? 8 : TONOS[tono]?.largo * 2 || 4),
    parar,
    puedeFlotar,
    abrirFlotante,
    flotanteAbierta: () => !!flotante,
    cerrarFlotante: () => flotante?.close(),
  };
})();
