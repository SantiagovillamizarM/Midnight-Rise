// Pantallas de cuenta: anillo de partículas, mostrar/ocultar contraseña
// y evitar enviar el formulario dos veces.
(() => {
  // ---------- Mostrar / ocultar contraseña ----------
  document.querySelectorAll('[data-ver]').forEach((boton) => {
    boton.addEventListener('click', () => {
      const input = boton.parentElement.querySelector('input');
      const mostrar = input.type === 'password';
      input.type = mostrar ? 'text' : 'password';
      boton.querySelector('use').setAttribute('href', mostrar ? '#i-eye-off' : '#i-eye');
      boton.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
      input.focus();
    });
  });

  // ---------- Enviar una sola vez ----------
  document.querySelectorAll('.auth-form').forEach((form) => {
    form.addEventListener('submit', () => {
      const enviar = form.querySelector('[type="submit"]');
      enviar.disabled = true;
      const texto = enviar.querySelector('span');
      if (texto) texto.textContent = 'Un momento…';
    });
  });

  // ---------- Anillo de partículas ----------
  // Se dibuja UNA vez en un canvas; después solo gira con CSS (transform),
  // así que no cuesta nada mientras está en pantalla.
  const lienzos = [...document.querySelectorAll('.ring-spin')];
  if (!lienzos.length) return;

  // Aleatorio con semilla: el anillo se ve igual cada vez que abres la app.
  const azar = (semilla) => () => {
    semilla |= 0; semilla = (semilla + 0x6d2b79f5) | 0;
    let t = Math.imul(semilla ^ (semilla >>> 15), 1 | semilla);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };

  let ultimoTamano = 0;

  const dibujar = () => {
    const S = lienzos[0].clientWidth;
    if (!S || Math.abs(S - ultimoTamano) < 40) return;
    ultimoTamano = S;

    const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    const px = Math.round(S * dpr);
    const base = lienzos[0];
    base.width = base.height = px;
    const ctx = base.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const r = azar(7);
    const gauss = () => Math.sqrt(-2 * Math.log(r() || 1e-9)) * Math.cos(2 * Math.PI * r());
    const c = S / 2;
    const R = S * 0.4;   // radio medio del anillo
    const W = S * 0.075; // medio ancho
    // En pantallas grandes el anillo es más grande: más partículas y un poco más gruesas
    const k = Math.max(1, S / 300);
    const cuantas = (n) => Math.round(n * Math.min(Math.pow(k, 1.5), 7));
    const tam = Math.sqrt(k);
    // Más densidad en algunas zonas para que no se vea uniforme
    const densidad = (a) => 0.35 + 0.65 * Math.pow(Math.sin(a * 1.5 + 0.8), 2);

    const punto = (a, rad, tam, color) => {
      ctx.fillStyle = color;
      ctx.beginPath();
      ctx.arc(c + Math.cos(a) * rad, c + Math.sin(a) * rad, tam, 0, Math.PI * 2);
      ctx.fill();
    };

    // 1) Bruma azul (el cuerpo del anillo)
    for (let i = 0, n = cuantas(5200); i < n; i++) {
      const a = r() * Math.PI * 2;
      if (r() > densidad(a)) continue;
      punto(a, R + gauss() * W * 0.5, (1.4 + r() * 2.8) * tam, `rgba(105, 145, 235, ${0.05 + r() * 0.09})`);
    }

    // 2) Destellos en los bordes (blanco-azulado, algunos cálidos)
    for (let i = 0, n = cuantas(2600); i < n; i++) {
      const a = r() * Math.PI * 2;
      if (r() > densidad(a) + 0.15) continue;
      const borde = r() < 0.55 ? R + W * 0.85 : R - W * 0.75;
      const p = r();
      const color = p < 0.1 ? '255, 178, 130' : p < 0.17 ? '255, 255, 255' : '190, 212, 255';
      punto(a, borde + gauss() * W * 0.16, (0.4 + r() * 0.9) * Math.min(tam, 1.5), `rgba(${color}, ${0.35 + r() * 0.65})`);
    }

    // 3) Unas pocas estrellas brillantes con halo
    for (let i = 0, n = cuantas(46); i < n; i++) {
      const a = r() * Math.PI * 2;
      const rad = R + gauss() * W * 0.9;
      const x = c + Math.cos(a) * rad;
      const y = c + Math.sin(a) * rad;
      const halo = ctx.createRadialGradient(x, y, 0, x, y, 4);
      const calido = r() < 0.25;
      halo.addColorStop(0, calido ? 'rgba(255, 196, 150, .95)' : 'rgba(235, 242, 255, .95)');
      halo.addColorStop(1, 'rgba(160, 190, 255, 0)');
      ctx.fillStyle = halo;
      ctx.fillRect(x - 4, y - 4, 8, 8);
    }

    // La otra mitad del anillo usa la misma imagen
    lienzos.slice(1).forEach((otro) => {
      otro.width = otro.height = px;
      otro.getContext('2d').drawImage(base, 0, 0);
    });
    lienzos.forEach((l) => l.classList.add('listo'));
  };

  const cuandoPuedas = window.requestIdleCallback || ((fn) => setTimeout(fn, 60));
  cuandoPuedas(dibujar);

  let espera;
  window.addEventListener('resize', () => {
    clearTimeout(espera);
    espera = setTimeout(dibujar, 250);
  });
})();
