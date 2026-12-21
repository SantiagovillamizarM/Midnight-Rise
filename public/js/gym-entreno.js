// Entreno en vivo: series con peso y repeticiones, guardado automático,
// cronómetro, descanso entre series y pantalla siempre encendida.
(() => {
  const datos = JSON.parse(document.getElementById('datos-entreno').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const lista = document.getElementById('ejercicios');
  const estado = document.getElementById('estado');
  const progreso = document.getElementById('progreso');
  const catalogo = document.getElementById('catalogo');
  const pendientes = new Set(); // guardados en camino (para no terminar antes de que lleguen)

  // ---------- Hablar con el servidor ----------
  async function api(metodo, url, cuerpo) {
    const res = await fetch(url, {
      method: metodo,
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: cuerpo ? JSON.stringify(cuerpo) : undefined,
    });
    if (res.status === 401) { location.href = '/app/entrar'; throw new Error('sin sesión'); }
    if (res.status === 419) { location.reload(); throw new Error('token vencido'); }
    if (!res.ok) throw new Error('Error ' + res.status);
    return res.status === 204 ? null : res.json();
  }

  function guardar(promesa) {
    pendientes.add(promesa);
    promesa
      .then(() => avisar(''))
      .catch(() => avisar('No se pudo guardar. Revisa tu conexión: lo que escribas se guarda al volver.'))
      .finally(() => pendientes.delete(promesa));
    return promesa;
  }

  function avisar(texto) {
    estado.textContent = texto;
    estado.hidden = !texto;
  }

  // ---------- Utilidades ----------
  const numero = (v) => {
    const n = parseFloat(String(v).replace(',', '.'));
    return Number.isFinite(n) ? n : null;
  };
  const kg = (n) => (n === null || n === undefined ? '' : String(+n).replace('.', ','));
  const icono = (nombre) => `<svg aria-hidden="true"><use href="#i-${nombre}"/></svg>`;
  const escapar = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // Lo de la vez pasada para la serie i (si hizo menos series, se usa la última)
  function anterior(ej, i) {
    return ej.anterior[i] ?? ej.anterior[ej.anterior.length - 1] ?? null;
  }

  // ---------- Dibujar ----------
  function fila(ej, s, i) {
    const ant = anterior(ej, i);
    const antTexto = ej.anterior[i] ? (ant.peso ? `${kg(ant.peso)} × ${ant.reps}` : `${ant.reps} reps`) : '—';
    const phPeso = ant?.peso ? kg(ant.peso) : 'kg';
    const phReps = ant?.reps ?? s.objetivo ?? 'reps';
    return `
      <div class="e-fila ${s.hecha ? 'hecha' : ''}" data-id="${s.id}">
        <span class="e-n">${i + 1}</span>
        <span class="e-ant">${antTexto}</span>
        <input class="e-peso" type="text" inputmode="decimal" value="${kg(s.peso)}" placeholder="${phPeso}" aria-label="Peso en kg, serie ${i + 1}">
        <input class="e-reps" type="text" inputmode="numeric" value="${s.reps ?? ''}" placeholder="${phReps}" aria-label="Repeticiones, serie ${i + 1}">
        <button type="button" class="e-check" aria-pressed="${s.hecha}" aria-label="Serie ${i + 1} hecha">${icono('chulo')}</button>
      </div>`;
  }

  function bloque(ej) {
    const hechas = ej.series.filter((s) => s.hecha).length;
    return `
      <section class="e-ej tarjeta ${hechas === ej.series.length && hechas ? 'completo' : ''}" data-pos="${ej.posicion}">
        <header class="e-ej-cabeza">
          <div>
            <a href="${ej.url}" class="e-ej-nombre">${escapar(ej.nombre)}</a>
            <small>${escapar(ej.musculo)}${ej.series[0]?.objetivo ? ` · objetivo ${escapar(ej.series[0].objetivo)} reps` : ''}</small>
          </div>
          <span class="e-ej-cuenta">${hechas}/${ej.series.length}</span>
        </header>
        <div class="e-tabla">
          <div class="e-fila e-titulos" aria-hidden="true"><span>#</span><span>Anterior</span><span>Kg</span><span>Reps</span><span></span></div>
          ${ej.series.map((s, i) => fila(ej, s, i)).join('')}
        </div>
        <footer class="e-ej-pie">
          <button type="button" data-accion="mas">${icono('sumar')} Serie</button>
          <button type="button" data-accion="menos">${icono('menos')} Quitar serie</button>
        </footer>
      </section>`;
  }

  function dibujar() {
    lista.innerHTML = datos.ejercicios.length
      ? datos.ejercicios.map(bloque).join('')
      : '<div class="vacio"><span class="icono">' + icono('pesa') + '</span><p>Entreno libre: agrega abajo tu primer ejercicio.</p></div>';
    contar();
  }

  function contar() {
    const todas = datos.ejercicios.flatMap((e) => e.series);
    const hechas = todas.filter((s) => s.hecha).length;
    progreso.textContent = todas.length
      ? `${hechas} de ${todas.length} series hechas.`
      : 'Agrega un ejercicio para empezar.';
  }

  function buscar(id) {
    for (const ej of datos.ejercicios) {
      const i = ej.series.findIndex((s) => s.id === id);
      if (i >= 0) return { ej, s: ej.series[i], i };
    }
    return null;
  }

  function redibujarBloque(ej) {
    const viejo = lista.querySelector(`[data-pos="${ej.posicion}"]`);
    const plantilla = document.createElement('template');
    plantilla.innerHTML = bloque(ej).trim();
    viejo.replaceWith(plantilla.content.firstChild);
    contar();
  }

  // ---------- Escribir peso / repeticiones (se guarda solo) ----------
  const esperas = new Map();
  lista.addEventListener('input', (e) => {
    const input = e.target.closest('.e-peso, .e-reps');
    if (!input) return;
    const id = +input.closest('.e-fila').dataset.id;
    const campo = input.classList.contains('e-peso') ? 'peso' : 'reps';
    const clave = id + campo;
    clearTimeout(esperas.get(clave));
    esperas.set(clave, setTimeout(() => {
      const r = buscar(id);
      if (!r) return;
      const valor = campo === 'peso' ? numero(input.value) : (numero(input.value) === null ? null : Math.round(numero(input.value)));
      r.s[campo] = valor;
      guardar(api('PATCH', `/app/gym/series/${id}`, { [campo]: valor }));
    }, 500));
  });

  // Enter en peso → salta a reps; Enter en reps → marca la serie
  lista.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    const input = e.target.closest('.e-peso, .e-reps');
    if (!input) return;
    e.preventDefault();
    if (input.classList.contains('e-peso')) input.nextElementSibling.focus();
    else input.closest('.e-fila').querySelector('.e-check').click();
  });

  // ---------- Botones de cada ejercicio ----------
  lista.addEventListener('click', async (e) => {
    const check = e.target.closest('.e-check');
    if (check) return marcar(check);

    const accion = e.target.closest('[data-accion]');
    if (!accion) return;
    const ej = datos.ejercicios.find((x) => x.posicion === +accion.closest('.e-ej').dataset.pos);

    if (accion.dataset.accion === 'mas') {
      accion.disabled = true;
      try {
        const r = await guardar(api('POST', `/app/gym/entrenos/${datos.id}/series`, { ejercicio: ej.id }));
        ej.series.push(r.serie);
        redibujarBloque(ej);
      } finally { accion.disabled = false; }
    }

    if (accion.dataset.accion === 'menos') {
      // Quita la última serie sin hacer; si todas están hechas, pregunta
      let s = [...ej.series].reverse().find((x) => !x.hecha);
      if (!s) {
        s = ej.series[ej.series.length - 1];
        if (!confirm('Todas las series están hechas. ¿Quitar la última?')) return;
      }
      await guardar(api('DELETE', `/app/gym/series/${s.id}`));
      ej.series = ej.series.filter((x) => x !== s);
      if (!ej.series.length) {
        datos.ejercicios = datos.ejercicios.filter((x) => x !== ej);
        dibujar();
      } else {
        redibujarBloque(ej);
      }
    }
  });

  async function marcar(boton) {
    const filaEl = boton.closest('.e-fila');
    const r = buscar(+filaEl.dataset.id);
    if (!r) return;
    const { ej, s, i } = r;

    if (s.hecha) {
      s.hecha = false;
      redibujarBloque(ej);
      return guardar(api('PATCH', `/app/gym/series/${s.id}`, { hecha: false }));
    }

    // Si dejó vacío, se usa lo de la vez pasada (lo que se ve en gris)
    const pesoInput = filaEl.querySelector('.e-peso');
    const repsInput = filaEl.querySelector('.e-reps');
    const ant = anterior(ej, i);
    let peso = numero(pesoInput.value);
    let reps = numero(repsInput.value);
    if (peso === null && ant?.peso) peso = ant.peso;
    if (reps === null) reps = ant?.reps ?? (/^\d+$/.test(s.objetivo ?? '') ? +s.objetivo : null);

    if (reps === null) {
      repsInput.focus();
      repsInput.classList.add('falta');
      setTimeout(() => repsInput.classList.remove('falta'), 600);
      return;
    }

    Object.assign(s, { peso, reps: Math.round(reps), hecha: true });
    redibujarBloque(ej);
    if (navigator.vibrate) navigator.vibrate(15);
    empezarDescanso();
    guardar(api('PATCH', `/app/gym/series/${s.id}`, { peso, reps: s.reps, hecha: true }))
      .then((r) => window.MRAlertas?.mostrar(r?.alertas), () => {}); // el error ya lo avisa guardar()
  }

  // ---------- Agregar ejercicio ----------
  const nuevo = document.getElementById('nuevo-ejercicio');
  nuevo.nombre.addEventListener('change', () => {
    const o = [...catalogo.options].find((x) => x.value.toLowerCase() === nuevo.nombre.value.trim().toLowerCase());
    if (o && !nuevo.musculo.value) nuevo.musculo.value = o.dataset.musculo;
  });
  nuevo.addEventListener('submit', async (e) => {
    e.preventDefault();
    const nombre = nuevo.nombre.value.trim();
    if (!nombre) return;
    const boton = nuevo.querySelector('button');
    boton.disabled = true;
    try {
      const r = await guardar(api('POST', `/app/gym/entrenos/${datos.id}/series`, { nombre, musculo: nuevo.musculo.value || null }));
      datos.ejercicios.push({ ...r.ejercicio, series: [r.serie] });
      dibujar();
      nuevo.reset();
      lista.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (![...catalogo.options].some((o) => o.value === r.ejercicio.nombre)) {
        catalogo.insertAdjacentHTML('beforeend', `<option value="${escapar(r.ejercicio.nombre)}"></option>`);
      }
    } finally { boton.disabled = false; }
  });

  // ---------- Terminar / descartar ----------
  document.getElementById('terminar').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const sinMarcar = datos.ejercicios.flatMap((x) => x.series).filter((s) => !s.hecha).length;
    if (sinMarcar && !confirm(`Tienes ${sinMarcar} ${sinMarcar === 1 ? 'serie' : 'series'} sin marcar: no se guardarán. ¿Terminar?`)) return;
    form.querySelector('button').disabled = true;
    await Promise.allSettled([...pendientes]);
    localStorage.removeItem('mr-descanso-fin');
    form.submit();
  });
  document.getElementById('descartar').addEventListener('submit', (e) => {
    if (!confirm('¿Descartar este entreno? Se borran todas las series.')) e.preventDefault();
    else localStorage.removeItem('mr-descanso-fin');
  });

  // ---------- Cronómetro ----------
  const inicio = new Date(datos.inicio).getTime();
  const crono = document.getElementById('cronometro');
  const dos = (n) => String(n).padStart(2, '0');
  function tic() {
    const s = Math.max(0, Math.floor((Date.now() - inicio) / 1000));
    const h = Math.floor(s / 3600);
    crono.textContent = (h ? h + ':' : '') + dos(Math.floor(s / 60) % 60) + ':' + dos(s % 60);
  }
  tic();
  setInterval(tic, 1000);

  // ---------- Descanso entre series ----------
  const caja = document.getElementById('descanso');
  const barra = document.getElementById('descanso-barra');
  const texto = document.getElementById('descanso-tiempo');
  let total = +(localStorage.getItem('mr-descanso') || 90);
  let fin = +(localStorage.getItem('mr-descanso-fin') || 0);
  let reloj = null;

  function empezarDescanso() {
    fin = Date.now() + total * 1000;
    localStorage.setItem('mr-descanso-fin', fin);
    correr();
  }

  function correr() {
    clearInterval(reloj);
    caja.hidden = false;
    caja.classList.remove('listo');
    pintar();
    reloj = setInterval(pintar, 250);
  }

  function pintar() {
    const quedan = Math.max(0, Math.ceil((fin - Date.now()) / 1000));
    texto.textContent = Math.floor(quedan / 60) + ':' + dos(quedan % 60);
    barra.style.transform = `scaleX(${Math.min(1, quedan / total)})`;
    if (quedan === 0) terminarDescanso(true);
  }

  function terminarDescanso(sono) {
    clearInterval(reloj);
    localStorage.removeItem('mr-descanso-fin');
    if (sono) {
      caja.classList.add('listo');
      texto.textContent = '¡A darle!';
      if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
      setTimeout(() => { caja.hidden = true; }, 2000);
    } else {
      caja.hidden = true;
    }
  }

  caja.addEventListener('click', (e) => {
    const b = e.target.closest('[data-descanso]');
    if (!b) return;
    if (b.dataset.descanso === 'saltar') return terminarDescanso(false);
    const delta = +b.dataset.descanso;
    fin += delta * 1000;
    total = Math.max(15, Math.min(600, total + delta)); // se recuerda para la próxima serie
    localStorage.setItem('mr-descanso', total);
    localStorage.setItem('mr-descanso-fin', fin);
    pintar();
  });

  // Si recargó la app en medio de un descanso, sigue donde iba
  if (fin > Date.now()) correr();

  // ---------- Pantalla siempre encendida mientras entrena ----------
  let candado = null;
  async function mantenerEncendida() {
    try { if ('wakeLock' in navigator && document.visibilityState === 'visible') candado = await navigator.wakeLock.request('screen'); } catch {}
  }
  mantenerEncendida();
  // El navegador suelta el candado al salir de la app: se pide otra vez al volver
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && (!candado || candado.released)) mantenerEncendida();
  });

  dibujar();

  // Avisos de malos hábitos detectados al empezar (sin descanso, mismo músculo seguido…)
  window.MRAlertas?.mostrar(datos.alertas);
})();
