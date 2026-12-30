// Bienvenida de Nox en Inicio y tutorial en cada módulo: se presenta en el centro y luego señala las partes de la pantalla.
// Sale solo la primera vez (se recuerda en la cuenta) y se repite con el botón "Tutorial" (data-guia-abrir).
// Los textos están en app/Support/Tutoriales.php y llegan en #datos-guia. Un paso cuyo elemento no se ve, se salta.
(() => {
  const N = window.NoxCore;
  const plantilla = document.getElementById('nox-plantilla');
  if (!plantilla) return;
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const MARGEN = 16;
  const HUECO = 16; // entre lo señalado y el globo
  // Los cerrados también se recuerdan aquí: el gym se abre sin señal desde una copia guardada que puede no saberlo
  const VISTOS = 'mr-guias';
  const enCurso = new Set();
  const llave = (d) => `${d.cuenta}:${d.modulo}${d.version > 1 ? `@${d.version}` : ''}`;
  const vistos = () => { try { return new Set([...enCurso, ...JSON.parse(localStorage.getItem(VISTOS) || '[]')]); } catch { return enCurso; } };
  let abierta = null;
  let espera = null;
  let tocado = false;

  const datos = () => { const d = document.getElementById('datos-guia'); return d ? JSON.parse(d.textContent) : null; };
  const seVe = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden'; };
  // El primero que se vea, por orden de preferencia
  function buscar(selector) {
    for (const s of selector.split(',')) for (const e of document.querySelectorAll(s)) if (seVe(e)) return e;
    return null;
  }

  function recordar(d) {
    enCurso.add(llave(d));
    try { localStorage.setItem(VISTOS, JSON.stringify([...vistos()])); } catch {}
    if (d.visto) return;
    fetch(`/api/tutoriales/${d.modulo}`, {
      method: 'POST', keepalive: true, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
    }).then((r) => { if (r.ok) d.visto = true; }).catch(() => {});
  }

  function abrir(d, lista = d.pasos) {
    if (abierta) return;
    clearTimeout(espera);
    const pasos = lista.filter((p) => !p.en || buscar(p.en));
    const antes = document.activeElement;
    const inicio = scrollY;

    const caja = document.createElement('div');
    caja.className = 'guia';
    caja.setAttribute('role', 'dialog');
    caja.setAttribute('aria-modal', 'true');
    caja.setAttribute('aria-label', 'Tutorial de Nox');
    caja.innerHTML = `
      <div class="guia-foco" aria-hidden="true"></div>
      <div class="guia-caja">
        <div class="guia-nox"></div>
        <div class="nox-globo">
          <div class="guia-cab"><p class="nox-quien"><span class="nox-punto"></span>NOX <small></small></p><button type="button" class="nox-saltar">Saltar</button></div>
          <p class="guia-texto" aria-hidden="true"><span></span><i></i><span class="guia-resto"></span></p>
          <p class="guia-lector" aria-live="polite"></p>
          <div class="nox-pie">
            <div class="nox-pasos" aria-hidden="true">${pasos.map(() => '<i></i>').join('')}</div>
            <button type="button" class="guia-atras" aria-label="Paso anterior"><svg aria-hidden="true"><use href="#i-volver"/></svg></button>
            <button type="button" class="nox-seguir"></button>
          </div>
        </div>
      </div>`;
    const $ = (s) => caja.querySelector(s);
    $('.guia-nox').append(plantilla.content.cloneNode(true));
    const nox = $('.nox');
    nox.classList.remove('nox-andante');
    const [foco, tarjeta, seguir, atras, saltar] = ['.guia-foco', '.guia-caja', '.nox-seguir', '.guia-atras', '.nox-saltar'].map($);
    const [escrito, resto] = caja.querySelectorAll('.guia-texto span');

    let n = -1;
    let tecleo = null;
    let cuadro = 0;
    let ultimo = 0;
    let cambiando = false;
    let ahora = null; // dónde van el foco y el globo en este momento

    // ---------- Escribir como si hablara (el resto de la frase ya ocupa su sitio, así el globo no crece) ----------
    function completar() {
      clearInterval(tecleo);
      tecleo = null;
      escrito.textContent = pasos[n].frase;
      resto.textContent = '';
      N?.hablando(nox, false);
    }
    function escribir(frase) {
      clearInterval(tecleo);
      let i = 0;
      escrito.textContent = '';
      resto.textContent = frase;
      if (quieto.matches) return completar();
      N?.hablando(nox, true);
      tecleo = setInterval(() => {
        i += 1;
        escrito.textContent = frase.slice(0, i);
        resto.textContent = frase.slice(i);
        if (i >= frase.length) completar();
      }, 20);
    }

    // ---------- Dónde va cada cosa ----------
    function destino() {
      const [w, h, vw, vh] = [tarjeta.offsetWidth, tarjeta.offsetHeight, caja.clientWidth, caja.clientHeight];
      const e = pasos[n].en && buscar(pasos[n].en);
      if (!e) return { fx: vw / 2, fy: vh / 2, fw: 0, fh: 0, x: (vw - w) / 2, y: Math.max(MARGEN, (vh - h) / 2) };
      const r = e.getBoundingClientRect();
      const izq = Math.max(6, r.left - 8);
      const der = Math.min(vw - 6, r.right + 8);
      const arr = Math.max(6, r.top - 8);
      const aba = Math.max(arr, Math.min(vh - 6, r.bottom + 8));
      const encaja = (v, max) => Math.min(Math.max(MARGEN, v), Math.max(MARGEN, max - MARGEN));
      let x = encaja(r.left + r.width / 2 - w / 2, vw - w);
      let y;
      if (aba + HUECO + h <= vh - MARGEN) y = aba + HUECO;
      else if (arr - HUECO - h >= MARGEN) y = arr - HUECO - h;
      else if (vw - der >= w + HUECO + MARGEN) { x = der + HUECO; y = encaja(arr, vh - h); }
      else if (izq >= w + HUECO + MARGEN) { x = izq - HUECO - w; y = encaja(arr, vh - h); }
      else y = arr > vh / 4 ? MARGEN : vh - h - MARGEN; // no cabe al lado: encima de lo señalado, sin tapar su título
      return { fx: izq, fy: arr, fw: der - izq, fh: aba - arr, x, y };
    }

    // Cada cuadro se acerca a su destino: así sigue lo señalado aunque la página se mueva o cambie
    function mover(t) {
      cuadro = requestAnimationFrame(mover);
      const d2 = destino();
      const k = !ahora || quieto.matches ? 1 : 1 - Math.exp(-Math.min(50, t - ultimo) / 95);
      ultimo = t;
      ahora ??= d2;
      for (const c in d2) ahora[c] = Math.abs(d2[c] - ahora[c]) < 0.3 ? d2[c] : ahora[c] + (d2[c] - ahora[c]) * k;
      foco.style.transform = `translate(${ahora.fx}px, ${ahora.fy}px)`;
      foco.style.width = `${ahora.fw}px`;
      foco.style.height = `${ahora.fh}px`;
      tarjeta.style.transform = `translate(${ahora.x}px, ${ahora.y}px)`;
    }

    // Deja lo señalado y el globo juntos en la pantalla
    function llevar() {
      const e = pasos[n].en && buscar(pasos[n].en);
      if (!e?.closest('#contenido')) return; // los menús están fijos: no hay que mover la página
      const r = e.getBoundingClientRect();
      const barra = document.querySelector('.arriba');
      const tope = (barra && seVe(barra) ? barra.offsetHeight : 0) + MARGEN + 8;
      const total = r.height + 8 + HUECO + tarjeta.offsetHeight;
      const libre = caja.clientHeight - tope - MARGEN;
      const top = Math.max(0, scrollY + r.top - tope - Math.max(0, (libre - total) / 2));
      scrollTo({ top, behavior: quieto.matches ? 'instant' : 'smooth' });
    }

    function pintar() {
      const p = pasos[n];
      const ultima = n === pasos.length - 1;
      caja.classList.toggle('centro', !p.en);
      foco.style.borderRadius = p.en ? `${Math.min(28, Math.max(14, (parseFloat(getComputedStyle(buscar(p.en) ?? foco).borderTopLeftRadius) || 0) + 6))}px` : '';
      $('.nox-quien small').textContent = `· ${p.titulo}`;
      $('.guia-lector').textContent = `${p.titulo}. ${p.frase}`;
      caja.querySelectorAll('.nox-pasos i').forEach((m, i) => m.classList.toggle('on', i === n));
      seguir.innerHTML = ultima ? 'Entendido' : `${!p.en && pasos[n + 1].en ? 'Muéstrame' : 'Siguiente'} <svg aria-hidden="true"><use href="#i-flecha"/></svg>`;
      seguir.classList.toggle('final', ultima);
      atras.classList.toggle('no', !n);
      atras.disabled = !n;
      saltar.classList.toggle('no', ultima);
      saltar.disabled = ultima;
      if (document.activeElement === document.body) seguir.focus({ preventScroll: true });
      N?.expresion(nox, p.cara);
      escribir(p.frase);
      llevar();
    }

    async function ir(a) {
      if (cambiando) return;
      const otroTamano = n >= 0 && !pasos[n].en !== !pasos[a].en;
      if (otroTamano && !quieto.matches) {
        // Del centro a señalar (o al revés) cambia de tamaño: se desvanece, cambia y vuelve
        cambiando = true;
        await tarjeta.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 170, easing: 'ease', fill: 'forwards' }).finished.catch(() => {});
        if (abierta?.caja !== caja) return;
        n = a;
        pintar();
        const d2 = destino();
        if (ahora) { ahora.x = d2.x; ahora.y = d2.y; }
        tarjeta.getAnimations().forEach((x) => x.cancel());
        tarjeta.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 320, easing: 'ease' });
        cambiando = false;
        return;
      }
      n = a;
      pintar();
    }

    const avanzar = () => {
      if (cambiando) return;
      if (tecleo) completar(); // primero termina la frase
      else if (n >= pasos.length - 1) cerrar();
      else ir(n + 1);
    };

    function tecla(e) {
      if (document.querySelector('.alarma')?.contains(e.target)) return; // sonó un recordatorio encima
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cerrar(); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); avanzar(); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); if (n > 0) ir(n - 1); }
      else if (e.key === 'Enter' && !(e.target.closest?.('.guia button'))) { e.preventDefault(); avanzar(); }
      else if (e.key === 'Tab') {
        const b = [saltar, atras, seguir].filter((x) => !x.disabled);
        const i = b.indexOf(document.activeElement);
        e.preventDefault();
        b[(i + (e.shiftKey ? -1 : 1) + b.length) % b.length].focus({ preventScroll: true });
      }
    }

    function quitar() {
      cancelAnimationFrame(cuadro);
      clearInterval(tecleo);
      removeEventListener('keydown', tecla, true);
      removeEventListener('resize', llevar);
      document.documentElement.classList.remove('con-guia');
      abierta = null;
    }

    function cerrar() {
      if (abierta?.caja !== caja) return;
      recordar(d);
      quitar();
      caja.classList.add('saliendo');
      scrollTo({ top: inicio, behavior: quieto.matches ? 'instant' : 'smooth' });
      if (antes?.isConnected) antes.focus?.({ preventScroll: true });
      setTimeout(() => caja.remove(), quieto.matches ? 0 : 320);
    }

    seguir.addEventListener('click', avanzar);
    atras.addEventListener('click', () => { if (n > 0) ir(n - 1); });
    saltar.addEventListener('click', cerrar);
    $('.nox-globo').addEventListener('click', (e) => { if (!e.target.closest('button')) avanzar(); });

    abierta = { caja, quitar: () => { quitar(); caja.remove(); } };
    document.documentElement.classList.add('con-guia');
    document.body.append(caja);
    addEventListener('keydown', tecla, true);
    addEventListener('resize', llevar);
    ir(0);
    mover(performance.now());
    seguir.focus({ preventScroll: true });
  }

  // ---------- La primera vez sale solo (y si ya lo vio, solo lo que se agregó después) ----------
  const porVer = (d) => (d.nuevos?.length ? d.nuevos : d.pasos);
  const ocupado = () => !!document.querySelector('dialog[open], [popover]:popover-open, .alarma');
  function preparar() {
    clearTimeout(espera);
    abierta?.quitar(); // cambió de pantalla sin recargar
    tocado = false;
    const d = datos();
    // Si vino a algo concreto (un enlace a una sesión, una lista…) no se interrumpe
    if (!d || d.visto || vistos().has(llave(d)) || location.search || location.hash) return;
    espera = setTimeout(() => { if (!tocado && !ocupado() && !document.hidden) abrir(d, porVer(d)); }, 900);
  }
  // Ya empezó a usar la pantalla: no se le atraviesa, saldrá la próxima vez
  for (const ev of ['pointerdown', 'keydown']) addEventListener(ev, (e) => { if (e.target.closest?.('#contenido')) tocado = true; }, { capture: true, passive: true });

  document.addEventListener('click', (e) => {
    if (!e.target.closest?.('[data-guia-abrir]')) return;
    const d = datos();
    if (d) abrir(d);
  });
  addEventListener('mr-navego', preparar);
  preparar();
})();
