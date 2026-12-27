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

  // ---------- Cabecera ----------
  const fechaLarga = (iso) => new Date(iso).toLocaleDateString('es-CO', { month: 'long', year: 'numeric' });
  function pintarFoto(el, url) {
    const img = el.querySelector('img');
    if ((img?.getAttribute('src') ?? null) === (url ?? null)) return;
    img?.remove();
    el.querySelector('b').textContent = P.inicial;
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
  function pintarCabeza() {
    const n = $('#pf-nombre');
    if (n.textContent !== P.nombre) { n.textContent = P.nombre; reanimar(n, 'cambia'); }
    const a = $('#pf-arroba');
    const at = P.usuario ? `@${P.usuario}` : 'Sin nombre de usuario';
    if (a.textContent !== at) { a.textContent = at; reanimar(a, 'cambia'); }
    a.classList.toggle('sin-usuario', !P.usuario);
    const b = $('#pf-bio');
    if (b.textContent !== (P.bio ?? '')) b.textContent = P.bio ?? '';
    if (!!P.bio === b.hidden) suave($('.pf-yo-txt'), () => { b.hidden = !P.bio; });
    $('#pf-desde').textContent = P.desde ? `En Midnight Rise desde ${fechaLarga(P.desde)}` : '';
    pintarFoto($('#pf-foto'), P.foto);
    // El resto de la app (barra lateral, menú, avatar del celular)
    $$('[data-yo-nombre]').forEach((x) => { x.textContent = P.nombre; });
    $$('[data-yo-sub]').forEach((x) => { x.textContent = P.usuario ? `@${P.usuario}` : P.correo; });
    $$('[data-avatar]').forEach((x) => pintarFoto(x, P.foto));
  }
  function ponerPortada(clave) {
    const css = DATOS.portadas[clave] ?? DATOS.portadas.noche;
    const caja = $('#pf-portada');
    if (raiz.style.getPropertyValue('--portada') === css) return;
    if (quieto.matches) return raiz.style.setProperty('--portada', css);
    // Fundido entre la portada vieja y la nueva
    const vieja = document.createElement('i');
    vieja.className = 'pf-portada-vieja';
    vieja.style.background = getComputedStyle(raiz).getPropertyValue('--portada');
    caja.prepend(vieja);
    raiz.style.setProperty('--portada', css);
    vieja.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 520, easing: 'ease-out' }).onfinish = () => vieja.remove();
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
  $$('[data-ir]').forEach((b) => b.addEventListener('click', () => {
    irA(b.dataset.ir);
    if (b.dataset.enfocar === 'portada') {
      const f = $('#pf-portadas');
      f.scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'center' });
      reanimar(f, 'resalta');
    }
  }));

  // ---------- Perfil: nombre, @usuario, frase, portada ----------
  const form = $('#pf-form');
  const campo = (n) => form.elements[n];
  const guardar = $('[data-guardar]', form);
  const deshacer = $('[data-deshacer]', form);
  let usuarioOk = true;
  const limpiarU = (u) => String(u ?? '').trim().replace(/^@+/, '').toLowerCase();

  function valores() {
    return { nombre: campo('nombre').value.trim(), usuario: limpiarU(campo('usuario').value) || null, bio: campo('bio').value.trim() || null, portada: form.querySelector('[name=portada]:checked')?.value ?? 'noche' };
  }
  function cambios() {
    const v = valores();
    const c = {};
    if (v.nombre !== P.nombre) c.nombre = v.nombre;
    if (v.usuario !== (P.usuario ?? null)) c.usuario = v.usuario;
    if (v.bio !== (P.bio ?? null)) c.bio = v.bio;
    if (v.portada !== P.portada) c.portada = v.portada;
    return c;
  }
  function revisarForm() {
    const hay = Object.keys(cambios()).length > 0;
    guardar.disabled = !hay || !usuarioOk || !campo('nombre').value.trim();
    if (hay === deshacer.hidden) { deshacer.hidden = !hay; if (hay) reanimar(deshacer, 'entra'); }
    $('#pf-bio-n').textContent = `${campo('bio').value.length}/160`;
  }
  function llenarForm() {
    campo('nombre').value = P.nombre;
    campo('usuario').value = P.usuario ?? '';
    campo('bio').value = P.bio ?? '';
    const r = form.querySelector(`[name=portada][value="${P.portada}"]`);
    if (r) r.checked = true;
    ponerPortada(P.portada);
    usuarioOk = true;
    estadoUsuario('', P.usuario ? '' : null);
    revisarForm();
  }
  form.addEventListener('input', revisarForm);
  form.addEventListener('change', (e) => { if (e.target.name === 'portada') ponerPortada(e.target.value); });
  deshacer.addEventListener('click', () => { llenarForm(); $('[data-error]', form).hidden = true; });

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
    if (!Object.keys(c).length) return;
    const err = $('[data-error]', form);
    cargando(guardar, true);
    try {
      P = await api('PATCH', '/api/perfil', c);
      if (!err.hidden) suave(form, () => { err.hidden = true; });
      llenarForm();
      pintarCabeza();
      pintarSugerencias();
      avisar(c.usuario ? `Listo, ahora eres @${P.usuario}` : 'Perfil guardado');
    } catch (er) {
      suave(form, () => { err.textContent = er.mensaje; err.hidden = false; });
      reanimar(err, 'tiembla');
    }
    cargando(guardar, false);
    revisarForm();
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
    $('#pf-correo').textContent = P.correo;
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
      pintarCabeza();
      reanimar($('#pf-correo'), 'cambia');
      cerrarDlg(f.closest('dialog'));
      avisar('Correo actualizado');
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
  $('[data-abrir-foto]').addEventListener('click', () => {
    pintarMenuFoto();
    $$('[data-paso]', dlgFoto).forEach((x) => { x.hidden = x.dataset.paso !== 'menu'; });
    abrirDlg(dlgFoto);
  });
  async function quitarFoto(modo, btn) {
    cargando(btn, true);
    try {
      P = await api('DELETE', '/api/perfil/foto', { modo });
      pintarCabeza();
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
  $('#pf-foto-archivo').addEventListener('change', async (e) => {
    const f = e.target.files[0];
    e.target.value = '';
    if (!f) return;
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return avisar('La foto debe ser JPG, PNG o WEBP.', 'alerta');
    if (f.size > 25 * 1024 * 1024) return avisar('Esa imagen es demasiado grande.', 'alerta');
    try {
      const img = await createImageBitmap(f, { imageOrientation: 'from-image' }).catch(() => new Promise((ok, mal) => { const i = new Image(); i.onload = () => ok(i); i.onerror = mal; i.src = URL.createObjectURL(f); }));
      if (img.width < 64 || img.height < 64) return avisar('La foto es muy pequeña.', 'alerta');
      R.img = img;
      R.z = 1;
      const e0 = base();
      R.x = (lienzo.width - img.width * e0) / 2;
      R.y = (lienzo.height - img.height * e0) / 2;
      zoom.value = '1';
      dibujar();
      paso('recorte');
    } catch { avisar('No se pudo abrir esa imagen.', 'alerta'); }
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
    const sal = document.createElement('canvas');
    sal.width = sal.height = 512;
    sal.getContext('2d').drawImage(lienzo, 0, 0, 512, 512);
    const blob = await new Promise((ok) => sal.toBlob(ok, 'image/jpeg', 0.88));
    const fd = new FormData();
    fd.append('foto', blob, 'foto.jpg');
    cargando(b, true);
    try {
      P = await api('POST', '/api/perfil/foto', fd);
      pintarCabeza();
      cerrarDlg(dlgFoto);
      avisar('Foto actualizada');
    } catch (er) { errorDlg($('[data-paso="recorte"]', dlgFoto), er); }
    cargando(b, false);
  });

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
  try { $('#pf-zona').textContent = Intl.DateTimeFormat().resolvedOptions().timeZone.replace(/_/g, ' ') || $('#pf-zona').textContent; } catch {}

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
  pintarCabeza();
  pintarSeguridad();
  pintarSugerencias();
  llenarForm();
  pintarSesiones(false);
  irA((location.hash || '#perfil').slice(1), false);
  requestAnimationFrame(() => { moverMarca(); $('.pf-tabs').classList.add('lista'); });
})();
