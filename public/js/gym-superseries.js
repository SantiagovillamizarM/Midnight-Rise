// Superseries: cada ejercicio dice si va "junto" con el de arriba. Los seguidos forman un
// grupo (A, B…) y cada uno lleva su lugar (A1, A2…). Igual que App\Support\GymSuperseries.
(() => {
  const letra = (n) => {
    let s = '';
    do { s = String.fromCharCode(65 + (n % 26)) + s; n = Math.floor(n / 26) - 1; } while (n >= 0);
    return s;
  };

  /** juntos: [bool] en orden → ["A1", "A2", null…] */
  function etiquetas(juntos) {
    const r = juntos.map(() => null);
    let g = 0;
    for (let i = 0; i < juntos.length;) {
      let fin = i;
      while (fin + 1 < juntos.length && juntos[fin + 1]) fin++;
      if (fin > i) {
        const l = letra(g++);
        for (let k = i; k <= fin; k++) r[k] = l + (k - i + 1);
      }
      i = fin + 1;
    }
    return r;
  }

  // ---------- Formularios (rutina y editar entreno) ----------
  // Cada elemento tiene un <input data-superserie> (0/1) y un botón [data-unir] arriba.
  const campo = (el) => el?.querySelector('[data-superserie]');
  const junto = (el) => campo(el)?.value === '1';
  const poner = (el, si) => { if (campo(el)) campo(el).value = si ? '1' : '0'; };

  function pintar(contenedor) {
    const items = [...contenedor.children];
    const et = etiquetas(items.map((el, i) => i > 0 && junto(el)));
    items.forEach((el, i) => {
      if (i === 0) poner(el, false);
      const boton = el.querySelector('[data-unir]');
      const si = i > 0 && junto(el);
      el.classList.toggle('en-super', !!et[i]);
      el.dataset.super = et[i] ?? '';
      if (!boton) return;
      boton.setAttribute('aria-pressed', String(si));
      boton.querySelector('span').textContent = si ? `Superserie ${et[i].replace(/\d+$/, '')}` : 'Superserie';
      boton.setAttribute('aria-label', si ? 'En superserie con el de arriba. Toca para separarlos' : 'Hacer superserie con el de arriba');
    });
  }

  /** Antes de quitar un elemento: el de abajo solo sigue unido si este también lo estaba. */
  function alQuitar(el) {
    const sig = el.nextElementSibling;
    if (sig && !junto(el)) poner(sig, false);
  }

  /** Al mover: el movido y sus vecinos (antes y después) quedan sueltos. */
  function alMover(el, antesSiguiente) {
    poner(el, false);
    poner(el.nextElementSibling, false);
    poner(antesSiguiente, false);
  }

  function alternar(el) {
    poner(el, !junto(el));
  }

  window.MRSuper = { etiquetas, pintar, alQuitar, alMover, alternar, junto };
})();
