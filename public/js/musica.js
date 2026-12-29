// Música: biblioteca, subida de canciones (por partes), listas por momento con enlaces de
// Spotify, lo que suena, temporizador para dormir y temporizador de enfoque.
(() => {
  const DATOS = JSON.parse(document.getElementById('datos-mu').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const P = window.MRMusica;
  const E = window.MREnfoque;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const normal = (s) => String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const tiempo = (s) => { s = Math.max(0, Math.floor(s || 0)); const h = Math.floor(s / 3600); const m = Math.floor((s % 3600) / 60); const x = String(s % 60).padStart(2, '0'); return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`; };
  const peso = (b) => (b >= 1024 ** 3 ? `${(b / 1024 ** 3).toLocaleString('es-CO', { maximumFractionDigits: 1 })} GB` : `${Math.round(b / 1024 ** 2).toLocaleString('es-CO')} MB`);

  let D = null;
  let abierta = null; // id de la lista abierta
  let orden = 'recientes';
  let soloFav = false;

  // ---------- Servidor ----------
  async function api(metodo, url, cuerpo) {
    const r = await fetch(url, {
      method: metodo, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: cuerpo ? JSON.stringify(cuerpo) : undefined,
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error('api'), { mensaje: Object.values(j.errors ?? {})[0]?.[0] ?? j.message ?? 'Algo salió mal. Intenta de nuevo.', estado: r.status });
    return j;
  }

  // ---------- Animaciones ----------
  function suave(el, cambiar) {
    if (!el) return cambiar();
    const antes = el.getBoundingClientRect().height;
    el.getAnimations().forEach((a) => { if (a.id === 'alto') a.cancel(); });
    cambiar();
    const despues = el.getBoundingClientRect().height;
    if (quieto.matches || Math.abs(antes - despues) < 2) return;
    el.style.overflow = 'hidden';
    const a = el.animate([{ height: `${antes}px` }, { height: `${despues}px` }], { duration: 340, easing: 'cubic-bezier(.2,.8,.2,1)' });
    a.id = 'alto';
    a.onfinish = a.oncancel = () => { el.style.overflow = ''; };
  }
  const reanimar = (el, clase) => { if (!el) return; el.classList.remove(clase); void el.offsetWidth; el.classList.add(clase); };
  const poner = (el, si) => (window.MRDespliegue ? MRDespliegue.poner(el, si) : (el.hidden = !si));
  function avisar(texto, tipo = '') {
    document.querySelector('.mu-toast')?.remove();
    const t = document.createElement('div');
    t.className = `mu-toast ${tipo}`;
    t.setAttribute('role', 'status');
    t.innerHTML = `${icono(tipo === 'alerta' ? 'alerta' : tipo === 'fiesta' ? 'trofeo' : 'chulo')}<span>${escapar(texto)}</span>`;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 300); }, tipo ? 3400 : 2200);
  }

  // ---------- Cargar ----------
  async function cargar() {
    if (!D) document.querySelector('.mu').classList.add('cargando');
    try {
      D = await api('GET', '/api/musica');
      document.querySelector('.mu').classList.remove('cargando');
      pintarTodo();
      const m = location.hash.match(/^#lista-(\d+)$/);
      if (m && !abierta && lista(+m[1])) abrirLista(+m[1], false);
    } catch {
      $('#mu-canciones').innerHTML = '<li class="mu-vacio">No se pudo cargar. Revisa tu conexión.</li>';
    }
  }
  const cancion = (id) => D.canciones.find((c) => c.id === id);
  const lista = (id) => D.listas.find((l) => l.id === id);
  const deLista = (l) => l.canciones.map(cancion).filter(Boolean);

  function pintarTodo() {
    pintarResumen();
    pintarSonando();
    pintarListas();
    pintarSueltos();
    if (abierta) suave($('#mu-detalle'), pintarDetalle);
    pintarEnfoque();
    suave($('.mu-biblioteca'), pintarCanciones);
  }

  function pintarResumen() {
    const n = D.canciones.length;
    const total = D.canciones.reduce((s, c) => s + (c.duracion || 0), 0);
    const h = Math.floor(total / 3600);
    const m = total ? Math.max(1, Math.round((total % 3600) / 60)) : 0;
    $('#mu-resumen').textContent = n
      ? `${n} ${n === 1 ? 'canción' : 'canciones'} · ${h ? `${h} h ${m} min` : `${m} min`} de música · ${D.listas.length} listas`
      : 'Tu música para entrenar, enfocarte y dormir. Sube tus canciones o pega enlaces de Spotify.';
    $('#mu-uso').innerHTML = n ? `<span class="mu-uso-barra"><i style="--p:${Math.min(100, (D.uso.bytes / D.uso.max) * 100)}%"></i></span>${peso(D.uso.bytes)} de ${peso(D.uso.max)} usados` : '';
  }

  // ---------- Lo que suena ----------
  let arrastrando = false;
  function pintarSonando() {
    const e = P.estado();
    const c = e.cancion;
    const caja = $('#mu-sonando');
    const hay = !!c;
    const invita = $('#mu-invita');
    if (hay !== !caja.hidden) poner(caja, hay);
    const vacio = !hay && D && !D.canciones.length;
    if (vacio !== !invita.hidden) poner(invita, vacio);
    if (!c) return;
    const p = $('#mu-son-portada');
    const llave = c.portada || '-';
    if (p.dataset.llave !== llave) { p.dataset.llave = llave; p.innerHTML = c.portada ? `<img src="${escapar(c.portada)}" alt="">` : icono('nota'); reanimar(p, 'cambia'); }
    const t = $('#mu-son-titulo');
    if (t.textContent !== c.titulo) { t.textContent = c.titulo; reanimar(t, 'cambia'); }
    $('#mu-son-artista').textContent = c.artista || 'Artista desconocido';
    $('#mu-son-origen').textContent = e.bloqueado ? 'Toca ▶ para seguir' : e.origen ? `Sonando de ${e.origen}` : 'Sonando';
    caja.classList.toggle('sonando', e.sonando);
    const b = $('[data-c="alternar"]', caja);
    const q = e.sonando ? 'pausa' : 'play';
    if (b.dataset.i !== q) { b.dataset.i = q; b.innerHTML = icono(q); b.setAttribute('aria-label', e.sonando ? 'Pausar' : 'Reproducir'); }
    $('[data-c="aleatorio"]', caja).setAttribute('aria-pressed', String(e.aleatorio));
    const r = $('[data-c="repetir"]', caja);
    r.setAttribute('aria-pressed', String(e.repetir !== 'no'));
    r.classList.toggle('una', e.repetir === 'una');
    r.setAttribute('aria-label', { no: 'Repetir', todo: 'Repitiendo la lista', una: 'Repitiendo esta canción' }[e.repetir]);
    $('#mu-vol').value = Math.round(e.vol * 100);
    $('#mu-vol').style.setProperty('--p', `${e.vol * 100}%`);
    $('[data-c="silencio"] use').setAttribute('href', e.vol === 0 ? '#i-mute' : '#i-sonido');
    pintarDormir(e.dormir ? { queda: e.dormir.fin ? e.dormir.fin - Date.now() : null, finCancion: !!e.dormir.finCancion } : null);
    pintarTiempo(e);
    marcarSonando();
  }
  function pintarTiempo({ t, d }) {
    if (arrastrando) return;
    $('#mu-t').textContent = tiempo(t);
    $('#mu-d').textContent = tiempo(d);
    const barra = $('#mu-barra');
    barra.value = d ? Math.round((t / d) * 1000) : 0;
    barra.style.setProperty('--p', `${barra.value / 10}%`);
  }
  function pintarDormir(d) {
    const txt = $('#mu-dormir-txt');
    const chip = txt.closest('.mu-chip');
    chip.classList.toggle('activo', !!d);
    txt.textContent = !d ? 'Dormir' : d.finCancion ? 'Al terminar' : tiempo(d.queda / 1000);
    $('[data-dormir="0"]').hidden = !d;
  }
  P.on('cambio', () => { pintarSonando(); });
  P.on('estado', pintarSonando);
  P.on('cola', pintarSonando);
  P.on('tiempo', pintarTiempo);
  P.on('dormir', pintarDormir);
  P.on('error', (c) => { if (c) avisar(window.MROff?.enLinea === false ? `«${c.titulo}» no está guardada para oírla sin internet.` : `No se pudo reproducir «${c.titulo}».`, 'alerta'); });

  $('#mu-sonando').addEventListener('click', (e) => {
    const b = e.target.closest('[data-c]');
    if (!b) return;
    const a = b.dataset.c;
    if (a === 'alternar') P.alternar();
    else if (a === 'siguiente') P.siguiente();
    else if (a === 'anterior') P.anterior();
    else if (a === 'aleatorio') P.aleatorio();
    else if (a === 'repetir') P.repetir();
    else if (a === 'silencio') { const v = P.estado().vol; if (v > 0) { localStorage.setItem('mr-musica-vol-antes', String(v)); P.volumen(0); } else P.volumen(+(localStorage.getItem('mr-musica-vol-antes') || 0.8)); }
  });
  const barra = $('#mu-barra');
  barra.addEventListener('input', () => {
    arrastrando = true;
    const d = P.estado().d;
    $('#mu-t').textContent = tiempo((barra.value / 1000) * d);
    barra.style.setProperty('--p', `${barra.value / 10}%`);
  });
  barra.addEventListener('change', () => { P.buscar((barra.value / 1000) * P.estado().d); arrastrando = false; });
  $('#mu-vol').addEventListener('input', (e) => { P.volumen(e.target.value / 100); e.target.style.setProperty('--p', `${e.target.value}%`); });

  // ---------- Listas ----------
  function pintarListas() {
    const caja = $('#mu-listas');
    caja.innerHTML = D.listas.map((l, i) => {
      const cs = deLista(l);
      const dur = cs.reduce((s, c) => s + (c.duracion || 0), 0);
      const portadas = cs.filter((c) => c.portada).slice(0, 4);
      const mosaico = portadas.length >= 4 ? `<span class="mu-mosaico">${portadas.map((c) => `<img src="${escapar(c.portada)}" alt="" loading="lazy">`).join('')}</span>` : portadas.length ? `<span class="mu-mosaico uno"><img src="${escapar(portadas[0].portada)}" alt="" loading="lazy"></span>` : `<span class="mu-lista-icono">${icono(l.icono)}</span>`;
      const sub = [cs.length ? `${cs.length} ${cs.length === 1 ? 'canción' : 'canciones'}` : '', dur ? `${Math.max(1, Math.round(dur / 60))} min` : '', l.enlaces.length ? `${l.enlaces.length} ${l.enlaces.length === 1 ? 'enlace' : 'enlaces'}` : ''].filter(Boolean).join(' · ') || 'Vacía';
      const suena = P.estado().lista === l.id && P.estado().cancion;
      return `<div class="mu-lista ${abierta === l.id ? 'abierta' : ''} ${suena ? 'suena' : ''}" style="--c:${l.color};--n:${i}">
        <button type="button" class="mu-lista-abrir" data-abrir-lista="${l.id}">
          ${mosaico}
          <span class="mu-lista-txt"><strong>${escapar(l.nombre)}</strong><small>${sub}</small></span>
        </button>
        ${cs.length ? `<button type="button" class="mu-lista-play" data-tocar-lista="${l.id}" aria-label="Reproducir ${escapar(l.nombre)}">${icono(suena && P.estado().sonando ? 'pausa' : 'play')}</button>` : ''}
      </div>`;
    }).join('') + `<button type="button" class="mu-lista mu-lista-nueva" data-nueva-lista style="--n:${D.listas.length}">${icono('sumar')}<span>Nueva lista</span></button>`;
  }
  $('#mu-listas').addEventListener('click', (e) => {
    const t = e.target.closest('[data-tocar-lista]');
    if (t) return tocarLista(+t.dataset.tocarLista);
    const a = e.target.closest('[data-abrir-lista]');
    if (a) abrirLista(+a.dataset.abrirLista);
  });
  function tocarLista(id, aleatorio) {
    const l = lista(id);
    const e = P.estado();
    if (e.lista === id && e.cancion && aleatorio === undefined) return P.alternar();
    const cs = deLista(l);
    if (!cs.length) return avisar('Esta lista no tiene canciones todavía.', 'alerta');
    P.reproducir(cs, aleatorio ? -1 : 0, { lista: id, origen: l.nombre, aleatorio: !!aleatorio });
  }
  function abrirLista(id, desplazar = true) {
    const caja = $('#mu-detalle');
    if (abierta === id) { cerrarLista(); return; }
    abierta = id;
    history.replaceState(null, '', `#lista-${id}`);
    caja.hidden = false;
    pintarDetalle();
    reanimar(caja, 'entra');
    pintarListas();
    if (desplazar) setTimeout(() => caja.scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'start' }), 60);
  }
  function cerrarLista() {
    abierta = null;
    history.replaceState(null, '', location.pathname);
    const caja = $('#mu-detalle');
    if (quieto.matches) caja.hidden = true;
    else { caja.classList.add('sale'); setTimeout(() => { caja.hidden = true; caja.classList.remove('sale'); }, 240); }
    pintarListas();
  }

  function filaCancion(c, i, { enLista = false } = {}) {
    return `<li class="mu-fila" data-id="${c.id}" style="--n:${Math.min(i, 16)}">
      ${enLista ? `<span class="mu-asa" data-asa aria-label="Arrastra para ordenar" title="Arrastra para ordenar">${icono('lista')}</span>` : ''}
      <button type="button" class="mu-fila-tocar" data-tocar="${c.id}">
        <span class="mu-fila-portada">${c.portada ? `<img src="${escapar(c.portada)}" alt="" loading="lazy">` : icono('nota')}<span class="mu-eq" aria-hidden="true"><i></i><i></i><i></i></span></span>
        <span class="mu-fila-txt"><strong>${escapar(c.titulo)}</strong><small>${escapar(c.artista || 'Artista desconocido')}${c.album ? ` · ${escapar(c.album)}` : ''}</small></span>
        <span class="mu-fila-aqui" title="Suena sin internet">${icono('chulo')}</span>
        <span class="mu-fila-dur">${c.duracion ? tiempo(c.duracion) : ''}</span>
      </button>
      <button type="button" class="mu-fav ${c.favorita ? 'si' : ''}" data-fav="${c.id}" aria-pressed="${c.favorita}" aria-label="Favorita">${icono('corazon')}</button>
      ${enLista ? `<button type="button" class="mu-fila-mas" data-quitar="${c.id}" aria-label="Quitar de la lista" title="Quitar de la lista">${icono('cerrar')}</button>` : `<button type="button" class="mu-fila-mas" data-editar="${c.id}" aria-label="Editar">${icono('lapiz')}</button>`}
    </li>`;
  }

  // ---------- Enlaces de Spotify (en una lista o sueltos) ----------
  const filaEnlace = (x, i) => `
    <div class="mu-enlace ${x.tipo}${P.spotify.abierto() === x.id ? ' abierto' : ''}" data-enlace="${x.id}" style="--n:${i}">
      <button type="button" class="mu-enlace-cab" data-ver-enlace="${x.id}">
        <span class="mu-enlace-mini">${x.miniatura ? `<img src="${escapar(x.miniatura)}" alt="" loading="lazy" referrerpolicy="no-referrer">` : icono('nota')}<i>${icono('play')}</i></span>
        <span class="mu-enlace-txt"><strong>${escapar(x.titulo)}</strong><small>Spotify</small></span>
      </button>
      <button type="button" class="mu-fila-mas" data-borrar-enlace="${x.id}" aria-label="Quitar enlace">${icono('basura')}</button>
    </div>`;
  // Suena en el reproductor flotante (musica-player.js), que sigue vivo al cambiar de pantalla
  function alternarEnlace(v, enlaces) {
    const x = enlaces.find((y) => y.id === +v.dataset.verEnlace);
    if (P.spotify.abierto() === x.id) P.spotify.cerrar(); else P.spotify.abrir(x);
  }
  P.on('spotify', (id) => document.querySelectorAll('[data-enlace]').forEach((el) => el.classList.toggle('abierto', +el.dataset.enlace === id)));
  const enlaceBorrado = (id) => { if (P.spotify.abierto() === id) P.spotify.cerrar(); };
  // Solo agrega o quita lo que cambió, para que lo demás no se vuelva a animar
  function pintarSueltos() {
    const caja = $('#mu-sueltos-lista');
    const ids = new Set(D.enlaces.map((x) => x.id));
    [...caja.children].forEach((el) => { if (!ids.has(+el.dataset.enlace)) el.remove(); });
    [...D.enlaces].reverse().forEach((x, i) => { if (!caja.querySelector(`[data-enlace="${x.id}"]`)) caja.insertAdjacentHTML('afterbegin', filaEnlace(x, D.enlaces.length - 1 - i)); });
    const hay = D.enlaces.length > 0;
    if (hay === $('#mu-sueltos').hidden) poner($('#mu-sueltos'), hay);
  }
  $('#mu-sueltos').addEventListener('click', async (e) => {
    const v = e.target.closest('[data-ver-enlace]');
    if (v) return alternarEnlace(v, D.enlaces);
    const b = e.target.closest('[data-borrar-enlace]');
    if (!b || !confirm('¿Quitar este enlace?')) return;
    try {
      await api('DELETE', `/api/musica/enlaces/${b.dataset.borrarEnlace}`);
      enlaceBorrado(+b.dataset.borrarEnlace);
      D.enlaces = D.enlaces.filter((x) => x.id !== +b.dataset.borrarEnlace);
      if (D.enlaces.length) suave($('#mu-sueltos-lista'), pintarSueltos);
      else { poner($('#mu-sueltos'), false); setTimeout(pintarSueltos, 400); } // se encoge con el último adentro
    } catch (er) { avisar(er.mensaje, 'alerta'); }
  });
  document.addEventListener('click', (e) => { if (e.target.closest('[data-enlace-suelto]') && D) abrirEnlace(null); });

  function pintarDetalle() {
    const l = lista(abierta);
    const caja = $('#mu-detalle');
    if (!l) { caja.hidden = true; abierta = null; return; }
    const cs = deLista(l);
    const dur = cs.reduce((s, c) => s + (c.duracion || 0), 0);
    caja.style.setProperty('--c', l.color);
    caja.innerHTML = `
      <header class="mu-det-cab">
        <span class="mu-det-icono">${icono(l.icono)}</span>
        <div class="mu-det-txt">
          <small>${escapar(DATOS.momentos[l.momento]?.nombre && l.momento !== 'otra' ? `Para ${DATOS.momentos[l.momento].nombre.toLowerCase()}` : 'Lista')}</small>
          <h2>${escapar(l.nombre)}</h2>
          <p>${cs.length} ${cs.length === 1 ? 'canción' : 'canciones'}${dur ? ` · ${tiempo(dur)}` : ''}</p>
        </div>
        <button type="button" class="mu-x" data-cerrar-lista aria-label="Cerrar la lista">${icono('cerrar')}</button>
      </header>
      <div class="mu-det-acciones">
        ${cs.length ? `<button type="button" class="mu-btn principal" data-tocar-lista="${l.id}" data-desde-cero>${icono('play')}<span>Reproducir</span></button>
        <button type="button" class="mu-btn" data-aleatorio-lista="${l.id}">${icono('aleatorio')}<span>Aleatorio</span></button>` : ''}
        <button type="button" class="mu-btn" data-elegir>${icono('sumar')}<span>Canciones</span></button>
        <label class="mu-btn">${icono('subir')}<span>Subir aquí</span><input type="file" multiple accept="audio/*,.mp3,.m4a,.aac,.ogg,.oga,.opus,.wav,.flac,.webm" hidden data-archivos data-a-lista="${l.id}"></label>
        <button type="button" class="mu-btn" data-nuevo-enlace>${icono('cadena')}<span>Spotify</span></button>
        <button type="button" class="mu-btn icono" data-editar-lista aria-label="Editar la lista" title="Editar la lista">${icono('ajustes')}</button>
      </div>
      ${cs.length ? `<ul class="mu-canciones" data-lista-canciones>${cs.map((c, i) => filaCancion(c, i, { enLista: true })).join('')}</ul>` : `<p class="mu-vacio">Añade canciones de tu biblioteca, sube nuevas aquí o pega un enlace de Spotify.</p>`}
      ${l.enlaces.length ? `<h3 class="mu-det-sub">${icono('cadena')} Spotify</h3><div class="mu-enlaces">${l.enlaces.map(filaEnlace).join('')}</div>` : ''}`;
    marcarSonando();
    activarOrden(caja.querySelector('[data-lista-canciones]'), l);
  }

  $('#mu-detalle').addEventListener('click', async (e) => {
    const l = lista(abierta);
    if (!l) return;
    if (e.target.closest('[data-cerrar-lista]')) return cerrarLista();
    const tl = e.target.closest('[data-tocar-lista]');
    if (tl) { const cs = deLista(l); return P.reproducir(cs, 0, { lista: l.id, origen: l.nombre, aleatorio: false }); }
    if (e.target.closest('[data-aleatorio-lista]')) return tocarLista(l.id, true);
    if (e.target.closest('[data-elegir]')) return abrirElegir(l);
    if (e.target.closest('[data-nuevo-enlace]')) return abrirEnlace(l);
    if (e.target.closest('[data-editar-lista]')) return abrirListaDlg(l);
    const t = e.target.closest('[data-tocar]');
    if (t) { const cs = deLista(l); return P.reproducir(cs, cs.findIndex((c) => c.id === +t.dataset.tocar), { lista: l.id, origen: l.nombre }); }
    const q = e.target.closest('[data-quitar]');
    if (q) {
      const id = +q.dataset.quitar;
      const li = q.closest('.mu-fila');
      if (!quieto.matches) { li.classList.add('sale'); await new Promise((r) => setTimeout(r, 200)); }
      try { Object.assign(l, await api('PUT', `/api/musica/listas/${l.id}/canciones`, { canciones: l.canciones.filter((x) => x !== id) })); suave($('#mu-detalle'), pintarDetalle); pintarListas(); } catch (er) { avisar(er.mensaje, 'alerta'); li.classList.remove('sale'); }
      return;
    }
    const v = e.target.closest('[data-ver-enlace]');
    if (v) return alternarEnlace(v, l.enlaces);
    const be = e.target.closest('[data-borrar-enlace]');
    if (be) {
      if (!confirm('¿Quitar este enlace de la lista?')) return;
      try { await api('DELETE', `/api/musica/enlaces/${be.dataset.borrarEnlace}`); enlaceBorrado(+be.dataset.borrarEnlace); l.enlaces = l.enlaces.filter((x) => x.id !== +be.dataset.borrarEnlace); suave($('#mu-detalle'), pintarDetalle); pintarListas(); } catch (er) { avisar(er.mensaje, 'alerta'); }
    }
  });

  // Ordenar arrastrando (mouse o dedo) desde el asa
  function activarOrden(ul, l) {
    if (!ul) return;
    ul.addEventListener('pointerdown', (e) => {
      const asa = e.target.closest('[data-asa]');
      if (!asa) return;
      e.preventDefault();
      const li = asa.closest('.mu-fila');
      const filas = [...ul.children];
      const ini = e.clientY;
      const alto = li.getBoundingClientRect().height;
      let destino = filas.indexOf(li);
      const origen = destino;
      li.classList.add('moviendo');
      asa.setPointerCapture(e.pointerId);
      const mover = (ev) => {
        const dy = ev.clientY - ini;
        li.style.transform = `translateY(${dy}px)`;
        destino = Math.max(0, Math.min(filas.length - 1, origen + Math.round(dy / alto)));
        filas.forEach((f, k) => {
          if (f === li) return;
          let s = 0;
          if (origen < destino && k > origen && k <= destino) s = -alto;
          if (origen > destino && k < origen && k >= destino) s = alto;
          f.style.transform = s ? `translateY(${s}px)` : '';
        });
      };
      const soltar = async () => {
        asa.removeEventListener('pointermove', mover);
        asa.removeEventListener('pointerup', soltar);
        asa.removeEventListener('pointercancel', soltar);
        filas.forEach((f) => { f.style.transform = ''; });
        li.classList.remove('moviendo');
        if (destino === origen) return;
        const ids = [...l.canciones];
        const [m] = ids.splice(origen, 1);
        ids.splice(destino, 0, m);
        l.canciones = ids;
        pintarDetalle();
        try { Object.assign(l, await api('PUT', `/api/musica/listas/${l.id}/canciones`, { canciones: ids })); } catch (er) { avisar(er.mensaje, 'alerta'); cargar(); }
      };
      asa.addEventListener('pointermove', mover);
      asa.addEventListener('pointerup', soltar);
      asa.addEventListener('pointercancel', soltar);
    });
  }

  // ---------- Biblioteca ----------
  function visibles() {
    const q = normal($('#mu-q').value.trim());
    let cs = D.canciones.filter((c) => (!soloFav || c.favorita) && (!q || normal(`${c.titulo} ${c.artista ?? ''} ${c.album ?? ''}`).includes(q)));
    if (orden === 'titulo') cs = [...cs].sort((a, b) => a.titulo.localeCompare(b.titulo, 'es'));
    if (orden === 'escuchas') cs = [...cs].sort((a, b) => b.escuchas - a.escuchas);
    return cs;
  }
  function pintarCanciones() {
    const ul = $('#mu-canciones');
    $$('[data-orden]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.orden === orden)));
    $('[data-solo-fav]').setAttribute('aria-pressed', String(soloFav));
    const cs = visibles();
    if (!D.canciones.length) { ul.innerHTML = `<li class="mu-vacio">Aún no subes canciones. Toca «Subir canciones» o arrástralas a esta pantalla.</li>`; return; }
    if (!cs.length) { ul.innerHTML = `<li class="mu-vacio">${soloFav ? 'No tienes favoritas con ese filtro. Toca el corazón de una canción.' : 'Nada con esa búsqueda.'}</li>`; return; }
    ul.innerHTML = cs.map((c, i) => filaCancion(c, i)).join('');
    marcarSonando();
    dispatchEvent(new CustomEvent('mr-canciones'));
  }
  function marcarSonando() {
    const e = P.estado();
    const id = e.cancion?.id;
    $$('.mu-fila').forEach((f) => {
      const es = +f.dataset.id === id;
      f.classList.toggle('actual', es);
      f.classList.toggle('sonando', es && e.sonando);
    });
    $$('.mu-lista').forEach((x) => {
      const b = x.querySelector('[data-tocar-lista]');
      const lid = b ? +b.dataset.tocarLista : null;
      const suena = lid && e.lista === lid && e.cancion;
      x.classList.toggle('suena', !!suena);
      if (b) { const q = suena && e.sonando ? 'pausa' : 'play'; if (b.dataset.i !== q) { b.dataset.i = q; b.innerHTML = icono(q); } }
    });
  }
  P.on('estado', marcarSonando);
  P.on('cambio', marcarSonando);

  $('#mu-canciones').addEventListener('click', async (e) => {
    const t = e.target.closest('[data-tocar]');
    if (t) { const cs = visibles(); return P.reproducir(cs, cs.findIndex((c) => c.id === +t.dataset.tocar), { origen: soloFav ? 'tus favoritas' : 'tus canciones' }); }
    const ed = e.target.closest('[data-editar]');
    if (ed) return abrirCancion(cancion(+ed.dataset.editar));
  });
  document.addEventListener('click', async (e) => {
    const f = e.target.closest('[data-fav]');
    if (!f || !D) return;
    const c = cancion(+f.dataset.fav);
    c.favorita = !c.favorita;
    $$(`[data-fav="${c.id}"]`).forEach((b) => { b.classList.toggle('si', c.favorita); b.setAttribute('aria-pressed', String(c.favorita)); if (c.favorita) reanimar(b, 'pop'); });
    try { await api('PATCH', `/api/musica/canciones/${c.id}`, { favorita: c.favorita }); if (soloFav) suave($('.mu-biblioteca'), pintarCanciones); } catch (er) { c.favorita = !c.favorita; avisar(er.mensaje, 'alerta'); }
  });
  $$('[data-orden]').forEach((b) => b.addEventListener('click', () => { orden = b.dataset.orden; suave($('.mu-biblioteca'), pintarCanciones); }));
  $('[data-solo-fav]').addEventListener('click', () => { soloFav = !soloFav; suave($('.mu-biblioteca'), pintarCanciones); });
  let qT = null;
  $('#mu-q').addEventListener('input', () => { clearTimeout(qT); qT = setTimeout(() => suave($('.mu-biblioteca'), pintarCanciones), 150); });

  // ---------- Diálogos ----------
  function abrirDlg(dlg) { dlg.classList.remove('cerrando'); dlg.querySelectorAll('[data-error]').forEach((x) => { x.hidden = true; }); if (!dlg.open) dlg.showModal(); }
  function cerrarDlg(dlg) {
    if (!dlg.open || dlg.classList.contains('cerrando')) return;
    if (quieto.matches) return dlg.close();
    dlg.classList.add('cerrando');
    setTimeout(() => { dlg.close(); dlg.classList.remove('cerrando'); }, 230);
  }
  $$('.mu-dlg').forEach((dlg) => {
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrarDlg(dlg); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-cerrar]')) cerrarDlg(dlg); });
  });
  function error(form, er) { const p = form.querySelector('[data-error]'); p.textContent = er.mensaje; p.hidden = false; reanimar(p, 'tiembla'); }
  function pintarColores(caja, elegido) {
    caja.innerHTML = DATOS.colores.map((c) => `<label style="--c:${c}"><input type="radio" name="color" value="${c}" ${c === elegido ? 'checked' : ''}><span></span></label>`).join('');
    if (!caja.querySelector(':checked')) caja.querySelector('input').checked = true;
  }

  // Lista (crear / editar)
  const dlgLista = $('#mu-dlg-lista');
  const formLista = $('#mu-form-lista');
  let listaEd = null;
  function abrirListaDlg(l = null) {
    listaEd = l;
    formLista.reset();
    $('#mu-lista-titulo').textContent = l ? 'Editar lista' : 'Nueva lista';
    formLista.elements.nombre.value = l?.nombre ?? '';
    $$('input[name="momento"]', formLista).forEach((r) => { r.checked = r.value === (l?.momento ?? 'otra'); });
    pintarColores(formLista.querySelector('[data-colores]'), l?.color ?? DATOS.colores[D.listas.length % DATOS.colores.length]);
    formLista.querySelector('[data-borrar]').hidden = !l;
    abrirDlg(dlgLista);
  }
  document.addEventListener('click', (e) => { if (e.target.closest('[data-nueva-lista]') && D) abrirListaDlg(); });
  formLista.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formLista.reportValidity()) return;
    const datos = { nombre: formLista.elements.nombre.value, momento: formLista.querySelector('input[name="momento"]:checked').value, color: formLista.querySelector('input[name="color"]:checked').value };
    try {
      if (listaEd) { Object.assign(listaEd, await api('PATCH', `/api/musica/listas/${listaEd.id}`, datos)); cerrarDlg(dlgLista); pintarListas(); if (abierta === listaEd.id) pintarDetalle(); avisar('Lista guardada'); }
      else { const l = await api('POST', '/api/musica/listas', datos); D.listas.push(l); cerrarDlg(dlgLista); pintarListas(); pintarResumen(); abrirLista(l.id); avisar('Lista creada'); }
    } catch (er) { error(formLista, er); }
  });
  formLista.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!listaEd || !confirm(`¿Borrar la lista «${listaEd.nombre}»? Tus canciones se quedan en la biblioteca.`)) return;
    try {
      await api('DELETE', `/api/musica/listas/${listaEd.id}`);
      D.listas = D.listas.filter((l) => l.id !== listaEd.id);
      cerrarDlg(dlgLista);
      if (abierta === listaEd.id) cerrarLista();
      pintarListas();
      pintarResumen();
    } catch (er) { error(formLista, er); }
  });

  // Elegir canciones para una lista
  const dlgElegir = $('#mu-dlg-elegir');
  let elegir = { lista: null, ids: [] };
  function abrirElegir(l) {
    if (!D.canciones.length) return avisar('Primero sube canciones a tu biblioteca.', 'alerta');
    elegir = { lista: l, ids: [...l.canciones] };
    $('#mu-elegir-titulo').textContent = `Canciones de ${l.nombre}`;
    $('#mu-elegir-q').value = '';
    pintarElegir();
    abrirDlg(dlgElegir);
  }
  function pintarElegir() {
    const q = normal($('#mu-elegir-q').value.trim());
    const cs = D.canciones.filter((c) => !q || normal(`${c.titulo} ${c.artista ?? ''}`).includes(q));
    $('#mu-elegir-lista').innerHTML = cs.map((c) => `<li><label class="mu-elegir-fila">
      <input type="checkbox" value="${c.id}" ${elegir.ids.includes(c.id) ? 'checked' : ''}>
      <span class="mu-fila-portada">${c.portada ? `<img src="${escapar(c.portada)}" alt="" loading="lazy">` : icono('nota')}</span>
      <span class="mu-fila-txt"><strong>${escapar(c.titulo)}</strong><small>${escapar(c.artista || 'Artista desconocido')}</small></span>
      <span class="mu-check">${icono('chulo')}</span>
    </label></li>`).join('') || '<li class="mu-vacio">Nada con esa búsqueda.</li>';
    $('#mu-elegir-cuenta').textContent = `${elegir.ids.length} ${elegir.ids.length === 1 ? 'elegida' : 'elegidas'}`;
  }
  $('#mu-elegir-q').addEventListener('input', pintarElegir);
  $('#mu-elegir-lista').addEventListener('change', (e) => {
    const id = +e.target.value;
    elegir.ids = e.target.checked ? [...elegir.ids, id] : elegir.ids.filter((x) => x !== id);
    $('#mu-elegir-cuenta').textContent = `${elegir.ids.length} ${elegir.ids.length === 1 ? 'elegida' : 'elegidas'}`;
  });
  $('[data-guardar-elegidas]').addEventListener('click', async (e) => {
    const l = elegir.lista;
    e.target.disabled = true;
    try {
      Object.assign(l, await api('PUT', `/api/musica/listas/${l.id}/canciones`, { canciones: elegir.ids }));
      cerrarDlg(dlgElegir);
      pintarListas();
      suave($('#mu-detalle'), pintarDetalle);
      avisar('Lista actualizada');
    } catch (er) { avisar(er.mensaje, 'alerta'); } finally { e.target.disabled = false; }
  });

  // Enlace de Spotify
  const dlgEnlace = $('#mu-dlg-enlace');
  const formEnlace = $('#mu-form-enlace');
  let enlaceLista = null;
  function abrirEnlace(l) { enlaceLista = l; formEnlace.reset(); $('#mu-enlace-titulo').textContent = l ? `Enlace en ${l.nombre}` : 'Añadir de Spotify'; abrirDlg(dlgEnlace); setTimeout(() => formEnlace.elements.url.focus(), 60); }
  formEnlace.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formEnlace.reportValidity()) return;
    const boton = formEnlace.querySelector('.mu-guardar');
    boton.disabled = true;
    try {
      const x = await api('POST', '/api/musica/enlaces', { url: formEnlace.elements.url.value, titulo: formEnlace.elements.titulo.value, lista: enlaceLista?.id ?? null });
      cerrarDlg(dlgEnlace);
      if (enlaceLista) {
        enlaceLista.enlaces.push(x);
        pintarListas();
        suave($('#mu-detalle'), pintarDetalle);
      } else {
        D.enlaces.unshift(x);
        if ($('#mu-sueltos').hidden) pintarSueltos(); else suave($('#mu-sueltos-lista'), pintarSueltos);
        setTimeout(() => $('#mu-sueltos').scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'center' }), 350);
      }
      avisar(`Añadido: ${x.titulo}`);
    } catch (er) { error(formEnlace, er); } finally { boton.disabled = false; }
  });

  // Editar canción
  const dlgCancion = $('#mu-dlg-cancion');
  const formCancion = $('#mu-form-cancion');
  let cancionEd = null;
  let portadaNueva = null;
  function abrirCancion(c) {
    cancionEd = c;
    portadaNueva = null;
    formCancion.reset();
    formCancion.elements.titulo.value = c.titulo;
    formCancion.elements.artista.value = c.artista ?? '';
    formCancion.elements.album.value = c.album ?? '';
    formCancion.querySelector('[data-portada]').innerHTML = c.portada ? `<img src="${escapar(c.portada)}" alt="">` : icono('nota');
    formCancion.querySelector('[data-en-listas]').innerHTML = D.listas.map((l) => `<label style="--c:${l.color}"><input type="checkbox" value="${l.id}" ${l.canciones.includes(c.id) ? 'checked' : ''}><span>${icono(l.icono)}${escapar(l.nombre)}</span></label>`).join('');
    abrirDlg(dlgCancion);
  }
  formCancion.querySelector('[data-nueva-portada]').addEventListener('change', async (e) => {
    const f = e.target.files[0];
    if (!f) return;
    portadaNueva = await achicar(f).catch(() => null);
    if (portadaNueva) formCancion.querySelector('[data-portada]').innerHTML = `<img src="${portadaNueva}" alt="">`;
  });
  formCancion.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formCancion.reportValidity()) return;
    const c = cancionEd;
    const el = formCancion.elements;
    try {
      const nueva = await api('PATCH', `/api/musica/canciones/${c.id}`, { titulo: el.titulo.value, artista: el.artista.value, album: el.album.value, ...(portadaNueva ? { portada: portadaNueva } : {}) });
      Object.assign(c, nueva);
      P.actualizar(c);
      // listas marcadas
      const marcadas = $$('[data-en-listas] input', formCancion).map((i) => [+i.value, i.checked]);
      for (const [lid, si] of marcadas) {
        const l = lista(lid);
        const tiene = l.canciones.includes(c.id);
        if (si !== tiene) Object.assign(l, await api('PUT', `/api/musica/listas/${lid}/canciones`, { canciones: si ? [...l.canciones, c.id] : l.canciones.filter((x) => x !== c.id) }));
      }
      cerrarDlg(dlgCancion);
      pintarListas();
      if (abierta) pintarDetalle();
      pintarCanciones();
      pintarSonando();
      avisar('Canción guardada');
    } catch (er) { error(formCancion, er); }
  });
  formCancion.querySelector('[data-borrar]').addEventListener('click', async () => {
    const c = cancionEd;
    if (!c || !confirm(`¿Borrar «${c.titulo}»? Se borra el archivo y sale de todas las listas.`)) return;
    try {
      const r = await api('DELETE', `/api/musica/canciones/${c.id}`);
      P.quitar(c.id);
      window.MROff?.canciones.quitar(c.id);
      D.canciones = D.canciones.filter((x) => x.id !== c.id);
      D.listas.forEach((l) => { l.canciones = l.canciones.filter((x) => x !== c.id); });
      D.uso = r.uso;
      cerrarDlg(dlgCancion);
      pintarTodo();
      avisar('Canción borrada');
    } catch (er) { error(formCancion, er); }
  });

  // ---------- Temporizador para dormir ----------
  const dlgDormir = $('#mu-dlg-dormir');
  $('[data-abrir-dormir]').addEventListener('click', () => abrirDlg(dlgDormir));
  dlgDormir.addEventListener('click', (e) => {
    const b = e.target.closest('[data-dormir]');
    if (!b) return;
    const v = b.dataset.dormir;
    P.dormir(v === 'fin' ? 'fin' : +v || null);
    cerrarDlg(dlgDormir);
    avisar(v === '0' ? 'Temporizador quitado' : v === 'fin' ? 'Se apaga al terminar esta canción' : `Se apaga en ${v} minutos`);
  });

  // ---------- Enfoque ----------
  const dlgEnf = $('#mu-dlg-enfoque');
  const formEnf = $('#mu-form-enfoque');
  let cfgEnf = null;
  function pintarEnfoque() {
    const caja = $('#mu-enfoque');
    const e = E.estado();
    const st = D.enfoque;
    if (!e) {
      const max = Math.max(...st.semana.map((d) => d.minutos), 25);
      const dias = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];
      const html = `
        <header class="mu-bloque-cab"><h2>${icono('foco')} Enfoque</h2><button type="button" class="mu-mini" data-abrir-enfoque>${icono('play')} Empezar</button></header>
        <div class="mu-enf-resumen">
          <div class="mu-enf-cifras">
            <div><b>${st.hoy.minutos}</b><small>min hoy</small></div>
            <div><b>${st.hoy.sesiones}</b><small>${st.hoy.sesiones === 1 ? 'bloque' : 'bloques'}</small></div>
            <div class="${st.racha ? 'racha' : ''}"><b>${st.racha ? `${icono('llama')}${st.racha}` : 0}</b><small>${st.racha === 1 ? 'día seguido' : 'días seguidos'}</small></div>
          </div>
          <div class="mu-enf-semana">${st.semana.map((d, i) => `<span class="${d.fecha === D.hoy ? 'hoy' : ''}" style="--h:${(d.minutos / max) * 100}%;--i:${i}" title="${d.minutos} min"><i></i><small>${dias[new Date(`${d.fecha}T12:00`).getDay()]}</small></span>`).join('')}</div>
        </div>`;
      if (caja.dataset.modo !== 'quieto' || caja.dataset.html !== html) { caja.dataset.modo = 'quieto'; caja.dataset.html = html; suave(caja, () => { caja.innerHTML = html; }); }
      return;
    }
    const R = 54;
    const C = 2 * Math.PI * R;
    const p = e.total ? 1 - e.queda / e.total : 0;
    if (caja.dataset.modo !== 'activo') {
      caja.dataset.modo = 'activo';
      suave(caja, () => {
        caja.innerHTML = `
          <header class="mu-bloque-cab"><h2>${icono('foco')} Enfoque</h2></header>
          <div class="mu-enf-activo">
            <div class="mu-anillo"><svg viewBox="0 0 128 128" aria-hidden="true"><circle cx="64" cy="64" r="${R}" class="pista"/><circle cx="64" cy="64" r="${R}" class="avance" style="stroke-dasharray:${C};stroke-dashoffset:${C}"/></svg>
              <div class="mu-anillo-txt"><small data-fase></small><b data-queda></b><span data-ciclos></span></div></div>
            <div class="mu-enf-botones">
              <button type="button" class="mu-btn principal" data-enf="alternar"></button>
              <button type="button" class="mu-btn" data-enf="saltar">${icono('siguiente')}<span>Saltar</span></button>
              <button type="button" class="mu-btn" data-enf="detener">${icono('cerrar')}<span>Terminar</span></button>
            </div>
          </div>`;
      });
    }
    caja.classList.toggle('descanso', e.fase !== 'trabajo');
    caja.querySelector('.avance').style.strokeDashoffset = C * (1 - p);
    caja.querySelector('[data-fase]').textContent = e.fase === 'trabajo' ? 'Enfócate' : e.fase === 'largo' ? 'Descanso largo' : 'Descansa';
    caja.querySelector('[data-queda]').textContent = tiempo(e.queda / 1000);
    caja.querySelector('[data-ciclos]').innerHTML = Array.from({ length: e.cfg.cada }, (_, k) => `<i class="${k < e.ciclo % e.cfg.cada || (e.ciclo && e.ciclo % e.cfg.cada === 0 && e.fase === 'largo') ? 'lleno' : ''}"></i>`).join('');
    const b = caja.querySelector('[data-enf="alternar"]');
    const q = e.pausado ? 'seguir' : 'pausar';
    if (b.dataset.q !== q) { b.dataset.q = q; b.innerHTML = e.pausado ? `${icono('play')}<span>Seguir</span>` : `${icono('pausa')}<span>Pausar</span>`; }
  }
  E.on(() => { if (D) pintarEnfoque(); });
  P.on('enfoque-stats', (st) => { if (D && st) { D.enfoque = st; pintarEnfoque(); } });
  P.on('enfoque-fase', ({ a }) => avisar(a === 'trabajo' ? '¡A enfocarse!' : '¡Bloque terminado! Toca descansar.', a === 'trabajo' ? '' : 'fiesta'));
  $('#mu-enfoque').addEventListener('click', (e) => {
    const b = e.target.closest('[data-enf]');
    if (!b) return;
    const a = b.dataset.enf;
    if (a === 'alternar') (E.estado()?.pausado ? E.seguir() : E.pausar());
    else if (a === 'saltar') E.saltar();
    else if (a === 'detener') { if (confirm('¿Terminar el enfoque?')) E.detener(); }
  });
  function abrirEnfoque() {
    if (E.estado()) { $('#mu-enfoque').scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'center' }); return; }
    cfgEnf = { ...D.enfoque.config };
    $$('[data-stepper]', formEnf).forEach(pintarStepper);
    const sel = formEnf.querySelector('[data-listas-select]');
    const pref = D.listas.find((l) => l.momento === 'enfocar' && l.canciones.length) || D.listas.find((l) => l.canciones.length);
    sel.innerHTML = '<option value="">Sin música</option>' + D.listas.filter((l) => l.canciones.length).map((l) => `<option value="${l.id}">${escapar(l.nombre)} (${l.canciones.length})</option>`).join('') + (P.estado().cancion ? '<option value="actual">Lo que está sonando</option>' : '');
    sel.value = P.estado().cancion ? 'actual' : pref ? String(pref.id) : '';
    abrirDlg(dlgEnf);
  }
  function pintarStepper(s) { s.querySelector('b').textContent = cfgEnf[s.dataset.stepper]; }
  formEnf.addEventListener('click', (e) => {
    const b = e.target.closest('[data-menos], [data-mas]');
    if (!b) return;
    const s = b.closest('[data-stepper]');
    const k = s.dataset.stepper;
    const paso = +s.dataset.paso;
    cfgEnf[k] = Math.max(+s.dataset.min, Math.min(+s.dataset.max, cfgEnf[k] + (b.hasAttribute('data-mas') ? paso : -paso)));
    pintarStepper(s);
    reanimar(s.querySelector('b'), 'pop');
  });
  formEnf.addEventListener('submit', async (e) => {
    e.preventDefault();
    const v = formEnf.elements.lista.value;
    try {
      if (JSON.stringify(cfgEnf) !== JSON.stringify(D.enfoque.config)) D.enfoque.config = await api('PATCH', '/api/musica/ajustes', cfgEnf);
    } catch (er) { return error(formEnf, er); }
    if (v && v !== 'actual') { const l = lista(+v); P.reproducir(deLista(l), 0, { lista: l.id, origen: l.nombre }); }
    else if (v === 'actual' && !P.estado().sonando) P.tocar();
    E.iniciar(D.enfoque.config, { musica: !!v });
    cerrarDlg(dlgEnf);
    $('#mu-enfoque').scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'center' });
    if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission().catch(() => {});
  });
  document.addEventListener('click', (e) => { if (e.target.closest('[data-abrir-enfoque]') && D) abrirEnfoque(); });

  // ================= Subir canciones =================
  const cola = [];
  let subiendo = false;
  function agregarArchivos(files, aLista = null) {
    const lista0 = [...files];
    const validos = lista0.filter((f) => DATOS.formatos.includes((f.name.split('.').pop() || '').toLowerCase()));
    if (lista0.length && !validos.length) return avisar('Esos archivos no son canciones (usa MP3, M4A, OGG, WAV o FLAC).', 'alerta');
    validos.forEach((f) => cola.push({ f, aLista, id: Math.random().toString(36).slice(2), estado: 'espera', p: 0 }));
    if (validos.length < lista0.length) avisar(`${lista0.length - validos.length} archivo(s) no son de audio y se saltaron.`, 'alerta');
    pintarSubidas();
    if (!subiendo) subirSiguiente();
  }
  function pintarSubidas() {
    const caja = $('#mu-subidas');
    if (!cola.length) { poner(caja, false); return; }
    if (caja.hidden) poner(caja, true);
    const hechas = cola.filter((x) => x.estado === 'lista').length;
    const pendientes = cola.filter((x) => x.estado === 'espera' || x.estado === 'subiendo').length;
    $('#mu-subidas-titulo').textContent = pendientes ? `Subiendo ${hechas + 1} de ${cola.length}…` : `${hechas} ${hechas === 1 ? 'canción subida' : 'canciones subidas'}`;
    $('[data-cerrar-subidas]').hidden = !!pendientes;
    const ul = $('#mu-subidas-lista');
    cola.forEach((x) => {
      let li = ul.querySelector(`[data-sub="${x.id}"]`);
      if (!li) {
        li = document.createElement('li');
        li.dataset.sub = x.id;
        li.innerHTML = `<span class="mu-sub-icono">${icono('nota')}</span><span class="mu-sub-txt"><strong></strong><small></small><span class="mu-sub-barra"><i></i></span></span>`;
        ul.append(li);
      }
      li.className = `mu-sub ${x.estado}`;
      li.querySelector('strong').textContent = x.titulo || x.f.name;
      li.querySelector('small').textContent = x.estado === 'error' ? x.error : x.estado === 'lista' ? 'Lista' : x.estado === 'espera' ? 'En espera' : `${Math.round(x.p * 100)} % · ${peso(x.f.size)}`;
      li.querySelector('.mu-sub-barra i').style.transform = `scaleX(${x.estado === 'lista' ? 1 : x.p})`;
      if (x.portada) { const ic = li.querySelector('.mu-sub-icono'); if (!ic.querySelector('img')) ic.innerHTML = `<img src="${x.portada}" alt="">`; }
    });
  }
  $('[data-cerrar-subidas]').addEventListener('click', () => { cola.length = 0; $('#mu-subidas-lista').innerHTML = ''; pintarSubidas(); });

  async function subirSiguiente() {
    const x = cola.find((y) => y.estado === 'espera');
    if (!x) { subiendo = false; pintarSubidas(); return; }
    subiendo = true;
    x.estado = 'subiendo';
    try {
      if (x.f.size > DATOS.maxMb * 1024 * 1024) throw Object.assign(new Error(), { mensaje: `Muy pesada (máximo ${DATOS.maxMb} MB)` });
      const meta = await leerMeta(x.f);
      x.titulo = meta.titulo;
      x.portada = meta.portada;
      pintarSubidas();
      const ini = await api('POST', '/api/musica/subir', { nombre: x.f.name, tamano: x.f.size });
      const tam = ini.parte;
      const partes = Math.ceil(x.f.size / tam);
      for (let n = 0; n < partes; n++) {
        const trozo = x.f.slice(n * tam, Math.min(x.f.size, (n + 1) * tam));
        let intento = 0;
        for (;;) {
          const r = await fetch(`/api/musica/subir/${ini.id}/parte?n=${n}`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/octet-stream', 'X-CSRF-TOKEN': csrf }, body: trozo }).catch(() => null);
          if (r?.ok) break;
          if (r && r.status < 500 && r.status !== 429) { const j = await r.json().catch(() => ({})); throw Object.assign(new Error(), { mensaje: j.message || 'No se pudo subir' }); }
          if (++intento > 4) throw Object.assign(new Error(), { mensaje: 'Se cortó la conexión' });
          await new Promise((ok) => setTimeout(ok, 800 * intento));
        }
        x.p = (n + 1) / partes;
        pintarSubidas();
      }
      const r = await api('POST', `/api/musica/subir/${ini.id}/terminar`, { titulo: meta.titulo, artista: meta.artista, album: meta.album, duracion: meta.duracion, portada: meta.portada, lista: x.aLista });
      x.estado = 'lista';
      D.canciones.unshift(r.cancion);
      D.uso = r.uso;
      if (x.aLista) { const l = lista(x.aLista); if (l && !l.canciones.includes(r.cancion.id)) l.canciones.push(r.cancion.id); }
      pintarResumen();
      pintarListas();
      if (abierta) pintarDetalle();
      suave($('.mu-biblioteca'), pintarCanciones);
      pintarSonando();
      const fila = document.querySelector(`.mu-biblioteca .mu-fila[data-id="${r.cancion.id}"]`);
      if (fila) reanimar(fila, 'nueva');
    } catch (er) {
      x.estado = 'error';
      x.error = er.mensaje || 'No se pudo subir';
    }
    pintarSubidas();
    subirSiguiente();
  }

  document.addEventListener('change', (e) => {
    const inp = e.target.closest('#mu-archivos, [data-archivos]');
    if (!inp || !inp.files.length) return;
    agregarArchivos(inp.files, inp.dataset.aLista ? +inp.dataset.aLista : null);
    inp.value = '';
  });
  // Arrastrar archivos a la pantalla
  let arrastre = 0;
  addEventListener('dragenter', (e) => { if (![...e.dataTransfer.types].includes('Files')) return; arrastre++; document.body.classList.add('mu-soltando'); });
  addEventListener('dragleave', () => { if (--arrastre <= 0) { arrastre = 0; document.body.classList.remove('mu-soltando'); } });
  addEventListener('dragover', (e) => { if ([...e.dataTransfer.types].includes('Files')) e.preventDefault(); });
  addEventListener('drop', (e) => {
    if (!e.dataTransfer.files.length) return;
    e.preventDefault();
    arrastre = 0;
    document.body.classList.remove('mu-soltando');
    agregarArchivos(e.dataTransfer.files, abierta);
  });

  // ---------- Leer las etiquetas de la canción (ID3) ----------
  async function leerMeta(f) {
    const base = f.name.replace(/\.[^.]+$/, '').replace(/_/g, ' ').trim();
    let titulo = base;
    let artista = null;
    const m = base.match(/^(.+?)\s+[-–]\s+(.+)$/);
    if (m) { artista = m[1].replace(/^\d+[\s.-]+/, '').trim(); titulo = m[2].trim(); }
    const meta = { titulo, artista, album: null, portada: null, duracion: null };
    try { Object.assign(meta, Object.fromEntries(Object.entries(await id3(f)).filter(([, v]) => v))); } catch {}
    if (meta.portadaBlob) { meta.portada = await achicar(meta.portadaBlob).catch(() => null); delete meta.portadaBlob; }
    meta.duracion = await duracion(f);
    return meta;
  }
  function duracion(f) {
    return new Promise((ok) => {
      const a = document.createElement('audio');
      const url = URL.createObjectURL(f);
      const fin = (v) => { URL.revokeObjectURL(url); ok(v); };
      a.preload = 'metadata';
      a.onloadedmetadata = () => fin(Number.isFinite(a.duration) ? Math.round(a.duration) : null);
      a.onerror = () => fin(null);
      setTimeout(() => fin(null), 6000);
      a.src = url;
    });
  }
  async function id3(f) {
    const cab = new Uint8Array(await f.slice(0, 10).arrayBuffer());
    if (cab[0] !== 0x49 || cab[1] !== 0x44 || cab[2] !== 0x33) return {};
    const ver = cab[3];
    const tam = (cab[6] << 21) | (cab[7] << 14) | (cab[8] << 7) | cab[9];
    const b = new Uint8Array(await f.slice(10, 10 + Math.min(tam, 4 * 1024 * 1024)).arrayBuffer());
    const out = {};
    let p = 0;
    if (ver >= 3 && cab[5] & 0x40) { const ext = ver === 4 ? ((b[0] << 21) | (b[1] << 14) | (b[2] << 7) | b[3]) : ((b[0] << 24) | (b[1] << 16) | (b[2] << 8) | b[3]) + 4; p = ext; }
    const texto = (u, enc) => {
      if (enc === 0) return new TextDecoder('latin1').decode(u);
      if (enc === 3) return new TextDecoder('utf-8').decode(u);
      if (enc === 2) return new TextDecoder('utf-16be').decode(u);
      if (u[0] === 0xFE && u[1] === 0xFF) return new TextDecoder('utf-16be').decode(u.subarray(2));
      return new TextDecoder('utf-16le').decode(u[0] === 0xFF && u[1] === 0xFE ? u.subarray(2) : u);
    };
    const limpiar = (s) => s.replace(/\u0000+$/g, '').split('\u0000')[0].trim();
    const corto = ver === 2;
    while (p + (corto ? 6 : 10) <= b.length) {
      const id = String.fromCharCode(...b.subarray(p, p + (corto ? 3 : 4)));
      if (!/^[A-Z0-9]{3,4}$/.test(id)) break;
      let largo;
      if (corto) largo = (b[p + 3] << 16) | (b[p + 4] << 8) | b[p + 5];
      else if (ver === 4) largo = (b[p + 4] << 21) | (b[p + 5] << 14) | (b[p + 6] << 7) | b[p + 7];
      else largo = ((b[p + 4] << 24) >>> 0) + (b[p + 5] << 16) + (b[p + 6] << 8) + b[p + 7];
      const ini = p + (corto ? 6 : 10);
      const d = b.subarray(ini, ini + largo);
      if (largo <= 0 || ini + largo > b.length) break;
      const clave = { TIT2: 'titulo', TT2: 'titulo', TPE1: 'artista', TP1: 'artista', TALB: 'album', TAL: 'album' }[id];
      if (clave) out[clave] = limpiar(texto(d.subarray(1), d[0])) || null;
      if ((id === 'APIC' || id === 'PIC') && !out.portadaBlob) {
        const enc = d[0];
        let k = 1;
        let mime;
        if (corto) { mime = { JPG: 'image/jpeg', PNG: 'image/png' }[String.fromCharCode(...d.subarray(1, 4))] || 'image/jpeg'; k = 4; }
        else { const fin = d.indexOf(0, 1); mime = new TextDecoder('latin1').decode(d.subarray(1, fin)) || 'image/jpeg'; k = fin + 1; }
        k++; // tipo de imagen
        if (enc === 1 || enc === 2) { while (k + 1 < d.length && !(d[k] === 0 && d[k + 1] === 0)) k += 2; k += 2; } else { while (k < d.length && d[k] !== 0) k++; k++; }
        if (!mime.includes('/')) mime = `image/${mime.toLowerCase() === 'jpg' ? 'jpeg' : mime.toLowerCase()}`;
        out.portadaBlob = new Blob([d.subarray(k)], { type: mime });
      }
      p = ini + largo;
    }
    return out;
  }
  // Portada cuadrada de 300 px en JPEG (liviana)
  async function achicar(blob) {
    const img = await createImageBitmap(blob);
    const lado = Math.min(img.width, img.height);
    const c = document.createElement('canvas');
    c.width = c.height = Math.min(300, lado);
    c.getContext('2d').drawImage(img, (img.width - lado) / 2, (img.height - lado) / 2, lado, lado, 0, 0, c.width, c.height);
    img.close?.();
    return c.toDataURL('image/jpeg', 0.82);
  }

  addEventListener('mr-sincronizado', () => cargar()); // se subió lo hecho sin internet (sin-red.js)

  // ---------- Oírlas sin internet ----------
  const F = window.MROff?.canciones;
  const fuera = $('#mu-fuera');
  let bajando = false;
  function pintarFuera() {
    if (!D || !F) return;
    const faltan = D.canciones.filter((c) => !F.tiene(c.id));
    const n = D.canciones.length - faltan.length;
    const sin = !MROff.enLinea;
    poner(fuera, D.canciones.length > 0);
    $('#mu-fuera-txt').textContent = !faltan.length ? 'Todas están guardadas en este dispositivo.'
      : `${n} de ${D.canciones.length} guardadas en este dispositivo.${n ? '' : ' Las que oyes se guardan solas.'}`;
    fuera.style.setProperty('--p', D.canciones.length ? n / D.canciones.length : 0);
    const b = $('[data-bajar-todo]');
    b.hidden = !faltan.length || sin;
    b.textContent = bajando ? 'Parar' : `Descargar${faltan.length ? ` (${peso(faltan.reduce((a, c) => a + (c.tamano || 0), 0))})` : ''}`;
    $$('.mu-fila').forEach((f) => { const si = F.tiene(f.dataset.id); f.classList.toggle('guardada', si); f.classList.toggle('sin-copia', sin && !si); });
  }
  $('[data-bajar-todo]').addEventListener('click', async () => {
    if (bajando) { bajando = false; return pintarFuera(); }
    bajando = true;
    navigator.storage?.persist?.(); // que el navegador no las borre para hacer espacio
    pintarFuera();
    try {
      for (const c of [...D.canciones]) { if (!bajando) break; await F.guardar(c); }
      if (bajando) avisar('Listo, ya suenan sin internet', 'fiesta');
    } catch (e) { avisar(e.lleno ? e.message : 'Se cortó la descarga. Sigue cuando quieras.', 'alerta'); }
    bajando = false;
    pintarFuera();
  });
  // Las que se borraron desde otro dispositivo no siguen ocupando espacio en este
  const alCargar = () => { if (D && MROff.enLinea) F.leer().then((s) => s.forEach((id) => { if (!D.canciones.some((c) => c.id === id)) F.quitar(id); })).catch(() => {}); };
  if (F) setTimeout(alCargar, 6000);
  window.MRNav?.alSalir(() => { bajando = false; });
  addEventListener('mr-canciones', pintarFuera);
  addEventListener('mr-red', pintarFuera);

  cargar();
})();
