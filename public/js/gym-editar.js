// Editar un entreno terminado: cambiar, mover, agregar o quitar ejercicios y series.
(() => {
  const form = document.getElementById('editar');
  const bloques = document.getElementById('bloques');
  const bloqueVacio = document.getElementById('bloque-vacio').innerHTML;
  const serieVacia = document.getElementById('serie-vacia').innerHTML;
  const musculos = JSON.parse(document.getElementById('datos-biblioteca').textContent).musculos;
  let siguiente = 1000; // índices únicos para los nombres de los campos (el orden lo da la página)

  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function numerar() {
    bloques.querySelectorAll('.ed-ej').forEach((b) => {
      let n = 0;
      b.querySelectorAll('.ed-serie').forEach((s) => {
        const calent = s.classList.contains('calentamiento');
        const boton = s.querySelector('.ed-n');
        boton.textContent = calent ? 'C' : ++n;
        boton.setAttribute('aria-label', calent ? 'Calentamiento. Toca para volverla serie normal' : `Serie ${n}. Toca para marcarla como calentamiento`);
      });
    });
    window.MRSuper?.pintar(bloques);
  }

  function ponerEjercicio(bloque, { nombre, musculo }) {
    bloque.querySelector('[name$="[nombre]"]').value = nombre;
    bloque.querySelector('[name$="[musculo]"]').value = musculo || '';
    const boton = bloque.querySelector('.ed-nombre');
    boton.querySelector('strong').textContent = nombre;
    boton.querySelector('small').textContent = musculos[musculo] ?? 'Toca para cambiar';
    boton.setAttribute('aria-label', `Cambiar ejercicio: ${nombre}`);
  }

  function nuevaSerie(bloque, copiar = true) {
    const lista = bloque.querySelector('.ed-series');
    const ultima = lista.lastElementChild;
    lista.insertAdjacentHTML('beforeend', serieVacia.replaceAll('__k__', bloque.dataset.k).replaceAll('__j__', String(siguiente++)));
    const nueva = lista.lastElementChild;
    // Lo normal es repetir el mismo peso
    if (copiar && ultima) nueva.querySelector('[name$="[peso]"]').value = ultima.querySelector('[name$="[peso]"]').value;
    numerar();
    return nueva;
  }

  // Agregar ejercicio: se elige de la lista y queda con una serie para llenar
  document.getElementById('agregar').addEventListener('click', () => {
    window.MRSelector.abrir((elegido) => {
      const k = String(siguiente++);
      bloques.insertAdjacentHTML('beforeend', bloqueVacio.replaceAll('__k__', k).replaceAll('__nombre__', escapar(elegido.nombre)));
      const bloque = bloques.lastElementChild;
      ponerEjercicio(bloque, elegido);
      numerar();
      bloque.scrollIntoView({ behavior: 'smooth', block: 'center' });
      bloque.querySelector('[name$="[peso]"]').focus({ preventScroll: true });
    });
  });

  bloques.addEventListener('click', (ev) => {
    const bloque = ev.target.closest('.ed-ej');
    if (!bloque) return;

    if (ev.target.closest('[data-unir]')) {
      window.MRSuper?.alternar(bloque);
      numerar();
    } else if (ev.target.closest('[data-cambiar]')) {
      window.MRSelector.abrir((elegido) => ponerEjercicio(bloque, elegido));
    } else if (ev.target.closest('[data-tipo]')) {
      const serie = ev.target.closest('.ed-serie');
      const calent = serie.classList.toggle('calentamiento');
      serie.querySelector('[data-calentamiento]').value = calent ? '1' : '0';
      numerar();
    } else if (ev.target.closest('[data-mas]')) {
      nuevaSerie(bloque).querySelector('[name$="[reps]"]').focus();
    } else if (ev.target.closest('[data-quitar-serie]')) {
      ev.target.closest('.ed-serie').remove();
      if (!bloque.querySelector('.ed-serie')) { // sin series, el ejercicio sobra
        window.MRSuper?.alQuitar(bloque);
        bloque.remove();
      }
      numerar();
    } else if (ev.target.closest('[data-quitar]')) {
      const nombre = bloque.querySelector('.ed-nombre strong').textContent;
      if (confirm(`¿Quitar «${nombre}» de este entreno?`)) {
        window.MRSuper?.alQuitar(bloque);
        bloque.remove();
        numerar();
      }
    } else if (ev.target.closest('[data-mover]')) {
      const paso = +ev.target.closest('[data-mover]').dataset.mover;
      const otro = paso < 0 ? bloque.previousElementSibling : bloque.nextElementSibling;
      const antesSiguiente = bloque.nextElementSibling;
      if (otro) {
        paso < 0 ? otro.before(bloque) : otro.after(bloque);
        window.MRSuper?.alMover(bloque, antesSiguiente);
        numerar();
      }
    }
  });

  // Enter en el peso salta a las reps (en el celular, "siguiente")
  bloques.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Enter' || !ev.target.matches('[name$="[peso]"]')) return;
    ev.preventDefault();
    ev.target.closest('.ed-serie').querySelector('[name$="[reps]"]').focus();
  });

  form.addEventListener('submit', (ev) => {
    if (!bloques.querySelector('.ed-ej')) {
      ev.preventDefault();
      alert('Deja al menos un ejercicio. Si quieres borrar el entreno completo, usa "Eliminar entreno" en el resumen.');
      return;
    }
    form.querySelector('[type=submit]').disabled = true;
  });

  numerar();
})();
