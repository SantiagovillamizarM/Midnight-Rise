// Gym sin internet.
//
// Cada entreno vive primero en el celular (localStorage) y se sube ENTERO al servidor
// (PUT /app/gym/sincronizar) cuando hay señal. Como se manda completo y cada serie tiene
// su propio uid, reintentar no duplica nada: si un envío falla, el siguiente lleva todo.
//
// Estado de un entreno: { uuid, id, rutina, nombre, inicio, fin, descartado, ejercicios,
//   cambios (n.º de cambios hechos), subido (hasta qué cambio llegó al servidor),
//   revision (hora del servidor de la última subida) }
//
// Se carga en todas las páginas de la app, así lo pendiente se sube esté donde esté.
(() => {
  const usuario = document.querySelector('meta[name="mr-usuario"]')?.content;
  if (!usuario) return;

  const PREFIJO = `mr-gym:${usuario}:`;
  const TERMINADOS = `mr-gym-terminados:${usuario}`;
  let token = document.querySelector('meta[name="csrf-token"]')?.content;

  // ---------- Guardar en el celular ----------
  const leerClave = (k) => { try { return JSON.parse(localStorage.getItem(k)); } catch { return null; } };
  const leer = (uuid) => leerClave(PREFIJO + uuid);
  const todos = () => Object.keys(localStorage).filter((k) => k.startsWith(PREFIJO)).map(leerClave).filter((e) => e?.uuid);
  const pendiente = (e) => (e.cambios || 0) > (e.subido || 0);

  function poner(e) {
    try {
      localStorage.setItem(PREFIJO + e.uuid, JSON.stringify(e));
    } catch {
      avisar({ lleno: true }); // sin espacio en el celular (muy raro)
    }
  }

  /** Guarda un cambio del entreno y lo sube en un momento (o cuando haya señal). */
  function guardar(e, { sinSubir = false } = {}) {
    e.cambios = (e.cambios || 0) + 1;
    poner(e);
    if (!sinSubir) programar();
    avisar();
  }

  function borrar(uuid) {
    localStorage.removeItem(PREFIJO + uuid);
    avisar();
  }

  // Entrenos que este celular ya terminó o descartó: si una página guardada (vieja)
  // todavía los muestra "en curso", se ignoran.
  const terminados = () => leerClave(TERMINADOS) || [];
  function marcarTerminado(uuid) {
    const lista = [uuid, ...terminados().filter((u) => u !== uuid)].slice(0, 30);
    localStorage.setItem(TERMINADOS, JSON.stringify(lista));
  }
  const yaTerminado = (uuid) => terminados().includes(uuid);

  /** El entreno en curso guardado en el celular (si hay). */
  function activo() {
    return todos()
      .filter((e) => !e.fin && !e.descartado)
      .sort((a, b) => String(b.inicio).localeCompare(String(a.inicio)))[0] || null;
  }

  /**
   * Con lo que dice el servidor (página recién generada), borra copias viejas que ya
   * no están en curso allá (por ejemplo, terminado desde otro dispositivo).
   * Solo copias sin cambios por subir y más viejas que la página.
   */
  function reconciliar(generado, activoServidor) {
    for (const e of todos()) {
      if (!pendiente(e) && !e.fin && !e.descartado && e.uuid !== activoServidor && e.revision && generado > e.revision) {
        borrar(e.uuid);
      }
    }
  }

  // ---------- Subir al servidor ----------
  let corriendo = false;
  let otraVez = false;
  let reloj = null;
  let espera = 0;        // ms hasta el próximo intento si falló (va creciendo)
  let sinSesion = false; // la sesión se cerró: hay que entrar de nuevo para subir
  const errores = new Set(); // entrenos que el servidor rechazó (no se reintentan hasta recargar)

  function programar(ms = 700) {
    clearTimeout(reloj);
    reloj = setTimeout(sincronizar, ms);
  }

  async function renovarToken() {
    const res = await fetch('/app/gym/token', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (res.status === 401) { sinSesion = true; throw Object.assign(new Error('sin sesión'), { status: 401 }); }
    token = (await res.json()).token;
    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
  }

  function cuerpo(e, extra) {
    return JSON.stringify({
      uuid: e.uuid,
      rutina: e.rutina ?? null,
      nombre: e.nombre,
      inicio: e.inicio,
      fin: e.fin ?? null,
      descartado: !!e.descartado,
      nota: e.nota || null,
      ejercicios: (e.ejercicios || []).map((x) => ({
        id: x.id ?? null,
        nombre: x.nombre,
        musculo: x.musculo ?? null,
        posicion: x.posicion,
        nota: x.nota || null,
        superserie: !!x.superserie,
        ...(x.descanso !== undefined ? { descanso: x.descanso } : {}),
        ...(x.fija !== undefined ? { fija: x.fija || null } : {}), // nota fija: solo si la cambió aquí
        series: x.series.map((s) => ({
          uid: s.uid,
          peso: s.peso ?? null,
          reps: s.reps ?? null,
          objetivo: s.objetivo ?? null,
          hecha: !!s.hecha,
          calentamiento: !!s.calentamiento,
          rir: s.calentamiento ? null : (s.rir ?? null),
          hecha_en: s.hecha_en ?? null,
        })),
      })),
      ...extra,
    });
  }

  /** Un envío. Con mala señal no se queda colgado: corta a los `limite` ms. */
  async function enviar(e, extra = {}, limite = 20000) {
    for (let intento = 0; intento < 2; intento++) {
      const corte = new AbortController();
      const t = setTimeout(() => corte.abort(), limite);
      let res;
      try {
        res = await fetch('/app/gym/sincronizar', {
          method: 'PUT',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
          body: cuerpo(e, extra),
          credentials: 'same-origin',
          signal: corte.signal,
        });
      } finally {
        clearTimeout(t);
      }
      if (res.status === 419 && intento === 0) { await renovarToken(); continue; } // página guardada con token viejo
      if (res.status === 401) { sinSesion = true; }
      if (!res.ok) throw Object.assign(new Error('Error ' + res.status), { status: res.status });
      sinSesion = false;
      return res.json();
    }
    throw new Error('token');
  }

  /** Lo que respondió el servidor se guarda en la copia del celular. */
  function aplicar(uuid, enviado, r) {
    const e = leer(uuid);
    if (e) {
      if (r.descartado || r.terminado) {
        marcarTerminado(uuid);
        borrar(uuid);
      } else {
        e.subido = Math.max(e.subido || 0, enviado);
        e.id = r.id;
        e.revision = r.revision;
        for (const x of e.ejercicios) {
          if (x.id == null && r.ejercicios?.[x.posicion]) x.id = r.ejercicios[x.posicion];
        }
        poner(e);
      }
    }
    dispatchEvent(new CustomEvent('mr-gym-sync', { detail: { uuid, respuesta: r } }));
  }

  /** Sube todo lo pendiente, uno por uno. Si no hay señal, reintenta cada vez más espaciado. */
  async function sincronizar() {
    if (corriendo) { otraVez = true; return; }
    corriendo = true;
    clearTimeout(reloj);
    let fallo = false;
    try {
      for (const e of todos().filter(pendiente)) {
        if (errores.has(e.uuid)) continue;
        try {
          aplicar(e.uuid, e.cambios, await enviar(e));
        } catch (err) {
          const s = err.status || 0;
          if (s >= 400 && s < 500 && ![401, 408, 419, 429].includes(s)) {
            errores.add(e.uuid); // el servidor no lo acepta: no tiene sentido reintentar en bucle
          } else {
            fallo = true;
            break;
          }
        }
      }
    } finally {
      corriendo = false;
    }

    if (fallo && !sinSesion) {
      espera = Math.min(60000, espera ? espera * 2 : 3000);
      programar(espera);
    } else {
      espera = 0;
      if (otraVez) { otraVez = false; programar(50); }
    }
    avisar();
  }

  /** Subir ya (al terminar el entreno, para ir al resumen). Lanza error si no hay señal. */
  async function subirAhora(uuid, extra = {}, limite = 8000) {
    const e = leer(uuid);
    if (!e) return null;
    const r = await enviar(e, extra, limite);
    aplicar(uuid, e.cambios, r);
    return r;
  }

  // ---------- Avisar a la pantalla ----------
  function estado() {
    const lista = todos().filter(pendiente);
    return {
      pendientes: lista.length,
      terminadosSinSubir: lista.filter((e) => e.fin || e.descartado).length,
      sinSenal: espera > 0,
      sinSesion,
    };
  }
  function avisar(extra = {}) {
    dispatchEvent(new CustomEvent('mr-gym-estado', { detail: { ...estado(), ...extra } }));
  }

  function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
  }

  // ---------- Dejar listas las pantallas del gym para abrirlas sin señal ----------
  // El service worker guarda las páginas del gym al visitarlas; la del entreno en vivo
  // se guarda aquí de antemano (con sus CSS y JS) para poder empezar en el gym sin señal.
  async function prepararSinSenal() {
    // Sin service worker al mando, los CSS/JS no quedarían guardados: se intenta en la próxima página
    if (!navigator.onLine || !('caches' in window) || !navigator.serviceWorker?.controller) return;
    const ultima = +(localStorage.getItem('mr-gym-preparado') || 0);
    if (Date.now() - ultima < 10 * 60 * 1000) return;
    try {
      const cache = await caches.open('mr-paginas');
      for (const url of ['/app/gym', '/app/gym/en-vivo']) {
        const res = await fetch(url, { credentials: 'same-origin' });
        if (!res.ok || res.redirected) return;
        const html = await res.clone().text();
        await cache.put(url, res);
        // CSS y JS de la página: al pedirlos pasan por el service worker, que los guarda
        const recursos = [...html.matchAll(/(?:href|src)="(\/(?:css|js)\/[^"]+)"/g)].map((m) => m[1]);
        await Promise.all(recursos.map((u) => fetch(u).catch(() => {})));
      }
      localStorage.setItem('mr-gym-preparado', String(Date.now()));
    } catch {}
  }

  addEventListener('online', () => { espera = 0; sincronizar(); });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && todos().some(pendiente)) sincronizar();
  });
  addEventListener('load', () => {
    if (todos().some(pendiente)) programar(300);
    setTimeout(prepararSinSenal, 1500);
  });

  window.MRGym = {
    leer, todos, poner, guardar, borrar, activo, pendiente, reconciliar,
    sincronizar, subirAhora, estado, uuid, marcarTerminado, yaTerminado,
  };
})();
