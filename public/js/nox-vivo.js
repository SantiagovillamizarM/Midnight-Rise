// Nox vivo: anda por la app. Se queda en un rincón y, de vez en cuando y sin aviso, hace algo:
// mira, sonríe, se electrifica, se teletransporta, se asoma por un borde, se invierte…
// Reacciona si lo tocan. Nunca bloquea la app: solo su figura recibe clics.
// Se puede esconder desde el menú de la cuenta (se recuerda en este dispositivo).
(() => {
  const N = window.NoxCore;
  const plantilla = document.getElementById('nox-plantilla');
  if (!N || !plantilla) return;
  const OCULTO = 'mr-nox-oculto';
  const { azar, espera } = N;

  const caja = document.createElement('div');
  caja.className = 'nox-vivo escondido';
  caja.append(plantilla.content.cloneNode(true));
  document.body.append(caja);
  const svg = caja.querySelector('.nox');

  // En el perfil del gym ya está Nox en grande: aquí no sale
  const enOtraParte = () => !!document.getElementById('nox-intro') || !!document.getElementById('nox-mini');
  let oculto = (() => { try { return localStorage.getItem(OCULTO) === '1'; } catch { return false; } })();
  let ocupado = false;
  let reloj = null;
  let sitio = 'abajo-d';
  const pos = { x: 0, y: 0 };

  // ---------- Dónde puede estar ----------
  function medidas() {
    const movil = innerWidth < 720;
    const t = movil ? 78 : 108;
    const abajo = document.querySelector('.abajo');
    const arriba = document.querySelector('.arriba');
    const lado = document.querySelector('.lado');
    const visible = (el) => el && getComputedStyle(el).display !== 'none';
    return {
      t,
      izq: (visible(lado) ? lado.getBoundingClientRect().right : 0) + 12,
      der: innerWidth - t - 12,
      sup: (visible(arriba) ? arriba.getBoundingClientRect().bottom : 0) + 12,
      inf: innerHeight - t - (visible(abajo) ? abajo.offsetHeight : 0) - 12,
    };
  }

  const SITIOS = {
    'abajo-d': (m) => ({ x: m.der, y: m.inf }),
    'abajo-i': (m) => ({ x: m.izq, y: m.inf }),
    'medio-d': (m) => ({ x: m.der, y: (m.sup + m.inf) / 2 }),
    'medio-i': (m) => ({ x: m.izq, y: (m.sup + m.inf) / 2 }),
    'arriba-d': (m) => ({ x: m.der, y: m.sup }),
  };

  function colocar(nombre = sitio, x, y) {
    const m = medidas();
    caja.style.setProperty('--nox-t', `${m.t}px`);
    if (x === undefined) ({ x, y } = SITIOS[nombre](m));
    sitio = nombre;
    pos.x = x; pos.y = y;
    caja.style.transform = `translate(${x}px, ${y}px)`;
  }

  // ---------- Lo que dice ----------
  const FRASES = [
    'Te estoy viendo.', '¿Ya tomaste agua hoy?', 'La constancia le gana a la motivación.', 'Bzzt… perdón, interferencia.',
    'No me toques los cables.', '¿Hoy toca entrenar?', 'Estoy en todas partes.', 'Un paso a la vez. Yo cuento.',
    'Me aburro… ¿hacemos algo?', 'Tranquilo, yo vigilo tus recordatorios.', 'Si lo anotas, no se te olvida.', 'Hoy se puede un poquito más.',
  ];
  const ENOJADO = ['¡Ey! Ya, ya.', 'Me vas a fundir un circuito.', 'Ok. Me voy.'];
  let globo = null;
  function decir(texto, ms = 3200) {
    globo?.remove();
    const g = document.createElement('div');
    g.className = 'nox-dice';
    g.textContent = texto;
    document.body.append(g);
    const m = medidas();
    const ancho = g.offsetWidth;
    const izquierda = Math.min(Math.max(8, pos.x + m.t / 2 - ancho / 2), innerWidth - ancho - 8);
    const arriba = pos.y - g.offsetHeight - 8 > 8 ? pos.y - g.offsetHeight - 8 : pos.y + m.t + 8;
    g.style.left = `${izquierda}px`;
    g.style.top = `${arriba}px`;
    globo = g;
    N.clase(svg, 'hablando', Math.min(ms, 1400));
    setTimeout(() => { g.classList.add('sale'); setTimeout(() => g.remove(), 220); }, ms);
  }
  const unaDe = (lista) => lista[Math.floor(Math.random() * lista.length)];

  // ---------- Moverse ----------
  async function irA(nombre) {
    await N.teletransportar(svg, () => colocar(nombre));
  }
  const otroSitio = () => unaDe(Object.keys(SITIOS).filter((s) => s !== sitio));

  async function asomarse() {
    const m = medidas();
    const derecha = Math.random() < .5;
    const y = azar(m.sup, m.inf);
    await N.teletransportar(svg, () => {
      colocar(sitio, derecha ? innerWidth - m.t * .42 : -m.t * .58, y);
      svg.style.transform = `rotate(${derecha ? -28 : 28}deg)`;
    });
    N.expresion(svg, 'curioso', 2200);
    await espera(2400);
    await irA(sitio.startsWith('abajo') ? sitio : 'abajo-d');
    svg.style.transform = '';
  }

  // ---------- Eventos al azar (peso = qué tan seguido) ----------
  const EVENTOS = [
    { peso: 6, sutil: true, hacer: () => N.girar(svg, Math.random() < .5 ? 'i' : 'd', 1100) },
    { peso: 5, sutil: true, hacer: async () => { await N.mirar(svg, 1600); N.expresion(svg, 'feliz', 900); } },
    { peso: 4, sutil: true, hacer: () => N.expresion(svg, 'travieso', 1700) },
    { peso: 3, sutil: true, hacer: () => N.expresion(svg, 'pensativo', 3200) },
    { peso: 3, sutil: true, hacer: () => N.expresion(svg, 'curioso', 2000) },
    { peso: 3, hacer: () => N.descarga(svg) },
    { peso: 4, hacer: () => irA(otroSitio()) },
    { peso: 3, hacer: () => { N.expresion(svg, 'travieso', 900); return N.brusco(svg); } },
    { peso: 2, hacer: () => { N.expresion(svg, 'energizado', 900); return N.estirar(svg); } },
    { peso: 2, hacer: asomarse },
    { peso: 1.5, hacer: () => { N.expresion(svg, 'sorprendido', 1500); return N.invertir(svg); } },
    { peso: 1.5, hacer: () => { N.expresion(svg, 'glitch', 700); N.interferencia(); return espera(700); } },
    { peso: 2, hacer: () => { N.expresion(svg, 'energizado', 700); N.chispazo(svg); return N.zap(svg); } },
    { peso: 2, hacer: () => { N.expresion(svg, 'feliz', 1500); decir(unaDe(FRASES)); return espera(1500); } },
    { peso: .8, hacer: () => { N.expresion(svg, 'enfadado', 1200); return espera(1200); } },
  ];

  const escribiendo = () => document.activeElement?.matches('input, textarea, select, [contenteditable]');

  async function evento() {
    if (ocupado || oculto || document.hidden) return programar();
    const opciones = EVENTOS.filter((e) => !N.quieto || e.sutil).filter((e) => !escribiendo() || e.sutil);
    let r = Math.random() * opciones.reduce((s, e) => s + e.peso, 0);
    const elegido = opciones.find((e) => (r -= e.peso) <= 0) ?? opciones[0];
    ocupado = true;
    try { await elegido.hacer(); } finally { ocupado = false; }
    programar();
  }

  function programar(primera = false) {
    clearTimeout(reloj);
    if (oculto) return;
    reloj = setTimeout(evento, primera ? azar(7000, 14000) : azar(14000, 46000));
  }

  // ---------- Cuando lo tocan ----------
  let toques = [];
  svg.querySelector('.nox-cabeza').addEventListener('click', async () => {
    if (ocupado) return;
    const ahora = Date.now();
    toques = toques.filter((t) => ahora - t < 3000).concat(ahora);
    ocupado = true;
    try {
      if (toques.length >= 4) {
        toques = [];
        N.expresion(svg, 'enfadado');
        decir(unaDe(ENOJADO), 1600);
        await N.brusco(svg);
        await irA(otroSitio());
      } else {
        const reacciones = [
          async () => { N.descarga(svg); decir(unaDe(FRASES)); await espera(900); },
          async () => { N.expresion(svg, 'travieso', 1500); await N.brusco(svg); },
          async () => { N.expresion(svg, 'sorprendido'); await espera(300); await irA(otroSitio()); },
          async () => { N.expresion(svg, 'glitch', 900); N.interferencia(); await espera(900); },
          async () => { N.expresion(svg, 'curioso', 2600); decir(unaDe(FRASES)); await espera(1200); },
          async () => { N.expresion(svg, 'feliz', 1400); await N.estirar(svg); },
        ];
        await unaDe(reacciones)();
      }
    } finally { ocupado = false; }
    programar();
  });

  // En el PC, si el mouse se le acerca mucho, a veces se escapa
  let ultimaHuida = 0;
  addEventListener('pointermove', (e) => {
    if (e.pointerType !== 'mouse' || ocupado || oculto || N.quieto) return;
    const t = medidas().t;
    const dx = e.clientX - (pos.x + t / 2), dy = e.clientY - (pos.y + t / 2);
    if (dx * dx + dy * dy > (t * .9) ** 2 || Date.now() - ultimaHuida < 9000) return;
    ultimaHuida = Date.now();
    if (Math.random() < .3) {
      ocupado = true;
      N.expresion(svg, 'travieso');
      irA(otroSitio()).finally(() => { ocupado = false; });
    } else {
      N.girar(svg, dx < 0 ? 'i' : 'd', 900);
    }
  }, { passive: true });

  // ---------- Mostrar / esconder (menú de la cuenta) ----------
  const botones = document.querySelectorAll('[data-nox-alternar]');
  function pintarBotones() {
    botones.forEach((b) => { b.querySelector('span').textContent = oculto ? 'Mostrar a Nox' : 'Esconder a Nox'; });
  }
  async function mostrar(primera) {
    if (enOtraParte()) return;
    colocar(sitio);
    caja.classList.remove('escondido');
    await N.clase(svg, 'reaparece', 700);
    if (!primera) decir('Volví.', 1600);
    programar(true);
  }
  botones.forEach((b) => b.addEventListener('click', async () => {
    oculto = !oculto;
    try { localStorage.setItem(OCULTO, oculto ? '1' : '0'); } catch {}
    pintarBotones();
    b.closest('[popover]')?.hidePopover?.();
    if (oculto) {
      clearTimeout(reloj);
      decir('Ok, me escondo. Pero sigo aquí.', 1800);
      await espera(900);
      N.fragmentos(svg);
      caja.classList.add('escondido');
    } else {
      mostrar(false);
    }
  }));
  pintarBotones();

  addEventListener('resize', () => colocar(sitio.startsWith('abajo') || sitio.startsWith('medio') || sitio === 'arriba-d' ? sitio : 'abajo-d'), { passive: true });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) programar(); });

  if (!oculto) mostrar(true);
})();
