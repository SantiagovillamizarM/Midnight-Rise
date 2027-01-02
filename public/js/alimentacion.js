// Alimentación: comidas del día con calorías y macros, agua, meta (calculada con el perfil),
// lo quemado en Deporte y Gym, últimos 7 días, alimentos propios, favoritos y comidas guardadas.
(() => {
  const DATOS = JSON.parse(document.getElementById('datos-al').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const dos = (n) => String(n).padStart(2, '0');
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const num = (n, dec = 0) => Number(n || 0).toLocaleString('es-CO', { maximumFractionDigits: dec });
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const COMIDAS = { desayuno: 'Desayuno', almuerzo: 'Almuerzo', cena: 'Cena', snack: 'Snacks' };
  const normal = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const CIRC = 2 * Math.PI * 52;
  const P = MRPorciones; // contar porciones: "2 tamales" en vez de 800 g

  let D = null;
  let fecha = null; // día que se está viendo
  let ver = localStorage.getItem('mr-al-ver') || 'kcal';
  const catalogo = Object.fromEntries(DATOS.catalogo.map((a) => [a.clave, a]));
  let alimentos = { ...catalogo };

  // ---------- Fechas ----------
  const deTexto = (v) => { const [a, m, d] = v.split('-').map(Number); return new Date(a, m - 1, d); };
  const aTexto = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const sumar = (v, n) => { const d = deTexto(v); d.setDate(d.getDate() + n); return aTexto(d); };
  function nombreDia(f) {
    if (f === D.hoy) return 'Hoy';
    if (f === sumar(D.hoy, -1)) return 'Ayer';
    const d = deTexto(f);
    const t = d.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long', ...(d.getFullYear() !== deTexto(D.hoy).getFullYear() ? { year: 'numeric' } : {}) });
    return t.charAt(0).toUpperCase() + t.slice(1);
  }

  // ---------- Servidor ----------
  async function api(metodo, url, cuerpo) {
    const r = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: cuerpo ? JSON.stringify(cuerpo) : undefined,
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error('api'), { mensaje: Object.values(j.errors ?? {})[0]?.[0] ?? j.message ?? 'Algo salió mal. Intenta de nuevo.' });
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

  // Un número que cuenta hasta su valor nuevo
  function contar(el, hasta, fmt = (v) => num(v)) {
    const desde = +el.dataset.valor || 0;
    el.dataset.valor = hasta;
    if (quieto.matches || desde === hasta) { el.textContent = fmt(hasta); return; }
    const ini = performance.now();
    const paso = (t) => {
      const p = Math.min(1, (t - ini) / 600);
      const e = 1 - (1 - p) ** 3;
      el.textContent = fmt(Math.round(desde + (hasta - desde) * e));
      if (p < 1) requestAnimationFrame(paso);
    };
    requestAnimationFrame(paso);
  }

  function avisar(texto) {
    document.querySelector('.al-toast')?.remove();
    const t = document.createElement('div');
    t.className = 'al-toast';
    t.setAttribute('role', 'status');
    t.innerHTML = `${icono('chulo')}<span>${escapar(texto)}</span>`;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 300); }, 2200);
  }

  // ---------- Cargar ----------
  async function cargar(nueva = fecha) {
    const cambiaDia = D && nueva !== fecha;
    if (!D) pintarEsqueleto();
    try {
      const r = await api('GET', `/api/alimentacion${nueva ? `?fecha=${nueva}` : ''}`);
      D = r;
      fecha = r.dia.fecha;
      alimentos = { ...catalogo, ...Object.fromEntries(r.propios.map((a) => [a.clave, a])) };
      pintar(cambiaDia);
    } catch {
      if (!D) $('#al-comidas').insertAdjacentHTML('afterbegin', '<p class="al-vacio">No se pudo cargar. Revisa tu conexión.</p>');
    }
  }

  function pintarEsqueleto() {
    document.querySelector('.al').classList.add('cargando');
  }

  // Meta del día: la base + lo quemado (si suma el ejercicio)
  const quemadas = () => (D.ajustes.ejercicio ? D.dia.quemadas.total : 0);
  const metaDia = () => D.meta.kcal + quemadas();

  function pintar(cambiaDia = false) {
    document.querySelector('.al').classList.remove('cargando');
    const t = $('#al-titulo');
    if (t.textContent !== nombreDia(fecha)) { t.textContent = nombreDia(fecha); reanimar(t, 'cambia'); }
    $('[data-dia="1"]').disabled = fecha >= D.hoy;
    $('.al-dia-hoy').classList.toggle('activo', fecha === D.hoy);
    poner($('#al-invita'), !D.perfil.listo);
    pintarResumen();
    pintarBalance();
    pintarAgua();
    pintarComidas(cambiaDia);
    pintarSemana();
  }

  function pintarResumen() {
    const tot = D.dia.totales;
    const partes = [];
    if (tot.kcal) partes.push(`${num(tot.kcal)} kcal`);
    if (tot.proteina) partes.push(`${num(tot.proteina)} g de proteína`);
    if (D.dia.agua) partes.push(`${D.dia.agua} ${D.dia.agua === 1 ? 'vaso' : 'vasos'} de agua`);
    if (D.racha > 1) partes.push(`${D.racha} días seguidos registrando`);
    $('#al-resumen').textContent = partes.length ? partes.join(' · ') : fecha === D.hoy ? 'Anota lo que comes y ve cuánto te queda.' : 'Ese día no registraste nada.';
  }

  // ---------- Anillo y macros ----------
  function pintarBalance() {
    const meta = metaDia();
    const comido = D.dia.totales.kcal;
    const restan = meta - comido;
    const p = Math.min(1, comido / meta);
    const anillo = $('#al-anillo');
    anillo.style.strokeDasharray = CIRC;
    requestAnimationFrame(() => { anillo.style.strokeDashoffset = CIRC * (1 - p); });
    const caja = $('.al-balance');
    caja.classList.toggle('pasado', restan < 0);
    caja.classList.toggle('cerca', restan >= 0 && restan <= meta * 0.1 && comido > 0);
    contar($('#al-restan'), Math.abs(restan));
    $('#al-restan-eti').textContent = restan < 0 ? 'kcal de más' : 'kcal restantes';

    const q = D.dia.quemadas;
    const ej = D.ajustes.ejercicio && q.total > 0;
    const detalle = [q.deporte ? `Deporte ${num(q.deporte)}` : '', q.gym ? `Gym ${num(q.gym)}` : ''].filter(Boolean).join(' · ');
    $('#al-ecuacion').innerHTML = `
      <span><small>Meta</small><b>${num(D.meta.kcal)}</b></span>
      <i>−</i>
      <span><small>Comido</small><b>${num(comido)}</b></span>
      ${ej ? `<i>+</i><span class="ej" title="${escapar(detalle)}"><small>${icono('llama')} Ejercicio</small><b>${num(q.total)}</b></span>` : ''}`;

    const extraCarbos = Math.round(quemadas() / 4);
    const macros = [
      ['proteina', 'Proteína', D.meta.proteina],
      ['carbos', 'Carbohidratos', D.meta.carbos + extraCarbos],
      ['grasa', 'Grasa', D.meta.grasa],
    ];
    const caja2 = $('#al-macros');
    if (!caja2.children.length) {
      caja2.innerHTML = macros.map(([k, n]) => `<div class="al-macro ${k}"><div class="al-macro-fila"><span>${n}</span><span data-num></span></div><div class="al-macro-barra"><i></i></div></div>`).join('');
    }
    macros.forEach(([k, , m], i) => {
      const el = caja2.children[i];
      const lleva = D.dia.totales[k];
      el.querySelector('[data-num]').innerHTML = `<b>${num(lleva)}</b> / ${num(m)} g`;
      el.classList.toggle('pasado', lleva > m * 1.1);
      requestAnimationFrame(() => el.querySelector('i').style.setProperty('--p', `${Math.min(100, (lleva / (m || 1)) * 100)}%`));
    });
  }

  // ---------- Agua ----------
  let aguaTimer = null;
  function pintarAgua() {
    const meta = D.meta.agua;
    const lleva = D.dia.agua;
    const total = Math.max(meta, lleva);
    const v = $('#al-vasos');
    if (v.children.length !== total) {
      // Filas parejas: hasta 10 por fila (12 vasos → 2 filas de 6)
      v.style.setProperty('--cols', Math.ceil(total / Math.ceil(total / 10)));
      v.innerHTML = Array.from({ length: total }, (_, i) => `<button type="button" class="al-vaso" data-vaso="${i}" aria-label="Vaso ${i + 1}" style="--i:${i}"><i></i></button>`).join('');
    }
    [...v.children].forEach((b, i) => {
      const lleno = i < lleva;
      if (b.classList.contains('lleno') !== lleno) { b.classList.toggle('lleno', lleno); if (lleno) reanimar(b, 'cae'); }
      b.classList.toggle('extra', i >= meta);
      b.setAttribute('aria-pressed', String(lleno));
    });
    const litros = (lleva * D.meta.vaso_ml) / 1000;
    $('#al-agua-num').innerHTML = `<b>${lleva}</b> de ${meta} · ${num(litros, 2)} L`;
    $('.al-agua').classList.toggle('completo', lleva >= meta);
    $('[data-agua="-1"]').disabled = lleva <= 0;
  }

  function ponerAgua(n) {
    n = Math.max(0, Math.min(40, n));
    if (n === D.dia.agua) return;
    const antes = D.dia.agua;
    D.dia.agua = n;
    pintarAgua();
    pintarResumen();
    navigator.vibrate?.(15);
    if (antes < D.meta.agua && n >= D.meta.agua) avisar('¡Meta de agua cumplida!');
    clearTimeout(aguaTimer);
    const dia = fecha;
    aguaTimer = setTimeout(() => api('PUT', '/api/alimentacion/agua', { fecha: dia, vasos: n }).then(() => {
      const s = D.semana.find((x) => x.fecha === dia);
      if (s) { s.agua = n; pintarSemana(); }
    }).catch((e) => avisar(e.mensaje)), 400);
  }
  $('#al-vasos').addEventListener('click', (e) => {
    const b = e.target.closest('[data-vaso]');
    if (!b) return;
    const i = +b.dataset.vaso;
    // Tocar el último vaso lleno lo vacía; tocar otro llena hasta ahí
    ponerAgua(i + 1 === D.dia.agua ? i : i + 1);
  });
  $$('[data-agua]').forEach((b) => b.addEventListener('click', () => ponerAgua(D.dia.agua + +b.dataset.agua)));

  // ---------- Comidas ----------
  const textoCantidad = (e) => (e.cantidad == null ? '' : P.texto(alimentos[e.food] ?? { unidad: e.unidad, porciones: [] }, e.cantidad));

  /** Cuántas porciones son, para sumar o quitar una: { n, medida }. null si se anotó en gramos sueltos. */
  function cuantas(e) {
    if (!e.food) return { n: e.unidad === 'u' ? e.cantidad : 1, medida: null }; // registro rápido
    return alimentos[e.food] ? P.medir(alimentos[e.food], e.cantidad) : null;
  }

  function itemHtml(e, i) {
    const cant = textoCantidad(e);
    return `<li class="al-item" data-id="${e.id}" style="--n:${i}">
      <button type="button" data-editar="${e.id}">
        <span class="al-item-txt">
          <strong>${escapar(e.nombre)}</strong>
          <small>${cant ? `${escapar(cant)} · ` : ''}P ${num(e.proteina)} · C ${num(e.carbos)} · G ${num(e.grasa)}</small>
        </span>
        <span class="al-item-kcal">${num(e.kcal)}<small>kcal</small></span>
      </button>${masMenos(e)}
    </li>`;
  }

  // "Me comí otro": el + suma una porción sin volver a registrarla. El − sale cuando hay más de una
  function masMenos(e) {
    const c = cuantas(e);
    if (!c) return '';
    return `<span class="al-item-cuenta">
      ${c.n > 1 ? `<button type="button" data-otra="-1" data-de="${e.id}" aria-label="Quitar uno: ${escapar(e.nombre)}">${icono('menos')}</button>` : ''}
      <button type="button" data-otra="1" data-de="${e.id}" aria-label="Sumar otro: ${escapar(e.nombre)}" title="Me comí otro">${icono('sumar')}</button>
    </span>`;
  }

  const MACROS = ['kcal', 'proteina', 'carbos', 'grasa'];
  const sinSubir = {}; // por entrada: el envío que espera por si toca otra vez
  function otraPorcion(id, sentido) {
    const e = Object.values(D.dia.comidas).flat().find((x) => x.id === id);
    const c = e && cuantas(e);
    if (!c) return;
    const n = P.paso(c.n, sentido);
    const a = alimentos[e.food];
    const total = a ? P.total(n, c.medida) : n;
    if (total > 10000 || (!a && (e.kcal / c.n) * n > 20000)) return avisar('Eso ya es demasiado para una sola anotación.');
    // Se ve al instante; con varios toques seguidos se guarda una sola vez
    const antes = Object.fromEntries(MACROS.map((k) => [k, e[k]]));
    MACROS.forEach((k) => {
      const v = a ? (a[k] * total) / a.base : ((sinSubir[id]?.una ?? antes)[k] / (sinSubir[id]?.una ? 1 : c.n)) * n;
      e[k] = k === 'kcal' ? Math.round(v) : Math.round(v * 10) / 10;
      D.dia.totales[k] = Math.round((D.dia.totales[k] + e[k] - antes[k]) * 10) / 10;
      const s = D.semana.find((x) => x.fecha === fecha);
      if (s) s[k] = D.dia.totales[k];
    });
    e.cantidad = total;
    if (!a) e.unidad = 'u';
    const una = a ? null : (sinSubir[id]?.una ?? Object.fromEntries(MACROS.map((k) => [k, antes[k] / c.n])));
    navigator.vibrate?.(12);
    pintar();
    const li = document.querySelector(`.al-item[data-id="${id}"]`);
    reanimar(li?.querySelector('.al-item-kcal'), 'salta');
    (li?.querySelector(`[data-otra="${sentido}"]`) ?? li?.querySelector('[data-otra]'))?.focus({ preventScroll: true });
    clearTimeout(sinSubir[id]?.reloj);
    sinSubir[id] = {
      una,
      reloj: setTimeout(async () => {
        delete sinSubir[id];
        const cuerpo = a ? { food: e.food, cantidad: total } : { nombre: e.nombre, cantidad: n, ...Object.fromEntries(MACROS.map((k) => [k, Math.round(una[k] * n * 100) / 100])) };
        try { await api('PATCH', `/api/alimentacion/entradas/${id}`, cuerpo); } catch (er) { avisar(er.mensaje); }
        if (!Object.keys(sinSubir).length) cargar();
      }, 450),
    };
  }

  function pintarComidas(cambiaDia) {
    const caja = $('#al-comidas');
    if (cambiaDia) reanimar(caja, 'cambia');
    $$('.al-comida', caja).forEach((sec) => {
      const c = sec.dataset.comida;
      const lista = D.dia.comidas[c];
      const ul = $('[data-items]', sec);
      const firma = lista.map((e) => `${e.id}:${e.kcal}:${e.cantidad}`).join('|');
      if (ul.dataset.firma !== firma) {
        const nuevos = new Set(lista.map((e) => e.id).filter((id) => ul.dataset.firma !== undefined && !ul.querySelector(`[data-id="${id}"]`)));
        suave(sec, () => {
          ul.innerHTML = lista.map(itemHtml).join('');
          nuevos.forEach((id) => reanimar(ul.querySelector(`[data-id="${id}"]`), 'nuevo'));
        });
        ul.dataset.firma = firma;
      }
      const kcal = lista.reduce((s, e) => s + e.kcal, 0);
      const k = $('[data-kcal]', sec);
      k.textContent = kcal ? `${num(kcal)} kcal` : '';
      sec.classList.toggle('vacia', !lista.length);
      $('[data-guardar]', sec).disabled = !lista.length;
    });
  }

  // Menú de cada comida
  document.addEventListener('click', (e) => {
    const m = e.target.closest('[data-menu]');
    $$('[data-menu-lista]').forEach((l) => {
      const abrir = m && l.previousElementSibling === m && l.hidden;
      if (!l.hidden && !abrir) { l.classList.add('sale'); setTimeout(() => { l.hidden = true; l.classList.remove('sale'); }, 160); }
      if (abrir) l.hidden = false;
      l.previousElementSibling.setAttribute('aria-expanded', String(abrir));
    });
  });

  $('#al-comidas').addEventListener('click', async (e) => {
    const sec = e.target.closest('.al-comida');
    if (!sec) return;
    const comida = sec.dataset.comida;
    if (e.target.closest('[data-anadir]')) return abrirAnadir(comida);
    const otra = e.target.closest('[data-otra]');
    if (otra) return otraPorcion(+otra.dataset.de, +otra.dataset.otra);
    const ed = e.target.closest('[data-editar]');
    if (ed) return editar(+ed.dataset.editar);
    if (e.target.closest('[data-repetir]')) {
      try {
        const r = await api('POST', '/api/alimentacion/repetir', { fecha, desde: sumar(fecha, -1), comida });
        await cargar();
        avisar(`${r.copiadas} ${r.copiadas === 1 ? 'alimento copiado' : 'alimentos copiados'}`);
      } catch (er) { avisar(er.mensaje); }
      return;
    }
    if (e.target.closest('[data-guardar]')) abrirGuardar(comida);
  });

  // ---------- Últimos 7 días ----------
  function pintarSemana() {
    const g = $('#al-grafica');
    const meta = { kcal: D.meta.kcal, proteina: D.meta.proteina, agua: D.meta.agua }[ver];
    const valores = D.semana.map((d) => d[ver]);
    const max = Math.max(meta * 1.25, ...valores, 1);
    if (g.children.length !== D.semana.length + 1 || g.dataset.desde !== D.semana[0].fecha) {
      g.innerHTML = `<span class="al-linea-meta"><small></small></span>` + D.semana.map((d, i) => {
        const dia = deTexto(d.fecha);
        return `<button type="button" class="al-barra" data-ir="${d.fecha}" style="--i:${i}">
          <span class="al-barra-pista"><span class="al-barra-valor"></span><i></i></span>
          <span class="al-barra-eti">${d.fecha === D.hoy ? 'Hoy' : dia.toLocaleDateString('es-CO', { weekday: 'short' }).replace('.', '')}<b>${dia.getDate()}</b></span>
        </button>`;
      }).join('');
      g.dataset.desde = D.semana[0].fecha;
    }
    const linea = g.firstElementChild;
    linea.style.setProperty('--m', String(meta / max));
    linea.querySelector('small').textContent = `Meta ${num(meta)}${ver === 'proteina' ? ' g' : ver === 'agua' ? ' vasos' : ''}`;
    requestAnimationFrame(() => {
      [...g.querySelectorAll('.al-barra')].forEach((b, i) => {
        const v = valores[i];
        b.style.setProperty('--h', `${v ? Math.max(3, (v / max) * 100) : 0}%`);
        b.querySelector('.al-barra-valor').textContent = v ? num(v) : '';
        b.classList.toggle('actual', D.semana[i].fecha === fecha);
        b.classList.toggle('enmeta', v > 0 && (ver === 'kcal' ? v >= meta * 0.9 && v <= meta * 1.1 : v >= meta));
        b.classList.toggle('pasado', ver === 'kcal' && v > meta * 1.1);
      });
    });
    $$('[data-ver]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.ver === ver)));

    const conDatos = D.semana.filter((d) => d.registros);
    const prom = (k) => (conDatos.length ? conDatos.reduce((s, d) => s + d[k], 0) / conDatos.length : 0);
    const enMeta = conDatos.filter((d) => d.kcal >= D.meta.kcal * 0.9 && d.kcal <= D.meta.kcal * 1.1).length;
    $('#al-stats').innerHTML = `
      <div><small>Promedio</small><b>${num(prom('kcal'))}</b><span>kcal / día</span></div>
      <div><small>Proteína</small><b>${num(prom('proteina'))}</b><span>g / día</span></div>
      <div><small>En tu meta</small><b>${enMeta}</b><span>de ${conDatos.length || 0} días</span></div>
      <div class="racha"><small>${icono('llama')} Racha</small><b>${D.racha}</b><span>${D.racha === 1 ? 'día' : 'días'}</span></div>`;
  }
  $$('[data-ver]').forEach((b) => b.addEventListener('click', () => { ver = b.dataset.ver; localStorage.setItem('mr-al-ver', ver); pintarSemana(); }));
  $('#al-grafica').addEventListener('click', (e) => { const b = e.target.closest('[data-ir]'); if (b && b.dataset.ir !== fecha) cargar(b.dataset.ir); });

  // ---------- Cambiar de día ----------
  $$('[data-dia]').forEach((b) => b.addEventListener('click', () => {
    const n = +b.dataset.dia;
    const nueva = n === 0 ? D.hoy : sumar(fecha, n);
    if (nueva > D.hoy || nueva === fecha) return;
    cargar(nueva);
  }));

  // ---------- Diálogos ----------
  function abrirDlg(dlg) { dlg.classList.remove('cerrando'); if (!dlg.open) dlg.showModal(); }
  function cerrarDlg(dlg) {
    if (!dlg.open || dlg.classList.contains('cerrando')) return;
    if (quieto.matches) return dlg.close();
    dlg.classList.add('cerrando');
    setTimeout(() => { dlg.close(); dlg.classList.remove('cerrando'); }, 230);
  }
  $$('.al-dlg').forEach((dlg) => {
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrarDlg(dlg); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-cerrar]')) cerrarDlg(dlg); });
  });

  // ---------- Añadir: buscar ----------
  const dlg = $('#al-dlg');
  const q = $('#al-q');
  let comidaActual = 'desayuno';
  let pestana = 'frecuentes';
  let editando = null; // entrada que se está editando
  let elegido = null;  // alimento elegido

  function paso(nombre) {
    $$('.al-paso', dlg).forEach((p) => {
      const si = p.dataset.paso === nombre;
      if (si && p.hidden) { p.hidden = false; reanimar(p, 'entra'); } else if (!si) p.hidden = true;
    });
  }

  function abrirAnadir(comida) {
    comidaActual = comida;
    editando = null;
    $('#al-dlg-titulo').textContent = `Añadir a ${COMIDAS[comida].toLowerCase()}`;
    q.value = '';
    pestana = D.frecuentes.length ? 'frecuentes' : 'favoritos';
    paso('buscar');
    pintarResultados();
    abrirDlg(dlg);
    if (matchMedia('(hover: hover)').matches) setTimeout(() => q.focus(), 60);
  }

  const esFav = (clave) => D.favoritos.includes(clave);
  function porDefecto(a, frec) {
    return frec?.cantidad ?? a.porciones[0]?.cantidad ?? a.base;
  }
  function kcalDe(a, cant) { return Math.round((a.kcal * cant) / a.base); }

  function filaAlimento(a, frec, i) {
    const cant = porDefecto(a, frec);
    return `<li style="--n:${i}"><button type="button" class="al-res" data-alimento="${a.clave}" ${frec ? `data-cant="${cant}"` : ''}>
      <span class="al-res-txt"><strong>${escapar(a.nombre)}${esFav(a.clave) ? `<span class="al-res-fav">${icono('estrella')}</span>` : ''}</strong>
      <small>${escapar(P.texto(a, cant))} · ${num(kcalDe(a, cant))} kcal${a.propio ? ' · propio' : ''}${a.region && a.region !== 'Colombia' ? ` · ${escapar(a.region)}` : ''}</small></span>
      <span class="al-res-mas">${icono('sumar')}</span>
    </button>${a.propio ? `<button type="button" class="al-res-x" data-borrar-alimento="${a.clave}" aria-label="Borrar ${escapar(a.nombre)}">${icono('basura')}</button>` : ''}</li>`;
  }

  function pintarResultados() {
    const ul = $('#al-resultados');
    const texto = normal(q.value.trim());
    $('#al-pestanas').hidden = !!texto;
    $$('[data-pestana]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.pestana === pestana)));
    let html = '';
    if (texto) {
      // "2 tamales", "media arepa" o "200 g de arroz": ya trae cuánto
      const leido = P.leer(texto);
      const cuanto = leido ? new Map(Object.values(alimentos).map((a) => [a, P.calza(a, leido)]).filter((x) => x[1])) : new Map();
      const palabras = texto.split(/\s+/);
      const buscadas = cuanto.size ? leido.palabras : palabras;
      const todos = (cuanto.size ? [...cuanto.keys()] : Object.values(alimentos).filter((a) => palabras.every((p) => P.esta(p, a.buscar))))
        .map((a) => ({ a, lugar: P.lugar(a, buscadas) }))
        .sort((x, y) => (esFav(y.a.clave) - esFav(x.a.clave)) || x.lugar - y.lugar || !!x.a.region - !!y.a.region || x.a.nombre.localeCompare(y.a.nombre))
        .map((x) => x.a);
      const lista = todos.slice(0, 60);
      html = lista.length ? lista.map((a, i) => filaAlimento(a, cuanto.has(a) ? { cantidad: cuanto.get(a) } : null, i)).join('')
          + (todos.length > lista.length ? `<li class="al-res-vacio"><p>Hay ${todos.length - lista.length} más. Escribe otra palabra para encontrarlo.</p></li>` : '')
        : `<li class="al-res-vacio"><p>No encontramos «${escapar(q.value.trim())}». Créalo con los datos de su etiqueta o anótalo con un registro rápido.</p></li>`;
    } else if (pestana === 'frecuentes') {
      const lista = D.frecuentes.filter((f) => alimentos[f.clave]);
      html = lista.length ? lista.map((f, i) => filaAlimento(alimentos[f.clave], f, i)).join('')
        : `<li class="al-res-vacio"><p>Aquí aparecerá lo que más comes. Busca un alimento para empezar.</p></li>`
          + ['huevo', 'arepa', 'arroz', 'pollo', 'banano', 'tinto'].map((k, i) => filaAlimento(catalogo[k], null, i + 1)).join('');
    } else if (pestana === 'favoritos') {
      const lista = D.favoritos.map((k) => alimentos[k]).filter(Boolean);
      html = lista.length ? lista.map((a, i) => filaAlimento(a, null, i)).join('')
        : `<li class="al-res-vacio"><p>Toca la ${icono('estrella')} de un alimento para tenerlo aquí.</p></li>`;
    } else if (pestana === 'guardadas') {
      html = D.guardadas.length ? D.guardadas.map((g, i) => `<li style="--n:${i}"><button type="button" class="al-res" data-usar-guardada="${g.id}">
          <span class="al-res-txt"><strong>${escapar(g.nombre)}</strong><small>${g.items.length} ${g.items.length === 1 ? 'alimento' : 'alimentos'} · ${num(g.kcal)} kcal · ${escapar(g.items.map((x) => x.nombre).join(', '))}</small></span>
          <span class="al-res-mas">${icono('sumar')}</span>
        </button><button type="button" class="al-res-x" data-borrar-guardada="${g.id}" aria-label="Borrar ${escapar(g.nombre)}">${icono('basura')}</button></li>`).join('')
        : `<li class="al-res-vacio"><p>Guarda lo que sueles comer junto (por ejemplo tu desayuno de siempre) desde el menú ${icono('mas')} de cada comida.</p></li>`;
    } else {
      const lista = D.propios;
      html = lista.length ? lista.map((a, i) => filaAlimento(a, null, i)).join('')
        : `<li class="al-res-vacio"><p>Crea alimentos con los datos de su etiqueta.</p><button type="button" data-crear-alimento>${icono('sumar')} Crear alimento</button></li>`;
    }
    suave(ul, () => { ul.innerHTML = html; });
  }
  q.addEventListener('input', pintarResultados);
  q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); $('#al-resultados [data-alimento]')?.click(); } });
  $('#al-pestanas').addEventListener('click', (e) => { const b = e.target.closest('[data-pestana]'); if (b) { pestana = b.dataset.pestana; pintarResultados(); } });

  dlg.addEventListener('click', async (e) => {
    const a = e.target.closest('[data-alimento]');
    if (a) return abrirDetalle(alimentos[a.dataset.alimento], a.dataset.cant ? +a.dataset.cant : null);
    if (e.target.closest('[data-atras]')) { paso('buscar'); if (editando) cerrarDlg(dlg); return; }
    if (e.target.closest('[data-crear-alimento]')) return abrirCrear();
    if (e.target.closest('[data-rapido]')) return abrirRapido(null);
    const ug = e.target.closest('[data-usar-guardada]');
    if (ug) {
      try {
        const r = await api('POST', `/api/alimentacion/guardadas/${ug.dataset.usarGuardada}/usar`, { fecha, comida: comidaActual });
        cerrarDlg(dlg);
        await cargar();
        avisar(`${r.copiadas} ${r.copiadas === 1 ? 'alimento añadido' : 'alimentos añadidos'}`);
      } catch (er) { avisar(er.mensaje); }
      return;
    }
    const bg = e.target.closest('[data-borrar-guardada]');
    if (bg) {
      if (!confirm('¿Borrar esta comida guardada?')) return;
      await api('DELETE', `/api/alimentacion/guardadas/${bg.dataset.borrarGuardada}`).catch((er) => avisar(er.mensaje));
      D.guardadas = D.guardadas.filter((g) => String(g.id) !== bg.dataset.borrarGuardada);
      return pintarResultados();
    }
    const ba = e.target.closest('[data-borrar-alimento]');
    if (ba) {
      if (!confirm('¿Borrar este alimento? Lo que ya registraste con él se queda.')) return;
      await api('DELETE', `/api/alimentacion/alimentos/${ba.dataset.borrarAlimento.slice(1)}`).catch((er) => avisar(er.mensaje));
      D.propios = D.propios.filter((x) => x.clave !== ba.dataset.borrarAlimento);
      D.favoritos = D.favoritos.filter((x) => x !== ba.dataset.borrarAlimento);
      delete alimentos[ba.dataset.borrarAlimento];
      return pintarResultados();
    }
  });

  // ---------- Añadir: cuánto ----------
  const det = $('#al-detalle');
  const cantidad = det.elements.cantidad;
  let medida = null; // en qué se cuenta: { uno: 'tamal', varios: 'tamales', tam: 400 }. null = gramos o ml
  const leerCantidad = () => parseFloat(String(cantidad.value).replace(',', '.')) || 0;
  const totalDetalle = () => (medida ? P.total(leerCantidad(), medida) : leerCantidad());

  let opciones = [];
  function abrirDetalle(a, cant = null, entrada = null) {
    elegido = a;
    editando = entrada;
    det.querySelector('[data-error]').hidden = true;
    det.querySelector('[data-nombre]').textContent = a.nombre;
    det.querySelector('[data-detalle-titulo]').textContent = entrada ? 'Editar' : COMIDAS[comidaActual];
    const inicial = entrada?.cantidad ?? cant ?? porDefecto(a);
    const m = P.medir(a, inicial);
    medida = m?.medida ?? null;
    cantidad.value = +(m?.n ?? inicial).toFixed(2);
    opciones = P.opciones(a);
    det.querySelector('[data-porciones]').innerHTML = [
      ...(a.porciones.length ? opciones : []).map((o, i) => `<button type="button" data-porcion="${i}">${escapar(o.nombre)}<small>${num(o.n * o.medida.tam, 1)} ${a.unidad === 'u' ? '' : a.unidad}</small></button>`),
      ...(a.unidad === 'u' ? [] : [`<button type="button" data-porcion="${a.porciones.length ? 'suelto' : 'cien'}">${a.porciones.length ? (a.unidad === 'g' ? 'En gramos' : 'En mililitros') : `100 ${a.unidad}`}</button>`]),
    ].join('');
    det.querySelector('[data-mover]').hidden = !entrada;
    det.elements.comida.value = entrada?.comida ?? comidaActual;
    det.querySelector('[data-borrar]').hidden = !entrada;
    det.querySelector('[data-guardar-txt]').textContent = entrada ? 'Guardar' : 'Añadir';
    pintarFav();
    pintarVista();
    paso('detalle');
    if (!dlg.open) abrirDlg(dlg);
  }

  function pintarFav() {
    const b = det.querySelector('[data-fav]');
    b.setAttribute('aria-pressed', String(esFav(elegido.clave)));
  }

  function pintarVista() {
    const n = leerCantidad();
    const c = totalDetalle();
    const x = c / elegido.base;
    const kcalUna = medida ? (elegido.kcal * medida.tam) / elegido.base : 0;
    const gramos = elegido.unidad === 'u' ? '' : `${num(c, 1)} ${elegido.unidad}`;
    det.querySelector('[data-unidad]').textContent = medida ? (medida.varios && n > 1 ? medida.varios : medida.uno) : { g: 'gramos', ml: 'mililitros', u: 'unidades' }[elegido.unidad];
    // De dónde sale el total: "2 × 720 kcal · 800 g"
    const cuenta = medida ? [n && n !== 1 ? `${num(n, 2)} × ${num(kcalUna)} kcal` : '', gramos].filter(Boolean).join(' · ') : '';
    const v = { kcal: elegido.kcal * x, proteina: elegido.proteina * x, carbos: elegido.carbos * x, grasa: elegido.grasa * x };
    const pct = metaDia() ? Math.round((v.kcal / metaDia()) * 100) : 0;
    det.querySelector('[data-vista]').innerHTML = `
      <div class="al-vista-kcal"><b>${num(v.kcal)}</b><span>kcal${pct ? ` · ${pct} % de tu día` : ''}</span></div>
      ${cuenta ? `<p class="al-vista-cuenta">${cuenta}</p>` : ''}
      <div class="al-vista-macros">
        <span class="proteina"><b>${num(v.proteina, 1)} g</b>Proteína</span>
        <span class="carbos"><b>${num(v.carbos, 1)} g</b>Carbos</span>
        <span class="grasa"><b>${num(v.grasa, 1)} g</b>Grasa</span>
      </div>`;
    det.querySelectorAll('[data-porcion]').forEach((b) => {
      const o = opciones[b.dataset.porcion];
      b.setAttribute('aria-pressed', String(o ? o.medida === medida && o.n === n : b.dataset.porcion === 'suelto' ? !medida : c === 100));
    });
  }
  cantidad.addEventListener('input', pintarVista);
  det.addEventListener('click', async (e) => {
    const p = e.target.closest('[data-porcion]');
    if (p) {
      const o = opciones[p.dataset.porcion];
      const total = totalDetalle();
      medida = o && p.dataset.porcion !== 'suelto' ? o.medida : null;
      cantidad.value = o ? +o.n.toFixed(2) : p.dataset.porcion === 'cien' ? 100 : +total.toFixed(1) || 100; // en gramos se queda con lo que llevaba
      reanimar(cantidad, 'salta');
      return pintarVista();
    }
    const pc = e.target.closest('[data-paso-cant]');
    if (pc) {
      const c = leerCantidad();
      const sentido = +pc.dataset.pasoCant;
      const salto = c >= 200 ? 50 : c >= 50 ? 10 : 5;
      cantidad.value = medida || elegido.unidad === 'u' ? +P.paso(c, sentido).toFixed(2) : Math.max(salto, +(c + salto * sentido).toFixed(2));
      reanimar(cantidad, 'salta');
      return pintarVista();
    }
    if (e.target.closest('[data-fav]')) {
      try {
        const r = await api('POST', '/api/alimentacion/favoritos', { food: elegido.clave });
        D.favoritos = r.favorito ? [...D.favoritos, elegido.clave] : D.favoritos.filter((k) => k !== elegido.clave);
        pintarFav();
        reanimar(det.querySelector('[data-fav]'), 'pop');
      } catch (er) { avisar(er.mensaje); }
      return;
    }
    if (e.target.closest('[data-borrar]')) return borrar(det);
  });

  det.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!det.reportValidity()) return;
    const boton = det.querySelector('.al-guardar');
    boton.disabled = true;
    const datos = { food: elegido.clave, cantidad: totalDetalle() };
    const dicho = P.texto(elegido, datos.cantidad);
    try {
      if (editando) {
        await api('PATCH', `/api/alimentacion/entradas/${editando.id}`, { ...datos, comida: det.elements.comida.value });
        cerrarDlg(dlg);
        await cargar();
        avisar('Guardado');
      } else {
        await api('POST', '/api/alimentacion/entradas', { ...datos, fecha, comida: comidaActual });
        // Se queda abierto para seguir añadiendo a la misma comida
        await cargar();
        q.value = '';
        paso('buscar');
        pintarResultados();
        avisar(`${elegido.nombre}: ${dicho} · ${num(kcalDe(elegido, datos.cantidad))} kcal`);
      }
    } catch (er) {
      const err = det.querySelector('[data-error]');
      err.textContent = er.mensaje;
      err.hidden = false;
    } finally {
      boton.disabled = false;
    }
  });

  async function borrar(form) {
    if (!editando) return;
    try {
      await api('DELETE', `/api/alimentacion/entradas/${editando.id}`);
      cerrarDlg(dlg);
      const li = document.querySelector(`.al-item[data-id="${editando.id}"]`);
      if (li && !quieto.matches) { li.classList.add('sale'); await new Promise((r) => setTimeout(r, 220)); }
      await cargar();
      avisar('Quitado');
    } catch (er) {
      const err = form.querySelector('[data-error]');
      err.textContent = er.mensaje;
      err.hidden = false;
    }
  }

  function editar(id) {
    const e = Object.values(D.dia.comidas).flat().find((x) => x.id === id);
    if (!e) return;
    comidaActual = e.comida;
    const a = e.food && alimentos[e.food];
    if (a) abrirDetalle(a, null, e);
    else abrirRapido(e);
  }

  // ---------- Registro rápido ----------
  const rap = $('#al-rapido');
  function abrirRapido(entrada) {
    editando = entrada;
    rap.reset();
    rap.querySelector('[data-error]').hidden = true;
    if (entrada) {
      const n = cuantas(entrada)?.n ?? 1;
      const una = (k) => +(entrada[k] / n).toFixed(2);
      rap.elements.nombre.value = entrada.nombre;
      rap.elements.cuantos.value = n;
      rap.elements.kcal.value = una('kcal');
      rap.elements.proteina.value = una('proteina') || '';
      rap.elements.carbos.value = una('carbos') || '';
      rap.elements.grasa.value = una('grasa') || '';
      rap.elements.comida.value = entrada.comida;
    } else if (q.value.trim()) {
      const leido = P.leer(q.value);
      rap.elements.nombre.value = leido && !leido.medida ? q.value.trim().replace(/^\S+\s+/, '').replace(/^./, (c) => c.toUpperCase()) : q.value.trim();
      if (leido && !leido.medida) rap.elements.cuantos.value = leido.n;
    }
    pintarRapido();
    rap.querySelector('[data-mover]').hidden = !entrada;
    rap.querySelector('[data-borrar]').hidden = !entrada;
    rap.querySelector('[data-guardar-txt]').textContent = entrada ? 'Guardar' : 'Añadir';
    paso('rapido');
    if (!dlg.open) abrirDlg(dlg);
  }
  /** "Calorías de cada uno" y el total, solo si es más de uno */
  function pintarRapido() {
    const n = +rap.elements.cuantos.value || 0;
    const varios = n > 0 && n !== 1;
    rap.querySelector('[data-eti-kcal]').textContent = varios ? 'Calorías de cada uno' : 'Calorías';
    const t = rap.querySelector('[data-total-rapido]');
    if (varios) t.innerHTML = `${num(n, 2)} × ${num(rap.elements.kcal.value)} = <b>${num(n * rap.elements.kcal.value)} kcal</b>`;
    poner(t, varios && +rap.elements.kcal.value > 0);
  }
  rap.addEventListener('input', pintarRapido);
  rap.addEventListener('click', (e) => {
    if (e.target.closest('[data-borrar]')) return borrar(rap);
    const b = e.target.closest('[data-paso-rapido]');
    if (!b) return;
    rap.elements.cuantos.value = P.paso(+rap.elements.cuantos.value || 1, +b.dataset.pasoRapido);
    reanimar(rap.elements.cuantos, 'salta');
    pintarRapido();
  });
  rap.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!rap.reportValidity()) return;
    const cuantos = +rap.elements.cuantos.value;
    const n = (k) => (rap.elements[k].value === '' ? null : +(rap.elements[k].value * cuantos).toFixed(2));
    const datos = { nombre: rap.elements.nombre.value, cantidad: cuantos === 1 ? null : cuantos, kcal: n('kcal'), proteina: n('proteina'), carbos: n('carbos'), grasa: n('grasa') };
    try {
      if (editando) await api('PATCH', `/api/alimentacion/entradas/${editando.id}`, { ...datos, comida: rap.elements.comida.value });
      else await api('POST', '/api/alimentacion/entradas', { ...datos, fecha, comida: comidaActual });
      cerrarDlg(dlg);
      await cargar();
      avisar(editando ? 'Guardado' : 'Añadido');
    } catch (er) {
      const err = rap.querySelector('[data-error]');
      err.textContent = er.mensaje;
      err.hidden = false;
    }
  });

  // ---------- Crear alimento ----------
  const crear = $('#al-crear');
  function abrirCrear() {
    crear.reset();
    crear.querySelector('[data-error]').hidden = true;
    if (q.value.trim()) crear.elements.nombre.value = q.value.trim();
    crear.querySelector('[data-unidad-crear]').textContent = 'g';
    paso('crear');
  }
  crear.elements.unidad.addEventListener('change', () => {
    const u = crear.elements.unidad.value;
    crear.elements.base.value = u === 'u' ? 1 : 100;
    crear.querySelector('[data-unidad-crear]').textContent = u === 'u' ? 'unid.' : u;
  });
  crear.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!crear.reportValidity()) return;
    const el = crear.elements;
    const n = (k) => (el[k].value === '' ? null : +el[k].value);
    try {
      const a = await api('POST', '/api/alimentacion/alimentos', {
        nombre: el.nombre.value, unidad: el.unidad.value, base: n('base'), kcal: n('kcal'),
        proteina: n('proteina'), carbos: n('carbos'), grasa: n('grasa'),
        porcion: el.porcion.value || null, porcion_cantidad: el.porcion.value ? n('porcion_cantidad') : null,
      });
      D.propios.push(a);
      alimentos[a.clave] = a;
      abrirDetalle(a);
    } catch (er) {
      const err = crear.querySelector('[data-error]');
      err.textContent = er.mensaje;
      err.hidden = false;
    }
  });

  // ---------- Guardar comida ----------
  const dlgG = $('#al-dlg-guardar');
  const formG = $('#al-form-guardar');
  let comidaGuardar = null;
  function abrirGuardar(comida) {
    comidaGuardar = comida;
    formG.reset();
    formG.querySelector('[data-error]').hidden = true;
    const lista = D.dia.comidas[comida];
    formG.querySelector('[data-guardar-resumen]').textContent = `${lista.map((e) => e.nombre).join(', ')} · ${num(lista.reduce((s, e) => s + e.kcal, 0))} kcal. La podrás añadir de un toque desde «Mis comidas».`;
    formG.elements.nombre.value = `${COMIDAS[comida]} de siempre`;
    abrirDlg(dlgG);
  }
  formG.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formG.reportValidity()) return;
    try {
      const g = await api('POST', '/api/alimentacion/guardadas', { nombre: formG.elements.nombre.value, fecha, comida: comidaGuardar });
      D.guardadas.push(g);
      cerrarDlg(dlgG);
      avisar('Comida guardada');
    } catch (er) {
      const err = formG.querySelector('[data-error]');
      err.textContent = er.mensaje;
      err.hidden = false;
    }
  });

  // ---------- Mi meta ----------
  const dlgM = $('#al-dlg-meta');
  const formM = $('#al-form-meta');
  const switches = {};

  function abrirMeta() {
    const p = D.perfil;
    const m = D.meta;
    const el = formM.elements;
    formM.querySelector('[data-error]').hidden = true;
    $$('input[name="sexo"]', formM).forEach((r) => { r.checked = r.value === p.sexo; });
    el.nacimiento.value = p.nacimiento || '';
    el.altura.value = p.altura || '';
    el.peso.value = p.peso || '';
    $$('input[name="actividad"]', formM).forEach((r) => { r.checked = r.value === p.actividad; });
    $$('input[name="objetivo"]', formM).forEach((r) => { r.checked = r.value === p.objetivo; });
    ['kcal', 'proteina', 'carbos', 'grasa', 'agua'].forEach((k) => { el[k].value = m.manual[k] ? m[k] : ''; });
    el.vaso_ml.value = String(m.vaso_ml);
    formM.querySelector('.al-mano').open = Object.values(m.manual).some(Boolean);
    switches.ejercicio = D.ajustes.ejercicio;
    switches.aviso_agua = D.ajustes.aviso_agua;
    el.aviso_horas.value = String(D.ajustes.aviso_horas);
    el.aviso_desde.value = String(D.ajustes.aviso_desde);
    el.aviso_hasta.value = String(D.ajustes.aviso_hasta);
    pintarSwitches(false);
    calcular();
    abrirDlg(dlgM);
  }
  $$('[data-abrir-meta]').forEach((b) => b.addEventListener('click', abrirMeta));

  function pintarSwitches(animar = true) {
    $$('[data-switch]', formM).forEach((b) => b.setAttribute('aria-checked', String(!!switches[b.dataset.switch])));
    const panel = formM.querySelector('[data-aviso-agua]');
    animar ? poner(panel, switches.aviso_agua) : (panel.hidden = !switches.aviso_agua);
    formM.querySelector('[data-aviso-agua-nota]').innerHTML = switches.aviso_agua && !D.ajustes.push
      ? 'Activa las notificaciones en <a href="/app/recordatorios">Recordatorios</a> para recibirlo.'
      : 'Solo si vas atrasado con tus vasos.';
  }
  formM.addEventListener('click', (e) => {
    const s = e.target.closest('[data-switch]');
    if (s) { switches[s.dataset.switch] = !switches[s.dataset.switch]; pintarSwitches(); calcular(); }
  });

  // Lo mismo que App\Support\Comidas::meta, para ver el resultado mientras se cambian los datos
  function calcular() {
    const el = formM.elements;
    const sexo = formM.querySelector('input[name="sexo"]:checked')?.value;
    const actividad = formM.querySelector('input[name="actividad"]:checked')?.value || 'sentado';
    let objetivo = formM.querySelector('input[name="objetivo"]:checked')?.value || 'mantener';
    const kg = parseFloat(String(el.peso.value).replace(',', '.'));
    const cm = +el.altura.value;
    let edad = null;
    if (el.nacimiento.value) {
      const n = deTexto(el.nacimiento.value);
      const h = deTexto(D.hoy);
      edad = h.getFullYear() - n.getFullYear() - (h < new Date(h.getFullYear(), n.getMonth(), n.getDate()) ? 1 : 0);
    }
    const caja = $('#al-resultado');
    if (!sexo || !kg || !cm || !edad) {
      caja.innerHTML = `<p class="al-ayuda">${icono('info')} Completa sexo, nacimiento, altura y peso para calcular tu meta. Mientras tanto usamos 2.000 kcal.</p>`;
      return;
    }
    const menor = edad < 18;
    let nota = '';
    if (menor && objetivo === 'bajar') { objetivo = 'mantener'; nota = 'Como estás creciendo, la meta no baja de lo que gastas. Para bajar de peso, consulta con un profesional.'; }
    const bmr = 10 * kg + 6.25 * cm - 5 * edad + (sexo === 'mujer' ? -161 : 5);
    const gasto = bmr * DATOS.actividad[actividad];
    let kcal = Math.max(gasto * { bajar: 0.8, mantener: 1, subir: 1.1 }[objetivo], sexo === 'mujer' ? 1200 : 1500);
    kcal = Math.round(kcal / 10) * 10;
    const manualK = +el.kcal.value || null;
    const k = manualK || kcal;
    const prot = +el.proteina.value || Math.round(kg * (menor ? 1.2 : { bajar: 2, mantener: 1.6, subir: 1.8 }[objetivo]));
    const grasa = +el.grasa.value || Math.round((k * 0.27) / 9);
    const carbos = +el.carbos.value || Math.max(0, Math.round((k - prot * 4 - grasa * 9) / 4));
    const agua = +el.agua.value || Math.min(16, Math.max(6, Math.round((kg * 35) / +el.vaso_ml.value)));
    const diff = Math.round(kcal - gasto);
    caja.innerHTML = `
      <div class="al-resultado-kcal"><small>Tu meta diaria</small><b>${num(k)}</b><span>kcal${manualK ? ' (a mano)' : ''}</span></div>
      <div class="al-resultado-macros">
        <span class="proteina"><b>${num(prot)} g</b>Proteína</span>
        <span class="carbos"><b>${num(carbos)} g</b>Carbos</span>
        <span class="grasa"><b>${num(grasa)} g</b>Grasa</span>
        <span class="agua"><b>${agua}</b>Vasos</span>
      </div>
      <p class="al-ayuda">Gastas unas <b>${num(gasto)} kcal</b> al día sin ejercicio${diff ? `; la meta ${diff < 0 ? 'quita' : 'suma'} ${num(Math.abs(diff))} para ${objetivo === 'bajar' ? 'bajar de peso' : 'subir'}` : ''}.${switches.ejercicio ? ' Lo que quemes en Deporte y Gym se suma.' : ''}</p>
      ${nota ? `<p class="al-nota">${icono('info')} ${nota}</p>` : ''}`;
  }
  formM.addEventListener('input', calcular);
  formM.addEventListener('change', calcular);

  formM.addEventListener('submit', async (e) => {
    e.preventDefault();
    const el = formM.elements;
    const n = (k) => (el[k].value === '' ? null : +el[k].value);
    const datos = {
      actividad: formM.querySelector('input[name="actividad"]:checked')?.value || 'sentado',
      objetivo: formM.querySelector('input[name="objetivo"]:checked')?.value || 'mantener',
      kcal: n('kcal'), proteina: n('proteina'), carbos: n('carbos'), grasa: n('grasa'), agua: n('agua'),
      vaso_ml: +el.vaso_ml.value, ejercicio: !!switches.ejercicio, aviso_agua: !!switches.aviso_agua,
      aviso_horas: +el.aviso_horas.value, aviso_desde: +el.aviso_desde.value, aviso_hasta: +el.aviso_hasta.value,
    };
    const sexo = formM.querySelector('input[name="sexo"]:checked')?.value;
    if (sexo) datos.sexo = sexo;
    if (el.nacimiento.value) datos.nacimiento = el.nacimiento.value;
    if (el.altura.value) datos.altura = +el.altura.value;
    if (el.peso.value) datos.peso = el.peso.value;
    const boton = formM.querySelector('.al-guardar');
    boton.disabled = true;
    try {
      await api('PATCH', '/api/alimentacion/ajustes', datos);
      cerrarDlg(dlgM);
      await cargar();
      avisar('Meta guardada');
    } catch (er) {
      const err = formM.querySelector('[data-error]');
      err.textContent = er.mensaje;
      err.hidden = false;
    } finally {
      boton.disabled = false;
    }
  });

  addEventListener('mr-sincronizado', () => cargar()); // se subió lo hecho sin internet (sin-red.js)
  cargar();
})();
