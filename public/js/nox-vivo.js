// Nox en la app: una cabeza quieta en la esquina de abajo. No se mueve; de vez en cuando cambia la
// mirada o dice algo (y "habla" con los ojos). Si le tocan la cabeza, recomienda algo del módulo donde está
// (los textos están en nox-consejos.js); al entrar a un módulo lo hace solo. Nunca bloquea la app.
// Se puede esconder desde el menú de la cuenta (se recuerda en este dispositivo).
(() => {
  const N = window.NoxCore;
  const plantilla = document.getElementById('nox-plantilla');
  if (!N || !plantilla) return;
  const OCULTO = 'mr-nox-oculto';
  const { azar } = N;

  const caja = document.createElement('div');
  caja.className = 'nox-vivo escondido';
  caja.append(plantilla.content.cloneNode(true));
  document.body.append(caja);
  const svg = caja.querySelector('.nox');

  // En el perfil del gym ya está Nox en grande: aquí no sale
  const enOtraParte = () => !!document.getElementById('nox-intro') || !!document.getElementById('nox-mini');
  let oculto = (() => { try { return localStorage.getItem(OCULTO) === '1'; } catch { return false; } })();
  let reloj = null;
  let globo = null;
  const pos = { x: 0, y: 0, t: 72 };

  let piso = { alto: 0 };
  addEventListener('mr-piso', (e) => {
    piso = e.detail;
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) caja.style.transition = 'opacity .45s ease, transform .45s cubic-bezier(.2, .8, .2, 1)';
    colocar();
  });

  // Esquina de abajo a la derecha, por encima de la barra de navegación del móvil
  function colocar() {
    const movil = innerWidth < 720;
    const t = movil ? 58 : 78;
    const abajo = document.querySelector('.abajo');
    const visible = abajo && getComputedStyle(abajo).display !== 'none';
    pos.t = t;
    pos.x = innerWidth - t - 14;
    pos.y = innerHeight - t - (visible ? abajo.offsetHeight : 0) - 14;
    if (piso.alto && piso.der > pos.x) pos.y = Math.min(pos.y, innerHeight - piso.alto - t - 10); // el descanso del gym
    caja.style.setProperty('--nox-t', `${t}px`);
    caja.style.transform = `translate(${pos.x}px, ${pos.y}px)`;
    if (globo) ubicar(globo);
  }

  // ---------- Lo que dice ----------
  // Generales: valen en cualquier momento y en cualquier pantalla
  const FRASES = [
    // Él mismo
    'Te estoy viendo.', 'Sigo aquí. Siempre sigo aquí.', 'No me toques los cables.', 'Bzzt… perdón, interferencia.',
    'Estoy en todas partes. Bueno, en esta esquina.', 'Soy pura electricidad y mala actitud.', 'No duermo. Me recargo.',
    'Hoy tengo el voltaje alto.', 'Un día de estos me enchufo a tu cafetera.', 'Mi pelo no es estilo, es estática.',
    'No tengo boca, pero tengo opiniones.', 'Mis ojos lo dicen todo.', 'Silencio… estoy procesando.',
    'Si parpadeo, no cuenta como dormir.', 'Me aburro… ¿hacemos algo?', 'Podría estar en cualquier app. Elegí esta.',
    'No me mires así, que me sobrecaliento.', 'A veces veo chispas. Son mías.', 'Cuidado: alto voltaje de motivación.',
    // Constancia y hábitos
    'La constancia le gana a la motivación.', 'Un paso a la vez. Yo cuento.', 'Hoy se puede un poquito más.',
    'No tiene que ser perfecto. Tiene que ser hoy.', 'Lo difícil es empezar. Después es inercia.', 'Pequeño pero diario le gana a grande pero nunca.',
    'Tu yo de mañana te va a agradecer lo de hoy.', 'Nadie lo ve, pero cuenta igual.', 'Disciplina es hacerlo sin ganas.',
    'Un mal día no borra una buena semana.', 'No compitas con nadie. Compite con el de ayer.', 'Avanzar lento sigue siendo avanzar.',
    'La racha no se rompe sola. Se rompe cuando la sueltas.', 'Termina una cosa antes de empezar tres.', 'Hazlo feo, pero hazlo.',
    'Descansar también es parte del plan.', 'Si fallaste ayer, hoy es el mejor día para volver.', 'Las excusas no levantan pesas.',
    'Lo que repites, te construye.', 'Cinco minutos cuentan. Empieza por ahí.', 'Ganas no siempre hay. Hábitos sí.',
    // Cuidarse
    '¿Ya tomaste agua hoy?', 'Agua. Ahora. Te espero.', 'Endereza la espalda. Sí, tú.', 'Suelta los hombros, que no estás cargando el mundo.',
    'Respira hondo. Una vez. Listo, sigue.', '¿Cuánto llevas mirando la pantalla? Parpadea.', 'Levántate y estírate un minuto.',
    '¿Comiste algo de verdad hoy o solo café?', 'Dormir bien también es entrenar.', 'Una caminata corta arregla más de lo que crees.',
    'Tu cuerpo es el único que tienes. Trátalo bien.', 'Si algo te duele, no es debilidad avisar.',
    // La app
    'Si lo anotas, no se te olvida.', 'Yo vigilo tus recordatorios. Tú descansa la cabeza.', '¿Hoy toca entrenar?',
    'Tu cabeza es para pensar, no para acordarse de todo.', 'Anota esa idea antes de que se escape.', 'Una lista corta se termina. Una larga se abandona.',
  ];
  // Según la hora
  const POR_HORA = {
    madrugada: ['¿Qué haces con los ojos abiertos a esta hora?', 'Hasta los circuitos descansan. Ve a dormir.', 'La madrugada es para dormir, no para scrollear.', 'Mañana te vas a arrepentir de esta trasnochada.'],
    manana: ['Buenos días. Empieza por lo más difícil.', 'Agua antes que café. Confía.', 'La mañana define el resto del día.', '¿Ya planeaste el día o vamos improvisando?', 'Arriba. El día no se va a hacer solo.'],
    tarde: ['Mitad del día. ¿Cómo vamos?', 'Bajón de la tarde detectado. Muévete un poco.', 'Todavía queda día para cumplir lo de hoy.', 'Almuerzo hecho, ahora a terminar pendientes.'],
    noche: ['Buen momento para revisar qué quedó pendiente.', 'Cierra el día: ¿qué hiciste bien hoy?', 'Deja lista la lista de mañana.', 'Pantalla menos brillante, sueño más profundo.', 'Ya casi. Un pendiente más y a descansar.'],
  };
  // Según la sección de la app (las recomendaciones van aparte, en nox-consejos.js)
  const POR_SECCION = {
    recordatorios: ['¿Ese pendiente lleva días ahí? Hoy es el día.', 'Ordena por lo urgente, no por lo fácil.', 'Si toma menos de dos minutos, hazlo ya.', 'Marcar algo como hecho se siente bien, ¿no?', 'Divide lo grande en pasos pequeños.'],
    gym: ['Calienta antes de cargar. No me hagas repetirlo.', 'La técnica primero, el peso después.', 'Una serie más. La última. Bueno, otra.', 'Anota lo que levantas, así sé cuándo subir.', 'Hoy no se negocia el entreno.', 'El músculo crece descansando. Respeta el descanso.'],
    inicio: ['Este es tu centro de mando. Yo soy la seguridad.', '¿Por dónde empezamos hoy?', 'Un vistazo rápido y a lo importante.'],
  };
  const ENOJADO = [
    '¡Ey! Ya, ya.', 'Me vas a fundir un circuito.', 'Suficiente.', 'Otro toque y me desconecto.', 'No soy un botón.',
    '¿Te parece gracioso? A mí no.', 'Estoy a un toque de soltar una descarga.', 'Respeta el voltaje.', 'Ok, ya entendí. Te aburres.',
  ];
  const unaDe = (lista) => lista[Math.floor(Math.random() * lista.length)];
  function momento() {
    const h = MRZona.ahora().getHours();
    return h < 5 ? 'madrugada' : h < 12 ? 'manana' : h < 19 ? 'tarde' : 'noche';
  }
  function seccion() {
    const p = location.pathname.replace(/\/+$/, '');
    if (p.startsWith('/app/recordatorios')) return 'recordatorios';
    if (p.startsWith('/app/gym')) return 'gym';
    if (p === '/app' || p === '') return 'inicio';
    return null;
  }
  // Una frase al azar (a veces de la hora o de la sección) que no haya dicho hace poco
  const recientes = [];
  const otraFrase = () => {
    const r = Math.random();
    const s = seccion();
    let lista = r < .2 ? POR_HORA[momento()] : r < .38 && s ? POR_SECCION[s] : FRASES;
    lista = lista.filter((x) => !recientes.includes(x));
    if (!lista.length) lista = FRASES.filter((x) => !recientes.includes(x));
    const f = unaDe(lista);
    recientes.push(f);
    if (recientes.length > 12) recientes.shift();
    return f;
  };
  let tecleo = 0;
  let salida = 0;
  // Lo va escribiendo letra por letra (como en la presentación del gym) y habla mientras escribe.
  // `ms` = cuánto se queda el globo después de terminar de escribir. `consejo` le pone título y botones.
  const conCursor = matchMedia('(hover: hover)').matches; // al tocar con el dedo, :hover se queda pegado
  function ubicar(g) {
    const ancho = g.offsetWidth;
    g.style.left = `${Math.min(Math.max(8, pos.x + pos.t / 2 - ancho / 2), innerWidth - ancho - 8)}px`;
    g.style.top = `${Math.max(8, pos.y - g.offsetHeight - 8)}px`;
  }
  function callar() {
    clearInterval(tecleo);
    clearTimeout(salida);
    N.hablando(svg, false);
    const g = globo;
    globo = null;
    if (!g) return;
    g.classList.add('sale');
    setTimeout(() => g.remove(), 220);
  }
  function decir(texto, ms = 2600, consejo = null) {
    callar();
    const g = document.createElement('div');
    g.className = 'nox-dice escribiendo';
    const t = document.createElement('span');
    g.append(t);
    if (consejo) vestir(g, t, consejo, texto);
    // Se mide con el texto completo y se fija el tamaño, así el globo no crece ni se mueve mientras escribe
    t.textContent = texto;
    document.body.append(g);
    const [ancho, alto, altoTexto] = [g.offsetWidth, g.offsetHeight, t.offsetHeight];
    g.style.width = `${ancho}px`;
    g.style.minHeight = `${alto}px`;
    if (consejo) t.style.minHeight = `${altoTexto}px`;
    ubicar(g);
    globo = g;

    const terminar = () => {
      clearInterval(tecleo);
      t.textContent = texto;
      g.classList.remove('escribiendo');
      N.hablando(svg, false);
      irse();
    };
    // Mientras lo lee (el cursor encima o un botón enfocado) no se va
    const leyendo = () => consejo && ((conCursor && g.matches(':hover')) || g.contains(document.activeElement));
    const irse = () => { salida = setTimeout(() => (leyendo() ? irse() : callar()), leyendo() ? 1500 : ms); };
    if (consejo) t.addEventListener('click', () => { if (g.classList.contains('escribiendo')) terminar(); });
    if (N.quieto) return terminar();
    let i = 0;
    t.textContent = '';
    N.hablando(svg, true);
    tecleo = setInterval(() => {
      i += 1;
      t.textContent = texto.slice(0, i);
      if (i >= texto.length) terminar();
    }, consejo ? 18 : 34);
  }

  // ---------- Recomendaciones del módulo donde está ----------
  const C = window.NoxConsejos;
  const MEMORIA = 'mr-nox-consejos'; // { dichos: { clave: cuándo }, entrada: { modulo: cuándo } }
  const HORA = 36e5;
  const memoria = () => { try { return { dichos: {}, entrada: {}, ...JSON.parse(localStorage.getItem(MEMORIA) || '{}') }; } catch { return { dichos: {}, entrada: {} }; } };
  function recordar(cambio) {
    const m = memoria();
    cambio(m);
    // Solo lo del último mes, para que no crezca
    m.dichos = Object.fromEntries(Object.entries(m.dichos).filter(([, t]) => Date.now() - t < 30 * 24 * HORA));
    try { localStorage.setItem(MEMORIA, JSON.stringify(m)); } catch {}
  }
  function modulo() {
    const p = location.pathname.replace(/\/+$/, '');
    if (p === '/app') return 'inicio';
    if (p === '/app/gym/en-vivo') return 'entreno';
    const m = p.match(/^\/app\/(\w+)/)?.[1];
    return C?.NOMBRES[m] ? m : null;
  }
  const seVe = (s) => [...document.querySelectorAll(s)].find((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden'; });
  /** La siguiente recomendación: primero lo que sale de sus datos y no ha oído hoy; luego, los consejos comunes del tema. */
  async function siguiente(m, soloSuyo = false) {
    const W = await Promise.resolve(window.MROff?.mundo()).catch(() => null);
    const { dichos } = memoria();
    const hace = (c) => Date.now() - (dichos[c.clave] ?? 0);
    const suyos = C.casos(m, W, { guardadas: window.MROff?.canciones.n });
    const nuevo = suyos.find((c) => hace(c) > 8 * HORA);
    if (nuevo || soloSuyo) return nuevo ?? null;
    // Todos los comunes antes de repetir alguno: al azar entre los que lleva más tiempo sin decir
    const l = C.comunes(m).sort((a, b) => hace(b) - hace(a));
    const sinDecir = l.filter((c) => !dichos[c.clave]);
    return unaDe(sinDecir.length ? sinDecir : l.slice(0, Math.ceil(l.length / 3))) ?? suyos[0] ?? null;
  }
  let pidiendo = 0;
  async function aconsejar({ alEntrar = false, soloSuyo = false } = {}) {
    const m = modulo();
    if (!C || !m) return false;
    const yo = ++pidiendo;
    const c = await siguiente(m, soloSuyo);
    if (yo !== pidiendo || m !== modulo()) return true; // tocó otra vez o cambió de pantalla mientras tanto
    if (!c || oculto) return false;
    recordar((x) => { x.dichos[c.clave] = Date.now(); if (alEntrar) x.entrada[m] = Date.now(); });
    N.expresion(svg, c.cara, 4000);
    const ms = Math.max(5000, c.texto.length * 55);
    if (m === 'entreno') decir(c.texto, 3500); else decir(c.texto, ms, c);
    return true;
  }
  /** El globo de una recomendación: de qué es, el texto y sus botones. */
  function vestir(g, t, c, texto) {
    g.classList.add('nox-consejo');
    const crear = (tag, clase, dentro) => { const e = document.createElement(tag); e.className = clase; if (dentro) e.textContent = dentro; return e; };
    const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
    const cab = crear('div', 'nox-consejo-cab');
    const x = crear('button', 'nox-consejo-x');
    x.type = 'button';
    x.setAttribute('aria-label', 'Cerrar');
    x.innerHTML = icono('cerrar');
    x.addEventListener('click', callar);
    cab.append(crear('small', '', `${c.comun ? 'Consejo' : 'Para ti'} · ${C.NOMBRES[c.modulo]}`), x);
    const pie = crear('div', 'nox-consejo-pie');
    const b = c.boton;
    // Si lo que señala no está en esta pantalla (una de adentro del módulo), va sin botón
    if (b && (b.ir || seVe(b.toca ?? b.muestra))) {
      const hacer = crear('button', 'nox-consejo-hacer', b.texto);
      hacer.type = 'button';
      hacer.addEventListener('click', () => { callar(); llevar(b); });
      pie.append(hacer);
    }
    const otro = crear('button', 'nox-consejo-otro', 'Otro consejo');
    otro.type = 'button';
    otro.addEventListener('click', () => { aconsejar(); programar(); });
    pie.append(otro);
    t.setAttribute('aria-hidden', 'true');
    const lector = crear('p', 'guia-lector', texto);
    lector.setAttribute('role', 'status');
    g.prepend(cab);
    g.append(lector, pie);
  }
  function llevar({ ir, toca, muestra }) {
    if (ir) return window.MRNav ? MRNav.ir(ir) : location.assign(ir);
    const e = seVe(toca ?? muestra);
    if (!e) return;
    if (toca) { if (e.matches('input, textarea')) e.focus(); else e.click(); return; }
    e.scrollIntoView({ block: 'center', behavior: N.quieto ? 'instant' : 'smooth' });
    // Con animate() no se vuelve a repetir la animación de entrada que ya tenga esa parte
    const luz = { boxShadow: '0 0 0 3px rgba(201, 207, 255, .6), 0 0 34px rgba(201, 207, 255, .22)' };
    e.animate([{}, { ...luz, offset: .25 }, { ...luz, offset: .7 }, {}], { duration: 2600, easing: 'ease' });
  }
  // Al entrar a un módulo dice una (máximo una cada 3 horas por módulo). Si está el tutorial o algo abierto, espera
  let llegada = null;
  function alLlegar(ms = 4500) {
    clearTimeout(llegada);
    const m = modulo();
    if (!C || !m || m === 'entreno' || Date.now() - (memoria().entrada[m] ?? 0) < 3 * HORA) return;
    llegada = setTimeout(async () => {
      if (oculto) return;
      if (document.hidden || ocupado()) return alLlegar(5000);
      if (await aconsejar({ alEntrar: true })) programar();
    }, ms);
  }

  // ---------- De vez en cuando (peso = qué tan seguido) ----------
  const EVENTOS = [
    { peso: 4, hacer: () => N.expresion(svg, 'pensativo', 3000) },
    { peso: 3, hacer: () => N.expresion(svg, 'travieso', 1800) },
    { peso: 2, hacer: () => N.expresion(svg, 'feliz', 1600) },
    { peso: 1, hacer: () => N.expresion(svg, 'sorprendido', 1200) },
    {
      peso: 2, hablar: true,
      // Casi siempre algo del módulo; de vez en cuando, una de las suyas
      hacer: async () => { if (Math.random() < .7 && await aconsejar()) return; N.expresion(svg, 'normal'); decir(otraFrase()); },
    },
  ];
  const escribiendo = () => document.activeElement?.matches('input, textarea, select, [contenteditable]');
  const ocupado = () => escribiendo() || !!document.querySelector('.con-guia, dialog[open], [popover]:popover-open, .alarma');

  function evento() {
    if (oculto || document.hidden) return programar();
    const opciones = EVENTOS.filter((e) => !e.hablar || !(ocupado() || globo)); // ni encima de lo que ya está diciendo
    let r = Math.random() * opciones.reduce((s, e) => s + e.peso, 0);
    (opciones.find((e) => (r -= e.peso) <= 0) ?? opciones[0]).hacer();
    programar();
  }
  function programar(primera = false) {
    clearTimeout(reloj);
    if (oculto) return;
    reloj = setTimeout(evento, primera ? azar(7000, 14000) : azar(14000, 40000));
  }

  // ---------- Cuando le tocan la cabeza ----------
  let toques = [];
  svg.querySelector('.nox-cabeza').addEventListener('click', async () => {
    const ahora = Date.now();
    toques = toques.filter((t) => ahora - t < 3000).concat(ahora);
    if (toques.length >= 4) {
      toques = [];
      pidiendo++;
      N.expresion(svg, 'enfadado', 2200);
      decir(unaDe(ENOJADO), 1800);
    } else if (!await aconsejar()) {
      N.expresion(svg, unaDe(['sorprendido', 'travieso', 'feliz']), 1800);
      decir(otraFrase());
    }
    programar();
  });

  // ---------- Mostrar / esconder (menú de la cuenta) ----------
  const botones = document.querySelectorAll('[data-nox-alternar]');
  function pintarBotones() {
    botones.forEach((b) => { b.querySelector('span').textContent = oculto ? 'Mostrar a Nox' : 'Esconder a Nox'; });
  }
  function mostrar(primera) {
    if (enOtraParte()) return;
    colocar();
    caja.classList.remove('escondido');
    if (!primera) decir('Volví.', 1600);
    programar(true);
    alLlegar();
  }
  botones.forEach((b) => b.addEventListener('click', () => {
    oculto = !oculto;
    try { localStorage.setItem(OCULTO, oculto ? '1' : '0'); } catch {}
    pintarBotones();
    b.closest('[popover]')?.hidePopover?.();
    if (oculto) {
      clearTimeout(reloj);
      clearTimeout(llegada);
      callar();
      caja.classList.add('escondido');
    } else {
      mostrar(false);
    }
  }));
  pintarBotones();

  addEventListener('resize', colocar, { passive: true });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) programar(); });

  // Cambió de pantalla sin recargar: aparece o se esconde según dónde esté
  addEventListener('mr-navego', () => {
    
    clearTimeout(llegada);
    callar(); // lo que decía era de la otra pantalla
    if (enOtraParte()) { clearTimeout(reloj); caja.classList.add('escondido'); } else if (!oculto && caja.classList.contains('escondido')) mostrar(true); else if (!oculto) alLlegar();
  });

  if (!oculto) mostrar(true);
})();
