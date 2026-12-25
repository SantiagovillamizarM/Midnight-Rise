// Alarma de los recordatorios: cuando llega el aviso (push) y la app está abierta en este
// dispositivo (aunque sea en otra pestaña), suena el tono elegido y aparece una tarjeta con
// "Hecho" / "En 10 min" / "Silenciar". Con la app cerrada, el sistema muestra la notificación
// con su propio sonido (los navegadores no dejan poner un tono a las notificaciones).
// Los tonos de la app se generan con Web Audio; el propio se descarga y se decodifica.
(() => {
  const nodoDatos = document.getElementById('datos-tono');
  if (!nodoDatos) return;
  let ajustes = JSON.parse(nodoDatos.textContent);
  const DURACION = 60; // segundos que suena si nadie lo atiende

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
        const ahora = c.currentTime;
        salida.gain.setTargetAtTime(0, ahora, 0.04);
        setTimeout(() => { fuentes.forEach((s) => { try { s.stop(); } catch {} }); salida.disconnect(); }, 250);
      },
    };
    sonando = yo;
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

  function cerrar() {
    parar();
    if (!tarjeta) return;
    const t = tarjeta;
    tarjeta = null;
    actual = null;
    t.classList.add('saliendo');
    setTimeout(() => t.remove(), 260);
  }

  async function accion(cual) {
    const a = actual;
    if (!a) return;
    const url = a.data?.[cual];
    parar();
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
    tarjeta.className = 'alarma';
    tarjeta.setAttribute('role', 'alertdialog');
    tarjeta.setAttribute('aria-modal', 'false');
    tarjeta.setAttribute('aria-labelledby', 'alarma-titulo');
    const conBotones = aviso.data?.hecho;
    tarjeta.innerHTML = `
      <div class="alarma-caja">
        <div class="alarma-icono" aria-hidden="true"><i></i><i></i>${icono('campana')}</div>
        <p class="alarma-eyebrow">Recordatorio</p>
        <strong id="alarma-titulo">${escapar(aviso.title)}</strong>
        ${aviso.body ? `<p class="alarma-cuerpo">${escapar(aviso.body)}</p>` : ''}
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
    await arrancar();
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
    if (d.aviso.alarma) mostrar(d.aviso);
  });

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
  };
})();
