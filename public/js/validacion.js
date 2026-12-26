// Mensajes de "falta llenar este campo" con el estilo de la app, en vez del globo del navegador.
// Escucha el evento "invalid" de cualquier campo, cancela el globo nativo y muestra uno propio
// debajo del primer campo con error (con un mensaje claro en español).
(() => {
  let globo = null;
  let mostrado = false; // solo el primer campo con error de cada intento
  let quitar = null;

  function mensaje(el) {
    const v = el.validity;
    if (v.customError) return el.validationMessage;
    if (v.valueMissing) {
      if (el.dataset.falta) return el.dataset.falta; // mensaje propio del campo
      if (el.type === 'checkbox') return 'Marca esta casilla para seguir.';
      if (el.type === 'radio' || el.tagName === 'SELECT') return 'Elige una opción.';
      if (el.type === 'file') return 'Elige un archivo.';
      if (el.type === 'date') return 'Elige una fecha.';
      if (el.type === 'time') return 'Elige una hora.';
      return 'Te falta escribir esto.';
    }
    if (v.typeMismatch) return el.type === 'email' ? 'Escribe un correo válido (ej.: nombre@correo.com).' : el.type === 'url' ? 'Escribe un enlace válido.' : 'Revisa lo que escribiste.';
    if (v.tooShort) return `Escribe al menos ${el.minLength} caracteres (llevas ${el.value.length}).`;
    if (v.tooLong) return `Máximo ${el.maxLength} caracteres.`;
    if (v.rangeUnderflow) return `El mínimo es ${el.min}.`;
    if (v.rangeOverflow) return `El máximo es ${el.max}.`;
    if (v.badInput) return 'Escribe un número válido.';
    if (v.stepMismatch) return 'Ese valor no es válido.';
    if (v.patternMismatch) return el.title || 'Revisa el formato.';
    return el.validationMessage || 'Revisa este campo.';
  }

  function esconder() {
    if (!globo) return;
    quitar?.();
    quitar = null;
    if (globo.matches(':popover-open')) globo.hidePopover();
  }

  function mostrar(el) {
    if (!globo) {
      globo = document.createElement('div');
      globo.className = 'aviso-campo';
      globo.setAttribute('popover', 'manual');
      globo.setAttribute('role', 'alert');
      globo.innerHTML = '<span class="aviso-campo-icono" aria-hidden="true">!</span><span class="aviso-campo-txt"></span>';
    }
    esconder();
    // El elemento visible del campo (los selectores propios esconden el input original)
    const ancla = el.classList.contains('sel-nativo') ? el.nextElementSibling || el : el.type === 'radio' || el.type === 'checkbox' ? el.closest('label, fieldset') || el : el;
    const casa = ancla.closest('dialog[open]') || document.body;
    if (globo.parentNode !== casa) casa.append(globo);
    globo.querySelector('.aviso-campo-txt').textContent = mensaje(el);
    globo.showPopover();

    const ubicar = () => {
      const r = ancla.getBoundingClientRect();
      const w = globo.offsetWidth;
      const x = Math.min(Math.max(8, r.left + 12), innerWidth - w - 8);
      let y = r.bottom + 10;
      const arriba = y + globo.offsetHeight > innerHeight - 8;
      if (arriba) y = r.top - globo.offsetHeight - 10;
      globo.classList.toggle('arriba', arriba);
      globo.style.left = `${x}px`;
      globo.style.top = `${y}px`;
      globo.style.setProperty('--flecha', `${Math.min(Math.max(r.left + 28 - x, 16), w - 16)}px`);
    };
    ubicar();

    // Se va cuando la persona corrige el campo, sale de él o pasan unos segundos
    const alCambiar = () => { if (el.validity.valid) esconder(); };
    const t = setTimeout(esconder, 5000);
    el.addEventListener('input', alCambiar);
    el.addEventListener('change', alCambiar);
    el.addEventListener('blur', esconder, { once: true });
    addEventListener('scroll', ubicar, { passive: true, capture: true });
    addEventListener('resize', ubicar, { passive: true });
    quitar = () => {
      clearTimeout(t);
      el.removeEventListener('input', alCambiar);
      el.removeEventListener('change', alCambiar);
      el.removeEventListener('blur', esconder);
      removeEventListener('scroll', ubicar, { capture: true });
      removeEventListener('resize', ubicar);
    };
  }

  document.addEventListener('invalid', (e) => {
    const el = e.target;
    e.preventDefault(); // sin globo del navegador
    if (mostrado) return;
    mostrado = true;
    setTimeout(() => { mostrado = false; }, 0);
    // Los selectores de fecha/hora abren su panel; el resto recibe el foco
    if (!el.classList.contains('sel-nativo')) el.focus({ preventScroll: true });
    (el.classList.contains('sel-nativo') ? el.nextElementSibling || el : el).scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
    // Espera a que el foco y el desplazamiento terminen para ubicar el globo
    requestAnimationFrame(() => mostrar(el));
  }, true);
})();
