// Deporte: resumen de la semana, gráfica, metas, mejores marcas, historial, registrar/editar
// sesiones (entrenos y partidos, hechos o agendados) y cronómetro en vivo con vueltas.
(() => {
  const DATOS = JSON.parse(document.getElementById('datos-dp').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const $ = (s, r = document) => r.querySelector(s);
  const dos = (n) => String(n).padStart(2, '0');
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const num = (n, dec = 1) => Number(n).toLocaleString('es-CO', { maximumFractionDigits: dec });
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const COLOR = { distancia: '#6fd6ff', equipo: '#7fe0a8', generico: '#c3a6ff' };
  const RESULTADO = { ganado: 'Ganado', empate: 'Empate', perdido: 'Perdido' };

  let D = null; // datos del servidor
  let deportes = {};
  let filtro = '';
  let metrica = localStorage.getItem('mr-dp-metrica') || 'segundos';
  let primeraVez = true;

  // ---------- Formatos ----------
  const hoy = () => { const d = MRZona.ahora(); return `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`; };
  const deTexto = (v) => { const [a, m, d] = v.split('-').map(Number); return new Date(a, m - 1, d); };
  const sumar = (v, n) => { const d = deTexto(v); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`; };
  function reloj(s) {
    s = Math.round(s);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    return h ? `${h}:${dos(m)}:${dos(s % 60)}` : `${m}:${dos(s % 60)}`;
  }
  function largo(s) {
    const h = Math.floor(s / 3600);
    const m = Math.round((s % 3600) / 60);
    if (!h) return `${m} min`;
    return m ? `${h} h ${m} min` : `${h} h`;
  }
  const distancia = (m, medida) => (medida === 'ritmo100' || m < 1000 ? `${num(m, 0)} m` : `${num(m / 1000, 2)} km`);
  function ritmo(s, m, medida) {
    if (!s || !m) return '';
    if (medida === 'velocidad') return `${num(m / 1000 / (s / 3600), 1)} km/h`;
    if (medida === 'ritmo100') return `${reloj(s / (m / 100))} /100 m`;
    return `${reloj(s / (m / 1000))} /km`;
  }
  const hora12 = (v) => { if (!v) return ''; const [h, m] = v.split(':').map(Number); return `${h % 12 || 12}:${dos(m)} ${h >= 12 ? 'p. m.' : 'a. m.'}`; };
  // Calorías: MET × kg × horas (mismas fórmulas que App\Support\Deportes)
  function met(sport, s, m) {
    const d = dep(sport);
    const base = d?.met ?? 5;
    if (!m || s < 60) return base;
    const mMin = m / (s / 60);
    const kmh = mMin * 0.06;
    if (sport === 'correr') return (0.2 * Math.min(Math.max(mMin, 100), 420) + 3.5) / 3.5;
    if (sport === 'caminar') return kmh > 8 ? (0.2 * mMin + 3.5) / 3.5 : (0.1 * Math.max(mMin, 40) + 3.5) / 3.5;
    if (sport === 'bici') return kmh < 16 ? 4 : kmh < 19 ? 6.8 : kmh < 22 ? 8 : kmh < 25 ? 10 : kmh < 30 ? 12 : 15.8;
    if (sport === 'natacion') return mMin < 30 ? 5.8 : mMin < 45 ? 8.3 : 9.8;
    return base;
  }
  const kcal = (sport, s, m) => (s ? Math.round(met(sport, s, m) * (D?.peso?.kg || 70) * s / 3600) : 0);

  function fechaRel(f) {
    const h = hoy();
    if (f === h) return 'Hoy';
    if (f === sumar(h, -1)) return 'Ayer';
    if (f === sumar(h, 1)) return 'Mañana';
    const d = deTexto(f);
    return d.toLocaleDateString('es-CO', { weekday: 'short', day: 'numeric', month: 'short', ...(d.getFullYear() !== MRZona.ahora().getFullYear() ? { year: 'numeric' } : {}) }).replace(/\./g, '');
  }
  const dep = (clave) => deportes[clave] || { nombre: 'Deporte', tipo: 'generico', icono: 'rayo', medida: null };
  const nombreSesion = (s) => s.title || (s.partido && s.rival ? `${dep(s.sport).nombre} vs ${s.rival}` : dep(s.sport).nombre);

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

  // ---------- Animaciones suaves (todo lo que cambia se ajusta sin saltos) ----------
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
  const reanimar = (el, clase) => { el.classList.remove(clase); void el.offsetWidth; el.classList.add(clase); };
  const poner = (el, si) => (window.MRDespliegue ? MRDespliegue.poner(el, si) : (el.hidden = !si));

  // ---------- Cargar ----------
  async function cargar() {
    if (!D) pintarEsqueleto();
    try {
      D = await api('GET', '/api/deporte');
    } catch {
      $('#dp-historial').innerHTML = '<p class="dp-vacio">No se pudo cargar. Revisa tu conexión.</p>';
      return;
    }
    deportes = Object.fromEntries(D.deportes.map((d) => [d.clave, d]));
    pintar();
    if (primeraVez) {
      primeraVez = false;
      document.querySelector('.dp').classList.add('lista');
      // Viene del calendario: abrir esa sesión
      const id = +new URLSearchParams(location.search).get('sesion');
      const s = id && [...D.sesiones, ...D.planeadas].find((x) => x.id === id);
      if (s) abrirSesion(s);
    }
  }

  function pintarEsqueleto() {
    $('#dp-cifras').innerHTML = '<div class="dp-cifra cargando"></div>'.repeat(4);
    $('#dp-historial').innerHTML = '<div class="dp-cargando"></div><div class="dp-cargando"></div>';
  }

  function pintar() {
    pintarCifras();
    pintarGrafica();
    suave($('.dp-metas'), pintarMetas);
    pintarProximos();
    suave($('.dp-marcas-caja'), pintarMarcas);
    pintarFiltros();
    suave($('.dp-historial'), pintarHistorial);
  }

  // ---------- Esta semana ----------
  function pintarCifras() {
    const [antes, ahora] = D.semanas.slice(-2);
    const cambio = (a, b, fmt) => {
      const dif = a - b;
      if (!b && !a) return '<small>Empieza esta semana</small>';
      if (!dif) return '<small>Igual que la semana pasada</small>';
      return `<small class="${dif > 0 ? 'sube' : 'baja'}">${dif > 0 ? '↑' : '↓'} ${fmt(Math.abs(dif))} vs. semana pasada</small>`;
    };
    $('#dp-cifras').innerHTML = `
      <div class="dp-cifra" style="--n:0"><span class="dp-cifra-eti">${icono('rayo')} Sesiones</span><strong>${ahora.sesiones}</strong>${cambio(ahora.sesiones, antes.sesiones, (x) => x)}</div>
      <div class="dp-cifra" style="--n:1"><span class="dp-cifra-eti">${icono('reloj')} Tiempo</span><strong>${ahora.segundos ? largo(ahora.segundos) : '0 min'}</strong>${cambio(ahora.segundos, antes.segundos, largo)}</div>
      <div class="dp-cifra" style="--n:2"><span class="dp-cifra-eti">${icono('correr')} Distancia</span><strong>${num(ahora.metros / 1000, 1)} <em>km</em></strong>${cambio(ahora.metros, antes.metros, (x) => `${num(x / 1000, 1)} km`)}</div>
      <div class="dp-cifra kcal" style="--n:3"><span class="dp-cifra-eti">${icono('llama')} Calorías</span><strong>${num(ahora.calorias)} <em>kcal</em></strong>${cambio(ahora.calorias, antes.calorias, (x) => `${num(x)} kcal`)}</div>`;
    const partes = [`${ahora.sesiones} ${ahora.sesiones === 1 ? 'sesión' : 'sesiones'} esta semana`];
    if (ahora.segundos) partes.push(largo(ahora.segundos));
    if (ahora.metros) partes.push(`${num(ahora.metros / 1000, 1)} km`);
    if (ahora.calorias) partes.push(`${num(ahora.calorias)} kcal`);
    const racha = rachaSemanas();
    if (racha > 1) partes.push(`${racha} semanas seguidas activo`);
    $('#dp-resumen').textContent = partes.join(' · ');
  }

  // Semanas seguidas con al menos una sesión (contando la actual si ya tiene)
  function rachaSemanas() {
    const s = [...D.semanas].reverse();
    let n = 0;
    for (let i = 0; i < s.length; i++) {
      if (s[i].sesiones) n++;
      else if (i > 0) break;
    }
    return n;
  }

  // ---------- Gráfica ----------
  function pintarGrafica() {
    const g = $('#dp-grafica');
    const valores = D.semanas.map((s) => s[metrica] ?? 0);
    const max = Math.max(...valores, { sesiones: 3, metros: 5000, calorias: 1000 }[metrica] ?? 3600);
    const fmt = (v) => (metrica === 'segundos' ? (v ? largo(v) : '0') : metrica === 'metros' ? num(v / 1000, 1) : num(v));
    if (g.children.length !== D.semanas.length) {
      g.innerHTML = D.semanas.map((s, i) => {
        const d = deTexto(s.inicio);
        return `<div class="dp-barra ${i === D.semanas.length - 1 ? 'actual' : ''}" style="--i:${i}">
          <span class="dp-barra-valor"></span>
          <span class="dp-barra-pista"><i></i></span>
          <span class="dp-barra-eti">${i === D.semanas.length - 1 ? 'Esta' : `${d.getDate()} ${d.toLocaleDateString('es-CO', { month: 'short' }).replace('.', '')}`}</span>
        </div>`;
      }).join('');
    }
    // Las barras crecen desde cero la primera vez y luego se ajustan con suavidad
    requestAnimationFrame(() => {
      [...g.children].forEach((b, i) => {
        b.style.setProperty('--h', `${Math.max(valores[i] ? 4 : 0, (valores[i] / max) * 100)}%`);
        b.querySelector('.dp-barra-valor').textContent = valores[i] ? fmt(valores[i]) : '';
      });
    });
    document.querySelectorAll('[data-metrica]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.metrica === metrica)));
  }
  document.querySelectorAll('[data-metrica]').forEach((b) => b.addEventListener('click', () => {
    metrica = b.dataset.metrica;
    localStorage.setItem('mr-dp-metrica', metrica);
    if (D) pintarGrafica();
  }));

  // ---------- Metas ----------
  function pintarMetas() {
    const ul = $('#dp-metas');
    if (!D.metas.length) {
      ul.innerHTML = `<li class="dp-vacio dp-vacio-meta">${icono('trofeo')}<span>Ponte una meta para la semana: por ejemplo <b>3 sesiones</b>, <b>20 km</b> o <b>2.000 kcal</b>.</span></li>`;
      return;
    }
    ul.innerHTML = D.metas.map((m, i) => {
      const p = Math.min(100, (m.lleva / m.meta) * 100);
      const lista = m.lleva >= m.meta;
      const quien = m.sport ? dep(m.sport).nombre : 'Todo';
      const unidad = { sesiones: m.meta === 1 ? 'sesión' : 'sesiones', minutos: 'min', km: 'km', kcal: 'kcal' }[m.metrica];
      return `<li class="dp-meta ${lista ? 'cumplida' : ''}" style="--p:0%;--meta-p:${p}%;--n:${i}">
        <div class="dp-meta-fila">
          <span class="dp-meta-quien">${icono(m.sport ? dep(m.sport).icono : 'rayo')} ${escapar(quien)}</span>
          <span class="dp-meta-num"><b>${num(m.lleva)}</b> / ${num(m.meta)} ${unidad}</span>
          <button type="button" class="dp-meta-x" data-borrar-meta="${m.id}" aria-label="Quitar meta">${icono('cerrar')}</button>
        </div>
        <div class="dp-meta-barra"><i></i></div>
        ${lista ? `<span class="dp-meta-ok">${icono('chulo')} ¡Cumplida!</span>` : ''}
      </li>`;
    }).join('');
    // La barra se llena con animación
    requestAnimationFrame(() => requestAnimationFrame(() => ul.querySelectorAll('.dp-meta').forEach((li) => li.style.setProperty('--p', li.style.getPropertyValue('--meta-p')))));
  }

  // ---------- Agendados ----------
  function pintarProximos() {
    const caja = $('#dp-proximos-caja');
    const ul = $('#dp-proximos');
    if (!D.planeadas.length) { if (!caja.hidden) poner(caja, false); return; }
    const h = hoy();
    ul.innerHTML = D.planeadas.map((s, i) => {
      const d = dep(s.sport);
      const paso = s.fecha < h;
      return `<li class="dp-item plan ${paso ? 'paso' : ''}" style="--c:${COLOR[d.tipo]};--n:${i}">
        <button type="button" data-sesion="${s.id}">
          <span class="dp-item-icono">${icono(d.icono)}</span>
          <span class="dp-item-txt"><strong>${escapar(nombreSesion(s))}</strong>
            <span class="dp-item-meta"><span>${icono('calendario')}${fechaRel(s.fecha)}${s.hora ? ` · ${hora12(s.hora)}` : ''}</span>${s.aviso !== null ? `<span>${icono('campana')}${escapar(DATOS.avisos[s.aviso] || '')}</span>` : ''}</span>
          </span>
          ${paso ? '<span class="dp-anotar">¿Cómo te fue?</span>' : `<span class="dp-pill">${s.partido ? 'Partido' : 'Agendado'}</span>`}
        </button>
      </li>`;
    }).join('');
    if (caja.hidden) poner(caja, true);
  }

  // ---------- Mejores marcas ----------
  function pintarMarcas() {
    const c = $('#dp-marcas');
    if (!D.marcas.length) {
      c.innerHTML = `<p class="dp-vacio">Registra tus sesiones y aquí aparecerán tus récords: tu 5 km más rápido, tu partido con más goles, tu sesión más larga…</p>`;
      return;
    }
    const recientes = sumar(hoy(), -7);
    const orden = [...D.marcas].sort((a, b) => b.fecha.localeCompare(a.fecha));
    c.innerHTML = orden.map((m, i) => {
      const d = dep(m.sport);
      return `<button type="button" class="dp-marca" data-sesion="${m.sesion}" style="--c:${COLOR[d.tipo]};--n:${i}">
        ${m.fecha >= recientes ? '<span class="dp-marca-nueva">Nueva</span>' : ''}
        <span class="dp-marca-icono">${icono(d.icono)}</span>
        <span class="dp-marca-titulo">${escapar(m.titulo)}</span>
        <strong class="dp-marca-valor">${escapar(m.valor)}</strong>
        <span class="dp-marca-fecha">${fechaRel(m.fecha)}</span>
      </button>`;
    }).join('');
  }

  // ---------- Historial ----------
  function pintarFiltros() {
    const usados = [...new Set(D.sesiones.map((s) => s.sport))];
    if (filtro && !usados.includes(filtro)) filtro = '';
    $('#dp-filtros').innerHTML = usados.length < 2 ? '' : [['', 'Todos'], ...usados.map((k) => [k, dep(k).nombre])]
      .map(([k, n]) => `<button type="button" data-filtro="${k}" aria-pressed="${filtro === k}">${k ? icono(dep(k).icono) : ''}${escapar(n)}</button>`).join('');
  }

  function itemSesion(s, i) {
    const d = dep(s.sport);
    const meta = [`<span>${fechaRel(s.fecha)}${s.hora ? ` · ${hora12(s.hora)}` : ''}</span>`];
    if (s.duracion) meta.push(`<span>${icono('reloj')}${reloj(s.duracion)}</span>`);
    if (s.distancia) meta.push(`<span>${icono('correr')}${distancia(s.distancia, d.medida)}</span>`);
    if (s.duracion && s.distancia) meta.push(`<span>${icono('rayo')}${ritmo(s.duracion, s.distancia, d.medida)}</span>`);
    if (s.calorias) meta.push(`<span class="dp-item-kcal">${icono('llama')}${num(s.calorias)} kcal</span>`);
    if (s.goles) meta.push(`<span>${icono('balon')}${s.goles} ${s.goles === 1 ? 'gol' : 'goles'}</span>`);
    if (s.asistencias) meta.push(`<span>${s.asistencias} asist.</span>`);
    if (s.vueltas?.length) meta.push(`<span>${icono('repetir')}${s.vueltas.length} vueltas</span>`);
    const record = D.marcas.some((m) => m.sesion === s.id);
    const res = s.resultado ? `<span class="dp-res ${s.resultado}">${RESULTADO[s.resultado]} ${s.a_favor}–${s.en_contra}</span>` : '';
    return `<li class="dp-item" style="--c:${COLOR[d.tipo]};--n:${i}">
      <button type="button" data-sesion="${s.id}">
        <span class="dp-item-icono">${icono(d.icono)}</span>
        <span class="dp-item-txt">
          <strong>${escapar(nombreSesion(s))}${record ? `<span class="dp-copa" title="Tiene una mejor marca">${icono('trofeo')}</span>` : ''}</strong>
          <span class="dp-item-meta">${meta.join('')}</span>
          ${s.notas ? `<span class="dp-item-nota">${escapar(s.notas)}</span>` : ''}
        </span>
        ${res}
      </button>
    </li>`;
  }

  function pintarHistorial() {
    const c = $('#dp-historial');
    const lista = D.sesiones.filter((s) => !filtro || s.sport === filtro);
    if (!lista.length) {
      c.innerHTML = `<div class="dp-vacio dp-vacio-grande">
        <span class="dp-vacio-icono">${icono('correr')}</span>
        <p><strong>Aún no hay sesiones</strong>Dale a <b>Empezar sesión</b> para cronometrar, o <b>Registrar</b> si ya la hiciste.</p>
      </div>`;
      return;
    }
    // Por mes, con sus totales
    const meses = new Map();
    lista.forEach((s) => { const k = s.fecha.slice(0, 7); if (!meses.has(k)) meses.set(k, []); meses.get(k).push(s); });
    let n = 0;
    c.innerHTML = [...meses].map(([k, ss]) => {
      const d = deTexto(`${k}-01`);
      const seg = ss.reduce((a, s) => a + (s.duracion || 0), 0);
      const m = ss.reduce((a, s) => a + (s.distancia || 0), 0);
      return `<section class="dp-mes">
        <h3><span>${d.toLocaleDateString('es-CO', { month: 'long', year: 'numeric' })}</span><small>${ss.length} ${ss.length === 1 ? 'sesión' : 'sesiones'}${seg ? ` · ${largo(seg)}` : ''}${m ? ` · ${num(m / 1000, 1)} km` : ''}</small></h3>
        <ul class="dp-lista">${ss.map((s) => itemSesion(s, n++)).join('')}</ul>
      </section>`;
    }).join('');
  }

  document.addEventListener('click', (e) => {
    const f = e.target.closest('[data-filtro]');
    if (f) {
      filtro = f.dataset.filtro;
      pintarFiltros();
      suave($('.dp-historial'), pintarHistorial);
      reanimar($('#dp-historial'), 'cambia');
      return;
    }
    const s = e.target.closest('[data-sesion]');
    if (s && D) {
      const ses = [...D.sesiones, ...D.planeadas].find((x) => x.id === +s.dataset.sesion);
      // Un agendado que ya pasó: se abre para anotar cómo te fue
      if (ses) abrirSesion(ses, ses.plan && ses.fecha < hoy() ? { plan: false } : {});
      return;
    }
    if (e.target.closest('[data-registrar]')) return abrirSesion(null);
    if (e.target.closest('[data-nueva-meta]')) return abrirMeta();
    const bm = e.target.closest('[data-borrar-meta]');
    if (bm) {
      if (!confirm('¿Quitar esta meta?')) return;
      api('DELETE', `/api/deporte/metas/${bm.dataset.borrarMeta}`).then(cargar).catch((er) => alert(er.mensaje));
    }
  });

  // ---------- Diálogos (abren y cierran con animación) ----------
  function abrirDlg(dlg) { dlg.classList.remove('cerrando'); dlg.showModal(); }
  function cerrarDlg(dlg) {
    if (!dlg.open || dlg.classList.contains('cerrando')) return;
    if (quieto.matches) return dlg.close();
    dlg.classList.add('cerrando');
    const listo = () => { dlg.classList.remove('cerrando'); dlg.close(); };
    dlg.addEventListener('animationend', listo, { once: true });
    setTimeout(() => { if (dlg.classList.contains('cerrando')) listo(); }, 400);
  }
  document.querySelectorAll('.dp-dlg').forEach((dlg) => {
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrarDlg(dlg); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-cerrar]')) cerrarDlg(dlg); });
  });

  // ---------- Registrar / editar sesión ----------
  const dlg = $('#dp-dlg');
  const form = $('#dp-form');
  const campo = (n) => form.elements[n];
  let editando = null;
  let vueltas = [];
  let desdeCrono = false;
  let plan = false;
  let partido = true;

  const tipoElegido = () => dep(form.querySelector('input[name="sport"]:checked')?.value).tipo;
  const medidaElegida = () => dep(form.querySelector('input[name="sport"]:checked')?.value).medida;

  function pintarDeportes(elegido) {
    $('#dp-deportes-lista').innerHTML = D.deportes.map((d) => `
      <label class="dp-dep" style="--c:${COLOR[d.tipo]}">
        <input type="radio" name="sport" value="${d.clave}" ${d.clave === elegido ? 'checked' : ''}>
        <span>${icono(d.icono)}${escapar(d.nombre)}</span>
        ${d.propio ? `<button type="button" class="dp-dep-x" data-borrar-deporte="${d.clave}" aria-label="Borrar ${escapar(d.nombre)}">${icono('cerrar')}</button>` : ''}
      </label>`).join('') + `<button type="button" class="dp-dep dp-dep-otro" data-nuevo-deporte><span>${icono('sumar')}Otro</span></button>`;
  }

  // Muestra solo lo que aplica al deporte y a si ya se hizo o se agenda (animar = con despliegue)
  function visibles(animar = true) {
    const tipo = tipoElegido();
    const ver = (sel, si) => form.querySelectorAll(sel).forEach((el) => (animar ? poner(el, si) : (el.hidden = !si)));
    ver('[data-solo="equipo"]', tipo === 'equipo');
    ver('[data-solo="distancia"]', tipo === 'distancia' && !plan);
    ver('[data-solo-plan]', plan);
    form.querySelectorAll('[data-solo-hecho]').forEach((el) => {
      const si = !plan && (!el.hasAttribute('data-solo-partido') || partido);
      animar ? poner(el, si) : (el.hidden = !si);
    });
    form.querySelectorAll('[data-solo-partido]:not([data-solo-hecho])').forEach((el) => (animar ? poner(el, partido) : (el.hidden = !partido)));
    form.querySelectorAll('[data-plan]').forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.plan === '1') === plan)));
    form.querySelectorAll('[data-partido]').forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.partido === '1') === partido)));
    $('[data-unidad]', form).textContent = medidaElegida() === 'ritmo100' ? 'm' : 'km';
    campo('distancia').step = medidaElegida() === 'ritmo100' ? '25' : '0.01';
    campo('title').placeholder = tipo === 'equipo' ? (partido ? 'Ej: Final del torneo' : 'Ej: Entreno de definición') : tipo === 'distancia' ? 'Ej: Fondo largo' : 'Ej: Sparring';
    $('#dp-dlg-titulo').textContent = editando ? (plan ? 'Editar agendado' : 'Editar sesión') : plan ? 'Agendar' : 'Registrar sesión';
    pintarRitmo();
    pintarKcal();
    const v = form.querySelector('[data-vueltas]');
    v.hidden = plan || !vueltas.length;
  }

  const segundos = () => (+campo('dur_h').value || 0) * 3600 + (+campo('dur_m').value || 0) * 60 + (+campo('dur_s').value || 0);
  const metros = () => { const v = parseFloat(String(campo('distancia').value).replace(',', '.')) || 0; return Math.round(medidaElegida() === 'ritmo100' ? v : v * 1000); };

  function pintarRitmo() {
    const p = form.querySelector('[data-ritmo]');
    const r = tipoElegido() === 'distancia' && !plan ? ritmo(segundos(), metros(), medidaElegida()) : '';
    p.innerHTML = r ? `${icono('rayo')} ${medidaElegida() === 'velocidad' ? 'Velocidad media' : 'Ritmo'}: <b>${r}</b>` : '';
    p.hidden = !r;
  }

  // Estimación en vivo de las calorías (se muestra como sugerencia si no escribió las suyas)
  function pintarKcal() {
    const sport = form.querySelector('input[name="sport"]:checked')?.value;
    const est = sport ? kcal(sport, segundos(), tipoElegido() === 'distancia' ? metros() : 0) : 0;
    campo('calorias').placeholder = est ? `≈ ${num(est)}` : '—';
    const p = D?.peso;
    const nota = form.querySelector('[data-kcal-nota]');
    if (campo('calorias').value) nota.textContent = 'Usaremos las que escribiste.';
    else if (!est) nota.textContent = 'Se calculan solas con la duración.';
    else if (p?.real) nota.textContent = `Estimadas con tu peso (${num(p.kg, 1)} kg). Si tu reloj te dio otras, escríbelas.`;
    else nota.innerHTML = `Estimadas con 70 kg. <a href="/app/gym/peso">Registra tu peso</a> para que sean exactas.`;
  }

  function ponerDuracion(s) {
    campo('dur_h').value = s ? Math.floor(s / 3600) || '' : '';
    campo('dur_m').value = s ? Math.floor((s % 3600) / 60) || (s >= 3600 ? 0 : '') : '';
    campo('dur_s').value = s ? s % 60 || (s >= 60 ? 0 : '') : '';
  }

  function pintarVueltas() {
    const v = form.querySelector('[data-vueltas]');
    if (!vueltas.length) { v.innerHTML = ''; return; }
    const mejor = Math.min(...vueltas);
    v.innerHTML = `<span class="dp-eti">${icono('repetir')} Vueltas</span><div>${vueltas.map((x, i) => `<span class="${x === mejor && vueltas.length > 1 ? 'mejor' : ''}">V${i + 1} <b>${reloj(x)}</b></span>`).join('')}</div>`;
  }

  /** s = sesión a editar (o null); extra = valores iniciales (desde el cronómetro, "¿Cómo te fue?"…) */
  function abrirSesion(s, extra = {}) {
    if (!D) return;
    editando = s;
    desdeCrono = !!extra.crono;
    form.reset();
    form.querySelector('[data-error]').hidden = true;
    const ultimo = D.sesiones[0]?.sport || 'correr';
    pintarDeportes(extra.sport ?? s?.sport ?? ultimo);
    plan = extra.plan ?? s?.plan ?? false;
    partido = s ? s.partido : true;
    campo('fecha').value = extra.fecha ?? s?.fecha ?? hoy();
    campo('hora').value = extra.hora ?? s?.hora ?? '';
    ponerDuracion(extra.duracion ?? s?.duracion ?? 0);
    const m = s?.distancia;
    campo('distancia').value = m ? (dep(s.sport).medida === 'ritmo100' ? m : +(m / 1000).toFixed(2)) : '';
    ['rival', 'a_favor', 'en_contra', 'goles', 'asistencias', 'minutos', 'posicion'].forEach((k) => { campo(k).value = s?.[k] ?? ''; });
    campo('aviso').value = s ? (s.aviso ?? '') : '60';
    campo('title').value = s?.title ?? '';
    campo('calorias').value = s?.calorias_propias ? s.calorias : '';
    campo('notas').value = s?.notas ?? '';
    vueltas = extra.vueltas ?? s?.vueltas ?? [];
    pintarVueltas();
    form.querySelector('[data-borrar]').hidden = !s;
    visibles(false);
    abrirDlg(dlg);
  }

  form.addEventListener('change', (e) => {
    if (e.target.name === 'sport') visibles();
    if (e.target.name === 'fecha') {
      // Una fecha futura se agenda sola; una pasada, se registra
      const f = campo('fecha').value;
      if (f > hoy() && !plan) { plan = true; visibles(); }
      if (f < hoy() && plan && !editando) { plan = false; visibles(); }
    }
  });
  form.addEventListener('input', (e) => {
    if (/^dur_|distancia/.test(e.target.name)) pintarRitmo();
    if (/^dur_|distancia|calorias/.test(e.target.name)) pintarKcal();
  });
  form.addEventListener('click', (e) => {
    const p = e.target.closest('[data-plan]');
    if (p) { plan = p.dataset.plan === '1'; if (plan && campo('fecha').value < hoy()) campo('fecha').value = hoy(); return visibles(); }
    const pa = e.target.closest('[data-partido]');
    if (pa) { partido = pa.dataset.partido === '1'; return visibles(); }
    const mas = e.target.closest('[data-mas], [data-menos]');
    if (mas) {
      const c = campo(mas.dataset.mas || mas.dataset.menos);
      c.value = Math.max(0, (+c.value || 0) + (mas.dataset.mas ? 1 : -1));
      c.dispatchEvent(new Event('input', { bubbles: true }));
      reanimar(c, 'salta');
      return;
    }
    if (e.target.closest('[data-nuevo-deporte]')) return abrirDeporte();
    const bd = e.target.closest('[data-borrar-deporte]');
    if (bd) {
      e.preventDefault();
      const d = dep(bd.dataset.borrarDeporte);
      if (!confirm(`¿Borrar «${d.nombre}»? También se borran sus sesiones y metas.`)) return;
      api('DELETE', `/api/deporte/deportes/${bd.dataset.borrarDeporte.slice(1)}`).then(async () => { await cargar(); pintarDeportes(D.sesiones[0]?.sport || 'correr'); visibles(); }).catch((er) => alert(er.mensaje));
    }
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const error = form.querySelector('[data-error]');
    const sport = form.querySelector('input[name="sport"]:checked')?.value;
    if (!sport) { error.textContent = 'Elige un deporte.'; error.hidden = false; return; }
    if (!form.reportValidity()) return;
    const tipo = tipoElegido();
    const entero = (k) => (campo(k).value === '' ? null : +campo(k).value);
    const datos = {
      sport, plan, fecha: campo('fecha').value, hora: campo('hora').value || null,
      title: campo('title').value, notas: campo('notas').value,
      duracion: plan ? null : segundos() || null,
      distancia: tipo === 'distancia' && !plan ? metros() || null : null,
      partido: tipo === 'equipo' && partido,
      rival: campo('rival').value, posicion: campo('posicion').value,
      a_favor: entero('a_favor'), en_contra: entero('en_contra'), goles: entero('goles'), asistencias: entero('asistencias'), minutos: entero('minutos'),
      vueltas: plan ? null : vueltas,
      calorias: plan ? null : entero('calorias'),
      aviso: plan && campo('aviso').value !== '' ? +campo('aviso').value : null,
    };
    if (!plan && !datos.duracion && !datos.distancia && tipo !== 'equipo') {
      error.textContent = 'Anota al menos la duración' + (tipo === 'distancia' ? ' o la distancia.' : '.');
      error.hidden = false;
      return;
    }
    const boton = form.querySelector('.dp-guardar');
    boton.disabled = true;
    try {
      const r = editando ? await api('PATCH', `/api/deporte/sesiones/${editando.id}`, datos) : await api('POST', '/api/deporte/sesiones', datos);
      if (desdeCrono) crono.limpiar();
      cerrarDlg(dlg);
      await cargar();
      resaltar(r.sesion.id);
      if (r.records?.length) celebrar(r.records);
      else avisar(plan ? 'Agendado' : editando ? 'Sesión guardada' : '¡Sesión registrada!');
    } catch (er) {
      error.textContent = er.mensaje;
      error.hidden = false;
    } finally {
      boton.disabled = false;
    }
  });

  form.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!editando || !confirm('¿Eliminar esta sesión?')) return;
    try {
      await api('DELETE', `/api/deporte/sesiones/${editando.id}`);
      cerrarDlg(dlg);
      await cargar();
      avisar('Sesión eliminada');
    } catch (er) {
      form.querySelector('[data-error]').textContent = er.mensaje;
      form.querySelector('[data-error]').hidden = false;
    }
  });

  // La sesión recién guardada brilla un momento
  function resaltar(id) {
    const b = document.querySelector(`.dp-item [data-sesion="${id}"]`);
    if (!b) return;
    b.closest('.dp-item').classList.add('resaltado');
    setTimeout(() => b.closest('.dp-item')?.classList.remove('resaltado'), 1800);
  }

  // ---------- Meta y deporte propio ----------
  const dlgMeta = $('#dp-dlg-meta');
  const formMeta = $('#dp-form-meta');
  function abrirMeta() {
    if (!D) return;
    formMeta.reset();
    formMeta.querySelector('[data-error]').hidden = true;
    $('#dp-meta-sport').innerHTML = '<option value="">cualquier deporte</option>' + D.deportes.map((d) => `<option value="${d.clave}">${escapar(d.nombre.toLowerCase())}</option>`).join('');
    abrirDlg(dlgMeta);
  }
  formMeta.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formMeta.reportValidity()) return;
    try {
      await api('POST', '/api/deporte/metas', { meta: +formMeta.elements.meta.value, metrica: formMeta.elements.metrica.value, sport: formMeta.elements.sport.value || null });
      cerrarDlg(dlgMeta);
      await cargar();
      avisar('Meta creada');
    } catch (er) {
      formMeta.querySelector('[data-error]').textContent = er.mensaje;
      formMeta.querySelector('[data-error]').hidden = false;
    }
  });

  const dlgDep = $('#dp-dlg-deporte');
  const formDep = $('#dp-form-deporte');
  function abrirDeporte() {
    formDep.reset();
    formDep.querySelector('[data-error]').hidden = true;
    abrirDlg(dlgDep);
    formDep.elements.nombre.focus();
  }
  formDep.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!formDep.reportValidity()) return;
    try {
      const d = await api('POST', '/api/deporte/deportes', { nombre: formDep.elements.nombre.value, tipo: formDep.elements.tipo.value });
      cerrarDlg(dlgDep);
      await cargar();
      // Queda elegido en el formulario de la sesión
      if (dlg.open) { pintarDeportes(d.clave); visibles(); }
      avisar(`«${d.nombre}» agregado`);
    } catch (er) {
      formDep.querySelector('[data-error]').textContent = er.mensaje;
      formDep.querySelector('[data-error]').hidden = false;
    }
  });

  // ---------- Avisos y celebración ----------
  function avisar(texto) {
    const t = document.createElement('div');
    t.className = 'dp-toast';
    t.setAttribute('role', 'status');
    t.innerHTML = `${icono('chulo')} ${escapar(texto)}`;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 300); }, 1900);
  }

  function celebrar(records) {
    const c = document.createElement('div');
    c.className = 'dp-record';
    c.setAttribute('role', 'alertdialog');
    c.setAttribute('aria-label', '¡Nueva marca!');
    const chispas = Array.from({ length: 18 }, (_, i) => `<i style="--a:${(i * 20) % 360}deg;--d:${70 + (i % 4) * 22}px;--t:${(i % 6) * 40}ms;--c:${['#f5c46b', '#9aa6ff', '#7fe0a8', '#ff8fb1'][i % 4]}"></i>`).join('');
    c.innerHTML = `<div class="dp-record-caja">
      <div class="dp-record-copa"><span class="dp-record-chispas">${chispas}</span>${icono('trofeo')}</div>
      <p class="dp-record-eti">${records.length > 1 ? `¡${records.length} nuevas marcas!` : '¡Nueva marca!'}</p>
      <ul>${records.map((r) => `<li><span>${escapar(r.titulo)}</span><b>${escapar(r.valor)}</b></li>`).join('')}</ul>
      <button type="button">¡Vamos!</button>
    </div>`;
    document.body.append(c);
    const cerrar = () => { if (!c.isConnected || c.classList.contains('sale')) return; c.classList.add('sale'); setTimeout(() => c.remove(), 320); };
    c.addEventListener('click', cerrar);
    setTimeout(cerrar, 6000);
    c.querySelector('button').focus({ preventScroll: true });
  }

  // ---------- Cronómetro en vivo ----------
  const crono = (() => {
    const caja = $('#dp-crono');
    const pildora = $('#dp-crono-pildora');
    const CLAVE = 'mr-crono';
    // estado: { sport, inicio (ms, si corre), acumulado (ms), vueltas: [ms al marcar], empezo: ISO, terminado }
    let e = leer();
    let cuadro = null;
    let wake = null;

    function leer() { try { return JSON.parse(localStorage.getItem(CLAVE)) || null; } catch { return null; } }
    function guardar() { if (e) localStorage.setItem(CLAVE, JSON.stringify(e)); else localStorage.removeItem(CLAVE); }
    const total = () => (e ? e.acumulado + (e.inicio ? Date.now() - e.inicio : 0) : 0);
    const corriendo = () => !!e?.inicio;

    function formato(ms, decimas = true) {
      const s = Math.floor(ms / 1000);
      const txt = reloj(s);
      return decimas ? `${txt}<small>.${Math.floor((ms % 1000) / 100)}</small>` : txt;
    }

    function pintarDeportesCrono() {
      const elegido = e?.sport || localStorage.getItem('mr-crono-dep') || D?.sesiones[0]?.sport || 'correr';
      $('#dp-crono-deportes').innerHTML = (D?.deportes || []).map((d) => `<button type="button" data-crono-dep="${d.clave}" aria-pressed="${d.clave === elegido}" style="--c:${COLOR[d.tipo]}">${icono(d.icono)}${escapar(d.nombre)}</button>`).join('');
    }

    function pintar() {
      const t = total();
      $('#dp-crono-reloj').innerHTML = formato(t);
      const ultima = e?.vueltas?.length ? e.vueltas[e.vueltas.length - 1] : 0;
      $('#dp-crono-vuelta').innerHTML = e?.vueltas?.length ? `Vuelta ${e.vueltas.length + 1} · ${formato(t - ultima)}` : '';
      pildora.querySelector('span').textContent = `${formato(t, false)} · ${e?.terminado ? 'sin guardar' : dep(e?.sport).nombre}`;
      // Calorías en vivo (con el MET del deporte, sin distancia todavía)
      const k = e ? kcal(e.sport, t / 1000, 0) : 0;
      const kb = $('#dp-crono-kcal b');
      if (kb.textContent !== num(k)) { kb.textContent = num(k); if (k) reanimar(kb, 'sube'); }
    }

    function pintarTodo() {
      pintar();
      const play = caja.querySelector('[data-crono-play]');
      play.innerHTML = icono(corriendo() ? 'pausa' : 'play');
      play.setAttribute('aria-label', corriendo() ? 'Pausar' : e ? 'Seguir' : 'Empezar');
      play.classList.toggle('corriendo', corriendo());
      caja.querySelector('[data-crono-vuelta]').disabled = !corriendo();
      caja.querySelector('[data-crono-terminar]').disabled = !e || total() < 1000;
      caja.querySelector('[data-crono-descartar]').hidden = !e;
      $('#dp-crono-estado').textContent = !e ? 'Listo para empezar' : e.terminado ? 'Terminada · sin guardar' : corriendo() ? 'En curso' : 'En pausa';
      caja.classList.toggle('corriendo', corriendo());
      // Vueltas: la más reciente arriba, la mejor en verde
      const vs = e?.vueltas || [];
      const parciales = vs.map((v, i) => v - (vs[i - 1] || 0));
      const mejor = Math.min(...parciales);
      $('#dp-crono-vueltas').innerHTML = parciales.map((p, i) => `<li class="${p === mejor && parciales.length > 1 ? 'mejor' : ''}"><span>V${i + 1}</span><b>${formato(p)}</b><small>${formato(vs[i], false)}</small></li>`).reverse().join('');
      pildora.hidden = !e || !caja.hidden;
      pildora.classList.toggle('corriendo', corriendo());
    }

    function bucle() {
      cancelAnimationFrame(cuadro);
      const paso = () => { pintar(); cuadro = requestAnimationFrame(paso); };
      if (corriendo()) cuadro = requestAnimationFrame(paso);
    }
    window.MRNav?.alSalir(() => { cancelAnimationFrame(cuadro); despierto(false); });

    // Que la pantalla no se apague mientras corre
    async function despierto(si) {
      try {
        if (si && !wake && navigator.wakeLock) { wake = await navigator.wakeLock.request('screen'); wake.addEventListener('release', () => { wake = null; }); }
        if (!si && wake) { await wake.release(); wake = null; }
      } catch {}
    }

    function abrir() {
      pintarDeportesCrono();
      caja.hidden = false;
      caja.classList.remove('sale');
      reanimar(caja, 'entra');
      pintarTodo();
      bucle();
      document.documentElement.classList.add('dp-sin-scroll');
    }
    function minimizar() {
      caja.classList.add('sale');
      setTimeout(() => { caja.hidden = true; caja.classList.remove('sale'); pintarTodo(); }, quieto.matches ? 0 : 260);
      document.documentElement.classList.remove('dp-sin-scroll');
    }

    caja.addEventListener('click', (ev) => {
      const b = ev.target.closest('button');
      if (!b) return;
      if (b.dataset.cronoDep) {
        if (!e) e = { sport: b.dataset.cronoDep, inicio: null, acumulado: 0, vueltas: [], empezo: null };
        else e.sport = b.dataset.cronoDep;
        if (!e.inicio && !e.acumulado) { e = null; localStorage.setItem('mr-crono-dep', b.dataset.cronoDep); }
        guardar();
        caja.querySelectorAll('[data-crono-dep]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
        pintarTodo();
        return;
      }
      if (b.matches('[data-crono-play]')) {
        if (!e) e = { sport: caja.querySelector('[data-crono-dep][aria-pressed="true"]')?.dataset.cronoDep || 'correr', inicio: null, acumulado: 0, vueltas: [], empezo: new Date().toISOString() };
        if (e.inicio) { e.acumulado += Date.now() - e.inicio; e.inicio = null; despierto(false); } else { e.inicio = Date.now(); e.terminado = false; e.empezo ||= new Date().toISOString(); despierto(true); }
        guardar();
        reanimar(b, 'pulsa');
        pintarTodo();
        bucle();
        navigator.vibrate?.(30);
        return;
      }
      if (b.matches('[data-crono-vuelta]') && corriendo()) {
        e.vueltas.push(total());
        guardar();
        pintarTodo();
        reanimar($('#dp-crono-reloj'), 'vuelta');
        navigator.vibrate?.([20, 40, 20]);
        return;
      }
      if (b.matches('[data-crono-terminar]') && e) {
        if (e.inicio) { e.acumulado += Date.now() - e.inicio; e.inicio = null; }
        e.terminado = true;
        guardar();
        despierto(false);
        pintarTodo();
        bucle();
        minimizar();
        const ini = MRZona.local(e.empezo || Date.now() - e.acumulado);
        const vs = e.vueltas.map((v, i) => Math.round((v - (e.vueltas[i - 1] || 0)) / 1000));
        // Si marcó vueltas, la última parte (desde la última vuelta) también cuenta
        if (vs.length) vs.push(Math.round((e.acumulado - e.vueltas[e.vueltas.length - 1]) / 1000));
        abrirSesion(null, {
          crono: true, sport: e.sport, plan: false, duracion: Math.round(e.acumulado / 1000), vueltas: vs.filter((x) => x > 0),
          fecha: `${ini.getFullYear()}-${dos(ini.getMonth() + 1)}-${dos(ini.getDate())}`, hora: `${dos(ini.getHours())}:${dos(ini.getMinutes())}`,
        });
        return;
      }
      if (b.matches('[data-crono-minimizar]')) return minimizar();
      if (b.matches('[data-crono-descartar]')) {
        if (!confirm('¿Descartar esta sesión del cronómetro?')) return;
        limpiar();
        pintarTodo();
      }
    });
    addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && !caja.hidden && !document.querySelector('dialog[open]')) minimizar(); });
    document.addEventListener('click', (ev) => { if (ev.target.closest('[data-crono]')) abrir(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden && corriendo()) { despierto(true); bucle(); } });
    setInterval(() => { if (e && caja.hidden) pintar(); }, 1000);

    function limpiar() { e = null; guardar(); despierto(false); cancelAnimationFrame(cuadro); pintarTodo(); }

    // Si quedó corriendo (se recargó la página), sigue
    if (e) { pintarTodo(); if (corriendo()) despierto(true); }
    return { limpiar };
  })();

  addEventListener('mr-sincronizado', () => cargar()); // se subió lo hecho sin internet (sin-red.js)
  cargar();
})();
