// Perfil del gym: asistente de un paso a la vez (sin JS se ve el formulario completo y funciona igual).
(() => {
  const form = document.getElementById('pf');
  if (!form) return;

  const pasos = [...form.querySelectorAll('.pf-paso')];
  const puntos = [...form.querySelectorAll('.pf-puntos li')];
  const barra = document.getElementById('pf-barra');
  const atras = document.getElementById('pf-atras');
  const siguiente = document.getElementById('pf-siguiente');
  const guardar = document.getElementById('pf-guardar');
  const total = pasos.length;
  let actual = Math.min(+form.dataset.inicio || 0, total - 1);
  let hecho = actual; // hasta dónde llegó (los puntos de antes se pueden tocar)

  form.classList.add('pf-js');
  atras.hidden = false;

  const MENSAJES = {
    nacimiento: 'Escribe tu fecha de nacimiento.',
    sexo: 'Elige una opción.',
    altura: 'Escribe tu altura en centímetros (entre 100 y 230).',
    peso: 'Escribe tu peso en kg (entre 25 y 300).',
    nivel: 'Elige cuánto llevas entrenando.',
    objetivo: 'Elige tu objetivo principal.',
    dias: 'Elige cuántos días por semana.',
    minutos: 'Elige cuánto tiempo tienes por entreno.',
  };

  const numero = (v) => parseFloat(String(v).replace(',', '.'));

  function edad() {
    const v = form.nacimiento.value;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return null;
    const [a, m, d] = v.split('-').map(Number);
    const hoy = MRZona.ahora();
    let e = hoy.getFullYear() - a;
    if (hoy.getMonth() + 1 < m || (hoy.getMonth() + 1 === m && hoy.getDate() < d)) e--;
    return e;
  }

  // Valida un campo; devuelve el mensaje de error o ''
  function revisar(nombre) {
    const campo = form.elements[nombre];
    if (!campo) return '';
    if (campo instanceof RadioNodeList || campo.type === 'radio') {
      return form.querySelector(`input[name="${nombre}"]:checked`) ? '' : MENSAJES[nombre];
    }
    const v = campo.value.trim();
    if (nombre === 'nacimiento') {
      const e = edad();
      if (e === null) return MENSAJES.nacimiento;
      if (e < +campo.dataset.min) return `Para usar el gym de la app necesitas tener al menos ${campo.dataset.min} años.`;
      if (e > 100 || e < 0) return 'Revisa tu fecha de nacimiento.';
      return '';
    }
    if (nombre === 'altura') {
      const n = numero(v);
      return Number.isInteger(n) && n >= 100 && n <= 230 ? '' : MENSAJES.altura;
    }
    if (nombre === 'peso') {
      const n = numero(v);
      return /^\d{1,3}([.,]\d{1,2})?$/.test(v) && n >= 25 && n <= 300 ? '' : MENSAJES.peso;
    }
    return '';
  }

  function nombresDe(paso) {
    return [...new Set([...paso.querySelectorAll('input[required]')].map((i) => i.name))];
  }

  function marcar(paso, nombre, mensaje) {
    const campo = paso.querySelector(`[name="${nombre}"]`);
    const caja = campo.closest('.r-campo') || campo.closest('.pf-paso');
    let nota = caja.querySelector(`.pf-error[data-de="${nombre}"]`) || caja.querySelector('.pf-error:not([data-de])');
    paso.querySelectorAll(`[name="${nombre}"]`).forEach((i) => i.toggleAttribute('aria-invalid', !!mensaje));
    if (!mensaje) { nota?.remove(); return; }
    if (!nota) {
      nota = document.createElement('small');
      nota.className = 'pf-error';
      caja.appendChild(nota);
    }
    nota.dataset.de = nombre;
    nota.textContent = mensaje;
  }

  // ¿El paso está bien? (con marcar = muestra los errores)
  function valido(i, mostrar = true) {
    let primero = null;
    for (const nombre of nombresDe(pasos[i])) {
      const m = revisar(nombre);
      if (mostrar) marcar(pasos[i], nombre, m);
      if (m && !primero) primero = pasos[i].querySelector(`[name="${nombre}"]`);
    }
    if (primero && mostrar) primero.focus({ preventScroll: true });
    return !primero;
  }

  function ir(i, enfocar = true) {
    actual = Math.max(0, Math.min(i, total - 1));
    hecho = Math.max(hecho, actual);
    pasos.forEach((p, n) => {
      p.hidden = n !== actual;
      p.classList.toggle('pf-actual', n === actual);
    });
    puntos.forEach((p, n) => {
      p.classList.toggle('pf-hecho', n < actual);
      p.classList.toggle('pf-aqui', n === actual);
      p.classList.toggle('pf-puede', n <= hecho && n !== actual);
    });
    barra.style.transform = `scaleX(${(actual + 1) / total})`;
    form.dispatchEvent(new CustomEvent('pf-paso', { detail: actual }));
    atras.disabled = actual === 0;
    const ultimo = actual === total - 1;
    siguiente.hidden = ultimo;
    guardar.hidden = !ultimo;
    if (enfocar) {
      form.scrollIntoView({ block: 'start', behavior: 'smooth' });
      const primero = pasos[actual].querySelector('input:checked, input:not([type=radio]):not([type=checkbox])')
        || pasos[actual].querySelector('input');
      primero?.focus({ preventScroll: true });
    }
  }

  siguiente.addEventListener('click', () => { if (valido(actual)) ir(actual + 1); });
  atras.addEventListener('click', () => ir(actual - 1));

  // Tocar un punto del progreso: hacia atrás siempre; hacia adelante si los pasos de en medio están bien
  puntos.forEach((p, n) => p.addEventListener('click', () => {
    if (n <= actual) return ir(n);
    for (let k = actual; k < n; k++) {
      if (!valido(k, k === actual)) return k === actual ? null : ir(k);
    }
    ir(n);
  }));

  // Enter en un campo de texto = siguiente (no mandar el formulario a medias)
  form.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target.matches('input:not([type=checkbox])') && actual < total - 1) {
      e.preventDefault();
      siguiente.click();
    }
  });

  // Elegir una carta o un chip de opción única: avanza solo en los pasos de una sola pregunta
  form.addEventListener('change', (e) => {
    const t = e.target;
    if (t.matches('input[aria-invalid]')) marcar(pasos[actual], t.name, revisar(t.name));
    if (t.type === 'radio' && t.closest('.pf-cartas') && nombresDe(pasos[actual]).length === 1) {
      setTimeout(() => { if (pasos[actual].contains(t)) siguiente.click(); }, 280);
    }
    if (t.name === 'sexo') sexo();
    datos();
  });
  form.addEventListener('input', (e) => {
    if (e.target.matches('input[aria-invalid]')) marcar(pasos[actual], e.target.name, revisar(e.target.name));
    datos();
  });

  form.addEventListener('submit', (e) => {
    for (let k = 0; k < total; k++) {
      if (!valido(k, false)) {
        e.preventDefault();
        ir(k);
        valido(k);
        return;
      }
    }
    guardar.disabled = true;
    guardar.classList.add('pf-enviando');
  });

  // "Embarazo" solo para mujer
  function sexo() {
    const mujer = form.querySelector('input[name="sexo"]:checked')?.value === 'mujer';
    form.querySelectorAll('[data-solo="mujer"]').forEach((l) => {
      l.hidden = !mujer;
      if (!mujer) l.querySelector('input').checked = false;
    });
  }

  // Lo que se calcula al vuelo: edad e IMC
  const txtEdad = document.getElementById('pf-edad');
  const txtImc = document.getElementById('pf-imc');
  function datos() {
    const e = edad();
    txtEdad.textContent = e !== null && e >= 0 && e <= 120 ? `${e} años${e < 18 ? ' · te cuidaremos con los pesos máximos' : e >= 60 ? ' · ajustaremos los consejos a tu edad' : ''}` : '';
    const h = numero(form.altura.value) / 100;
    const p = numero(form.peso.value);
    if (h >= 1 && h <= 2.3 && p >= 25 && p <= 300) {
      const imc = p / (h * h);
      const que = e !== null && e < 18 ? '' : imc < 18.5 ? ' · bajo' : imc < 25 ? ' · normal' : imc < 30 ? ' · alto' : ' · muy alto';
      txtImc.textContent = `IMC ${imc.toFixed(1).replace('.', ',')}${que}. Es solo una referencia: no distingue músculo de grasa.`;
    } else {
      txtImc.textContent = '';
    }
  }

  form.nacimiento.dataset.min = 10;
  sexo();
  datos();
  ir(actual, false);
})();
