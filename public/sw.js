// Service worker: permite instalar la app y que abra aunque no haya internet.
// Cuando cambies CSS/JS, sube este número para que los dispositivos se actualicen.
const VERSION = 'v29';
const CACHE = `midnight-rise-${VERSION}`;

const ARCHIVOS_BASE = [
  '/offline.html',
  '/css/site.css?v=4',
  '/css/landing.css?v=18',
  '/js/landing.js?v=4',
  '/logo.svg',
  '/js/install.js?v=2',
  '/js/tasks.js?v=2',
  '/css/auth.css?v=4',
  '/js/auth.js?v=1',
  '/app-icons/icon-192.png',
  '/app-icons/icon-512.png',
  '/manifest.json',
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

  // CSS, JS, íconos: primero lo guardado (rápido), si no, internet.
  event.respondWith(
    caches.match(req).then((cached) =>
      cached ||
      fetch(req).then((res) => {
        if (res.ok) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(req, copy));
        }
        return res;
      })
    )
  );
});
