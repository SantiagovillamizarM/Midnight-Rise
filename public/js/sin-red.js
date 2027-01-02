// La app sin internet. Todas las pantallas piden y guardan sus datos con fetch('/api/…'), así que aquí se
// envuelve fetch y ellas no se enteran:
//  - Guardar: el cambio se anota primero en el dispositivo (la cola, en localStorage) y luego se manda. Si no
//    hay señal se queda ahí, la pantalla recibe la respuesta que habría dado el servidor (la calcula
//    sin-red-mundo.js) y se sube solo cuando vuelve internet. Cada cambio lleva su código (X-MR-Op): aunque se
//    mande dos veces, el servidor lo hace una (App\Http\Middleware\CambioUnico).
//  - Leer: si no hay señal o quedan cambios por subir, contesta la copia del dispositivo (App\Support\Copia)
//    con esos cambios encima.
//  - Lo que de verdad necesita internet (Spotify, subir canciones o fotos, la contraseña…) lo dice claro.
// Las páginas las guarda y las sirve sw.js. Va en el <head> sin defer: los demás archivos ya encuentran fetch listo.
(() => {
  const usuario = document.querySelector('meta[name="mr-usuario"]')?.content;
  if (!usuario || !window.MRMundo) return;

  const COLA = `mr-cola:${usuario}`;
  const IDS = `mr-ids:${usuario}`;
  const FALLIDAS = `mr-fallidas:${usuario}`;
  const VERSION = `mr-copia-v:${usuario}`; // cambia cuando se guarda una copia nueva (para las otras pestañas)
  const CACHE = 'mr-datos';
  const PARTES = ['tareas', 'eventos', 'gym', 'deporte', 'comida', 'dinero', 'musica', 'perfil'];
  const NECESITA = 'Esto necesita internet. Inténtalo cuando vuelva la conexión.';
  const red = window.fetch.bind(window);
  const leerClave = (k, si) => { try { return JSON.parse(localStorage.getItem(k)) ?? si; } catch { return si; } };
  const dormir = (ms) => new Promise((ok) => setTimeout(ok, ms));
  const uuid = () => crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));

  // ---------- La cola ----------
  // listo: ya está en el servidor pero la copia del dispositivo todavía no lo trae
  const cola = () => leerClave(COLA, []);
  const ponerCola = (l) => localStorage.setItem(COLA, JSON.stringify(l));
  const enviando = new Set(); // los que se están mandando ahora mismo desde esta pestaña
  const porSubir = () => cola().filter((o) => !o.listo && !enviando.has(o.uuid));
  const fallidas = () => leerClave(FALLIDAS, []);
  function cambiarOp(id, cambios) { ponerCola(cola().map((o) => (o.uuid === id ? { ...o, ...cambios } : o))); }
  function quitarOp(id) { ponerCola(cola().filter((o) => o.uuid !== id)); }
  function nuevoTmp() { // ids de mentira: grandes, para que no choquen, y siempre subiendo
    const t = Math.max(Date.now() * 100, +(localStorage.getItem('mr-tmp') || 0) + 100);
    localStorage.setItem('mr-tmp', String(t));
    return t;
  }
  const mapa = () => leerClave(IDS, {});
  function anotarIds(op, json) {
    const ids = MRMundo.rutaDe(op.metodo, op.url)?.ids(json ?? {}) ?? [];
    if (!ids.some(Boolean)) return;
    const m = mapa();
    ids.forEach((id, i) => { if (id) m[-(op.tmp + i)] = id; });
    const claves = Object.keys(m);
    claves.slice(0, Math.max(0, claves.length - 800)).forEach((k) => delete m[k]);
    localStorage.setItem(IDS, JSON.stringify(m));
  }
  const partesDe = (op) => MRMundo.rutaDe(op.metodo, op.url)?.partes ?? [];

  /** Cómo se le dice a la persona lo que hizo ("Recordatorio «Pan»"). */
  function describir({ metodo, url, cuerpo: b = {} }) {
    const que = [
      [/tasks/, 'Recordatorio'], [/^\/api\/listas/, 'Grupo'], [/eventos/, 'Evento'], [/movimientos/, 'Movimiento'], [/cuentas/, 'Cuenta'], [/categorias/, 'Categoría'], [/fijos/, 'Pago fijo'], [/dinero\/metas/, 'Meta de ahorro'], [/deudas/, 'Deuda'], [/dinero/, 'Ajuste de dinero'],
      [/agua$/, 'Vasos de agua'], [/entradas|repetir|usar$/, 'Comida'], [/guardadas/, 'Comida guardada'], [/alimentos|favoritos/, 'Alimento'], [/alimentacion/, 'Tu meta de comida'], [/sesiones/, 'Sesión de deporte'], [/deporte\/metas/, 'Meta de deporte'], [/deportes/, 'Deporte'],
      [/musica\/listas/, 'Lista de música'], [/enfoque/, 'Bloque de enfoque'], [/musica/, 'Música'], [/perfil$/, 'Tu perfil'], [/tono/, 'Avisos'], [/gym\/peso/, 'Tu peso'], [/rutinas/, 'Rutina'], [/entrenos/, 'Entreno'], [/ejercicios/, 'Ejercicio'], [/gym/, 'Gym'],
    ].find(([re]) => re.test(url.split('?')[0]))?.[1] ?? 'Cambio';
    const nombre = b.title ?? b.nombre ?? b.name ?? b.titulo ?? b.persona ?? b.nota;
    return que + (nombre ? ` «${String(nombre).slice(0, 40)}»` : metodo === 'DELETE' ? ' (borrar)' : '');
  }

  // ---------- La copia de los datos ----------
  let copia = null; // { v, partes }
  let hecho = null; // { llave, W } el mundo ya armado
  const direccion = (p) => `/mr-copia/${usuario}/${p}`;
  async function leerCopia() {
    const v = localStorage.getItem(VERSION);
    if (!v || !('caches' in window)) return null;
    if (copia?.v === v) return copia;
    try {
      const c = await caches.open(CACHE);
      const l = await Promise.all(PARTES.map(async (p) => [p, await (await c.match(direccion(p)))?.json()]));
      if (l.some(([, x]) => !x)) return null;
      copia = { v, partes: Object.fromEntries(l) };
      return copia;
    } catch { return null; }
  }
  /** Los datos de la copia con los cambios por subir encima, o null si todavía no hay copia. */
  async function mundo() {
    const c = await leerCopia();
    if (!c) return null;
    const entrenos = (window.MRGym?.todos() ?? []).filter((e) => !e.descartado);
    const ops = localStorage.getItem(COLA) ?? '';
    const llave = [c.v, ops, localStorage.getItem(IDS), entrenos.map((e) => `${e.uuid}${e.fin}`)].join('|');
    if (hecho?.llave === llave) return hecho.W;
    const W = MRMundo.crear(c.partes, { mapa: mapa(), entrenos });
    for (const op of cola()) { try { W.aplicar(op); } catch (e) { if (!e.estado) console.error(e); } }
    hecho = { llave, W };
    return W;
  }

  let escrituras = 0;
  let relojCopia = null;
  function programarCopia(ms = 3000) { clearTimeout(relojCopia); relojCopia = setTimeout(() => bajar(), ms); }
  /** Baja la copia (entera o solo las partes que cambiaron) y olvida los cambios que ya vienen en ella. */
  async function bajar(partes = null) {
    if (!('caches' in window)) return false;
    if (enviando.size) { programarCopia(1500); return false; }
    partes ??= localStorage.getItem(VERSION) ? [...new Set(cola().filter((o) => o.listo).flatMap(partesDe))] : PARTES;
    if (!partes.length) return true;
    const [t, antes] = [Date.now(), escrituras];
    try {
      const r = await conLimite(red(`/api/copia?partes=${partes.join()}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }), 25000);
      if (!r.ok) return false;
      const j = await r.json();
      if (String(j.usuario) !== usuario) return false;
      if (antes !== escrituras || enviando.size) { programarCopia(); return false; } // cambió algo mientras bajaba
      const c = await caches.open(CACHE);
      await Promise.all(Object.entries(j.partes).map(([p, x]) => c.put(direccion(p), new Response(JSON.stringify(x), { headers: { 'Content-Type': 'application/json' } }))));
      ponerCola(cola().filter((o) => !(o.listo && o.listo <= t && partesDe(o).every((p) => partes.includes(p)))));
      localStorage.setItem(VERSION, String(Date.now()) + Math.random().toString(36).slice(2, 6));
      if (partes.length === PARTES.length) localStorage.setItem(`${VERSION}:t`, String(t));
      return true;
    } catch { return false; }
  }

  // ---------- ¿Hay internet? ----------
  let enLinea = navigator.onLine !== false;
  let visto = 0; // la última vez que contestó el servidor
  let espera = 0;
  let relojRed = null;
  const caido = (r) => [502, 503, 504, 521, 522, 523].includes(r.status);
  function hayRed(si) {
    if (si) { visto = Date.now(); espera = 0; }
    if (si === enLinea) return;
    enLinea = si;
    if (si) { sincronizar(); dispatchEvent(new CustomEvent('mr-red', { detail: { enLinea } })); } else { reintentar(); dispatchEvent(new CustomEvent('mr-red', { detail: { enLinea } })); }
    pintar();
  }
  function reintentar(ms) {
    clearTimeout(relojRed);
    espera = Math.min(30000, espera ? espera * 1.7 : 4000);
    relojRed = setTimeout(async () => {
      relojRed = null;
      if (document.hidden && !porSubir().length) return reintentar(30000);
      if (porSubir().length) return sincronizar();
      if (await probar()) hayRed(true); else reintentar();
    }, ms ?? espera);
  }
  /** Que haya un reintento programado, sin aplazar el que ya esté (un cambio nuevo no alarga la espera). */
  const asegurarReintento = () => { if (!relojRed) reintentar(); };
  async function probar(ms = 6000) {
    if (navigator.onLine === false) return false;
    try { 
      const r = await conLimite(red('/app/gym/token', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' }), ms);
      if (r.ok) ponerToken((await r.json()).token);
      return !caido(r);
    } catch { return false; }
  }
  function conLimite(promesa, ms) {
    let t;
    return Promise.race([promesa, new Promise((_, mal) => { t = setTimeout(() => mal(new TypeError('sin respuesta')), ms); })]).finally(() => clearTimeout(t));
  }

  // ---------- Mandar un cambio ----------
  const ponerToken = (t) => document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', t);
  const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
  async function renovarToken() {
    const r = await red('/app/gym/token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!r.ok) return false;
    ponerToken((await r.json()).token);
    return true;
  }
  /** Manda uno. Devuelve la respuesta (con su texto ya leído), o null si no hubo señal. */
  async function mandar(op, { limite = 10000, keepalive = false } = {}) {
    const m = mapa();
    for (let vez = 0; ; vez++) {
      let r;
      let texto;
      try {
        const corte = keepalive ? null : new AbortController();
        const t = corte && setTimeout(() => corte.abort(), limite);
        try {
          r = await red(MRMundo.traducir(op.url, m), {
            method: op.metodo, credentials: 'same-origin', keepalive, signal: corte?.signal,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token(), 'X-MR-Op': op.uuid, 'X-MR-Cuando': String(op.cuando) },
            body: JSON.stringify(MRMundo.traducir(op.cuerpo ?? {}, m)),
          });
          texto = await r.text();
        } finally { clearTimeout(t); }
      } catch { return null; }
      if (caido(r)) return null;
      if (r.status === 419 && !vez && await renovarToken().catch(() => false)) continue;
      return { estado: r.status, ok: r.ok, texto, esperar: +r.headers.get('Retry-After') || 0 };
    }
  }
  const json = (t) => { try { return JSON.parse(t); } catch { return null; } };
  const responder = (estado, cuerpo, extra = {}) => new Response([204, 205, 304].includes(estado) ? null : typeof cuerpo === 'string' ? cuerpo : JSON.stringify(cuerpo ?? {}), { status: estado, headers: { 'Content-Type': 'application/json', ...extra } });
  const negar = (texto) => responder(422, { message: texto, errors: { red: [texto] }, sin_red: true }, { 'X-MR-Local': '1' });
  function subido(op, texto) {
    anotarIds(op, json(texto));
    const { portada, ...cuerpo } = op.cuerpo ?? {}; // la carátula pesa mucho y aquí ya no hace falta
    cambiarOp(op.uuid, { listo: Date.now(), cuerpo });
  }

  async function guardar(metodo, url, cuerpo, { keepalive = false } = {}) {
    const op = { uuid: uuid(), metodo, url, cuerpo, cuando: Date.now(), tmp: nuevoTmp() };
    escrituras++;
    // Al cerrar la página no da tiempo de esperar: queda anotado y se manda; si no alcanza, se sube después
    if (keepalive) {
      ponerCola([...cola(), op]);
      if (!enLinea || porSubir().length > 1) return responder(200, {});
    } else {
      if (porSubir().length && enLinea) await Promise.race([sincronizar(), dormir(5000)]);
      if (!enLinea || porSubir().length) return anotarAqui(op);
      try { ponerCola([...cola(), op]); } catch { /* sin espacio: se manda igual */ }
    }
    enviando.add(op.uuid);
    let r;
    try { r = await mandar(op, { keepalive }); } finally { enviando.delete(op.uuid); escrituras++; }
    if (!r) { // se fue la señal a mitad de camino: puede que haya llegado, por eso conserva su código
      hayRed(false);
      quitarOp(op.uuid);
      return anotarAqui(op);
    }
    hayRed(true);
    if (r.ok) { subido(op, r.texto); programarCopia(); } else quitarOp(op.uuid);
    return responder(r.estado, r.texto);
  }

  /** Sin señal: se anota en el dispositivo y se contesta lo que habría contestado el servidor. */
  async function anotarAqui(op) {
    const W = await mundo();
    if (!W) return negar('Sin conexión. Abre la app una vez con internet para poder usarla sin señal.');
    let r;
    try {
      if (op.cuerpo?.portada && op.url.includes('/musica/')) throw new MRMundo.Rechazo('Para cambiar la carátula necesitas internet.', 'red');
      r = W.aplicar(op);
    } catch (e) {
      hecho = null;
      if (!e.estado) { console.error(e); return negar(NECESITA); }
      return responder(e.estado, e.json, { 'X-MR-Local': '1' });
    }
    hecho = null;
    try { ponerCola([...cola(), op]); } catch { return negar('No queda espacio en este dispositivo para guardar más cambios.'); }
    pintar(true);
    asegurarReintento();
    return responder(r.estado, r.json, { 'X-MR-Local': '1' });
  }

  // ---------- Subir lo pendiente ----------
  let subiendo = null;
  let sinSesion = false;
  function sincronizar() {
    subiendo ??= (navigator.locks ? navigator.locks.request(COLA, subirTodo) : subirTodo()).catch(console.error).finally(() => { subiendo = null; pintar(); });
    return subiendo;
  }
  async function subirTodo() {
    let subidos = 0;
    const tocadas = new Set();
    const total = porSubir().length;
    if (!total) return;
    pintar();
    for (let op = porSubir()[0]; op; op = porSubir()[0]) {
      enviando.add(op.uuid);
      let r;
      try { r = await mandar(op, { limite: 20000 }); } finally { enviando.delete(op.uuid); }
      if (!r) { hayRed(false); asegurarReintento(); break; }
      hayRed(true);
      if (r.ok || (r.estado === 404 && op.metodo === 'DELETE')) { // borrar algo que ya no está: listo también
        subido(op, r.texto);
        sinSesion = false;
        subidos++;
        partesDe(op).forEach((p) => tocadas.add(p));
      } else if (r.estado === 401 || r.estado === 419) { sinSesion = true; break; } else if (r.estado === 429) {
        reintentar(Math.max(5, r.esperar) * 1000);
        break;
      } else if (r.estado >= 500 && (op.intentos ?? 0) < 4) {
        cambiarOp(op.uuid, { intentos: (op.intentos ?? 0) + 1 });
        reintentar();
        break;
      } else { // el servidor no lo acepta: se quita de la cola y se le dice a la persona
        quitarOp(op.uuid);
        const j = json(r.texto);
        localStorage.setItem(FALLIDAS, JSON.stringify([...fallidas(), { uuid: op.uuid, que: describir(op), motivo: Object.values(j?.errors ?? {})[0]?.[0] ?? (r.estado === 404 ? 'Ya no existe.' : j?.message) ?? 'El servidor no lo aceptó.', cuando: op.cuando }].slice(-30)));
        subidos++;
        partesDe(op).forEach((p) => tocadas.add(p));
      }
      pintar();
    }
    if (!subidos) return;
    await bajar([...tocadas]);
    if (!porSubir().length) festejar();
    dispatchEvent(new CustomEvent('mr-sincronizado', { detail: { partes: [...tocadas] } }));
    if ([...tocadas].includes('gym') || esInicio()) alDia();
  }

  // ---------- Leer ----------
  const LEIBLES = /^\/api\/(tasks|listas|calendario|calendario\/alarmas|deporte|alimentacion|dinero|musica)$/;
  async function leer(url, op) {
    if (porSubir().length && enLinea) await Promise.race([sincronizar(), dormir(4000)]);
    const deAqui = async () => {
      const W = await mundo();
      const x = W?.leer(url);
      if (x === undefined) return null;
      if (x.incompleto) avisar('Sin internet solo están los últimos 13 meses.');
      return responder(200, x, { 'X-MR-Local': '1' });
    };
    if (!enLinea || navigator.onLine === false || porSubir().length) { const r = await deAqui(); if (r) return r; }
    let llego = false;
    const pedido = red(url, op).then((r) => { if (caido(r)) throw new TypeError('caído'); llego = true; hayRed(true); return r; });
    // Con mala señal un pedido puede quedarse colgado: pasados 4 segundos contesta la copia
    const lento = dormir(4000).then(() => (llego ? pedido : deAqui())).then((r) => r ?? pedido);
    try { return await Promise.race([pedido, lento]); } catch (e) {
      if (op?.signal?.aborted) throw e;
      hayRed(false);
      const r = await deAqui();
      if (r) return r;
      throw e;
    }
  }

  // ---------- fetch ----------
  window.fetch = function (entrada, op = {}) {
    if (typeof entrada !== 'string') return red(entrada, op);
    const u = new URL(entrada, location.href);
    if (u.origin !== location.origin) return red(entrada, op);
    const metodo = (op.method || 'GET').toUpperCase();
    const url = u.pathname + u.search;
    if (metodo === 'GET') return LEIBLES.test(u.pathname) ? leer(url, op) : red(entrada, op);
    if ((op.body == null || typeof op.body === 'string') && MRMundo.rutaDe(metodo, url)) {
      return guardar(metodo, url, op.body ? json(op.body) ?? {} : {}, { keepalive: !!op.keepalive });
    }
    if (!u.pathname.startsWith('/api/')) return red(entrada, op);
    return red(entrada, op).then((r) => { hayRed(true); return r; }, (e) => {
      if (op.signal?.aborted) throw e;
      if (navigator.onLine === false) hayRed(false);
      return negar(NECESITA);
    });
  };

  // ---------- Los formularios del gym (peso, rutinas, editar…) ----------
  /** "ejercicios[0][nombre]" → objetos y listas, como los arma PHP. */
  function comoObjeto(datos) {
    const raiz = {};
    for (const [k, v] of datos) {
      if (k === '_token' || k === '_method' || typeof v !== 'string') continue;
      const ruta = [k.split('[')[0], ...[...k.matchAll(/\[([^\]]*)\]/g)].map((m) => m[1])];
      let o = raiz;
      ruta.forEach((p, i) => {
        if (p === '') p = Object.keys(o).length;
        if (i === ruta.length - 1) o[p] = v; else o = o[p] ??= {};
      });
    }
    return raiz;
  }
  document.addEventListener('submit', async (e) => {
    const f = e.target;
    if (e.defaultPrevented || f.method !== 'post') return;
    const u = new URL(f.getAttribute('action') || location.href, location.href);
    const datos = new FormData(f, e.submitter);
    const metodo = String(datos.get('_method') || 'POST').toUpperCase();
    if (!u.pathname.startsWith('/app/gym/') || !MRMundo.rutaDe(metodo, u.pathname)) return;
    if (enLinea && navigator.onLine !== false && !porSubir().length && !esCopia() && Date.now() - visto < 8000) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (porSubir().length) await Promise.race([sincronizar(), dormir(5000)]);
    if (!porSubir().length && await probar(3500)) {
      hayRed(true);
      datos.set('_token', token()); // la página puede venir de la copia, con una llave vieja
      return MRNav.enviar(f, datos);
    }
    hayRed(false);
    const r = await anotarAqui({ uuid: uuid(), metodo, url: u.pathname, cuerpo: comoObjeto(datos), cuando: Date.now(), tmp: nuevoTmp() });
    f.querySelectorAll('[type="submit"]').forEach((b) => { b.disabled = false; b.classList.remove('pf-enviando'); });
    if (!r.ok) { const j = await r.json(); return avisar(Object.values(j.errors ?? {})[0]?.[0] ?? j.message, true); }
    avisar('Guardado en este dispositivo. Se verá aquí cuando vuelva internet.');
    if (metodo === 'DELETE' || /\/(rutinas|perfil)/.test(u.pathname)) setTimeout(() => { if (!/^\/app\/gym\/?$/.test(location.pathname)) location.assign('/app/gym'); }, 1400);
  });

  /** Antes de cerrar sesión (lo llama el layout). false = mejor no. */
  async function salir() {
    if (!porSubir().length && enLinea) return true;
    if (!await probar()) { hayRed(false); avisar('Para cerrar sesión necesitas internet.', true); return false; }
    hayRed(true);
    await Promise.race([sincronizar(), dormir(8000)]);
    const n = porSubir().length;
    return !n || confirm(`${n === 1 ? 'Queda 1 cambio' : `Quedan ${n} cambios`} sin subir. Se guarda${n === 1 ? '' : 'n'} en este dispositivo y se sube${n === 1 ? '' : 'n'} cuando vuelvas a entrar. ¿Cerrar sesión?`);
  }

  // ---------- Volver a poner al día una página que se abrió de la copia ----------
  const esInicio = () => location.pathname === '/app';
  const esCopia = () => 'copia' in document.documentElement.dataset; // la marca sw.js
  let pendienteAlDia = false;
  function alDia() {
    if (/en-vivo|\/editar$|\/rutinas\/|gym\/perfil/.test(location.pathname)) return; // está llenando algo
    if (!esInicio() && !location.pathname.startsWith('/app/gym')) return;
    const a = document.activeElement;
    if ((a?.matches?.('input, textarea, select') && a.value) || document.querySelector('dialog[open], [popover]:popover-open, .guia')) { pendienteAlDia = true; return; }
    pendienteAlDia = false;
    MRNav.ir(location.href, { reemplazar: true });
  }
  addEventListener('mr-red', (e) => { if (e.detail.enLinea && esCopia() && !porSubir().length) alDia(); });
  setInterval(() => { if (pendienteAlDia && enLinea) alDia(); }, 5000);

  // ---------- Dejar todo listo para abrirlo sin señal ----------
  const PAGINAS = ['/app', '/app/recordatorios', '/app/calendario', '/app/deporte', '/app/alimentacion', '/app/dinero', '/app/musica', '/app/perfil', '/app/gym/historial', '/app/gym/calendario', '/app/gym/peso', '/app/gym/ejercicios', '/app/gym/rutinas/nueva', '/app/gym/rutinas/pegar', '/app/gym/perfil'];
  async function preparar() {
    if (!enLinea || !('caches' in window) || !navigator.serviceWorker?.controller) return;
    const archivos = [...document.querySelectorAll('script[data-fijo][src]')].map((s) => s.getAttribute('src')).join();
    const antes = leerClave(`mr-preparado:${usuario}`, {});
    if (antes.archivos === archivos && Date.now() - antes.t < 3 * 36e5) return;
    try {
      const c = await caches.open('mr-paginas');
      const pedidos = new Set();
      for (const p of PAGINAS) {
        if (!enLinea) return;
        const r = await red(p, { credentials: 'same-origin', headers: { 'X-MR-Preparar': '1' } });
        if (!r.ok || r.redirected) { if (r.status === 401 || r.redirected) return; continue; }
        const html = await r.clone().text();
        await c.put(p, r);
        const nuevos = [...html.matchAll(/(?:href|src)="(\/(?:css|js)\/[^"]+)"/g)].map((m) => m[1]).filter((x) => !pedidos.has(x));
        nuevos.forEach((x) => pedidos.add(x));
        await Promise.all(nuevos.map((x) => red(x).catch(() => {})));
        await dormir(250);
      }
      // Las carátulas, la foto y las imágenes de los recordatorios
      const W = await mundo();
      const m = await caches.open(CANCIONES);
      const imagenes = W ? [...new Set(JSON.stringify([W.perfil, W.tareas]).match(/\/app\/(?:perfil\/(?:foto|portada)|recordatorios\/imagen\/)[^"]*/g) ?? [])].map((u) => [c, new URL(u, location).href]) : [];
      const caratulas = (W?.musica.canciones ?? []).filter((x) => x.portada).map((x) => [m, x.portada]);
      for (const [donde, u] of [...imagenes, ...caratulas.slice(0, 400)]) {
        if (!enLinea) return;
        if (await donde.match(u)) continue;
        const r = await red(u, { credentials: 'same-origin', headers: { 'X-MR-Preparar': '1' } }).catch(() => null);
        if (r?.status === 200 && !r.redirected) await donde.put(u, r);
      }
      localStorage.setItem(`mr-preparado:${usuario}`, JSON.stringify({ archivos, t: Date.now() }));
    } catch { /* se intenta en la próxima página */ }
  }

  // ---------- Canciones guardadas para oírlas sin internet (las sirve sw.js) ----------
  const CANCIONES = 'mr-musica';
  let guardadas = new Set();
  const dirCancion = (id) => `/api/musica/canciones/${id}/audio`;
  const canciones = {
    async leer() {
      if (!('caches' in window)) return guardadas;
      guardadas = new Set((await (await caches.open(CANCIONES)).keys()).map((r) => +(new URL(r.url).pathname.match(/canciones\/(\d+)\/audio$/)?.[1] ?? 0)).filter(Boolean));
      dispatchEvent(new CustomEvent('mr-canciones'));
      return guardadas;
    },
    tiene: (id) => guardadas.has(+id),
    get n() { return guardadas.size; },
    /** Baja una canción (y su carátula). Lanza un error con .lleno si no cabe. */
    async guardar(c) {
      if (guardadas.has(c.id)) return;
      const e = await navigator.storage?.estimate?.();
      if (e && e.quota - e.usage < (c.tamano || 0) + 50e6) throw Object.assign(new Error('No queda espacio en este dispositivo.'), { lleno: true });
      const cache = await caches.open(CANCIONES);
      const r = await red(c.audio, { credentials: 'same-origin', headers: { 'X-MR-Preparar': '1' } });
      if (!r.ok) throw new Error('No se pudo descargar.');
      await cache.put(c.audio, r);
      if (c.portada) { const p = await red(c.portada, { credentials: 'same-origin', headers: { 'X-MR-Preparar': '1' } }).catch(() => null); if (p?.ok) await cache.put(c.portada, p); }
      guardadas.add(c.id);
      dispatchEvent(new CustomEvent('mr-canciones'));
    },
    async quitar(id) {
      const cache = await caches.open(CANCIONES);
      await Promise.all([cache.delete(dirCancion(id)), cache.delete(dirCancion(id).replace(/audio$/, 'portada'))]);
      guardadas.delete(+id);
      dispatchEvent(new CustomEvent('mr-canciones'));
    },
  };
  canciones.leer().catch(() => {});

  // ---------- Lo que se ve ----------
  let festejo = 0;
  function festejar() { festejo = Date.now() + 2600; setTimeout(pintar, 2700); }
  function pintar(aviso = false) {
    const n = porSubir().length;
    const f = fallidas().length;
    const estado = f ? 'falla' : sinSesion && n ? 'sesion' : !enLinea || navigator.onLine === false ? 'fuera' : n ? 'subiendo' : Date.now() < festejo ? 'listo' : '';
    const cambios = n === 1 ? '1 cambio' : `${n} cambios`;
    const texto = { falla: f === 1 ? '1 cambio no se guardó' : `${f} cambios no se guardaron`, sesion: 'Entra de nuevo', fuera: n ? `Sin conexión · ${cambios}` : 'Sin conexión', subiendo: `Subiendo ${cambios}`, listo: 'Todo guardado', '': '' }[estado];
    document.querySelectorAll('[data-red]').forEach((b) => {
      // En la barra del celular no cabe todo: el punto de color ya dice que no hay conexión
      if (texto) { b.querySelector('span').textContent = b.closest('.arriba') ? (estado === 'fuera' && n ? `${cambios} por subir` : estado === 'falla' ? 'Mira esto' : texto) : texto; b.title = texto; b.setAttribute('aria-label', texto); }
      if (b.dataset.red !== estado) b.dataset.red = estado;
      b.inert = !estado;
      if (aviso) { b.classList.remove('salta'); void b.offsetWidth; b.classList.add('salta'); }
    });
    const p = document.getElementById('red-panel');
    if (!p) return;
    const li = (t, s) => { const x = document.createElement('li'); const a = document.createElement('strong'); a.textContent = t; x.append(a); if (s) { const y = document.createElement('small'); y.textContent = s; x.append(y); } return x; };
    p.querySelector('[data-red-titulo]').textContent = texto || 'Todo guardado';
    p.querySelector('[data-red-texto]').textContent = {
      falla: 'El servidor no aceptó esto. Vuelve a hacerlo si todavía lo necesitas.', sesion: 'Tu sesión se cerró. Entra de nuevo a tu cuenta para subir lo que tienes guardado aquí.',
      fuera: n ? 'Tus cambios están guardados en este dispositivo y se suben solos cuando vuelva internet.' : 'Puedes seguir usando la app: lo que hagas se guarda aquí y se sube cuando vuelva internet.', subiendo: 'Volvió internet. Se están subiendo tus cambios.',
    }[estado] ?? 'Todo lo que has hecho está en tu cuenta.';
    p.querySelector('[data-red-lista]').replaceChildren(...(f ? fallidas().map((x) => li(x.que, x.motivo)) : porSubir().slice(-8).reverse().map((o) => li(describir(o), new Date(o.cuando).toLocaleString('es', { weekday: 'short', hour: 'numeric', minute: '2-digit' })))));
    p.querySelector('[data-red-olvidar]').hidden = !f;
    p.querySelector('[data-red-reintentar]').hidden = !!f || !n;
  }
  function avisar(texto, alerta = false) {
    document.querySelector('.red-toast')?.remove();
    const t = document.createElement('div');
    t.className = `red-toast${alerta ? ' alerta' : ''}`;
    t.setAttribute('role', 'status');
    t.textContent = texto;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 320); }, 4200);
  }
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-red-olvidar]')) { localStorage.removeItem(FALLIDAS); document.getElementById('red-panel').hidePopover(); pintar(); }
    if (e.target.closest('[data-red-reintentar]')) sincronizar();
  });

  // ---------- Arranque ----------
  addEventListener('online', async () => { espera = 0; if (await probar()) hayRed(true); else reintentar(); });
  addEventListener('offline', () => hayRed(false));
  document.addEventListener('visibilitychange', () => { if (!document.hidden && (porSubir().length || !enLinea)) { espera = 0; reintentar(200); } });
  addEventListener('storage', (e) => { if (e.key === COLA || e.key === FALLIDAS) pintar(); });
  addEventListener('DOMContentLoaded', () => { pintar(); if (!enLinea) reintentar(); });
  addEventListener('load', () => {
    if (porSubir().length) setTimeout(sincronizar, 400);
    setTimeout(async () => {
      const vieja = Date.now() - +(localStorage.getItem(`${VERSION}:t`) || 0) > 10 * 60000;
      if (enLinea && vieja) await bajar(PARTES); else if (enLinea) await bajar();
      preparar();
    }, 2500);
  });

  window.MROff = { mundo, sincronizar, porSubir, avisar, get enLinea() { return enLinea; }, get deAqui() { return !enLinea || esCopia() || porSubir().length > 0; }, preparar, bajar, salir, canciones };
})();
