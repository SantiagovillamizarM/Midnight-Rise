// Formulario de rutina: sus ejercicios (gym-filas.js) y plantillas para empezar rápido.
(() => {
  const lista = document.getElementById('filas');
  const filas = MRFilas.crear(lista);

  const PLANTILLAS = {
    pierna: { nombre: 'Pierna', ej: [['Sentadilla', 'pierna', 4, '6-8'], ['Prensa', 'pierna', 3, '10-12'], ['Peso muerto rumano', 'gluteo', 3, '8-10'], ['Extensión de cuádriceps', 'pierna', 3, '12-15'], ['Curl femoral', 'pierna', 3, '10-12'], ['Elevación de talones', 'pierna', 4, '12-15']] },
    empuje: { nombre: 'Empuje', ej: [['Press banca', 'pecho', 4, '6-8'], ['Press inclinado con mancuernas', 'pecho', 3, '8-10'], ['Press militar', 'hombro', 3, '8-10'], ['Elevaciones laterales', 'hombro', 3, '12-15'], ['Fondos', 'pecho', 3, '8-12'], ['Extensión de tríceps en polea', 'brazo', 3, '10-12']] },
    jalon: { nombre: 'Jalón', ej: [['Dominadas', 'espalda', 4, '6-10'], ['Remo con barra', 'espalda', 3, '8-10'], ['Jalón al pecho', 'espalda', 3, '10-12'], ['Face pull', 'hombro', 3, '12-15'], ['Curl con barra', 'brazo', 3, '8-12'], ['Curl martillo', 'brazo', 3, '10-12']] },
    full: { nombre: 'Full body', ej: [['Sentadilla', 'pierna', 3, '8-10'], ['Press banca', 'pecho', 3, '8-10'], ['Remo con barra', 'espalda', 3, '8-10'], ['Press militar', 'hombro', 3, '8-10'], ['Plancha', 'core', 3, '30-60']] },
  };

  const grupo = document.querySelector('[data-elige-grupo]');
  const pedido = new URLSearchParams(location.search).get('grupo'); // la página guardada sin internet no lo trae marcado
  if (grupo && pedido && [...grupo.options].some((o) => o.value === pedido)) grupo.value = pedido;

  document.getElementById('agregar').addEventListener('click', filas.agregar);

  // Plantillas (solo al crear)
  document.getElementById('plantillas')?.addEventListener('click', (e) => {
    const p = PLANTILLAS[e.target.dataset?.plantilla];
    if (!p) return;
    const conDatos = [...lista.querySelectorAll('[name$="[nombre]"]')].some((i) => i.value.trim());
    if (conDatos && !confirm('¿Reemplazar los ejercicios que ya escribiste?')) return;
    lista.innerHTML = '';
    p.ej.forEach(([nombre, musculo, series, reps]) => filas.nueva({ nombre, musculo, series, reps }));
    const nombre = document.querySelector('[name="nombre"]');
    if (!nombre.value.trim()) nombre.value = p.nombre;
  });

  // Rutina nueva: arranca con una fila vacía
  if (!lista.children.length) filas.nueva();
  filas.numerar();
})();
