// Animaciones de la landing de Midnight Rise.
(() => {
  const quieto = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ===== 1. Cielo: estrellas que titilan + estrellas fugaces =====
     Optimizado: resolución máx. 1.5x, menos estrellas, estrellas pre-dibujadas
     como imagen, ~30 cuadros/seg cuando no hay estrella fugaz, y arranca
     después de que la página terminó de cargar. */
  const canvas = document.getElementById('sky');
  const ctx = canvas.getContext('2d', { alpha: false });
  const amanecer = document.getElementById('amanecer');
  let ancho = 0, alto = 0, estrellas = [], fugaces = [], proximaFugaz = 0;
  let noche = 1, scroll = 0, ultimoCuadro = 0, anima = false;

  // Estrella pre-dibujada (punto con halo) que luego solo se "estampa"
  const sprite = document.createElement('canvas');
  sprite.width = sprite.height = 32;
  {
    const s = sprite.getContext('2d');
    const g = s.createRadialGradient(16, 16, 0, 16, 16, 16);
    g.addColorStop(0, 'rgba(255,255,255,1)');
    g.addColorStop(0.18, 'rgba(255,255,255,.9)');
    g.addColorStop(0.32, 'rgba(255,255,255,.15)');
    g.addColorStop(1, 'rgba(255,255,255,0)');
    s.fillStyle = g;
    s.fillRect(0, 0, 32, 32);
  }

  function crearCielo() {
    const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    ancho = window.innerWidth;
    alto = window.innerHeight;
    canvas.width = Math.round(ancho * dpr);
    canvas.height = Math.round(alto * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const cantidad = Math.min(380, Math.round((ancho * alto) / 3800));
    estrellas = Array.from({ length: cantidad }, () => {
      const r = Math.random() ** 3 * 1.4 + 0.35;          // la mayoría pequeñas, pocas grandes
      return {
        x: Math.random() * ancho,
        y: Math.random() * alto,
        tam: r * 6,                                       // tamaño del sprite en pantalla
        brillo: Math.random() * 0.6 + 0.35,
        vel: Math.random() * 0.002 + 0.0006,              // velocidad de titileo
        fase: Math.random() * Math.PI * 2,
        prof: Math.random() * 0.25 + 0.05,                // profundidad para el parallax
      };
    });
    medirScroll();
  }

  // Se calcula solo al hacer scroll (antes se medía en cada cuadro)
  function medirScroll() {
    scroll = window.scrollY;
    const r = amanecer.getBoundingClientRect();
    const progreso = Math.min(1, Math.max(0, (alto - r.top) / (alto * 0.9)));
    noche = 1 - progreso * 0.9;                           // las estrellas se apagan con la luz dorada
  }

  function lanzarFugaz() {
    const desdeArriba = Math.random() < 0.5;
    fugaces.push({
      x: desdeArriba ? Math.random() * ancho * 0.8 + ancho * 0.1 : ancho * (0.4 + Math.random() * 0.6),
      y: desdeArriba ? -20 : Math.random() * alto * 0.4,
      vx: -(Math.random() * 6 + 7),
      vy: Math.random() * 3 + 3,
      vida: 0,
      max: 70 + Math.random() * 30,
    });
  }

  function dibujar(t) {
    ctx.fillStyle = '#000';
    ctx.fillRect(0, 0, ancho, alto);

    for (const e of estrellas) {
      const titileo = quieto ? 1 : 0.55 + 0.45 * Math.sin(t * e.vel + e.fase);
      let y = (e.y - scroll * e.prof) % alto;
      if (y < 0) y += alto;
      ctx.globalAlpha = e.brillo * titileo * noche;
      ctx.drawImage(sprite, e.x - e.tam / 2, y - e.tam / 2, e.tam, e.tam);
    }

    for (const f of fugaces) {
      const alfa = Math.sin((f.vida / f.max) * Math.PI) * noche;
      const cola = ctx.createLinearGradient(f.x, f.y, f.x - f.vx * 14, f.y - f.vy * 14);
      cola.addColorStop(0, `rgba(255,255,255,${alfa})`);
      cola.addColorStop(1, 'rgba(255,255,255,0)');
      ctx.globalAlpha = 1;
      ctx.strokeStyle = cola;
      ctx.lineWidth = 1.6;
      ctx.lineCap = 'round';
      ctx.beginPath();
      ctx.moveTo(f.x, f.y);
      ctx.lineTo(f.x - f.vx * 14, f.y - f.vy * 14);
      ctx.stroke();
    }
    ctx.globalAlpha = 1;
  }

  function animar(t) {
    if (!anima) return;
    requestAnimationFrame(animar);

    // Sin estrella fugaz basta con ~30 cuadros/seg para el titileo
    if (!fugaces.length && t - ultimoCuadro < 32) return;
    const pasos = Math.min(4, Math.max(1, Math.round((t - ultimoCuadro) / 16.7)));
    ultimoCuadro = t;

    if (t > proximaFugaz) {
      lanzarFugaz();
      proximaFugaz = t + 3500 + Math.random() * 6000;
    }
    for (const f of fugaces) {                            // misma velocidad sin importar los FPS
      f.vida += pasos;
      f.x += f.vx * pasos;
      f.y += f.vy * pasos;
    }
    fugaces = fugaces.filter((f) => f.vida < f.max);
    dibujar(t);
  }

  function encenderCielo() {
    crearCielo();
    dibujar(0);
    canvas.classList.add('on');
    window.addEventListener('resize', () => { crearCielo(); dibujar(performance.now()); });
    window.addEventListener('scroll', () => { medirScroll(); if (quieto) dibujar(0); }, { passive: true });
    if (quieto) return;

    proximaFugaz = performance.now() + 2500;
    anima = true;
    requestAnimationFrame(animar);

    // Si la pestaña no se ve, no se dibuja nada
    document.addEventListener('visibilitychange', () => {
      anima = !document.hidden;
      if (anima) requestAnimationFrame(animar);
    });
  }

  // El cielo arranca cuando la página ya cargó (no compite con la carga inicial)
  const arrancar = () => ('requestIdleCallback' in window ? requestIdleCallback(encenderCielo, { timeout: 800 }) : setTimeout(encenderCielo, 200));
  if (document.readyState === 'complete') arrancar();
  else window.addEventListener('load', arrancar, { once: true });

  /* ===== 2. Barra de navegación con fondo al bajar ===== */
  const nav = document.getElementById('nav');
  const marcarNav = () => nav.classList.toggle('scrolled', window.scrollY > 20);
  marcarNav();
  window.addEventListener('scroll', marcarNav, { passive: true });

  /* ===== 3. Elementos que aparecen al hacer scroll ===== */
  const observador = new IntersectionObserver((entradas) => {
    for (const e of entradas) {
      if (!e.isIntersecting) continue;
      e.target.classList.add(e.target.id === 'timeline' ? 'is-on' : e.target.id === 'amanecer' ? 'is-up' : 'is-visible');
      observador.unobserve(e.target);
    }
  }, { threshold: 0.18, rootMargin: '0px 0px -8% 0px' });

  document.querySelectorAll('[data-reveal], #timeline, #amanecer').forEach((el) => observador.observe(el));

  /* ===== 4. Luz que sigue al mouse en las tarjetas ===== */
  document.querySelectorAll('.module, .step').forEach((card) => {
    card.addEventListener('pointermove', (e) => {
      const r = card.getBoundingClientRect();
      card.style.setProperty('--mx', `${e.clientX - r.left}px`);
      card.style.setProperty('--my', `${e.clientY - r.top}px`);
    });
  });

  /* ===== 5. La luna se mueve un poco con el mouse ===== */
  const cosmos = document.getElementById('cosmos');
  if (!quieto && window.matchMedia('(pointer: fine)').matches) {
    let pendiente = false, mx = 0, my = 0;
    window.addEventListener('pointermove', (e) => {
      // Durante la intro la luna del hero es el destino del viaje: no debe moverse
      if (document.documentElement.classList.contains('intro')) return;
      mx = e.clientX / window.innerWidth - 0.5;
      my = e.clientY / window.innerHeight - 0.5;
      if (pendiente) return;
      pendiente = true;
      requestAnimationFrame(() => {
        cosmos.style.setProperty('--px', mx.toFixed(3));
        cosmos.style.setProperty('--py', my.toFixed(3));
        pendiente = false;
      });
    }, { passive: true });
  }
})();
