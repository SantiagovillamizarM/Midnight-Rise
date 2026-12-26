// Despliegue suave: todo lo que se abre o se cierra dentro de la app crece y se encoge con suavidad
// (alto, rellenos y márgenes) en vez de aparecer o desaparecer de golpe.
//
// Funciona solo, sin tocar cada pantalla:
//  - Paneles que se muestran/esconden con el atributo `hidden` y tienen [data-desplegable].
//  - Paneles que se crean al abrir y se quitan al cerrar (editor de recordatorios, "Posponer",
//    "Cómo se hace", notas…): ver PANELES. Como esas pantallas vuelven a pintar todo, se reconoce
//    cada panel por su lugar (el id del elemento que lo contiene) y solo se anima si de verdad se
//    abrió o se cerró, no cada vez que se repinta. Al cerrarse, una copia inerte se encoge en su sitio.
//  - Los <details> se animan con CSS (despliegue.css).
// Con "reducir movimiento" no hace nada.
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const PANELES = '.rec-editor, .rec-posponer, .e-como, .e-notas, .sel-como, [data-desplegable-auto]';
  const DURA = 300;
  const CURVA = 'cubic-bezier(.22, 1, .36, 1)';
  const animando = new WeakMap(); // elemento → animación en curso

  // Medidas de la caja para crecer desde cero (alto, rellenos y márgenes verticales)
  function caja(el) {
    const cs = getComputedStyle(el);
    return {
      height: `${el.getBoundingClientRect().height}px`,
      paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom,
      marginTop: cs.marginTop, marginBottom: cs.marginBottom,
    };
  }
  const CERO = { height: '0px', paddingTop: '0px', paddingBottom: '0px', marginTop: '0px', marginBottom: '0px' };

  function animar(el, abrir, alTerminar) {
    animando.get(el)?.cancel();
    const lleno = caja(el);
    // Solo alto, rellenos y márgenes: corren al instante (opacidad y transform esperan al compositor
    // y a veces el cierre no llegaba a verse)
    const desde = abrir ? CERO : lleno;
    const hasta = abrir ? lleno : CERO;
    const antes = el.style.overflow;
    el.style.overflow = 'hidden';
    // Al cerrar se queda en cero (fill) hasta que se esconde de verdad: así no se ve un instante entero
    const a = el.animate([desde, hasta], { duration: abrir ? DURA : DURA * .8, easing: CURVA, fill: abrir ? 'none' : 'forwards' });
    animando.set(el, a);
    const fin = () => {
      if (animando.get(el) !== a) return;
      animando.delete(el);
      alTerminar?.();
      el.style.overflow = antes;
      if (!abrir) a.cancel();
    };
    a.onfinish = fin;
    a.oncancel = () => { if (animando.get(el) === a) { animando.delete(el); el.style.overflow = antes; } };
  }

  // ---------- 1) Paneles con `hidden` y [data-desplegable] ----------
  const ignorar = new WeakSet(); // cambios de `hidden` que hacemos nosotros
  const sinAviso = (el, oculto) => { ignorar.add(el); el.hidden = oculto; };
  function encoger(el) {
    el.dataset.cerrando = '';
    animar(el, false, () => { delete el.dataset.cerrando; sinAviso(el, true); });
  }
  function cambioHidden(el, estabaOculto) {
    if (ignorar.has(el)) { ignorar.delete(el); return; }
    if (estabaOculto && !el.hidden) animar(el, true);
    else if (!estabaOculto && el.hidden) {
      // Ya se escondió: se vuelve a mostrar un momento para encogerlo y luego se esconde de verdad
      sinAviso(el, false);
      encoger(el);
    }
  }
  /** Muestra o esconde un panel [data-desplegable] con animación (aunque esté a mitad de una). */
  function poner(el, mostrar) {
    const cerrando = el.dataset.cerrando !== undefined;
    if (mostrar) {
      if (cerrando) { animando.get(el)?.cancel(); delete el.dataset.cerrando; animar(el, true); }
      else if (el.hidden) el.hidden = false;
    } else if (!el.hidden && !cerrando) {
      el.hidden = true;
    }
  }

  // ---------- 2) Paneles que se crean y se quitan al repintar ----------
  // Lugar = el elemento con id que lo contiene + la clase del panel
  function clave(el) {
    const dueno = el.parentElement?.closest('[data-id], [data-pos], [id]');
    const lugar = dueno ? (dueno.dataset.id && `id:${dueno.dataset.id}`) || (dueno.dataset.pos && `pos:${dueno.dataset.pos}`) || `#${dueno.id}` : '';
    return `${lugar}|${el.classList[0] || el.tagName}`;
  }
  let vistos = new Map(); // clave → { el, padre (clave del dueño), indice }
  const dueno = (el) => el.parentElement?.closest('[data-id], [data-pos], [id]');

  function revisar() {
    const ahora = new Map();
    document.querySelectorAll(PANELES).forEach((el) => {
      if (el.closest('[inert].despliegue-copia')) return;
      const k = clave(el);
      ahora.set(k, { el, padre: el.parentElement, indice: [...el.parentElement.children].indexOf(el) });
      if (!vistos.has(k)) animar(el, true);
    });
    // Los que se cerraron: una copia inerte se encoge donde estaba
    vistos.forEach((v, k) => {
      if (ahora.has(k)) return;
      const lugar = k.split('|')[0];
      let padre = null;
      if (v.padre.isConnected) padre = v.padre;
      else if (lugar.startsWith('id:')) padre = document.querySelector(`[data-id="${CSS.escape(lugar.slice(3))}"]`);
      else if (lugar.startsWith('pos:')) padre = document.querySelector(`[data-pos="${CSS.escape(lugar.slice(4))}"]`);
      else if (lugar.startsWith('#')) padre = document.getElementById(lugar.slice(1));
      if (!padre || !padre.isConnected) return;
      const copia = v.el.cloneNode(true);
      copia.classList.add('despliegue-copia');
      copia.inert = true;
      copia.setAttribute('aria-hidden', 'true');
      copia.querySelectorAll('[id]').forEach((n) => n.removeAttribute('id'));
      padre.insertBefore(copia, padre.children[v.indice] || null);
      animar(copia, false, () => copia.remove());
    });
    vistos = ahora;
  }

  let pendiente = false;
  new MutationObserver((cambios) => {
    for (const c of cambios) {
      if (c.type === 'attributes' && c.target.matches?.('[data-desplegable]')) cambioHidden(c.target, c.oldValue !== null);
      else if (c.type === 'childList' && !pendiente) {
        pendiente = true;
        // Se revisa al final del cambio (las pantallas pintan con innerHTML de una vez)
        queueMicrotask(() => { pendiente = false; revisar(); });
      }
    }
  }).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['hidden'], attributeOldValue: true });

  revisar();

  // Para quien quiera abrir/cerrar algo a mano con la misma animación
  window.MRDespliegue = { poner, abrir: (el) => animar(el, true), cerrar: (el, fin) => animar(el, false, fin) };
})();
