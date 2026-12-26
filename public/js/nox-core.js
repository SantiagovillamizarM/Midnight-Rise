// Nox: motor de expresiones y habilidades. No depende de ninguna pantalla; lo usan nox.js (la
// presentación del gym) y nox-vivo.js (Nox andando por la app). Todo lo visual está en nox.css.
(() => {
  const quieto = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
  const azar = (a, b) => a + Math.random() * (b - a);
  const relojes = new WeakMap(); // svg → temporizador de la expresión

  const EXPRESIONES = ['normal', 'feliz', 'curioso', 'pensativo', 'sorprendido', 'travieso', 'enfadado', 'energizado', 'glitch'];

  /** Cambia la expresión (con transición). Si se da `ms`, vuelve a la normal después. */
  function expresion(svg, nombre, ms) {
    if (!svg || !EXPRESIONES.includes(nombre)) return;
    clearTimeout(relojes.get(svg));
    svg.dataset.exp = nombre;
    if (ms) relojes.set(svg, setTimeout(() => { svg.dataset.exp = 'normal'; }, ms));
  }

  /** Pone una clase un rato (reinicia la animación si ya estaba). */
  function clase(svg, nombre, ms) {
    if (!svg || quieto) return espera(0);
    svg.classList.remove(nombre);
    void svg.getBoundingClientRect();
    svg.classList.add(nombre);
    return espera(ms).then(() => svg.classList.remove(nombre));
  }

  const centro = (el) => {
    const r = el.getBoundingClientRect();
    return { x: r.left + r.width / 2, y: r.top + r.height / 2, r };
  };

  /** Se rompe en triángulos que salen volando. */
  function fragmentos(svg, cuantos = 14) {
    if (quieto) return;
    const { x, y, r } = centro(svg);
    for (let i = 0; i < cuantos; i++) {
      const f = document.createElement('i');
      f.className = 'nox-fragmento';
      const ang = Math.random() * Math.PI * 2;
      const dist = azar(r.width * .4, r.width * 1.1);
      f.style.cssText = `left:${x + azar(-r.width / 4, r.width / 4)}px;top:${y + azar(-r.height / 3, r.height / 3)}px;`
        + `--t:${azar(5, 13)}px;--x:${Math.cos(ang) * dist}px;--y:${Math.sin(ang) * dist}px;--r:${azar(-360, 360)}deg;--d:${azar(.45, .8)}s`;
      document.body.append(f);
      setTimeout(() => f.remove(), 900);
    }
  }

  /** Onda de energía desde el centro. */
  function onda(svg) {
    if (quieto) return;
    const { x, y, r } = centro(svg);
    const o = document.createElement('i');
    const t = Math.max(r.width, r.height);
    o.className = 'nox-onda';
    o.style.cssText = `left:${x - t / 2}px;top:${y - t / 2}px;width:${t}px;height:${t}px`;
    document.body.append(o);
    setTimeout(() => o.remove(), 750);
  }

  /** Interferencia en toda la pantalla (no bloquea nada). */
  function interferencia() {
    if (quieto) return;
    const i = document.createElement('div');
    i.className = 'nox-interferencia';
    document.body.append(i);
    setTimeout(() => i.remove(), 600);
  }

  /** Un rayo que sale de Nox hacia un punto (o un borde al azar). Hace reaccionar lo que toque. */
  function chispazo(svg, hacia) {
    if (quieto) return;
    const { x, y } = centro(svg);
    const w = innerWidth, h = innerHeight;
    const fin = hacia || [{ x: azar(0, w), y: -10 }, { x: azar(0, w), y: h + 10 }, { x: -10, y: azar(0, h) }, { x: w + 10, y: azar(0, h) }][Math.floor(Math.random() * 4)];
    const pasos = 9;
    const puntos = [];
    for (let k = 0; k <= pasos; k++) {
      const t = k / pasos;
      const desvio = k === 0 || k === pasos ? 0 : azar(-38, 38);
      puntos.push(`${x + (fin.x - x) * t + desvio},${y + (fin.y - y) * t + desvio * .6}`);
    }
    const ns = 'http://www.w3.org/2000/svg';
    const s = document.createElementNS(ns, 'svg');
    s.setAttribute('class', 'nox-chispazo');
    const p = document.createElementNS(ns, 'polyline');
    p.setAttribute('points', puntos.join(' '));
    s.append(p);
    document.body.append(s);
    p.style.setProperty('--largo', Math.ceil(p.getTotalLength()));
    // Lo que está a mitad de camino "siente" el rayo
    const medio = document.elementFromPoint((x + fin.x) / 2, (y + fin.y) / 2)?.closest('button, a, .tarjeta, .task, input, .g-rutina, .rc-cifra');
    if (medio && !medio.closest('.nox-vivo')) {
      medio.classList.remove('nox-tocado');
      void medio.offsetWidth;
      medio.classList.add('nox-tocado');
      setTimeout(() => medio.classList.remove('nox-tocado'), 500);
    }
    setTimeout(() => s.remove(), 700);
  }

  /** Desaparece fragmentándose, ejecuta `mover` (cambiarlo de sitio) y se reconstruye. */
  async function teletransportar(svg, mover) {
    if (quieto) { await mover?.(); return; }
    expresion(svg, 'glitch');
    await espera(180);
    svg.classList.add('desaparece');
    fragmentos(svg);
    await espera(480);
    await mover?.();
    svg.classList.remove('desaparece');
    await clase(svg, 'reaparece', 700);
    expresion(svg, Math.random() < .5 ? 'travieso' : 'sorprendido', 1600);
  }

  /** Descarga: se expande, onda y rayos. */
  function descarga(svg) {
    expresion(svg, 'energizado', 1400);
    onda(svg);
    return clase(svg, 'descarga', 600);
  }

  window.NoxCore = {
    EXPRESIONES,
    quieto,
    expresion,
    clase,
    zap: (svg) => clase(svg, 'zap', 460),
    descarga,
    estirar: (svg) => clase(svg, 'estira', 750),
    invertir: (svg) => clase(svg, 'invertido', 1400),
    brusco: (svg) => clase(svg, 'brusco', 520),
    mirar: (svg, ms = 1800) => { expresion(svg, 'normal'); return clase(svg, 'mirar', ms); },
    girar: (svg, lado, ms = 900) => clase(svg, lado === 'i' ? 'vuelta-i' : 'vuelta-d', ms),
    fragmentos,
    onda,
    interferencia,
    chispazo,
    teletransportar,
    espera,
    azar,
  };
})();
