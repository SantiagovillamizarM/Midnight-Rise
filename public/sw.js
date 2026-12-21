// Service worker: permite instalar la app y que abra aunque no haya internet.
// CSS y JS llevan ?v=<fecha del archivo> (lo pone @v() en Blade), así que NO hace falta
// tocar este archivo cuando cambian: una URL nueva = descarga nueva.
// Sube VERSION solo si cambias la lógica de este archivo o la lista de abajo.
const VERSION = 'v30';
const CACHE = `midnight-rise-${VERSION}`;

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
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Solo GET del mismo dominio. La API siempre va a internet (datos frescos).
  if (req.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) {
    return;
  }

  // Páginas: siempre desde internet. Solo la landing se guarda para verla sin conexión;
  // las páginas de la app NO se guardan (tienen datos de la cuenta y tokens de seguridad).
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
