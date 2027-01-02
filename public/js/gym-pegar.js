// Pegar rutina: lee el texto (gym-leer.js), deja revisar lo que entendió y crea todas las rutinas de una vez.
(() => {
  const $ = (id) => document.getElementById(id);
  const biblioteca = JSON.parse($('datos-biblioteca').textContent).ejercicios;
  const entrada = $('pg-entrada');
  $('pg-cuenta').dataset.vacio = $('pg-cuenta').textContent;
  const form = $('pg-revision');
  const caja = $('pg-rutinas');
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const GUARDADO = 'mr-pegar'; // lo escrito, por si el servidor la devuelve con un error
  const TITULO = [$('pg-titulo').textContent, $('pg-sub').textContent];
  const MAX = 140; // ejercicios en total: más no caben en un solo envío
  const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ---------- Paso 1: el texto ----------
  let leido = { rutinas: [], sobran: [] };
  const totalEjercicios = () => leido.rutinas.reduce((s, r) => s + r.ejercicios.length, 0);
  function contar() {
    leido = MRLeer.rutinas(entrada.value, biblioteca);
    const n = totalEjercicios();
    const c = $('pg-cuenta');
    c.classList.toggle('bien', n > 0);
    c.textContent = n ? `Encontré ${plural(leido.rutinas.length, 'rutina', 'rutinas')} y ${plural(n, 'ejercicio', 'ejercicios')}.`
      : entrada.value.trim() ? 'Todavía no encuentro ejercicios. Escribe uno por línea, así: Press banca 4x10' : $('pg-cuenta').dataset.vacio;
  }
  let reloj = null;
  entrada.addEventListener('input', () => { clearTimeout(reloj); reloj = setTimeout(contar, 200); });

  $('pg-ejemplo').addEventListener('click', () => {
    if (entrada.value.trim() && !confirm('¿Cambiar lo que escribiste por el ejemplo?')) return;
    entrada.value = entrada.placeholder;
    contar();
  });
  if (navigator.clipboard?.readText) {
    $('pg-pegar').hidden = false;
    $('pg-pegar').addEventListener('click', async () => {
      try { entrada.value = (await navigator.clipboard.readText()).slice(0, entrada.maxLength); contar(); } catch { entrada.focus(); }
    });
  }

  // ---------- Paso 2: revisar ----------
  function cambiarPaso(a) {
    const revisar = a === form;
    (revisar ? $('pg-texto') : form).hidden = true;
    a.hidden = false;
    a.classList.remove('entra');
    void a.offsetWidth;
    a.classList.add('entra');
    $('pg-titulo').textContent = revisar ? 'Revisa y crea' : TITULO[0];
    $('pg-sub').textContent = revisar ? 'Cambia lo que no haya quedado bien. Lo marcado en amarillo no estaba claro en el texto.' : TITULO[1];
    scrollTo({ top: 0, behavior: quieto.matches ? 'instant' : 'smooth' });
  }

  function contarFinal() {
    const n = caja.children.length;
    const verbo = reemplazar.querySelector('input').checked ? 'Reemplazar por' : 'Crear';
    $('pg-guardar').textContent = n === 1 ? (verbo === 'Crear' ? 'Crear rutina' : 'Reemplazar por esta rutina') : `${verbo} ${n} rutinas`;
  }

  // ---------- A qué grupo van, y si reemplazan a las que ya están ----------
  const grupo = $('pg-grupo');
  const reemplazar = $('pg-reemplazar');
  function destino() {
    const nuevo = grupo?.value === 'nuevo';
    if (grupo) {
      $('pg-grupo-nuevo').hidden = !nuevo;
      const nombre = $('pg-grupo-nuevo').querySelector('input');
      nombre.disabled = !nuevo;
      nombre.required = nuevo;
    }
    const tiene = +(grupo?.selectedOptions[0]?.dataset.tiene ?? document.querySelector('.pg-destino').dataset.total);
    reemplazar.hidden = !tiene;
    if (!tiene) reemplazar.querySelector('input').checked = false;
    reemplazar.querySelector('small').textContent = tiene === 1 ? 'Se elimina 1 rutina al crear estas. Tus entrenos anteriores se quedan.' : `Se eliminan ${tiene} rutinas al crear estas. Tus entrenos anteriores se quedan.`;
    contarFinal();
  }
  const pedido = new URLSearchParams(location.search).get('grupo'); // la página guardada sin internet no lo trae marcado
  if (grupo && pedido && !document.querySelector('[data-pg-error]') && [...grupo.options].some((o) => o.value === pedido)) grupo.value = pedido;
  grupo?.addEventListener('change', () => { destino(); if (grupo.value === 'nuevo') $('pg-grupo-nuevo').querySelector('input').focus(); });
  reemplazar.addEventListener('change', contarFinal);

  let numero = 0;
  function pintarRutina(r) {
    const i = numero++;
    caja.insertAdjacentHTML('beforeend', $('pg-rutina').innerHTML.replaceAll('__r__', i));
    const s = caja.lastElementChild;
    s.style.setProperty('--n', Math.min(caja.children.length - 1, 8));
    s.querySelector('[name$="[nombre]"]').value = r.nombre;
    s.querySelectorAll('[type="checkbox"]').forEach((c) => { c.checked = r.dias.includes(+c.value); });
    const lista = s.querySelector('.r-lista');
    const filas = MRFilas.crear(lista, { prefijo: `rutinas[${i}][ejercicios]` });
    r.ejercicios.forEach((e) => {
      const li = filas.nueva(e);
      if (e.duda) { li.classList.add('pg-duda'); li.title = 'No estaba claro en el texto: revisa las series y repeticiones.'; }
    });
    s.querySelector('[data-agregar]').addEventListener('click', filas.agregar);
    s.querySelector('[data-quitar-rutina]').addEventListener('click', () => {
      if (caja.children.length === 1) return cambiarPaso($('pg-texto'));
      const quitar = () => { s.remove(); contarFinal(); };
      if (quieto.matches) return quitar();
      s.style.overflow = 'hidden';
      s.animate([{ height: `${s.offsetHeight}px`, opacity: 1 }, { height: 0, opacity: 0, padding: 0, marginTop: '-1rem' }], { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' }).onfinish = quitar;
    });
  }
  // Al corregir una fila deja de estar en duda
  ['input', 'mr-elegido'].forEach((t) => caja.addEventListener(t, (e) => e.target.closest('.pg-duda')?.classList.remove('pg-duda')));

  $('pg-revisar').addEventListener('click', () => {
    clearTimeout(reloj);
    contar();
    if (!leido.rutinas.length) { entrada.focus(); $('pg-cuenta').classList.remove('tiembla'); void $('pg-cuenta').offsetWidth; $('pg-cuenta').classList.add('tiembla'); return; }
    if (totalEjercicios() > MAX) { $('pg-cuenta').textContent = `Son ${totalEjercicios()} ejercicios y caben ${MAX} de una vez. Pega primero una parte.`; return; }
    caja.innerHTML = '';
    leido.rutinas.forEach(pintarRutina);
    destino();
    const sobran = $('pg-sobran');
    sobran.hidden = !leido.sobran.length;
    // Un plan largo trae muchas notas: van plegadas para no tapar las rutinas
    const titulo = leido.sobran.length === 1 ? 'Esta línea no la usé' : `${leido.sobran.length} líneas que no usé (notas, títulos…)`;
    const lineas = `<ul>${leido.sobran.map((l) => `<li>${escapar(l)}</li>`).join('')}</ul>`;
    sobran.innerHTML = leido.sobran.length > 5 ? `<details><summary>${titulo}</summary>${lineas}</details>` : `<strong>${titulo}</strong>${lineas}`;
    cambiarPaso(form);
  });
  $('pg-volver').addEventListener('click', () => cambiarPaso($('pg-texto')));
  form.addEventListener('submit', () => { try { sessionStorage.setItem(GUARDADO, entrada.value); } catch { /* sin espacio */ } });

  // Volvió con un error: se recupera lo escrito
  try {
    if (document.querySelector('[data-pg-error]')) entrada.value = sessionStorage.getItem(GUARDADO) ?? '';
    sessionStorage.removeItem(GUARDADO);
  } catch { /* sin permiso */ }
  if (entrada.value.trim()) contar();
})();
