// Reproductor de música de toda la app: una sola cola que sigue sonando al cambiar de pantalla
// sin cortarse (navegar.js; si la página se recarga de verdad, se retoma donde iba), mini reproductor flotante, controles en la pantalla bloqueada,
// temporizador para dormir (baja el volumen poco a poco) y temporizador de enfoque (pomodoro).
(() => {
  if (window.MRMusica) return;
  const CLAVE = 'mr-musica';
  const CLAVE_ENF = 'mr-enfoque';
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const enMusica = () => location.pathname.startsWith('/app/musica');
  const post = (url, cuerpo) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(cuerpo || {}) });

  const oyentes = {};
  const on = (ev, fn) => { (oyentes[ev] ||= []).push(fn); };
  // Para las pantallas: deja de escuchar al salir de ella (navegar.js)
  const onPantalla = (ev, fn) => { on(ev, fn); window.MRNav?.alSalir(() => { oyentes[ev] = oyentes[ev].filter((f) => f !== fn); }); };
  const emitir = (ev, d) => (oyentes[ev] || []).forEach((f) => { try { f(d); } catch (e) { console.error(e); } });

  // ================= Estado =================
  const BASE = { cola: [], i: 0, t: 0, sonando: false, aleatorio: false, repetir: 'no', vol: 0.9, lista: null, origen: '', orden: null, dormir: null };
  let st = (() => { try { return { ...BASE, ...JSON.parse(sessionStorage.getItem(CLAVE)) }; } catch { return { ...BASE }; } })();
  try { const v = localStorage.getItem('mr-musica-vol'); if (v !== null) st.vol = +v; } catch {}
  function guardar() {
    if (audio.src && !isNaN(audio.currentTime)) st.t = audio.currentTime;
    try { sessionStorage.setItem(CLAVE, JSON.stringify(st)); } catch {}
  }

  const audio = new Audio();
  audio.preload = 'auto';
  let fundido = 1; // 0..1 para entrar y salir suave
  let sueno = 1;   // baja en el último minuto del temporizador para dormir
  let bloqueado = false;
  let contada = false;
  const volumen = () => { audio.volume = Math.max(0, Math.min(1, st.vol * fundido * sueno)); };

  function fundir(a, ms = 260) {
    return new Promise((ok) => {
      if (quieto.matches || ms === 0) { fundido = a; volumen(); return ok(); }
      const de = fundido;
      const ini = performance.now();
      const paso = (t) => {
        const p = Math.min(1, (t - ini) / ms);
        fundido = de + (a - de) * p;
        volumen();
        p < 1 ? requestAnimationFrame(paso) : ok();
      };
      requestAnimationFrame(paso);
    });
  }

  const actual = () => st.cola[st.i] || null;

  function cargar(i, desde = 0) {
    st.i = i;
    const c = actual();
    if (!c) return;
    contada = false;
    audio.src = c.audio;
    const poner = () => { try { audio.currentTime = desde; } catch {} };
    if (desde) audio.addEventListener('loadedmetadata', poner, { once: true });
    st.t = desde;
    sesionMedia();
    guardar();
    emitir('cambio', c);
  }

  async function tocar() {
    if (!actual()) return;
    cerrarSpotify(); // que no suenen dos cosas a la vez
    if (!audio.src) cargar(st.i, st.t);
    fundido = 0;
    volumen();
    try {
      await audio.play();
      bloqueado = false;
      st.sonando = true;
      fundir(1, 350);
    } catch (e) {
      // El navegador no deja sonar solo al cambiar de pantalla: espera un toque
      bloqueado = e?.name === 'NotAllowedError';
      st.sonando = bloqueado; // sigue "queriendo sonar": con el primer toque en la página vuelve
      fundido = 1;
      volumen();
      if (bloqueado) {
        const retomar = (ev) => { if (bloqueado && !ev.target.closest?.('[data-mm="cerrar"]')) tocar(); };
        document.addEventListener('pointerdown', retomar, { once: true, capture: true });
        document.addEventListener('keydown', retomar, { once: true, capture: true });
      }
    }
    guardar();
    emitir('estado', estado());
  }

  async function pausar(suave = true) {
    st.sonando = false;
    if (suave && !audio.paused) await fundir(0, 220);
    audio.pause();
    fundido = 1;
    volumen();
    guardar();
    emitir('estado', estado());
  }

  // ---------- Orden y saltos ----------
  function barajar() {
    const resto = st.cola.map((_, k) => k).filter((k) => k !== st.i);
    for (let k = resto.length - 1; k > 0; k--) { const j = Math.floor(Math.random() * (k + 1)); [resto[k], resto[j]] = [resto[j], resto[k]]; }
    st.orden = [st.i, ...resto];
  }
  const secuencia = () => (st.aleatorio && st.orden?.length === st.cola.length ? st.orden : st.cola.map((_, k) => k));

  function siguiente(solo = false) {
    if (!st.cola.length) return;
    const seq = secuencia();
    let p = seq.indexOf(st.i) + 1;
    if (p >= seq.length) {
      if (solo && st.repetir === 'no') { st.sonando = false; cargar(seq[0]); audio.pause(); guardar(); emitir('estado', estado()); return; }
      if (st.aleatorio) { barajar(); p = 0; } else p = 0;
    }
    cargar(secuencia()[p]);
    tocar();
  }
  function anterior() {
    if (!st.cola.length) return;
    if (audio.currentTime > 4) { audio.currentTime = 0; return; }
    const seq = secuencia();
    const p = Math.max(0, seq.indexOf(st.i) - 1);
    cargar(seq[p]);
    tocar();
  }

  // ---------- Eventos del audio ----------
  audio.addEventListener('timeupdate', () => {
    emitir('tiempo', { t: audio.currentTime, d: audio.duration || actual()?.duracion || 0 });
    const c = actual();
    if (c && !contada && (audio.currentTime > 30 || (audio.duration && audio.currentTime > audio.duration / 2))) {
      contada = true;
      post(`/api/musica/canciones/${c.id}/escuchada`).catch(() => {});
      // Lo que se oye queda guardado para cuando no haya internet (sin gastar datos del plan)
      const n = navigator.connection;
      if (window.MROff?.enLinea && !n?.saveData && n?.type !== 'cellular') MROff.canciones.guardar(c).catch(() => {});
    }
    if ('mediaSession' in navigator && audio.duration && navigator.mediaSession.setPositionState) {
      try { navigator.mediaSession.setPositionState({ duration: audio.duration, position: Math.min(audio.currentTime, audio.duration), playbackRate: 1 }); } catch {}
    }
  });
  audio.addEventListener('ended', () => {
    if (st.dormir?.finCancion) { st.dormir = null; st.sonando = false; guardar(); emitir('estado', estado()); emitir('dormir', null); return; }
    if (st.repetir === 'una') { audio.currentTime = 0; tocar(); return; }
    siguiente(true);
  });
  audio.addEventListener('play', () => emitir('estado', estado()));
  audio.addEventListener('pause', () => emitir('estado', estado()));
  audio.addEventListener('error', () => {
    if (!audio.src) return;
    emitir('error', actual());
    // Sin internet: a la próxima que esté guardada en el dispositivo; si no hay, para
    if (window.MROff && (!MROff.enLinea || navigator.onLine === false)) {
      const j = st.cola.findIndex((_, k) => k > st.i && MROff.canciones.tiene(st.cola[k].id));
      const k = j >= 0 ? j : st.cola.findIndex((c, m) => m < st.i && MROff.canciones.tiene(c.id));
      if (k >= 0 && st.sonando) setTimeout(() => { cargar(k); tocar(); emitir('cambio', actual()); }, 600); else pausar(false);
      return;
    }
    // la canción no se pudo cargar (¿la borraste?): pasa a la siguiente
    if (st.cola.length > 1 && st.sonando) setTimeout(() => siguiente(true), 600);
  });
  let reloj = 0;
  setInterval(() => {
    if (!audio.paused && ++reloj % 2 === 0) guardar();
    revisarDormir();
    tickEnfoque();
  }, 1000);
  addEventListener('pagehide', guardar);

  // ---------- Pantalla bloqueada / auriculares ----------
  function sesionMedia() {
    if (!('mediaSession' in navigator)) return;
    const c = actual();
    if (!c) return;
    navigator.mediaSession.metadata = new MediaMetadata({
      title: c.titulo, artist: c.artista || '', album: c.album || st.origen || 'Midnight Rise',
      artwork: c.portada ? [{ src: c.portada, sizes: '300x300', type: 'image/jpeg' }] : [{ src: '/app-icons/icon-512.png', sizes: '512x512', type: 'image/png' }],
    });
  }
  if ('mediaSession' in navigator) {
    const ms = navigator.mediaSession;
    const h = (a, f) => { try { ms.setActionHandler(a, f); } catch {} };
    h('play', () => tocar());
    h('pause', () => pausar());
    h('nexttrack', () => siguiente());
    h('previoustrack', () => anterior());
    h('seekto', (d) => { if (d.seekTime != null) audio.currentTime = d.seekTime; });
    h('seekbackward', (d) => { audio.currentTime = Math.max(0, audio.currentTime - (d.seekOffset || 10)); });
    h('seekforward', (d) => { audio.currentTime = Math.min(audio.duration || 0, audio.currentTime + (d.seekOffset || 10)); });
  }

  // ---------- Temporizador para dormir ----------
  function revisarDormir() {
    const d = st.dormir;
    if (!d?.fin) { if (sueno !== 1) { sueno = 1; volumen(); } return; }
    const queda = d.fin - Date.now();
    if (queda <= 0) {
      st.dormir = null;
      sueno = 1;
      pausar(false);
      cerrarSpotify();
      emitir('dormir', null);
      return;
    }
    const s = queda < 60000 ? queda / 60000 : 1;
    if (Math.abs(s - sueno) > 0.005) { sueno = s; volumen(); }
    emitir('dormir', { queda });
  }

  function estado() {
    return {
      cancion: actual(), cola: st.cola, i: st.i, sonando: !audio.paused, bloqueado, aleatorio: st.aleatorio, repetir: st.repetir,
      vol: st.vol, lista: st.lista, origen: st.origen, t: audio.currentTime || st.t, d: audio.duration || actual()?.duracion || 0, dormir: st.dormir,
    };
  }

  // ================= Spotify =================
  // Su reproductor vive aquí, fuera del contenido, y no se mueve nunca de sitio: si el <iframe> se quita
  // o cambia de lugar en la página, el navegador lo recarga y la canción se corta.
  const ua = navigator.userAgent;
  const programa = /windows/i.test(ua) ? 'MidnightRise.exe' : /linux/i.test(ua) && !/android/i.test(ua) ? 'MidnightRise.deb' : null; // los que traen volumen
  const ms = document.createElement('div');
  ms.className = 'ms';
  ms.hidden = true;
  ms.setAttribute('role', 'region');
  ms.setAttribute('aria-label', 'Reproductor de Spotify');
  ms.innerHTML = `
    <div class="ms-cab"><span>Spotify</span>
      ${window.MRVolumen ? `<div class="ms-vol"><button type="button" data-ms="silencio">${icono('sonido')}</button><input type="range" min="0" max="100" aria-label="Volumen de Spotify"></div>`
    : programa ? `<a class="ms-nueva" href="/descargas/${programa}" download="${programa}" title="La versión nueva del programa trae control de volumen">${window.MREscritorio ? 'Actualizar' : 'Descargar el programa'} para tener volumen</a>` : ''}
      <button type="button" data-ms="tam"></button>
      <button type="button" data-ms="cerrar" aria-label="Cerrar Spotify" title="Cerrar">${icono('cerrar')}</button>
    </div>
    <div class="ms-marco"></div>`;
  let spot = null; // id del enlace abierto
  // Spotify no deja cambiar su volumen desde otra página. El programa de Windows (MRVolumen, en
  // escritorio/MidnightRise.cs) baja el sonido de toda la app, así que solo se usa con Spotify abierto.
  const barra = ms.querySelector('.ms-vol input');
  if (barra) document.documentElement.classList.add('con-volumen'); // para el tutorial de Nox
  let volSpot = 80;
  let fuerte = null; // mientras suena una alarma no se queda muy bajito
  try { volSpot = +(localStorage.getItem('mr-spotify-vol') ?? 80); } catch {}
  function volumenSpotify(v = volSpot) {
    if (!barra) return;
    volSpot = v;
    // El oído no nota igual los cambios arriba que abajo: al cuadrado la barra se siente pareja
    const nivel = spot ? (v / 100) ** 2 : 1;
    window.MRVolumen(fuerte ? Math.max(nivel, 0.6) : nivel);
    barra.value = v;
    barra.style.setProperty('--p', `${v}%`);
    const b = ms.querySelector('[data-ms="silencio"]');
    b.classList.toggle('mudo', !v);
    b.title = v ? 'Silenciar' : 'Activar el sonido';
    b.setAttribute('aria-label', `${b.title} (Spotify)`);
    try { localStorage.setItem('mr-spotify-vol', String(v)); } catch {}
  }
  let volAntes = volSpot || 80;
  barra?.addEventListener('input', () => { if (+barra.value) volAntes = +barra.value; volumenSpotify(+barra.value); });
  volumenSpotify();
  function subirPorAlarma(ms) {
    clearTimeout(fuerte);
    fuerte = ms ? setTimeout(() => { fuerte = null; volumenSpotify(); }, ms) : null;
    volumenSpotify();
  }
  function tamSpotify(grande) {
    ms.classList.toggle('grande', grande);
    const b = ms.querySelector('[data-ms="tam"]');
    b.innerHTML = icono('abajo');
    b.title = grande ? 'Achicar' : 'Agrandar';
    b.setAttribute('aria-label', `${b.title} Spotify`);
    b.setAttribute('aria-expanded', String(grande));
  }
  function abrirSpotify(x) {
    if (window.MROff && (!MROff.enLinea || navigator.onLine === false)) return MROff.avisar('Spotify necesita internet. Tus canciones descargadas sí suenan.', true);
    if (spot === x.id) return;
    if (!audio.paused || st.sonando) pausar();
    spot = x.id;
    volumenSpotify();
    const f = document.createElement('iframe');
    f.allow = 'autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture';
    f.referrerPolicy = 'strict-origin-when-cross-origin';
    f.title = x.titulo;
    f.src = x.embed;
    ms.querySelector('.ms-marco').replaceChildren(f);
    ms.style.setProperty('--alto', `${x.alto}px`);
    tamSpotify(true);
    ms.hidden = false;
    document.body.classList.add('con-spotify');
    requestAnimationFrame(() => requestAnimationFrame(() => { if (spot) ms.classList.add('visible'); }));
    pintarMini();
    emitir('spotify', spot);
  }
  function cerrarSpotify() {
    if (!spot) return;
    spot = null;
    setTimeout(() => { if (!spot) volumenSpotify(); }, 400); // cuando ya se quitó: que no suene fuerte al cerrarse
    ms.classList.remove('visible');
    document.body.classList.remove('con-spotify');
    setTimeout(() => { if (!spot) { ms.hidden = true; ms.querySelector('.ms-marco').replaceChildren(); } }, quieto.matches ? 0 : 320);
    pintarMini();
    emitir('spotify', null);
  }
  ms.addEventListener('click', (e) => {
    const a = e.target.closest('[data-ms]')?.dataset.ms;
    if (a === 'cerrar') cerrarSpotify();
    else if (a === 'silencio') volumenSpotify(volSpot ? 0 : volAntes);
    else if (a === 'tam') tamSpotify(!ms.classList.contains('grande'));
  });
  // Fuera de Música se achica para no tapar la pantalla
  addEventListener('mr-navego', () => { if (spot && !enMusica()) tamSpotify(false); });

  // ================= API =================
  window.MRMusica = {
    on: onPantalla, estado,
    spotify: { abrir: abrirSpotify, cerrar: cerrarSpotify, abierto: () => spot, subirPorAlarma },
    /** Pone una cola y empieza por la canción i. */
    reproducir(cola, i = 0, { lista = null, origen = '', aleatorio } = {}) {
      if (!cola?.length) return;
      st.cola = cola.map((c) => ({ id: c.id, titulo: c.titulo, artista: c.artista, album: c.album, portada: c.portada, audio: c.audio, duracion: c.duracion }));
      st.lista = lista;
      st.origen = origen;
      if (aleatorio !== undefined) st.aleatorio = aleatorio;
      st.i = Math.min(Math.max(0, i), st.cola.length - 1);
      if (st.aleatorio) {
        if (i === -1) st.i = Math.floor(Math.random() * st.cola.length);
        barajar();
      } else st.orden = null;
      cargar(st.i);
      tocar();
      emitir('cola', estado());
    },
    alternar() { return audio.paused ? tocar() : pausar(); },
    tocar, pausar, siguiente: () => siguiente(), anterior,
    ir(i) { cargar(i); tocar(); },
    buscar(seg) { if (audio.src) audio.currentTime = Math.max(0, Math.min(seg, audio.duration || seg)); },
    volumen(v) { st.vol = Math.max(0, Math.min(1, v)); volumen(); try { localStorage.setItem('mr-musica-vol', String(st.vol)); } catch {} guardar(); emitir('estado', estado()); },
    aleatorio(si = !st.aleatorio) { st.aleatorio = si; if (si) barajar(); else st.orden = null; guardar(); emitir('estado', estado()); },
    repetir() { st.repetir = { no: 'todo', todo: 'una', una: 'no' }[st.repetir]; guardar(); emitir('estado', estado()); },
    /** minutos (número), 'fin' (al terminar la canción) o null para quitarlo. */
    dormir(m) {
      st.dormir = m === 'fin' ? { finCancion: true } : m ? { fin: Date.now() + m * 60000, min: m } : null;
      sueno = 1;
      volumen();
      guardar();
      emitir('dormir', st.dormir ? { queda: st.dormir.fin ? st.dormir.fin - Date.now() : null, finCancion: !!st.dormir.finCancion } : null);
    },
    detener() {
      pausar(false);
      st = { ...BASE, vol: st.vol, repetir: st.repetir, aleatorio: st.aleatorio };
      audio.removeAttribute('src');
      audio.load();
      guardar();
      emitir('cola', estado());
      emitir('estado', estado());
    },
    /** Quita una canción borrada de la cola. */
    quitar(id) {
      const k = st.cola.findIndex((c) => c.id === id);
      if (k < 0) return;
      const eraActual = k === st.i;
      st.cola.splice(k, 1);
      if (!st.cola.length) return this.detener();
      if (k < st.i) st.i--;
      if (st.aleatorio) barajar();
      if (eraActual) { const s = st.sonando; cargar(Math.min(st.i, st.cola.length - 1)); if (s) tocar(); }
      guardar();
      emitir('cola', estado());
    },
    /** Actualiza título/portada si se editó una canción que está en la cola. */
    actualizar(c) {
      const k = st.cola.findIndex((x) => x.id === c.id);
      if (k < 0) return;
      Object.assign(st.cola[k], { titulo: c.titulo, artista: c.artista, album: c.album, portada: c.portada });
      if (k === st.i) { sesionMedia(); emitir('cambio', actual()); }
      guardar();
    },
  };

  // ================= Temporizador de enfoque =================
  const leerEnf = () => { try { return JSON.parse(localStorage.getItem(CLAVE_ENF)); } catch { return null; } };
  let enf = leerEnf();
  const guardarEnf = () => { try { enf ? localStorage.setItem(CLAVE_ENF, JSON.stringify(enf)) : localStorage.removeItem(CLAVE_ENF); } catch {} };
  addEventListener('storage', (e) => { if (e.key === CLAVE_ENF) { enf = leerEnf(); emitir('enfoque', estadoEnf()); pintarMini(); } });
  const minFase = (f) => (f === 'trabajo' ? enf.cfg.trabajo : f === 'largo' ? enf.cfg.largo : enf.cfg.descanso);
  function estadoEnf() {
    if (!enf) return null;
    const queda = enf.pausado ? enf.queda : Math.max(0, enf.fin - Date.now());
    return { ...enf, queda, total: minFase(enf.fase) * 60000 };
  }
  function campana(fase) {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const notas = fase === 'trabajo' ? [523.25, 659.25, 783.99] : [783.99, 659.25, 523.25];
      notas.forEach((f, k) => {
        const o = ctx.createOscillator();
        const g = ctx.createGain();
        o.type = 'sine';
        o.frequency.value = f;
        const t = ctx.currentTime + k * 0.22;
        g.gain.setValueAtTime(0, t);
        g.gain.linearRampToValueAtTime(0.22, t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.001, t + 0.9);
        o.connect(g).connect(ctx.destination);
        o.start(t);
        o.stop(t + 1);
      });
      setTimeout(() => ctx.close(), 2000);
    } catch {}
  }
  function avisoEnf(titulo, cuerpo) {
    if (!document.hidden || !('Notification' in window) || Notification.permission !== 'granted') return;
    navigator.serviceWorker?.ready.then((r) => r.showNotification(titulo, { body: cuerpo, tag: 'enfoque', icon: '/app-icons/icon-192.png', badge: '/app-icons/icon-192.png', data: { url: '/app/musica' } })).catch(() => {});
  }
  function tickEnfoque() {
    if (!enf || enf.pausado) { if (enf) pintarMini(); return; }
    if (Date.now() < enf.fin) { emitir('enfoque', estadoEnf()); pintarMini(); return; }
    // Terminó la fase. Si otra pestaña ya pasó a la siguiente, solo sincroniza.
    const enDisco = leerEnf();
    if (!enDisco || enDisco.fin !== enf.fin) { enf = enDisco; emitir('enfoque', estadoEnf()); pintarMini(); return; }
    const antes = enf.fase;
    if (antes === 'trabajo') {
      enf.ciclo++;
      post('/api/musica/enfoque', { minutos: enf.cfg.trabajo }).then((r) => r.json()).then((d) => emitir('enfoque-stats', d)).catch(() => {});
      enf.fase = enf.ciclo % enf.cfg.cada === 0 ? 'largo' : 'descanso';
      if (enf.musica && !audio.paused) pausar();
      avisoEnf('¡Bloque de enfoque terminado!', `Descansa ${minFase(enf.fase)} min. Llevas ${enf.ciclo} ${enf.ciclo === 1 ? 'bloque' : 'bloques'}.`);
    } else {
      enf.fase = 'trabajo';
      if (enf.musica && actual() && !spot) tocar();
      avisoEnf('A enfocarse', `${enf.cfg.trabajo} minutos. Tú puedes.`);
    }
    enf.fin = Date.now() + minFase(enf.fase) * 60000;
    guardarEnf();
    campana(enf.fase);
    emitir('enfoque', estadoEnf());
    emitir('enfoque-fase', { de: antes, a: enf.fase });
    pintarMini();
  }
  window.MREnfoque = {
    estado: estadoEnf,
    on: (fn) => onPantalla('enfoque', fn),
    iniciar(cfg, { musica = false } = {}) {
      enf = { fase: 'trabajo', fin: Date.now() + cfg.trabajo * 60000, pausado: false, queda: 0, ciclo: 0, cfg, musica };
      guardarEnf();
      emitir('enfoque', estadoEnf());
      pintarMini();
    },
    pausar() { if (!enf || enf.pausado) return; enf.queda = Math.max(0, enf.fin - Date.now()); enf.pausado = true; guardarEnf(); if (enf.musica && !audio.paused) pausar(); emitir('enfoque', estadoEnf()); pintarMini(); },
    seguir() { if (!enf?.pausado) return; enf.fin = Date.now() + enf.queda; enf.pausado = false; guardarEnf(); if (enf.musica && enf.fase === 'trabajo' && actual() && !spot) tocar(); emitir('enfoque', estadoEnf()); pintarMini(); },
    saltar() { if (!enf) return; enf.fin = Date.now() - 1; if (enf.pausado) { enf.pausado = false; } guardarEnf(); tickEnfoque(); },
    detener() { enf = null; guardarEnf(); emitir('enfoque', null); pintarMini(); },
  };

  // ================= Mini reproductor =================
  const mini = document.createElement('div');
  mini.className = 'mm';
  mini.hidden = true;
  mini.setAttribute('role', 'region');
  mini.setAttribute('aria-label', 'Reproductor de música');
  mini.innerHTML = `
    <div class="mm-progreso"><i></i></div>
    <a class="mm-portada" href="/app/musica" aria-label="Abrir música"></a>
    <a class="mm-txt" href="/app/musica"><strong></strong><small></small></a>
    <span class="mm-enf" hidden>${icono('foco')}<b></b></span>
    <div class="mm-botones">
      <button type="button" data-mm="anterior" aria-label="Anterior">${icono('anterior')}</button>
      <button type="button" data-mm="alternar" class="mm-play" aria-label="Reproducir">${icono('play')}</button>
      <button type="button" data-mm="siguiente" aria-label="Siguiente">${icono('siguiente')}</button>
      <button type="button" data-mm="cerrar" class="mm-cerrar" aria-label="Cerrar el reproductor">${icono('cerrar')}</button>
    </div>`;
  const rapido = document.createElement('button');
  rapido.type = 'button';
  rapido.className = 'mm-rapido';
  rapido.hidden = true;
  rapido.innerHTML = `${icono('audifonos')}<span>Música para entrenar</span>`;

  function montar() {
    document.body.append(mini, rapido, ms);
    pintarMini();
    // Al volver de otra pantalla: retoma la canción donde iba
    if (st.cola.length && actual()) {
      cargar(st.i, st.t);
      if (st.sonando) tocar();
      else emitir('estado', estado());
    }
  }

  let fmtT = (s) => { s = Math.max(0, Math.floor(s)); return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; };
  function pintarMini() {
    const c = actual();
    const e = enf ? estadoEnf() : null;
    const ver = !!c || !!e;
    if (ver !== !mini.hidden) {
      if (ver) { mini.hidden = false; mini.classList.remove('sale'); requestAnimationFrame(() => mini.classList.add('visible')); }
      else { mini.classList.remove('visible'); mini.classList.add('sale'); setTimeout(() => { if (mini.classList.contains('sale')) mini.hidden = true; }, 300); }
    }
    document.body.classList.toggle('con-musica', ver);
    mini.classList.toggle('solo-enfoque', !c);
    if (c) {
      const p = mini.querySelector('.mm-portada');
      const llave = c.portada || 'nota';
      if (p.dataset.llave !== llave) { p.dataset.llave = llave; p.innerHTML = c.portada ? `<img src="${escapar(c.portada)}" alt="">` : icono('nota'); }
      mini.querySelector('strong').textContent = c.titulo;
      mini.querySelector('small').textContent = bloqueado ? 'Toca ▶ para seguir escuchando' : (c.artista || st.origen || '');
    } else if (e) {
      mini.querySelector('.mm-portada').innerHTML = icono('foco');
      mini.querySelector('.mm-portada').dataset.llave = '';
      mini.querySelector('strong').textContent = e.fase === 'trabajo' ? 'Enfoque' : 'Descanso';
      mini.querySelector('small').textContent = e.pausado ? 'En pausa' : `Bloque ${e.ciclo + (e.fase === 'trabajo' ? 1 : 0)}`;
    }
    const sonando = !audio.paused;
    mini.classList.toggle('sonando', sonando);
    mini.classList.toggle('bloqueado', bloqueado);
    const b = mini.querySelector('.mm-play');
    const quiere = sonando ? 'pausa' : 'play';
    if (b.dataset.i !== quiere) { b.dataset.i = quiere; b.innerHTML = icono(quiere); b.setAttribute('aria-label', sonando ? 'Pausar' : 'Reproducir'); }
    const chip = mini.querySelector('.mm-enf');
    chip.hidden = !e;
    if (e) { chip.querySelector('b').textContent = fmtT(e.queda / 1000); chip.classList.toggle('descanso', e.fase !== 'trabajo'); chip.classList.toggle('pausado', !!e.pausado); }
    // Acceso rápido en gym y deporte cuando no suena nada
    const enEntreno = /^\/app\/(gym|deporte)/.test(location.pathname);
    rapido.hidden = !(enEntreno && !c && !spot);
  }
  on('cambio', pintarMini);
  on('estado', pintarMini);
  on('cola', pintarMini);
  addEventListener('mr-navego', pintarMini);
  on('tiempo', ({ t, d }) => { mini.querySelector('.mm-progreso i').style.transform = `scaleX(${d ? Math.min(1, t / d) : 0})`; });

  mini.addEventListener('click', (e) => {
    const b = e.target.closest('[data-mm]');
    if (!b) return;
    const a = b.dataset.mm;
    if (a === 'alternar') { if (!actual()) return; window.MRMusica.alternar(); }
    else if (a === 'siguiente') window.MRMusica.siguiente();
    else if (a === 'anterior') window.MRMusica.anterior();
    else if (a === 'cerrar') { window.MRMusica.detener(); if (enf && !enMusica()) window.MREnfoque.detener(); }
  });

  rapido.addEventListener('click', async () => {
    rapido.disabled = true;
    try {
      const d = await (await fetch('/api/musica', { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json();
      const lista = d.listas.find((l) => l.momento === 'entrenar') || d.listas[0];
      const porId = Object.fromEntries(d.canciones.map((c) => [c.id, c]));
      const cola = (lista?.canciones || []).map((id) => porId[id]).filter(Boolean);
      if (cola.length) window.MRMusica.reproducir(cola, -1, { lista: lista.id, origen: lista.nombre, aleatorio: true });
      else location.href = `/app/musica${lista ? `#lista-${lista.id}` : ''}`;
    } catch { location.href = '/app/musica'; } finally { rapido.disabled = false; }
  });

  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', montar) : montar();
})();
