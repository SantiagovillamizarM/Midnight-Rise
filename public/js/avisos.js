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
      apagado: ['Activa los avisos', 'Te avisamos en este dispositivo cuando un recordatorio llegue a su hora, aunque la app esté cerrada. Los de todo el día, a las 8:00 a. m.'],
      activo: ['Avisos activados', 'Este dispositivo te avisará a la hora de cada recordatorio. Desde la notificación puedes marcarlo como hecho o posponerlo 10 minutos.'],
      bloqueado: ['Los avisos están bloqueados', 'Diste "No permitir". Para activarlos, abre los ajustes del sitio o de la app en tu navegador y permite las notificaciones.'],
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
