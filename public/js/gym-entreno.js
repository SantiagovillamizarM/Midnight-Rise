// Entreno en vivo: series con peso y repeticiones, cronómetro, descanso entre series
// y pantalla siempre encendida. Funciona sin internet: todo se guarda en el celular
// (MRGym, public/js/gym-sync.js) y se sube solo cuando hay señal.
(() => {
  const G = window.MRGym;
  const datos = JSON.parse(document.getElementById('datos-entreno').textContent);
  const lista = document.getElementById('ejercicios');
  const estadoEl = document.getElementById('estado');
  const progreso = document.getElementById('progreso');
  const avance = document.getElementById('avance');
  const titulo = document.getElementById('titulo');

  // ---------- ¿Qué entreno se muestra? ----------
  // La copia del celular gana si tiene cambios sin subir o si es más nueva que la página
  // (la página puede venir guardada de cuando no había señal).
  const srv = datos.servidor && !G.yaTerminado(datos.servidor.uuid) ? datos.servidor : null;
  G.reconciliar(datos.generado, srv?.uuid ?? null);
  let e = null;
  const local = G.activo();
  if (local && (G.pendiente(local) || !srv || local.uuid === srv.uuid && (local.revision ?? 0) >= srv.revision)) {
    e = local;
  } else if (srv) {
    e = { ...srv, cambios: 0, subido: 0 };
    G.poner(e);
  }
  if (!e) {
    MRNav.ir('/app/gym', { reemplazar: true }); // no hay nada en curso
    return;
  }
  if (G.pendiente(e)) G.sincronizar();

  titulo.textContent = e.nombre;
  document.title = document.title.replace(/^[^—]*/, e.nombre + ' ');

  const guardar = () => G.guardar(e);

  // ---------- Utilidades ----------
  const numero = (v) => {
    const n = parseFloat(String(v).replace(',', '.'));
    return Number.isFinite(n) ? n : null;
  };
  const kg = (n) => (n === null || n === undefined ? '' : String(+n).replace('.', ','));
  const icono = (nombre) => `<svg aria-hidden="true"><use href="#i-${nombre}"/></svg>`;
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const serieNueva = (objetivo = null) => ({ uid: G.uuid(), peso: null, reps: null, objetivo, hecha: false, hecha_en: null });

  // Lo de la vez pasada para la serie i (si hizo menos series, se usa la última)
  const anteriores = (ej) => (ej.id && datos.anteriores[ej.id]) || [];
  function anterior(ej, i) {
    const a = anteriores(ej);
    return a[i] ?? a[a.length - 1] ?? null;
  }

  // Sugerencia para hoy (doble progresión, calculada en el servidor: GymProgresion)
  function sugerencia(ej) {
    const s = ej.id && datos.sugerencias?.[ej.id];
    if (!s) return null;
    const objetivo = ej.series.find((x) => !x.calentamiento && x.objetivo)?.objetivo ?? '';
    return s[objetivo] ?? s[''] ?? null;
  }

  // Meta de reps para hoy: 1 más que la vez pasada si repite el peso; el rango si sube o baja
  function metaReps(sug, ant) {
    if (!sug) return null;
    const tope = +String(sug.reps).split('-').pop();
    if ((sug.accion === 'mantener' || sug.accion === 'reps') && ant?.reps) return Math.min(ant.reps + 1, tope || ant.reps + 1);
    return sug.reps;
  }

  function bloqueSugerencia(ej) {
    const s = sugerencia(ej);
    if (!s) return '';
    const flecha = { subir: 'arriba', bajar: 'abajo' }[s.accion] ?? 'rayo';
    // "Usar" llena el peso de las series que faltan (si aún están vacías)
    const usar = s.peso && ej.series.some((x) => !x.hecha && x.peso === null)
      ? `<button type="button" class="e-sug-usar" data-accion="usar">Usar</button>` : '';
    return `
      <div class="e-sug e-sug-${s.accion}">
        <span class="e-sug-icono">${icono(flecha)}</span>
        <p><strong>${escapar(s.titulo)}</strong><small>${escapar(s.porque)}</small></p>
        ${usar}
      </div>`;
  }

  // ---------- Dibujar ----------
  // Calentamientos: rampa al 50, 70 y 85 % del peso de hoy, con menos reps
  const RAMPA = [[0.5, 8], [0.7, 5], [0.85, 3]];
  const redondear = (n) => (n >= 20 ? Math.round(n / 2.5) * 2.5 : Math.round(n));

  function fila(ej, s, i) {
    const sug = sugerencia(ej);
    // Las de calentamiento no tienen número ni "anterior": se numeran solo las de trabajo
    const n = ej.series.slice(0, i).filter((x) => x.calentamiento === s.calentamiento).length;
    let antTexto = '—';
    let phPeso;
    let phReps;
    let nombre;
    if (s.calentamiento) {
      const base = sug?.peso ?? anterior(ej, 0)?.peso;
      const [pct, reps] = RAMPA[Math.min(n, RAMPA.length - 1)];
      phPeso = base ? kg(redondear(base * pct)) : 'kg';
      phReps = reps;
      nombre = `Calentamiento ${n + 1}`;
    } else {
      const ant = anterior(ej, n);
      antTexto = anteriores(ej)[n] ? (ant.peso ? `${kg(ant.peso)} × ${ant.reps}` : `${ant.reps} reps`) : '—';
      phPeso = sug?.peso ? kg(sug.peso) : ant?.peso ? kg(ant.peso) : 'kg';
      phReps = metaReps(sug, ant) ?? ant?.reps ?? s.objetivo ?? 'reps';
      nombre = `Serie ${n + 1}`;
    }
    return `
      <div class="e-fila ${s.hecha ? 'hecha' : ''} ${s.calentamiento ? 'calentamiento' : ''}" data-uid="${escapar(s.uid)}">
        <button type="button" class="e-n" data-tipo aria-label="${nombre}. Toca para marcarla como ${s.calentamiento ? 'serie de trabajo' : 'calentamiento'}" title="${s.calentamiento ? 'Calentamiento (toca para volverla serie normal)' : 'Toca para marcarla como calentamiento'}">${s.calentamiento ? 'C' : n + 1}</button>
        <span class="e-ant">${antTexto}</span>
        <input class="e-peso" type="text" inputmode="decimal" value="${kg(s.peso)}" placeholder="${escapar(phPeso)}" aria-label="Peso en kg, ${nombre.toLowerCase()}">
        <input class="e-reps" type="text" inputmode="numeric" value="${s.reps ?? ''}" placeholder="${escapar(phReps)}" aria-label="Repeticiones, ${nombre.toLowerCase()}">
        <button type="button" class="e-check" aria-pressed="${s.hecha}" aria-label="${nombre} hecha">${icono('chulo')}</button>
        ${s.hecha && !s.calentamiento && s.rir != null ? `<button type="button" class="e-rir-tag" data-rir-abrir aria-label="Reps en reserva: ${textoRir(s.rir)}. Toca para cambiar">RIR ${textoRir(s.rir)}</button>` : ''}
      </div>${s.hecha && !s.calentamiento && rirPendiente === s.uid ? selectorRir(s) : ''}`;
  }

  // ---------- RIR: reps en reserva (opcional) ----------
  let rirPendiente = null; // serie a la que se le está preguntando
  const preguntarRir = () => localStorage.getItem('mr-gym-sin-rir') !== '1';
  const textoRir = (n) => (n >= 5 ? '5+' : String(n));

  function selectorRir(s) {
    const opciones = [0, 1, 2, 3, 4, 5].map((n) =>
      `<button type="button" data-rir="${n}" aria-pressed="${s.rir === n}">${textoRir(n)}</button>`).join('');
    return `
      <div class="e-rir" data-uid="${escapar(s.uid)}" role="group" aria-label="Reps en reserva">
        <p><strong>¿Cuántas reps más podías hacer?</strong> <small>0 = ninguna, llegaste al fallo</small></p>
        <div class="e-rir-op">${opciones}</div>
        <div class="e-rir-pie">
          <button type="button" data-rir-cerrar>Ahora no</button>
          <button type="button" data-rir-nunca>No preguntar más</button>
        </div>
      </div>`;
  }

  const trabajo = (series) => series.filter((s) => !s.calentamiento);

  const comoAbierto = new Set(); // ejercicios con "Cómo se hace" desplegado (por posición)
  const notaAbierta = new Set(); // ejercicios con las notas abiertas para escribir

  // ---------- Notas ----------
  // Fija: del ejercicio, se ve siempre ("asiento en 4"). Hoy: solo de este entreno; la próxima
  // vez que haga el ejercicio sale como "La vez pasada".
  const entradaCatalogo = (ej) => datos.catalogo.find((x) => (ej.id && x.id === ej.id) || x.name.toLowerCase() === ej.nombre.toLowerCase());
  const fijaDe = (ej) => (ej.fija !== undefined ? ej.fija : entradaCatalogo(ej)?.note) || '';
  const parrafos = (t) => escapar(t).replace(/\n/g, '<br>');

  function bloqueNotas(ej) {
    const fija = fijaDe(ej);
    const ant = ej.id && datos.notas?.[ej.id];
    let html = ant ? `<p class="e-nota e-nota-ant">${icono('apunte')}<span><b>La vez pasada (${escapar(ant.fecha)}):</b> ${parrafos(ant.texto)}</span></p>` : '';
    if (!notaAbierta.has(ej.posicion)) {
      if (fija) html = `<p class="e-nota e-nota-fija">${icono('pin')}<span>${parrafos(fija)}</span></p>` + html;
      if (ej.nota) html += `<p class="e-nota e-nota-hoy">${icono('lapiz')}<span><b>Hoy:</b> ${parrafos(ej.nota)}</span></p>`;
      return html;
    }
    return html + `
      <div class="e-notas">
        <label>Nota de hoy
          <textarea data-nota="hoy" rows="2" maxlength="500" placeholder="Ej: me molestó el hombro en la última serie">${escapar(ej.nota ?? '')}</textarea>
        </label>
        <label>Nota fija <small>se ve siempre que hagas este ejercicio</small>
          <textarea data-nota="fija" rows="2" maxlength="300" placeholder="Ej: asiento en 4, agarre ancho">${escapar(fija)}</textarea>
        </label>
        <button type="button" class="e-notas-listo" data-accion="nota">Listo</button>
      </div>`;
  }

  // ---------- Superseries ----------
  // ej.superserie = va junto con el de arriba. Los seguidos se alternan sin descanso.
  const juntos = () => e.ejercicios.map((x, i) => i > 0 && !!x.superserie);
  const etiqueta = (ej) => window.MRSuper?.etiquetas(juntos())[e.ejercicios.indexOf(ej)] ?? null;

  /** Los ejercicios de la superserie de ej (en orden), o [] si va solo. */
  function grupoDe(ej) {
    const i = e.ejercicios.indexOf(ej);
    const j = juntos();
    let ini = i;
    while (ini > 0 && j[ini]) ini--;
    let fin = i;
    while (fin + 1 < j.length && j[fin + 1]) fin++;
    return fin > ini ? e.ejercicios.slice(ini, fin + 1) : [];
  }

  /** Al marcar una serie de ej: el siguiente de la superserie que aún tiene series (o null = descanso). */
  function siguienteEnSuperserie(ej) {
    const g = grupoDe(ej);
    return g.slice(g.indexOf(ej) + 1).find((x) => trabajo(x.series).some((s) => !s.hecha)) ?? null;
  }

  let saltoPendiente = null; // a dónde ir cuando responda el RIR
  function irA(ej) {
    saltoPendiente = null;
    const tarjeta = lista.querySelector(`[data-pos="${ej.posicion}"]`);
    if (!tarjeta) return;
    tarjeta.scrollIntoView({ behavior: 'smooth', block: 'center' });
    tarjeta.classList.remove('toca');
    void tarjeta.offsetWidth; // reinicia la animación
    tarjeta.classList.add('toca');
  }

  // Descanso propio del ejercicio (segundos). Sin valor: el de siempre
  const OPCIONES = [15, 30, 45, 60, 75, 90, 105, 120, 150, 180, 210, 240, 300];
  const minutos = (s) => (s < 60 ? `${s} s` : `${Math.floor(s / 60)}${s % 60 ? `:${String(s % 60).padStart(2, '0')}` : ''} min`);
  function elegirDescanso(ej) {
    const lista = ej.descanso && !OPCIONES.includes(ej.descanso) ? [...OPCIONES, ej.descanso].sort((a, b) => a - b) : OPCIONES;
    return `<label class="e-descanso ${ej.descanso ? 'puesto' : ''}" title="Descanso después de cada serie">${icono('crono')}
      <select data-descanso-de aria-label="Descanso de ${escapar(ej.nombre)}"><option value="">Descanso</option>${lista.map((s) => `<option value="${s}" ${ej.descanso === s ? 'selected' : ''}>${minutos(s)}</option>`).join('')}</select></label>`;
  }

  function bloque(ej) {
    const deTrabajo = trabajo(ej.series);
    const sup = etiqueta(ej);
    const primero = e.ejercicios[0] === ej;
    const unido = !primero && !!ej.superserie;
    const unir = primero ? '' : `
        <button type="button" class="unir" data-accion="unir" aria-pressed="${unido}" aria-label="${unido ? 'En superserie con el de arriba. Toca para separarlos' : 'Hacer superserie con el de arriba'}">${icono('cadena')}<span>${unido ? `Superserie ${sup.replace(/\d+$/, '')}` : 'Superserie'}</span></button>`;
    const hechas = deTrabajo.filter((s) => s.hecha).length;
    const nombre = ej.id
      ? `<a href="/app/gym/ejercicios/${ej.id}" class="e-ej-nombre">${escapar(ej.nombre)}</a>`
      : `<span class="e-ej-nombre">${escapar(ej.nombre)}</span>`;
    const objetivo = deTrabajo[0]?.objetivo;
    const como = window.MRSelector?.como(ej.nombre);
    const abierto = como && comoAbierto.has(ej.posicion);
    return `
      <section class="e-ej tarjeta ${hechas === deTrabajo.length && hechas ? 'completo' : ''} ${sup ? 'en-super' : ''}" data-pos="${ej.posicion}" data-musculo="${escapar(ej.musculo || 'otro')}">
        ${unir}
        <header class="e-ej-cabeza">
          <div>
            ${sup ? `<span class="super-tag" title="Superserie">${sup}</span>` : ''}${nombre}
            <small>${escapar(datos.musculos[ej.musculo] ?? '')}${objetivo ? ` · objetivo ${escapar(objetivo)} reps` : ''}</small>
          </div>
          ${window.MRDiscos && window.MRSelector?.equipoDe(ej.nombre) === 'barra' ? `<button type="button" class="e-como-boton e-nota-boton" data-accion="discos" aria-label="Discos para ${escapar(ej.nombre)}">${icono('disco')}</button>` : ''}
          <button type="button" class="e-como-boton e-nota-boton ${ej.nota || fijaDe(ej) ? 'tiene' : ''}" data-accion="nota" aria-expanded="${notaAbierta.has(ej.posicion)}" aria-label="Notas de ${escapar(ej.nombre)}">${icono('apunte')}</button>
          ${como ? `<button type="button" class="e-como-boton" data-accion="como" aria-expanded="${abierto}" aria-label="Cómo se hace ${escapar(ej.nombre)}">${icono('info')}</button>` : ''}
          <span class="e-ej-cuenta" style="--p: ${deTrabajo.length ? Math.round(hechas / deTrabajo.length * 100) : 0}">${hechas}/${deTrabajo.length}</span>
        </header>
        ${bloqueNotas(ej)}
        ${abierto ? `<div class="e-como como"><p class="e-como-titulo">Cómo se hace</p>${como}</div>` : ''}
        ${bloqueSugerencia(ej)}
        <div class="e-tabla">
          <div class="e-fila e-titulos" aria-hidden="true"><span>#</span><span>Anterior</span><span>Kg</span><span>Reps</span><span></span></div>
          ${ej.series.map((s, i) => fila(ej, s, i)).join('')}
        </div>
        <footer class="e-ej-pie">
          <button type="button" data-accion="mas">${icono('sumar')} Serie</button>
          <button type="button" data-accion="calentar">${icono('sumar')} Calentamiento</button>
          <button type="button" data-accion="menos">${icono('menos')} Quitar</button>
          ${elegirDescanso(ej)}
        </footer>
      </section>`;
  }

  lista.addEventListener('change', (ev) => {
    if (!ev.target.matches('[data-descanso-de]')) return;
    const ej = e.ejercicios.find((x) => x.posicion === +ev.target.closest('.e-ej').dataset.pos);
    ej.descanso = +ev.target.value || null;
    ev.target.closest('.e-descanso').classList.toggle('puesto', !!ej.descanso);
    guardar();
  });

  function dibujar() {
    lista.innerHTML = e.ejercicios.length
      ? e.ejercicios.map(bloque).join('')
      : '<div class="vacio"><span class="icono">' + icono('pesa') + '</span><p>Entreno libre: agrega abajo tu primer ejercicio.</p></div>';
    contar();
  }

  function contar() {
    const todas = trabajo(e.ejercicios.flatMap((x) => x.series));
    const hechas = todas.filter((s) => s.hecha).length;
    progreso.textContent = todas.length
      ? `${hechas} de ${todas.length} series hechas.`
      : 'Agrega un ejercicio para empezar.';
    if (avance) avance.style.transform = `scaleX(${todas.length ? hechas / todas.length : 0})`;
  }

  function buscar(uid) {
    for (const ej of e.ejercicios) {
      const i = ej.series.findIndex((s) => s.uid === uid);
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

  // ---------- Escribir peso / repeticiones (se guarda al instante en el celular) ----------
  lista.addEventListener('input', (ev) => {
    const input = ev.target.closest('.e-peso, .e-reps');
    if (!input) return;
    const r = buscar(input.closest('.e-fila').dataset.uid);
    if (!r) return;
    const n = numero(input.value);
    if (input.classList.contains('e-peso')) r.s.peso = n;
    else r.s.reps = n === null ? null : Math.round(n);
    guardar();
  });

  // Notas: se guardan mientras escribe (sin redibujar, para no perder el cursor)
  lista.addEventListener('input', (ev) => {
    const area = ev.target.closest('[data-nota]');
    if (!area) return;
    const ej = e.ejercicios.find((x) => x.posicion === +area.closest('.e-ej').dataset.pos);
    if (!ej) return;
    if (area.dataset.nota === 'hoy') {
      ej.nota = area.value;
    } else {
      ej.fija = area.value;
      const c = entradaCatalogo(ej);
      if (c) c.note = area.value; // así lo ve igual si el ejercicio está dos veces
    }
    guardar();
  });

  // Enter en peso → salta a reps; Enter en reps → marca la serie
  lista.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Enter') return;
    const input = ev.target.closest('.e-peso, .e-reps');
    if (!input) return;
    ev.preventDefault();
    if (input.classList.contains('e-peso')) input.nextElementSibling.focus();
    else input.closest('.e-fila').querySelector('.e-check').click();
  });

  // ---------- Botones de cada ejercicio ----------
  lista.addEventListener('click', (ev) => {
    const check = ev.target.closest('.e-check');
    if (check) return marcar(check);

    const rirBoton = ev.target.closest('[data-rir], [data-rir-cerrar], [data-rir-nunca], [data-rir-abrir]');
    if (rirBoton) {
      const r = buscar(rirBoton.closest('[data-uid]').dataset.uid);
      if (!r) return;
      if (rirBoton.matches('[data-rir]')) {
        r.s.rir = +rirBoton.dataset.rir;
        rirPendiente = null;
        guardar();
      } else if (rirBoton.matches('[data-rir-abrir]')) {
        rirPendiente = r.s.uid;
      } else {
        rirPendiente = null;
        if (rirBoton.matches('[data-rir-nunca]')) ponerPreferenciaRir(false);
      }
      redibujarBloque(r.ej);
      // Superserie: respondió el RIR, ahora sí al siguiente ejercicio
      const destino = !rirPendiente && saltoPendiente !== null && e.ejercicios.find((x) => x.posicion === saltoPendiente);
      if (destino) irA(destino);
      return;
    }

    const tipo = ev.target.closest('[data-tipo]');
    if (tipo) {
      const r = buscar(tipo.closest('.e-fila').dataset.uid);
      if (!r) return;
      r.s.calentamiento = !r.s.calentamiento;
      // Los calentamientos van arriba: se mueve al borde entre calentamientos y series de trabajo
      r.ej.series = [...r.ej.series.filter((x) => x !== r.s)];
      const borde = r.ej.series.findIndex((x) => !x.calentamiento);
      r.ej.series.splice(borde < 0 ? r.ej.series.length : borde, 0, r.s);
      if (r.s.calentamiento) r.s.objetivo = null;
      else r.s.objetivo ??= trabajo(r.ej.series).find((x) => x !== r.s && x.objetivo)?.objetivo ?? null;
      redibujarBloque(r.ej);
      lista.querySelector(`[data-uid="${CSS.escape(r.s.uid)}"] [data-tipo]`)?.focus();
      guardar();
      return;
    }

    const accion = ev.target.closest('[data-accion]');
    if (!accion) return;
    const ej = e.ejercicios.find((x) => x.posicion === +accion.closest('.e-ej').dataset.pos);

    if (accion.dataset.accion === 'como') {
      if (comoAbierto.has(ej.posicion)) comoAbierto.delete(ej.posicion);
      else comoAbierto.add(ej.posicion);
      redibujarBloque(ej);
      lista.querySelector(`[data-pos="${ej.posicion}"] .e-como-boton`)?.focus();
      return;
    }

    if (accion.dataset.accion === 'unir') {
      ej.superserie = !ej.superserie;
      dibujar();
      lista.querySelector(`[data-pos="${ej.posicion}"] .unir`)?.focus();
      guardar();
      return;
    }

    if (accion.dataset.accion === 'discos') {
      // Series que faltan, con el peso escrito o el que se ve en gris (sugerencia, rampa…)
      const tarjeta = lista.querySelector(`[data-pos="${ej.posicion}"]`);
      let nC = 0;
      let nT = 0;
      const series = ej.series.map((s) => {
        const etiqueta = s.calentamiento ? `Calent. ${++nC}` : `Serie ${++nT}`;
        if (s.hecha) return null;
        const input = tarjeta.querySelector(`[data-uid="${CSS.escape(s.uid)}"] .e-peso`);
        return { uid: s.uid, etiqueta, peso: s.peso ?? numero(input?.placeholder) };
      }).filter(Boolean);
      window.MRDiscos.abrir({
        titulo: ej.nombre,
        series,
        alUsar: (uid, peso) => {
          const r = buscar(uid);
          if (!r) return;
          r.s.peso = peso;
          redibujarBloque(r.ej);
          guardar();
        },
      });
      return;
    }

    if (accion.dataset.accion === 'nota') {
      const abrir = !notaAbierta.has(ej.posicion);
      if (abrir) notaAbierta.add(ej.posicion);
      else notaAbierta.delete(ej.posicion);
      redibujarBloque(ej);
      const tarjeta = lista.querySelector(`[data-pos="${ej.posicion}"]`);
      if (abrir) tarjeta?.querySelector('[data-nota="hoy"]')?.focus();
      else tarjeta?.querySelector('.e-nota-boton')?.focus();
      return;
    }

    if (accion.dataset.accion === 'usar') {
      const peso = sugerencia(ej)?.peso;
      if (!peso) return;
      ej.series.forEach((x) => { if (!x.hecha && !x.calentamiento && x.peso === null) x.peso = peso; });
      redibujarBloque(ej);
      guardar();
      return;
    }

    if (accion.dataset.accion === 'calentar') {
      // Va arriba, después de los otros calentamientos
      const donde = ej.series.findIndex((x) => !x.calentamiento);
      ej.series.splice(donde < 0 ? ej.series.length : donde, 0, { ...serieNueva(), calentamiento: true });
      redibujarBloque(ej);
      guardar();
      return;
    }

    if (accion.dataset.accion === 'mas') {
      ej.series.push(serieNueva(trabajo(ej.series).at(-1)?.objetivo ?? null));
      redibujarBloque(ej);
      guardar();
    }

    if (accion.dataset.accion === 'menos') {
      // Quita la última serie sin hacer; si todas están hechas, pregunta
      let s = [...ej.series].reverse().find((x) => !x.hecha);
      if (!s) {
        s = ej.series[ej.series.length - 1];
        if (!confirm('Todas las series están hechas. ¿Quitar la última?')) return;
      }
      ej.series = ej.series.filter((x) => x !== s);
      if (!ej.series.length) {
        // Si era el primero de una superserie, el de abajo ya no queda unido al de arriba
        const sig = e.ejercicios[e.ejercicios.indexOf(ej) + 1];
        if (sig && !ej.superserie) sig.superserie = false;
        e.ejercicios = e.ejercicios.filter((x) => x !== ej);
        dibujar();
      } else {
        redibujarBloque(ej);
      }
      guardar();
    }
  });

  function marcar(boton) {
    const filaEl = boton.closest('.e-fila');
    const r = buscar(filaEl.dataset.uid);
    if (!r) return;
    const { ej, s } = r;

    if (s.hecha) {
      Object.assign(s, { hecha: false, hecha_en: null, rir: null });
      if (rirPendiente === s.uid) rirPendiente = null;
      redibujarBloque(ej);
      return guardar();
    }

    // Si dejó vacío, se usa lo que se ve en gris (sugerencia, vez pasada o rampa de calentamiento)
    const pesoInput = filaEl.querySelector('.e-peso');
    const repsInput = filaEl.querySelector('.e-reps');
    let peso = numero(pesoInput.value);
    let reps = numero(repsInput.value);
    if (peso === null) peso = numero(pesoInput.placeholder);
    if (reps === null && /^\d+$/.test(repsInput.placeholder)) reps = +repsInput.placeholder;

    if (reps === null) {
      repsInput.focus();
      repsInput.classList.add('falta');
      setTimeout(() => repsInput.classList.remove('falta'), 600);
      return;
    }

    Object.assign(s, { peso, reps: Math.round(reps), hecha: true, hecha_en: new Date().toISOString() });
    rirPendiente = !s.calentamiento && preguntarRir() ? s.uid : null;
    redibujarBloque(ej);
    if (navigator.vibrate) navigator.vibrate(15);

    // Superserie: sin descanso, directo al siguiente ejercicio del grupo. Descansa al cerrar la vuelta.
    const siguiente = !s.calentamiento ? siguienteEnSuperserie(ej) : null;
    saltoPendiente = null;
    if (siguiente) {
      if (!caja.hidden) terminarDescanso(false);
      if (rirPendiente) saltoPendiente = siguiente.posicion;
      else irA(siguiente);
    } else {
      ejDescanso = ej;
      empezarDescanso();
    }
    guardar(); // las alertas de malos hábitos llegan cuando se sube (ver abajo)
  }

  // Preferencia: preguntar o no el RIR (casilla al final de la página)
  const casillaRir = document.getElementById('rir-pref');
  function ponerPreferenciaRir(si) {
    if (si) localStorage.removeItem('mr-gym-sin-rir');
    else localStorage.setItem('mr-gym-sin-rir', '1');
    if (casillaRir) casillaRir.checked = si;
  }
  if (casillaRir) {
    casillaRir.checked = preguntarRir();
    casillaRir.addEventListener('change', () => ponerPreferenciaRir(casillaRir.checked));
  }

  // Al subir, el servidor revisa los malos hábitos y devuelve las alertas nuevas
  addEventListener('mr-gym-sync', (ev) => {
    if (ev.detail.uuid === e.uuid) window.MRAlertas?.mostrar(ev.detail.respuesta.alertas);
  });

  // ---------- Agregar ejercicio ----------
  const nuevo = document.getElementById('nuevo-ejercicio');
  const delCatalogo = (nombre) => datos.catalogo.find((x) => x.name.toLowerCase() === nombre.trim().toLowerCase());
  const musculoDe = (nombre) => delCatalogo(nombre)?.muscle ?? window.MRSelector?.musculoDe(nombre) ?? null;
  nuevo.nombre.addEventListener('change', () => {
    const m = musculoDe(nuevo.nombre.value);
    if (m && !nuevo.musculo.value) nuevo.musculo.value = m;
  });

  function agregarEjercicio(nombreEscrito, musculoElegido) {
    const nombre = nombreEscrito.trim().replace(/\s+/g, ' ');
    if (!nombre) return;
    const c = delCatalogo(nombre); // ya es suyo: se usa su id
    const posicion = e.ejercicios.reduce((m, x) => Math.max(m, x.posicion + 1), 0);
    e.ejercicios.push({
      id: c?.id ?? null,
      nombre: c?.name ?? nombre,
      musculo: musculoElegido || musculoDe(nombre) || 'otro',
      posicion,
      series: [serieNueva()],
    });
    if (!c) datos.catalogo.push({ id: null, name: nombre, muscle: musculoElegido || 'otro' });
    dibujar();
    guardar();
    lista.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  nuevo.addEventListener('submit', (ev) => {
    ev.preventDefault();
    agregarEjercicio(nuevo.nombre.value, nuevo.musculo.value);
    nuevo.reset();
  });

  // Elegir de la biblioteca (funciona sin señal: la lista viene en la página)
  document.getElementById('elegir-ejercicio').addEventListener('click', () => {
    window.MRSelector?.abrir(({ nombre, musculo }) => agregarEjercicio(nombre, musculo));
  });

  // ---------- Nota del entreno ----------
  const notaEntreno = document.getElementById('nota-entreno');
  if (notaEntreno) {
    notaEntreno.value = e.nota ?? '';
    notaEntreno.addEventListener('input', () => {
      e.nota = notaEntreno.value;
      guardar();
    });
  }

  // ---------- Terminar / descartar ----------
  function avisar(texto) {
    estadoEl.textContent = texto;
    estadoEl.hidden = !texto;
  }

  document.getElementById('terminar').addEventListener('click', async (ev) => {
    const boton = ev.currentTarget;
    const sinMarcar = e.ejercicios.flatMap((x) => x.series).filter((s) => !s.hecha).length;
    if (sinMarcar && !confirm(`Tienes ${sinMarcar} ${sinMarcar === 1 ? 'serie' : 'series'} sin marcar: no se guardarán. ¿Terminar?`)) return;

    boton.disabled = true;
    boton.textContent = 'Guardando…';
    e.fin = new Date().toISOString();
    G.guardar(e, { sinSubir: true }); // ya quedó guardado en el celular, pase lo que pase
    G.marcarTerminado(e.uuid);
    localStorage.removeItem('mr-descanso-fin');

    try {
      const r = await G.subirAhora(e.uuid, { ir: true });
      MRNav.ir(r?.url || '/app/gym');
    } catch {
      // Sin señal: se sube solo cuando vuelva. El inicio del gym muestra que está pendiente.
      G.sincronizar();
      MRNav.ir('/app/gym');
    }
  });

  document.getElementById('descartar').addEventListener('click', () => {
    if (!confirm('¿Descartar este entreno? Se borran todas las series.')) return;
    localStorage.removeItem('mr-descanso-fin');
    G.marcarTerminado(e.uuid);
    // Siempre se avisa al servidor (aunque parezca que nunca llegó: puede ir en camino)
    e.descartado = true;
    G.guardar(e, { sinSubir: true });
    MRNav.ir('/app/gym');
  });

  // ---------- ¿Se está subiendo? ----------
  addEventListener('mr-gym-estado', (ev) => {
    const d = ev.detail;
    if (d.lleno) return avisar('El celular no tiene espacio para guardar. Libera espacio para no perder el entreno.');
    if (d.sinSesion) return avisar('Tu sesión se cerró. El entreno está guardado en el celular: entra de nuevo para subirlo.');
    if (d.sinSenal && G.pendiente(G.leer(e.uuid) ?? {})) return avisar('Sin señal. Todo queda guardado en el celular y se sube solo cuando vuelva.');
    avisar('');
  });

  // ---------- Cronómetro ----------
  const inicio = new Date(e.inicio).getTime();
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
  const deSiempre = () => +(localStorage.getItem('mr-descanso') || 90);
  let total = +(localStorage.getItem('mr-descanso-total') || deSiempre()); // lo que dura el que corre (para la barra)
  let fin = +(localStorage.getItem('mr-descanso-fin') || 0);
  let reloj = null;

  // Mientras se ve, lo que flota abajo (música, Spotify, Nox) se sube para no taparlo: --piso es hasta dónde llega
  const piso = () => {
    const alto = caja.offsetHeight ? innerHeight - caja.offsetTop : 0;
    document.documentElement.style.setProperty('--piso', `${alto}px`);
    dispatchEvent(new CustomEvent('mr-piso', { detail: { alto, izq: caja.offsetLeft, der: caja.offsetLeft + caja.offsetWidth } }));
  };
  new ResizeObserver(piso).observe(caja);
  window.MRNav?.alSalir(() => { document.documentElement.style.removeProperty('--piso'); dispatchEvent(new CustomEvent('mr-piso', { detail: { alto: 0 } })); });

  /** El del ejercicio; en superserie, el más largo del grupo; si no tiene, el de siempre. */
  const descansoDe = (ej) => Math.max(0, ...(grupoDe(ej).length ? grupoDe(ej) : [ej]).map((x) => x.descanso ?? 0)) || deSiempre();

  function empezarDescanso() {
    total = descansoDe(ejDescanso);
    fin = Date.now() + total * 1000;
    localStorage.setItem('mr-descanso-total', total);
    localStorage.setItem('mr-descanso-fin', fin);
    correr();
    avisarAlServicio();
    ofrecerAviso();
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
    if (!sono) { fin = 0; avisarAlServicio(); } // saltó el descanso: ya no hay que avisar
    pedir.hidden = true;
    if (sono) {
      caja.classList.add('listo');
      texto.textContent = '¡A darle!';
      if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
      if (document.visibilityState === 'visible') pitido();
      setTimeout(() => { caja.hidden = true; }, 2000);
    } else {
      caja.hidden = true;
    }
  }

  caja.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-descanso]');
    if (!b) return;
    if (b.dataset.descanso === 'saltar') return terminarDescanso(false);
    const delta = +b.dataset.descanso;
    fin += delta * 1000;
    total = Math.max(15, Math.min(600, total + delta)); // se recuerda para la próxima serie: del ejercicio si tiene el suyo, o de todos
    localStorage.setItem('mr-descanso-total', total);
    const suyos = ejDescanso ? (grupoDe(ejDescanso).length ? grupoDe(ejDescanso) : [ejDescanso]).filter((x) => x.descanso) : [];
    if (suyos.length) {
      suyos.forEach((x) => { x.descanso = total; redibujarBloque(x); });
      guardar();
    } else if (ejDescanso) localStorage.setItem('mr-descanso', total);
    localStorage.setItem('mr-descanso-fin', fin);
    pintar();
    avisarAlServicio();
  });

  // ---------- Aviso con el celular bloqueado ----------
  // Con la pantalla apagada la página se congela: el service worker (public/sw.js) muestra
  // una notificación a la hora en que termina el descanso.
  const pedir = document.getElementById('descanso-pedir');
  const casillaAviso = document.getElementById('aviso-pref');
  const notaAviso = document.getElementById('aviso-nota');
  const sePuedeAvisar = 'Notification' in window && 'serviceWorker' in navigator;
  const AVISO = 'mr-descanso-aviso'; // '1' sí, '0' no (lo eligió); sin valor = no ha decidido
  const avisoActivo = () => sePuedeAvisar && Notification.permission === 'granted' && localStorage.getItem(AVISO) !== '0';

  // Siguiente serie que toca (para el texto de la notificación): primero el ejercicio en que
  // va (o su superserie), si no, el primero con series pendientes
  let ejDescanso = null;
  function siguienteSerie() {
    const actual = ejDescanso && e.ejercicios.includes(ejDescanso) ? (grupoDe(ejDescanso).length ? grupoDe(ejDescanso) : [ejDescanso]) : [];
    for (const ej of [...actual, ...e.ejercicios]) {
      const series = trabajo(ej.series);
      const n = series.findIndex((s) => !s.hecha);
      if (n >= 0) return `${ej.nombre} · serie ${n + 1}`;
    }
    return '';
  }

  async function avisarAlServicio() {
    if (!sePuedeAvisar) return;
    const mensaje = { tipo: 'descanso', fin: avisoActivo() && fin > Date.now() ? fin : 0, siguiente: siguienteSerie() };
    try {
      const sw = navigator.serviceWorker.controller ?? (await navigator.serviceWorker.ready).active;
      sw?.postMessage(mensaje);
    } catch {}
  }

  function mostrarNotaAviso(t) {
    notaAviso.textContent = t;
    notaAviso.hidden = !t;
  }

  async function activarAviso() {
    let permiso = Notification.permission;
    if (permiso === 'default') permiso = await Notification.requestPermission();
    if (permiso !== 'granted') {
      localStorage.setItem(AVISO, '0');
      mostrarNotaAviso('El navegador tiene bloqueados los avisos de esta app. Actívalos en los ajustes del sitio (el candado junto a la dirección) y vuelve a marcar la casilla.');
      casillaAviso.checked = false;
      return false;
    }
    localStorage.setItem(AVISO, '1');
    mostrarNotaAviso('');
    casillaAviso.checked = true;
    avisarAlServicio(); // si hay un descanso corriendo, que ya quede programado
    return true;
  }

  // La primera vez que descansa: ofrecerlo (pedir el permiso necesita que la persona toque algo)
  function ofrecerAviso() {
    pedir.hidden = !(sePuedeAvisar && Notification.permission === 'default' && localStorage.getItem(AVISO) === null);
  }

  pedir.addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-aviso]');
    if (!b) return;
    pedir.hidden = true;
    if (b.dataset.aviso === 'si') await activarAviso();
    else {
      localStorage.setItem(AVISO, '0');
      casillaAviso.checked = false;
    }
  });

  if (sePuedeAvisar) {
    document.getElementById('aviso-pref-campo').hidden = false;
    casillaAviso.checked = avisoActivo();
    casillaAviso.addEventListener('change', async () => {
      if (casillaAviso.checked) await activarAviso();
      else {
        localStorage.setItem(AVISO, '0');
        mostrarNotaAviso('');
        avisarAlServicio(); // cancela el que estaba programado
      }
    });
  }

  // Al bloquear el celular o cambiar de app: se manda otra vez (el service worker tiene
  // unos 5 minutos de vida por mensaje, así cuentan desde aquí)
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden' && fin > Date.now()) avisarAlServicio();
  });

  // Pitido corto al terminar (con la app abierta). El audio se habilita al tocar algo.
  let audio = null;
  addEventListener('pointerdown', () => {
    try { audio ??= new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch {}
  }, { passive: true });
  function pitido() {
    if (!audio || audio.state !== 'running') return;
    const t = audio.currentTime;
    [0, 0.18, 0.36].forEach((d, i) => {
      const o = audio.createOscillator();
      const g = audio.createGain();
      o.frequency.value = i === 2 ? 1175 : 880;
      g.gain.setValueAtTime(0.0001, t + d);
      g.gain.exponentialRampToValueAtTime(0.25, t + d + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, t + d + 0.15);
      o.connect(g).connect(audio.destination);
      o.start(t + d);
      o.stop(t + d + 0.16);
    });
  }

  // Si recargó la app en medio de un descanso, sigue donde iba
  if (fin > Date.now()) { correr(); avisarAlServicio(); }

  // ---------- Pantalla siempre encendida mientras entrena ----------
  let candado = null;
  async function mantenerEncendida() {
    try { if ('wakeLock' in navigator && document.visibilityState === 'visible') candado = await navigator.wakeLock.request('screen'); } catch {}
  }
  mantenerEncendida();
  window.MRNav?.alSalir(() => { candado?.release(); audio?.close(); });
  // El navegador suelta el candado al salir de la app: se pide otra vez al volver
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && (!candado || candado.released)) mantenerEncendida();
  });

  dibujar();

  // Avisos de malos hábitos detectados al empezar (cuando se empezó desde el servidor)
  window.MRAlertas?.mostrar(datos.alertas);
})();
