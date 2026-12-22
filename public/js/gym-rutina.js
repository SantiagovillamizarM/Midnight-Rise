// Formulario de rutina: agregar, mover y quitar ejercicios; plantillas para empezar rápido.
(() => {
  const lista = document.getElementById('filas');
  const vacia = document.getElementById('fila-vacia');
  const catalogo = document.getElementById('catalogo');
  let siguiente = lista.children.length + 1000; // índices únicos para los nombres de los campos

  const PLANTILLAS = {
    pierna: { nombre: 'Pierna', ej: [['Sentadilla', 'pierna', 4, '6-8'], ['Prensa', 'pierna', 3, '10-12'], ['Peso muerto rumano', 'gluteo', 3, '8-10'], ['Extensión de cuádriceps', 'pierna', 3, '12-15'], ['Curl femoral', 'pierna', 3, '10-12'], ['Elevación de talones', 'pierna', 4, '12-15']] },
    empuje: { nombre: 'Empuje', ej: [['Press banca', 'pecho', 4, '6-8'], ['Press inclinado con mancuernas', 'pecho', 3, '8-10'], ['Press militar', 'hombro', 3, '8-10'], ['Elevaciones laterales', 'hombro', 3, '12-15'], ['Fondos', 'pecho', 3, '8-12'], ['Extensión de tríceps en polea', 'brazo', 3, '10-12']] },
    jalon: { nombre: 'Jalón', ej: [['Dominadas', 'espalda', 4, '6-10'], ['Remo con barra', 'espalda', 3, '8-10'], ['Jalón al pecho', 'espalda', 3, '10-12'], ['Face pull', 'hombro', 3, '12-15'], ['Curl con barra', 'brazo', 3, '8-12'], ['Curl martillo', 'brazo', 3, '10-12']] },
    full: { nombre: 'Full body', ej: [['Sentadilla', 'pierna', 3, '8-10'], ['Press banca', 'pecho', 3, '8-10'], ['Remo con barra', 'espalda', 3, '8-10'], ['Press militar', 'hombro', 3, '8-10'], ['Plancha', 'core', 3, '30-60']] },
  };

  function numerar() {
    [...lista.children].forEach((li, i) => {
      li.querySelector('.r-num').textContent = String(i + 1).padStart(2, '0');
    });
    window.MRSuper?.pintar(lista);
  }

  function nuevaFila(datos = {}) {
    const html = vacia.innerHTML.replaceAll('__i__', String(siguiente++));
    lista.insertAdjacentHTML('beforeend', html);
    const li = lista.lastElementChild;
    if (datos.nombre) li.querySelector('[name$="[nombre]"]').value = datos.nombre;
    if (datos.musculo) li.querySelector('[name$="[musculo]"]').value = datos.musculo;
    if (datos.series) li.querySelector('[name$="[series]"]').value = datos.series;
    if (datos.reps) li.querySelector('[name$="[reps]"]').value = datos.reps;
    numerar();
    return li;
  }

  // Pone el ejercicio elegido en la fila (con su músculo)
  function llenar(li, { nombre, musculo }) {
    li.querySelector('[name$="[nombre]"]').value = nombre;
    if (musculo) li.querySelector('[name$="[musculo]"]').value = musculo;
  }

  // "Agregar ejercicio": abre la lista; lo elegido va en la fila vacía (si hay) o en una nueva
  document.getElementById('agregar').addEventListener('click', () => {
    if (!window.MRSelector) return nuevaFila().querySelector('input').focus();
    window.MRSelector.abrir((elegido) => {
      const vacia = [...lista.children].find((li) => !li.querySelector('[name$="[nombre]"]').value.trim());
      llenar(vacia ?? nuevaFila(), elegido);
    });
  });

  lista.addEventListener('click', (e) => {
    const boton = e.target.closest('button');
    if (!boton) return;
    const li = boton.closest('li');

    // Lupa de cada fila: cambiar el ejercicio eligiéndolo de la lista
    if (boton.hasAttribute('data-elegir')) {
      window.MRSelector?.abrir((elegido) => llenar(li, elegido));
      return;
    }

    const S = window.MRSuper;
    const antesSiguiente = li.nextElementSibling;
    if (boton.hasAttribute('data-unir')) {
      S?.alternar(li);
    } else if (boton.hasAttribute('data-quitar')) {
      if (lista.children.length === 1) {
        li.querySelector('[name$="[nombre]"]').value = '';
      } else {
        S?.alQuitar(li);
        li.remove();
      }
    } else if (boton.dataset.mover === '-1' && li.previousElementSibling) {
      lista.insertBefore(li, li.previousElementSibling);
      S?.alMover(li, antesSiguiente);
    } else if (boton.dataset.mover === '1' && li.nextElementSibling) {
      lista.insertBefore(li.nextElementSibling, li);
      S?.alMover(li, antesSiguiente);
    }
    numerar();
  });

  // Si escoge un ejercicio que ya existe, se pone su grupo muscular
  lista.addEventListener('change', (e) => {
    if (!e.target.matches('[name$="[nombre]"]')) return;
    const opcion = [...catalogo.options].find((o) => o.value.toLowerCase() === e.target.value.trim().toLowerCase());
    const select = e.target.closest('li').querySelector('select');
    if (opcion && !select.value) select.value = opcion.dataset.musculo;
  });

  // Plantillas (solo al crear)
  document.getElementById('plantillas')?.addEventListener('click', (e) => {
    const p = PLANTILLAS[e.target.dataset?.plantilla];
    if (!p) return;
    const conDatos = [...lista.querySelectorAll('[name$="[nombre]"]')].some((i) => i.value.trim());
    if (conDatos && !confirm('¿Reemplazar los ejercicios que ya escribiste?')) return;
    lista.innerHTML = '';
    p.ej.forEach(([nombre, musculo, series, reps]) => nuevaFila({ nombre, musculo, series, reps }));
    const nombre = document.querySelector('[name="nombre"]');
    if (!nombre.value.trim()) nombre.value = p.nombre;
  });

  // Rutina nueva: arranca con una fila vacía
  if (!lista.children.length) nuevaFila();
  numerar();
})();
