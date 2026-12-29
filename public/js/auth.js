// Pantallas de cuenta: anillo de partículas, mostrar/ocultar contraseña
// y evitar enviar el formulario dos veces.
(() => {
  // Sin sesión: se borra lo guardado para usar la app sin señal (páginas, datos y canciones de la
  // cuenta). Lo que falta por subir (mr-cola y los entrenos) NO se borra: se sube al volver a entrar.
  if ('caches' in window) ['mr-paginas', 'mr-datos', 'mr-musica'].forEach((c) => caches.delete(c).catch(() => {}));
  Object.keys(localStorage).filter((k) => /^mr-(copia-v|preparado):|^mr-gym-preparado$/.test(k)).forEach((k) => localStorage.removeItem(k));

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

  // Google: evita doble clic mientras abre su pantalla
  const google = document.querySelector('[data-google]');
  if (google) {
    google.addEventListener('click', () => {
      google.classList.add('yendo');
      google.querySelector('span').textContent = 'Abriendo Google…';
    });
    // Si vuelve con el botón "atrás", el botón queda usable otra vez
    addEventListener('pageshow', (e) => {
      if (e.persisted) {
        google.classList.remove('yendo');
        google.querySelector('span').textContent = 'Continuar con Google';
      }
    });
  }

  // ---------- Agujero negro en 3D (WebGL) ----------
  // Cada partícula es un punto en el espacio (radio, ángulo, altura) que gira a su
  // propia velocidad: las de adentro más rápido. La tarjeta gráfica calcula:
  //  · la cámara (se puede orbitar arrastrando),
  //  · la luz curvada: lo que está detrás del agujero se "dobla" a su alrededor,
  //  · el lado del disco que viene hacia la cámara brilla más.
  // La página solo envía unos pocos números por cuadro.
  const escena = document.querySelector('.auth-scene');
  const lienzo = document.querySelector('.bh3d');
  const orbita = document.querySelector('.orbit');
  if (!escena || !lienzo || !orbita) return;

  // Todo el 3D arranca DESPUÉS del primer pintado: el formulario aparece al instante
  // y el agujero negro tiene tiempo de prepararse antes de su animación de entrada.
  const iniciar = () => {
  const gl = lienzo.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: false });
  if (!gl) { lienzo.remove(); return; } // sin WebGL queda la sombra del agujero, sin disco

  const reducido = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const movil = matchMedia('(max-width: 900px)').matches;

  const VERT = `
    attribute vec4 aA; // radio, ángulo inicial, altura, tipo (0 disco, 1 polvo)
    attribute vec4 aB; // tamaño, brillo, color (0 adentro → 1 afuera), cálido
    uniform mat3 uView;
    uniform float uDist, uFocal, uTime, uC, uRs, uPx, uPass, uRoll;
    varying vec3 vCol;
    varying float vAlpha;

    vec3 colorDe(float t, float calido) {
      vec3 a = vec3(.9, .93, 1.), b = vec3(.55, .67, 1.), z = vec3(.34, .41, .84);
      vec3 c = t < .35 ? mix(a, b, t / .35) : mix(b, z, (t - .35) / .65);
      return mix(c, vec3(1., .72, .53), calido);
    }

    void main() {
      gl_PointSize = 0.;
      gl_Position = vec4(2., 2., 2., 1.);
      vCol = vec3(0.);
      vAlpha = 0.;

      float r = aA.x, tipo = aA.w;
      float ang = aA.y + uTime * (.55 / pow(r, 1.5)) * (tipo > .5 ? .35 : 1.);
      vec3 p = vec3(cos(ang) * r, aA.z, sin(ang) * r);
      vec3 tang = vec3(-sin(ang), 0., cos(ang));
      if (tipo > .5) { // el polvo tiene otra inclinación
        float c = cos(.34), s = sin(.34);
        p = vec3(p.x, p.y * c - p.z * s, p.y * s + p.z * c);
        tang = vec3(tang.x, tang.y * c - tang.z * s, tang.y * s + tang.z * c);
      }

      vec3 v = uView * p;
      v.z += uDist;
      if (v.z < .5) return;
      vec2 s = v.xy * uFocal / v.z;
      float beta = max(length(s), 1e-5);
      float detras = max(v.z - uDist, 0.);
      float tE2 = uC * detras / v.z; // cuánto se curva la luz (más cuanto más atrás)
      float mag = 1.;

      if (uPass < .5) {
        // Imagen principal: lo de atrás se empuja hacia afuera del agujero
        if (tE2 > 0.) {
          float th = .5 * (beta + sqrt(beta * beta + 4. * tE2));
          if (th < uRs) return; // tapado por el agujero
          s *= th / beta;
          float u = beta / sqrt(tE2);
          mag = min((u * u + 2.) / (u * sqrt(u * u + 4.)), 3.);
        }
      } else {
        // Segunda imagen: aparece del lado opuesto, pegada al agujero (el arco de abajo)
        if (tE2 < .0005) return;
        float th = .5 * (beta - sqrt(beta * beta + 4. * tE2));
        if (abs(th) < uRs * 1.03) return;
        s *= th / beta;
        float u = beta / sqrt(tE2);
        mag = min(abs((u * u + 2.) / (u * sqrt(u * u + 4.)) - 1.), 2.) * .55;
      }

      float cr = cos(uRoll), sr = sin(uRoll);
      s = vec2(s.x * cr - s.y * sr, s.x * sr + s.y * cr);

      // Lo que viene hacia la cámara brilla más y se ve más azul
      float hacia = -(uView * tang).z;
      float haz = tipo > .5 ? 1. : pow(1. + .4 * hacia, 1.7);
      vec3 tinte = hacia > 0. ? vec3(.9, .95, 1.15) : vec3(1.1, .95, .85);
      vCol = colorDe(aB.z, aB.w) * mix(vec3(1.), tinte, abs(hacia) * .5 * (1. - tipo));
      vAlpha = aB.y * haz * mag;
      gl_Position = vec4(s, 0., 1.);
      gl_PointSize = max(aB.x * uPx * uDist / v.z, 1.);
    }`;

  const FRAG = `
    precision mediump float;
    varying vec3 vCol;
    varying float vAlpha;
    void main() {
      float d = length(gl_PointCoord - .5) * 2.;
      float a = vAlpha * pow(max(1. - d, 0.), 1.6);
      if (a < .003) discard;
      gl_FragColor = vec4(vCol * a, a);
    }`;

  // Se compila en segundo plano (KHR_parallel_shader_compile) y se revisa cuando esté listo,
  // en vez de quedarse esperando: antes eso congelaba la página ~300 ms al abrir.
  const vs = gl.createShader(gl.VERTEX_SHADER), fs = gl.createShader(gl.FRAGMENT_SHADER);
  gl.shaderSource(vs, VERT); gl.compileShader(vs);
  gl.shaderSource(fs, FRAG); gl.compileShader(fs);
  const prog = gl.createProgram();
  gl.attachShader(prog, vs);
  gl.attachShader(prog, fs);
  gl.linkProgram(prog);
  const paralelo = gl.getExtension('KHR_parallel_shader_compile');

  const continuar = () => {
  if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
    console.warn('Agujero negro 3D no disponible:', gl.getShaderInfoLog(vs) || gl.getShaderInfoLog(fs) || gl.getProgramInfoLog(prog));
    lienzo.remove();
    return;
  }
  gl.useProgram(prog);

  // ----- Partículas -----
  // Aleatorio con semilla: el disco se ve igual cada vez que abres la app.
  const azar = (semilla) => () => {
    semilla |= 0; semilla = (semilla + 0x6d2b79f5) | 0;
    let t = Math.imul(semilla ^ (semilla >>> 15), 1 | semilla);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
  const r = azar(7);
  const gauss = () => Math.sqrt(-2 * Math.log(r() || 1e-9)) * Math.cos(2 * Math.PI * r());
  const huecos = [[0.27, 0.3], [0.5, 0.54], [0.7, 0.715], [0.84, 0.855]];
  const nDisco = movil ? 15000 : 28000, nPolvo = movil ? 2500 : 5000;
  const A = new Float32Array((nDisco + nPolvo) * 4), B = new Float32Array((nDisco + nPolvo) * 4);
  let k = 0;
  const poner = (a0, a1, a2, a3, b0, b1, b2, b3) => {
    const i = k * 4;
    A[i] = a0; A[i + 1] = a1; A[i + 2] = a2; A[i + 3] = a3;
    B[i] = b0; B[i + 1] = b1; B[i + 2] = b2; B[i + 3] = b3;
    k++;
  };
  while (k < nDisco) {
    const t = Math.pow(r(), 1.9);
    if (huecos.some(([a, b]) => t > a && t < b) && r() > 0.12) continue;
    const ang = r() * Math.PI * 2;
    const grumo = 0.55 + 0.45 * Math.pow(Math.sin(ang * 3 + 0.8), 2);
    const rad = 1.5 + t * 3.5;
    const alto = gauss() * (0.012 + 0.05 * Math.pow(1 - t, 2.5));
    const calido = r() < 0.08 ? 0.8 : 0;
    const col = Math.min(1, Math.max(0, t + gauss() * 0.05));
    if (r() < 0.15) {
      // bruma suave (puntos grandes y tenues)
      poner(rad, ang, alto, 0, 5 + r() * 5, (0.05 + r() * 0.06) * (1.2 - t) * grumo, col, 0);
    } else {
      // chispas
      poner(rad, ang, alto, 0, 1.1 + r() * 1.2, (0.5 + r() * 0.5) * (1.15 - t * 0.6) * grumo, col, calido);
    }
  }
  while (k < nDisco + nPolvo) {
    const rad = 5.4 + Math.abs(gauss()) * 0.6;
    poner(rad, r() * Math.PI * 2, gauss() * 0.05, 1, 0.7 + r() * 0.6, 0.25 + r() * 0.45, 0.75, r() < 0.1 ? 0.7 : 0);
  }

  const buffer = (datos, nombre) => {
    const b = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, b);
    gl.bufferData(gl.ARRAY_BUFFER, datos, gl.STATIC_DRAW);
    const loc = gl.getAttribLocation(prog, nombre);
    gl.enableVertexAttribArray(loc);
    gl.vertexAttribPointer(loc, 4, gl.FLOAT, false, 0, 0);
  };
  buffer(A, 'aA');
  buffer(B, 'aB');

  const U = {};
  ['uView', 'uDist', 'uFocal', 'uTime', 'uC', 'uRs', 'uPx', 'uPass', 'uRoll'].forEach((n) => { U[n] = gl.getUniformLocation(prog, n); });
  // Escala: el lienzo mide 2.4× la órbita y la sombra del agujero es 0.36× la órbita → radio 0.15
  gl.uniform1f(U.uDist, 14);
  gl.uniform1f(U.uFocal, 2.0);
  gl.uniform1f(U.uC, 0.23);
  gl.uniform1f(U.uRs, 0.15);
  gl.uniform1f(U.uRoll, -14 * Math.PI / 180);
  gl.enable(gl.BLEND);
  gl.blendFunc(gl.ONE, gl.ONE); // la luz se suma

  const ajustarTamano = () => {
    const css = lienzo.clientWidth;
    if (!css) return;
    let dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    if (css * dpr > 1700) dpr = 1700 / css; // límite para no gastar de más
    lienzo.width = lienzo.height = Math.round(css * dpr);
    gl.viewport(0, 0, lienzo.width, lienzo.height);
    gl.uniform1f(U.uPx, lienzo.width / 900);
  };
  ajustarTamano();
  let espera;
  window.addEventListener('resize', () => { clearTimeout(espera); espera = setTimeout(ajustarTamano, 200); });

  // ----- Cámara e interacción -----
  const BASE_PITCH = -0.3;              // un poco por encima del disco
  let yaw = 0.6, pitch = BASE_PITCH;    // ángulo de la cámara
  let yawVel = 0, pitchVel = 0;
  let mx = 0, my = 0, hx = 0, hy = 0;   // mouse (objetivo / suavizado)
  let tx = 0, ty = 0;                   // última posición aplicada a las tarjetas
  let arrastrando = false, ux = 0, uy = 0, recorrido = 0, soltadoEn = 0;
  let tiempo = 0, impulso = 0, ultimo = performance.now();
  const tarjetas = [...document.querySelectorAll('.chip')];
  const agujero = document.querySelector('.planet');

  const matriz = new Float32Array(9); // se reutiliza cada cuadro
  const vista = () => {
    const cy = Math.cos(yaw + hx * 0.25), sy = Math.sin(yaw + hx * 0.25);
    const p = pitch + hy * 0.12;
    const cp = Math.cos(p), sp = Math.sin(p);
    // Rx(p) · Ry(yaw), en columnas (como lo espera WebGL)
    matriz[0] = cy; matriz[1] = sp * sy; matriz[2] = -cp * sy;
    matriz[3] = 0; matriz[4] = cp; matriz[5] = sp;
    matriz[6] = sy; matriz[7] = -sp * cy; matriz[8] = cp * cy;
    return matriz;
  };

  const dibujar = (ahora) => {
    const dt = Math.min((ahora - ultimo) / 1000, 0.05);
    ultimo = ahora;
    if (!reducido) tiempo += dt * (1 + impulso);
    impulso *= 0.97;

    hx += (mx - hx) * 0.06;
    hy += (my - hy) * 0.06;
    if (!arrastrando) {
      yaw += yawVel;
      yawVel *= 0.95;
      pitch += pitchVel;
      pitchVel *= 0.9;
      // pasado un momento de soltarlo, vuelve suave a su inclinación normal
      if (ahora - soltadoEn > 1500) pitch += (BASE_PITCH - pitch) * 0.02;
    }

    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT);
    gl.uniformMatrix3fv(U.uView, false, vista());
    gl.uniform1f(U.uTime, tiempo);
    gl.uniform1f(U.uPass, 0);
    gl.drawArrays(gl.POINTS, 0, k);
    gl.uniform1f(U.uPass, 1);
    gl.drawArrays(gl.POINTS, 0, k);

    // Tarjetas: solo se tocan si se movieron (evita recalcular estilos en cada cuadro)
    if (Math.abs(hx - tx) > 0.002 || Math.abs(hy - ty) > 0.002) {
      tx = hx; ty = hy;
      tarjetas.forEach((t, i) => { t.style.translate = `${(hx * (14 + i * 5)).toFixed(1)}px ${(hy * (10 + i * 4)).toFixed(1)}px`; });
    }
  };

  // Solo dibuja cuando la escena está en pantalla y la pestaña visible
  let visible = true, enMarcha = false;
  const bucle = (ahora) => {
    if (!visible || document.hidden) { enMarcha = false; return; }
    dibujar(ahora);
    requestAnimationFrame(bucle);
  };
  const arrancar = () => { if (!enMarcha) { enMarcha = true; ultimo = performance.now(); requestAnimationFrame(bucle); } };
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; if (visible) arrancar(); }).observe(escena);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) arrancar(); });
  arrancar();

  // Mouse: la cámara se asoma un poco hacia donde está el cursor
  if (!reducido && matchMedia('(hover: hover) and (pointer: fine)').matches) {
    escena.addEventListener('pointermove', (e) => {
      if (arrastrando) return;
      const rc = escena.getBoundingClientRect();
      mx = ((e.clientX - rc.left) / rc.width) * 2 - 1;
      my = ((e.clientY - rc.top) / rc.height) * 2 - 1;
    });
    escena.addEventListener('pointerleave', () => { mx = 0; my = 0; });
  }

  // Arrastrar: orbitar alrededor del agujero negro
  escena.addEventListener('pointerdown', (e) => {
    if (e.target.closest('.chip')) return;
    arrastrando = true; recorrido = 0; ux = e.clientX; uy = e.clientY;
    yawVel = 0; pitchVel = 0;
    escena.setPointerCapture(e.pointerId);
    escena.classList.add('agarrado');
  });
  escena.addEventListener('pointermove', (e) => {
    if (!arrastrando) return;
    const dx = e.clientX - ux, dy = e.clientY - uy;
    ux = e.clientX; uy = e.clientY;
    recorrido += Math.abs(dx) + Math.abs(dy);
    yawVel = dx * 0.006;
    pitchVel = -dy * 0.005;
    yaw += yawVel;
    pitch = Math.max(-1.35, Math.min(1.35, pitch + pitchVel));
  });
  const soltar = (e) => {
    if (!arrastrando) return;
    arrastrando = false;
    soltadoEn = performance.now();
    escena.classList.remove('agarrado');
    if (recorrido < 6) {
      // fue un clic: solo cuenta si fue sobre el agujero negro
      const rc = orbita.getBoundingClientRect();
      if (Math.hypot(e.clientX - (rc.left + rc.width / 2), e.clientY - (rc.top + rc.height / 2)) < rc.width * 0.45) clic();
    }
  };
  escena.addEventListener('pointerup', soltar);
  escena.addEventListener('pointercancel', soltar);

  const efecto = (clase) => {
    const el = document.createElement('span');
    el.className = clase;
    orbita.appendChild(el);
    el.addEventListener('animationend', () => el.remove());
  };

  // Un clic: onda de luz. Tres clics rápidos: se traga las tarjetas y luego vuelven.
  let clics = [], tragando = false;
  const clic = () => {
    const ahora = performance.now();
    clics = clics.filter((t) => ahora - t < 1200).concat(ahora);
    efecto('onda');
    impulso += 4;
    if (clics.length >= 3) { clics = []; tragar(); }
  };

  const tragar = () => {
    if (tragando) return;
    tragando = true;
    impulso = 40;
    yawVel = 0.05;
    efecto('destello');
    agujero.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.14)' }, { transform: 'scale(1)' }],
      { duration: 1000, easing: 'cubic-bezier(.3, .7, .3, 1)' });

    const rc = orbita.getBoundingClientRect();
    const cx = rc.left + rc.width / 2, cy = rc.top + rc.height / 2;
    const idas = tarjetas.map((t, i) => {
      const b = t.getBoundingClientRect();
      const dx = cx - (b.left + b.width / 2), dy = cy - (b.top + b.height / 2);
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
  };

  // Esperar a que la tarjeta gráfica termine de compilar sin congelar la página
  const esperar = () => {
    if (paralelo && !gl.getProgramParameter(prog, paralelo.COMPLETION_STATUS_KHR)) { requestAnimationFrame(esperar); return; }
    continuar();
  };
  esperar();
  };

  requestAnimationFrame(() => setTimeout(iniciar, 0));
})();
