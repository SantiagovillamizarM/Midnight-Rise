// Escritura suave: en los campos de texto, el cursor no salta de letra en letra sino que se desliza
// (como el "smooth typing" de Office). Se esconde el cursor nativo y se dibuja uno propio encima,
// en la posición exacta del cursor real (se mide con una copia invisible del campo).
// Con una selección de texto se ve la selección normal; con "reducir movimiento" se deja el nativo.
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const TIPOS = new Set(['text', 'search', 'email', 'url', 'tel', 'password', '']);
  const sirve = (el) => el && !el.readOnly && !el.disabled
    && (el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && TIPOS.has((el.getAttribute('type') || '').toLowerCase())));

  const COPIAR = ['direction', 'boxSizing', 'width', 'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth',
    'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'fontStyle', 'fontVariant', 'fontWeight', 'fontStretch', 'fontSize',
    'fontFamily', 'lineHeight', 'textAlign', 'textTransform', 'textIndent', 'letterSpacing', 'wordSpacing', 'tabSize', 'fontFeatureSettings'];

  // El cursor y un punto fijo en (0,0) para saber dónde queda el origen del contenedor
  const cursor = document.createElement('i');
  cursor.className = 'cursor-suave';
  cursor.setAttribute('aria-hidden', 'true');
  const origen = document.createElement('i');
  origen.className = 'cursor-suave-origen';
  origen.setAttribute('aria-hidden', 'true');
  const copia = document.createElement('div');
  copia.className = 'cursor-suave-copia';
  copia.setAttribute('aria-hidden', 'true');
  const marca = document.createElement('span');

  let campo = null;
  let pedido = 0;
  let quieto = 0;
  let primero = true;

  function medir() {
    pedido = 0;
    if (!campo || !campo.isConnected || document.activeElement !== campo) return soltar();
    const ini = campo.selectionStart, fin = campo.selectionEnd;
    if (ini === null || ini !== fin) { cursor.classList.add('oculto'); return; }

    const cs = getComputedStyle(campo);
    const area = campo.tagName === 'TEXTAREA';
    COPIAR.forEach((p) => { copia.style[p] = cs[p]; });
    copia.style.whiteSpace = area ? 'pre-wrap' : 'pre';
    copia.style.overflowWrap = area ? 'break-word' : 'normal';
    copia.style.height = 'auto';
    const valor = campo.type === 'password' ? '•'.repeat(campo.value.length) : campo.value;
    copia.textContent = valor.slice(0, ini);
    marca.textContent = valor.slice(ini) || '.';
    copia.append(marca);

    const r = campo.getBoundingClientRect();
    const o = origen.getBoundingClientRect();
    const tam = parseFloat(cs.fontSize) || 16;
    const alto = Math.round(tam * 1.25);
    const linea = parseFloat(cs.lineHeight) || tam * 1.2;
    const x = r.left + marca.offsetLeft + (parseFloat(cs.borderLeftWidth) || 0) - campo.scrollLeft;
    const y = area
      ? r.top + marca.offsetTop + (parseFloat(cs.borderTopWidth) || 0) - campo.scrollTop + (linea - alto) / 2
      : r.top + (r.height - alto) / 2;

    // Fuera del campo (texto desplazado o campo tapado por el scroll): no se dibuja
    const fuera = x < r.left - 1 || x > r.right + 1 || y + alto < r.top || y > r.bottom;
    cursor.classList.toggle('oculto', fuera);
    cursor.style.height = `${alto}px`;
    cursor.style.color = cs.color;
    cursor.classList.toggle('sin-paso', primero);
    cursor.style.transform = `translate(${(x - o.left).toFixed(1)}px, ${(y - o.top).toFixed(1)}px)`;
    if (primero) { void cursor.offsetWidth; primero = false; requestAnimationFrame(() => cursor.classList.remove('sin-paso')); }
  }

  const pedir = () => { if (campo && !pedido) pedido = requestAnimationFrame(medir); };

  // Mientras escribe o mueve el cursor, no parpadea
  function activo() {
    cursor.classList.add('escribiendo');
    clearTimeout(quieto);
    quieto = setTimeout(() => cursor.classList.remove('escribiendo'), 600);
    pedir();
  }

  function tomar(el) {
    campo = el;
    primero = true;
    el.classList.add('cursor-suave-en');
    // Dentro de un <dialog> o popover: el cursor va en esa capa para quedar por encima
    const capa = el.closest('dialog, [popover]') || document.body;
    capa.append(origen, cursor, copia);
    cursor.classList.remove('oculto');
    activo();
  }

  function soltar() {
    campo?.classList.remove('cursor-suave-en');
    campo = null;
    cursor.remove(); origen.remove(); copia.remove();
  }

  document.addEventListener('focusin', (e) => { if (sirve(e.target)) tomar(e.target); else if (campo) soltar(); });
  document.addEventListener('focusout', (e) => { if (e.target === campo) setTimeout(() => { if (document.activeElement !== campo) soltar(); }, 0); });
  document.addEventListener('input', (e) => { if (e.target === campo) activo(); });
  document.addEventListener('keydown', (e) => { if (e.target === campo) activo(); });
  document.addEventListener('selectionchange', pedir);
  document.addEventListener('pointerup', pedir);
  addEventListener('scroll', pedir, { capture: true, passive: true });
  addEventListener('resize', pedir, { passive: true });
  // Si el campo (o la ventana donde está) se anima al abrir, al terminar se vuelve a medir
  document.addEventListener('animationend', pedir, true);
  document.addEventListener('transitionend', (e) => { if (e.target !== cursor) pedir(); }, true);
  visualViewport?.addEventListener('resize', pedir);
  visualViewport?.addEventListener('scroll', pedir);

  // Si la página ya cargó con un campo enfocado (autofocus)
  if (sirve(document.activeElement)) tomar(document.activeElement);
})();
