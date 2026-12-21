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

  // ---------- Agujero negro: disco, luz curvada y polvo ----------
  // Todo se dibuja UNA vez en canvas; después solo gira con CSS (transform),
  // así que no cuesta nada mientras está en pantalla.
  const discos = [...document.querySelectorAll('.ring-spin')];
  const lente = document.querySelector('.lens');
  const polvo = document.querySelector('.dust-spin');
  if (!discos.length) return;

  // Aleatorio con semilla: se ve igual cada vez que abres la app.
  const azar = (semilla) => () => {
    semilla |= 0; semilla = (semilla + 0x6d2b79f5) | 0;
    let t = Math.imul(semilla ^ (semilla >>> 15), 1 | semilla);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };

  // Prepara un canvas a su tamaño en pantalla y da herramientas de dibujo.
  const preparar = (canvas, dprMax, semilla) => {
    const S = canvas.clientWidth;
    const dpr = Math.min(window.devicePixelRatio || 1, dprMax);
    canvas.width = canvas.height = Math.round(S * dpr);
    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    const r = azar(semilla);
    const k = Math.max(1, S / 300);                       // pantallas grandes: más partículas
    return {
      S, ctx, r, c: S / 2,
      tam: Math.sqrt(k),
      cuantas: (n) => Math.round(n * Math.min(Math.pow(k, 1.5), 4.5)),
      gauss: () => Math.sqrt(-2 * Math.log(r() || 1e-9)) * Math.cos(2 * Math.PI * r()),
      punto(x, y, t, color) { ctx.fillStyle = color; ctx.beginPath(); ctx.arc(x, y, t, 0, Math.PI * 2); ctx.fill(); },
    };
  };

  // Color según la distancia al centro: blanco caliente → azul → índigo
  const mezclar = (t) => {
    const a = [228, 234, 255], b = [140, 170, 255], z = [88, 106, 214];
    const [p, q, u] = t < 0.35 ? [a, b, t / 0.35] : [b, z, (t - 0.35) / 0.65];
    return p.map((v, i) => Math.round(v + (q[i] - v) * u)).join(', ');
  };

  // Disco de acreción (se ve inclinado por CSS)
  const dibujarDisco = () => {
    const { S, ctx, r, c, tam, cuantas, gauss, punto } = preparar(discos[0], 1.5, 7);
    const R0 = S * 0.19, R1 = S * 0.49;                  // borde interior y exterior
    const enRadio = (t) => R0 + t * (R1 - R0);
    // Brillo: fuerte adentro, se apaga hacia afuera, con huecos oscuros entre bandas
    const huecos = [[0.27, 0.305], [0.5, 0.545], [0.7, 0.715], [0.84, 0.86]];
    const brillo = (t) => (huecos.some(([a, b]) => t > a && t < b) ? 0.12 : 1) * (0.12 + 0.88 * Math.pow(1 - t, 1.25));
    const grumos = (a) => 0.55 + 0.45 * Math.pow(Math.sin(a * 1.5 + 0.8), 2);
    const xy = (a, rad) => [c + Math.cos(a) * rad, c + Math.sin(a) * rad];

    // 1) Bruma: el cuerpo del disco (borde interior difuso, no un óvalo nítido)
    for (let i = 0, n = cuantas(4600); i < n; i++) {
      const t = Math.pow(r(), 1.35), a = r() * Math.PI * 2, b = brillo(t) * grumos(a);
      if (r() > b + 0.08) continue;
      punto(...xy(a, enRadio(t) - Math.abs(gauss()) * S * 0.012 * (1 - t)), (1.3 + r() * 2.6) * tam, `rgba(${mezclar(t)}, ${(0.04 + r() * 0.08) * (0.5 + b)})`);
    }

    // 2) Estelas: arcos finos que dan sensación de velocidad
    ctx.lineCap = 'round';
    for (let i = 0, n = cuantas(1200); i < n; i++) {
      const t = Math.pow(r(), 1.25), a = r() * Math.PI * 2, b = brillo(t);
      if (r() > b + 0.1) continue;
      ctx.strokeStyle = `rgba(${mezclar(t)}, ${(0.06 + r() * 0.24) * (0.25 + b)})`;
      ctx.lineWidth = (0.4 + r() * 0.8) * Math.min(tam, 1.4);
      ctx.beginPath();
      ctx.arc(c, c, enRadio(t), a, a + (0.015 + r() * 0.1) * Math.pow(1 - t, 1.5));
      ctx.stroke();
    }

    // 3) Brazos en espiral cayendo hacia el centro
    for (let i = 0, n = cuantas(900); i < n; i++) {
      const brazo = i % 3, s = r();
      const a = brazo * (Math.PI * 2 / 3) - s * 5.2 + gauss() * 0.05;
      const t = 0.03 + s * 0.62 + gauss() * 0.012;
      punto(...xy(a, enRadio(t)), (0.35 + r() * 0.7) * Math.min(tam, 1.4), `rgba(${mezclar(t)}, ${0.25 + r() * 0.5})`);
    }

    // 4) Destellos (algunos cálidos)
    for (let i = 0, n = cuantas(2400); i < n; i++) {
      const t = Math.pow(r(), 1.1), a = r() * Math.PI * 2, b = brillo(t);
      if (r() > b * grumos(a) + 0.12) continue;
      const p = r();
      const color = p < 0.09 ? '255, 178, 130' : p < 0.2 ? '255, 255, 255' : mezclar(t);
      punto(...xy(a, enRadio(t)), (0.35 + r() * 0.9) * Math.min(tam, 1.5), `rgba(${color}, ${(0.35 + r() * 0.65) * (0.45 + 0.55 * b)})`);
    }


    // 6) Estrellas brillantes con halo
    for (let i = 0, n = cuantas(40); i < n; i++) {
      const t = r() * 0.9, [x, y] = xy(r() * Math.PI * 2, enRadio(t));
      const halo = ctx.createRadialGradient(x, y, 0, x, y, 4 * tam);
      halo.addColorStop(0, r() < 0.25 ? 'rgba(255, 196, 150, .95)' : 'rgba(238, 244, 255, .95)');
      halo.addColorStop(1, 'rgba(160, 190, 255, 0)');
      ctx.fillStyle = halo;
      ctx.fillRect(x - 4 * tam, y - 4 * tam, 8 * tam, 8 * tam);
    }

    // La otra mitad del disco usa la misma imagen
    discos.slice(1).forEach((otro) => {
      otro.width = otro.height = discos[0].width;
      otro.getContext('2d').drawImage(discos[0], 0, 0);
    });
    discos.forEach((d) => d.classList.add('listo'));
  };

  // Volumen: el disco tiene grosor. Se dibuja en perspectiva (misma inclinación que el CSS:
  // rotate(-14deg) scaleY(.22)) con partículas que se separan por encima y por debajo del plano,
  // más hinchado cerca del agujero. La mitad lejana va detrás del agujero y la cercana delante.
  const vols = { back: document.querySelector('.vol-back'), front: document.querySelector('.vol-front') };
  const dibujarVolumen = () => {
    if (!vols.back || !vols.front) return;
    const capas = { back: preparar(vols.back, 1.5, 51), front: preparar(vols.front, 1.5, 52) };
    const { S, r, c, tam, cuantas, gauss } = capas.back;
    const giro = -14 * Math.PI / 180, aplastar = 0.22;
    const cos = Math.cos(giro), sin = Math.sin(giro);
    const R0 = S * 0.19, R1 = S * 0.49;
    // Punto del disco (ángulo, radio) + altura sobre el plano → pantalla
    const pantalla = (a, rad, alto) => {
      const x = Math.cos(a) * rad, y = Math.sin(a) * rad * aplastar - alto;
      return [c + x * cos - y * sin, c + x * sin + y * cos];
    };
    const dibujar = (capa, x, y, t, color) => { capa.ctx.fillStyle = color; capa.ctx.beginPath(); capa.ctx.arc(x, y, t, 0, Math.PI * 2); capa.ctx.fill(); };

    // Bruma hinchada (la "dona" caliente alrededor del agujero)
    for (let i = 0, n = cuantas(1400); i < n; i++) {
      const t = Math.pow(r(), 2.4), a = r() * Math.PI * 2;
      const rad = R0 + t * (R1 - R0) * 0.5;
      const grosor = S * 0.011 * Math.pow(1 - t, 1.6) + S * 0.002;
      const [x, y] = pantalla(a, rad, gauss() * grosor);
      const capa = Math.sin(a) < 0 ? capas.back : capas.front;
      dibujar(capa, x, y, (0.8 + r() * 1.5) * Math.min(tam, 1.5), `rgba(${mezclar(t)}, ${(0.03 + r() * 0.05) * (1.2 - t)})`);
    }
    // Chispas con altura: lo que hace que se vea en 3D
    for (let i = 0, n = cuantas(1500); i < n; i++) {
      const t = Math.pow(r(), 1.8), a = r() * Math.PI * 2;
      const rad = R0 + t * (R1 - R0) * 0.6;
      const grosor = S * 0.009 * Math.pow(1 - t, 1.4) + S * 0.0015;
      const [x, y] = pantalla(a, rad, gauss() * grosor);
      const capa = Math.sin(a) < 0 ? capas.back : capas.front;
      const p = r();
      const color = p < 0.08 ? '255, 182, 136' : p < 0.25 ? '255, 255, 255' : mezclar(t);
      dibujar(capa, x, y, (0.3 + r() * 0.65) * Math.min(tam, 1.3), `rgba(${color}, ${(0.25 + r() * 0.55) * (1.1 - t * 0.7)})`);
    }
    vols.back.classList.add('listo');
    vols.front.classList.add('listo');
  };

  // Luz curvada: el disco de atrás se ve "doblado" por encima (y un poco por debajo) del agujero
  const dibujarLente = () => {
    if (!lente) return;
    const { S, r, c, tam, cuantas, gauss, punto } = preparar(lente, 1.5, 21);
    const Rh = S * 0.281;                                  // radio del agujero dentro de este canvas
    // Arco grueso arriba, uno más fino abajo, casi nada a los lados
    const peso = (a) => { const y = Math.sin(a); return 0.1 + (y < 0 ? 0.9 * Math.pow(-y, 0.6) : 0.5 * Math.pow(y, 0.8)); };
    for (let i = 0, n = cuantas(2600); i < n; i++) {
      const a = r() * Math.PI * 2, w = peso(a);
      if (r() > w) continue;
      const d = Math.abs(gauss()) * S * 0.05 * (0.35 + w);
      punto(c + Math.cos(a) * (Rh * 1.05 + d), c + Math.sin(a) * (Rh * 1.05 + d), (1.2 + r() * 2.2) * tam,
        `rgba(${mezclar(Math.min(1, d / (S * 0.12)))}, ${(0.06 + r() * 0.1) * (0.4 + w)})`);
    }
    for (let i = 0, n = cuantas(3000); i < n; i++) {
      const a = r() * Math.PI * 2, w = peso(a);
      if (r() > w) continue;
      const d = Math.abs(gauss()) * S * 0.04 * (0.3 + w);
      punto(c + Math.cos(a) * (Rh * 1.04 + d), c + Math.sin(a) * (Rh * 1.04 + d), (0.3 + r() * 0.75) * Math.min(tam, 1.4),
        `rgba(${r() < 0.07 ? '255, 186, 140' : mezclar(Math.min(1, d / (S * 0.1)))}, ${(0.4 + r() * 0.6) * (0.3 + 0.7 * w)})`);
    }
    lente.classList.add('listo');
  };

  // Polvo exterior: tenue y disperso (resolución normal, no hace falta más)
  const dibujarPolvo = () => {
    if (!polvo) return;
    const { S, r, c, tam, cuantas, gauss, punto } = preparar(polvo, 1, 33);
    for (let i = 0, n = cuantas(900); i < n; i++) {
      const a = r() * Math.PI * 2;
      const rad = S * (0.36 + Math.abs(gauss()) * 0.05) * (r() < 0.25 ? 1.12 : 1);
      const calido = r() < 0.1;
      punto(c + Math.cos(a) * rad, c + Math.sin(a) * rad, (0.3 + r() * 0.8) * Math.min(tam, 1.3),
        `rgba(${calido ? '255, 190, 150' : '175, 195, 255'}, ${0.08 + r() * 0.35})`);
    }
    polvo.classList.add('listo');
  };

  // Cada capa en su propio turno: la página nunca se queda pegada mucho tiempo
  const cuandoPuedas = window.requestIdleCallback || ((fn) => setTimeout(fn, 60));
  const enTurnos = (pasos) => { const p = pasos.shift(); if (p) cuandoPuedas(() => { p(); enTurnos(pasos); }); };

  let ultimoTamano = 0;
  const dibujarTodo = () => {
    const S = discos[0].clientWidth;
    if (!S || Math.abs(S - ultimoTamano) < 40) return;
    ultimoTamano = S;
    enTurnos([dibujarDisco, dibujarVolumen, dibujarLente, dibujarPolvo]);
  };

  dibujarTodo();

  let espera;
  window.addEventListener('resize', () => {
    clearTimeout(espera);
    espera = setTimeout(dibujarTodo, 250);
  });

  // ---------- Easter egg: interactuar con el agujero negro ----------
  // · Mover el mouse por la escena: se inclina en 3D y las capas se mueven con profundidad.
  // · Agarrar y arrastrar: el disco gira y frena poco a poco.
  // · Un clic: onda de luz. Tres clics rápidos: se traga las tarjetas y luego vuelven.
  const escena = document.querySelector('.auth-scene');
  const orbita = document.querySelector('.orbit');
  if (!escena || !orbita || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const discosGiran = [...document.querySelectorAll('.ring-spin')];
  const polvoGira = document.querySelector('.dust-spin');
  const fondo = document.querySelector('.dust');
  const agujero = document.querySelector('.planet');
  const tarjetas = [...document.querySelectorAll('.chip')];

  let mx = 0, my = 0, tx = 0, ty = 0;           // inclinación actual / objetivo (-1 a 1)
  let giro = 0, vel = 0;                         // giro extra del disco (grados) y su velocidad
  let arrastrando = false, ultimoX = 0, recorrido = 0;
  let corriendo = false;

  // Un solo bucle de animación; se apaga solo cuando todo queda quieto
  const paso = () => {
    mx += (tx - mx) * 0.08;
    my += (ty - my) * 0.08;
    vel *= arrastrando ? 0.85 : 0.965;
    giro += vel;
    orbita.style.transform = `perspective(1100px) rotateX(${(-my * 9).toFixed(2)}deg) rotateY(${(mx * 11).toFixed(2)}deg)`;
    if (fondo) fondo.style.translate = `${(mx * -12).toFixed(1)}px ${(my * -9).toFixed(1)}px`;
    tarjetas.forEach((t, i) => { t.style.translate = `${(mx * (14 + i * 5)).toFixed(1)}px ${(my * (10 + i * 4)).toFixed(1)}px`; });
    discosGiran.forEach((d) => { d.style.rotate = `${giro.toFixed(2)}deg`; });
    if (polvoGira) polvoGira.style.rotate = `${(giro * 0.35).toFixed(2)}deg`;

    const quieto = !arrastrando && Math.abs(tx - mx) < 0.001 && Math.abs(ty - my) < 0.001 && Math.abs(vel) < 0.01;
    if (quieto) { vel = 0; corriendo = false; return; }
    requestAnimationFrame(paso);
  };
  const arrancar = () => { if (!corriendo) { corriendo = true; requestAnimationFrame(paso); } };

  // Inclinación con el mouse (solo con mouse; en el celular no hay "pasar por encima")
  if (matchMedia('(hover: hover) and (pointer: fine)').matches) {
    escena.addEventListener('pointermove', (e) => {
      const r = escena.getBoundingClientRect();
      tx = ((e.clientX - r.left) / r.width) * 2 - 1;
      ty = ((e.clientY - r.top) / r.height) * 2 - 1;
      arrancar();
    });
    escena.addEventListener('pointerleave', () => { tx = 0; ty = 0; arrancar(); });
  }

  // Agarrar y girar
  orbita.addEventListener('pointerdown', (e) => {
    arrastrando = true; recorrido = 0; ultimoX = e.clientX;
    orbita.setPointerCapture(e.pointerId);
    orbita.classList.add('agarrado');
    arrancar();
  });
  orbita.addEventListener('pointermove', (e) => {
    if (!arrastrando) return;
    const dx = e.clientX - ultimoX;
    ultimoX = e.clientX;
    recorrido += Math.abs(dx);
    vel = vel * 0.4 + dx * 0.5 * 0.6;
  });
  const soltar = () => {
    if (!arrastrando) return;
    arrastrando = false;
    orbita.classList.remove('agarrado');
    if (recorrido < 6) clic();
  };
  orbita.addEventListener('pointerup', soltar);
  orbita.addEventListener('pointercancel', soltar);

  const efecto = (clase) => {
    const el = document.createElement('span');
    el.className = clase;
    orbita.appendChild(el);
    el.addEventListener('animationend', () => el.remove());
  };

  let clics = [], tragando = false;
  const clic = () => {
    const ahora = performance.now();
    clics = clics.filter((t) => ahora - t < 1200).concat(ahora);
    efecto('onda');
    vel += 5;
    arrancar();
    if (clics.length >= 3) { clics = []; tragar(); }
  };

  // El agujero negro se traga las tarjetas y después las devuelve
  const tragar = () => {
    if (tragando) return;
    tragando = true;
    vel = 30;
    arrancar();
    efecto('destello');
    agujero.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.14)' }, { transform: 'scale(1)' }],
      { duration: 1000, easing: 'cubic-bezier(.3, .7, .3, 1)' });

    const centro = orbita.getBoundingClientRect();
    const cx = centro.left + centro.width / 2, cy = centro.top + centro.height / 2;
    const idas = tarjetas.map((t, i) => {
      const r = t.getBoundingClientRect();
      const dx = cx - (r.left + r.width / 2), dy = cy - (r.top + r.height / 2);
      return t.animate(
        [{ translate: t.style.translate || '0px 0px', scale: '1', rotate: '0deg', opacity: 1 },
         { translate: `${dx}px ${dy}px`, scale: '0.05', rotate: `${i % 2 ? -200 : 200}deg`, opacity: 0 }],
        { duration: 900 + i * 160, easing: 'cubic-bezier(.55, 0, .9, .45)', fill: 'forwards' });
    });

    setTimeout(() => {
      tarjetas.forEach((t, i) => {
        idas[i].cancel();
        t.animate([{ opacity: 0, scale: '0.85', translate: '0px 24px' }, { opacity: 1, scale: '1', translate: t.style.translate || '0px 0px' }],
          { duration: 800, delay: i * 140, easing: 'cubic-bezier(.2, .8, .2, 1)', fill: 'backwards' });
      });
      setTimeout(() => { tragando = false; }, 1000);
    }, 3200);
  };

})();
