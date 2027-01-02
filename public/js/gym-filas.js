// Lista de ejercicios de una rutina: agregar, mover, quitar, elegir de la biblioteca y unir en superserie.
// La usan el formulario de una rutina (gym-rutina.js) y el de pegar varias (gym-pegar.js).
window.MRFilas = (() => {
  const vacia = document.getElementById('fila-vacia');
  const catalogo = document.getElementById('catalogo');
  let siguiente = 1000; // índices únicos para los nombres de los campos
  const campo = (li, n) => li.querySelector(`[name$="[${n}]"]`);

  /** prefijo: 'ejercicios' o 'rutinas[2][ejercicios]' */
  function crear(lista, { prefijo = 'ejercicios', alCambiar = () => {} } = {}) {
    function numerar() {
      [...lista.children].forEach((li, i) => { li.querySelector('.r-num').textContent = String(i + 1).padStart(2, '0'); });
      window.MRSuper?.pintar(lista);
      alCambiar();
    }

    function nueva(datos = {}) {
      lista.insertAdjacentHTML('beforeend', vacia.innerHTML.replaceAll('ejercicios[__i__]', `${prefijo}[${siguiente++}]`));
      const li = lista.lastElementChild;
      for (const k of ['nombre', 'musculo', 'series', 'reps']) if (datos[k]) campo(li, k).value = datos[k];
      if (datos.superserie) campo(li, 'superserie').value = '1';
      numerar();
      return li;
    }

    // Pone el ejercicio elegido en la fila (con su músculo)
    function llenar(li, { nombre, musculo }) {
      campo(li, 'nombre').value = nombre;
      if (musculo) campo(li, 'musculo').value = musculo;
      li.dispatchEvent(new CustomEvent('mr-elegido', { bubbles: true }));
    }

    /** Abre la lista; lo elegido va en la fila vacía (si hay) o en una nueva */
    function agregar() {
      if (!window.MRSelector) return nueva().querySelector('input').focus();
      window.MRSelector.abrir((elegido) => {
        llenar([...lista.children].find((li) => !campo(li, 'nombre').value.trim()) ?? nueva(), elegido);
      });
    }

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
          campo(li, 'nombre').value = '';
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
      const select = campo(e.target.closest('li'), 'musculo');
      if (opcion && !select.value) select.value = opcion.dataset.musculo;
    });

    return { nueva, agregar, numerar };
  }

  return { crear };
})();
