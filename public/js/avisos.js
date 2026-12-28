// Avisos de los recordatorios en este dispositivo (Web Push): activar, probar y desactivar.
(() => {
  const caja = document.getElementById('avisos');
  if (!caja) return;
  const { clave } = JSON.parse(document.getElementById('datos-avisos').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const titulo = caja.querySelector('[data-titulo]');
  const texto = caja.querySelector('[data-texto]');
  const activar = caja.querySelector('[data-activar]');
  const probar = caja.querySelector('[data-probar]');
  const quitar = caja.querySelector('[data-quitar]');

  const soporta = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const esIOS = /iphone|ipad|ipod/i.test(navigator.userAgent);

  // Clave pública VAPID (base64url) → bytes
  const bytes = (b64) => {
    const s = atob((b64 + '='.repeat((4 - (b64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(s, (c) => c.charCodeAt(0));
  };

  const api = (method, url, body) => fetch(url, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
    body: body ? JSON.stringify(body) : undefined,
  });

  function pintar(estado, extra = '') {
    caja.dataset.estado = estado;
    activar.hidden = !['apagado', 'error'].includes(estado);
    probar.hidden = quitar.hidden = estado !== 'activo';
    const T = {
      cargando: ['Avisos', 'Revisando…'],
      apagado: ['Activa los avisos', 'Te avisamos a la hora de cada recordatorio, aunque la app esté cerrada (los de todo el día, a las 8:00 a. m.).'],
      activo: ['Avisos activados', 'Desde la notificación puedes marcarlo como hecho o posponerlo 10 minutos.'],
      bloqueado: ['Los avisos están bloqueados', 'Diste "No permitir". Para activarlos, abre los ajustes del sitio o de la app en tu navegador y permite las notificaciones.'],
      escritorio: ['Avisos en este computador', 'Te aviso mientras el programa esté abierto, aunque lo cierres con la ✕ y quede junto al reloj.'],
      nosoporta: ['Sin avisos en este navegador', esIOS ? 'En iPhone, los avisos funcionan con la app instalada en la pantalla de inicio (iOS 16.4 o más nuevo).' : 'Este navegador no permite notificaciones. Prueba con Chrome, Edge, Firefox o Safari actualizados.'],
      error: ['No se pudieron activar', extra || 'Inténtalo de nuevo en un momento.'],
    }[estado];
    titulo.textContent = T[0];
    texto.textContent = T[1];
  }

  async function registro() {
    return (await navigator.serviceWorker.getRegistration()) || navigator.serviceWorker.register('/sw.js');
  }

  async function revisar() {
    if (window.MREscritorio) return pintar('escritorio');
    if (!soporta) return pintar('nosoporta');
    if (Notification.permission === 'denied') return pintar('bloqueado');
    const reg = await registro();
    const sub = await reg.pushManager.getSubscription();
    if (sub && Notification.permission === 'granted') {
      // Se vuelve a mandar por si el servidor no la tiene (p. ej. otra cuenta en este dispositivo)
      api('POST', '/api/push', sub.toJSON()).catch(() => {});
      return pintar('activo');
    }
    pintar('apagado');
  }

  activar.addEventListener('click', async () => {
    activar.disabled = true;
    try {
      const permiso = await Notification.requestPermission();
      if (permiso !== 'granted') return pintar(permiso === 'denied' ? 'bloqueado' : 'apagado');
      const reg = await navigator.serviceWorker.ready;
      let sub = await reg.pushManager.getSubscription();
      // Si la suscripción es de otra clave (cambió en el servidor), se renueva
      if (sub && sub.options?.applicationServerKey) {
        const actual = new Uint8Array(sub.options.applicationServerKey);
        if (actual.join() !== bytes(clave).join()) { await sub.unsubscribe(); sub = null; }
      }
      sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(clave) });
      const res = await api('POST', '/api/push', sub.toJSON());
      if (!res.ok) throw new Error();
      pintar('activo');
    } catch {
      pintar('error', navigator.onLine ? '' : 'Necesitas conexión para activarlos.');
    } finally {
      activar.disabled = false;
    }
  });

  probar.addEventListener('click', async () => {
    probar.disabled = true;
    const antes = probar.textContent;
    probar.textContent = 'Enviando…';
    try {
      const res = await api('POST', '/api/push/probar');
      probar.textContent = res.ok ? '¡Enviado!' : 'No llegó';
      if (!res.ok) await revisar();
    } catch {
      probar.textContent = 'Sin conexión';
    }
    setTimeout(() => { probar.textContent = antes; probar.disabled = false; }, 2500);
  });

  quitar.addEventListener('click', async () => {
    quitar.disabled = true;
    try {
      const sub = await (await registro()).pushManager.getSubscription();
      if (sub) {
        await api('DELETE', '/api/push', { endpoint: sub.endpoint }).catch(() => {});
        await sub.unsubscribe();
      }
      pintar('apagado');
    } finally {
      quitar.disabled = false;
    }
  });

  pintar('cargando');
  revisar().catch(() => pintar('apagado'));
})();

// Ajustes de los avisos: grupos (recordatorios, gym) que se pueden apagar, y el sonido:
// si suenan con tono o solo notifican, qué tono, y subir uno propio.
(() => {
  const panel = document.getElementById('rec-sonido');
  const boton = document.querySelector('[data-sonido]');
  if (!panel || !boton) return;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  let a = JSON.parse(document.getElementById('datos-tono').textContent);
  const { rutinas = [] } = JSON.parse(document.getElementById('datos-avisos').textContent);
  const MINUTOS = [10, 15, 30, 45, 60];
  let mensaje = '';
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;

  async function enviar(method, url, body) {
    const r = await fetch(url, {
      method,
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
      body: body instanceof FormData ? body : body ? JSON.stringify(body) : undefined,
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(Object.values(j.errors ?? {})[0]?.[0] ?? (r.status === 413 ? 'El archivo pesa mucho (máximo 2 MB).' : 'No se pudo guardar.'));
    a = j;
    window.MRAlarma?.actualizar(j);
  }

  function pintar() {
    const tonos = Object.entries(a.tonos).map(([k, n]) => [k, n]);
    if (a.propio) tonos.push(['propio', a.propio.nombre || 'Mi tono']);
    const g = a.grupos;
    panel.dataset.alarma = String(a.alarma);
    panel.innerHTML = `
      <h3 class="rec-sonido-h">Grupos de avisos</h3>
      <div class="rec-grupos-avisos">
        <div class="rec-grupo-aviso" data-on="${g.recordatorios}">
          <span class="rec-grupo-icono">${icono('check')}</span>
          <div class="rec-grupo-txt">
            <strong>Recordatorios</strong>
            <small>A la hora de cada recordatorio.</small>
          </div>
          <button type="button" class="rec-switch" role="switch" aria-checked="${g.recordatorios}" data-grupo="recordatorios" aria-label="Avisos de recordatorios"><i></i></button>
        </div>
        <div class="rec-grupo-aviso" data-on="${g.gym}">
          <span class="rec-grupo-icono gym">${icono('pesa')}</span>
          <div class="rec-grupo-txt">
            <strong>Gym</strong>
            <small>«Prepárate para entrenar»
              <select data-gym-min aria-label="Cuánto antes" ${g.gym ? '' : 'disabled'}>${MINUTOS.map((m) => `<option value="${m}" ${g.gym_min === m ? 'selected' : ''}>${m} min</option>`).join('')}</select>
              antes de la hora de cada rutina.</small>
            ${rutinas.length
              ? `<ul class="rec-grupo-rutinas">${rutinas.map((r) => `<li>${icono('reloj')}<b>${escapar(r.nombre)}</b> ${escapar(r.dias)} · ${escapar(r.hora)}</li>`).join('')}</ul>`
              : `<p class="rec-grupo-vacio">Ninguna rutina tiene hora todavía. <a href="/app/gym">Ponla en tus rutinas del gym</a>.</p>`}
          </div>
          <button type="button" class="rec-switch" role="switch" aria-checked="${g.gym}" data-grupo="gym" aria-label="Avisos del gym"><i></i></button>
        </div>
      </div>

      <h3 class="rec-sonido-h">Sonido de los recordatorios</h3>
      <div class="rec-sonido-fila">
        <span class="rec-sonido-etq">Cuando llegue la hora</span>
        <div class="rec-seg" role="radiogroup" aria-label="Cuando llegue la hora">
          <button type="button" role="radio" aria-checked="${a.alarma}" data-modo="1">${icono('sonido')} Tono y notificación</button>
          <button type="button" role="radio" aria-checked="${!a.alarma}" data-modo="0">${icono('campana')} Solo notificación</button>
        </div>
      </div>
      <p class="rec-sonido-ayuda">Es lo que usan los recordatorios nuevos; cada uno se puede cambiar al editarlo.</p>
      <div class="rec-sonido-fila rec-sonido-tonos">
        <span class="rec-sonido-etq">Tono</span>
        <div class="rec-tonos" role="radiogroup" aria-label="Tono">
          ${tonos.map(([k, n]) => `<button type="button" role="radio" aria-checked="${a.tono === k}" data-tono="${k}" title="Elegir y escuchar">${icono('play')}<span>${escapar(n)}</span></button>`).join('')}
        </div>
      </div>
      <div class="rec-sonido-subir">
        <label class="rec-avisos-sec">${icono('sumar')} ${a.propio ? 'Cambiar mi tono' : 'Subir mi tono'}<input type="file" accept="audio/*,.mp3,.m4a,.ogg,.wav,.aac,.opus" data-subir hidden></label>
        ${a.propio ? `<button type="button" class="rec-avisos-sec" data-quitar-tono>${icono('basura')} Quitar mi tono</button>` : ''}
        <span class="rec-sonido-msj" role="status">${escapar(mensaje)}</span>
      </div>
      <p class="rec-sonido-nota">${icono('info')} El tono suena cuando Midnight Rise está abierto en este dispositivo, aunque estés en otra pantalla. Con la app cerrada te llega la notificación con el sonido de tu celular o PC (los navegadores no dejan cambiarlo) y se queda en pantalla, vibrando, hasta que la atiendas.</p>`;
  }

  const decir = (t) => { mensaje = t; const m = panel.querySelector('.rec-sonido-msj'); if (m) m.textContent = t; };

  function alternar(abrir = panel.hidden || panel.dataset.cerrando !== undefined) {
    // Se abre y se cierra suave (despliegue.js); sin él, de golpe
    if (window.MRDespliegue) window.MRDespliegue.poner(panel, abrir); else panel.hidden = !abrir;
    boton.setAttribute('aria-expanded', String(abrir));
    if (abrir) { mensaje = ''; pintar(); } else window.MRAlarma?.parar();
  }
  boton.addEventListener('click', () => alternar());
  // Desde el gym ("Cambiar"): llega abierto
  if (location.hash === '#ajustes-avisos') {
    alternar(true);
    requestAnimationFrame(() => panel.scrollIntoView({ block: 'start', behavior: 'smooth' }));
  }

  panel.addEventListener('click', async (e) => {
    const modo = e.target.closest('[data-modo]');
    const tono = e.target.closest('[data-tono]');
    const grupo = e.target.closest('[data-grupo]');
    try {
      if (grupo) {
        const k = grupo.dataset.grupo;
        const valor = !a.grupos[k];
        a.grupos[k] = valor; pintar();
        await enviar('PATCH', '/api/tono', { [k]: valor });
        decir(`${k === 'gym' ? 'Avisos del gym' : 'Avisos de recordatorios'} ${valor ? 'activados' : 'apagados'}.`);
      } else if (modo) {
        const alarma = modo.dataset.modo === '1';
        if (alarma === a.alarma) return;
        a.alarma = alarma; pintar();
        await enviar('PATCH', '/api/tono', { alarma });
        decir(alarma ? 'Listo: sonará el tono.' : 'Listo: solo llegará la notificación.');
      } else if (tono) {
        const k = tono.dataset.tono;
        const ok = await window.MRAlarma?.probar(k);
        if (k !== a.tono) {
          a.tono = k; pintar();
          await enviar('PATCH', '/api/tono', { tono: k });
        }
        decir(ok === false ? 'Sube el volumen o toca de nuevo para escucharlo.' : '');
      } else if (e.target.closest('[data-quitar-tono]')) {
        window.MRAlarma?.parar();
        await enviar('DELETE', '/api/tono/archivo');
        mensaje = 'Se quitó tu tono.'; pintar();
      }
    } catch (err) {
      decir(err.message);
    }
  });

  panel.addEventListener('change', async (e) => {
    const min = e.target.closest('[data-gym-min]');
    if (min) {
      try {
        await enviar('PATCH', '/api/tono', { gym_min: +min.value });
        decir(`Listo: te aviso ${min.value} min antes de entrenar.`);
      } catch (err) { decir(err.message); }
      return;
    }
    const input = e.target.closest('[data-subir]');
    if (!input?.files[0]) return;
    const archivo = input.files[0];
    if (archivo.size > 2 * 1024 * 1024) return decir('El archivo pesa mucho (máximo 2 MB).');
    decir('Subiendo…');
    try {
      const fd = new FormData();
      fd.append('archivo', archivo);
      await enviar('POST', '/api/tono/archivo', fd);
      mensaje = 'Listo, ese es tu tono.'; pintar();
      window.MRAlarma?.probar('propio');
    } catch (err) {
      decir(err.message);
    }
  });
})();
