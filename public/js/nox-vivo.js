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

  // Esquina de abajo a la derecha, por encima de la barra de navegación del móvil
  function colocar() {
    const movil = innerWidth < 720;
    const t = movil ? 58 : 78;
    const abajo = document.querySelector('.abajo');
    const visible = abajo && getComputedStyle(abajo).display !== 'none';
    pos.t = t;
    pos.x = innerWidth - t - 14;
    pos.y = innerHeight - t - (visible ? abajo.offsetHeight : 0) - 14;
    caja.style.setProperty('--nox-t', `${t}px`);
    caja.style.transform = `translate(${pos.x}px, ${pos.y}px)`;
  }

  // ---------- Lo que dice ----------
  const FRASES = [
    'Te estoy viendo.', '¿Ya tomaste agua hoy?', 'La constancia le gana a la motivación.', '¿Hoy toca entrenar?',
    'Un paso a la vez. Yo cuento.', 'Tranquilo, yo vigilo tus recordatorios.', 'Si lo anotas, no se te olvida.', 'Hoy se puede un poquito más.',
  ];
  const ENOJADO = ['¡Ey! Ya, ya.', 'Me vas a fundir un circuito.', 'Suficiente.'];
  const unaDe = (lista) => lista[Math.floor(Math.random() * lista.length)];
  // Una frase al azar que no sea la misma que acaba de decir
  let ultima = '';
  const otraFrase = () => {
    const f = unaDe(FRASES.filter((x) => x !== ultima));
    ultima = f;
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

  if (!oculto) mostrar(true);
})();
