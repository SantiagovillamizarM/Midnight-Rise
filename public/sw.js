// Service worker: permite instalar la app y que abra aunque no haya internet.
// CSS y JS llevan ?v=<fecha del archivo> (lo pone @v() en Blade), así que NO hace falta
// tocar este archivo cuando cambian: una URL nueva = descarga nueva.
// Sube VERSION solo si cambias la lógica de este archivo o la lista de abajo.
const VERSION = 'v49';
const CACHE = `midnight-rise-${VERSION}`;
// Páginas del gym (para usarlo sin señal). Se borran al cerrar sesión (auth.js).
const PAGINAS = 'mr-paginas';

// Solo archivos sin versión que casi nunca cambian.
const ARCHIVOS_BASE = [
  '/offline.html',
  '/logo.svg',
  '/app-icons/icon-192.png',
  '/app-icons/icon-512.png',
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((c) => c.addAll(ARCHIVOS_BASE)));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE && k !== PAGINAS).map((k) => caches.delete(k))))
      .then(recalentar)
  );
  self.clients.claim();
});

// Versión nueva: el caché de CSS/JS empezó vacío. Se vuelven a bajar los de las páginas del
// gym guardadas, para que sigan abriendo bien sin señal.
async function recalentar() {
  try {
    const paginas = await caches.open(PAGINAS);
    const cache = await caches.open(CACHE);
    for (const req of await paginas.keys()) {
      const html = await (await paginas.match(req)).text();
      for (const [, url] of html.matchAll(/(?:href|src)="(\/(?:css|js)\/[^"]+)"/g)) {
        if (await cache.match(url)) continue;
        const res = await fetch(url).catch(() => null);
        if (res?.ok) await guardar(cache, new Request(url), res);
      }
    }
  } catch {}
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  if (url.origin !== location.origin) return;

  // Formularios (POST) sin señal: la página "sin conexión" en vez del error del navegador
  if (req.method !== 'GET') {
    if (req.mode === 'navigate') event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
    return;
  }

  // La API siempre va a internet (datos frescos)
  if (url.pathname.startsWith('/api/')) return;

  // Descargas (CSV): siempre de internet, nunca se guardan
  if (url.pathname.startsWith('/app/gym/exportar/')) return;

  // Cambio de pantalla sin recargar (public/js/navegar.js): cuenta como abrir la página
  const suave = req.headers.has('X-MR-Nav');

  // Gym: funciona sin señal (ver public/js/gym-sync.js)
  if ((req.mode === 'navigate' || suave) && /^\/app\/gym(\/|$)/.test(url.pathname)) {
    event.respondWith(paginaGym(event));
    return;
  }

  if (suave) return;

  // Resto de páginas: siempre desde internet. Solo la landing se guarda para verla sin conexión;
  // las demás páginas de la app NO se guardan (tienen datos de la cuenta).
  if (req.mode === 'navigate') {
    const esLanding = url.pathname === '/';
    event.respondWith(
      fetch(req)
        .then((res) => {
          if (esLanding && res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(req, copy));
          }
          return res;
        })
        .catch(() => (esLanding ? caches.match(req) : Promise.resolve(null))
          .then((r) => r || caches.match('/offline.html')))
    );
    return;
  }

  // El manifest cambia según el entorno: siempre desde internet.
  if (url.pathname === '/manifest.json') return;

  // CSS, JS, íconos: primero lo guardado (rápido), si no, internet.
  event.respondWith(
    caches.match(req).then((cached) =>
      cached ||
      fetch(req).then((res) => {
        if (res.ok) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => guardar(c, req, copy));
        }
        return res;
      })
    )
  );
});

// Guarda la versión nueva de un archivo y borra las anteriores (mismo archivo, otro ?v=).
async function guardar(cache, req, res) {
  const nueva = new URL(req.url);
  if (nueva.searchParams.has('v')) {
    for (const vieja of await cache.keys()) {
      const u = new URL(vieja.url);
      if (u.pathname === nueva.pathname && u.search !== nueva.search) await cache.delete(vieja);
    }
  }
  await cache.put(req, res);
}

// Páginas del gym: de internet si responde rápido; si no hay señal o tarda, la copia guardada.
// (Con mala señal una petición puede quedarse colgada mucho rato: por eso el límite.)
async function paginaGym(event) {
  const req = event.request;
  const cache = await caches.open(PAGINAS);
  const red = fetch(req).then((res) => {
    // Solo páginas normales: no redirecciones (p. ej. al login si la sesión venció)
    if (res.ok && !res.redirected) cache.put(req, res.clone());
    return res;
  });
  event.waitUntil(red.catch(() => {}));

  const guardada = await cache.match(req, { ignoreSearch: true });
  if (!guardada) return red.catch(() => caches.match('/offline.html'));

  const limite = new Promise((ok) => setTimeout(() => ok(guardada), 3500));
  return Promise.race([red, limite]).catch(() => guardada);
}

