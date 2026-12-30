// Dinero: cuentas, gastos e ingresos por categoría (con presupuestos), gráficas del mes,
// pagos fijos, metas de ahorro, deudas y la lista de movimientos.
(() => {
  const DATOS = JSON.parse(document.getElementById('datos-dn').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const dos = (n) => String(n).padStart(2, '0');
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const normal = (s) => String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  let D = null;
  let mes = null;
  let filtro = '';
  let filtroCat = null;
  let verArchivadas = false;

  // ---------- Formatos ----------
  const sinDec = () => DATOS.sinDecimales.includes(D?.moneda || 'COP');
  const simbolo = () => DATOS.simbolos[D?.moneda] ?? '$';
  let fmt = null;
  function plata(n, signo = false) {
    if (!fmt || fmt.moneda !== D.moneda) {
      fmt = new Intl.NumberFormat('es-CO', { maximumFractionDigits: sinDec() ? 0 : 2, minimumFractionDigits: 0 });
      fmt.moneda = D.moneda;
    }
    const num = fmt.format(Math.abs(n));
    const t = D.moneda === 'EUR' ? `${num} €` : `${simbolo()} ${num}`; // igual que Dinero::formato
    return `${n < 0 ? '−' : signo && n > 0 ? '+' : ''}${t}`;
  }
  function corta(n) {
    const a = Math.abs(n);
    const s = n < 0 ? '−' : '';
    if (a >= 1e6) return `${s}${(a / 1e6).toLocaleString('es-CO', { maximumFractionDigits: 1 })} M`;
    if (a >= 1e3 && sinDec()) return `${s}${Math.round(a / 1e3)} mil`;
    return `${s}${Math.round(a).toLocaleString('es-CO')}`;
  }
  const deTexto = (v) => { const [a, m, d] = v.split('-').map(Number); return new Date(a, m - 1, d || 1); };
  const aTexto = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const sumarMes = (m, n) => { const d = deTexto(`${m}-01`); d.setMonth(d.getMonth() + n); return `${d.getFullYear()}-${dos(d.getMonth() + 1)}`; };
  const nombreMes = (m, corto = false) => {
    const d = deTexto(`${m}-01`);
    const t = d.toLocaleDateString('es-CO', { month: corto ? 'short' : 'long', ...(!corto && d.getFullYear() !== deTexto(D.hoy).getFullYear() ? { year: 'numeric' } : {}) }).replace('.', '');
    return t.charAt(0).toUpperCase() + t.slice(1);
  };
  function fechaRel(f) {
    if (f === D.hoy) return 'Hoy';
    const d = deTexto(f);
    const h = deTexto(D.hoy);
    const dias = Math.round((d - h) / 864e5);
    if (dias === -1) return 'Ayer';
    if (dias === 1) return 'Mañana';
    const t = d.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'short', ...(d.getFullYear() !== h.getFullYear() ? { year: 'numeric' } : {}) }).replace('.', '');
    return t.charAt(0).toUpperCase() + t.slice(1);
  }

  // Campo de monto: miles con punto mientras se escribe; coma para decimales
  function formatearMonto(el) {
    const neg = el.hasAttribute('data-negativo') && el.value.trim().startsWith('-');
    let v = el.value.replace(/[^\d,]/g, '');
    let [ent, dec] = v.split(',');
    ent = (ent || '').replace(/^0+(?=\d)/, '');
    const conMiles = ent.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const decimales = !sinDec() && v.includes(',') ? `,${(dec || '').slice(0, 2)}` : '';
    el.value = (neg ? '-' : '') + conMiles + decimales;
  }
  const leerMonto = (el) => {
    const v = String(el.value).trim();
    if (!v || v === '-') return null;
    const n = parseFloat(v.replace(/\./g, '').replace(',', '.'));
    return Number.isFinite(n) ? n : null;
  };
  const ponerMonto = (el, n) => { el.value = n == null || n === '' ? '' : String(Math.round(n * 100) / 100).replace('.', ','); formatearMonto(el); };
  document.addEventListener('input', (e) => { if (e.target.matches('[data-monto]')) formatearMonto(e.target); });

  // ---------- Servidor ----------
  async function api(metodo, url, cuerpo) {
    const r = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: cuerpo ? JSON.stringify(cuerpo) : undefined,
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error('api'), { mensaje: Object.values(j.errors ?? {})[0]?.[0] ?? j.message ?? 'Algo salió mal. Intenta de nuevo.', estado: r.status });
    return j;
  }

  // ---------- Animaciones suaves ----------
  function suave(el, cambiar) {
    if (!el) return cambiar();
    const antes = el.getBoundingClientRect().height;
    el.getAnimations().forEach((a) => { if (a.id === 'alto') a.cancel(); });
    cambiar();
    const despues = el.getBoundingClientRect().height;
    if (quieto.matches || Math.abs(antes - despues) < 2) return;
    el.style.overflow = 'hidden';
    const a = el.animate([{ height: `${antes}px` }, { height: `${despues}px` }], { duration: 340, easing: 'cubic-bezier(.2,.8,.2,1)' });
    a.id = 'alto';
    a.onfinish = a.oncancel = () => { el.style.overflow = ''; };
  }
  const reanimar = (el, clase) => { if (!el) return; el.classList.remove(clase); void el.offsetWidth; el.classList.add(clase); };
  const poner = (el, si) => (window.MRDespliegue ? MRDespliegue.poner(el, si) : (el.hidden = !si));
  function contar(el, hasta, f = plata) {
    const desde = el.dataset.valor !== undefined ? +el.dataset.valor : 0;
    el.dataset.valor = hasta;
    if (quieto.matches || desde === hasta) { el.textContent = f(hasta); return; }
    const ini = performance.now();
    const paso = (t) => {
      const p = Math.min(1, (t - ini) / 700);
      const e = 1 - (1 - p) ** 3;
      el.textContent = f(desde + (hasta - desde) * e);
      if (p < 1) requestAnimationFrame(paso);
    };
    requestAnimationFrame(paso);
  }
  function avisar(texto, tipo = '') {
    document.querySelector('.dn-toast')?.remove();
    const t = document.createElement('div');
    t.className = `dn-toast ${tipo}`;
    t.setAttribute('role', 'status');
    t.innerHTML = `${icono(tipo === 'alerta' ? 'alerta' : tipo === 'fiesta' ? 'trofeo' : 'chulo')}<span>${escapar(texto)}</span>`;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 300); }, tipo ? 3600 : 2200);
  }

  // ---------- Cargar ----------
  async function cargar(nuevo = mes) {
    const cambia = D && nuevo !== mes;
    if (!D) document.querySelector('.dn').classList.add('cargando');
    try {
      D = await api('GET', `/api/dinero${nuevo ? `?mes=${nuevo}` : ''}`);
      mes = D.mes.mes;
      $$('[data-simbolo]').forEach((s) => { s.textContent = simbolo(); s.parentElement.style.setProperty('--sim', simbolo().length); });
      pintar(cambia);
    } catch {
      if (!D) $('#dn-movs').innerHTML = '<p class="dn-vacio">No se pudo cargar. Revisa tu conexión.</p>';
    }
  }

  const cuenta = (id) => D.cuentas.find((c) => c.id === id);
  const categoria = (id) => D.categorias.find((c) => c.id === id);
  const activas = () => D.cuentas.filter((c) => !c.archivada);

  function pintar(cambia = false) {
    document.querySelector('.dn').classList.remove('cargando');
    const t = $('#dn-titulo');
    if (t.textContent !== nombreMes(mes)) { t.textContent = nombreMes(mes); reanimar(t, 'cambia'); }
    $('[data-mes="1"]').disabled = mes >= D.hoy.slice(0, 7);
    if (cambia) reanimar(document.querySelector('.dn'), 'cambia-mes');
    pintarCifras();
    pintarCuentas();
    pintarAhorro();
    pintarDona();
    pintarDiario();
    suave($('#dn-fijos').closest('.dn-bloque'), pintarFijos);
    suave($('#dn-metas').closest('.dn-bloque'), pintarMetas);
    suave($('.dn-deudas-caja'), pintarDeudas);
    pintarMeses();
    suave($('.dn-movs-caja'), pintarMovs);
  }

  // ---------- Cifras ----------
  function pintarCifras() {
    const m = D.mes;
    const saldo = activas().reduce((s, c) => s + c.saldo, 0);
    const balance = m.ingresos - m.gastos;
    const caja = $('#dn-cifras');
    if (!caja.children.length) {
      caja.innerHTML = [
        ['saldo', 'billetera', 'Saldo total'], ['ingresos', 'sumar', 'Ingresos'], ['gastos', 'menos', 'Gastos'], ['balance', 'grafica', 'Balance del mes'],
      ].map(([k, ico, n], i) => `<div class="dn-cifra ${k}" style="--n:${i}"><span class="dn-cifra-eti">${icono(ico)} ${n}</span><strong data-num></strong><small data-sub></small></div>`).join('');
    }
    const [cS, cI, cG, cB] = caja.children;
    contar(cS.querySelector('[data-num]'), saldo);
    cS.classList.toggle('negativo', saldo < 0);
    cS.querySelector('[data-sub]').textContent = `${activas().length} ${activas().length === 1 ? 'cuenta' : 'cuentas'}`;
    contar(cI.querySelector('[data-num]'), m.ingresos);
    cI.querySelector('[data-sub]').textContent = m.ingresos_por_categoria[0] ? `Más de: ${categoria(m.ingresos_por_categoria[0].categoria)?.nombre ?? 'Sin categoría'}` : 'Nada este mes';
    contar(cG.querySelector('[data-num]'), m.gastos);
    cG.querySelector('[data-sub]').textContent = m.proyeccion ? `A este ritmo: ${plata(m.proyeccion)}` : m.gastos ? `${m.movimientos.filter((x) => x.tipo === 'gasto').length} gastos` : 'Nada este mes';
    contar(cB.querySelector('[data-num]'), balance, (v) => plata(v, true));
    cB.classList.toggle('negativo', balance < 0);
    cB.classList.toggle('positivo', balance > 0);
    cB.querySelector('[data-sub]').textContent = m.ingresos > 0 ? (balance >= 0 ? `Te queda el ${Math.round((balance / m.ingresos) * 100)} % de lo que entró` : 'Gastaste más de lo que entró') : m.ahorrado ? `Ahorraste ${plata(m.ahorrado)}` : '';
    const partes = [];
    if (m.gastos) partes.push(`Gastaste ${plata(m.gastos)}`);
    if (m.ingresos) partes.push(`entraron ${plata(m.ingresos)}`);
    if (m.ahorrado > 0) partes.push(`ahorraste ${plata(m.ahorrado)}`);
    const prox = D.fijos.filter((f) => f.tipo === 'gasto' && f.fecha >= D.hoy && Math.round((deTexto(f.fecha) - deTexto(D.hoy)) / 864e5) <= 7);
    if (prox.length && mes === D.hoy.slice(0, 7)) partes.push(`${prox.length} ${prox.length === 1 ? 'pago' : 'pagos'} esta semana`);
    const txt = partes.join(' · ');
    $('#dn-resumen').textContent = txt ? txt.charAt(0).toUpperCase() + txt.slice(1) : 'Anota tus gastos e ingresos para ver en qué se va tu plata.';
  }

  // ---------- Cuentas ----------
  function pintarCuentas() {
    const lista = D.cuentas.filter((c) => verArchivadas || !c.archivada);
    const arch = D.cuentas.filter((c) => c.archivada).length;
    const html = lista.map((c, i) => `<button type="button" class="dn-cuenta ${c.archivada ? 'archivada' : ''} ${c.saldo < 0 ? 'negativo' : ''}" data-cuenta="${c.id}" style="--c:${c.color};--n:${i}">
        <span class="dn-cuenta-icono">${icono(DATOS.tiposCuenta[c.tipo]?.icono || 'billetera')}</span>
        <span class="dn-cuenta-nombre">${escapar(c.nombre)}</span>
        <strong>${plata(c.saldo)}</strong>
        <small>${escapar(DATOS.tiposCuenta[c.tipo]?.nombre || '')}${c.archivada ? ' · archivada' : ''}</small>
      </button>`).join('')
      + (arch ? `<button type="button" class="dn-cuenta dn-cuenta-mas" data-ver-archivadas>${icono(verArchivadas ? 'arriba' : 'abajo')}<span>${verArchivadas ? 'Esconder archivadas' : `Archivadas (${arch})`}</span></button>` : '');
    const caja = $('#dn-cuentas');
    if (caja.dataset.html !== html) { caja.innerHTML = html; caja.dataset.html = html; }
  }
  $('#dn-cuentas').addEventListener('click', (e) => {
    if (e.target.closest('[data-ver-archivadas]')) { verArchivadas = !verArchivadas; return pintarCuentas(); }
    const b = e.target.closest('[data-cuenta]');
    if (b) abrirCuenta(cuenta(+b.dataset.cuenta));
  });

  // ---------- Dona ----------
  function pintarDona() {
    const m = D.mes;
    const total = m.gastos;
    contar($('#dn-dona-total'), total);
    const svg = $('#dn-dona');
    const R = 48;
    const C = 2 * Math.PI * R;
    const partes = m.por_categoria.map((p) => ({ ...p, c: categoria(p.categoria) }));
    // Las categorías con presupuesto aparecen aunque no tengan gastos
    D.categorias.filter((c) => c.tipo === 'gasto' && c.presupuesto && !partes.some((p) => p.categoria === c.id)).forEach((c) => partes.push({ categoria: c.id, total: 0, c }));
    let acum = 0;
    const segs = partes.filter((p) => p.total > 0).map((p) => {
      const largo = (p.total / total) * C;
      const s = `<circle cx="60" cy="60" r="${R}" class="dn-seg-dona" data-cat="${p.categoria ?? ''}" style="--c:${p.c?.color || '#a0a4b8'};--largo:${Math.max(0, largo - (partes.length > 1 ? 1.2 : 0))};--ini:${-acum}"/>`;
      acum += largo;
      return s;
    }).join('');
    svg.innerHTML = `<circle cx="60" cy="60" r="${R}" class="dn-dona-pista"/>${segs}`;
    requestAnimationFrame(() => requestAnimationFrame(() => svg.querySelectorAll('.dn-seg-dona').forEach((s) => s.classList.add('dibujado'))));

    const ul = $('#dn-leyenda');
    if (!partes.length) {
      ul.innerHTML = `<li class="dn-vacio">Cuando anotes gastos verás aquí en qué se va tu plata.</li>`;
      return;
    }
    ul.innerHTML = partes.map((p, i) => {
      const pres = p.c?.presupuesto;
      const pct = pres ? Math.min(100, (p.total / pres) * 100) : 0;
      const estado = pres ? (p.total > pres ? 'pasado' : p.total >= pres * 0.8 ? 'cerca' : '') : '';
      return `<li style="--c:${p.c?.color || '#a0a4b8'};--n:${i}">
        <button type="button" class="dn-ley ${estado} ${filtroCat === p.categoria ? 'activa' : ''}" data-filtrar-cat="${p.categoria ?? 'sin'}">
          <span class="dn-ley-icono">${icono(p.c?.icono || 'moneda')}</span>
          <span class="dn-ley-txt"><b>${escapar(p.c?.nombre ?? 'Sin categoría')}</b>
            ${pres ? `<span class="dn-ley-barra"><i style="--p:${pct}%"></i></span><small>${plata(p.total)} de ${plata(pres)}${estado === 'pasado' ? ` · te pasaste ${plata(p.total - pres)}` : ` · quedan ${plata(pres - p.total)}`}</small>` : `<small>${total ? Math.round((p.total / total) * 100) : 0} %</small>`}
          </span>
          <span class="dn-ley-monto">${plata(p.total)}</span>
        </button>
      </li>`;
    }).join('');
  }
  $('#dn-leyenda').addEventListener('click', (e) => {
    const b = e.target.closest('[data-filtrar-cat]');
    if (!b) return;
    const v = b.dataset.filtrarCat === 'sin' ? null : +b.dataset.filtrarCat;
    filtroCat = filtroCat === v ? null : v;
    filtro = filtroCat !== null ? 'gasto' : filtro;
    pintarDona();
    suave($('.dn-movs-caja'), pintarMovs);
    if (filtroCat !== null) $('.dn-movs-caja').scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'start' });
  });

  // ---------- Día a día ----------
  function pintarDiario() {
    const m = D.mes;
    const dias = m.dias;
    const n = dias.length;
    const actual = mes === D.hoy.slice(0, 7);
    const hasta = actual ? +D.hoy.slice(8, 10) : mes < D.hoy.slice(0, 7) ? n : 0;
    let acum = 0;
    const acumulado = dias.map((v) => (acum += v));
    const tope = Math.max(acum, m.proyeccion || 0, 1) * 1.1;
    const W = Math.max(240, Math.round($('#dn-diario').clientWidth)); const H = 160; const pl = 4; const pr = 4; const pt = 10; const pb = 22;
    const x = (i) => pl + (i / (n - 1)) * (W - pl - pr);
    const y = (v) => H - pb - (v / tope) * (H - pt - pb);
    const maxDia = Math.max(...dias, 1);
    const bw = Math.max(3, Math.min(10, ((W - pl - pr) / n) * 0.55));
    const barras = dias.map((v, i) => (v ? `<rect class="dn-dia" x="${x(i) - bw / 2}" y="${H - pb - (v / maxDia) * 38}" width="${bw}" height="${(v / maxDia) * 38}" rx="2" style="--i:${i}"><title>${i + 1}: ${plata(v)}</title></rect>` : '')).join('');
    const puntos = acumulado.slice(0, hasta).map((v, i) => `${x(i).toFixed(1)},${y(v).toFixed(1)}`).join(' ');
    const ultimo = hasta ? acumulado[hasta - 1] : 0;
    const proy = actual && m.proyeccion && hasta < n ? `<line class="dn-proy" x1="${x(hasta - 1)}" y1="${y(ultimo)}" x2="${x(n - 1)}" y2="${y(m.proyeccion)}"/><circle class="dn-proy-punto" cx="${x(n - 1)}" cy="${y(m.proyeccion)}" r="3"/>` : '';
    const eje = [1, 10, 20, n].map((d) => `<text class="dn-eje" x="${x(d - 1)}" y="${H - 6}" text-anchor="${d === 1 ? 'start' : d === n ? 'end' : 'middle'}">${d}</text>`).join('');
    $('#dn-diario').innerHTML = `<svg viewBox="0 0 ${W} ${H}" aria-hidden="true">
      ${barras}
      ${puntos ? `<polyline class="dn-linea" pathLength="1" points="${puntos}"/><circle class="dn-punto" cx="${x(hasta - 1)}" cy="${y(ultimo)}" r="3.5"/>` : ''}
      ${proy}${eje}
    </svg>`;
    const conGasto = dias.slice(0, hasta || n).filter(Boolean).length;
    const masCaro = dias.reduce((b, v, i) => (v > dias[b] ? i : b), 0);
    const prom = hasta ? acum / hasta : 0;
    $('#dn-diario-datos').innerHTML = !acum ? '<p class="dn-vacio">Sin gastos este mes.</p>' : `
      <div><small>Promedio diario</small><b>${plata(prom)}</b></div>
      ${actual && m.proyeccion ? `<div class="${m.ingresos && m.proyeccion > m.ingresos ? 'mal' : ''}"><small>Fin de mes (a este ritmo)</small><b>${plata(m.proyeccion)}</b></div>` : `<div><small>Días con gastos</small><b>${conGasto}</b></div>`}
      <div><small>Día más caro</small><b>${masCaro + 1} · ${plata(dias[masCaro])}</b></div>`;
  }

  let anchoDiario = 0;
  new ResizeObserver(() => {
    const w = Math.round($('#dn-diario').clientWidth);
    if (D && Math.abs(w - anchoDiario) > 8) { const primera = !anchoDiario; anchoDiario = w; if (!primera) pintarDiario(); }
  }).observe($('#dn-diario'));

  // ---------- Pagos fijos ----------
  function pintarFijos() {
    const ul = $('#dn-fijos');
    if (!D.fijos.length) {
      ul.innerHTML = `<li class="dn-vacio">Agrega el arriendo, los servicios o tus suscripciones: te avisamos antes y salen en el calendario.</li>`;
      return;
    }
    ul.innerHTML = D.fijos.map((f, i) => {
      const c = categoria(f.categoria);
      const dias = Math.round((deTexto(f.fecha) - deTexto(D.hoy)) / 864e5);
      const cuando = dias < 0 ? `Vencido hace ${-dias} ${dias === -1 ? 'día' : 'días'}` : dias === 0 ? 'Hoy' : dias === 1 ? 'Mañana' : dias <= 7 ? `En ${dias} días` : deTexto(f.fecha).toLocaleDateString('es-CO', { day: 'numeric', month: 'short' }).replace('.', '');
      const pronto = dias <= 7;
      return `<li class="dn-fijo ${dias < 0 ? 'vencido' : pronto ? 'proximo' : ''} ${f.tipo}" style="--c:${c?.color || '#f5c46b'};--n:${i}">
        <button type="button" class="dn-fijo-cuerpo" data-editar-fijo="${f.id}">
          <span class="dn-item-icono">${icono(c?.icono || 'repetir')}</span>
          <span class="dn-item-txt"><strong>${escapar(f.nombre)}</strong><small>${cuando}${f.frecuencia === 'anual' ? ' · cada año' : ''}${f.auto ? ' · automático' : f.aviso !== null ? ` · ${icono('campana')}` : ''}</small></span>
          <span class="dn-item-monto">${plata(f.tipo === 'ingreso' ? f.monto : -f.monto)}</span>
        </button>
        ${pronto && !f.auto ? `<button type="button" class="dn-pagar" data-pagar="${f.id}">${icono('chulo')}${f.tipo === 'ingreso' ? 'Recibido' : 'Pagado'}</button>` : ''}
      </li>`;
    }).join('');
  }
  $('#dn-fijos').addEventListener('click', async (e) => {
    const p = e.target.closest('[data-pagar]');
    if (p) {
      p.disabled = true;
      try {
        const r = await api('POST', `/api/dinero/fijos/${p.dataset.pagar}/pagar`, {});
        reanimar(p.closest('.dn-fijo'), 'listo');
        await cargar();
        avisar(`${r.fijo.nombre} anotado · próximo: ${deTexto(r.fijo.fecha).toLocaleDateString('es-CO', { day: 'numeric', month: 'short' })}`);
        if (r.alerta) setTimeout(() => alertaPresupuesto(r.alerta), 2400);
      } catch (er) { avisar(er.mensaje, 'alerta'); p.disabled = false; }
      return;
    }
    const b = e.target.closest('[data-editar-fijo]');
    if (b) abrirFijo(D.fijos.find((f) => f.id === +b.dataset.editarFijo));
  });

  // ---------- Metas ----------
  function pintarMetas() {
    const caja = $('#dn-metas');
    if (!D.metas.length) {
      caja.innerHTML = `<p class="dn-vacio">Crea una alcancía para un viaje, una moto o tu fondo de emergencia y ve cómo se llena.</p>`;
      return;
    }
    caja.innerHTML = D.metas.map((g, i) => {
      const p = Math.min(100, (g.lleva / g.meta) * 100);
      const fecha = g.fecha ? deTexto(g.fecha).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }).replace('.', '') : null;
      return `<button type="button" class="dn-meta ${g.lista ? 'lista' : ''}" data-meta="${g.id}" style="--c:${g.color};--n:${i};--p:0%;--meta-p:${p}%">
        <span class="dn-meta-fila"><strong>${escapar(g.nombre)}</strong><span class="dn-meta-pct">${g.lista ? `${icono('trofeo')} ¡Lograda!` : `${Math.floor(p)} %`}</span></span>
        <span class="dn-meta-barra"><i></i></span>
        <span class="dn-meta-num"><b>${plata(g.lleva)}</b> de ${plata(g.meta)}</span>
        ${!g.lista ? `<small>${g.por_mes ? `Ahorra ${plata(g.por_mes)} al mes para lograrlo el ${fecha}` : fecha ? `Para el ${fecha}` : `Faltan ${plata(g.falta)}`}</small>` : ''}
      </button>`;
    }).join('');
    requestAnimationFrame(() => requestAnimationFrame(() => caja.querySelectorAll('.dn-meta').forEach((m) => m.style.setProperty('--p', m.style.getPropertyValue('--meta-p')))));
  }
  $('#dn-metas').addEventListener('click', (e) => {
    const b = e.target.closest('[data-meta]');
    if (b) abrirAporte('meta', D.metas.find((g) => g.id === +b.dataset.meta));
  });

  // ---------- Deudas ----------
  function pintarDeudas() {
    const caja = $('#dn-deudas');
    if (!D.deudas.length) {
      caja.innerHTML = `<p class="dn-vacio">Anota lo que debes o lo que te deben y ve bajando el saldo con cada abono.</p>`;
      return;
    }
    const col = (tipo, titulo) => {
      const lista = D.deudas.filter((d) => d.tipo === tipo);
      const pend = lista.reduce((s, d) => s + d.pendiente, 0);
      return `<div class="dn-deudas-col ${tipo}">
        <header><span>${titulo}</span><b>${plata(pend)}</b></header>
        ${lista.length ? `<ul>${lista.map((d, i) => {
          const p = Math.min(100, (d.abonado / d.monto) * 100);
          const vencida = !d.cerrada && d.fecha && d.fecha < D.hoy;
          return `<li style="--n:${i}"><button type="button" class="dn-deuda ${d.cerrada ? 'cerrada' : ''} ${vencida ? 'vencida' : ''}" data-deuda="${d.id}">
            <span class="dn-deuda-fila"><strong>${escapar(d.persona)}</strong><span>${d.cerrada ? `${icono('chulo')} Saldada` : plata(d.pendiente)}</span></span>
            <span class="dn-deuda-barra"><i style="--p:${p}%"></i></span>
            <small>${plata(d.abonado)} abonado de ${plata(d.monto)}${d.fecha && !d.cerrada ? ` · ${vencida ? 'venció' : 'vence'} ${deTexto(d.fecha).toLocaleDateString('es-CO', { day: 'numeric', month: 'short' }).replace('.', '')}` : ''}${d.nota ? ` · ${escapar(d.nota)}` : ''}</small>
          </button></li>`;
        }).join('')}</ul>` : `<p class="dn-vacio">Nada por aquí.</p>`}
      </div>`;
    };
    caja.innerHTML = col('debo', 'Yo debo') + col('medeben', 'Me deben');
  }
  $('#dn-deudas').addEventListener('click', (e) => {
    const b = e.target.closest('[data-deuda]');
    if (b) abrirAporte('deuda', D.deudas.find((d) => d.id === +b.dataset.deuda));
  });

  // ---------- Últimos meses ----------
  function pintarMeses() {
    const caja = $('#dn-meses');
    const max = Math.max(...D.meses.flatMap((m) => [m.ingresos, m.gastos]), 1);
    if (caja.children.length !== D.meses.length || caja.dataset.desde !== D.meses[0].mes) {
      caja.innerHTML = D.meses.map((m, i) => `<button type="button" class="dn-mes-col" data-ir-mes="${m.mes}" style="--i:${i}">
        <span class="dn-mes-barras"><i class="ingreso"></i><i class="gasto"></i></span>
        <span class="dn-mes-eti">${nombreMes(m.mes, true)}</span>
        <span class="dn-mes-bal"></span>
      </button>`).join('');
      caja.dataset.desde = D.meses[0].mes;
    }
    requestAnimationFrame(() => [...caja.children].forEach((col, i) => {
      const m = D.meses[i];
      col.querySelector('.ingreso').style.setProperty('--h', `${(m.ingresos / max) * 100}%`);
      col.querySelector('.gasto').style.setProperty('--h', `${(m.gastos / max) * 100}%`);
      col.querySelector('.ingreso').title = `Ingresos: ${plata(m.ingresos)}`;
      col.querySelector('.gasto').title = `Gastos: ${plata(m.gastos)}`;
      const b = m.ingresos - m.gastos;
      const bal = col.querySelector('.dn-mes-bal');
      bal.textContent = m.ingresos || m.gastos ? corta(b) : '';
      bal.className = `dn-mes-bal ${b < 0 ? 'neg' : b > 0 ? 'pos' : ''}`;
      col.classList.toggle('actual', m.mes === mes);
    }));
  }
  $('#dn-meses').addEventListener('click', (e) => { const b = e.target.closest('[data-ir-mes]'); if (b && b.dataset.irMes !== mes) cargar(b.dataset.irMes); });

  // ---------- Movimientos ----------
  function nombreMov(t) {
    const meta = D.metas.find((g) => g.id === t.meta);
    const deuda = D.deudas.find((d) => d.id === t.deuda);
    switch (t.tipo) {
      case 'transferencia': return t.nota || `${cuenta(t.cuenta)?.nombre ?? 'Cuenta'} → ${cuenta(t.destino)?.nombre ?? 'Cuenta'}`;
      case 'ahorro': return `${t.monto < 0 ? 'Retiro de' : 'Aporte a'} ${meta?.nombre ?? t.nota ?? 'meta'}`;
      case 'prestamo': return deuda?.tipo === 'medeben' ? `Le prestaste a ${deuda.persona}` : `Préstamo de ${deuda?.persona ?? t.nota}`;
      case 'abono': return deuda?.tipo === 'medeben' ? `Abono de ${deuda.persona}` : `Abono a ${deuda?.persona ?? t.nota}`;
      default: return t.nota || categoria(t.categoria)?.nombre || (t.tipo === 'gasto' ? 'Gasto' : 'Ingreso');
    }
  }
  function efecto(t) {
    if (t.tipo === 'transferencia') return 0;
    if (t.tipo === 'ahorro') return -t.monto;
    return t.signo * t.monto;
  }
  function pintarMovs() {
    const q = normal($('#dn-q').value.trim());
    $$('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === filtro)));
    const lista = D.mes.movimientos.filter((t) => (!filtro || t.tipo === filtro)
      && (filtroCat === null || t.categoria === filtroCat)
      && (!q || normal(`${nombreMov(t)} ${t.nota ?? ''} ${categoria(t.categoria)?.nombre ?? ''} ${cuenta(t.cuenta)?.nombre ?? ''}`).includes(q)));
    const caja = $('#dn-movs');
    const chip = filtroCat !== null ? `<button type="button" class="dn-chip-filtro" data-quitar-cat>${escapar(categoria(filtroCat)?.nombre ?? 'Sin categoría')} ${icono('cerrar')}</button>` : '';
    if (!lista.length) {
      caja.innerHTML = chip + `<div class="dn-vacio dn-vacio-grande"><span class="dn-vacio-icono">${icono('moneda')}</span><p>${D.mes.movimientos.length ? 'Nada con ese filtro.' : `Aún no hay movimientos en ${nombreMes(mes).toLowerCase()}.`}</p>${D.mes.movimientos.length ? '' : `<button type="button" class="dn-btn gasto" data-nuevo="gasto">${icono('menos')} Anotar un gasto</button>`}</div>`;
      return;
    }
    const grupos = {};
    lista.forEach((t) => { (grupos[t.fecha] ||= []).push(t); });
    let n = 0;
    caja.innerHTML = chip + Object.entries(grupos).map(([f, ts]) => {
      const neto = ts.reduce((s, t) => s + (t.tipo === 'gasto' || t.tipo === 'ingreso' ? efecto(t) : 0), 0);
      return `<div class="dn-dia-grupo"><h3>${fechaRel(f)}<small>${neto ? plata(neto, true) : ''}</small></h3><ul class="dn-lista">${ts.map((t) => {
        const c = categoria(t.categoria);
        const ico = t.tipo === 'transferencia' ? 'transferir' : t.tipo === 'ahorro' ? 'alcancia' : t.tipo === 'prestamo' || t.tipo === 'abono' ? 'mano' : c?.icono || 'moneda';
        const color = t.tipo === 'transferencia' ? '#9aa6ff' : t.tipo === 'ahorro' ? '#7fe0a8' : t.tipo === 'prestamo' || t.tipo === 'abono' ? '#f5c46b' : c?.color || '#a0a4b8';
        const sub = [t.tipo === 'gasto' || t.tipo === 'ingreso' ? (t.nota ? c?.nombre ?? 'Sin categoría' : '') : '', cuenta(t.cuenta)?.nombre, t.fijo ? 'pago fijo' : ''].filter(Boolean).join(' · ');
        const ef = efecto(t);
        return `<li class="dn-mov ${t.tipo}" style="--c:${color};--n:${Math.min(n++, 14)}" data-id="${t.id}">
          <button type="button" data-mov="${t.id}">
            <span class="dn-item-icono">${icono(ico)}</span>
            <span class="dn-item-txt"><strong>${escapar(nombreMov(t))}</strong>${sub ? `<small>${escapar(sub)}</small>` : ''}</span>
            <span class="dn-item-monto ${ef > 0 ? 'pos' : ef < 0 ? 'neg' : ''}">${t.tipo === 'transferencia' ? plata(t.monto) : plata(ef, true)}</span>
          </button>
        </li>`;
      }).join('')}</ul></div>`;
    }).join('');
  }
  $$('[data-filtro]').forEach((b) => b.addEventListener('click', () => { filtro = b.dataset.filtro; filtroCat = null; pintarDona(); suave($('.dn-movs-caja'), pintarMovs); }));
  let qTimer = null;
  $('#dn-q').addEventListener('input', () => { clearTimeout(qTimer); qTimer = setTimeout(() => suave($('.dn-movs-caja'), pintarMovs), 150); });
  $('#dn-movs').addEventListener('click', (e) => {
    if (e.target.closest('[data-quitar-cat]')) { filtroCat = null; pintarDona(); return suave($('.dn-movs-caja'), pintarMovs); }
    const b = e.target.closest('[data-mov]');
    if (!b) return;
    const t = D.mes.movimientos.find((x) => x.id === +b.dataset.mov);
    if (['gasto', 'ingreso', 'transferencia'].includes(t.tipo)) return abrirMov(t.tipo, t);
    if (t.tipo === 'ahorro') { const g = D.metas.find((x) => x.id === t.meta); if (g) abrirAporte('meta', g); return; }
    const d = D.deudas.find((x) => x.id === t.deuda);
    if (d) abrirAporte('deuda', d);
  });

  // ---------- Cambiar de mes ----------
  $$('[data-mes]').forEach((b) => b.addEventListener('click', () => {
    const nuevo = sumarMes(mes, +b.dataset.mes);
    if (nuevo > D.hoy.slice(0, 7)) return;
    filtroCat = null;
    cargar(nuevo);
  }));

  // ---------- Diálogos ----------
  function abrirDlg(dlg) {
    dlg.classList.remove('cerrando');
    dlg.querySelectorAll('[data-error]').forEach((e) => { e.hidden = true; });
    if (!dlg.open) dlg.showModal();
  }
  function cerrarDlg(dlg) {
    if (!dlg.open || dlg.classList.contains('cerrando')) return;
    if (quieto.matches) return dlg.close();
    dlg.classList.add('cerrando');
    setTimeout(() => { dlg.close(); dlg.classList.remove('cerrando'); }, 230);
  }
  $$('.dn-dlg').forEach((dlg) => {
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrarDlg(dlg); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-cerrar]')) cerrarDlg(dlg); });
  });
  function error(form, er) {
    const p = form.querySelector('[data-error]');
    p.textContent = er.mensaje;
    p.hidden = false;
    reanimar(p, 'tiembla');
  }
  function opcionesCuentas(sel, elegida, opcional = false) {
    const lista = D.cuentas.filter((c) => !c.archivada || c.id === elegida);
    sel.innerHTML = (opcional ? '<option value="">No mover ninguna cuenta</option>' : '') + lista.map((c) => `<option value="${c.id}">${escapar(c.nombre)} · ${plata(c.saldo)}</option>`).join('');
    sel.value = elegida ? String(elegida) : opcional ? '' : String(lista[0]?.id ?? '');
  }
  const ultimaCuenta = () => { const id = +localStorage.getItem('mr-dn-cuenta'); return activas().some((c) => c.id === id) ? id : activas()[0]?.id; };
  function pintarColores(caja, elegido) {
    caja.innerHTML = DATOS.colores.map((c) => `<label style="--c:${c}"><input type="radio" name="${caja.dataset.colores}" value="${c}" ${c === elegido ? 'checked' : ''}><span></span></label>`).join('');
    if (!caja.querySelector(':checked')) caja.querySelector('input').checked = true;
  }
  const switches = {};
  document.addEventListener('click', (e) => {
    const s = e.target.closest('.dn-switch');
    if (s) { switches[s.dataset.switch] = !switches[s.dataset.switch]; s.setAttribute('aria-checked', String(switches[s.dataset.switch])); }
  });
  const ponerSwitch = (dlg, k, v) => { switches[k] = !!v; dlg.querySelector(`[data-switch="${k}"]`)?.setAttribute('aria-checked', String(!!v)); };

  // ---------- Movimiento ----------
  const dlgMov = $('#dn-dlg-mov');
  const formMov = $('#dn-form-mov');
  let mov = { tipo: 'gasto', editando: null, cat: null };

  function abrirMov(tipo, t = null) {
    mov = { tipo, editando: t, cat: t?.categoria ?? (+localStorage.getItem(`mr-dn-cat-${tipo}`) || null) };
    formMov.reset();
    ponerMonto(formMov.elements.monto, t?.monto ?? '');
    formMov.elements.fecha.value = t?.fecha ?? (mes === D.hoy.slice(0, 7) ? D.hoy : `${mes}-01`);
    formMov.elements.nota.value = t?.nota ?? '';
    opcionesCuentas(formMov.elements.cuenta, t?.cuenta ?? ultimaCuenta());
    opcionesCuentas(formMov.elements.destino, t?.destino ?? activas().find((c) => c.id !== (t?.cuenta ?? ultimaCuenta()))?.id);
    formMov.querySelector('[data-borrar]').hidden = !t;
    pintarTipoMov(false);
    abrirDlg(dlgMov);
    if (matchMedia('(hover: hover)').matches) setTimeout(() => formMov.elements.monto.focus(), 60);
  }
  function pintarTipoMov(animar = true) {
    const { tipo } = mov;
    $('#dn-mov-titulo').textContent = mov.editando ? 'Editar movimiento' : { gasto: 'Nuevo gasto', ingreso: 'Nuevo ingreso', transferencia: 'Pasar entre cuentas' }[tipo];
    $$('[data-tipo]', formMov).forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.tipo === tipo)));
    $$('[data-tipo]', formMov).forEach((b) => { b.disabled = !!mov.editando && (b.dataset.tipo === 'transferencia') !== (tipo === 'transferencia'); });
    formMov.dataset.tipo = tipo;
    const transfer = tipo === 'transferencia';
    const cats = formMov.querySelector('[data-solo-cat]');
    const dest = formMov.querySelector('[data-solo-transfer]');
    animar ? (poner(cats, !transfer), poner(dest, transfer)) : ((cats.hidden = transfer), (dest.hidden = !transfer));
    formMov.querySelector('[data-cuenta-eti]').textContent = transfer ? 'Sale de' : 'Cuenta';
    const lista = D.categorias.filter((c) => c.tipo === tipo);
    if (!lista.some((c) => c.id === mov.cat)) mov.cat = null;
    formMov.querySelector('[data-cats]').innerHTML = lista.map((c) => `<button type="button" class="dn-cat ${c.id === mov.cat ? 'activa' : ''}" data-cat="${c.id}" style="--c:${c.color}">${icono(c.icono)}<span>${escapar(c.nombre)}</span></button>`).join('')
      + `<button type="button" class="dn-cat dn-cat-mas" data-gestionar-cats>${icono('ajustes')}<span>Editar</span></button>`;
  }
  formMov.addEventListener('click', (e) => {
    const t = e.target.closest('button[data-tipo]');
    if (t && !t.disabled) { mov.tipo = t.dataset.tipo; return pintarTipoMov(); }
    const c = e.target.closest('[data-cat]');
    if (c) {
      mov.cat = mov.cat === +c.dataset.cat ? null : +c.dataset.cat;
      formMov.querySelectorAll('[data-cat]').forEach((b) => b.classList.toggle('activa', +b.dataset.cat === mov.cat));
      if (mov.cat) reanimar(c, 'pop');
      return;
    }
    if (e.target.closest('[data-gestionar-cats]')) return abrirCats(mov.tipo === 'ingreso' ? 'ingreso' : 'gasto');
    if (e.target.closest('[data-borrar]')) borrarMov();
  });
  formMov.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formMov.reportValidity()) return;
    const el = formMov.elements;
    const datos = {
      tipo: mov.tipo, monto: leerMonto(el.monto), cuenta: +el.cuenta.value, destino: mov.tipo === 'transferencia' ? +el.destino.value : null,
      categoria: mov.tipo === 'transferencia' ? null : mov.cat, fecha: el.fecha.value, nota: el.nota.value,
    };
    if (!datos.monto) return error(formMov, { mensaje: 'Escribe el monto.' });
    const boton = formMov.querySelector('.dn-guardar');
    boton.disabled = true;
    try {
      const r = mov.editando ? await api('PATCH', `/api/dinero/movimientos/${mov.editando.id}`, datos) : await api('POST', '/api/dinero/movimientos', datos);
      localStorage.setItem('mr-dn-cuenta', String(datos.cuenta));
      if (datos.categoria) localStorage.setItem(`mr-dn-cat-${mov.tipo}`, String(datos.categoria));
      cerrarDlg(dlgMov);
      const nuevoMes = datos.fecha.slice(0, 7);
      await cargar(nuevoMes <= D.hoy.slice(0, 7) ? nuevoMes : mes);
      const li = document.querySelector(`.dn-mov[data-id="${r.movimiento.id}"]`);
      if (li) reanimar(li, 'nuevo');
      if (r.alerta) alertaPresupuesto(r.alerta);
      else avisar(mov.editando ? 'Guardado' : { gasto: 'Gasto anotado', ingreso: 'Ingreso anotado', transferencia: 'Listo, pasó entre cuentas' }[mov.tipo]);
    } catch (er) { error(formMov, er); } finally { boton.disabled = false; }
  });
  async function borrarMov() {
    if (!mov.editando || !confirm('¿Borrar este movimiento?')) return;
    try {
      await api('DELETE', `/api/dinero/movimientos/${mov.editando.id}`);
      cerrarDlg(dlgMov);
      const li = document.querySelector(`.dn-mov[data-id="${mov.editando.id}"]`);
      if (li && !quieto.matches) { li.classList.add('sale'); await new Promise((r) => setTimeout(r, 220)); }
      await cargar();
      avisar('Borrado');
    } catch (er) { error(formMov, er); }
  }
  function alertaPresupuesto(a) {
    avisar(a.nivel === 'pasado'
      ? `Te pasaste del presupuesto de ${a.categoria}: ${plata(a.gastado)} de ${plata(a.presupuesto)}`
      : `Ojo: llevas ${Math.round((a.gastado / a.presupuesto) * 100)} % del presupuesto de ${a.categoria}`, 'alerta');
  }
  document.addEventListener('click', (e) => { const b = e.target.closest('[data-nuevo]'); if (b && D) abrirMov(b.dataset.nuevo); });

  // ---------- Cuenta ----------
  const dlgCuenta = $('#dn-dlg-cuenta');
  const formCuenta = $('#dn-form-cuenta');
  let cuentaEd = null;
  function abrirCuenta(c = null) {
    cuentaEd = c;
    formCuenta.reset();
    $('#dn-cuenta-titulo').textContent = c ? 'Editar cuenta' : 'Nueva cuenta';
    formCuenta.elements.nombre.value = c?.nombre ?? '';
    $$('input[name="tipo"]', formCuenta).forEach((r) => { r.checked = r.value === (c?.tipo ?? 'banco'); });
    ponerMonto(formCuenta.elements.inicial, c ? c.inicial : '');
    formCuenta.querySelector('[data-inicial-eti]').textContent = c ? 'Saldo inicial (antes de tus movimientos)' : 'Saldo actual';
    pintarColores(formCuenta.querySelector('[data-colores]'), c?.color ?? DATOS.colores[D.cuentas.length % DATOS.colores.length]);
    formCuenta.querySelector('[data-archivar]').hidden = !c;
    ponerSwitch(formCuenta, 'archivada', c?.archivada);
    formCuenta.querySelector('[data-borrar]').hidden = !c;
    abrirDlg(dlgCuenta);
  }
  $('[data-nueva-cuenta]').addEventListener('click', () => abrirCuenta());
  formCuenta.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formCuenta.reportValidity()) return;
    const el = formCuenta.elements;
    const datos = { nombre: el.nombre.value, tipo: formCuenta.querySelector('input[name="tipo"]:checked').value, color: formCuenta.querySelector('input[name="color"]:checked').value, inicial: leerMonto(el.inicial) ?? 0, archivada: !!switches.archivada };
    try {
      if (cuentaEd) await api('PATCH', `/api/dinero/cuentas/${cuentaEd.id}`, datos);
      else await api('POST', '/api/dinero/cuentas', datos);
      cerrarDlg(dlgCuenta);
      await cargar();
      avisar(cuentaEd ? 'Cuenta guardada' : 'Cuenta creada');
    } catch (er) { error(formCuenta, er); }
  });
  formCuenta.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!cuentaEd || !confirm(`¿Borrar «${cuentaEd.nombre}»?`)) return;
    try {
      await api('DELETE', `/api/dinero/cuentas/${cuentaEd.id}`).catch(async (er) => {
        if (er.estado === 422 && /movimientos/.test(er.mensaje) && confirm(`${er.mensaje}\n\n¿Borrarla con todos sus movimientos?`)) return api('DELETE', `/api/dinero/cuentas/${cuentaEd.id}?confirmar=1`);
        throw er;
      });
      cerrarDlg(dlgCuenta);
      await cargar();
      avisar('Cuenta borrada');
    } catch (er) { error(formCuenta, er); }
  });

  // ---------- Categorías ----------
  const dlgCats = $('#dn-dlg-cats');
  let catsTipo = 'gasto';
  function abrirCats(tipo = 'gasto') {
    catsTipo = tipo;
    $('#dn-moneda').value = D.moneda;
    pintarCats();
    abrirDlg(dlgCats);
  }
  function pintarCats() {
    $$('[data-cats-tipo]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.catsTipo === catsTipo)));
    const gastado = Object.fromEntries((catsTipo === 'gasto' ? D.mes.por_categoria : D.mes.ingresos_por_categoria).map((p) => [p.categoria, p.total]));
    suave($('#dn-cats-lista'), () => {
      $('#dn-cats-lista').innerHTML = D.categorias.filter((c) => c.tipo === catsTipo).map((c, i) => {
        const g = gastado[c.id] || 0;
        const p = c.presupuesto ? Math.min(100, (g / c.presupuesto) * 100) : 0;
        return `<li style="--c:${c.color};--n:${i}"><button type="button" data-editar-cat="${c.id}">
          <span class="dn-item-icono">${icono(c.icono)}</span>
          <span class="dn-item-txt"><strong>${escapar(c.nombre)}</strong>
            ${c.presupuesto ? `<span class="dn-ley-barra ${g > c.presupuesto ? 'pasado' : ''}"><i style="--p:${p}%"></i></span><small>${plata(g)} de ${plata(c.presupuesto)} este mes</small>` : `<small>${catsTipo === 'gasto' ? 'Sin presupuesto · ' : ''}${plata(g)} este mes</small>`}
          </span>
          ${icono('lapiz')}
        </button></li>`;
      }).join('');
    });
  }
  $('[data-categorias]').addEventListener('click', () => abrirCats('gasto'));
  $$('[data-cats-tipo]').forEach((b) => b.addEventListener('click', () => { catsTipo = b.dataset.catsTipo; pintarCats(); }));
  $('#dn-cats-lista').addEventListener('click', (e) => { const b = e.target.closest('[data-editar-cat]'); if (b) abrirCat(categoria(+b.dataset.editarCat)); });
  $('[data-nueva-cat]').addEventListener('click', () => abrirCat(null));
  $('#dn-moneda').addEventListener('change', async (e) => {
    try { await api('PATCH', '/api/dinero/ajustes', { moneda: e.target.value }); fmt = null; await cargar(); pintarCats(); avisar('Moneda cambiada'); } catch (er) { avisar(er.mensaje, 'alerta'); }
  });

  const dlgCat = $('#dn-dlg-cat');
  const formCat = $('#dn-form-cat');
  let catEd = null;
  function abrirCat(c, tope = null) {
    catEd = c;
    formCat.reset();
    const tipo = c?.tipo ?? catsTipo;
    formCat.dataset.tipo = tipo;
    $('#dn-cat-titulo').textContent = c ? 'Editar categoría' : `Nueva categoría de ${tipo === 'gasto' ? 'gasto' : 'ingreso'}`;
    formCat.elements.nombre.value = c?.nombre ?? '';
    const ic = c?.icono ?? 'moneda';
    formCat.querySelector('[data-iconos]').innerHTML = DATOS.iconos.map((i) => `<label><input type="radio" name="icono" value="${i}" ${i === ic ? 'checked' : ''}><span>${icono(i)}</span></label>`).join('');
    pintarColores(formCat.querySelector('[data-colores]'), c?.color ?? DATOS.colores[D.categorias.length % DATOS.colores.length]);
    formCat.querySelector('[data-solo-gasto]').hidden = tipo !== 'gasto';
    ponerMonto(formCat.elements.presupuesto, tope ?? c?.presupuesto ?? '');
    formCat.querySelector('[data-borrar]').hidden = !c;
    abrirDlg(dlgCat);
  }
  formCat.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formCat.reportValidity()) return;
    const datos = {
      nombre: formCat.elements.nombre.value, tipo: formCat.dataset.tipo, icono: formCat.querySelector('input[name="icono"]:checked').value,
      color: formCat.querySelector('input[name="color"]:checked').value, presupuesto: leerMonto(formCat.elements.presupuesto),
    };
    try {
      const c = catEd ? await api('PATCH', `/api/dinero/categorias/${catEd.id}`, datos) : await api('POST', '/api/dinero/categorias', datos);
      cerrarDlg(dlgCat);
      await cargar();
      if (dlgCats.open) pintarCats();
      if (dlgMov.open) { mov.cat = c.id; pintarTipoMov(false); }
      avisar('Categoría guardada');
    } catch (er) { error(formCat, er); }
  });
  formCat.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!catEd || !confirm(`¿Borrar «${catEd.nombre}»? Sus movimientos quedan sin categoría.`)) return;
    try {
      await api('DELETE', `/api/dinero/categorias/${catEd.id}`);
      cerrarDlg(dlgCat);
      await cargar();
      if (dlgCats.open) pintarCats();
      if (dlgMov.open) pintarTipoMov(false);
    } catch (er) { error(formCat, er); }
  });

  // ---------- Pago fijo ----------
  const dlgFijo = $('#dn-dlg-fijo');
  const formFijo = $('#dn-form-fijo');
  let fijoEd = null;
  let fijoTipo = 'gasto';
  function abrirFijo(f = null) {
    fijoEd = f;
    fijoTipo = f?.tipo ?? 'gasto';
    formFijo.reset();
    $('#dn-fijo-titulo').textContent = f ? 'Editar pago fijo' : 'Nuevo pago fijo';
    formFijo.elements.nombre.value = f?.nombre ?? '';
    ponerMonto(formFijo.elements.monto, f?.monto ?? '');
    formFijo.elements.fecha.value = f?.fecha ?? '';
    formFijo.elements.frecuencia.value = f?.frecuencia ?? 'mensual';
    formFijo.elements.aviso.value = f ? (f.aviso ?? '') : '2';
    opcionesCuentas(formFijo.elements.cuenta, f?.cuenta ?? ultimaCuenta());
    ponerSwitch(formFijo, 'auto', f?.auto);
    formFijo.querySelector('[data-borrar]').hidden = !f;
    pintarFijoTipo(f?.categoria);
    abrirDlg(dlgFijo);
  }
  function pintarFijoTipo(cat) {
    $$('[data-fijo-tipo]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.fijoTipo === fijoTipo)));
    const sel = formFijo.querySelector('[data-cat-select]');
    sel.innerHTML = '<option value="">Sin categoría</option>' + D.categorias.filter((c) => c.tipo === fijoTipo).map((c) => `<option value="${c.id}">${escapar(c.nombre)}</option>`).join('');
    sel.value = cat ? String(cat) : '';
  }
  $('[data-nuevo-fijo]').addEventListener('click', () => abrirFijo());
  $$('[data-fijo-tipo]').forEach((b) => b.addEventListener('click', () => { fijoTipo = b.dataset.fijoTipo; pintarFijoTipo(null); }));
  formFijo.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formFijo.reportValidity()) return;
    const el = formFijo.elements;
    const datos = {
      nombre: el.nombre.value, tipo: fijoTipo, monto: leerMonto(el.monto), fecha: el.fecha.value, frecuencia: el.frecuencia.value,
      categoria: el.categoria.value ? +el.categoria.value : null, cuenta: el.cuenta.value ? +el.cuenta.value : null,
      aviso: el.aviso.value === '' ? null : +el.aviso.value, auto: !!switches.auto,
    };
    try {
      if (fijoEd) await api('PATCH', `/api/dinero/fijos/${fijoEd.id}`, datos);
      else await api('POST', '/api/dinero/fijos', datos);
      cerrarDlg(dlgFijo);
      await cargar();
      avisar(fijoEd ? 'Pago fijo guardado' : 'Pago fijo creado · también sale en tu calendario');
    } catch (er) { error(formFijo, er); }
  });
  formFijo.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!fijoEd || !confirm(`¿Borrar «${fijoEd.nombre}»? Lo que ya anotaste se queda.`)) return;
    try { await api('DELETE', `/api/dinero/fijos/${fijoEd.id}`); cerrarDlg(dlgFijo); await cargar(); } catch (er) { error(formFijo, er); }
  });

  // ---------- Meta de ahorro ----------
  const dlgMeta = $('#dn-dlg-meta');
  const formMeta = $('#dn-form-meta');
  let metaEd = null;
  function abrirMeta(g = null, nueva = {}) {
    metaEd = g;
    formMeta.reset();
    $('#dn-meta-titulo').textContent = g ? 'Editar meta' : 'Nueva meta de ahorro';
    formMeta.elements.nombre.value = g?.nombre ?? nueva.nombre ?? '';
    ponerMonto(formMeta.elements.meta, g?.meta ?? nueva.monto ?? '');
    formMeta.elements.fecha.value = g?.fecha ?? nueva.fecha ?? '';
    pintarColores(formMeta.querySelector('[data-colores]'), g?.color ?? DATOS.colores[(D.metas.length + 1) % DATOS.colores.length]);
    formMeta.querySelector('[data-borrar]').hidden = !g;
    abrirDlg(dlgMeta);
  }
  $('[data-nueva-meta]').addEventListener('click', () => abrirMeta());
  formMeta.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formMeta.reportValidity()) return;
    const datos = { nombre: formMeta.elements.nombre.value, meta: leerMonto(formMeta.elements.meta), fecha: formMeta.elements.fecha.value || null, color: formMeta.querySelector('input[name="color"]:checked').value };
    try {
      if (metaEd) await api('PATCH', `/api/dinero/metas/${metaEd.id}`, datos);
      else await api('POST', '/api/dinero/metas', datos);
      cerrarDlg(dlgMeta);
      await cargar();
      avisar(metaEd ? 'Meta guardada' : 'Meta creada: ¡a llenarla!');
    } catch (er) { error(formMeta, er); }
  });
  formMeta.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!metaEd || !confirm(`¿Borrar «${metaEd.nombre}»? Lo ahorrado (${plata(metaEd.lleva)}) vuelve a las cuentas de donde salió.`)) return;
    try { await api('DELETE', `/api/dinero/metas/${metaEd.id}`); cerrarDlg(dlgMeta); await cargar(); avisar('Meta borrada'); } catch (er) { error(formMeta, er); }
  });

  // ---------- Aportar (metas) y abonar (deudas) ----------
  const dlgAp = $('#dn-dlg-aporte');
  const formAp = $('#dn-form-aporte');
  let ap = { modo: 'meta', obj: null, retirar: false };
  function abrirAporte(modo, obj) {
    ap = { modo, obj, retirar: false };
    formAp.reset();
    const meta = modo === 'meta';
    formAp.querySelector('[data-solo-meta]').hidden = !meta;
    formAp.querySelector('[data-editar-meta]').hidden = !meta;
    formAp.querySelector('[data-borrar-deuda]').hidden = meta;
    formAp.elements.fecha.value = D.hoy;
    opcionesCuentas(formAp.elements.cuenta, ultimaCuenta());
    if (meta) {
      $('#dn-aporte-titulo').textContent = obj.nombre;
      formAp.querySelector('[data-quien]').innerHTML = `<b>${plata(obj.lleva)}</b> de ${plata(obj.meta)}${obj.por_mes ? ` · sugerido este mes: ${plata(obj.por_mes)}` : ''}`;
      ponerMonto(formAp.elements.monto, obj.por_mes && !obj.lista ? Math.min(obj.por_mes, obj.falta) : '');
    } else {
      $('#dn-aporte-titulo').textContent = obj.tipo === 'debo' ? `Abonar a ${obj.persona}` : `Abono de ${obj.persona}`;
      formAp.querySelector('[data-quien]').innerHTML = obj.cerrada ? 'Esta deuda ya está saldada.' : `Pendiente: <b>${plata(obj.pendiente)}</b> de ${plata(obj.monto)}`;
      ponerMonto(formAp.elements.monto, obj.cerrada ? '' : obj.pendiente);
    }
    formAp.querySelector('.dn-guardar').hidden = !meta && obj.cerrada;
    pintarAporte();
    abrirDlg(dlgAp);
  }
  function pintarAporte() {
    $$('[data-retirar]', formAp).forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.retirar === '1') === ap.retirar)));
    const entra = ap.modo === 'meta' ? ap.retirar : ap.obj.tipo === 'medeben';
    formAp.querySelector('[data-aporte-cuenta]').textContent = entra ? 'Entra a' : 'Sale de';
  }
  formAp.addEventListener('click', async (e) => {
    const r = e.target.closest('[data-retirar]');
    if (r) { ap.retirar = r.dataset.retirar === '1'; return pintarAporte(); }
    if (e.target.closest('[data-editar-meta]')) { cerrarDlg(dlgAp); return setTimeout(() => abrirMeta(ap.obj), 240); }
    if (e.target.closest('[data-borrar-deuda]')) {
      if (!confirm(`¿Borrar la deuda con ${ap.obj.persona}? También se borran sus abonos.`)) return;
      try { await api('DELETE', `/api/dinero/deudas/${ap.obj.id}`); cerrarDlg(dlgAp); await cargar(); avisar('Deuda borrada'); } catch (er) { error(formAp, er); }
    }
  });
  formAp.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formAp.reportValidity()) return;
    const datos = { monto: leerMonto(formAp.elements.monto), cuenta: +formAp.elements.cuenta.value, fecha: formAp.elements.fecha.value };
    try {
      if (ap.modo === 'meta') {
        const r = await api('POST', `/api/dinero/metas/${ap.obj.id}/aportar`, { ...datos, retirar: ap.retirar });
        cerrarDlg(dlgAp);
        await cargar();
        if (r.cumplida) avisar(`¡Lograste tu meta «${ap.obj.nombre}»! 🎉`, 'fiesta');
        else avisar(ap.retirar ? 'Retiro anotado' : `Aporte anotado · llevas ${plata(r.lleva)}`);
      } else {
        const r = await api('POST', `/api/dinero/deudas/${ap.obj.id}/abonar`, datos);
        cerrarDlg(dlgAp);
        await cargar();
        avisar(r.cerrada ? `¡Deuda con ${ap.obj.persona} saldada!` : `Abono anotado · quedan ${plata(r.pendiente)}`, r.cerrada ? 'fiesta' : '');
      }
    } catch (er) { error(formAp, er); }
  });

  // ---------- Deuda ----------
  const dlgDeuda = $('#dn-dlg-deuda');
  const formDeuda = $('#dn-form-deuda');
  let deudaTipo = 'debo';
  function abrirDeuda() {
    deudaTipo = 'debo';
    formDeuda.reset();
    opcionesCuentas(formDeuda.elements.cuenta, null, true);
    pintarDeudaTipo();
    abrirDlg(dlgDeuda);
  }
  function pintarDeudaTipo() {
    $$('[data-deuda-tipo]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.deudaTipo === deudaTipo)));
    formDeuda.querySelector('[data-persona-eti]').textContent = deudaTipo === 'debo' ? '¿A quién le debes?' : '¿Quién te debe?';
    formDeuda.querySelector('[data-deuda-cuenta]').textContent = deudaTipo === 'debo' ? 'La plata entró a' : 'La plata salió de';
  }
  $('[data-nueva-deuda]').addEventListener('click', abrirDeuda);
  $$('[data-deuda-tipo]').forEach((b) => b.addEventListener('click', () => { deudaTipo = b.dataset.deudaTipo; pintarDeudaTipo(); }));
  formDeuda.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formDeuda.reportValidity()) return;
    const el = formDeuda.elements;
    const datos = { tipo: deudaTipo, persona: el.persona.value, monto: leerMonto(el.monto), fecha: el.fecha.value || null, nota: el.nota.value, cuenta: el.cuenta.value ? +el.cuenta.value : null };
    try {
      await api('POST', '/api/dinero/deudas', datos);
      cerrarDlg(dlgDeuda);
      await cargar();
      avisar('Deuda anotada');
    } catch (er) { error(formDeuda, er); }
  });

  // ---------- Ahorra más: recomendaciones y estrategias (textos y cuentas en dinero-ahorro.js) ----------
  const A = window.MRAhorro;
  const dlgAhorro = $('#dn-dlg-ahorro');
  let base = null; // lo del mes actual, aunque se esté viendo otro
  let caso = null;
  let grupo = '';
  let abierta = null;
  const total = A.LISTA.length;
  const estrategia = (k) => A.LISTA.find((e) => e.clave === k);
  const sigo = () => D.siguiendo.filter(estrategia);
  const junta = (n) => plata(n).replace(/ /g, '\u00a0'); // que el $ no quede en una línea y el número en otra
  function boton(e, clase) {
    const a = e.accion(caso);
    return `<button type="button" class="${clase}" data-hacer="${e.clave}">${escapar(a.texto)}</button>`;
  }
  function pintarAhorro(soloFuera = false) {
    if (D.mes.mes === D.hoy.slice(0, 7) || !base) base = { mes: D.mes, meses: D.meses };
    caso = A.resumen(D, base);
    pintarSalud();
    const recos = A.recomendar(caso, D.siguiendo);
    const html = recos.map((e, i) => {
      const m = e.mes?.(caso);
      return `<article class="dn-reco" style="--c:${e.color};--n:${i}">
        <button type="button" class="dn-reco-cuerpo" data-abrir-estrategia="${e.clave}">
          <span class="dn-reco-cab"><span class="dn-item-icono">${icono(e.icono)}</span><strong>${escapar(e.nombre)}</strong></span>
          <span class="dn-reco-txt">${escapar(e.dato(caso, junta) ?? e.corta)}</span>
          ${m ? `<span class="dn-reco-mes">Hasta ${plata(m)} al mes</span>` : ''}
        </button>
        <div class="dn-reco-pie">${boton(e, 'dn-mini')}<button type="button" class="dn-reco-como" data-abrir-estrategia="${e.clave}">Cómo se hace</button></div>
      </article>`;
    }).join('');
    const caja = $('#dn-recos');
    if (caja.dataset.html !== html) { caja.innerHTML = html; caja.dataset.html = html; }
    $('[data-ver-estrategias]').firstChild.textContent = `Ver las ${total} `;
    const s = sigo();
    if (s.length) $('#dn-sigo').innerHTML = `<span>Estás siguiendo</span>${s.map((k) => { const e = estrategia(k); return `<button type="button" data-abrir-estrategia="${k}" style="--c:${e.color}">${icono(e.icono)}${escapar(e.nombre)}</button>`; }).join('')}`;
    poner($('#dn-sigo'), s.length > 0);
    if (dlgAhorro.open && !soloFuera) pintarEstrategias(false);
  }
  // Tres señales de cómo va: cuánto le queda, cuánto aguanta y cuánto debe
  function pintarSalud() {
    const C = caso;
    const caja = $('#dn-salud');
    if (!C.hay) { caja.innerHTML = '<p class="dn-vacio">Empieza con cualquiera de estas. Cuando anotes ingresos y gastos, las cuentas se hacen con tus números.</p>'; return; }
    const pct = C.tasa === null ? null : Math.round(C.tasa * 100);
    const deuda = C.debo.reduce((s, d) => s + d.pendiente, 0);
    const datos = [
      pct === null ? ['', 'Lo que te queda', '—', 'Anota tus ingresos'] : [pct >= 20 ? 'bien' : pct >= 5 ? 'medio' : 'mal', 'Lo que te queda', `${pct} %`, pct >= 20 ? 'De lo que entra. Vas muy bien' : pct >= 5 ? 'De lo que entra. La guía es 20 %' : pct >= 0 ? 'De lo que entra. Casi todo se va' : 'Gastas más de lo que entra'],
      C.colchon === null ? ['', 'Tu colchón', '—', 'Anota tus gastos'] : [C.colchon >= 3 ? 'bien' : C.colchon >= 1 ? 'medio' : 'mal', 'Tu colchón', C.colchon >= 24 ? 'Más de 2 años' : `${C.colchon.toLocaleString('es-CO', { maximumFractionDigits: 1 })} ${C.colchon === 1 ? 'mes' : 'meses'}`, 'Lo que aguantarías sin ingresos'],
      deuda ? [C.ing && deuda > C.ing ? 'mal' : 'medio', 'Lo que debes', plata(deuda), `${C.debo.length} ${C.debo.length === 1 ? 'deuda' : 'deudas'}`] : ['bien', 'Lo que debes', 'Nada', 'Sin deudas anotadas'],
    ];
    caja.innerHTML = datos.map(([e, n, v, s]) => `<div class="${e}"><small>${n}</small><b>${v}</b><span>${s}</span></div>`).join('');
  }

  function pintarEstrategias(animar = true) {
    $('#dn-estrategias').classList.toggle('quieta', !animar); // al actualizar los números no vuelve a entrar todo
    const s = D.siguiendo;
    const cuantas = (g) => A.LISTA.filter((e) => e.grupo === g).length;
    const grupos = [['', 'Todas', total], ...(sigo().length ? [['sigo', 'Las que sigo', sigo().length]] : []), ...Object.entries(A.GRUPOS).map(([k, n]) => [k, n, cuantas(k)])];
    if (!grupos.some(([k]) => k === grupo)) grupo = '';
    $('#dn-grupos').innerHTML = grupos.map(([k, n, c]) => `<button type="button" data-grupo="${k}" aria-pressed="${k === grupo}">${n} <small>${c}</small></button>`).join('');
    const recos = A.recomendar(caso, s).map((e) => e.clave);
    const peso = (e) => (recos.includes(e.clave) ? 1000 : 0) + e.puntos(caso);
    const lista = A.LISTA.filter((e) => !grupo || (grupo === 'sigo' ? s.includes(e.clave) : e.grupo === grupo)).sort((a, b) => peso(b) - peso(a));
    $('#dn-estrategias').innerHTML = lista.map((e, i) => {
      const si = s.includes(e.clave);
      const abre = abierta === e.clave;
      const dato = e.dato(caso, junta);
      const m = e.mes?.(caso);
      const barras = e.barras?.(caso);
      return `<li class="dn-estr ${abre ? 'abierta' : ''}" data-estr="${e.clave}" style="--c:${e.color};--n:${Math.min(i, 10)}">
        <button type="button" class="dn-estr-cab" data-desplegar aria-expanded="${abre}">
          <span class="dn-item-icono">${icono(e.icono)}</span>
          <span class="dn-item-txt"><strong>${escapar(e.nombre)}${si ? '<em class="sigo">La sigo</em>' : recos.includes(e.clave) ? '<em>Para ti</em>' : ''}</strong><small>${escapar(e.corta)}</small></span>
          ${icono('abajo')}
        </button>
        <div class="dn-estr-mas" data-desplegable ${abre ? '' : 'hidden'}><div class="dn-estr-dentro">
          ${dato ? `<div class="dn-estr-caso"><span>En tu caso</span><p>${escapar(dato)}</p>${barras ? `<div class="dn-estr-barras">${barras.map(([n, v, g]) => `<div><small>${n}<b>${Math.round(v * 100)} %</b></small><span style="--v:${Math.min(1, v)};--g:${g}"><i></i></span></div>`).join('')}<small class="dn-estr-guia">La rayita marca la guía de cada una.</small></div>` : ''}${m ? `<b>Podrías ahorrar hasta ${plata(m)} al mes</b>` : ''}</div>` : ''}
          <h4>Por qué funciona</h4><p>${escapar(e.porque)}</p>
          <h4>Cómo se hace</h4><ol>${e.pasos.map((x) => `<li>${escapar(x)}</li>`).join('')}</ol>
          <div class="dn-estr-pie">${boton(e, 'dn-guardar')}<button type="button" class="dn-seguir" data-seguir="${e.clave}" aria-pressed="${si}">${icono(si ? 'chulo' : 'sumar')}<span>${si ? 'La estoy siguiendo' : 'Seguir'}</span></button></div>
        </div></div>
      </li>`;
    }).join('');
  }
  function abrirEstrategias(clave = null) {
    abierta = clave;
    grupo = '';
    pintarEstrategias();
    abrirDlg(dlgAhorro);
    const li = clave && $(`[data-estr="${clave}"]`);
    dlgAhorro.scrollTop = li ? Math.max(0, li.offsetTop - 110) : 0;
  }
  const enDias = (n, desde = deTexto(D.hoy)) => { const d = new Date(desde); d.setDate(d.getDate() + n); return aTexto(d); };
  async function hacer(clave, b) {
    const a = estrategia(clave).accion(caso);
    const dentro = dlgAhorro.open;
    // Lo que está en la pantalla se muestra cerrando la ventana
    const ir = (sel, luego) => { if (dentro) cerrarDlg(dlgAhorro); setTimeout(() => { const x = $(sel).closest('.dn-bloque'); x.scrollIntoView({ behavior: quieto.matches ? 'auto' : 'smooth', block: 'center' }); reanimar(x, 'mira'); luego?.(); }, dentro ? 260 : 0); };
    switch (a.t) {
      case 'meta': return abrirMeta(null, { nombre: a.nombre, monto: a.monto, fecha: a.dias ? enDias(a.dias) : null });
      case 'aportar': abrirAporte('meta', a.meta); if (a.monto) ponerMonto(formAp.elements.monto, a.monto); return;
      case 'abonar': return abrirAporte('deuda', a.deuda);
      case 'deuda': return abrirDeuda();
      case 'topes': return abrirCats('gasto');
      case 'tope': return abrirCat(a.cat, a.monto);
      case 'nuevo': return abrirMov('gasto');
      case 'verDeudas': return ir('#dn-deudas');
      case 'fijos': return a.nuevo ? abrirFijo() : ir('#dn-fijos');
      case 'recordar': {
        const fecha = a.manana ? enDias(1) : a.domingo ? enDias((7 - deTexto(D.hoy).getDay()) || 7) : a.fecha > D.hoy ? a.fecha : `${sumarMes(D.hoy.slice(0, 7), 1)}-01`;
        b.disabled = true;
        try {
          await api('POST', '/api/tasks', { title: a.titulo, notes: a.notas ?? null, fecha, repeat: a.repeat ?? null });
          b.textContent = 'Recordatorio creado';
          avisar(`Listo, te lo recuerdo: ${fechaRel(fecha).toLowerCase()}`);
        } catch (er) { b.disabled = false; avisar(er.mensaje, 'alerta'); }
      }
    }
  }
  async function seguir(clave) {
    const antes = D.siguiendo;
    const si = !antes.includes(clave);
    D.siguiendo = si ? [...antes, clave] : antes.filter((k) => k !== clave);
    const b = $(`[data-seguir="${clave}"]`);
    b.setAttribute('aria-pressed', String(si));
    b.innerHTML = `${icono(si ? 'chulo' : 'sumar')}<span>${si ? 'La estoy siguiendo' : 'Seguir'}</span>`;
    if (si) reanimar(b, 'pop');
    try {
      await api('PATCH', '/api/dinero/ajustes', { siguiendo: D.siguiendo });
      if (si) avisar('¡Eso! Queda en Ahorra más para que no la pierdas de vista');
    } catch (er) { D.siguiendo = antes; avisar(er.mensaje, 'alerta'); }
    suave($('.dn-ahorro'), () => pintarAhorro(true)); // la lista abierta no se reacomoda bajo el dedo
  }
  document.querySelector('.dn').addEventListener('click', (e) => {
    const h = e.target.closest('[data-hacer]');
    if (h) return hacer(h.dataset.hacer, h);
    const a = e.target.closest('[data-abrir-estrategia]');
    if (a) return abrirEstrategias(a.dataset.abrirEstrategia);
    if (e.target.closest('[data-ver-estrategias]') && D) return abrirEstrategias();
    const s = e.target.closest('[data-seguir]');
    if (s) return seguir(s.dataset.seguir);
    const g = e.target.closest('[data-grupo]');
    if (g) { grupo = g.dataset.grupo; abierta = null; return suave($('#dn-estrategias'), pintarEstrategias); }
    const d = e.target.closest('[data-desplegar]');
    if (!d) return;
    const li = d.closest('[data-estr]');
    abierta = abierta === li.dataset.estr ? null : li.dataset.estr;
    $$('[data-estr]').forEach((x) => {
      const si = x.dataset.estr === abierta;
      if (x.classList.contains('abierta') === si) return;
      x.classList.toggle('abierta', si);
      x.querySelector('[data-desplegar]').setAttribute('aria-expanded', String(si));
      poner(x.querySelector('.dn-estr-mas'), si);
    });
  });

  addEventListener('mr-sincronizado', () => cargar()); // se subió lo hecho sin internet (sin-red.js)
  cargar();
})();
