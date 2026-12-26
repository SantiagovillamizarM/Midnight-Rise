// Nox: motor de expresiones. Nox es solo una cabeza quieta: lo único que cambia son los ojos.
// Lo usan nox.js (la presentación del gym) y nox-vivo.js (Nox en la app). Lo visual está en nox.css.
(() => {
  const quieto = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
  const azar = (a, b) => a + Math.random() * (b - a);
  const relojes = new WeakMap(); // svg → temporizador de la expresión

  const EXPRESIONES = ['normal', 'feliz', 'pensativo', 'sorprendido', 'travieso', 'enfadado', 'energizado'];

  /** Cambia la expresión de los ojos. Si se da `ms`, vuelve a la normal después. */
  function expresion(svg, nombre, ms) {
    if (!svg || !EXPRESIONES.includes(nombre)) return;
    clearTimeout(relojes.get(svg));
    svg.dataset.exp = nombre;
    if (ms) relojes.set(svg, setTimeout(() => { svg.dataset.exp = 'normal'; }, ms));
  }

  // ---------- Movimiento al hablar (suave) ----------
  // Mientras un .nox habla, mueve la cabeza y los ojos. La intensidad sube y baja poco a poco,
  // así no salta al empezar ni al terminar. El bucle solo corre mientras alguno se está moviendo.
  const fuerza = new Map(); // svg → intensidad actual (0 = quieto, 1 = hablando)
  let antes = 0;
  let corriendo = false;
  function cuadro(ahora) {
    const dt = Math.min((ahora - (antes || ahora)) / 1000, .05);
    antes = ahora;
    const t = ahora / 1000;
    fuerza.forEach((f, s) => {
      const meta = s.isConnected && s.classList.contains('hablando') ? 1 : 0;
      f += (meta - f) * Math.min(1, dt * (meta ? 7 : 4));
      const cabeza = s.querySelector('.nox-cabeza');
      const ojos = s.querySelectorAll('.nox-cara polygon');
      if (f < .002 && !meta) {
        fuerza.delete(s);
        if (cabeza) cabeza.style.transform = '';
        ojos.forEach((o) => { o.style.transform = ''; });
        return;
      }
      fuerza.set(s, f);
      // Cabeceo: suma de ondas lentas para que no se vea mecánico
      const giro = f * (2.4 * Math.sin(t * 4.2) + .9 * Math.sin(t * 9.1 + 1));
      const sube = f * (1.2 * Math.sin(t * 8.4 + .6) + .5 * Math.sin(t * 13 + 2));
      if (cabeza) cabeza.style.transform = `translateY(${sube.toFixed(2)}px) rotate(${giro.toFixed(2)}deg)`;
      // Ojos: se entrecierran y abren al ritmo de las sílabas, el derecho un poco desfasado
      ojos.forEach((o, k) => {
        const fase = k % 2 ? 1.3 : 0;
        const a = .5 + .5 * Math.sin(t * 17 + fase) * Math.sin(t * 5.3 + fase * .5);
        o.style.transform = `scaleY(${(1 - f * .38 * a).toFixed(3)})`;
      });
    });
    if (fuerza.size) requestAnimationFrame(cuadro);
    else { corriendo = false; antes = 0; }
  }

  /** Empieza o deja de hablar (la clase "hablando" la usa el CSS y este bucle). */
  function hablando(svg, si) {
    if (!svg) return;
    svg.classList.toggle('hablando', si);
    if (si && !quieto) {
      if (!fuerza.has(svg)) fuerza.set(svg, 0);
      if (!corriendo) { corriendo = true; requestAnimationFrame(cuadro); }
    }
  }

  /** Habla durante `ms`. */
  function hablar(svg, ms) {
    if (!svg) return;
    clearTimeout(svg.noxHabla);
    hablando(svg, true);
    svg.noxHabla = setTimeout(() => hablando(svg, false), ms);
  }

  window.NoxCore = { EXPRESIONES, quieto, expresion, hablar, hablando, espera, azar };
})();
