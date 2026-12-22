// Calculadora de discos: qué discos poner a cada lado de la barra para un peso.
// Lo que hay en el gym (barra y discos) se guarda en el celular.
window.MRDiscos = (() => {
  const dlg = document.getElementById('discos');
  if (!dlg) return null;
  const $ = (id) => document.getElementById(id);
  const total = $('dsc-total');
  const kg = (n) => String(+n.toFixed(2)).replace('.', ',');
  const numero = (v) => { const n = parseFloat(String(v).replace(',', '.')); return Number.isFinite(n) ? n : null; };
  const escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const TODOS = [25, 20, 15, 10, 5, 2.5, 1.25, 0.5];
  const BARRAS = [[20, 'Olímpica 20'], [15, '15'], [10, '10'], [0, 'Sin barra']];
  // Colores de competencia (25 rojo, 20 azul, 15 amarillo, 10 verde…); alto y grosor según el peso
  const ESTILO = {
    25: ['#e5484d', 100, 20], 20: ['#3e63dd', 100, 18], 15: ['#f5c46b', 90, 16], 10: ['#46a758', 80, 14],
    5: ['#eceef5', 62, 11], 2.5: ['#e5484d', 50, 9], 1.25: ['#a0a4b8', 42, 8], 0.5: ['#a0a4b8', 34, 6],
  };

  const CLAVE = 'mr-discos';
  let conf = (() => { try { return JSON.parse(localStorage.getItem(CLAVE)) || {}; } catch { return {}; } })();
  conf = { barra: conf.barra ?? 20, discos: Array.isArray(conf.discos) ? conf.discos : [25, 20, 15, 10, 5, 2.5, 1.25] };
  const guardarConf = () => localStorage.setItem(CLAVE, JSON.stringify(conf));

  /**
   * Discos por lado para `lado` kg con los disponibles (sin límite de pares): la forma
   * exacta con menos discos. Si no hay exacta, null. Todo en cuartos de kilo.
   */
  function porLado(lado, discos) {
    const u = Math.round(lado * 4);
    if (u < 0 || Math.abs(lado * 4 - u) > 1e-6) return null; // p. ej. 31,125 por lado: no sale con discos
    const pesos = discos.map((d) => Math.round(d * 4)).sort((a, b) => b - a);
    const mejor = new Array(u + 1).fill(Infinity);
    const de = new Array(u + 1).fill(0);
    mejor[0] = 0;
    for (let c = 1; c <= u; c++) {
      for (const p of pesos) {
        if (p <= c && mejor[c - p] + 1 < mejor[c]) { mejor[c] = mejor[c - p] + 1; de[c] = p; }
      }
    }
    if (mejor[u] === Infinity) return null;
    const r = [];
    for (let c = u; c > 0; c -= de[c]) r.push(de[c] / 4);
    return r.sort((a, b) => b - a);
  }

  /** Pesos totales posibles más cercanos (uno por debajo y uno por encima). */
  function cercanos(objetivo) {
    const paso = 0.25;
    let abajo = null;
    let arriba = null;
    for (let t = objetivo - paso; t >= conf.barra && abajo === null; t -= paso) if (porLado((t - conf.barra) / 2, conf.discos)) abajo = +t.toFixed(2);
    for (let t = objetivo + paso; t <= objetivo + 30 && arriba === null; t += paso) if (porLado((t - conf.barra) / 2, conf.discos)) arriba = +t.toFixed(2);
    return [abajo, arriba].filter((x) => x !== null);
  }

  let alUsar = null;   // (uid, peso) para poner el peso en una serie del entreno
  let serieUid = null; // serie elegida

  function dibujar(discos) {
    const platos = discos.map((d) => {
      const [color, alto, ancho] = ESTILO[d] ?? ['#a0a4b8', 40, 8];
      return `<i class="dsc-plato" style="--c:${color};--h:${alto}%;--w:${ancho}px" title="${kg(d)} kg"><b>${kg(d)}</b></i>`;
    }).join('');
    $('dsc-dibujo').innerHTML = `<span class="dsc-manga"></span><span class="dsc-tope"></span>${platos}<span class="dsc-punta"></span>`;
  }

  function calcular() {
    const t = numero(total.value);
    const res = $('dsc-resultado');
    const cerca = $('dsc-cerca');
    cerca.hidden = true;
    if (t === null) { dibujar([]); res.textContent = 'Escribe el peso total que quieres levantar.'; return; }
    if (t < conf.barra) { dibujar([]); res.textContent = `Es menos que la barra sola (${kg(conf.barra)} kg).`; return; }
    if (t === conf.barra) { dibujar([]); res.innerHTML = '<strong>Solo la barra.</strong>'; return; }

    const lado = porLado((t - conf.barra) / 2, conf.discos);
    if (lado) {
      dibujar(lado);
      res.innerHTML = `<strong>Por lado: ${lado.map(kg).join(' + ')}</strong><small>${conf.barra ? `Barra ${kg(conf.barra)} + ` : ''}2 × ${kg((t - conf.barra) / 2)} = ${kg(t)} kg</small>`;
      return;
    }

    dibujar([]);
    res.innerHTML = `<strong>Con tus discos no sale ${kg(t)} kg exacto.</strong><small>Lo más cercano:</small>`;
    cerca.innerHTML = cercanos(t).map((p) => `<button type="button" data-cerca="${p}">${kg(p)} kg <small>(${p > t ? '+' : '−'}${kg(Math.abs(p - t))})</small></button>`).join('');
    cerca.hidden = false;
  }

  function pintarAjustes() {
    $('dsc-barras').innerHTML = BARRAS.map(([b, nombre]) =>
      `<button type="button" role="radio" aria-checked="${conf.barra === b}" data-barra="${b}">${nombre}${b ? ' kg' : ''}</button>`).join('');
    $('dsc-lista').innerHTML = TODOS.map((d) =>
      `<button type="button" aria-pressed="${conf.discos.includes(d)}" data-disco="${d}" style="--c:${ESTILO[d][0]}">${kg(d)}</button>`).join('');
    $('dsc-sub').textContent = `Barra de ${kg(conf.barra)} kg · discos: ${conf.discos.length ? [...conf.discos].sort((a, b) => b - a).map(kg).join(', ') : 'ninguno'}`;
  }

  dlg.addEventListener('click', (ev) => {
    if (ev.target === dlg || ev.target.closest('[data-dsc-cerrar]')) return dlg.close();
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.barra !== undefined) {
      conf.barra = +b.dataset.barra;
      guardarConf(); pintarAjustes(); calcular();
    } else if (b.dataset.disco !== undefined) {
      const d = +b.dataset.disco;
      conf.discos = conf.discos.includes(d) ? conf.discos.filter((x) => x !== d) : [...conf.discos, d];
      guardarConf(); pintarAjustes(); calcular();
    } else if (b.dataset.cerca !== undefined) {
      total.value = kg(+b.dataset.cerca);
      if (alUsar && serieUid) {
        alUsar(serieUid, +b.dataset.cerca);
        $('dsc-series').querySelector(`[data-serie="${CSS.escape(serieUid)}"] b`).textContent = kg(+b.dataset.cerca);
      }
      calcular();
    } else if (b.dataset.serie !== undefined) {
      serieUid = b.dataset.serie;
      $('dsc-series').querySelectorAll('[data-serie]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
      total.value = b.dataset.peso ? kg(+b.dataset.peso) : '';
      calcular();
    }
  });
  total.addEventListener('input', calcular);

  return {
    porLado,
    /**
     * Abre la calculadora. Opcional: titulo, peso, y series [{uid, etiqueta, peso}] del entreno
     * con alUsar(uid, peso) para poner en la serie el peso posible más cercano.
     */
    abrir({ titulo = null, peso = null, series = [], alUsar: usar = null } = {}) {
      alUsar = usar;
      serieUid = null;
      $('dsc-titulo').textContent = titulo || 'Calculadora de discos';
      const lista = $('dsc-series');
      lista.innerHTML = series.map((s) =>
        `<button type="button" data-serie="${escapar(s.uid)}" data-peso="${s.peso ?? ''}" aria-pressed="false"><small>${escapar(s.etiqueta)}</small><b>${s.peso ? kg(s.peso) : '—'}</b></button>`).join('');
      lista.hidden = !series.length;
      pintarAjustes();
      const primera = lista.querySelector('[data-serie]:not([data-peso=""])');
      if (primera) primera.click();
      else { total.value = peso ? kg(peso) : ''; calcular(); }
      dlg.showModal();
      if (matchMedia('(pointer: fine)').matches) total.focus();
    },
  };
})();
