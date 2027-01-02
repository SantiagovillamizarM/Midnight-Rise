// Navegación sin recargar mientras suena música. Cada pantalla de la app es una página completa: al
// cambiar, el navegador destruye el reproductor y la canción se corta y vuelve a cargar. Por eso, si hay
// música sonando, aquí se pide la página nueva y se cambia SOLO el contenido (<main id="contenido">, sus
// estilos y sus scripts); el reproductor, Nox, la alarma y las barras siguen vivos. Sin música, o si algo
// sale mal, se navega como siempre.
//
// Los scripts de cada pantalla se vuelven a ejecutar al entrar, así que al salir se limpia lo que dejaron
// fuera del contenido (escuchas en document/window, setInterval, avisos en <body>). Los del layout llevan
// data-fijo y no se tocan. Va en el <head> sin defer, antes que los demás.
//  - MRNav.ir(url, { reemplazar }) en vez de location.href = url.
//  - MRNav.alSalir(fn) para limpiar algo más al dejar la pantalla (p. ej. soltar el wake lock).
(() => {
  const main = () => document.getElementById('contenido');
  const fijos = () => new Set([...document.querySelectorAll('script[data-fijo][src]')].map((s) => new URL(s.src).pathname));
  const YO = new URL(document.currentScript.src).pathname;
  let limpiar = []; // lo que dejó la pantalla actual

  // ---------- De quién es una llamada: del layout (fijo) o de la pantalla ----------
  function esDePantalla() {
    const s = document.currentScript;
    if (s && !s.src && document.readyState === 'loading') return false; // <script> en línea del layout
    const rutas = (new Error().stack.match(/https?:\/\/[^\s)]+/g) || []).map((u) => { try { return new URL(u.replace(/(:\d+)+$/, '')).pathname; } catch { return ''; } });
    const quien = rutas.find((r) => r && r !== YO);
    return !!quien && !fijos().has(quien);
  }

  const escuchar = EventTarget.prototype.addEventListener;
  EventTarget.prototype.addEventListener = function (tipo, fn, op) {
    const yo = this ?? window;
    const deFuera = yo === window || yo === document || yo === navigator.serviceWorker || (yo instanceof Element && yo.isConnected && !main()?.contains(yo));
    if (fn && deFuera && esDePantalla()) {
      // La página ya cargó hace rato: estos eventos no vuelven a pasar
      if ((tipo === 'DOMContentLoaded' && document.readyState !== 'loading') || (tipo === 'load' && yo === window && document.readyState === 'complete')) {
        queueMicrotask(() => fn.call(yo, new Event(tipo)));
        return;
      }
      limpiar.push({ tipo: yo === window ? tipo : '', fn, quitar: () => yo.removeEventListener(tipo, fn, op) });
    }
    return escuchar.call(yo, tipo, fn, op);
  };

  const intervalo = window.setInterval;
  window.setInterval = function (...a) {
    const id = intervalo.apply(window, a);
    if (esDePantalla()) limpiar.push({ quitar: () => clearInterval(id) });
    return id;
  };

  // Observadores: si no, avisan una última vez cuando el contenido ya no está
  for (const n of ['ResizeObserver', 'IntersectionObserver', 'MutationObserver']) {
    const Original = window[n];
    if (!Original) continue;
    window[n] = class extends Original {
      constructor(...a) {
        super(...a);
        if (esDePantalla()) limpiar.push({ quitar: () => this.disconnect() });
      }
    };
  }

  // Avisos y ventanas que la pantalla cuelga directo de <body>
  const colgar = Element.prototype.append;
  Element.prototype.append = function (...n) {
    colgar.apply(this, n);
    if (this === document.body && esDePantalla()) n.forEach((x) => limpiar.push({ quitar: () => x.remove?.() }));
  };

  // ---------- Cambiar de pantalla ----------
  // Spotify no avisa si suena: mientras su reproductor esté abierto se cuida igual
  const sonando = () => !!(window.MRMusica?.estado().sonando || window.MRMusica?.spotify.abierto());
  const llave = (u) => u.pathname + u.search;
  let vista = llave(location); // lo que está pintado ahora
  let turno = 0;
  let corte = null;
  const alturas = new Map(); // dónde iba el scroll de cada pantalla, para "atrás"

  const mia = (u) => u.origin === location.origin && /^\/app(\/|$)/.test(u.pathname) && !/\/exportar(\/|$)|^\/app\/(salir|entrar|registro|google)/.test(u.pathname);
  const deSiempre = (url, reemplazar) => (reemplazar ? location.replace(url) : location.assign(url));

  // ¿Hay cambios sin guardar? (lo mismo que pregunta el navegador al salir)
  function dejaSalir() {
    const e = new Event('beforeunload', { cancelable: true });
    limpiar.filter((x) => x.tipo === 'beforeunload').forEach((x) => x.fn.call(window, e));
    return !e.defaultPrevented || confirm('Tienes cambios sin guardar. ¿Salir de todas formas?');
  }

  function salir() {
    limpiar.filter((x) => x.tipo === 'pagehide').forEach((x) => { try { x.fn.call(window, new Event('pagehide')); } catch (e) { console.error(e); } });
    const cosas = limpiar;
    limpiar = [];
    cosas.forEach((x) => { try { x.quitar(); } catch (e) { console.error(e); } });
    document.querySelectorAll('[popover]:popover-open').forEach((p) => p.hidePopover());
    document.documentElement.classList.remove('dp-sin-scroll');
    document.body.classList.remove('mu-soltando');
  }

  // Los estilos de la pantalla nueva se cargan antes de mostrarla; los que sobran se quitan después
  const hojas = (d) => [...d.querySelectorAll('link[rel="stylesheet"]')];
  async function estilos(doc) {
    const hay = new Map(hojas(document).map((l) => [l.getAttribute('href'), l]));
    const esperas = [];
    let ref = null; // de atrás hacia adelante, para respetar el orden
    for (const l of hojas(doc).reverse()) {
      const href = l.getAttribute('href');
      let mio = hay.get(href);
      if (!mio) {
        mio = document.createElement('link');
        mio.rel = 'stylesheet';
        esperas.push(new Promise((ok, mal) => { mio.onload = ok; mio.onerror = mal; }));
        mio.href = href;
        if (ref) ref.before(mio); else hojas(document).at(-1).after(mio);
      }
      hay.delete(href);
      ref = mio;
    }
    await Promise.all(esperas);
    return () => hay.forEach((l) => l.remove());
  }

  function barras(doc) {
    const SEL = '.lado a, .abajo a, .abajo button, .hoja a, .menu a';
    const nuevas = [...doc.querySelectorAll(SEL)];
    document.querySelectorAll(SEL).forEach((a, i) => {
      const si = nuevas[i]?.hasAttribute('aria-current');
      if (si) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    for (const s of ['meta[name="csrf-token"]', '#datos-tono']) {
      const [de, a] = [doc.querySelector(s), document.querySelector(s)];
      if (de && a) { if (a.tagName === 'META') a.content = de.content; else a.textContent = de.textContent; }
    }
  }

  // En orden y uno por uno, como en una carga normal
  async function ejecutar(lista, sigo) {
    for (const viejo of lista) {
      if (!sigo()) return;
      const s = document.createElement('script');
      for (const { name, value } of viejo.attributes) if (name !== 'defer') s.setAttribute(name, value);
      s.async = false;
      if (viejo.src) {
        const listo = new Promise((ok) => { s.onload = s.onerror = ok; });
        if (viejo.isConnected && viejo.ownerDocument === document) viejo.replaceWith(s); else document.body.appendChild(s);
        limpiar.push({ quitar: () => s.remove() });
        await listo;
      } else {
        s.textContent = viejo.textContent;
        if (viejo.isConnected && viejo.ownerDocument === document) viejo.replaceWith(s); else document.body.appendChild(s);
        limpiar.push({ quitar: () => s.remove() });
      }
    }
  }
  const esCodigo = (s) => !s.type || /javascript|module/.test(s.type);

  async function cambiar(url, { reemplazar = false, atras = false, cuerpo = null } = {}) {
    const mio = ++turno;
    const sigo = () => mio === turno;
    corte?.abort();
    corte = new AbortController();
    let res;
    let doc;
    try {
      res = await fetch(url, { method: cuerpo ? 'POST' : 'GET', body: cuerpo, credentials: 'same-origin', headers: { Accept: 'text/html', 'X-MR-Nav': '1' }, signal: corte.signal });
      doc = new DOMParser().parseFromString(await res.text(), 'text/html');
    } catch {
      if (sigo()) deSiempre(cuerpo ? location.href : url, reemplazar || atras);
      return;
    }
    if (!sigo()) return;
    const final = new URL(res.url || url, location.href);
    if (!cuerpo) final.hash = new URL(url, location.href).hash;
    const nuevo = doc.getElementById('contenido');
    // Otra cosa (entrar, error, sin conexión) o la app se actualizó: carga completa
    const mismos = [...doc.querySelectorAll('script[data-fijo][src]')].map((s) => s.getAttribute('src')).join() === [...document.querySelectorAll('script[data-fijo][src]')].map((s) => s.getAttribute('src')).join();
    if (!res.ok || !nuevo || !mismos) return deSiempre(cuerpo && !res.ok ? location.href : final.href, reemplazar || atras);

    let sobran;
    try { sobran = await estilos(doc); } catch { if (sigo()) deSiempre(final.href, reemplazar || atras); return; }
    if (!sigo()) return;

    if (!atras) alturas.set(vista, scrollY);
    salir();
    history.scrollRestoration = 'manual';
    if (!atras) history[reemplazar || final.href === location.href ? 'replaceState' : 'pushState'](null, '', final.href);
    vista = llave(final);

    const contenido = document.importNode(nuevo, true);
    main().replaceWith(contenido);
    // Si vino de la copia sin internet (sw.js), sin-red.js la pone al día después
    document.documentElement.toggleAttribute('data-copia', doc.documentElement.hasAttribute('data-copia'));
    sobran();
    document.title = doc.title;
    barras(doc);
    scrollTo({ top: atras ? alturas.get(vista) ?? 0 : 0, behavior: 'instant' });
    contenido.tabIndex = -1;
    contenido.style.outline = 'none';
    contenido.focus({ preventScroll: true });
    dispatchEvent(new CustomEvent('mr-navego'));

    // Los de la pantalla fuera del contenido: en la cabecera (@push('styles')) y después de la marca del layout (@push('scripts'))
    const marca = doc.getElementById('scripts-pantalla');
    const deCabeza = [...doc.head.querySelectorAll('script[src]:not([data-fijo])')];
    const alFinal = [...doc.querySelectorAll('body script')].filter((s) => esCodigo(s) && marca && marca.compareDocumentPosition(s) & Node.DOCUMENT_POSITION_FOLLOWING);
    const todos = [...deCabeza, ...[...contenido.querySelectorAll('script')].filter(esCodigo), ...alFinal];
    // Como en una carga normal: los defer van de últimos
    const espera = (s) => s.defer && s.hasAttribute('src');
    await ejecutar([...todos.filter((s) => !espera(s)), ...todos.filter(espera)], sigo);
    if (sigo() && atras) scrollTo({ top: alturas.get(vista) ?? 0, behavior: 'instant' });
  }

  function ir(url, op = {}) {
    const u = new URL(url, location.href);
    if (!sonando() || !mia(u)) return deSiempre(u.href, op.reemplazar);
    cambiar(u.href, op);
  }

  // En window: corre después de los scripts de la pantalla, que pueden cancelar el clic o el envío
  escuchar.call(window, 'click', (e) => {
    const a = e.target.closest?.('a[href]');
    if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.target || a.hasAttribute('download')) return;
    const u = new URL(a.href, location.href);
    if (!sonando() || !mia(u) || (u.hash && llave(u) === llave(location))) return;
    e.preventDefault();
    if (dejaSalir()) cambiar(u.href);
  });
  // Una pantalla puede enviar un formulario a su manera, sin cambiar de página (gym-grupos.js): detiene 'mr-enviar'
  const laPantalla = (f, datos) => !f.dispatchEvent(new CustomEvent('mr-enviar', { bubbles: true, cancelable: true, detail: { datos } }));
  escuchar.call(window, 'submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented || f.method !== 'post' || f.target) return;
    if (laPantalla(f, new FormData(f, e.submitter))) return e.preventDefault();
    const u = new URL(f.getAttribute('action') || location.href, location.href);
    if (!sonando() || !mia(u)) return;
    e.preventDefault();
    cambiar(u.href, { cuerpo: new FormData(f, e.submitter) });
  });
  escuchar.call(window, 'popstate', () => {
    if (llave(location) !== vista) cambiar(location.href, { atras: true });
  });

  // Un formulario que alguien detuvo (sin-red.js) y ahora sí se envía
  function enviar(f, datos) {
    if (laPantalla(f, datos)) return;
    const u = new URL(f.getAttribute('action') || location.href, location.href);
    if (sonando() && mia(u)) return cambiar(u.href, { cuerpo: datos });
    f.querySelectorAll('[name="_token"]').forEach((x) => { x.value = datos.get('_token'); });
    f.submit();
  }

  window.MRNav = { ir, enviar, alSalir: (fn) => { limpiar.push({ quitar: fn }); } };
})();
