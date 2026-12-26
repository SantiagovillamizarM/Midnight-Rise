// Nox: motor de expresiones. Nox es solo una cabeza quieta: lo único que cambia son los ojos.
// Lo usan nox.js (la presentación del gym) y nox-vivo.js (Nox en la app). Lo visual está en nox.css.
(() => {
  const quieto = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
  const azar = (a, b) => a + Math.random() * (b - a);
  const relojes = new WeakMap(); // svg → temporizador de la expresión

  const EXPRESIONES = ['normal', 'feliz', 'curioso', 'pensativo', 'sorprendido', 'travieso', 'enfadado', 'energizado'];

  /** Cambia la expresión de los ojos. Si se da `ms`, vuelve a la normal después. */
  function expresion(svg, nombre, ms) {
    if (!svg || !EXPRESIONES.includes(nombre)) return;
    clearTimeout(relojes.get(svg));
    svg.dataset.exp = nombre;
    if (ms) relojes.set(svg, setTimeout(() => { svg.dataset.exp = 'normal'; }, ms));
  }

  /** Los ojos "hablan" durante `ms`. */
  function hablar(svg, ms) {
    if (!svg) return;
    clearTimeout(svg.noxHabla);
    svg.classList.add('hablando');
    svg.noxHabla = setTimeout(() => svg.classList.remove('hablando'), ms);
  }

  window.NoxCore = { EXPRESIONES, quieto, expresion, hablar, espera, azar };
})();
