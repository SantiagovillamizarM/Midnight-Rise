// Calendario: el mes con lo que pasa cada día (eventos propios, recordatorios con fecha y gym)
// y la agenda del día elegido. Los eventos se crean y editan en un diálogo.
(() => {
  const DATOS = JSON.parse(document.getElementById('datos-cal').textContent);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const $ = (s, r = document) => r.querySelector(s);
  const dias = $('#cal-dias');
  const lista = $('#cal-lista');
  const dlg = $('#cal-dlg');
  const form = $('#cal-form');

  const dos = (n) => String(n).padStart(2, '0');
  const aTexto = (d) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const deTexto = (v) => { const [a, m, d] = v.split('-').map(Number); return new Date(a, m - 1, d); };
  const sumarDias = (v, n) => { const d = deTexto(v); d.setDate(d.getDate() + n); return aTexto(d); };
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const hora12 = (v) => { if (!v) return ''; const [h, m] = v.split(':').map(Number); return `${h % 12 || 12}:${dos(m)} ${h >= 12 ? 'p. m.' : 'a. m.'}`; };
  // En las barritas del mes: "3p", "6:30p"
  const horaCorta = (v) => { const [h, m] = v.split(':').map(Number); return `${h % 12 || 12}${m ? `:${dos(m)}` : ''}${h >= 12 ? 'p' : 'a'}`; };
  const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
  const COLOR_REC = '#9aa6ff';
  const COLOR_GYM = '#7fe0a8';
  const COLOR_DEP = '#ffa26b';
  const COLOR_PAGO = '#f5c46b';

  let hoy = aTexto(MRZona.ahora()); // no la de la página: puede venir de la copia sin internet
  let mes = deTexto(hoy.slice(0, 8) + '01');
  let elegido = hoy;
  let porDia = {};
  let pedido = 0;
  let cargando = false;
  const cache = new Map();

  async function api(metodo, url, cuerpo) {
    const r = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: cuerpo ? JSON.stringify(cuerpo) : undefined,
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error('api'), { estado: r.status, mensaje: Object.values(j.errors ?? {})[0]?.[0] ?? j.message ?? 'Algo salió mal. Intenta de nuevo.' });
    return j;
  }

  // ---------- Datos ----------
  // Las semanas que se ven del mes (de lunes a domingo)
  function rango(m) {
    const primero = new Date(m.getFullYear(), m.getMonth(), 1);
    const inicio = new Date(primero);
    inicio.setDate(1 - ((primero.getDay() + 6) % 7));
    const ultimo = new Date(m.getFullYear(), m.getMonth() + 1, 0);
    const fin = new Date(ultimo);
    fin.setDate(ultimo.getDate() + (6 - ((ultimo.getDay() + 6) % 7)));
    return { desde: aTexto(inicio), hasta: aTexto(fin) };
  }

  async function cargar({ forzar = false } = {}) {
    const { desde, hasta } = rango(mes);
    const clave = `${desde}_${hasta}`;
    const n = ++pedido;
    if (!cache.has(clave) || forzar) {
      if (!cache.has(clave)) { porDia = {}; cargando = true; pintar(); }
      try {
        cache.set(clave, await api('GET', `/api/calendario?desde=${desde}&hasta=${hasta}`));
      } catch {
        if (n === pedido) { cargando = false; lista.innerHTML = '<li class="cal-vacio"><p>No se pudo cargar el calendario. Revisa tu conexión.</p></li>'; }
        return;
      }
    }
    if (n !== pedido) return; // ya se pidió otro mes
    cargando = false;
    agrupar(cache.get(clave), desde, hasta);
    pintar(true); // llegaron los datos: aparecen con animación
  }

  // Todo junto, por día
  function agrupar(d, desde, hasta) {
    porDia = {};
    const poner = (f, item) => { (porDia[f] ||= []).push(item); };
    for (const e of d.eventos) {
      for (let f = e.fecha; f <= e.fecha_fin; f = sumarDias(f, 1)) {
        if (f < desde || f > hasta) continue;
        poner(f, {
          tipo: 'ev', color: DATOS.colores[e.color] || COLOR_REC, title: e.title, ev: e,
          todoDia: e.todo_dia || (f !== e.fecha && f !== e.fecha_fin),
          hora: f === e.fecha ? e.hora : null, horaFin: f === e.fecha_fin ? e.hora_fin : null,
          sigue: e.fecha !== e.fecha_fin ? (f === e.fecha ? 'empieza' : f === e.fecha_fin ? 'termina' : 'sigue') : null,
        });
      }
    }
    for (const r of d.recordatorios) poner(r.fecha, { tipo: 'rec', color: COLOR_REC, title: r.title, hora: r.hora, todoDia: !r.hora, rec: r, hecho: r.done });
    for (const g of d.gym) poner(g.fecha, { tipo: 'gym', color: COLOR_GYM, title: g.title, hora: g.hora, todoDia: !g.hora, gym: g, hecho: g.tipo === 'hecho' });
    for (const s of d.deporte || []) poner(s.fecha, { tipo: 'dep', color: COLOR_DEP, title: s.title, hora: s.hora, todoDia: !s.hora, dep: s });
    for (const p of d.pagos || []) poner(p.fecha, { tipo: 'pago', color: COLOR_PAGO, title: p.title, hora: null, todoDia: true, pago: p });
    // Primero los de todo el día, luego por hora
    Object.values(porDia).forEach((l) => l.sort((a, b) => (a.todoDia === b.todoDia ? (a.hora || '').localeCompare(b.hora || '') : a.todoDia ? -1 : 1)));
  }

  // ---------- Dibujar ----------
  function pintar(animar = false) {
    suave($('.cal-mes'), () => pintarMes(animar));
    suave($('.cal-agenda'), () => pintarAgenda(animar));
  }

  // Cambia el contenido de un bloque y su alto se ajusta con suavidad (en vez de saltar)
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  function suave(el, cambiar) {
    const antes = el.getBoundingClientRect().height;
    el.getAnimations().forEach((a) => { if (a.id === 'alto') a.cancel(); });
    cambiar();
    const despues = el.getBoundingClientRect().height;
    if (quieto.matches || Math.abs(antes - despues) < 2) return;
    el.style.overflow = 'hidden';
    const a = el.animate([{ height: `${antes}px` }, { height: `${despues}px` }], { duration: 340, easing: 'cubic-bezier(.2,.8,.2,1)' });
    a.id = 'alto';
    const fin = () => { el.style.overflow = ''; };
    a.onfinish = fin;
    a.oncancel = fin;
  }

  // Vuelve a arrancar una animación de CSS (quitar la clase, forzar el cálculo y ponerla)
  function reanimar(el, clase) {
    el.classList.remove(clase);
    void el.offsetWidth;
    el.classList.add(clase);
  }

  let tituloAntes = '';
  let resaltar = null; // evento recién creado o editado: brilla un momento en la agenda

  function pintarMes(animar = false) {
    const titulo = `${MESES[mes.getMonth()]} <span>${mes.getFullYear()}</span>`;
    if (titulo !== tituloAntes) {
      $('#cal-titulo').innerHTML = titulo;
      if (tituloAntes) reanimar($('#cal-titulo'), 'cambia');
      tituloAntes = titulo;
    }
    const { desde, hasta } = rango(mes);
    const celdas = [];
    for (let f = desde; f <= hasta; f = sumarDias(f, 1)) {
      const d = deTexto(f);
      const items = porDia[f] || [];
      const clases = ['cal-dia', d.getMonth() !== mes.getMonth() && 'otro', f === hoy && 'hoy', f === elegido && 'elegido', f < hoy && 'pasado', items.length && 'con'].filter(Boolean).join(' ');
      const chips = items.slice(0, 3).map((it, k) => `<span class="cal-chip ${it.hecho ? 'hecho' : ''} ${it.sigue ? `sigue-${it.sigue}` : ''}" style="--c:${it.color};--k:${k}">${it.hora && !it.todoDia ? `<b>${horaCorta(it.hora)}</b>` : ''}${escapar(it.title)}</span>`).join('');
      const puntos = [...new Set(items.map((it) => it.color))].slice(0, 4).map((c) => `<i style="--c:${c}"></i>`).join('');
      celdas.push(`<button type="button" class="${clases}" style="--i:${celdas.length}" data-dia="${f}" role="gridcell" aria-selected="${f === elegido}" aria-label="${d.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long' })}${items.length ? `, ${items.length} ${items.length === 1 ? 'cosa' : 'cosas'}` : ''}" tabindex="${f === elegido ? 0 : -1}">
        <span class="cal-num">${d.getDate()}</span>
        <span class="cal-chips">${chips}${items.length > 3 ? `<span class="cal-mas">+${items.length - 3} más</span>` : ''}</span>
        <span class="cal-puntos">${puntos}</span>
      </button>`);
    }
    dias.innerHTML = celdas.join('');
    dias.style.setProperty('--filas', celdas.length / 7);
    if (animar) reanimar(dias, 'llegan'); else dias.classList.remove('llegan');
  }

  function pintarAgenda(animar = false) {
    if (animar) reanimar(lista, 'cambia');
    const d = deTexto(elegido);
    const rel = elegido === hoy ? 'Hoy' : elegido === sumarDias(hoy, 1) ? 'Mañana' : elegido === sumarDias(hoy, -1) ? 'Ayer' : '';
    const semana = d.toLocaleDateString('es-CO', { weekday: 'long' });
    $('#cal-agenda-sem').textContent = rel ? `${rel} · ${semana}` : semana;
    $('#cal-agenda-dia').textContent = d.toLocaleDateString('es-CO', { day: 'numeric', month: 'long', ...(d.getFullYear() !== MRZona.ahora().getFullYear() ? { year: 'numeric' } : {}) });
    const items = porDia[elegido] || [];
    if (cargando) {
      lista.innerHTML = '<li class="cal-cargando"></li><li class="cal-cargando"></li>';
      return;
    }
    if (!items.length) {
      lista.innerHTML = `<li class="cal-vacio">
        <span class="cal-vacio-icono">${icono('calendario')}</span>
        <p><strong>Día libre</strong>Nada agendado${elegido < hoy ? '' : ' por ahora'}.</p>
        ${elegido >= hoy ? `<button type="button" class="cal-vacio-boton" data-nuevo>${icono('sumar')} Agregar evento</button>` : ''}
      </li>`;
      return;
    }
    lista.innerHTML = items.map((it, i) => {
      let hora = it.todoDia ? `<b>${it.tipo === 'ev' ? 'Todo el día' : 'Sin hora'}</b>` : `<b>${hora12(it.hora)}</b>${it.horaFin ? `<small>${hora12(it.horaFin)}</small>` : ''}`;
      if (it.sigue === 'termina' && it.horaFin) hora = `<b>Hasta</b><small>${hora12(it.horaFin)}</small>`;
      const meta = [];
      let tipo = '';
      if (it.tipo === 'ev') {
        const e = it.ev;
        if (it.sigue) meta.push(`${icono('calendario')}${it.sigue === 'empieza' ? 'Empieza hoy' : it.sigue === 'termina' ? 'Termina hoy' : 'Continúa'}`);
        if (e.location) meta.push(`${icono('pin')}${escapar(e.location)}`);
        if (e.repeat) meta.push(`${icono('repetir')}${escapar(DATOS.repetir[e.repeat] || '')}`);
        if (e.aviso !== null && e.aviso !== undefined) meta.push(`${icono(e.alarma ? 'sonido' : 'campana')}${escapar(DATOS.avisos[e.aviso] || '')}`);
        tipo = e.importante ? `<span class="cal-item-tipo oro">${icono('estrella')}Importante</span>` : '';
      } else if (it.tipo === 'rec') {
        tipo = `<span class="cal-item-tipo">${icono('check')}Recordatorio</span>`;
        if (it.rec.repeat) meta.push(`${icono('repetir')}${escapar(DATOS.repetir[it.rec.repeat] || '')}`);
        if (it.hecho) meta.push(`${icono('chulo')}Hecho`);
      } else if (it.tipo === 'dep') {
        const s = it.dep;
        tipo = `<span class="cal-item-tipo dep">${icono('rayo')}${escapar(s.deporte)}</span>`;
        if (s.plan) meta.push(`${icono('calendario')}${s.partido ? 'Partido agendado' : 'Agendado'}`);
        if (s.marcador) meta.push(`${icono('trofeo')}${s.resultado === 'ganado' ? 'Ganado' : s.resultado === 'perdido' ? 'Perdido' : 'Empate'} ${escapar(s.marcador)}`);
        if (s.duracion) meta.push(`${icono('reloj')}${escapar(s.duracion)}`);
        if (s.distancia) meta.push(`${icono('rayo')}${escapar(s.distancia)}`);
        if (s.calorias) meta.push(`${icono('llama')}${s.calorias.toLocaleString('es-CO')} kcal`);
      } else if (it.tipo === 'pago') {
        const p = it.pago;
        tipo = `<span class="cal-item-tipo pago">${icono('moneda')}${p.tipo === 'ingreso' ? 'Ingreso' : 'Pago'}</span>`;
        meta.push(`${icono('moneda')}${escapar(p.monto)}`);
        if (p.auto) meta.push(`${icono('repetir')}Se anota solo`);
      } else {
        tipo = `<span class="cal-item-tipo gym">${icono('pesa')}Gym</span>`;
        meta.push(it.hecho ? `${icono('chulo')}Entrenaste${it.gym.minutos ? ` · ${it.gym.minutos} min` : ''}` : `${icono('rayo')}Toca entrenar`);
      }
      return `<li class="cal-item t-${it.tipo} ${it.hecho ? 'hecho' : ''} ${it.ev && it.ev.id === resaltar ? 'resaltado' : ''}" style="--c:${it.color};--n:${i}">
        <button type="button" data-item="${i}">
          <span class="cal-item-hora">${hora}</span>
          <span class="cal-item-txt">
            <strong>${escapar(it.title)}</strong>
            ${meta.length ? `<span class="cal-item-meta">${meta.map((m) => `<span>${m}</span>`).join('')}</span>` : ''}
          </span>
          ${tipo}
        </button>
      </li>`;
    }).join('');
  }

  // ---------- Navegar ----------
  function irMes(n, efecto = true) {
    mes = new Date(mes.getFullYear(), mes.getMonth() + n, 1);
    // El día elegido pasa al mismo número del otro mes (o al último que tenga)
    const ultimo = new Date(mes.getFullYear(), mes.getMonth() + 1, 0).getDate();
    const hoyD = deTexto(hoy);
    elegido = hoyD.getMonth() === mes.getMonth() && hoyD.getFullYear() === mes.getFullYear() ? hoy : aTexto(new Date(mes.getFullYear(), mes.getMonth(), Math.min(deTexto(elegido).getDate(), ultimo)));
    if (efecto) deslizar(n);
    cargar();
  }

  function deslizar(n) {
    dias.classList.remove('entra-der', 'entra-izq');
    void dias.offsetWidth;
    dias.classList.add(n > 0 ? 'entra-der' : 'entra-izq');
  }

  function elegir(f, enfocar = false) {
    const d = deTexto(f);
    if (d.getMonth() !== mes.getMonth() || d.getFullYear() !== mes.getFullYear()) {
      const n = (d.getFullYear() - mes.getFullYear()) * 12 + d.getMonth() - mes.getMonth();
      mes = new Date(d.getFullYear(), d.getMonth(), 1);
      elegido = f;
      deslizar(n);
      cargar().then(() => enfocar && dias.querySelector(`[data-dia="${f}"]`)?.focus());
      return;
    }
    elegido = f;
    dias.querySelectorAll('.cal-dia').forEach((b) => {
      const si = b.dataset.dia === f;
      b.classList.toggle('elegido', si);
      b.setAttribute('aria-selected', si);
      b.tabIndex = si ? 0 : -1;
    });
    suave($('.cal-agenda'), () => pintarAgenda(true));
    lista.classList.remove('cambia');
    void lista.offsetWidth;
    lista.classList.add('cambia');
    if (enfocar) dias.querySelector(`[data-dia="${f}"]`)?.focus();
  }

  dias.addEventListener('click', (e) => {
    const b = e.target.closest('[data-dia]');
    if (!b) return;
    elegir(b.dataset.dia);
    // En el celular, que se vea la agenda si quedó muy abajo
    const ag = $('.cal-agenda');
    if (matchMedia('(max-width: 860px)').matches && ag.getBoundingClientRect().top > innerHeight * 0.75) {
      ag.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
  dias.addEventListener('dblclick', (e) => { const b = e.target.closest('[data-dia]'); if (b) abrir(null, b.dataset.dia); });
  dias.addEventListener('keydown', (e) => {
    const paso = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    if (paso) { e.preventDefault(); elegir(sumarDias(elegido, paso), true); }
    if (e.key === 'Enter' && e.shiftKey) { e.preventDefault(); abrir(null, elegido); }
  });

  document.querySelectorAll('[data-ir]').forEach((b) => b.addEventListener('click', () => irMes(+b.dataset.ir)));
  $('[data-ir-hoy]').addEventListener('click', () => { hoy = aTexto(MRZona.ahora()); elegir(hoy); });

  // Deslizar el mes con el dedo
  let toque = null;
  dias.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse') toque = { x: e.clientX, y: e.clientY, t: Date.now() }; });
  dias.addEventListener('pointerup', (e) => {
    if (!toque) return;
    const dx = e.clientX - toque.x;
    const dy = e.clientY - toque.y;
    if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5 && Date.now() - toque.t < 600) irMes(dx < 0 ? 1 : -1);
    toque = null;
  });

  // Tocar algo de la agenda
  lista.addEventListener('click', (e) => {
    if (e.target.closest('[data-nuevo]')) return;
    const b = e.target.closest('[data-item]');
    if (!b) return;
    const it = (porDia[elegido] || [])[+b.dataset.item];
    if (!it) return;
    if (it.tipo === 'ev') abrir(it.ev);
    else if (it.tipo === 'rec') MRNav.ir('/app/recordatorios');
    else if (it.tipo === 'dep') MRNav.ir(`/app/deporte?sesion=${it.dep.id}`);
    else if (it.tipo === 'pago') MRNav.ir('/app/dinero');
    else MRNav.ir(it.gym.url);
  });

  document.addEventListener('click', (e) => { if (e.target.closest('[data-nuevo]')) abrir(null, elegido < hoy ? hoy : elegido); });

  // ---------- Diálogo ----------
  let editando = null;
  const campo = (n) => form.elements[n];
  const toggle = (n) => form.querySelector(`[data-toggle="${n}"]`);
  const error = form.querySelector('[data-error]');

  function visibles() {
    const todoDia = campo('todo_dia').checked;
    form.querySelectorAll('.cal-hora-caja').forEach((c) => { c.hidden = todoDia; });
    form.classList.toggle('todo-dia', todoDia);
    const repite = !!campo('repeat').value;
    poner(form.querySelector('[data-solo-repite]'), repite);
    poner(form.querySelector('[data-solo-aviso]'), campo('aviso').value !== '');
  }
  const poner = (el, si) => (window.MRDespliegue ? MRDespliegue.poner(el, si) : (el.hidden = !si));

  function abrir(ev, fecha) {
    editando = ev;
    error.hidden = true;
    form.reset();
    $('#cal-dlg-titulo').textContent = ev ? 'Editar evento' : 'Nuevo evento';
    form.querySelector('[data-borrar]').hidden = !ev;
    form.querySelector('[data-nota-repite]').hidden = !ev?.repeat;
    campo('title').value = ev?.title ?? '';
    campo('todo_dia').checked = ev ? ev.todo_dia : false;
    campo('inicio').value = ev?.inicio ?? fecha;
    campo('fin').value = ev?.fin ?? fecha;
    // Un evento nuevo empieza en la próxima hora en punto
    const prox = `${dos(Math.min(MRZona.ahora().getHours() + 1, 23))}:00`;
    campo('hora').value = ev ? (ev.hora ?? '') : prox;
    campo('hora_fin').value = ev ? (ev.hora_fin ?? '') : masUnaHora(prox);
    campo('location').value = ev?.location ?? '';
    form.querySelector(`input[name="color"][value="${ev?.color ?? 'indigo'}"]`).checked = true;
    campo('repeat').value = ev?.repeat ?? '';
    campo('hasta').value = ev?.hasta ?? '';
    campo('aviso').value = ev?.aviso ?? '';
    toggle('alarma').setAttribute('aria-pressed', String(ev ? ev.alarma : true));
    toggle('importante').setAttribute('aria-pressed', String(ev ? ev.importante : false));
    campo('notes').value = ev?.notes ?? '';
    form.querySelectorAll('[data-solo-repite], [data-solo-aviso]').forEach((el) => { el.hidden = true; });
    form.querySelector('[data-solo-repite]').hidden = !campo('repeat').value;
    form.querySelector('[data-solo-aviso]').hidden = campo('aviso').value === '';
    form.querySelectorAll('.cal-hora-caja').forEach((c) => { c.hidden = campo('todo_dia').checked; });
    form.classList.toggle('todo-dia', campo('todo_dia').checked);
    dlg.showModal();
    if (!ev) campo('title').focus();
  }

  function masUnaHora(v) {
    if (!v) return '';
    const [h, m] = v.split(':').map(Number);
    return `${dos(Math.min(h + 1, 23))}:${dos(h + 1 > 23 ? 59 : m)}`;
  }

  form.addEventListener('change', (e) => {
    const n = e.target.name;
    if (n === 'inicio' && campo('inicio').value) {
      // Si termina antes de empezar, se mueve el fin
      if (!campo('fin').value || campo('fin').value < campo('inicio').value) campo('fin').value = campo('inicio').value;
    }
    if (n === 'hora' && campo('hora').value) {
      const mismoDia = campo('fin').value === campo('inicio').value;
      if (!campo('hora_fin').value || (mismoDia && campo('hora_fin').value <= campo('hora').value)) campo('hora_fin').value = masUnaHora(campo('hora').value);
    }
    if (['todo_dia', 'repeat', 'aviso'].includes(n)) visibles();
  });
  form.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', () => b.setAttribute('aria-pressed', String(b.getAttribute('aria-pressed') !== 'true'))));
  // El diálogo también se va con animación (Esc, la X, Cancelar, tocar afuera o al guardar)
  function cerrarDlg() {
    if (!dlg.open || dlg.classList.contains('cerrando')) return;
    if (quieto.matches) return dlg.close();
    dlg.classList.add('cerrando');
    const listo = () => { dlg.classList.remove('cerrando'); dlg.close(); };
    dlg.addEventListener('animationend', listo, { once: true });
    setTimeout(() => { if (dlg.classList.contains('cerrando')) listo(); }, 400);
  }
  dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrarDlg(); });
  form.querySelectorAll('[data-cerrar]').forEach((b) => b.addEventListener('click', cerrarDlg));
  dlg.addEventListener('click', (e) => { if (e.target === dlg) cerrarDlg(); });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!form.reportValidity()) return;
    const todoDia = campo('todo_dia').checked;
    const datos = {
      title: campo('title').value,
      todo_dia: todoDia || !campo('hora').value,
      inicio: campo('inicio').value,
      fin: campo('fin').value || campo('inicio').value,
      hora: todoDia ? null : campo('hora').value || null,
      hora_fin: todoDia ? null : campo('hora_fin').value || null,
      location: campo('location').value,
      color: form.querySelector('input[name="color"]:checked')?.value ?? 'indigo',
      repeat: campo('repeat').value || null,
      hasta: campo('hasta').value || null,
      aviso: campo('aviso').value === '' ? null : +campo('aviso').value,
      alarma: toggle('alarma').getAttribute('aria-pressed') === 'true',
      importante: toggle('importante').getAttribute('aria-pressed') === 'true',
      notes: campo('notes').value,
    };
    const boton = form.querySelector('.cal-guardar');
    boton.disabled = true;
    try {
      const ev = editando ? await api('PATCH', `/api/eventos/${editando.id}`, datos) : await api('POST', '/api/eventos', datos);
      cerrarDlg();
      resaltar = ev.id;
      setTimeout(() => { resaltar = null; }, 2500);
      cambiaron();
      elegir(editando ? elegido : ev.inicio);
      avisar(editando ? 'Evento guardado' : 'Evento creado');
    } catch (er) {
      error.textContent = er.mensaje;
      error.hidden = false;
    } finally {
      boton.disabled = false;
    }
  });

  form.querySelector('[data-borrar]').addEventListener('click', async () => {
    if (!editando) return;
    if (!confirm(editando.repeat ? `¿Eliminar «${editando.title}» y todas sus repeticiones?` : `¿Eliminar «${editando.title}»?`)) return;
    try {
      await api('DELETE', `/api/eventos/${editando.id}`);
      cerrarDlg();
      cambiaron();
      avisar('Evento eliminado');
    } catch (er) {
      error.textContent = er.mensaje;
      error.hidden = false;
    }
  });

  function cambiaron() {
    cache.clear();
    cargar({ forzar: true });
    dispatchEvent(new CustomEvent('mr-eventos-cambiaron'));
  }

  // Aviso pequeño abajo ("Evento creado")
  function avisar(texto) {
    const t = document.createElement('div');
    t.className = 'cal-toast';
    t.setAttribute('role', 'status');
    t.innerHTML = `${icono('chulo')} ${escapar(texto)}`;
    document.body.append(t);
    setTimeout(() => { t.classList.add('sale'); setTimeout(() => t.remove(), 300); }, 1800);
  }

  // Si la app queda abierta de un día para otro, "hoy" se actualiza
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) return;
    const ahora = aTexto(MRZona.ahora());
    if (ahora !== hoy) { hoy = ahora; pintar(); }
    cargar({ forzar: true });
  });

  addEventListener('mr-sincronizado', () => { cache.clear(); cargar({ forzar: true }); }); // se subió lo hecho sin internet (sin-red.js)
  cargar();
})();
