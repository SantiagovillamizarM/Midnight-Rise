// Animaciones del gym: las cifras cuentan hasta su valor y las gráficas se dibujan al verse.
// Solo adorno: sin este archivo (o con "reducir movimiento") todo se ve igual, quieto.
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  // ---------- Cifras que cuentan ("3.429", "79,5", "−0,3") ----------
  function contar(el) {
    const nodo = [...el.childNodes].find((n) => n.nodeType === 3 && /\d/.test(n.textContent));
    if (!nodo) return;
    const texto = nodo.textContent;
    const m = texto.match(/^(\s*[−-]?)([\d.]+)(,(\d+))?(.*)$/s);
    if (!m) return;
    const [, signo, enteros, , decimales = '', resto] = m;
    const final = parseFloat(enteros.replace(/\./g, '') + (decimales ? '.' + decimales : ''));
    if (!final || final < 2) return;
    const miles = enteros.includes('.');
    const formato = (v) => signo + v.toLocaleString('es-CO', {
      minimumFractionDigits: decimales.length, maximumFractionDigits: decimales.length, useGrouping: miles,
    }).replace(/\u00a0/g, '') + resto;

    const dura = 900;
    const t0 = performance.now();
    const paso = (t) => {
      const k = Math.min(1, (t - t0) / dura);
      const e = 1 - Math.pow(1 - k, 3);
      nodo.textContent = k < 1 ? formato(decimales ? final * e : Math.round(final * e)) : texto;
      if (k < 1) requestAnimationFrame(paso);
    };
    nodo.textContent = formato(0);
    requestAnimationFrame(paso);
  }

  // ---------- Al entrar en pantalla ----------
  const revelar = document.querySelectorAll('.g-revelar, .g-cifras, .g-racha, .r-resumen .r-bloque, .g-vol, .g-mbarra');
  revelar.forEach((el) => el.classList.add('g-espera'));
  const obs = new IntersectionObserver((entradas) => {
    for (const en of entradas) {
      if (!en.isIntersecting) continue;
      const el = en.target;
      obs.unobserve(el);
      el.classList.replace('g-espera', 'g-visto');
      el.querySelectorAll('dd, .g-racha-cifra strong').forEach(contar);
    }
  }, { rootMargin: '0px 0px -8% 0px' });
  revelar.forEach((el) => obs.observe(el));

  // ---------- El sol (la órbita) asoma sobre el horizonte del planeta ----------
  const orbita = document.querySelector('.g-orbita');
  if (orbita) {
    const ubicar = () => {
      const r = orbita.getBoundingClientRect();
      const raiz = document.documentElement.style;
      raiz.setProperty('--sol-x', `${Math.round(r.left + r.width / 2)}px`);
      raiz.setProperty('--horizonte', `${Math.round(r.top + window.scrollY + r.height * .88)}px`);
    };
    ubicar();
    addEventListener('resize', ubicar);
  }
})();
