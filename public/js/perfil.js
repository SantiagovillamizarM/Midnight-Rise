// Mi perfil: nombre, @usuario (con revisión en vivo), frase, portada, foto con recorte,
// correo, contraseña, sesiones abiertas, ajustes de la app, descargar datos y borrar la cuenta.
(() => {
  const DATOS = JSON.parse(document.getElementById('datos-pf').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const raiz = $('.pf');
  let P = DATOS.perfil;

  // ---------- Servidor ----------
  async function api(metodo, url, cuerpo) {
    const esForm = cuerpo instanceof FormData;
    const r = await fetch(url, {
      method: metodo, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(esForm || !cuerpo ? {} : { 'Content-Type': 'application/json' }) },
      body: esForm ? cuerpo : cuerpo ? JSON.stringify(cuerpo) : undefined,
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
    const a = el.animate([{ height: `${antes}px` }, { height: `${despues}px` }], { duration: 360, easing: 'cubic-bezier(.2,.8,.2,1)' });
    a.id = 'alto';
    a.onfinish = a.oncancel = () => { el.style.overflow = ''; };
  }
  const reanimar = (el, clase) => { if (!el) return; el.classList.remove(clase); void el.offsetWidth; el.classList.add(clase); };
  const poner = (el, si) => (window.MRDespliegue ? MRDespliegue.poner(el, si) : (el.hidden = !si));
  function avisar(texto, tipo = '') {
    document.querySelector('.pf-toast')?.remove();
    const t = document.createElement('div');
    t.className = `pf-toast ${tipo}`;
    t.setAttribute('role', 'status');
    t.innerHTML = `${icono(tipo === 'alerta' ? 'alerta' : 'chulo')}<span>${escapar(texto)}</span>`;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 300); }, tipo ? 3400 : 2200);
  }
  function cargando(btn, si) {
    if (!btn) return;
    btn.disabled = si;
    btn.classList.toggle('esperando', si);
  }

  // ---------- Tarjeta de perfil (cabecera, vista previa y menú de la cuenta) ----------
  const fechaLarga = (iso) => new Date(iso).toLocaleDateString('es-CO', { month: 'long', year: 'numeric' });
  // Colores de la portada: los de la lista vienen en sus miniaturas; "a tu gusto" se aclara/oscurece igual que en Perfil::colores
  const mezclar = (c, con, f) => '#' + [1, 3, 5].map((i) => { const a = parseInt(c.slice(i, i + 2), 16); const b = parseInt(con.slice(i, i + 2), 16); return Math.round(a + (b - a) * f).toString(16).padStart(2, '0'); }).join('');
  function coloresDe(k) {
    if (/^#[0-9a-f]{6}$/i.test(k)) return [mezclar(k.toLowerCase(), '#ffffff', 0.22), mezclar(k.toLowerCase(), '#000000', 0.38)];
    const t = $(`.pf-op-color[data-clave="${k}"]`) ?? $('.pf-op-color[data-clave="noche"]');
    return [t.dataset.pa, t.dataset.pb];
  }
  // Las miniaturas del editor traen el dibujo de cada efecto: se copia
  const clonarEfecto = (k) => $(`[data-efecto="${k}"]`)?.innerHTML ?? '';

  function pintarFoto(el, url, inicial = P.inicial) {
    if (!el) return;
    const img = el.querySelector('img');
    el.querySelector('b').textContent = inicial;
    if ((img?.getAttribute('src') ?? null) === (url ?? null)) return;
    img?.remove();
    if (url) {
      const n = new Image();
      n.alt = '';
      n.referrerPolicy = 'no-referrer';
      n.onerror = () => n.remove();
      n.src = url;
      el.querySelector('b').after(n);
    }
    reanimar(el, 'cambia');
  }
  function fundir(caja, html) {
    if (quieto.matches) { caja.innerHTML = html; return; }
    const vieja = document.createElement('div');
    vieja.className = 'tj-portada-vieja';
    vieja.append(...caja.childNodes);
    caja.innerHTML = html;
    caja.append(vieja);
    vieja.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 600, easing: 'ease-out' }).onfinish = () => vieja.remove();
  }
  function pintarTarjeta(tj, v) {
    const e = v.estilo;
    tj.classList.toggle('con-tema', !!e.tema);
    if (e.tema) ['--h1', '--h2', '--s'].forEach((p, i) => tj.style.setProperty(p, e.tema[i]));
    else ['--h1', '--h2', '--s'].forEach((p) => tj.style.removeProperty(p));
    const port = $('[data-t-portada]', tj);
    const llave = v.portada === 'propia' ? `propia:${v.banner}` : v.portada;
    const antes = port.dataset.tPortada ?? '';
    if (antes !== llave && (v.portada !== 'propia' || v.banner)) {
      port.dataset.tPortada = llave;
      if (v.portada === 'propia') fundir(port, `<img class="tj-banner" src="${escapar(v.banner)}" alt="">`);
      else {
        // El degradado cambia suave (--pa/--pb son colores animables); si había imagen, se desvanece
        const [a, b] = coloresDe(v.portada);
        port.style.setProperty('--pa', a);
        port.style.setProperty('--pb', b);
        if (antes.startsWith('propia:')) fundir(port, '');
      }
    }
    pintarFoto($('[data-t-avatar]', tj), v.foto, v.inicial);
    const n = $('[data-t-nombre]', tj);
    const clase = `tj-nombre nf-${e.fuente} ne-${e.nombre}`;
    if (n.textContent !== v.nombre) n.textContent = v.nombre;
    if (n.className.replace(/ ?cambia/, '') !== clase) { n.className = clase; reanimar(n, 'cambia'); }
    const u = $('[data-t-usuario]', tj);
    u.textContent = v.usuario ? `@${v.usuario}` : 'Sin nombre de usuario';
    u.classList.toggle('sin', !v.usuario);
    const pr = $('[data-t-pron]', tj);
    pr.textContent = v.pronombres ?? '';
    pr.hidden = !v.pronombres;
    const est = $('[data-t-estado]', tj);
    $('[data-t-emoji]', est).textContent = v.estado.emoji ?? '';
    $('[data-t-texto]', est).textContent = v.estado.texto ?? '';
    const sob = $('[data-t-sobre]', tj);
    $('[data-t-bio]', sob).textContent = v.bio ?? '';
    const hayE = !!(v.estado.emoji || v.estado.texto);
    if (hayE === est.hidden || !!v.bio === sob.hidden) suave(tj, () => { est.hidden = !hayE; sob.hidden = !v.bio; });
    const ef = $('[data-t-efecto]', tj);
    if (ef.dataset.tEfecto !== e.efecto) { ef.dataset.tEfecto = e.efecto; ef.innerHTML = clonarEfecto(e.efecto); }
    const d = $('[data-t-desde]', tj);
    if (v.desde) d.textContent = `En Midnight Rise desde ${fechaLarga(v.desde)}`;
  }
  // Lo guardado: menú de la cuenta, barra lateral y avatar del celular
  const subtitulo = (v) => (v.estado.emoji || v.estado.texto ? `${v.estado.emoji ?? ''} ${v.estado.texto ?? ''}`.trim() : v.usuario ? `@${v.usuario}` : v.correo);
  function pintarGuardado() {
    $$('#menu-cuenta [data-tarjeta]').forEach((tj) => pintarTarjeta(tj, P));
    $$('[data-yo-nombre]').forEach((x) => { x.textContent = P.nombre; });
    $$('[data-yo-sub]').forEach((x) => { x.textContent = subtitulo(P); });
    $$('[data-avatar]').forEach((x) => pintarFoto(x, P.foto));
  }
  // Lo que estás editando: cabecera y vista previa, en vivo
  let pintando = 0;
  function pintarVista() {
    cancelAnimationFrame(pintando);
    pintando = requestAnimationFrame(() => {
      const v = vista();
      $$('.pf [data-tarjeta]').forEach((tj) => pintarTarjeta(tj, v));
      const t = v.estilo.tema ?? [232, 240, 70];
      ['--h1', '--h2', '--s'].forEach((p, i) => raiz.style.setProperty(p, t[i]));
    });
  }

  // ---------- Pestañas ----------
  const tabs = $$('[data-tab]');
  const paneles = $('#pf-paneles');
  function moverMarca() {
    const t = $('[data-tab][aria-selected="true"]');
    const m = $('.pf-tabs-marca');
    m.style.setProperty('--x', `${t.offsetLeft}px`);
    m.style.setProperty('--w', `${t.offsetWidth}px`);
  }
  function irA(nombre, animar = true) {
    const tab = tabs.find((t) => t.dataset.tab === nombre) ?? tabs[0];
    const actual = $('.pf-panel:not([hidden])');
    const nuevo = $(`.pf-panel[data-panel="${tab.dataset.tab}"]`);
    tabs.forEach((t) => t.setAttribute('aria-selected', String(t === tab)));
    moverMarca();
    if (actual === nuevo) return;
    if (actual?.dataset.panel === 'perfil' && hayCambios()) reanimar(barra, 'tiembla');
    const izq = tabs.indexOf(tab) < tabs.findIndex((t) => t.dataset.tab === actual?.dataset.panel);
    suave(paneles, () => {
      if (actual) actual.hidden = true;
      nuevo.hidden = false;
    });
    if (animar && !quieto.matches) nuevo.animate([{ opacity: 0, transform: `translateX(${izq ? -18 : 18}px)` }, { opacity: 1, transform: 'none' }], { duration: 360, easing: 'cubic-bezier(.2,.8,.2,1)' });
    history.replaceState(null, '', tab.dataset.tab === 'perfil' ? location.pathname : `#${tab.dataset.tab}`);
    if (tab.dataset.tab === 'seguridad') pintarSesiones();
  }
  tabs.forEach((t) => t.addEventListener('click', () => irA(t.dataset.tab)));
  $('.pf-tabs').addEventListener('keydown', (e) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
    const i = tabs.findIndex((t) => t.getAttribute('aria-selected') === 'true');
    const s = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
    s.focus();
    irA(s.dataset.tab);
  });
  addEventListener('resize', moverMarca, { passive: true });
  raiz.addEventListener('click', (e) => {
    const b = e.target.closest('[data-ir]');
    if (!b) return;
    irA(b.dataset.ir);
    if (b.dataset.enfocar === 'portada') {
      const f = $('#pf-portadas');
      setTimeout(() => f.scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'center' }), 50);
      reanimar(f, 'resalta');
    }
  });

  // ---------- Editor del perfil ----------
  const form = $('#pf-form');
  const campo = (n) => form.elements[n];
  const radio = (n) => form.querySelector(`[name="${n}"]:checked`)?.value ?? null;
  const barra = $('#pf-barra');
  const guardar = $('[data-guardar]', barra);
  let usuarioOk = true;
  const limpiarU = (u) => String(u ?? '').trim().replace(/^@+/, '').toLowerCase();
  const limpiarT = (t) => String(t ?? '').replace(/\s+/g, ' ').trim() || null;

  function temaForm() {
    if ((radio('tema_clave') ?? 'ninguno') === 'ninguno') return null;
    return [+campo('h1').value, +campo('h2').value, +campo('s').value];
  }
  function valores() {
    return {
      nombre: limpiarT(campo('nombre').value) ?? '', usuario: limpiarU(campo('usuario').value) || null, pronombres: limpiarT(campo('pronombres').value),
      bio: campo('bio').value.trim() || null, estado_emoji: campo('estado_emoji').value || null, estado_texto: limpiarT(campo('estado_texto').value),
      portada: radio('portada') === 'color' ? $('#pf-color').value.toLowerCase() : radio('portada') ?? 'noche', tema: temaForm(), efecto: radio('efecto'), fuente: radio('fuente'), estilo_nombre: radio('estilo_nombre'),
    };
  }
  const guardados = () => ({
    nombre: P.nombre, usuario: P.usuario ?? null, pronombres: P.pronombres ?? null, bio: P.bio ?? null, estado_emoji: P.estado.emoji ?? null, estado_texto: P.estado.texto ?? null,
    portada: P.portada, tema: P.estilo.tema, efecto: P.estilo.efecto, fuente: P.estilo.fuente, estilo_nombre: P.estilo.nombre,
  });
  function cambios() {
    const v = valores();
    const g = guardados();
    return Object.fromEntries(Object.keys(v).filter((k) => JSON.stringify(v[k]) !== JSON.stringify(g[k])).map((k) => [k, v[k]]));
  }
  const hayCambios = () => Object.keys(cambios()).length > 0;
  function vista() {
    const v = valores();
    return {
      ...P, nombre: v.nombre || P.nombre, usuario: v.usuario, pronombres: v.pronombres, bio: v.bio, estado: { emoji: v.estado_emoji, texto: v.estado_texto },
      portada: v.portada, estilo: { tema: v.tema, efecto: v.efecto, fuente: v.fuente, nombre: v.estilo_nombre },
    };
  }
  function ponerBarra(si) {
    if (si === !barra.hidden && !barra.classList.contains('sale')) return;
    if (si) { barra.classList.remove('sale'); barra.hidden = false; return; }
    if (quieto.matches) { barra.hidden = true; return; }
    barra.classList.add('sale');
    setTimeout(() => { if (barra.classList.contains('sale')) { barra.hidden = true; barra.classList.remove('sale'); } }, 260);
  }
  function revisarForm() {
    ponerBarra(hayCambios());
    guardar.disabled = !usuarioOk || !campo('nombre').value.trim();
    $('#pf-bio-n').textContent = `${campo('bio').value.length}/190`;
    $('#pf-emoji-btn').innerHTML = campo('estado_emoji').value ? `<span>${escapar(campo('estado_emoji').value)}</span>` : '<span class="nada">🙂</span>';
    $('[data-limpiar-estado]').hidden = !campo('estado_emoji').value && !campo('estado_texto').value;
    pintarVista();
  }
  function marcar(n, valor) { const r = form.querySelector(`[name="${n}"][value="${valor}"]`); if (r) r.checked = true; }
  function pintarMiColor() {
    const [a, b] = coloresDe($('#pf-color').value);
    const t = $('#pf-color-vista');
    t.style.setProperty('--pa', a);
    t.style.setProperty('--pb', b);
  }
  function marcarPortada(p) {
    if (/^#/.test(p)) { $('#pf-color').value = p; pintarMiColor(); marcar('portada', 'color'); } else marcar('portada', p);
  }
  function llenarForm() {
    campo('nombre').value = P.nombre;
    campo('usuario').value = P.usuario ?? '';
    campo('pronombres').value = P.pronombres ?? '';
    campo('bio').value = P.bio ?? '';
    campo('estado_emoji').value = P.estado.emoji ?? '';
    campo('estado_texto').value = P.estado.texto ?? '';
    marcarPortada(P.portada);
    const e = P.estilo;
    marcar('efecto', e.efecto);
    marcar('fuente', e.fuente);
    marcar('estilo_nombre', e.nombre);
    if (e.tema) { [campo('h1').value, campo('h2').value, campo('s').value] = e.tema; }
    marcar('tema_clave', e.tema ? temaDe(e.tema) : 'ninguno');
    ponerTonos();
    usuarioOk = true;
    estadoUsuario('', P.usuario ? '' : null);
    revisarForm();
  }
  form.addEventListener('input', revisarForm);
  form.addEventListener('change', revisarForm);
  barra.querySelector('[data-deshacer]').addEventListener('click', () => { llenarForm(); $('[data-error]', form).hidden = true; });
  addEventListener('beforeunload', (e) => { if (hayCambios()) { e.preventDefault(); e.returnValue = ''; } });

  // Tema: un color de la lista o a tu gusto (tono principal, tono de fondo, intensidad)
  const temas = $$('[name=tema_clave][data-tema]').map((r) => [r.value, r.dataset.tema]);
  const temaDe = (t) => temas.find(([, v]) => v === t.join(','))?.[0] ?? 'propio';
  function ponerTonos() {
    const caja = $('#pf-tonos');
    const si = radio('tema_clave') !== 'ninguno';
    if (si === caja.hidden) poner(caja, si);
  }
  form.addEventListener('change', (e) => {
    if (e.target.name !== 'tema_clave') return;
    if (e.target.dataset.tema) { [campo('h1').value, campo('h2').value, campo('s').value] = e.target.dataset.tema.split(','); }
    ponerTonos();
    revisarForm();
  });
  ['h1', 'h2', 's'].forEach((n) => campo(n).addEventListener('input', () => { marcar('tema_clave', temaDe(temaForm() ?? [campo('h1').value, campo('h2').value, campo('s').value].map(Number))); }));

  // ---------- Selector de color propio (para la portada "a tu gusto") ----------
  const paleta = $('#pf-paleta');
  const sv = $('[data-p-sv]', paleta);
  const tono = $('[data-p-tono]', paleta);
  const hexIn = $('[data-p-hex]', paleta);
  let hsv = [250, 0.56, 0.96];
  const hsvAHex = ([h, s, v]) => {
    const f = (n) => { const k = (n + h / 60) % 6; return v - v * s * Math.max(0, Math.min(k, 4 - k, 1)); };
    return '#' + [f(5), f(3), f(1)].map((x) => Math.round(x * 255).toString(16).padStart(2, '0')).join('');
  };
  const hexAHsv = (hex) => {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
    const max = Math.max(r, g, b);
    const d = max - Math.min(r, g, b);
    let h = 0;
    if (d) h = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
    return [(h * 60 + 360) % 360, max ? d / max : 0, max];
  };
  function pintarPaleta(escribirHex = true) {
    const hex = hsvAHex(hsv);
    paleta.style.setProperty('--tono', `hsl(${hsv[0]} 100% 50%)`);
    paleta.style.setProperty('--color', hex);
    const [a, b] = coloresDe(hex);
    paleta.style.setProperty('--pa', a);
    paleta.style.setProperty('--pb', b);
    $('[data-p-sv-punto]', paleta).style.cssText = `left:${hsv[1] * 100}%;top:${(1 - hsv[2]) * 100}%`;
    $('[data-p-tono-punto]', paleta).style.left = `${(hsv[0] / 360) * 100}%`;
    sv.setAttribute('aria-valuetext', `Saturación ${Math.round(hsv[1] * 100)}%, brillo ${Math.round(hsv[2] * 100)}%`);
    tono.setAttribute('aria-valuenow', String(Math.round(hsv[0])));
    if (escribirHex) hexIn.value = hex.slice(1);
    $$('[data-p-sug]', paleta).forEach((x) => x.classList.toggle('activo', x.dataset.pSug === hex));
  }
  // Aplica el color a la portada en vivo
  function usarColor() {
    $('#pf-color').value = hsvAHex(hsv);
    pintarMiColor();
    marcar('portada', 'color');
    revisarForm();
  }
  function abrirPaleta() {
    if (!paleta.hidden) return;
    hsv = hexAHsv($('#pf-color').value);
    pintarPaleta();
    paleta.hidden = false;
    // Debajo de "A tu gusto", sin salirse del bloque
    const caja = $('#pf-portadas').getBoundingClientRect();
    const t = $('#pf-color-vista').getBoundingClientRect();
    const ancho = paleta.offsetWidth;
    paleta.style.left = `${Math.max(12, Math.min(t.left - caja.left + t.width / 2 - ancho / 2, caja.width - ancho - 12))}px`;
    paleta.style.top = `${t.bottom - caja.top + 8}px`;
    if (!quieto.matches) paleta.animate([{ opacity: 0, transform: 'translateY(-8px) scale(.96)' }, { opacity: 1, transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.2,.8,.2,1)' });
    // Si no cabe en pantalla (celular), la página baja suave hasta mostrarlo entero
    requestAnimationFrame(() => paleta.scrollIntoView({ block: 'nearest', behavior: quieto.matches ? 'auto' : 'smooth' }));
  }
  function cerrarPaleta() {
    if (paleta.hidden) return;
    if (quieto.matches) { paleta.hidden = true; return; }
    paleta.animate([{ opacity: 1 }, { opacity: 0, transform: 'translateY(-6px) scale(.98)' }], { duration: 160, easing: 'ease-in' }).onfinish = () => { paleta.hidden = true; };
  }
  $('.pf-op-mio').addEventListener('click', () => setTimeout(abrirPaleta));
  $('.pf-op-mio > input').addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); marcar('portada', 'color'); revisarForm(); abrirPaleta(); sv.focus(); } });
  // Arrastrar en el cuadro y en la barra de tono
  function arrastre(el, mover) {
    el.addEventListener('pointerdown', (e) => {
      e.preventDefault();
      el.setPointerCapture(e.pointerId);
      el.classList.add('agarrado');
      const paso = (ev) => { const r = el.getBoundingClientRect(); mover(Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)), Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height))); pintarPaleta(); usarColor(); };
      paso(e);
      const soltar = () => { el.classList.remove('agarrado'); el.removeEventListener('pointermove', paso); };
      el.addEventListener('pointermove', paso);
      el.addEventListener('pointerup', soltar, { once: true });
      el.addEventListener('pointercancel', soltar, { once: true });
      el.focus({ preventScroll: true });
    });
  }
  arrastre(sv, (x, y) => { hsv[1] = x; hsv[2] = 1 - y; });
  arrastre(tono, (x) => { hsv[0] = Math.min(359.9, x * 360); });
  // Con el teclado: flechas (con Shift, pasos más grandes)
  const teclas = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] };
  sv.addEventListener('keydown', (e) => {
    const t = teclas[e.key];
    if (!t) return;
    e.preventDefault();
    const p = e.shiftKey ? 0.1 : 0.02;
    hsv[1] = Math.min(1, Math.max(0, hsv[1] + t[0] * p));
    hsv[2] = Math.min(1, Math.max(0, hsv[2] + t[1] * p));
    pintarPaleta(); usarColor();
  });
  tono.addEventListener('keydown', (e) => {
    const t = teclas[e.key];
    if (!t) return;
    e.preventDefault();
    hsv[0] = (hsv[0] + (t[0] || t[1]) * (e.shiftKey ? 20 : 4) + 360) % 360;
    pintarPaleta(); usarColor();
  });
  hexIn.addEventListener('input', () => {
    const v = hexIn.value.replace(/[^0-9a-f]/gi, '').slice(0, 6);
    if (v !== hexIn.value) hexIn.value = v;
    const corto = /^[0-9a-f]{3}$/i.test(v) ? v.replace(/./g, '$&$&') : v;
    if (/^[0-9a-f]{6}$/i.test(corto)) { hsv = hexAHsv(`#${corto.toLowerCase()}`); pintarPaleta(false); usarColor(); }
  });
  hexIn.addEventListener('blur', () => pintarPaleta());
  hexIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); pintarPaleta(); cerrarPaleta(); } });
  paleta.addEventListener('click', (e) => {
    const s = e.target.closest('[data-p-sug]');
    if (s) { hsv = hexAHsv(s.dataset.pSug); pintarPaleta(); usarColor(); reanimar(s, 'cambia'); }
    if (e.target.closest('[data-p-listo], [data-p-cerrar]')) cerrarPaleta();
  });
  // Cuentagotas (solo donde el navegador lo permite)
  const gotero = $('[data-p-gotero]', paleta);
  if ('EyeDropper' in window) {
    gotero.hidden = false;
    gotero.addEventListener('click', async () => {
      try { const { sRGBHex } = await new window.EyeDropper().open(); hsv = hexAHsv(sRGBHex.toLowerCase()); pintarPaleta(); usarColor(); } catch { /* lo canceló */ }
    });
  }
  document.addEventListener('pointerdown', (e) => { if (!paleta.hidden && !e.target.closest('#pf-paleta, .pf-op-mio')) cerrarPaleta(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !paleta.hidden) { cerrarPaleta(); $('.pf-op-mio > input').focus(); } });
  form.addEventListener('change', (e) => { if (e.target.name === 'portada' && e.target.value !== 'color') cerrarPaleta(); });

  // Estado: emoji + texto
  const emojiBtn = $('#pf-emoji-btn');
  const emojis = $('#pf-emojis');
  function ponerEmojis(si) {
    emojiBtn.setAttribute('aria-expanded', String(si));
    if (si === !emojis.hidden) return;
    if (si) { emojis.hidden = false; if (!quieto.matches) emojis.animate([{ opacity: 0, transform: 'translateY(-6px) scale(.97)' }, { opacity: 1, transform: 'none' }], { duration: 220, easing: 'cubic-bezier(.2,.8,.2,1)' }); return; }
    if (quieto.matches) { emojis.hidden = true; return; }
    emojis.animate([{ opacity: 1 }, { opacity: 0, transform: 'translateY(-4px)' }], { duration: 150 }).onfinish = () => { emojis.hidden = true; };
  }
  emojiBtn.addEventListener('click', () => ponerEmojis(emojis.hidden));
  emojis.addEventListener('click', (e) => {
    const b = e.target.closest('[data-emoji]');
    if (!b) return;
    campo('estado_emoji').value = b.dataset.emoji;
    ponerEmojis(false);
    revisarForm();
    campo('estado_texto').focus();
  });
  document.addEventListener('click', (e) => { if (!emojis.hidden && !e.target.closest('.pf-estado-caja')) ponerEmojis(false); });
  $('[data-limpiar-estado]').addEventListener('click', () => { campo('estado_emoji').value = ''; campo('estado_texto').value = ''; revisarForm(); });

  // @usuario: revisa en vivo si está libre
  const uEstado = $('#pf-u-estado');
  const uAyuda = $('#pf-u-ayuda');
  const AYUDA = uAyuda.textContent;
  function estadoUsuario(estado, texto) {
    uEstado.dataset.e = estado;
    uEstado.innerHTML = estado === 'ok' ? icono('chulo') : estado === 'mal' ? icono('cerrar') : estado === 'mira' ? '<span></span>' : '';
    uAyuda.textContent = texto ?? AYUDA;
    uAyuda.classList.toggle('mal', estado === 'mal');
    uAyuda.classList.toggle('ok', estado === 'ok');
  }
  let uReloj = 0;
  let uPedido = 0;
  campo('usuario').addEventListener('input', () => {
    const el = campo('usuario');
    const limpio = el.value.replace(/^@+/, '').toLowerCase().replace(/[^a-z0-9._]/g, '');
    if (limpio !== el.value) { const p = el.selectionStart; el.value = limpio; el.setSelectionRange(p - 1, p - 1); }
    clearTimeout(uReloj);
    const u = limpiarU(el.value);
    if (!u || u === P.usuario) { usuarioOk = true; estadoUsuario('', u ? 'Es tu nombre de usuario actual.' : null); return revisarForm(); }
    usuarioOk = false;
    estadoUsuario('mira', 'Revisando…');
    revisarForm();
    uReloj = setTimeout(async () => {
      const n = ++uPedido;
      try {
        const r = await api('GET', `/api/perfil/usuario-libre?u=${encodeURIComponent(u)}`);
        if (n !== uPedido) return;
        usuarioOk = r.libre;
        estadoUsuario(r.libre ? 'ok' : 'mal', r.libre ? `@${r.usuario} está libre.` : r.motivo);
      } catch {
        if (n !== uPedido) return;
        estadoUsuario('', 'No se pudo revisar. Intenta de nuevo.');
      }
      revisarForm();
    }, 380);
  });
  function pintarSugerencias() {
    const caja = $('#pf-sugerencias');
    const hay = !P.usuario && P.sugerencias?.length;
    if (hay) caja.innerHTML = `<span>Ideas:</span>${P.sugerencias.map((s) => `<button type="button" data-sug="${escapar(s)}">@${escapar(s)}</button>`).join('')}`;
    if (!!hay === caja.hidden) poner(caja, !!hay);
  }
  $('#pf-sugerencias').addEventListener('click', (e) => {
    const b = e.target.closest('[data-sug]');
    if (!b) return;
    campo('usuario').value = b.dataset.sug;
    campo('usuario').dispatchEvent(new Event('input'));
    campo('usuario').focus();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const c = cambios();
    if (!Object.keys(c).length || guardar.disabled) return;
    const err = $('[data-error]', form);
    cargando(guardar, true);
    try {
      P = await api('PATCH', '/api/perfil', c);
      if (!err.hidden) suave(form, () => { err.hidden = true; });
      llenarForm();
      pintarGuardado();
      pintarSugerencias();
      avisar(c.usuario ? `Listo, ahora eres @${P.usuario}` : 'Perfil guardado');
    } catch (er) {
      suave(form, () => { err.textContent = er.mensaje; err.hidden = false; });
      reanimar(err, 'tiembla');
      reanimar(barra, 'tiembla');
    }
    cargando(guardar, false);
    revisarForm();
  });

  // Portada propia: imagen (se recorta a 1200 × 400) o GIF (se sube tal cual para que se mueva)
  $('#pf-portada-archivo').addEventListener('change', async (e) => {
    const f = e.target.files[0];
    e.target.value = '';
    if (!f) return;
    if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type)) return avisar('La portada debe ser JPG, PNG, WEBP o GIF.', 'alerta');
    if (f.type === 'image/gif') {
      if (f.size > 6 * 1024 * 1024) return avisar('El GIF pesa mucho (máximo 6 MB).', 'alerta');
      return subirPortada(f);
    }
    abrirRecorte(f, 'portada');
  });
  async function subirPortada(archivo, btn) {
    const fd = new FormData();
    fd.append('portada', archivo, archivo.name || 'portada.jpg');
    cargando(btn, true);
    if (!btn) avisar('Subiendo tu portada…');
    try {
      P = await api('POST', '/api/perfil/portada', fd);
      const op = $('#pf-op-propia');
      op.querySelector('img').src = P.banner;
      if (op.hidden) poner(op, true);
      marcar('portada', 'propia');
      pintarGuardado();
      revisarForm();
      cerrarDlg(dlgFoto);
      avisar('Portada lista');
    } catch (er) {
      if (btn) errorDlg($('[data-paso="recorte"]', dlgFoto), er); else avisar(er.mensaje, 'alerta');
    }
    cargando(btn, false);
  }
  $('[data-quitar-portada]').addEventListener('click', async (e) => {
    e.preventDefault();
    e.stopPropagation();
    try {
      const estaba = radio('portada') === 'propia';
      P = await api('DELETE', '/api/perfil/portada');
      poner($('#pf-op-propia'), false);
      if (estaba) marcarPortada(P.portada);
      pintarGuardado();
      revisarForm();
      avisar('Quitamos tu imagen de portada');
    } catch (er) { avisar(er.mensaje, 'alerta'); }
  });

  // ---------- Diálogos ----------
  function abrirDlg(dlg) {
    dlg.classList.remove('cerrando');
    dlg.querySelectorAll('[data-error]').forEach((x) => { x.hidden = true; });
    if (!dlg.open) dlg.showModal();
  }
  function cerrarDlg(dlg) {
    if (!dlg.open || dlg.classList.contains('cerrando')) return;
    if (quieto.matches) return dlg.close();
    dlg.classList.add('cerrando');
    setTimeout(() => { dlg.close(); dlg.classList.remove('cerrando'); }, 230);
  }
  $$('.pf-dlg').forEach((dlg) => {
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrarDlg(dlg); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-cerrar]')) cerrarDlg(dlg); });
  });
  function errorDlg(caja, er) {
    const p = caja.querySelector('[data-error]');
    suave(caja, () => { p.textContent = er.mensaje; p.hidden = false; });
    reanimar(p, 'tiembla');
  }
  // Mostrar / esconder contraseña
  raiz.addEventListener('click', (e) => {
    const b = e.target.closest('.pf-ver');
    if (!b) return;
    const i = b.previousElementSibling;
    const ver = i.type === 'password';
    i.type = ver ? 'text' : 'password';
    b.innerHTML = icono(ver ? 'ojo-no' : 'ojo');
    b.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
  });
  $$('[data-abrir]').forEach((b) => b.addEventListener('click', () => {
    const dlg = document.getElementById(b.dataset.abrir);
    const f = dlg.querySelector('form');
    f?.reset();
    f?.querySelectorAll('input[type=text]:not([name=confirmar]), .pf-clave input').forEach((i) => { if (i.closest('.pf-clave')) i.type = 'password'; });
    f?.querySelectorAll('.pf-ver').forEach((v) => { v.innerHTML = icono('ojo'); });
    prepararDlg(dlg);
    abrirDlg(dlg);
    setTimeout(() => dlg.querySelector('input:not([hidden]):not([type=hidden])')?.focus(), 60);
  }));
  function prepararDlg(dlg) {
    const clave = P.tieneContrasena;
    if (dlg.id === 'dlg-correo') {
      $$('[data-con-clave]', dlg).forEach((x) => { x.hidden = !clave; });
      $('[data-sin-clave]', dlg).hidden = clave;
      dlg.querySelector('[name=correo]').placeholder = P.correo;
    }
    if (dlg.id === 'dlg-clave') {
      $('[data-actual]', dlg).hidden = !clave;
      $('[data-crear]', dlg).hidden = clave;
      $('#dlg-clave-t').textContent = clave ? 'Cambiar contraseña' : 'Crear contraseña';
      pintarFuerza('');
    }
    if (dlg.id === 'dlg-borrar') {
      $('[data-actual]', dlg).hidden = !clave;
      $('button[type=submit]', dlg).disabled = true;
    }
  }

  // ---------- Seguridad ----------
  function pintarSeguridad() {
    $('#pf-correo').textContent = P.confirmarCorreo ? `${P.correo} · sin confirmar` : P.correo;
    $('#pf-confirmar').hidden = !P.confirmarCorreo;
    $('#pf-clave-txt').textContent = P.tieneContrasena ? 'Protege tu cuenta con una contraseña que no uses en otra parte.' : 'Aún no tienes: entras solo con Google.';
    $('#pf-clave-btn').textContent = P.tieneContrasena ? 'Cambiar' : 'Crear';
  }
  $('#dlg-correo form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const b = $('button[type=submit]', f);
    cargando(b, true);
    try {
      P = await api('PUT', '/api/perfil/correo', { correo: f.elements.correo.value, contrasena: f.elements.contrasena.value });
      pintarSeguridad();
      pintarGuardado();
      reanimar($('#pf-correo'), 'cambia');
      cerrarDlg(f.closest('dialog'));
      avisar(P.confirmarCorreo ? 'Correo actualizado. Te enviamos un código para confirmarlo' : 'Correo actualizado');
    } catch (er) { errorDlg(f, er); }
    cargando(b, false);
  });

  // Qué tan fuerte es la contraseña
  function pintarFuerza(v) {
    let n = 0;
    if (v.length >= 8) n++;
    if (v.length >= 12) n++;
    if (/[a-z]/.test(v) && /[A-Z]/.test(v)) n++;
    if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) n++;
    if (v.length < 8) n = Math.min(n, 1);
    const barra = $('#pf-fuerza');
    barra.dataset.n = v ? String(Math.max(1, n)) : '0';
    $('#pf-fuerza-txt').textContent = !v ? 'Mínimo 8 caracteres.' : v.length < 8 ? `Faltan ${8 - v.length} caracteres.` : ['Débil', 'Débil', 'Aceptable', 'Buena', 'Muy buena'][n];
  }
  $('#dlg-clave [name=nueva]').addEventListener('input', (e) => pintarFuerza(e.target.value));
  $('#dlg-clave form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const b = $('button[type=submit]', f);
    if (f.elements.nueva.value !== f.elements.nueva_confirmation.value) return errorDlg(f, { mensaje: 'Las contraseñas nuevas no coinciden.' });
    cargando(b, true);
    try {
      const creada = !P.tieneContrasena;
      const r = await api('PUT', '/api/perfil/contrasena', { actual: f.elements.actual.value || null, nueva: f.elements.nueva.value, nueva_confirmation: f.elements.nueva_confirmation.value });
      P = r;
      pintarSeguridad();
      cerrarDlg(f.closest('dialog'));
      avisar(creada ? 'Contraseña creada' : r.cerradas ? `Contraseña cambiada. Cerramos ${r.cerradas} ${r.cerradas === 1 ? 'sesión' : 'sesiones'} más.` : 'Contraseña cambiada');
      pintarSesiones(true);
    } catch (er) { errorDlg(f, er); }
    cargando(b, false);
  });
  // Sesiones abiertas
  const hace = (iso) => {
    const s = Math.max(0, (Date.now() - new Date(iso)) / 1000);
    if (s < 90) return 'activa ahora';
    if (s < 3600) return `hace ${Math.round(s / 60)} min`;
    if (s < 86400) return `hace ${Math.round(s / 3600)} h`;
    const d = Math.round(s / 86400);
    return d === 1 ? 'ayer' : `hace ${d} días`;
  };
  function pintarSesiones(animar) {
    const ul = $('#pf-sesiones');
    const lista = P.sesiones ?? [];
    const html = lista.length
      ? lista.map((s, i) => `<li class="pf-fila pf-sesion ${s.actual ? 'actual' : ''}" style="--n:${i}" data-id="${escapar(s.id)}">
          <span class="pf-fila-ic">${icono(s.dispositivo.tipo === 'pc' ? 'pc' : 'celular')}</span>
          <span class="pf-fila-txt"><strong>${escapar(s.dispositivo.nombre)}${s.actual ? '<em>Este dispositivo</em>' : ''}</strong><small>${escapar(hace(s.ultima))}${s.ip ? ` · ${escapar(s.ip)}` : ''}</small></span>
          ${s.actual ? '' : `<button type="button" class="pf-btn chico" data-cerrar-sesion>Cerrar</button>`}
        </li>`).join('')
      : '<li class="pf-vacio">Solo tienes esta sesión.</li>';
    if (ul.dataset.html === html) return;
    ul.dataset.html = html;
    const cambiar = () => { ul.innerHTML = html; };
    animar === false ? cambiar() : suave(ul, cambiar);
    const otras = lista.filter((s) => !s.actual).length;
    const b = $('[data-cerrar-otras]');
    b.hidden = otras < 1;
    b.textContent = otras > 1 ? `Cerrar las otras ${otras}` : 'Cerrar la otra';
  }
  $('#pf-sesiones').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-cerrar-sesion]');
    if (!b) return;
    const li = b.closest('li');
    cargando(b, true);
    try {
      const r = await api('DELETE', `/api/perfil/sesiones/${encodeURIComponent(li.dataset.id)}`);
      await salirFila(li);
      P.sesiones = r.sesiones;
      pintarSesiones();
      avisar('Sesión cerrada');
    } catch (er) { cargando(b, false); avisar(er.mensaje, 'alerta'); }
  });
  $('[data-cerrar-otras]').addEventListener('click', async (e) => {
    const b = e.currentTarget;
    cargando(b, true);
    try {
      const r = await api('DELETE', '/api/perfil/sesiones');
      await Promise.all($$('.pf-sesion:not(.actual)').map(salirFila));
      P.sesiones = r.sesiones;
      pintarSesiones();
      avisar(r.cerradas ? `Listo: cerramos ${r.cerradas} ${r.cerradas === 1 ? 'sesión' : 'sesiones'}` : 'No había otras sesiones');
    } catch (er) { avisar(er.mensaje, 'alerta'); }
    cargando(b, false);
  });
  function salirFila(li) {
    if (quieto.matches) return Promise.resolve();
    return li.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(24px)' }], { duration: 240, easing: 'ease-in', fill: 'forwards' }).finished.catch(() => {});
  }

  // ---------- Foto ----------
  const dlgFoto = $('#dlg-foto');
  const paso = (n) => {
    const caja = $('.pf-dlg-cuerpo', dlgFoto);
    suave(caja, () => { $$('[data-paso]', dlgFoto).forEach((x) => { x.hidden = x.dataset.paso !== n; }); });
    const v = $(`[data-paso="${n}"]`, dlgFoto);
    if (!quieto.matches) v.animate([{ opacity: 0, transform: 'scale(.97)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' });
  };
  function pintarMenuFoto() {
    const g = $('#pf-foto-grande');
    g.innerHTML = `<b>${escapar(P.inicial)}</b>${P.foto ? `<img src="${escapar(P.foto)}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}`;
    $('[data-foto-google]', dlgFoto).hidden = !(P.fotoGoogle && (P.fotoPropia || !P.foto));
    $('[data-foto-quitar]', dlgFoto).hidden = !P.foto;
  }
  raiz.addEventListener('click', (e) => {
    if (!e.target.closest('[data-abrir-foto]')) return;
    $('#dlg-foto-t').textContent = 'Foto de perfil';
    $('[data-foto-volver]', dlgFoto).hidden = false;
    pintarMenuFoto();
    $$('[data-paso]', dlgFoto).forEach((x) => { x.hidden = x.dataset.paso !== 'menu'; });
    abrirDlg(dlgFoto);
  });
  async function quitarFoto(modo, btn) {
    cargando(btn, true);
    try {
      P = await api('DELETE', '/api/perfil/foto', { modo });
      pintarGuardado();
      pintarVista();
      pintarMenuFoto();
      cerrarDlg(dlgFoto);
      avisar(modo === 'ninguna' ? 'Foto quitada' : 'Usando tu foto de Google');
    } catch (er) { avisar(er.mensaje, 'alerta'); }
    cargando(btn, false);
  }
  $('[data-foto-google]', dlgFoto).addEventListener('click', (e) => quitarFoto('google', e.currentTarget));
  $('[data-foto-quitar]', dlgFoto).addEventListener('click', (e) => quitarFoto('ninguna', e.currentTarget));

  // Recorte: arrastrar y acercar; sale un cuadrado de 512 px
  const lienzo = $('#pf-recorte canvas');
  const ctx = lienzo.getContext('2d');
  const zoom = $('#pf-zoom');
  const R = { img: null, x: 0, y: 0, z: 1 };
  const base = () => Math.max(lienzo.width / R.img.width, lienzo.height / R.img.height);
  function limitar() {
    const e = base() * R.z;
    const w = R.img.width * e;
    const h = R.img.height * e;
    R.x = Math.min(0, Math.max(lienzo.width - w, R.x));
    R.y = Math.min(0, Math.max(lienzo.height - h, R.y));
  }
  function dibujar() {
    if (!R.img) return;
    limitar();
    const e = base() * R.z;
    ctx.fillStyle = '#0c0d15';
    ctx.fillRect(0, 0, lienzo.width, lienzo.height);
    ctx.drawImage(R.img, R.x, R.y, R.img.width * e, R.img.height * e);
  }
  function acercar(z, cx = lienzo.width / 2, cy = lienzo.height / 2) {
    const antes = base() * R.z;
    R.z = Math.min(4, Math.max(1, z));
    const despues = base() * R.z;
    R.x = cx - ((cx - R.x) * despues) / antes;
    R.y = cy - ((cy - R.y) * despues) / antes;
    zoom.value = String(R.z);
    dibujar();
  }
  let modoRecorte = 'foto';
  async function abrirRecorte(f, modo) {
    if (f.size > 25 * 1024 * 1024) return avisar('Esa imagen es demasiado grande.', 'alerta');
    try {
      const img = await createImageBitmap(f, { imageOrientation: 'from-image' }).catch(() => new Promise((ok, mal) => { const i = new Image(); i.onload = () => ok(i); i.onerror = mal; i.src = URL.createObjectURL(f); }));
      const min = modo === 'foto' ? [64, 64] : [300, 100];
      if (img.width < min[0] || img.height < min[1]) return avisar(modo === 'foto' ? 'La foto es muy pequeña.' : 'La imagen es muy pequeña (mínimo 300 × 100).', 'alerta');
      modoRecorte = modo;
      [lienzo.width, lienzo.height] = modo === 'foto' ? [640, 640] : [1200, 400];
      caja.classList.toggle('ancha', modo !== 'foto');
      $('#dlg-foto-t').textContent = modo === 'foto' ? 'Foto de perfil' : 'Tu portada';
      $('[data-foto-volver]', dlgFoto).hidden = modo !== 'foto';
      R.img = img;
      R.z = 1;
      const e0 = base();
      R.x = (lienzo.width - img.width * e0) / 2;
      R.y = (lienzo.height - img.height * e0) / 2;
      zoom.value = '1';
      dibujar();
      if (!dlgFoto.open) {
        $$('[data-paso]', dlgFoto).forEach((x) => { x.hidden = x.dataset.paso !== 'recorte'; });
        abrirDlg(dlgFoto);
      } else paso('recorte');
    } catch { avisar('No se pudo abrir esa imagen.', 'alerta'); }
  }
  $('#pf-foto-archivo').addEventListener('change', async (e) => {
    const f = e.target.files[0];
    e.target.value = '';
    if (!f) return;
    if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type)) return avisar('La foto debe ser JPG, PNG, WEBP o GIF.', 'alerta');
    // GIF: se sube tal cual para que se siga moviendo
    if (f.type === 'image/gif') {
      if (f.size > 4 * 1024 * 1024) return avisar('El GIF pesa mucho (máximo 4 MB).', 'alerta');
      return subirFoto(f, f.name, $('#pf-foto-archivo').closest('label'));
    }
    abrirRecorte(f, 'foto');
  });
  zoom.addEventListener('input', () => acercar(+zoom.value));
  const caja = $('#pf-recorte');
  const punteros = new Map();
  let pellizco = 0;
  const escala = () => lienzo.width / caja.getBoundingClientRect().width;
  caja.addEventListener('pointerdown', (e) => { caja.setPointerCapture(e.pointerId); punteros.set(e.pointerId, { x: e.clientX, y: e.clientY }); caja.classList.add('moviendo'); });
  caja.addEventListener('pointermove', (e) => {
    if (!punteros.has(e.pointerId) || !R.img) return;
    const antes = punteros.get(e.pointerId);
    punteros.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (punteros.size === 2) {
      const [a, b] = [...punteros.values()];
      const d = Math.hypot(a.x - b.x, a.y - b.y);
      if (pellizco) acercar(R.z * (d / pellizco));
      pellizco = d;
      return;
    }
    R.x += (e.clientX - antes.x) * escala();
    R.y += (e.clientY - antes.y) * escala();
    dibujar();
  });
  const soltar = (e) => { punteros.delete(e.pointerId); pellizco = 0; if (!punteros.size) caja.classList.remove('moviendo'); };
  caja.addEventListener('pointerup', soltar);
  caja.addEventListener('pointercancel', soltar);
  caja.addEventListener('wheel', (e) => {
    e.preventDefault();
    const r = caja.getBoundingClientRect();
    acercar(R.z * (e.deltaY < 0 ? 1.08 : 1 / 1.08), (e.clientX - r.left) * escala(), (e.clientY - r.top) * escala());
  }, { passive: false });
  $('[data-foto-volver]', dlgFoto).addEventListener('click', () => paso('menu'));
  $('[data-foto-guardar]', dlgFoto).addEventListener('click', async (e) => {
    const b = e.currentTarget;
    const [w, h] = modoRecorte === 'foto' ? [512, 512] : [1200, 400];
    const sal = document.createElement('canvas');
    sal.width = w;
    sal.height = h;
    sal.getContext('2d').drawImage(lienzo, 0, 0, w, h);
    const blob = await new Promise((ok) => sal.toBlob(ok, 'image/jpeg', 0.88));
    if (modoRecorte === 'foto') subirFoto(blob, 'foto.jpg', b);
    else subirPortada(new File([blob], 'portada.jpg', { type: 'image/jpeg' }), b);
  });
  async function subirFoto(archivo, nombre, btn) {
    const fd = new FormData();
    fd.append('foto', archivo, nombre);
    cargando(btn, true);
    try {
      P = await api('POST', '/api/perfil/foto', fd);
      pintarGuardado();
      pintarVista();
      cerrarDlg(dlgFoto);
      avisar('Foto actualizada');
    } catch (er) { if (dlgFoto.open && !$('[data-paso="recorte"]', dlgFoto).hidden) errorDlg($('[data-paso="recorte"]', dlgFoto), er); else avisar(er.mensaje, 'alerta'); }
    cargando(btn, false);
  }

  // ---------- Ajustes de la app ----------
  $('#pf-agua').addEventListener('change', async (e) => {
    const si = e.target.checked;
    try {
      await api('PATCH', '/api/alimentacion/ajustes', { aviso_agua: si });
      avisar(si ? 'Te recordaremos tomar agua' : 'Aviso de agua apagado');
    } catch (er) { e.target.checked = !si; avisar(er.mensaje, 'alerta'); }
  });
  const noxOculto = () => { try { return localStorage.getItem('mr-nox-oculto') === '1'; } catch { return false; } };
  const nox = $('#pf-nox');
  nox.checked = !noxOculto();
  nox.addEventListener('change', () => {
    // El botón del menú de la cuenta es el que esconde o muestra a Nox
    if (nox.checked === noxOculto()) document.querySelector('#menu-cuenta [data-nox-alternar]')?.click();
  });
  document.querySelector('#menu-cuenta [data-nox-alternar]')?.addEventListener('click', () => setTimeout(() => { nox.checked = !noxOculto(); }));
  $('#pf-moneda').addEventListener('change', async (e) => {
    const antes = P.moneda;
    try {
      await api('PATCH', '/api/dinero/ajustes', { moneda: e.target.value });
      P.moneda = e.target.value;
      avisar(`Moneda: ${e.target.value}`);
    } catch (er) { e.target.value = antes; avisar(er.mensaje, 'alerta'); }
  });

  // ---------- Zona horaria ----------
  // Los nombres vienen en inglés ("Europe/London"): aquí las ciudades que cambian en español
  const CIUDADES = {
    'America/Bogota': 'Bogotá', 'America/Mexico_City': 'Ciudad de México', 'America/New_York': 'Nueva York', 'America/Los_Angeles': 'Los Ángeles', 'America/Panama': 'Panamá',
    'America/Havana': 'La Habana', 'America/Sao_Paulo': 'São Paulo', 'America/Asuncion': 'Asunción', 'America/Cancun': 'Cancún', 'America/Merida': 'Mérida', 'America/Mazatlan': 'Mazatlán',
    'America/Ciudad_Juarez': 'Ciudad Juárez', 'America/Bahia_Banderas': 'Bahía de Banderas', 'America/Argentina/Cordoba': 'Córdoba', 'America/Argentina/Tucuman': 'Tucumán',
    'America/Santo_Domingo': 'Santo Domingo', 'America/Puerto_Rico': 'San Juan', 'America/Belem': 'Belém', 'America/Cuiaba': 'Cuiabá', 'Pacific/Galapagos': 'Galápagos', 'Pacific/Easter': 'Isla de Pascua',
    'Atlantic/Canary': 'Canarias', 'Europe/London': 'Londres', 'Europe/Paris': 'París', 'Europe/Berlin': 'Berlín', 'Europe/Rome': 'Roma', 'Europe/Lisbon': 'Lisboa', 'Europe/Brussels': 'Bruselas',
    'Europe/Vienna': 'Viena', 'Europe/Prague': 'Praga', 'Europe/Warsaw': 'Varsovia', 'Europe/Moscow': 'Moscú', 'Europe/Athens': 'Atenas', 'Europe/Copenhagen': 'Copenhague', 'Europe/Stockholm': 'Estocolmo',
    'Europe/Dublin': 'Dublín', 'Europe/Zurich': 'Zúrich', 'Europe/Istanbul': 'Estambul', 'Europe/Bucharest': 'Bucarest', 'Europe/Amsterdam': 'Ámsterdam', 'Europe/Luxembourg': 'Luxemburgo', 'Europe/Monaco': 'Mónaco',
    'Europe/Belgrade': 'Belgrado', 'Europe/Kyiv': 'Kiev', 'Asia/Tokyo': 'Tokio', 'Asia/Seoul': 'Seúl', 'Asia/Shanghai': 'Shanghái', 'Asia/Singapore': 'Singapur', 'Asia/Dubai': 'Dubái', 'Asia/Jerusalem': 'Jerusalén',
    'Asia/Kolkata': 'Calcuta', 'Asia/Beirut': 'Beirut', 'Asia/Riyadh': 'Riad', 'Asia/Tehran': 'Teherán', 'Asia/Taipei': 'Taipéi', 'Australia/Sydney': 'Sídney', 'Africa/Cairo': 'El Cairo',
    'Africa/Johannesburg': 'Johannesburgo', 'Africa/Algiers': 'Argel', 'Africa/Tunis': 'Túnez', UTC: 'UTC',
  };
  const CERCA = ['America/Bogota', 'America/Mexico_City', 'America/Argentina/Buenos_Aires', 'America/Santiago', 'America/Lima', 'America/Caracas', 'America/Guayaquil', 'America/New_York', 'America/Los_Angeles', 'Europe/Madrid'];
  const ciudad = (z) => CIUDADES[z] ?? z.split('/').pop().replace(/_/g, ' ');
  const paises = (() => { try { return new Intl.DisplayNames(['es'], { type: 'region' }); } catch { return null; } })();
  const pais = (z) => { const c = DATOS.zonas[z]; try { return c ? paises?.of(c) ?? '' : ''; } catch { return ''; } };
  const gmt = (z) => { try { return new Intl.DateTimeFormat('en-US', { timeZone: z, timeZoneName: 'shortOffset' }).formatToParts(new Date()).find((p) => p.type === 'timeZoneName').value; } catch { return ''; } };
  const horaEn = (z) => { try { return new Date().toLocaleTimeString('es-CO', { timeZone: z, hour: 'numeric', minute: '2-digit' }); } catch { return ''; } };
  const btnZona = $('#pf-zona');

  function pintarZona() {
    const z = P.zona || MRZona.dispositivo();
    $('.sel-valor', btnZona).textContent = P.zona ? ciudad(P.zona) : 'Automática';
    btnZona.setAttribute('aria-label', `Zona horaria: ${P.zona ? ciudad(P.zona) : `automática, ${ciudad(z)}`}. Cambiar`);
    $('#pf-zona-hora').textContent = `${P.zona ? pais(z) || 'Elegida por ti' : `La de este dispositivo: ${ciudad(z)}`} · ${horaEn(z)} (${gmt(z)})`;
  }
  btnZona.addEventListener('click', async () => {
    const disp = MRZona.dispositivo();
    const opcion = (z, grupo) => ({ v: z, t: ciudad(z), s: [pais(z), gmt(z)].filter(Boolean).join(' · '), der: horaEn(z), grupo, busca: z });
    // Solo las que este navegador conoce (con las demás no podría calcular la hora)
    const todas = Object.keys(DATOS.zonas).filter((z) => gmt(z));
    const orden = new Intl.Collator('es');
    const v = await MRBuscador.abrir({
      titulo: 'Zona horaria', pista: 'Busca una ciudad o un país', valor: P.zona ?? '',
      opciones: [
        { v: '', t: 'Automática', s: `La de este dispositivo: ${ciudad(disp)}`, der: horaEn(disp), grupo: 'Recomendada' },
        ...CERCA.filter((z) => todas.includes(z)).map((z) => opcion(z, 'Más usadas')),
        ...todas.filter((z) => !CERCA.includes(z)).map((z) => opcion(z, 'Todas')).sort((a, b) => orden.compare(a.t, b.t)),
      ],
    });
    if (v === undefined || v === (P.zona ?? '')) return;
    btnZona.disabled = true;
    try {
      const r = await api('PUT', '/api/perfil/zona', { zona: v || null });
      P.zona = r.zona;
      MRZona.poner(r.zona);
      const fila = btnZona.closest('.pf-fila');
      suave(fila, pintarZona);
      dispatchEvent(new CustomEvent('mr-recordatorios')); // la alarma vuelve a leer las horas
      avisar(r.zona ? `Zona horaria: ${ciudad(r.zona)}` : 'Zona horaria automática');
    } catch (er) { avisar(er.mensaje, 'alerta'); }
    btnZona.disabled = false;
  });
  pintarZona();
  setInterval(pintarZona, 20000);

  // ---------- Cuenta ----------
  $('[data-exportar]').addEventListener('click', () => avisar('Preparando tu archivo…'));
  const dlgBorrar = $('#dlg-borrar');
  $('form', dlgBorrar).addEventListener('input', (e) => {
    const f = e.currentTarget;
    $('button[type=submit]', f).disabled = f.elements.confirmar.value.trim().toUpperCase() !== 'BORRAR' || (P.tieneContrasena && !f.elements.contrasena.value);
  });
  $('form', dlgBorrar).addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const b = $('button[type=submit]', f);
    cargando(b, true);
    try {
      const r = await api('DELETE', '/api/perfil', { confirmar: f.elements.confirmar.value.trim().toUpperCase(), contrasena: f.elements.contrasena.value || null });
      try { sessionStorage.clear(); } catch {}
      window.MRMusica?.detener?.();
      document.body.classList.add('pf-adios');
      setTimeout(() => { location.href = r.ir || '/'; }, quieto.matches ? 0 : 450);
    } catch (er) { errorDlg(f, er); cargando(b, false); }
  });

  // ---------- Empezar ----------
  pintarSeguridad();
  pintarSugerencias();
  llenarForm();
  // Página abierta de la copia sin internet: se le ponen los cambios que hay aquí
  if (window.MROff?.deAqui) MROff.mundo().then((W) => { if (W) { P = { ...P, ...W.perfil.perfil }; llenarForm(); pintarGuardado(); } });
  pintarSesiones(false);
  ponerBarra(false);
  irA((location.hash || '#perfil').slice(1), false);
  requestAnimationFrame(() => { moverMarca(); $('.pf-tabs').classList.add('lista'); });
})();
