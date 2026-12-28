// Nox en la app: una cabeza quieta en la esquina de abajo. No se mueve; de vez en cuando cambia la
// mirada o dice algo (y "habla" con los ojos). Reacciona si le tocan la cabeza. Nunca bloquea la app.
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
  // Según la sección de la app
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
  let globo = null;
  let tecleo = 0;
  let salida = 0;
  // Lo va escribiendo letra por letra (como en la presentación del gym) y habla mientras escribe.
  // `ms` = cuánto se queda el globo después de terminar de escribir.
  function decir(texto, ms = 2600) {
    clearInterval(tecleo);
    clearTimeout(salida);
    globo?.remove();
    const g = document.createElement('div');
    g.className = 'nox-dice escribiendo';
    const t = document.createElement('span');
    g.append(t);
    // Se mide con el texto completo y se fija el tamaño, así el globo no crece ni se mueve mientras escribe
    t.textContent = texto;
    document.body.append(g);
    const ancho = g.offsetWidth, alto = g.offsetHeight;
    g.style.width = `${ancho}px`;
    g.style.minHeight = `${alto}px`;
    g.style.left = `${Math.min(Math.max(8, pos.x + pos.t / 2 - ancho / 2), innerWidth - ancho - 8)}px`;
    g.style.top = `${pos.y - alto - 8}px`;
    globo = g;

    const terminar = () => {
      clearInterval(tecleo);
      t.textContent = texto;
      g.classList.remove('escribiendo');
      N.hablando(svg, false);
      salida = setTimeout(() => { g.classList.add('sale'); setTimeout(() => g.remove(), 220); }, ms);
    };
    if (N.quieto) return terminar();
    let i = 0;
    t.textContent = '';
    N.hablando(svg, true);
    tecleo = setInterval(() => {
      i += 1;
      t.textContent = texto.slice(0, i);
      if (i >= texto.length) terminar();
    }, 34);
  }

  // ---------- De vez en cuando (peso = qué tan seguido) ----------
  const EVENTOS = [
    { peso: 4, hacer: () => N.expresion(svg, 'pensativo', 3000) },
    { peso: 3, hacer: () => N.expresion(svg, 'travieso', 1800) },
    { peso: 2, hacer: () => N.expresion(svg, 'feliz', 1600) },
    { peso: 1, hacer: () => N.expresion(svg, 'sorprendido', 1200) },
    { peso: 2, hablar: true, hacer: () => { N.expresion(svg, 'normal'); decir(otraFrase()); } },
  ];
  const escribiendo = () => document.activeElement?.matches('input, textarea, select, [contenteditable]');

  function evento() {
    if (oculto || document.hidden) return programar();
    const opciones = EVENTOS.filter((e) => !escribiendo() || !e.hablar);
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
  svg.querySelector('.nox-cabeza').addEventListener('click', () => {
    const ahora = Date.now();
    toques = toques.filter((t) => ahora - t < 3000).concat(ahora);
    if (toques.length >= 4) {
      toques = [];
      N.expresion(svg, 'enfadado', 2200);
      decir(unaDe(ENOJADO), 1800);
    } else {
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
  }
  botones.forEach((b) => b.addEventListener('click', () => {
    oculto = !oculto;
    try { localStorage.setItem(OCULTO, oculto ? '1' : '0'); } catch {}
    pintarBotones();
    b.closest('[popover]')?.hidePopover?.();
    if (oculto) {
      clearTimeout(reloj);
      clearInterval(tecleo);
      clearTimeout(salida);
      N.hablando(svg, false);
      globo?.remove();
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
    if (enOtraParte()) { clearTimeout(reloj); globo?.remove(); caja.classList.add('escondido'); } else if (!oculto && caja.classList.contains('escondido')) mostrar(true);
  });

  if (!oculto) mostrar(true);
})();