// ---------- Aviso del fin del descanso (gym) ----------
// Con el celular bloqueado la página se congela y no puede sonar ni vibrar. La página le dice
// aquí a qué hora termina el descanso y este service worker muestra la notificación a esa hora.
// Cada mensaje nuevo reemplaza al anterior ({ fin: 0 } = cancelar). El navegador deja vivo
// un evento unos 5 minutos como mucho: la página lo vuelve a mandar al bloquear el celular,
// así que el límite cuenta desde ahí.
let descanso = null; // { id, soltar }
self.addEventListener('message', (event) => {
  const d = event.data;
  if (!d || d.tipo !== 'descanso') return;
  descanso?.soltar();
  descanso = null;
  if (!d.fin || d.fin <= Date.now()) return;

  const id = Math.random();
  event.waitUntil(new Promise((soltar) => {
    const reloj = setTimeout(async () => {
      if (descanso?.id === id) descanso = null;
      try {
        if (!(await entrenoALaVista())) await avisarDescanso(d);
      } finally {
        soltar();
      }
    }, Math.min(d.fin - Date.now(), 5 * 60 * 1000));
    descanso = { id, soltar: () => { clearTimeout(reloj); soltar(); } };
  }));
});

// Si el entreno está abierto y a la vista, la página misma avisa (sin notificación)
async function entrenoALaVista() {
  const ventanas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  return ventanas.some((c) => c.visibilityState === 'visible' && new URL(c.url).pathname === '/app/gym/en-vivo');
}

function avisarDescanso(d) {
  return self.registration.showNotification('¡A darle! Terminó el descanso', {
    body: d.siguiente ? `Sigue: ${d.siguiente}` : 'Vuelve al entreno.',
    tag: 'mr-descanso',
    renotify: true,
    vibrate: [300, 120, 300, 120, 300],
    icon: '/app-icons/icon-192.png',
    badge: '/app-icons/icon-192.png',
    data: { url: '/app/gym/en-vivo' },
  });
}

// ---------- Avisos de los recordatorios (push desde el servidor) ----------
self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data?.json() ?? {}; } catch { d = { title: event.data?.text() }; }
  event.waitUntil((async () => {
    await self.registration.showNotification(d.title || 'Midnight Rise', {
      body: d.body || '',
      tag: d.tag || 'mr-aviso',
      renotify: true,
      // Con tono: se queda en pantalla y vibra largo hasta que lo atiendan. El sonido lo pone
      // el sistema (las notificaciones web no permiten un tono propio); si la app está abierta,
      // ella suena el tono elegido.
      requireInteraction: !!d.alarma,
      silent: false,
      vibrate: d.alarma ? [700, 250, 700, 250, 700, 250, 700] : [200, 100, 200],
      icon: '/app-icons/icon-192.png',
      badge: '/app-icons/icon-192.png',
      actions: d.actions || [],
      data: { url: d.url || '/app/recordatorios', ...(d.data || {}) },
    });
    // Una sola ventana abierta suena la alarma (la que esté a la vista, si hay); las demás
    // solo actualizan la lista
    const ventanas = await self.clients.matchAll({ type: 'window' });
    const elegida = ventanas.find((c) => c.focused) ?? ventanas.find((c) => c.visibilityState === 'visible') ?? ventanas[0];
    ventanas.forEach((c) => c.postMessage(c === elegida ? { tipo: 'alarma', aviso: d } : { tipo: 'recordatorios' }));
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const datos = event.notification.data || {};
  // Botones "Hecho" / "En 10 min": se resuelven sin abrir la app
  const accion = event.action && datos[event.action];
  if (accion) {
    event.waitUntil((async () => {
      const res = await fetch(accion, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => null);
      if (!res?.ok) {
        await self.registration.showNotification('No se pudo guardar', {
          body: 'Revisa tu conexión y ábrelo en la app.', tag: 'mr-error', icon: '/app-icons/icon-192.png', data: { url: datos.url },
        });
      } else if (event.action === 'posponer') {
        const r = await res.json().catch(() => ({}));
        if (r.aviso) {
          await self.registration.showNotification(`Te lo recuerdo a las ${r.aviso}`, {
            body: event.notification.title, tag: 'mr-pospuesto', silent: true, icon: '/app-icons/icon-192.png', data: { url: datos.url },
          });
          setTimeout(() => self.registration.getNotifications({ tag: 'mr-pospuesto' }).then((n) => n.forEach((x) => x.close())), 4000);
        }
      }
      const ventanas = await self.clients.matchAll({ type: 'window' });
      ventanas.forEach((c) => c.postMessage({ tipo: 'recordatorios' }));
    })());
    return;
  }
  const url = datos.url || '/app/gym';
  event.waitUntil((async () => {
    const ventanas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const abierta = ventanas.find((c) => new URL(c.url).pathname === url) ?? ventanas[0];
    if (abierta) {
      await abierta.focus();
      if (new URL(abierta.url).pathname !== url) await abierta.navigate(url).catch(() => {});
      return;
    }
    await self.clients.openWindow(url);
  })());
});
