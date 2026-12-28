// Selectores propios de fecha y hora en toda la app (en vez de los del navegador, que no se
// pueden decorar y muestran la hora "militar"). Cada <input type="date"> y <input type="time">
// queda escondido y en su lugar aparece un botón que abre un panel con el estilo de la app.
// El valor se sigue guardando en el input original (AAAA-MM-DD o HH:MM) con sus eventos
// input/change, así que el resto del código no cambia. Si el código le pone un valor al input,
// el botón se actualiza solo; input.showPicker() abre el panel propio.
// Un input con data-sel-propio no recibe botón (lo maneja otro elemento, p. ej. un chip):
// solo se le cambia showPicker() para que abra el panel junto a su etiqueta.
(() => {
  const dos = (n) => String(n).padStart(2, '0');
  const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
  const MESES_C = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'];
  const DIAS = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
  const DIAS_LARGOS = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
  const nativo = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
  const leer = (input) => nativo.get.call(input);
  const ICONO = {
    fecha: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>',
    hora: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>',
    izq: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg>',
    der: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9.5 6 6 6-6 6"/></svg>',
  };

  // ---------- Fechas ----------
  const ahoraEn = () => window.MRZona?.ahora() ?? new Date(); // en la zona de la cuenta
  const aTexto = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const deTexto = (v) => { const [a, m, d] = (v || '').split('-').map(Number); return a && m && d ? new Date(a, m - 1, d) : null; };
  const hoyTexto = () => aTexto(ahoraEn());
  const fechaBonita = (v) => { const d = deTexto(v); return d ? `${d.getDate()} ${MESES_C[d.getMonth()]} ${d.getFullYear()}` : ''; };

  // ---------- Horas ----------
  const horaBonita = (v) => {
    if (!v) return '';
    const [h, m] = v.split(':').map(Number);
    return `${h % 12 || 12}:${dos(m)} ${h >= 12 ? 'p. m.' : 'a. m.'}`;
  };

  // ---------- Panel compartido (uno para todo, se mueve donde haga falta) ----------
  let panel = null;
  let actual = null; // { input, ancla, tipo }
  let cerrado = { ancla: null, t: 0 }; // para que tocar el campo abierto lo cierre (y no lo vuelva a abrir)

  function crearPanel() {
    panel = document.createElement('div');
    panel.className = 'sel-panel';
    panel.setAttribute('popover', 'auto');
    panel.setAttribute('role', 'dialog');
    panel.addEventListener('toggle', (e) => {
      if (e.newState === 'closed') {
        cerrado = { ancla: actual?.ancla, t: performance.now() };
        actual?.ancla?.setAttribute('aria-expanded', 'false');
        actual?.ancla?.classList.remove('abierto');
        actual = null;
      }
    });
    panel.addEventListener('keydown', teclas);
    // Al reposicionar la página (scroll o cambio de tamaño) el panel sigue a su campo
    addEventListener('resize', () => actual && ubicar(), { passive: true });
    addEventListener('scroll', () => actual && ubicar(), { passive: true, capture: true });
  }

  function abrir(input, ancla) {
    if (input.disabled || input.readOnly) return;
    if (cerrado.ancla === ancla && performance.now() - cerrado.t < 350) return;
    if (!panel) crearPanel();
    if (actual?.input === input && panel.matches(':popover-open')) return cerrar();
    if (panel.matches(':popover-open')) panel.hidePopover();
    // Dentro de un diálogo modal, el panel tiene que vivir en el diálogo (lo de afuera queda inerte)
    const casa = ancla.closest('dialog[open]') || document.body;
    if (panel.parentNode !== casa) casa.append(panel);
    const tipo = input.type === 'time' ? 'hora' : 'fecha';
    actual = { input, ancla, tipo, vista: 'dias', mes: null, paso: 'hora' };
    panel.dataset.tipo = tipo;
    panel.setAttribute('aria-label', tipo === 'hora' ? 'Elegir hora' : 'Elegir fecha');
    const d = deTexto(leer(input)) || limitar(ahoraEn(), input);
    actual.mes = new Date(d.getFullYear(), d.getMonth(), 1);
    pintar();
    ancla.setAttribute('aria-expanded', 'true');
    ancla.classList.add('abierto');
    panel.showPopover();
    ubicar();
    (panel.querySelector('[data-foco]') || panel.querySelector('button:not(:disabled)'))?.focus({ preventScroll: true });
  }

  function cerrar(volver = true) {
    const ancla = actual?.ancla;
    if (panel?.matches(':popover-open')) panel.hidePopover();
    if (volver && ancla?.matches('button')) ancla.focus({ preventScroll: true });
  }

  function ubicar() {
    const r = actual.ancla.getBoundingClientRect();
    const w = panel.offsetWidth;
    const h = panel.offsetHeight;
    const margen = 8;
    let x = Math.min(Math.max(margen, r.left), innerWidth - w - margen);
    let y = r.bottom + 6;
    if (y + h > innerHeight - margen && r.top - h - 6 > margen) y = r.top - h - 6; // no cabe abajo: arriba
    y = Math.max(margen, Math.min(y, innerHeight - h - margen));
    panel.style.left = `${x}px`;
    panel.style.top = `${y}px`;
    panel.style.transformOrigin = `${Math.min(Math.max(r.left + r.width / 2 - x, 0), w)}px ${y < r.top ? 'bottom' : 'top'}`;
  }

  // Guarda el valor en el input como si la persona lo hubiera escrito
  function guardar(input, v) {
    nativo.set.call(input, v);
    refrescar(input);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function pintar() {
    if (actual.tipo === 'hora') pintarHora(); else pintarFecha();
  }

  // ---------- Calendario ----------
  const fueraDeRango = (v, input) => (input.min && v < input.min) || (input.max && v > input.max);
  function limitar(d, input) {
    const v = aTexto(d);
    if (input.min && v < input.min) return deTexto(input.min);
    if (input.max && v > input.max) return deTexto(input.max);
    return d;
  }

  function pintarFecha() {
    const { input, mes, vista } = actual;
    const elegido = leer(input);
    const hoy = hoyTexto();
    const a = mes.getFullYear();
    let titulo, cuerpo, ant, sig;

    if (vista === 'dias') {
      titulo = `${MESES[mes.getMonth()]} ${a}`;
      const inicio = (mes.getDay() + 6) % 7; // lunes = 0
      const celdas = [];
      for (let i = 0; i < 42; i++) {
        const d = new Date(a, mes.getMonth(), 1 - inicio + i);
        const v = aTexto(d);
        const otro = d.getMonth() !== mes.getMonth();
        const clases = ['sel-dia', otro && 'otro', v === hoy && 'hoy', v === elegido && 'elegido', v < hoy && 'pasado'].filter(Boolean).join(' ');
        celdas.push(`<button type="button" class="${clases}" data-dia="${v}" ${fueraDeRango(v, input) ? 'disabled' : ''} ${v === (elegido || hoy) && !otro ? 'data-foco' : ''} tabindex="${v === (elegido || hoy) && !otro ? 0 : -1}" aria-label="${DIAS_LARGOS[(d.getDay() + 6) % 7]} ${d.getDate()} de ${MESES[d.getMonth()]}" ${v === elegido ? 'aria-pressed="true"' : ''}>${d.getDate()}</button>`);
      }
      // Si la última semana es toda del mes siguiente, no se muestra
      const ultimaSemana = celdas.slice(35).every((c) => c.includes(' otro'));
      cuerpo = `<div class="sel-semana" aria-hidden="true">${DIAS.map((x) => `<span>${x}</span>`).join('')}</div>
        <div class="sel-dias">${(ultimaSemana ? celdas.slice(0, 35) : celdas).join('')}</div>`;
      ant = new Date(a, mes.getMonth(), 0);
      sig = new Date(a, mes.getMonth() + 1, 1);
    } else if (vista === 'meses') {
      titulo = String(a);
      const mesElegido = elegido.slice(0, 7);
      cuerpo = `<div class="sel-rejilla">${MESES_C.map((n, i) => {
        const v = `${a}-${dos(i + 1)}`;
        const fuera = (input.min && v < input.min.slice(0, 7)) || (input.max && v > input.max.slice(0, 7));
        return `<button type="button" class="sel-op ${v === mesElegido ? 'elegido' : ''} ${v === hoy.slice(0, 7) ? 'hoy' : ''}" data-mes="${i}" ${fuera ? 'disabled' : ''} ${i === mes.getMonth() ? 'data-foco' : ''}>${n}</button>`;
      }).join('')}</div>`;
      ant = new Date(a - 1, 11, 31);
      sig = new Date(a + 1, 0, 1);
    } else {
      const desde = a - (a % 12);
      titulo = `${desde} – ${desde + 11}`;
      cuerpo = `<div class="sel-rejilla">${Array.from({ length: 12 }, (_, i) => {
        const y = desde + i;
        const fuera = (input.min && String(y) < input.min.slice(0, 4)) || (input.max && String(y) > input.max.slice(0, 4));
        return `<button type="button" class="sel-op ${String(y) === elegido.slice(0, 4) ? 'elegido' : ''} ${y === ahoraEn().getFullYear() ? 'hoy' : ''}" data-anio="${y}" ${fuera ? 'disabled' : ''} ${y === a ? 'data-foco' : ''}>${y}</button>`;
      }).join('')}</div>`;
      ant = new Date(desde - 1, 11, 31);
      sig = new Date(desde + 12, 0, 1);
    }

    const sinAnt = input.min && aTexto(ant) < input.min;
    const sinSig = input.max && aTexto(sig) > input.max;
    const puedeHoy = !fueraDeRango(hoy, input);
    panel.innerHTML = `
      <div class="sel-cab">
        <button type="button" class="sel-titulo" data-vista aria-label="Cambiar ${vista === 'dias' ? 'mes y año' : vista === 'meses' ? 'año' : 'vista'}">${titulo}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg></button>
        <span class="sel-flechas">
          <button type="button" class="sel-flecha" data-mover="-1" aria-label="Anterior" ${sinAnt ? 'disabled' : ''}>${ICONO.izq}</button>
          <button type="button" class="sel-flecha" data-mover="1" aria-label="Siguiente" ${sinSig ? 'disabled' : ''}>${ICONO.der}</button>
        </span>
      </div>
      <div class="sel-cuerpo" data-vista-actual="${vista}">${cuerpo}</div>
      <div class="sel-pie">
        ${input.required ? '<span></span>' : `<button type="button" class="sel-texto" data-borrar ${elegido ? '' : 'disabled'}>Borrar</button>`}
        <button type="button" class="sel-texto sel-principal" data-hoy ${puedeHoy ? '' : 'disabled'}>Hoy</button>
      </div>`;
  }

  // ---------- Reloj ----------
  function pintarHora() {
    const { input } = actual;
    const v = leer(input);
    const [hh, mm] = v ? v.split(':').map(Number) : [null, null];
    const h12 = hh === null ? null : hh % 12 || 12;
    const pm = hh === null ? ahoraEn().getHours() >= 12 : hh >= 12;
    actual.pm = actual.pm ?? pm;
    const minutos = Array.from({ length: 12 }, (_, i) => i * 5);
    if (mm !== null && !minutos.includes(mm)) { minutos.push(mm); minutos.sort((a, b) => a - b); }
    const paso = actual.paso;
    panel.innerHTML = `
      <div class="sel-reloj">
        <button type="button" class="sel-num ${paso === 'hora' ? 'activo' : ''}" data-paso="hora" aria-label="Hora">${h12 ?? '--'}</button>
        <span class="sel-dos">:</span>
        <button type="button" class="sel-num ${paso === 'min' ? 'activo' : ''}" data-paso="min" aria-label="Minutos">${mm === null ? '--' : dos(mm)}</button>
        <span class="sel-ampm" role="group" aria-label="a. m. o p. m.">
          <button type="button" data-ampm="am" aria-pressed="${!actual.pm}">a. m.</button>
          <button type="button" data-ampm="pm" aria-pressed="${actual.pm}">p. m.</button>
        </span>
      </div>
      <p class="sel-eti">${paso === 'hora' ? 'Elige la hora' : 'Elige los minutos'}</p>
      <div class="sel-cuerpo sel-rejilla sel-rejilla-hora" data-vista-actual="${paso}">
        ${paso === 'hora'
          ? Array.from({ length: 12 }, (_, i) => i + 1).map((n) => `<button type="button" class="sel-op ${n === h12 ? 'elegido' : ''}" data-h="${n}" ${n === (h12 ?? 0) ? 'data-foco' : ''}>${n}</button>`).join('')
          : minutos.map((n) => `<button type="button" class="sel-op ${n === mm ? 'elegido' : ''}" data-m="${n}" ${n === (mm ?? 0) ? 'data-foco' : ''}>${dos(n)}</button>`).join('')}
      </div>
      <div class="sel-pie">
        ${input.required ? '<span></span>' : `<button type="button" class="sel-texto" data-borrar ${v ? '' : 'disabled'}>Quitar</button>`}
        <button type="button" class="sel-texto sel-principal" data-listo>Listo</button>
      </div>`;
  }

  function ponerHora(h12, m, pm) {
    const h = (h12 % 12) + (pm ? 12 : 0);
    guardar(actual.input, `${dos(h)}:${dos(m)}`);
  }

  // ---------- Clics dentro del panel ----------
  document.addEventListener('click', (e) => {
    if (!panel || !panel.contains(e.target) || !actual) return;
    const b = e.target.closest('button');
    if (!b || b.disabled) return;
    const { input } = actual;

    if (b.dataset.borrar !== undefined) { guardar(input, ''); return cerrar(); }

    if (actual.tipo === 'fecha') {
      if (b.dataset.dia) { guardar(input, b.dataset.dia); return cerrar(); }
      if (b.dataset.hoy !== undefined) { guardar(input, hoyTexto()); return cerrar(); }
      if (b.dataset.mover) {
        const n = +b.dataset.mover;
        const m = actual.mes;
        actual.mes = actual.vista === 'dias' ? new Date(m.getFullYear(), m.getMonth() + n, 1)
          : new Date(m.getFullYear() + n * (actual.vista === 'meses' ? 1 : 12), m.getMonth(), 1);
        return repintar(n > 0 ? 'sig' : 'ant');
      }
      if (b.dataset.vista !== undefined) {
        actual.vista = actual.vista === 'dias' ? 'meses' : actual.vista === 'meses' ? 'anios' : 'dias';
        return repintar('zoom');
      }
      if (b.dataset.mes) { actual.mes = new Date(actual.mes.getFullYear(), +b.dataset.mes, 1); actual.vista = 'dias'; return repintar('zoom'); }
      if (b.dataset.anio) { actual.mes = new Date(+b.dataset.anio, actual.mes.getMonth(), 1); actual.vista = 'meses'; return repintar('zoom'); }
      return;
    }

    // Hora
    const v = leer(input);
    const [hh, mm] = v ? v.split(':').map(Number) : [null, null];
    if (b.dataset.listo !== undefined) return cerrar();
    if (b.dataset.paso) { actual.paso = b.dataset.paso; return repintar('zoom'); }
    if (b.dataset.ampm) {
      actual.pm = b.dataset.ampm === 'pm';
      if (hh !== null) ponerHora(hh % 12 || 12, mm, actual.pm);
      return repintar();
    }
    if (b.dataset.h) {
      ponerHora(+b.dataset.h, mm ?? 0, actual.pm);
      actual.paso = 'min';
      return repintar('sig');
    }
    if (b.dataset.m) {
      const ahora = ahoraEn().getHours();
      ponerHora(hh === null ? ahora % 12 || 12 : hh % 12 || 12, +b.dataset.m, actual.pm);
      return cerrar(); // hora y minutos listos
    }
  });

  // Vuelve a dibujar con una transición corta (deslizar al cambiar de mes, acercar al cambiar de vista)
  function repintar(efecto) {
    const alto = panel.offsetHeight;
    pintar();
    ubicar();
    if (efecto) {
      const c = panel.querySelector('.sel-cuerpo');
      c?.classList.add(`sel-entra-${efecto}`);
      // El panel cambia de alto con suavidad
      const nuevo = panel.offsetHeight;
      if (nuevo !== alto) panel.animate([{ height: `${alto}px` }, { height: `${nuevo}px` }], { duration: 220, easing: 'cubic-bezier(.2,.8,.2,1)' });
    }
    (panel.querySelector('[data-foco]') || panel.querySelector('button:not(:disabled)'))?.focus({ preventScroll: true });
  }

  // Flechas del teclado dentro del calendario y de las rejillas
  function teclas(e) {
    const paso = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: actual?.tipo === 'fecha' && actual.vista === 'dias' ? -7 : -4, ArrowDown: actual?.tipo === 'fecha' && actual.vista === 'dias' ? 7 : 4 }[e.key];
    if (!paso) return;
    const botones = [...panel.querySelectorAll('.sel-cuerpo button:not(:disabled)')];
    const i = botones.indexOf(document.activeElement);
    if (i < 0) return;
    e.preventDefault();
    const sig = botones[i + paso];
    if (sig) { botones.forEach((b) => (b.tabIndex = -1)); sig.tabIndex = 0; sig.focus(); return; }
    if (actual.tipo === 'fecha' && actual.vista === 'dias') {
      const d = deTexto(document.activeElement.dataset.dia);
      d.setDate(d.getDate() + paso);
      actual.mes = new Date(d.getFullYear(), d.getMonth(), 1);
      pintar();
      ubicar();
      panel.querySelector(`[data-dia="${aTexto(d)}"]`)?.focus();
    }
  }

  // ---------- Botón que reemplaza al campo ----------
  function refrescar(input) {
    const b = input._selBoton;
    if (!b) return;
    const v = leer(input);
    const txt = input.type === 'time' ? horaBonita(v) : fechaBonita(v);
    b.classList.toggle('vacio', !v);
    b.querySelector('.sel-valor').textContent = txt || (input.type === 'time' ? '-- : --' : 'Elegir fecha');
    if (v) b.classList.remove('invalido');
  }

  function mejorar(input) {
    if (input._sel || input.dataset.selNativo !== undefined) return;
    input._sel = true;
    const tipo = input.type === 'time' ? 'hora' : 'fecha';

    // Si el código cambia input.value, el botón se actualiza
    Object.defineProperty(input, 'value', {
      configurable: true,
      get: () => leer(input),
      set: (v) => { nativo.set.call(input, v); refrescar(input); },
    });

    if (input.dataset.selPropio !== undefined) {
      input.showPicker = () => abrir(input, input.closest('label') || input.parentElement);
      return;
    }

    const etiqueta = input.getAttribute('aria-label') || input.closest('label')?.textContent.trim() || (tipo === 'hora' ? 'Hora' : 'Fecha');
    const b = document.createElement('button');
    b.type = 'button';
    b.className = `sel-campo sel-campo-${tipo}`;
    b.setAttribute('aria-haspopup', 'dialog');
    b.setAttribute('aria-expanded', 'false');
    b.setAttribute('aria-label', etiqueta);
    // Dentro de un chip que ya tiene su ícono, no se repite
    const conIcono = !input.parentElement.querySelector(':scope > svg');
    b.innerHTML = `${conIcono ? ICONO[tipo] : ''}<span class="sel-valor"></span>`;
    b.disabled = input.disabled;
    input.after(b);
    input.classList.add('sel-nativo');
    input.tabIndex = -1;
    input.setAttribute('aria-hidden', 'true');
    input._selBoton = b;
    input.showPicker = () => abrir(input, b);

    b.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); abrir(input, b); });
    b.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown') { e.preventDefault(); abrir(input, b); } });
    // Un clic en la etiqueta que lo contiene (o el foco en el input escondido) va al botón
    input.addEventListener('focus', () => b.focus());
    // Si es obligatorio y está vacío: se marca en rojo (el globo con el mensaje lo pone validacion.js)
    input.addEventListener('invalid', (e) => {
      e.preventDefault();
      b.classList.add('invalido');
      const primero = input.form && [...input.form.elements].find((x) => !x.validity.valid);
      if (primero === input) b.focus({ preventScroll: true });
    });
    // Si el código lo deshabilita después
    new MutationObserver(() => { b.disabled = input.disabled; }).observe(input, { attributes: true, attributeFilter: ['disabled'] });
    refrescar(input);
  }

  const SEL = 'input[type="date"], input[type="time"]';
  const revisar = (raiz) => raiz.querySelectorAll?.(SEL).forEach(mejorar);
  revisar(document);
  new MutationObserver((cambios) => cambios.forEach((c) => c.addedNodes.forEach((n) => {
    if (n.nodeType !== 1) return;
    if (n.matches(SEL)) mejorar(n); else revisar(n);
  }))).observe(document.documentElement, { childList: true, subtree: true });

  window.MRSelectores = { abrir: (input) => input.showPicker?.(), cerrar };
})();
