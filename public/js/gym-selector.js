// Selector de ejercicios: buscar en la biblioteca (y en los propios) y filtrar por músculo.
// Uso: MRSelector.abrir(({ nombre, musculo }) => { ... })
window.MRSelector = (() => {
  const dlg = document.getElementById('selector');
  if (!dlg) return null;

  const datos = JSON.parse(document.getElementById('datos-biblioteca').textContent);
  const q = document.getElementById('sel-q');
  const lista = document.getElementById('sel-lista');
  const filtros = dlg.querySelector('.sel-filtros');

  const norm = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const ej = datos.ejercicios.map((e) => ({
    ...e,
    clave: norm(`${e.n} ${datos.musculos[e.m] ?? ''} ${datos.equipos[e.e] ?? ''}`),
  }));

  const buscar = (nombre) => ej.find((e) => norm(e.n) === norm(nombre));

  let musculo = '';
  let alElegir = null;

  function pintar() {
    // Cada palabra tiene que aparecer (se aceptan plurales: "sentadillas" → "sentadilla")
    const palabras = norm(q.value).split(/\s+/).filter(Boolean).map((p) => (p.length > 3 && p.endsWith('s') ? p.slice(0, -1) : p));
    const res = ej.filter((e) => (!musculo || e.m === musculo) && palabras.every((p) => e.clave.includes(p)));

    let html = '';
    const tuyos = res.filter((e) => e.t);
    const resto = res.filter((e) => !e.t);
    const item = (e) => `
      <li class="sel-item"><button type="button" class="sel-op" data-n="${escapar(e.n)}" data-m="${e.m}">
        <span class="sel-n">${escapar(e.n)}</span>
        <small>${escapar(datos.musculos[e.m] ?? '')}${e.e ? ' · ' + escapar(datos.equipos[e.e]) : ''}</small>
      </button>${e.p ? `<button type="button" class="sel-info" aria-expanded="false" aria-label="Cómo se hace: ${escapar(e.n)}"><svg aria-hidden="true"><use href="#i-info"/></svg></button>` : ''}</li>`;

    if (tuyos.length) html += `<li class="sel-grupo">Tus ejercicios</li>` + tuyos.map(item).join('');
    let grupo = null;
    for (const e of resto) {
      if (e.m !== grupo) { grupo = e.m; html += `<li class="sel-grupo">${escapar(datos.musculos[e.m] ?? 'Otro')}</li>`; }
      html += item(e);
    }

    // ¿No está? Se puede usar lo que escribió como ejercicio nuevo
    const texto = q.value.trim().replace(/\s+/g, ' ');
    if (texto && !res.some((e) => norm(e.n) === norm(texto))) {
      html += `<li><button type="button" class="sel-nuevo" data-n="${escapar(texto)}" data-m="${musculo}">
        <svg aria-hidden="true"><use href="#i-sumar"/></svg>
        <span class="sel-n">Usar «${escapar(texto)}»</span><small>Ejercicio nuevo${musculo ? ' · ' + escapar(datos.musculos[musculo]) : ''}</small>
      </button></li>`;
    }
    if (!res.length && !texto) html = '<li class="sel-vacio">No hay ejercicios en este grupo.</li>';

    lista.innerHTML = html;
  }

  q.addEventListener('input', pintar);
  q.addEventListener('keydown', (ev) => {
    // Enter elige el primero de la lista
    if (ev.key === 'Enter') { ev.preventDefault(); lista.querySelector('button')?.click(); }
  });

  filtros.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-m]');
    if (!b) return;
    musculo = b.dataset.m;
    filtros.querySelectorAll('[data-m]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    lista.scrollTop = 0;
    pintar();
  });

  // ⓘ: muestra cómo se hace, debajo del ejercicio (sin cerrar el selector)
  function como(e, conBoton) {
    return `<ol>${e.p.map((x) => `<li>${escapar(x)}</li>`).join('')}</ol>`
      + (e.o ? `<p class="como-ojo"><strong>Ojo:</strong> ${escapar(e.o)}</p>` : '')
      + (conBoton ? `<button type="button" class="sel-usar boton" data-n="${escapar(e.n)}" data-m="${e.m}">Elegir este ejercicio</button>` : '');
  }

  lista.addEventListener('click', (ev) => {
    const info = ev.target.closest('.sel-info');
    if (info) {
      const li = info.closest('.sel-item');
      const abierto = li.querySelector('.sel-como');
      if (abierto) { abierto.remove(); info.setAttribute('aria-expanded', 'false'); return; }
      const e = buscar(li.querySelector('.sel-op').dataset.n);
      if (!e) return;
      li.insertAdjacentHTML('beforeend', `<div class="sel-como como">${como(e, true)}</div>`);
      info.setAttribute('aria-expanded', 'true');
      return;
    }

    const b = ev.target.closest('button[data-n]');
    if (!b) return;
    const cb = alElegir;
    dlg.close();
    cb?.({ nombre: b.dataset.n, musculo: b.dataset.m || '' });
  });

  dlg.querySelector('[data-sel-cerrar]').addEventListener('click', () => dlg.close());
  dlg.addEventListener('click', (ev) => { if (ev.target === dlg) dlg.close(); }); // tocar fuera
  dlg.addEventListener('close', () => { alElegir = null; });

  return {
    abrir(cb) {
      alElegir = cb;
      q.value = '';
      pintar();
      dlg.showModal();
      lista.scrollTop = 0;
      // En PC se puede escribir de una; en el celular, sin abrir el teclado (tapa la lista)
      if (matchMedia('(pointer: fine)').matches) q.focus();
      else dlg.querySelector('.sel-cerrar').focus();
    },
    /** Músculo de un ejercicio por su nombre (de la biblioteca o propio). */
    musculoDe(nombre) {
      return buscar(nombre)?.m ?? null;
    },
    /** Equipo (barra, mancuernas…) por su nombre; si no está en la biblioteca, se adivina por el nombre. */
    equipoDe(nombre) {
      return buscar(nombre)?.e ?? (/\bbarra\b/i.test(nombre) ? 'barra' : null);
    },
    /** HTML con los pasos y el "ojo" de un ejercicio, o null si no está en la biblioteca. */
    como(nombre) {
      const e = buscar(nombre);
      return e?.p ? como(e, false) : null;
    },
  };
})();
