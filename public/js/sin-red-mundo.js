// Los datos de la cuenta, hechos en el navegador: arma lo mismo que contestaría el servidor (cualquier mes,
// día o semana) a partir de la copia que baja App\Support\Copia, y le aplica los cambios hechos sin internet.
// Repite las cuentas de App\Support\{Dinero,Comidas,Deportes,Calendario,Musica,Inicio} y de sus controladores:
// si cambia una allá, cambia aquí (tests/js/comparar.mjs revisa que den igual). No toca la pantalla ni la red.
//
//   const W = MRMundo.crear(partes, { mapa, entrenos });
//   W.aplicar(op)  → { estado, json }     op: { metodo, url, cuerpo, cuando, tmp }
//   W.leer(url)    → lo que contestaría un GET a esa URL (undefined si no se puede sin internet)
(() => {
  // ---------- Fechas: siempre texto AAAA-MM-DD, sin zona ----------
  const dos = (n) => String(n).padStart(2, '0');
  const utc = (f) => new Date(`${f}T00:00:00Z`);
  const iso = (d) => d.toISOString().slice(0, 10);
  const sumar = (f, n) => { const d = utc(f); d.setUTCDate(d.getUTCDate() + n); return iso(d); };
  const entre = (a, b) => Math.round((utc(b) - utc(a)) / 864e5); // días de a hasta b
  const diaSemana = (f) => utc(f).getUTCDay() || 7; // 1 lunes … 7 domingo
  const diasDelMes = (f) => new Date(Date.UTC(+f.slice(0, 4), +f.slice(5, 7), 0)).getUTCDate();
  function sumarMeses(f, n) { // el 31 se queda en el último día del mes
    const d = new Date(Date.UTC(+f.slice(0, 4), +f.slice(5, 7) - 1 + n, 1));
    const m = iso(d);
    return m.slice(0, 8) + dos(Math.min(+f.slice(8, 10), diasDelMes(m)));
  }
  const local = (ms) => { const d = MRZona.local(ms); return { fecha: `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`, hora: `${dos(d.getHours())}:${dos(d.getMinutes())}`, seg: dos(d.getSeconds()) }; };
  const isoServidor = (ms) => new Date(ms).toISOString().replace(/\.\d+Z$/, '+00:00');
  const instante = (f, h) => MRZona.instante(+f.slice(0, 4), +f.slice(5, 7), +f.slice(8, 10), +h.slice(0, 2), +h.slice(3, 5)).getTime();
  const MES = ['ene.', 'feb.', 'mar.', 'abr.', 'may.', 'jun.', 'jul.', 'ago.', 'sep.', 'oct.', 'nov.', 'dic.'];
  const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
  const DIA = ['lun.', 'mar.', 'mié.', 'jue.', 'vie.', 'sáb.', 'dom.'];
  const hora12 = (v) => { const [h, m] = v.split(':').map(Number); return `${h % 12 || 12}:${dos(m)}${h >= 12 ? ' p. m.' : ' a. m.'}`; };

  // ---------- Números ----------
  const redondear = (x, n = 0) => { // como round() de PHP
    const p = 10 ** n;
    const v = Math.round(Number((Math.abs(x) * p).toPrecision(15))) / p;
    return x < 0 && v ? -v : v;
  };
  const suma = (l, k) => l.reduce((a, x) => a + (+(typeof k === 'function' ? k(x) : x[k]) || 0), 0);
  const miles = (x, dec = 0, m = '.') => { const [e, d] = Math.abs(redondear(x, dec)).toFixed(dec).split('.'); return (redondear(x, dec) < 0 ? '-' : '') + e.replace(/\B(?=(\d{3})+$)/g, m) + (d ? `,${d}` : ''); };
  // Los creados sin internet tienen id negativo hasta que se suben: van después de todos
  const orden = (id) => (id < 0 ? 1e15 - id : id);
  const menor = (a, b) => (a < b ? -1 : a > b ? 1 : 0);
  const porTexto = (k) => (a, b) => menor(a[k], b[k]);

  // ---------- Decir que no ----------
  class Rechazo extends Error {
    constructor(texto, campo = 'dato', estado = 422) { super(texto); this.estado = estado; this.json = { message: texto, errors: { [campo]: [texto] } }; }
  }
  const no = (texto, campo, estado) => { throw new Rechazo(texto, campo, estado); };
  const noEsta = () => no('Eso ya no existe.', 'dato', 404);
  const buscar = (lista, id) => lista.find((x) => x.id === +id) ?? noEsta();
  const quitar = (lista, id) => { const i = lista.findIndex((x) => x.id === +id); if (i < 0) noEsta(); return lista.splice(i, 1)[0]; };
  // Laravel recorta los textos y convierte los vacíos en null antes de mirarlos
  const limpiar = (x) => (typeof x === 'string' ? x.trim() || null : Array.isArray(x) ? x.map(limpiar) : x && typeof x === 'object' ? Object.fromEntries(Object.entries(x).map(([k, v]) => [k, limpiar(v)])) : x);
  const texto = (v, max, campo, falta) => { if (v == null) { if (falta) no(falta, campo); return null; } if (String(v).length > max) no(`Es muy largo (máximo ${max} letras).`, campo); return String(v); };
  const esFecha = (f, campo = 'fecha', msg = 'Revisa la fecha.') => (/^\d{4}-\d{2}-\d{2}$/.test(f ?? '') && !Number.isNaN(+utc(f)) && iso(utc(f)) === f ? f : no(msg, campo));
  const numero = (v, min, max, campo, msg, vacio = null) => { if (v == null) return vacio; const n = Number(v); if (!Number.isFinite(n) || n < min || n > max) no(msg ?? 'Revisa los números.', campo); return n; };
  const clon = (x) => JSON.parse(JSON.stringify(x));

  // ================= Recordatorios =================
  const REPETIR = { diario: 'Todos los días', laborables: 'De lunes a viernes', semanal: 'Cada semana', mensual: 'Cada mes', anual: 'Cada año' };
  const POSPONER = { '10m': 10, '1h': 60, '3h': 180, manana: 0 };
  function sumarHabiles(f, n) { while (n > 0) { f = sumar(f, 1); if (diaSemana(f) < 6) n--; } return f; }
  const ponerFecha = (t, fecha, hora) => { t.fecha = fecha || null; t.hora = fecha ? hora || null : null; t.base = fecha ? `${fecha} ${hora || '00:00'}` : null; };
  function siguienteTarea(t, a) {
    const base = t.base ?? `${t.fecha} ${t.hora ?? '00:00'}`;
    const f = base.slice(0, 10);
    const h = base.slice(11);
    const actual = `${t.fecha} ${t.hora ?? '00:00'}:00`;
    const ahora = t.hora ? `${a.fecha} ${a.hora}:${a.seg}` : `${a.fecha} 23:59:59`;
    const limite = ahora > actual ? ahora : actual;
    for (let n = 1; ; n++) {
      const x = { diario: () => sumar(f, n), laborables: () => sumarHabiles(f, n), semanal: () => sumar(f, n * 7), mensual: () => sumarMeses(f, n), anual: () => sumarMeses(f, n * 12) }[t.repeat]();
      if (`${x} ${h}:00` > limite || n >= 5000) return [x, h];
    }
  }
  function anotarHecho(W, t, n) {
    const f = W.ahora().fecha;
    const lista = t.lista ?? null;
    const x = W.tareas.hechos.find((h) => h[0] === f && h[1] === lista);
    if (x) x[2] = Math.max(0, x[2] + n); else if (n > 0) W.tareas.hechos.push([f, lista, n]);
  }
  function llenarTarea(W, t, d) {
    const hay = (k) => Object.hasOwn(d, k);
    if (hay('title')) t.title = texto(d.title, 255, 'title', 'Escribe qué tienes que hacer.');
    if (hay('notes')) t.notes = texto(d.notes, 2000, 'notes');
    if (hay('important')) t.important = !!d.important;
    if (hay('done')) t.done = !!d.done;
    if (hay('alarma')) t.alarma = d.alarma ?? null;
    if (hay('lista')) { if (d.lista != null && !W.tareas.listas.some((l) => l.id === +d.lista)) no('Esa lista no existe.', 'lista'); t.lista = d.lista == null ? null : +d.lista; }
    if (hay('pasos')) t.pasos = (d.pasos ?? []).map((p) => ({ t: p?.t ?? '', d: !!p?.d })).filter((p) => p.t !== '');
    if (hay('fecha') || hay('hora')) {
      let fecha = hay('fecha') ? d.fecha : t.fecha;
      const hora = hay('hora') ? d.hora : t.hora;
      if (!fecha && hora) fecha = W.ahora().fecha;
      if (fecha) esFecha(fecha);
      ponerFecha(t, fecha, hora);
    }
    if (hay('repeat')) { t.repeat = d.repeat ?? null; if (t.repeat && !t.fecha) ponerFecha(t, W.ahora().fecha, null); }
    if (!t.fecha) t.repeat = null;
  }
  const tareaJson = ({ base, ...t }) => t;
  const comparaHechas = (a, b) => menor(b.done_at ?? '', a.done_at ?? '');

  /** El resumen de la pantalla de recordatorios (App\Support\Recordatorios::resumen). */
  function resumenTareas(W) {
    const hoy = W.ahora().fecha;
    const cuenta = (filtro) => { const m = {}; W.tareas.hechos.forEach(([f, l, n]) => { if (filtro(l) && n) m[f] = (m[f] || 0) + n; }); return m; };
    const racha = (m) => { let n = 0; for (let f = sumar(hoy, -1); m[f]; f = sumar(f, -1)) n++; return n; };
    const todos = cuenta(() => true);
    return {
      semana: [6, 5, 4, 3, 2, 1, 0].map((i) => { const f = sumar(hoy, -i); return { fecha: f, dia: 'LMMJVSD'[diaSemana(f) - 1], n: todos[f] || 0 }; }),
      racha: racha(todos),
      grupos: Object.fromEntries(W.tareas.listas.map((l) => { const m = cuenta((x) => x === l.id); return [l.id, { dias: racha(m), hoy: m[hoy] || 0 }]; })),
    };
  }

  // ================= Calendario =================
  const COLOR = { indigo: '#9aa6ff', verde: '#7fe0a8', oro: '#f5c46b', rosa: '#ff8fb1', cian: '#6fd6ff', coral: '#ff9b8a', lila: '#c9b6ff' };
  function ocurrencias(e, desde, hasta) {
    if (!e.repeat) return e.inicio <= hasta && e.fin >= desde ? [e.inicio] : [];
    const extra = entre(e.inicio, e.fin);
    let d = sumar(desde, -extra);
    if (d < e.inicio) d = e.inicio;
    const fin = e.hasta && e.hasta < hasta ? e.hasta : hasta;
    const toca = {
      diario: () => true, laborables: () => diaSemana(d) < 6, semanal: () => diaSemana(d) === diaSemana(e.inicio),
      mensual: () => d.slice(8) === e.inicio.slice(8), anual: () => d.slice(5) === e.inicio.slice(5),
    }[e.repeat];
    const fechas = [];
    for (let n = 0; d <= fin && n < 800; d = sumar(d, 1), n++) if (toca()) fechas.push(d);
    return fechas;
  }
  function eventoDe(b) {
    const inicio = esFecha(b.inicio, 'inicio');
    if (b.fin && esFecha(b.fin, 'fin') < inicio) no('El evento no puede terminar antes de empezar.', 'fin');
    if (b.hasta && esFecha(b.hasta, 'hasta') < inicio) no('La repetición no puede terminar antes de que empiece el evento.', 'hasta');
    const todoDia = !!b.todo_dia || !b.hora;
    const fin = b.fin ?? inicio;
    const horaFin = todoDia ? null : b.hora_fin ?? null;
    if (horaFin && fin === inicio && horaFin <= b.hora) no('La hora de fin tiene que ser después de la de inicio.', 'hora_fin');
    return {
      title: texto(b.title, 255, 'title', 'Ponle un nombre al evento.'), notes: texto(b.notes, 2000, 'notes'), location: texto(b.location, 255, 'location'),
      color: b.color ?? 'indigo', todo_dia: todoDia, inicio, fin, hora: todoDia ? null : b.hora, hora_fin: horaFin, repeat: b.repeat ?? null,
      hasta: b.repeat ? b.hasta ?? null : null, aviso: b.aviso == null ? null : +b.aviso, alarma: b.alarma ?? true, importante: b.importante ?? false,
    };
  }
  /** Todo lo que hay entre dos días (App\Support\Calendario::rango). */
  function rango(W, desde, hasta) {
    const eventos = [...W.eventos.eventos].sort((a, b) => menor(a.inicio, b.inicio) || orden(a.id) - orden(b.id)).flatMap((e) => ocurrencias(e, desde, hasta).map((f) => ({ ...e, fecha: f, fecha_fin: sumar(f, entre(e.inicio, e.fin)) })));
    const recordatorios = W.tareas.tareas.filter((t) => t.fecha && t.fecha >= desde && t.fecha <= hasta).sort((a, b) => menor(a.fecha + (a.hora ?? ''), b.fecha + (b.hora ?? '')) || orden(a.id) - orden(b.id))
      .map((t) => ({ id: t.id, title: t.title, fecha: t.fecha, hora: t.hora, done: t.done, importante: t.important, repeat: t.repeat }));

    const entrenos = W.gym.entrenos.filter((w) => w.fecha >= desde && w.fecha <= hasta);
    const gym = entrenos.map((w) => ({ id: w.id, tipo: 'hecho', title: w.title, fecha: w.fecha, hora: w.hora, minutos: w.minutos, url: w.id ? `/app/gym/entrenos/${w.id}` : '/app/gym' }));
    const hoy = W.ahora().fecha;
    for (let f = desde > hoy ? desde : hoy; f <= hasta; f = sumar(f, 1)) {
      for (const r of W.gym.rutinas) {
        if (!r.dias.includes(diaSemana(f)) || entrenos.some((w) => w.fecha === f && w.rutina === r.id)) continue;
        gym.push({ id: r.id, tipo: 'plan', title: r.nombre, fecha: f, hora: r.hora, url: `/app/gym/rutinas/${r.id}` });
      }
    }

    const deporte = W.deporte.sesiones.filter((s) => s.fecha >= desde && s.fecha <= hasta).sort((a, b) => menor(a.hora ?? '', b.hora ?? '') || menor(a.fecha, b.fecha) || orden(a.id) - orden(b.id)).map((s) => {
      const d = W.deporte.deportes.find((x) => x.clave === s.sport);
      const nombre = d?.nombre ?? 'Deporte';
      return {
        id: s.id, title: s.title || nombre + (s.partido && s.rival ? ` vs ${s.rival}` : ''), deporte: nombre, fecha: s.fecha, hora: s.hora, plan: s.plan, partido: s.partido, resultado: s.resultado,
        marcador: s.a_favor != null && s.en_contra != null ? `${s.a_favor} – ${s.en_contra}` : null,
        duracion: s.duracion ? duracion(s.duracion) : null, distancia: s.distancia ? distancia(s.distancia, d?.medida) : null, calorias: s.calorias,
      };
    });

    const pagos = [...W.dinero.fijos].sort((a, b) => orden(a.id) - orden(b.id)).flatMap((f) => fechasFijo(f, desde, hasta)
      .map((fecha) => ({ id: f.id, title: f.nombre, fecha, tipo: f.tipo, monto: plata(W, f.monto), auto: f.auto })));
    return { eventos, recordatorios, gym, deporte, pagos };
  }
  function textoAviso(min, sinHora, hora) {
    if (sinHora) return min >= 1440 ? 'Mañana' : 'Hoy';
    const h = hora12(hora);
    return min === 0 ? `Ahora · ${h}` : min >= 1440 ? `Mañana · ${h}` : min >= 60 ? `En ${Math.floor(min / 60)} h · ${h}` : `En ${min} min · ${h}`;
  }
  /** Los avisos de las próximas horas (CalendarioController::alarmas). */
  function alarmas(W) {
    const ms = W.ms();
    const hoy = W.ahora().fecha;
    const [desde, hasta] = [sumar(hoy, -1), sumar(hoy, 2)];
    const lista = [];
    const cerca = (m) => m >= ms - 2 * 36e5 && m <= ms + 30 * 36e5;
    for (const e of W.eventos.eventos) {
      if (e.aviso == null) continue;
      for (const f of ocurrencias(e, desde, hasta)) {
        const m = instante(f, e.hora ?? '08:00') - e.aviso * 60000;
        if (!cerca(m)) continue;
        lista.push({ clave: `ev-${e.id}-${f}`, title: e.title, body: textoAviso(e.aviso, !e.hora, e.hora) + (e.hora ? '' : ' · todo el día') + (e.location ? ` · ${e.location}` : ''), cuando: isoServidor(m), alarma: e.alarma, importante: e.importante });
      }
    }
    for (const s of W.deporte.sesiones) {
      if (!s.plan || s.aviso == null || s.fecha < desde || s.fecha > hasta) continue;
      const m = instante(s.fecha, s.hora ?? '08:00') - s.aviso * 60000;
      if (!cerca(m)) continue;
      const d = W.deporte.deportes.find((x) => x.clave === s.sport)?.nombre ?? 'Deporte';
      const notas = s.notas && [...s.notas].length > 80 ? `${[...s.notas].slice(0, 79).join('')}…` : s.notas;
      lista.push({ clave: `dep-${s.id}`, title: s.title || (s.partido ? `Partido de ${d}${s.rival ? ` vs ${s.rival}` : ''}` : d), body: textoAviso(s.aviso, !s.hora, s.hora) + (notas ? ` · ${notas}` : ''), cuando: isoServidor(m), alarma: true, importante: false });
    }
    return lista;
  }

  // ================= Deporte =================
  const MET = { correr: 9.8, caminar: 3.8, bici: 7.5, natacion: 7, futbol: 7, baloncesto: 6.5, voleibol: 4, tenis: 7.3, boxeo: 7.8, artes: 7.5, yoga: 2.5, otro: 5 };
  const MET_TIPO = { distancia: 7, equipo: 6.5, generico: 5 };
  const CARRERAS = [[5000, '5 km'], [10000, '10 km'], [21097, 'Media maratón'], [42195, 'Maratón']];
  const duracion = (s) => { const h = Math.floor(s / 3600); const m = Math.floor((s % 3600) / 60); return h ? `${h}:${dos(m)}:${dos(s % 60)}` : `${m}:${dos(s % 60)}`; };
  const distancia = (m, medida) => (medida === 'ritmo100' || m < 1000 ? `${miles(m)} m` : `${miles(m / 1000, 2, '').replace(/0+$/, '').replace(/,$/, '')} km`);
  const ritmo = (s, m, medida) => (medida === 'velocidad' ? `${miles(m / 1000 / (s / 3600), 1, '')} km/h` : medida === 'ritmo100' ? `${duracion(redondear(s / (m / 100)))} /100 m` : `${duracion(redondear(s / (m / 1000)))} /km`);
  function met(sport, tipo, seg, metros) {
    const base = MET[sport] ?? MET_TIPO[tipo] ?? 5;
    if (!metros || seg < 60) return base;
    const v = metros / (seg / 60);
    const kmh = v * 0.06;
    if (sport === 'correr') return (0.2 * Math.min(Math.max(v, 100), 420) + 3.5) / 3.5;
    if (sport === 'caminar') return kmh > 8 ? (0.2 * v + 3.5) / 3.5 : (0.1 * Math.max(v, 40) + 3.5) / 3.5;
    if (sport === 'bici') return kmh < 16 ? 4 : kmh < 19 ? 6.8 : kmh < 22 ? 8 : kmh < 25 ? 10 : kmh < 30 ? 12 : 15.8;
    if (sport === 'natacion') return v < 30 ? 5.8 : v < 45 ? 8.3 : 9.8;
    return base;
  }
  function pesoDe(W, fecha) {
    const p = W.gym.pesos;
    const x = (fecha ? p.findLast((y) => y[0] <= fecha) ?? p[0] : p.at(-1));
    return x ? { kg: x[1], real: true } : { kg: 70, real: false };
  }
  const ponerPeso = (W, fecha, kg) => { const x = W.gym.pesos.find((y) => y[0] === fecha); if (x) x[1] = kg; else { W.gym.pesos.push([fecha, kg]); W.gym.pesos.sort((a, b) => menor(a[0], b[0])); } };
  function marcas(W) {
    const hechas = W.deporte.sesiones.filter((s) => !s.plan).sort((a, b) => menor(a.fecha, b.fecha) || orden(a.id) - orden(b.id));
    const grupos = new Map();
    hechas.forEach((s) => grupos.set(s.sport, [...(grupos.get(s.sport) ?? []), s]));
    const lista = [];
    const mejor = (l, v, menos) => l.reduce((m, s) => (!m || (menos ? v(s) < v(m) : v(s) > v(m)) ? s : m), null);
    for (const [sport, l] of grupos) {
      const d = W.deporte.deportes.find((x) => x.clave === sport);
      if (!d) continue;
      const poner = (clave, s, titulo, valor) => { if (s) lista.push({ clave: `${sport}-${clave}`, sport, titulo, valor: valor(s), sesion: s.id, fecha: s.fecha }); };
      const n = d.nombre;
      poner('duracion', mejor(l.filter((s) => s.duracion > 0), (s) => s.duracion), `${n}: sesión más larga`, (s) => duracion(s.duracion));
      if (d.tipo === 'distancia') {
        const con = l.filter((s) => s.distancia > 0);
        poner('distancia', mejor(con, (s) => s.distancia), `${n}: más distancia`, (s) => distancia(s.distancia, d.medida));
        const minimo = d.medida === 'ritmo100' ? 400 : d.medida === 'velocidad' ? 5000 : 1000;
        const validas = con.filter((s) => s.duracion > 0 && s.distancia >= minimo);
        poner('ritmo', mejor(validas, (s) => s.duracion / s.distancia, true), d.medida === 'velocidad' ? `${n}: más rápido` : `${n}: mejor ritmo`, (s) => ritmo(s.duracion, s.distancia, d.medida));
        if (sport === 'correr') for (const [m, t] of CARRERAS) poner(m, mejor(validas.filter((s) => s.distancia >= m && s.distancia <= m * 1.1), (s) => s.duracion, true), `Mejor ${t}`, (s) => duracion(s.duracion));
      }
      if (d.tipo === 'equipo') {
        poner('goles', mejor(l.filter((s) => s.goles > 0), (s) => s.goles), `${n}: más goles en un día`, (s) => `${s.goles} ${s.goles === 1 ? 'gol' : 'goles'}`);
        poner('asistencias', mejor(l.filter((s) => s.asistencias > 0), (s) => s.asistencias), `${n}: más asistencias`, (s) => `${s.asistencias} ${s.asistencias === 1 ? 'asistencia' : 'asistencias'}`);
        poner('goleada', mejor(l.filter((s) => s.resultado === 'ganado'), (s) => s.a_favor - s.en_contra), `${n}: mayor victoria`, (s) => `${s.a_favor} – ${s.en_contra}`);
      }
    }
    return lista;
  }
  const records = (antes, despues, id) => { const p = Object.fromEntries(antes.map((m) => [m.clave, m.sesion])); return despues.filter((m) => m.sesion === id && p[m.clave] !== id); };
  const totalDeporte = (l) => ({ sesiones: l.length, segundos: suma(l, 'duracion'), metros: suma(l, 'distancia'), calorias: suma(l, 'calorias') });
  function semanasDeporte(W, cuantas = 8) {
    const hoy = W.ahora().fecha;
    const desde = sumar(hoy, 1 - diaSemana(hoy) - 7 * (cuantas - 1));
    return Array.from({ length: cuantas }, (_, i) => {
      const ini = sumar(desde, i * 7);
      const l = W.deporte.sesiones.filter((s) => !s.plan && s.fecha >= ini && s.fecha <= sumar(ini, 6));
      const por = {};
      l.forEach((s) => { (por[s.sport] ??= []).push(s); });
      return { inicio: ini, ...totalDeporte(l), por_deporte: Object.fromEntries(Object.entries(por).map(([k, v]) => [k, totalDeporte(v)])) };
    });
  }
  function sesionDe(W, b) {
    const d = W.deporte.deportes.find((x) => x.clave === b.sport) ?? no('Elige un deporte.', 'sport');
    const plan = !!b.plan;
    const eq = d.tipo === 'equipo';
    const n = (v, max, campo, min = 0) => numero(v, min, max, campo);
    const s = {
      sport: b.sport, title: texto(b.title, 255, 'title'), fecha: esFecha(b.fecha), hora: b.hora ?? null,
      duracion: plan ? null : n(b.duracion, 172800, 'duracion') || null, distancia: plan || d.tipo !== 'distancia' ? null : n(b.distancia, 2e6, 'distancia') || null,
      calorias: plan ? null : n(b.calorias, 20000, 'calorias', 1), calorias_propias: !plan && b.calorias != null, partido: eq && !!b.partido,
      rival: eq ? texto(b.rival, 80, 'rival') : null, a_favor: eq && !plan ? n(b.a_favor, 999, 'a_favor') : null, en_contra: eq && !plan ? n(b.en_contra, 999, 'en_contra') : null,
      goles: eq && !plan ? n(b.goles, 999, 'goles') : null, asistencias: eq && !plan ? n(b.asistencias, 999, 'asistencias') : null, minutos: eq && !plan ? n(b.minutos, 600, 'minutos') : null,
      posicion: eq ? texto(b.posicion, 40, 'posicion') : null, vueltas: plan ? [] : (b.vueltas ?? []).map(Number), notas: texto(b.notas, 2000, 'notas'), plan, aviso: plan && b.aviso != null ? +b.aviso : null,
    };
    s.resultado = s.partido && s.a_favor != null && s.en_contra != null ? ['perdido', 'empate', 'ganado'][Math.sign(s.a_favor - s.en_contra) + 1] : null;
    if (!plan && !s.calorias_propias) s.calorias = s.duracion ? redondear(met(s.sport, d.tipo, s.duracion, s.distancia) * pesoDe(W, s.fecha).kg * s.duracion / 3600) : null;
    return s;
  }
  function leerDeporte(W) {
    const S = W.deporte.sesiones;
    const semanas = semanasDeporte(W);
    const actual = semanas.at(-1);
    return {
      deportes: W.deporte.deportes,
      sesiones: S.filter((s) => !s.plan).sort((a, b) => menor(b.fecha, a.fecha) || menor(b.hora ?? '', a.hora ?? '') || orden(b.id) - orden(a.id)).slice(0, 300),
      planeadas: S.filter((s) => s.plan).sort((a, b) => menor(a.fecha, b.fecha) || menor(a.hora ?? '', b.hora ?? '')),
      marcas: marcas(W), semanas,
      metas: W.deporte.metas.map((g) => {
        const x = g.sport ? actual.por_deporte[g.sport] ?? totalDeporte([]) : actual;
        return { ...g, lleva: { sesiones: x.sesiones, minutos: Math.floor(x.segundos / 60), km: redondear(x.metros / 1000, 1), kcal: x.calorias }[g.metrica] };
      }),
      peso: pesoDe(W),
    };
  }

  // ================= Alimentación =================
  const COMIDAS = ['desayuno', 'almuerzo', 'cena', 'snack'];
  const ACTIVIDAD = { sentado: 1.2, ligero: 1.375, activo: 1.55 };
  const entradaJson = (e) => ({ id: e.id, comida: e.comida, food: e.food, nombre: e.name, cantidad: e.qty, unidad: e.unit, kcal: redondear(e.kcal), proteina: redondear(e.protein, 1), carbos: redondear(e.carbs, 1), grasa: redondear(e.fat, 1) });
  const guardadaJson = (g) => ({ id: g.id, nombre: g.nombre, items: g.items.map((i) => ({ nombre: i.name, cantidad: i.qty, unidad: i.unit, kcal: redondear(i.kcal) })), kcal: redondear(suma(g.items, 'kcal')), proteina: redondear(suma(g.items, 'protein'), 1) });
  const totalesComida = (l) => ({ kcal: redondear(suma(l, 'kcal')), proteina: redondear(suma(l, 'protein'), 1), carbos: redondear(suma(l, 'carbs'), 1), grasa: redondear(suma(l, 'fat'), 1) });
  const copiaEntrada = ({ food, name, qty, unit, kcal, protein, carbs, fat }) => ({ food, name, qty, unit, kcal, protein, carbs, fat });
  function alimento(W, clave) {
    const c = W.comida.catalogo[clave];
    if (c) return { nombre: c[0], unidad: c[1], base: 100, kcal: c[2], proteina: c[3], carbos: c[4], grasa: c[5] };
    return W.comida.propios.find((p) => p.clave === clave) ?? null;
  }
  function valoresEntrada(W, b) {
    if (b.food) {
      const a = alimento(W, b.food) ?? no('Ese alimento no existe.', 'food');
      const q = numero(b.cantidad, 0.1, 10000, 'cantidad', 'Escribe cuánto comiste.') ?? no('Escribe cuánto comiste.', 'cantidad');
      const x = q / a.base;
      return { food: b.food, name: a.nombre, qty: q, unit: a.unidad, kcal: redondear(a.kcal * x, 1), protein: redondear(a.proteina * x, 1), carbs: redondear(a.carbos * x, 1), fat: redondear(a.grasa * x, 1) };
    }
    if (!['food', 'nombre', 'kcal', 'cantidad'].some((k) => Object.hasOwn(b, k))) return {};
    const cuantos = numero(b.cantidad, 0.1, 10000, 'cantidad', 'Escribe cuánto comiste.') ?? 1;
    return {
      food: null, qty: cuantos === 1 ? null : cuantos, unit: cuantos === 1 ? null : 'u', name: texto(b.nombre, 80, 'nombre', 'Escribe qué comiste.'),
      kcal: numero(b.kcal, 0, 20000, 'kcal', 'Escribe las calorías.') ?? no('Escribe las calorías.', 'kcal'),
      protein: numero(b.proteina, 0, 2000, 'proteina', null, 0), carbs: numero(b.carbos, 0, 2000, 'carbos', null, 0), fat: numero(b.grasa, 0, 2000, 'grasa', null, 0),
    };
  }
  const edadDe = (n, hoy) => (n ? +hoy.slice(0, 4) - +n.slice(0, 4) - (hoy.slice(5) < n.slice(5) ? 1 : 0) : null);
  function perfilComida(W) {
    const { objetivo_propio: propio, objetivo_gym: gym, ...p } = W.comida.perfil;
    const edad = edadDe(p.nacimiento, W.ahora().fecha);
    return { ...p, edad, peso: W.gym.pesos.at(-1)?.[1] ?? null, objetivo: propio ?? ({ grasa: 'bajar', musculo: 'subir' }[gym] ?? 'mantener'), menor: edad != null && edad < 18 };
  }
  function metaComida(W) {
    const p = perfilComida(W);
    const m = W.comida.manual;
    const completo = !!(p.sexo && p.edad && p.altura && p.peso);
    const kg = p.peso ?? 70;
    let [gasto, kcal, porKg, nota] = [null, 2000, 1.6, null];
    if (completo) {
      gasto = (10 * kg + 6.25 * p.altura - 5 * p.edad + (p.sexo === 'mujer' ? -161 : 5)) * ACTIVIDAD[p.actividad];
      let o = p.objetivo;
      if (p.menor && o === 'bajar') { o = 'mantener'; nota = 'Como estás creciendo, la meta no baja de lo que gastas. Para bajar de peso, consulta con un profesional.'; }
      kcal = Math.max(gasto * { bajar: 0.8, mantener: 1, subir: 1.1 }[o], p.sexo === 'mujer' ? 1200 : 1500);
      porKg = p.menor ? 1.2 : { bajar: 2, mantener: 1.6, subir: 1.8 }[o];
    }
    const auto = redondear(kcal / 10) * 10;
    kcal = m.kcal || auto;
    const proteina = m.proteina || redondear(kg * porKg);
    const grasa = m.grasa || redondear(kcal * 0.27 / 9);
    const vaso = m.vaso_ml || 250;
    return {
      kcal, proteina, carbos: m.carbos || Math.max(0, redondear((kcal - proteina * 4 - grasa * 9) / 4)), grasa,
      agua: m.agua || Math.min(16, Math.max(6, redondear(kg * 35 / vaso))), vaso_ml: vaso, auto, gasto: gasto ? redondear(gasto) : null,
      manual: { kcal: !!m.kcal, proteina: !!m.proteina, carbos: !!m.carbos, grasa: !!m.grasa, agua: !!m.agua }, completo, nota,
    };
  }
  const aguaDe = (W, f) => W.comida.agua.find((a) => a[0] === f)?.[1] ?? 0;
  function quemadas(W, f) {
    const deporte = suma(W.deporte.sesiones.filter((s) => !s.plan && s.fecha === f), 'calorias');
    const kg = pesoDe(W, f).kg;
    const gym = redondear(suma(W.gym.entrenos.filter((w) => w.fecha === f && w.minutos != null), (w) => 5 * kg * Math.min(w.minutos, 180) / 60));
    return { deporte, gym, total: deporte + gym };
  }
  function leerComida(W, fecha) {
    const C = W.comida;
    const hoy = W.ahora().fecha;
    const f = /^\d{4}-\d{2}-\d{2}$/.test(fecha ?? '') ? fecha : hoy;
    const del = (d) => C.entradas.filter((e) => e.fecha === d);
    const dia = del(f);
    const dias = new Set([...C.antes, ...C.entradas.map((e) => e.fecha)]);
    let racha = 0;
    for (let d = dias.has(hoy) ? hoy : sumar(hoy, -1); dias.has(d); d = sumar(d, -1)) racha++;
    const veces = new Map();
    const desde = sumar(hoy, -60);
    [...C.entradas].sort((a, b) => orden(b.id) - orden(a.id)).forEach((e) => { if (!e.food || e.fecha < desde) return; const x = veces.get(e.food); if (x) x.veces++; else veces.set(e.food, { clave: e.food, cantidad: e.qty, veces: 1 }); });
    return {
      hoy,
      dia: { fecha: f, comidas: Object.fromEntries(COMIDAS.map((c) => [c, dia.filter((e) => e.comida === c).map(entradaJson)])), totales: totalesComida(dia), agua: aguaDe(W, f), quemadas: quemadas(W, f) },
      semana: [6, 5, 4, 3, 2, 1, 0].map((i) => { const d = sumar(f, -i); const l = del(d); return { fecha: d, registros: l.length, agua: aguaDe(W, d), ...totalesComida(l) }; }),
      racha, meta: metaComida(W), perfil: perfilComida(W), ajustes: C.ajustes,
      propios: [...C.propios].sort(porTexto('nombre')), favoritos: C.favoritos,
      frecuentes: [...veces.values()].sort((a, b) => b.veces - a.veces).slice(0, 12),
      guardadas: [...C.guardadas].sort(porTexto('nombre')).map(guardadaJson),
    };
  }

  // ================= Dinero =================
  /** "1.250.000,50" → 1250000.5 (los puntos son miles; la coma, decimales). */
  function montoDe(v) {
    if (typeof v !== 'string') return v ?? null;
    const m = v.replace(/[ $]/g, '');
    return (/^-?[\d.]+(,\d{1,2})?$/.test(m) ? m.replaceAll('.', '').replace(',', '.') : m) || null;
  }
  const monto = (v, campo = 'monto', msg = 'Escribe el monto.', min = 0.01) => { const n = montoDe(v); return n == null ? no(msg, campo) : redondear(numero(n, min, 9999999999, campo, msg), 2); };
  const plata = (W, x) => { const m = W.dinero.moneda; const t = miles(x, W.dinero.sin_decimales.includes(m) ? 0 : 2); return m === 'EUR' ? `${t} €` : `${W.dinero.simbolos[m] ?? '$'} ${t}`; };
  const mia = (lista, id, campo, msg) => (id == null ? null : lista.some((x) => x.id === +id) ? +id : no(msg ?? 'Ese dato ya no existe.', campo));
  const cuentaDe = (W, id, falta = 'Elige una cuenta.') => (id == null ? (falta ? no(falta, 'cuenta') : null) : mia(W.dinero.cuentas, id, 'cuenta', 'Elige una cuenta.'));
  function moverPlata(W, t, x) { // x: 1 al anotar, -1 al borrar
    const c = W.dinero.cuentas.find((y) => y.id === t.cuenta);
    if (c) c.saldo = redondear(c.saldo + x * t.signo * t.monto, 2);
    const d = W.dinero.cuentas.find((y) => y.id === t.destino);
    if (d) d.saldo = redondear(d.saldo + x * t.monto, 2);
    const g = t.tipo === 'ahorro' && W.dinero.metas.find((y) => y.id === t.meta);
    if (g) g.lleva = redondear(g.lleva + x * t.monto, 2);
    const p = t.tipo === 'abono' && W.dinero.deudas.find((y) => y.id === t.deuda);
    if (p) { p.abonado = redondear(p.abonado + x * t.monto, 2); p.pendiente = redondear(Math.max(0, p.monto - p.abonado), 2); }
  }
  function anotar(W, id, d) {
    const t = { id, tipo: null, monto: 0, signo: -1, cuenta: null, destino: null, categoria: null, meta: null, deuda: null, fijo: null, fecha: null, nota: null, ...d };
    W.dinero.movimientos.push(t);
    W.dinero.usa = true;
    moverPlata(W, t, 1);
    return t;
  }
  function movimientoDe(W, b) {
    if (!['gasto', 'ingreso', 'transferencia'].includes(b.tipo)) no('Elige qué es.', 'tipo');
    const tr = b.tipo === 'transferencia';
    const m = monto(b.monto);
    const cuenta = cuentaDe(W, b.cuenta);
    if (tr && b.destino == null) no('Elige a qué cuenta pasa.', 'destino');
    if (tr && +b.destino === cuenta) no('Elige otra cuenta de destino.', 'destino');
    const categoria = tr ? null : mia(W.dinero.categorias, b.categoria, 'categoria');
    if (categoria && W.dinero.categorias.find((c) => c.id === categoria).tipo !== b.tipo) no(`Esa categoría no es de ${b.tipo === 'gasto' ? 'gastos.' : 'ingresos.'}`, 'categoria');
    return { tipo: b.tipo, monto: m, signo: b.tipo === 'ingreso' ? 1 : -1, cuenta, destino: tr ? mia(W.dinero.cuentas, b.destino, 'destino') : null, categoria, fecha: esFecha(b.fecha), nota: texto(b.nota, 120, 'nota') };
  }
  function alerta(W, t) {
    const c = t.tipo === 'gasto' && t.categoria && W.dinero.categorias.find((x) => x.id === t.categoria);
    if (!c?.presupuesto) return null;
    const total = suma(W.dinero.movimientos.filter((x) => x.tipo === 'gasto' && x.categoria === c.id && x.fecha.slice(0, 7) === t.fecha.slice(0, 7)), 'monto');
    const antes = total - t.monto;
    const nivel = total > c.presupuesto && antes <= c.presupuesto ? 'pasado' : total >= c.presupuesto * 0.8 && antes < c.presupuesto * 0.8 ? 'cerca' : null;
    return nivel ? { nivel, categoria: c.nombre, gastado: redondear(total, 2), presupuesto: c.presupuesto } : null;
  }
  const siguienteFijo = (f, fecha) => sumarMeses(fecha, f.frecuencia === 'anual' ? 12 : 1);
  function fechasFijo(f, desde, hasta) {
    const lista = [];
    const dia = f.fecha.slice(8);
    let d = f.fecha;
    for (let i = 0; i < 30 && d <= hasta; i++) {
      if (d >= desde) lista.push(d);
      d = siguienteFijo(f, d);
      if (d.slice(8) !== dia && diasDelMes(d) >= +dia) d = d.slice(0, 8) + dia;
    }
    return lista;
  }
  function fijoDe(W, b) {
    return {
      nombre: texto(b.nombre, 60, 'nombre', 'Ponle un nombre (ej. Arriendo).'), tipo: b.tipo, monto: monto(b.monto), cuenta: cuentaDe(W, b.cuenta, null), categoria: mia(W.dinero.categorias, b.categoria, 'categoria'),
      frecuencia: b.frecuencia, fecha: esFecha(b.fecha, 'fecha', 'Elige la próxima fecha.'), aviso: b.aviso == null ? null : +b.aviso, auto: !!b.auto,
    };
  }
  const colorDe = (c) => (/^#[0-9a-f]{6}$/i.test(c ?? '') ? c : no('Elige un color.', 'color'));
  const cuentaNueva = (b) => ({ nombre: texto(b.nombre, 40, 'nombre', 'Ponle un nombre a la cuenta.'), tipo: b.tipo, color: colorDe(b.color), inicial: b.inicial == null ? 0 : redondear(numero(montoDe(b.inicial), -9999999999, 9999999999, 'inicial', 'Revisa el saldo.'), 2) });
  const categoriaNueva = (b) => { const p = numero(montoDe(b.presupuesto), 0, 9999999999, 'presupuesto', 'Revisa el presupuesto.'); return { nombre: texto(b.nombre, 30, 'nombre', 'Ponle un nombre a la categoría.'), tipo: b.tipo, icono: b.icono, color: colorDe(b.color), presupuesto: b.tipo === 'gasto' && p ? redondear(p, 2) : null }; };
  const metaNueva = (b) => ({ nombre: texto(b.nombre, 40, 'nombre', 'Ponle un nombre (ej. Viaje).'), meta: monto(b.meta, 'meta', 'Escribe cuánto quieres ahorrar.', 1), fecha: b.fecha ? esFecha(b.fecha) : null, color: colorDe(b.color) });
  function metaJson(g, hoy) {
    const falta = Math.max(0, g.meta - g.lleva);
    let porMes = null;
    if (g.fecha && falta > 0) { let n = 0; while (n < 1200 && sumarMeses(hoy, n) < g.fecha) n++; porMes = redondear(falta / Math.max(1, n), 2); }
    return { id: g.id, nombre: g.nombre, meta: g.meta, lleva: g.lleva, falta, fecha: g.fecha, color: g.color, por_mes: porMes, lista: g.lista };
  }
  function porCategoria(l) {
    const m = new Map();
    l.forEach((t) => m.set(t.categoria, (m.get(t.categoria) ?? 0) + t.monto));
    return [...m].map(([categoria, total]) => ({ categoria, total: redondear(total, 2) })).sort((a, b) => b.total - a.total);
  }
  function mesDinero(W, mes) {
    const hoy = W.ahora().fecha;
    const l = W.dinero.movimientos.filter((t) => t.fecha.slice(0, 7) === mes);
    const gastos = l.filter((t) => t.tipo === 'gasto');
    const ingresos = l.filter((t) => t.tipo === 'ingreso');
    const total = redondear(suma(gastos, 'monto'), 2);
    const n = diasDelMes(`${mes}-01`);
    return {
      mes, ingresos: redondear(suma(ingresos, 'monto'), 2), gastos: total, ahorrado: redondear(suma(l.filter((t) => t.tipo === 'ahorro'), 'monto'), 2),
      por_categoria: porCategoria(gastos), ingresos_por_categoria: porCategoria(ingresos),
      dias: Array.from({ length: n }, (_, i) => redondear(suma(gastos.filter((t) => t.fecha === `${mes}-${dos(i + 1)}`), 'monto'), 2)),
      proyeccion: hoy.slice(0, 7) === mes ? redondear(total / +hoy.slice(8) * n, 2) : null,
      movimientos: l.sort((a, b) => menor(b.fecha, a.fecha) || orden(b.id) - orden(a.id)),
    };
  }
  function leerDinero(W, pedido) {
    const N = W.dinero;
    const hoy = W.ahora().fecha;
    const mes = /^\d{4}-(0[1-9]|1[0-2])$/.test(pedido ?? '') ? pedido : hoy.slice(0, 7);
    return {
      hoy, siguiendo: N.siguiendo ?? [], moneda: N.moneda, cuentas: [...N.cuentas].sort((a, b) => a.archivada - b.archivada), categorias: N.categorias, mes: mesDinero(W, mes),
      meses: [5, 4, 3, 2, 1, 0].map((i) => { const m = sumarMeses(`${mes}-01`, -i).slice(0, 7); const l = N.movimientos.filter((t) => t.fecha.slice(0, 7) === m); return { mes: m, ingresos: redondear(suma(l.filter((t) => t.tipo === 'ingreso'), 'monto'), 2), gastos: redondear(suma(l.filter((t) => t.tipo === 'gasto'), 'monto'), 2) }; }),
      fijos: [...N.fijos].sort((a, b) => menor(a.fecha, b.fecha) || orden(a.id) - orden(b.id)),
      metas: N.metas.map((g) => metaJson(g, hoy)).sort((a, b) => a.lista - b.lista || orden(a.id) - orden(b.id)),
      deudas: [...N.deudas].sort((a, b) => a.cerrada - b.cerrada || menor(a.fecha ?? '', b.fecha ?? '') || orden(a.id) - orden(b.id)),
      ...(mes < N.desde ? { incompleto: true } : {}),
    };
  }

  // ================= Música =================
  const ICONO_MOMENTO = { entrenar: 'pesa', enfocar: 'foco', dormir: 'luna', otra: 'nota' };
  function enfoque(W) {
    const hoy = W.ahora().fecha;
    const m = Object.fromEntries(W.musica.dias.map(([f, minutos, sesiones]) => [f, { minutos, sesiones }]));
    let racha = 0;
    for (let d = m[hoy] ? hoy : sumar(hoy, -1); m[d]; d = sumar(d, -1)) racha++;
    return { config: W.musica.enfoque.config, hoy: m[hoy] ?? { minutos: 0, sesiones: 0 }, racha, semana: [6, 5, 4, 3, 2, 1, 0].map((i) => { const f = sumar(hoy, -i); return { fecha: f, minutos: m[f]?.minutos ?? 0 }; }) };
  }
  const usoMusica = (W) => ({ bytes: suma(W.musica.canciones, 'tamano'), max: W.musica.uso.max, canciones: W.musica.canciones.length });
  const listaMusica = (b) => ({ nombre: texto(b.nombre, 40, 'nombre', 'Ponle un nombre a la lista.'), momento: b.momento, color: colorDe(b.color), icono: ICONO_MOMENTO[b.momento] ?? 'nota' });

  // ================= Inicio =================
  /** Lo que se ve en Inicio (App\Support\Inicio), para rearmarlo sin internet. */
  function inicio(W) {
    const hoy = W.ahora().fecha;
    const r = rango(W, hoy, hoy);
    const fila = (tipo, id, titulo, x) => ({ tipo, id, titulo, detalle: '', hora: null, fin: null, hecho: false, en_curso: false, importante: false, fecha: null, repite: false, ...x });
    const LILA = '#9aa6ff';
    const DORADO = '#f5c46b';
    const filas = [
      ...r.eventos.map((e) => {
        const hoyMismo = e.fecha === hoy && e.hora;
        const acaba = hoyMismo && e.hora_fin && e.fecha_fin === hoy;
        return fila('evento', e.id, e.title, { detalle: [acaba ? `Hasta las ${hora12(e.hora_fin)}` : null, e.location].filter(Boolean).join(' · '), hora: hoyMismo ? e.hora : null, fin: acaba ? e.hora_fin : null, color: COLOR[e.color] ?? LILA, icono: 'calendario', url: '/app/calendario' });
      }),
      ...r.gym.map((g) => fila('gym', g.id, g.title, { detalle: g.tipo === 'plan' ? 'Entreno de hoy' : g.minutos == null ? 'En curso' : `${g.minutos} min de entreno`, hora: g.hora, color: '#7fe0a8', icono: 'pesa', url: g.tipo === 'plan' ? '/app/gym' : g.url, hecho: g.tipo === 'hecho' && g.minutos != null, en_curso: g.tipo === 'hecho' && g.minutos == null })),
      ...r.deporte.map((d) => fila('deporte', d.id, d.title, { detalle: [d.marcador, d.distancia, d.duracion].filter(Boolean).join(' · ') || d.deporte, hora: d.hora, color: '#ffa26b', icono: 'rayo', url: '/app/deporte', hecho: !d.plan })),
      ...r.pagos.map((p) => fila('pago', p.id, p.title, { detalle: (p.tipo === 'ingreso' ? 'Te entran ' : 'Toca pagar ') + p.monto, color: DORADO, icono: 'moneda', url: '/app/dinero' })),
    ];
    const cuando = (t) => {
      const n = entre(hoy, t.fecha);
      const [a, m, d] = t.fecha.split('-').map(Number);
      const dia = n === 1 ? 'Mañana' : n === -1 ? 'Ayer' : `${t.fecha.slice(0, 4) === hoy.slice(0, 4) ? `${DIA[diaSemana(t.fecha) - 1]} ${d} ${MES[m - 1]}` : `${d} ${MES[m - 1]} ${a}`}`;
      return t.hora ? `${dia} · ${hora12(t.hora).replace(' p. m.', ' pm').replace(' a. m.', ' am')}` : dia;
    };
    const recordatorio = (t) => fila('recordatorio', t.id, t.title, {
      detalle: [t.fecha && t.fecha !== hoy ? cuando(t) : null, t.repeat ? REPETIR[t.repeat] : null].filter(Boolean).join(' · '), hora: t.fecha === hoy ? t.hora : null, color: t.important ? DORADO : LILA, icono: 'check', url: '/app/recordatorios',
      hecho: t.done, importante: t.important, fecha: t.fecha, hora_real: t.hora, repite: !!t.repeat && !!t.fecha,
    });
    const momento = (t) => (t.fecha ? `${t.fecha} ${t.hora ?? '00:00'}` : '');
    const pend = W.tareas.tareas.filter((t) => !t.done).sort((a, b) => menor(momento(a), momento(b)) || b.important - a.important || orden(b.id) - orden(a.id));
    const hechas = W.tareas.tareas.filter((t) => t.done && t.fecha === hoy && W.ms() - Date.parse(t.done_at) < 2 * 864e5);
    filas.push(...[...pend.filter((t) => t.fecha === hoy), ...hechas].map(recordatorio));
    const importantes = (l) => [...l].sort((a, b) => b.important - a.important);
    const sinFecha = importantes(pend.filter((t) => !t.fecha));
    const agenda = {
      atrasados: importantes(pend.filter((t) => t.fecha && t.fecha < hoy)).map(recordatorio),
      con_hora: filas.filter((f) => f.hora).sort((a, b) => menor(a.hora, b.hora)),
      sin_hora: filas.filter((f) => !f.hora).sort((a, b) => a.hecho - b.hecho),
      proximos: pend.filter((t) => t.fecha > hoy).slice(0, 3).map(recordatorio),
      sin_fecha: sinFecha.slice(0, 3).map(recordatorio),
      sin_fecha_mas: Math.max(0, sinFecha.length - 3),
    };
    const mes = mesDinero(W, hoy.slice(0, 7));
    const fijo = W.dinero.fijos.filter((f) => f.tipo === 'gasto' && f.fecha >= hoy).sort((a, b) => menor(a.fecha, b.fecha))[0];
    const faltan = fijo && entre(hoy, fijo.fecha);
    const semanas = semanasDeporte(W, 6);
    const prox = W.deporte.sesiones.filter((s) => s.plan && s.fecha >= hoy).sort((a, b) => menor(a.fecha, b.fecha) || menor(a.hora ?? '', b.hora ?? ''))[0];
    const deHoy = W.comida.entradas.filter((e) => e.fecha === hoy);
    return {
      hoy, agenda, hechos: suma(W.tareas.hechos.filter((h) => h[0] === hoy), (h) => h[2]),
      comida: { lista: W.comida.perfil.listo, meta: metaComida(W), totales: totalesComida(deHoy), agua: aguaDe(W, hoy) },
      dinero: {
        usa: W.dinero.usa, mes: plata(W, mes.gastos), hoy: plata(W, mes.dias[+hoy.slice(8) - 1] || 0), dias: mes.dias.slice(0, +hoy.slice(8)),
        proximo: fijo ? { nombre: fijo.nombre, monto: plata(W, fijo.monto), cuando: faltan === 0 ? 'hoy' : faltan === 1 ? 'mañana' : faltan < 15 ? `en ${faltan} días` : `el ${+fijo.fecha.slice(8)} de ${MESES[+fijo.fecha.slice(5, 7) - 1]}` } : null,
      },
      deporte: {
        usa: W.deporte.sesiones.length > 0, semana: semanas.at(-1), semanas, duracion: duracion(semanas.at(-1).segundos), distancia: distancia(semanas.at(-1).metros),
        proxima: prox ? `${prox.title || (W.deporte.deportes.find((d) => d.clave === prox.sport)?.nombre ?? 'Deporte')} · ${DIA[diaSemana(prox.fecha) - 1]} ${+prox.fecha.slice(8)} ${MES[+prox.fecha.slice(5, 7) - 1]}` : null,
      },
      enfoque: enfoque(W),
    };
  }

  // ================= Los cambios: [método, dirección, partes que toca, qué hace, ids que crea] =================
  const RUTAS = [];
  const ruta = (metodo, dir, partes, hacer, ids) => RUTAS.push({ metodo, re: new RegExp(`^${dir.replace(/\{(\w+)\}/g, '(?<$1>[^/]+)')}$`), partes: partes.split(' '), hacer, ids: ids ?? (() => []) });
  const suId = (j) => [j.id];
  const ok = { ok: true };

  // Recordatorios
  ruta('POST', '/api/tasks', 'tareas', (W, b, p, id) => {
    const t = { id: id(), title: null, notes: null, done: false, important: false, repeat: null, fecha: null, hora: null, lista: null, pasos: [], alarma: null, imagenes: [], done_at: null, created_at: isoServidor(W.ms()), base: null };
    llenarTarea(W, t, { ...b, title: b.title ?? null });
    W.tareas.tareas.push(t);
    return [201, tareaJson(t)];
  }, suId);
  ruta('PATCH', '/api/tasks/{id}', 'tareas', (W, b, p) => {
    const t = buscar(W.tareas.tareas, p.id);
    const estaba = t.done;
    const x = clon(t);
    llenarTarea(W, x, b);
    if (b.deshacer) anotarHecho(W, x, -1);
    let repetido = false;
    if (b.done && !estaba) {
      anotarHecho(W, x, 1);
      if (x.repeat && x.fecha) { const [f, h] = siguienteTarea(x, W.ahora()); x.done = false; x.fecha = f; if (x.hora) x.hora = h; repetido = true; } else x.done_at = isoServidor(W.ms());
    } else if (Object.hasOwn(b, 'done')) x.done_at = b.done ? isoServidor(W.ms()) : null;
    Object.assign(t, x);
    return [200, { ...tareaJson(t), repetido }];
  });
  ruta('POST', '/api/tasks/{id}/posponer', 'tareas', (W, b, p) => {
    const t = buscar(W.tareas.tareas, p.id);
    if (!Object.hasOwn(POSPONER, b.cuanto ?? '')) no('Elige cuánto.', 'cuanto');
    const x = b.cuanto === 'manana' ? { fecha: sumar(W.ahora().fecha, 1), hora: '09:00' } : local(W.ms() + POSPONER[b.cuanto] * 60000);
    const base = t.repeat ? t.base ?? (t.fecha && `${t.fecha} ${t.hora ?? '00:00'}`) : null;
    ponerFecha(t, x.fecha, x.hora);
    if (base) t.base = base;
    return [200, tareaJson(t)];
  });
  ruta('DELETE', '/api/tasks/{id}', 'tareas', (W, b, p) => { quitar(W.tareas.tareas, p.id); return [204, null]; });
  ruta('DELETE', '/api/tasks/{id}/imagenes/{nombre}', 'tareas', (W, b, p) => { const t = buscar(W.tareas.tareas, p.id); t.imagenes = t.imagenes.filter((i) => i.nombre !== decodeURIComponent(p.nombre)); return [200, tareaJson(t)]; });
  const listaTareas = (b) => { if (b.name != null) texto(b.name, 40, 'name'); return { ...(b.name != null ? { name: b.name } : {}), ...(b.color ? { color: b.color } : {}), ...(Object.hasOwn(b, 'racha') ? { racha: !!b.racha } : {}) }; };
  ruta('POST', '/api/listas', 'tareas', (W, b, p, id) => {
    if (W.tareas.listas.length >= W.tareas.max.listas) no(`Llegaste al máximo de ${W.tareas.max.listas} grupos.`);
    if (b.name == null) no('Ponle un nombre al grupo.', 'name');
    const l = { id: id(), name: '', color: 'indigo', racha: false, ...listaTareas(b) };
    W.tareas.listas.push(l);
    return [201, l];
  }, suId);
  ruta('PATCH', '/api/listas/{id}', 'tareas', (W, b, p) => [200, Object.assign(buscar(W.tareas.listas, p.id), listaTareas(b))]);
  ruta('DELETE', '/api/listas/{id}', 'tareas', (W, b, p) => { const l = quitar(W.tareas.listas, p.id); W.tareas.tareas.forEach((t) => { if (t.lista === l.id) t.lista = null; }); return [204, null]; });

  // Calendario
  ruta('POST', '/api/eventos', 'eventos', (W, b, p, id) => { const e = { id: 0, ...eventoDe(b) }; e.id = id(); W.eventos.eventos.push(e); return [201, e]; }, suId);
  ruta('PATCH', '/api/eventos/{id}', 'eventos', (W, b, p) => [200, Object.assign(buscar(W.eventos.eventos, p.id), eventoDe(b))]);
  ruta('DELETE', '/api/eventos/{id}', 'eventos', (W, b, p) => { quitar(W.eventos.eventos, p.id); return [200, ok]; });

  // Deporte
  ruta('POST', '/api/deporte/sesiones', 'deporte', (W, b, p, id) => {
    const antes = marcas(W);
    const s = { id: 0, ...sesionDe(W, b) };
    s.id = id();
    W.deporte.sesiones.push(s);
    return [201, { sesion: s, records: records(antes, marcas(W), s.id) }];
  }, (j) => [j.sesion.id]);
  ruta('PATCH', '/api/deporte/sesiones/{id}', 'deporte', (W, b, p) => { const antes = marcas(W); const s = Object.assign(buscar(W.deporte.sesiones, p.id), sesionDe(W, b)); return [200, { sesion: s, records: records(antes, marcas(W), s.id) }]; });
  ruta('DELETE', '/api/deporte/sesiones/{id}', 'deporte', (W, b, p) => { quitar(W.deporte.sesiones, p.id); return [200, ok]; });
  ruta('POST', '/api/deporte/deportes', 'deporte', (W, b, p, id) => {
    if (!Object.hasOwn(MET_TIPO, b.tipo ?? '')) no('Elige el tipo.', 'tipo');
    const d = { clave: '', nombre: texto(b.nombre, 40, 'nombre', 'Ponle un nombre al deporte.'), tipo: b.tipo, propio: true, icono: { distancia: 'correr', equipo: 'balon', generico: 'rayo' }[b.tipo], medida: b.tipo === 'distancia' ? 'ritmo' : null, met: MET_TIPO[b.tipo] };
    d.clave = `u${id()}`;
    W.deporte.deportes.push(d);
    const propio = (x) => x.propio;
    W.deporte.deportes = [...W.deporte.deportes.filter((x) => !propio(x)), ...W.deporte.deportes.filter(propio).sort(porTexto('nombre'))];
    return [201, d];
  }, (j) => [+j.clave.slice(1)]);
  ruta('DELETE', '/api/deporte/deportes/{id}', 'deporte', (W, b, p) => { const c = `u${p.id}`; const D = W.deporte; D.deportes = D.deportes.filter((d) => d.clave !== c); D.sesiones = D.sesiones.filter((s) => s.sport !== c); D.metas = D.metas.filter((g) => g.sport !== c); return [200, ok]; });
  ruta('POST', '/api/deporte/metas', 'deporte', (W, b, p, id) => {
    if (W.deporte.metas.length >= 6) no('Llegaste al máximo de metas.');
    if (b.sport && !W.deporte.deportes.some((d) => d.clave === b.sport)) no('Elige un deporte.', 'sport');
    const meta = numero(b.meta, 1, 10000, 'meta', 'La meta tiene que ser de al menos 1.') ?? no('La meta tiene que ser de al menos 1.', 'meta');
    const g = { id: id(), metrica: b.metrica, sport: b.sport ?? null, meta };
    W.deporte.metas.push(g);
    return [201, { ok: true, id: g.id }];
  }, (j) => [j.id]);
  ruta('DELETE', '/api/deporte/metas/{id}', 'deporte', (W, b, p) => { quitar(W.deporte.metas, p.id); return [200, ok]; });

  // Alimentación
  const enComida = (b) => { esFecha(b.fecha); if (!COMIDAS.includes(b.comida)) no('Elige la comida.', 'comida'); return { fecha: b.fecha, comida: b.comida }; };
  const deComida = (W, f, c) => W.comida.entradas.filter((e) => e.fecha === f && e.comida === c);
  ruta('POST', '/api/alimentacion/entradas', 'comida', (W, b, p, id) => {
    const v = { ...enComida(b), ...valoresEntrada(W, { nombre: null, ...b }) };
    const e = { id: id(), ...v };
    W.comida.entradas.push(e);
    return [201, { entrada: entradaJson(e) }];
  }, (j) => [j.entrada.id]);
  ruta('PATCH', '/api/alimentacion/entradas/{id}', 'comida', (W, b, p) => { const e = buscar(W.comida.entradas, p.id); Object.assign(e, valoresEntrada(W, b), b.comida ? { comida: b.comida } : {}); return [200, { entrada: entradaJson(e) }]; });
  ruta('DELETE', '/api/alimentacion/entradas/{id}', 'comida', (W, b, p) => { quitar(W.comida.entradas, p.id); return [200, ok]; });
  const copiar = (W, items, donde, id) => items.forEach((i) => W.comida.entradas.push({ id: id(), ...donde, ...copiaEntrada(i) }));
  ruta('POST', '/api/alimentacion/repetir', 'comida', (W, b, p, id) => {
    const l = deComida(W, b.desde, b.comida);
    if (!l.length) no('Ese día no registraste esta comida.');
    copiar(W, l, enComida(b), id);
    return [201, { copiadas: l.length }];
  }, (j) => j.ids ?? []);
  ruta('POST', '/api/alimentacion/guardadas', 'comida', (W, b, p, id) => {
    if (W.comida.guardadas.length >= 30) no('Llegaste al máximo de comidas guardadas.');
    const nombre = texto(b.nombre, 60, 'nombre', 'Ponle un nombre.');
    const l = deComida(W, b.fecha, b.comida);
    if (!l.length) no('Esta comida está vacía.');
    const g = { id: id(), nombre, items: l.map(copiaEntrada) };
    W.comida.guardadas.push(g);
    return [201, guardadaJson(g)];
  }, suId);
  ruta('POST', '/api/alimentacion/guardadas/{id}/usar', 'comida', (W, b, p, id) => { const g = buscar(W.comida.guardadas, p.id); copiar(W, g.items, enComida(b), id); return [201, { copiadas: g.items.length }]; }, (j) => j.ids ?? []);
  ruta('DELETE', '/api/alimentacion/guardadas/{id}', 'comida', (W, b, p) => { quitar(W.comida.guardadas, p.id); return [200, ok]; });
  ruta('POST', '/api/alimentacion/alimentos', 'comida', (W, b, p, id) => {
    if (W.comida.propios.length >= 200) no('Llegaste al máximo de alimentos propios.');
    const a = {
      clave: '', nombre: texto(b.nombre, 60, 'nombre', 'Ponle un nombre.'), unidad: b.unidad, base: numero(b.base, 0.1, 5000, 'base', 'Escribe la cantidad de la etiqueta.') ?? no('Escribe la cantidad de la etiqueta.', 'base'),
      kcal: numero(b.kcal, 0, 9000, 'kcal') ?? no('Escribe las calorías.', 'kcal'), proteina: numero(b.proteina, 0, 1000, 'proteina', null, 0), carbos: numero(b.carbos, 0, 1000, 'carbos', null, 0), grasa: numero(b.grasa, 0, 1000, 'grasa', null, 0),
      porciones: b.porcion ? [{ nombre: texto(b.porcion, 40, 'porcion'), cantidad: numero(b.porcion_cantidad, 0.1, 5000, 'porcion_cantidad') ?? no('Escribe cuánto trae la porción.', 'porcion_cantidad') }] : [],
      buscar: String(b.nombre).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(), propio: true,
    };
    a.clave = `u${id()}`;
    W.comida.propios.push(a);
    return [201, a];
  }, (j) => [+j.clave.slice(1)]);
  ruta('DELETE', '/api/alimentacion/alimentos/{id}', 'comida', (W, b, p) => { const c = `u${p.id}`; W.comida.propios = W.comida.propios.filter((a) => a.clave !== c); W.comida.favoritos = W.comida.favoritos.filter((f) => f !== c); return [200, ok]; });
  ruta('POST', '/api/alimentacion/favoritos', 'comida', (W, b) => {
    if (!alimento(W, b.food)) no('Ese alimento no existe.', 'food');
    const i = W.comida.favoritos.indexOf(b.food);
    if (i < 0) W.comida.favoritos.push(b.food); else W.comida.favoritos.splice(i, 1);
    return [200, { favorito: i < 0 }];
  });
  ruta('PUT', '/api/alimentacion/agua', 'comida', (W, b) => {
    esFecha(b.fecha);
    const n = numero(b.vasos, 0, 40, 'vasos') ?? 0;
    const a = W.comida.agua.find((x) => x[0] === b.fecha);
    if (a) a[1] = n; else W.comida.agua.push([b.fecha, n]);
    return [200, { vasos: n }];
  });
  ruta('PATCH', '/api/alimentacion/ajustes', 'comida gym perfil', (W, b) => {
    const C = W.comida;
    const hay = (k) => Object.hasOwn(b, k);
    const hoy = W.ahora().fecha;
    const kg = b.peso == null ? null : numero(String(b.peso).replace(',', '.'), 20, 400, 'peso', 'Escribe tu peso en kg (entre 20 y 400).');
    if (hay('altura')) numero(b.altura ?? 0, 100, 250, 'altura', 'Escribe tu altura en cm (entre 100 y 250).');
    if (hay('nacimiento')) { const e = edadDe(esFecha(b.nacimiento, 'nacimiento', 'Revisa tu fecha de nacimiento.'), hoy); if (e < 5 || e > 100) no('Revisa tu fecha de nacimiento.', 'nacimiento'); }
    if (hay('kcal')) numero(b.kcal, 800, 6000, 'kcal', 'La meta de calorías debe estar entre 800 y 6.000.');
    if (hay('aviso_hasta') && hay('aviso_desde') && +b.aviso_hasta <= +b.aviso_desde) no('La hora final tiene que ser después de la inicial.', 'aviso_hasta');
    for (const k of ['sexo', 'nacimiento', 'actividad']) if (hay(k)) C.perfil[k] = b[k];
    if (hay('altura')) C.perfil.altura = +b.altura;
    if (hay('objetivo')) C.perfil.objetivo_propio = b.objetivo;
    if (b.objetivo || b.actividad) C.perfil.listo = true;
    for (const k of ['kcal', 'proteina', 'carbos', 'grasa', 'agua', 'vaso_ml']) if (hay(k)) C.manual[k] = b[k] == null ? null : +b[k];
    for (const k of ['ejercicio', 'aviso_agua']) if (hay(k)) C.ajustes[k] = !!b[k];
    for (const k of ['aviso_horas', 'aviso_desde', 'aviso_hasta']) if (hay(k)) C.ajustes[k] = +b[k];
    if (kg && redondear(kg, 2) !== W.gym.pesos.at(-1)?.[1]) ponerPeso(W, hoy, redondear(kg, 2));
    return [200, { meta: metaComida(W), perfil: perfilComida(W), ajustes: C.ajustes }];
  });

  // Dinero
  ruta('POST', '/api/dinero/movimientos', 'dinero', (W, b, p, id) => { const d = movimientoDe(W, b); const t = anotar(W, id(), d); return [201, { movimiento: t, alerta: alerta(W, t) }]; }, (j) => [j.movimiento.id]);
  ruta('PATCH', '/api/dinero/movimientos/{id}', 'dinero', (W, b, p) => {
    const t = buscar(W.dinero.movimientos, p.id);
    if (!['gasto', 'ingreso', 'transferencia'].includes(t.tipo)) no('Este movimiento se edita desde su meta o deuda.');
    const d = movimientoDe(W, b);
    moverPlata(W, t, -1);
    Object.assign(t, d);
    moverPlata(W, t, 1);
    return [200, { movimiento: t, alerta: alerta(W, t) }];
  });
  ruta('DELETE', '/api/dinero/movimientos/{id}', 'dinero', (W, b, p) => { moverPlata(W, quitar(W.dinero.movimientos, p.id), -1); return [200, ok]; });
  const borrarMovs = (W, si) => { W.dinero.movimientos.filter(si).forEach((t) => moverPlata(W, t, -1)); W.dinero.movimientos = W.dinero.movimientos.filter((t) => !si(t)); };
  ruta('POST', '/api/dinero/cuentas', 'dinero', (W, b, p, id) => { if (W.dinero.cuentas.length >= 20) no('Llegaste al máximo de cuentas.'); const c = cuentaNueva(b); const x = { id: id(), ...c, archivada: false, saldo: c.inicial }; W.dinero.cuentas.push(x); return [201, { id: x.id }]; }, suId);
  ruta('PATCH', '/api/dinero/cuentas/{id}', 'dinero', (W, b, p) => { const c = buscar(W.dinero.cuentas, p.id); const n = cuentaNueva(b); Object.assign(c, n, { archivada: !!b.archivada, saldo: redondear(c.saldo + n.inicial - c.inicial, 2) }); return [200, ok]; });
  ruta('DELETE', '/api/dinero/cuentas/{id}', 'dinero', (W, b, p) => {
    const c = buscar(W.dinero.cuentas, p.id);
    if (W.dinero.cuentas.length <= 1) no('Necesitas al menos una cuenta.');
    const suyo = (t) => t.cuenta === c.id || t.destino === c.id;
    if (W.dinero.movimientos.some(suyo) && !b.confirmar) no('Esta cuenta tiene movimientos: archívala o confirma que quieres borrarla con todo.');
    borrarMovs(W, suyo);
    quitar(W.dinero.cuentas, c.id);
    W.dinero.fijos.forEach((f) => { if (f.cuenta === c.id) f.cuenta = null; });
    return [200, ok];
  });
  ruta('POST', '/api/dinero/categorias', 'dinero', (W, b, p, id) => { if (W.dinero.categorias.length >= 40) no('Llegaste al máximo de categorías.'); const d = categoriaNueva(b); const c = { id: id(), ...d }; W.dinero.categorias.push(c); return [201, c]; }, suId);
  ruta('PATCH', '/api/dinero/categorias/{id}', 'dinero', (W, b, p) => { const c = buscar(W.dinero.categorias, p.id); const { tipo, ...d } = categoriaNueva(b); return [200, Object.assign(c, d)]; });
  ruta('DELETE', '/api/dinero/categorias/{id}', 'dinero', (W, b, p) => { const c = quitar(W.dinero.categorias, p.id); [...W.dinero.movimientos, ...W.dinero.fijos].forEach((x) => { if (x.categoria === c.id) x.categoria = null; }); return [200, ok]; });
  ruta('POST', '/api/dinero/fijos', 'dinero', (W, b, p, id) => { if (W.dinero.fijos.length >= 40) no('Llegaste al máximo de pagos fijos.'); const d = fijoDe(W, b); const f = { id: id(), ...d }; W.dinero.fijos.push(f); return [201, f]; }, suId);
  ruta('PATCH', '/api/dinero/fijos/{id}', 'dinero', (W, b, p) => [200, Object.assign(buscar(W.dinero.fijos, p.id), fijoDe(W, b))]);
  ruta('DELETE', '/api/dinero/fijos/{id}', 'dinero', (W, b, p) => { const f = quitar(W.dinero.fijos, p.id); W.dinero.movimientos.forEach((t) => { if (t.fijo === f.id) t.fijo = null; }); return [200, ok]; });
  ruta('POST', '/api/dinero/fijos/{id}/pagar', 'dinero', (W, b, p, id) => {
    const f = buscar(W.dinero.fijos, p.id);
    const m = b.monto == null ? f.monto : monto(b.monto);
    const cuenta = cuentaDe(W, b.cuenta, null) ?? f.cuenta ?? W.dinero.cuentas.find((c) => !c.archivada)?.id ?? null;
    const t = anotar(W, id(), { tipo: f.tipo, monto: m, signo: f.tipo === 'ingreso' ? 1 : -1, cuenta, categoria: f.categoria, fijo: f.id, fecha: b.fecha ? esFecha(b.fecha) : W.ahora().fecha, nota: f.nombre });
    f.fecha = siguienteFijo(f, f.fecha);
    return [201, { movimiento: t, fijo: f, alerta: alerta(W, t) }];
  }, (j) => [j.movimiento.id]);
  ruta('POST', '/api/dinero/metas', 'dinero', (W, b, p, id) => { if (W.dinero.metas.length >= 20) no('Llegaste al máximo de metas.'); const d = metaNueva(b); const g = { id: id(), ...d, lleva: 0, lista: false }; W.dinero.metas.push(g); return [201, { id: g.id }]; }, suId);
  ruta('PATCH', '/api/dinero/metas/{id}', 'dinero', (W, b, p) => { Object.assign(buscar(W.dinero.metas, p.id), metaNueva(b)); return [200, ok]; });
  ruta('DELETE', '/api/dinero/metas/{id}', 'dinero', (W, b, p) => { const g = buscar(W.dinero.metas, p.id); borrarMovs(W, (t) => t.meta === g.id); quitar(W.dinero.metas, g.id); return [200, ok]; });
  ruta('POST', '/api/dinero/metas/{id}/aportar', 'dinero', (W, b, p, id) => {
    const g = buscar(W.dinero.metas, p.id);
    const m = monto(b.monto);
    const cuenta = cuentaDe(W, b.cuenta);
    if (b.retirar && m > g.lleva + 0.001) no('No puedes retirar más de lo ahorrado.', 'monto');
    const t = anotar(W, id(), { tipo: 'ahorro', monto: b.retirar ? -m : m, signo: -1, cuenta, meta: g.id, fecha: esFecha(b.fecha), nota: g.nombre });
    const cumplida = !g.lista && g.lleva >= g.meta;
    g.lista = g.lleva >= g.meta;
    return [201, { lleva: g.lleva, cumplida, movimiento: t.id }];
  }, (j) => [j.movimiento]);
  ruta('POST', '/api/dinero/deudas', 'dinero', (W, b, p, id) => {
    if (W.dinero.deudas.length >= 50) no('Llegaste al máximo de deudas.');
    const m = monto(b.monto);
    const d = { id: 0, tipo: b.tipo, persona: texto(b.persona, 60, 'persona', 'Escribe con quién es.'), monto: m, abonado: 0, pendiente: m, fecha: b.fecha ? esFecha(b.fecha) : null, nota: texto(b.nota, 200, 'nota'), cerrada: false };
    const cuenta = cuentaDe(W, b.cuenta, null);
    d.id = id();
    W.dinero.deudas.push(d);
    const t = cuenta && anotar(W, id(), { tipo: 'prestamo', monto: m, signo: d.tipo === 'debo' ? 1 : -1, cuenta, deuda: d.id, fecha: W.ahora().fecha, nota: d.persona });
    return [201, { id: d.id, movimiento: t ? t.id : null }];
  }, (j) => [j.id, j.movimiento]);
  ruta('DELETE', '/api/dinero/deudas/{id}', 'dinero', (W, b, p) => { const d = buscar(W.dinero.deudas, p.id); borrarMovs(W, (t) => t.deuda === d.id); quitar(W.dinero.deudas, d.id); return [200, ok]; });
  ruta('POST', '/api/dinero/deudas/{id}/abonar', 'dinero', (W, b, p, id) => {
    const d = buscar(W.dinero.deudas, p.id);
    const m = monto(b.monto);
    const cuenta = cuentaDe(W, b.cuenta);
    if (m > d.monto - d.abonado + 0.001) no(`El abono es mayor que lo pendiente (${plata(W, d.monto - d.abonado)}).`, 'monto');
    const t = anotar(W, id(), { tipo: 'abono', monto: m, signo: d.tipo === 'debo' ? -1 : 1, cuenta, deuda: d.id, fecha: esFecha(b.fecha), nota: d.persona });
    d.cerrada = d.pendiente <= 0;
    return [201, { pendiente: d.pendiente, cerrada: d.cerrada, movimiento: t.id }];
  }, (j) => [j.movimiento]);
  ruta('PATCH', '/api/dinero/ajustes', 'dinero perfil', (W, b) => { if (b.siguiendo) { W.dinero.siguiendo = [...b.siguiendo]; if (!b.moneda) return [200, { siguiendo: b.siguiendo }]; } if (!W.dinero.simbolos[b.moneda]) no('Elige una moneda.', 'moneda'); W.dinero.moneda = b.moneda; W.perfil.perfil.moneda = b.moneda; return [200, { moneda: b.moneda }]; });

  // Música
  ruta('PATCH', '/api/musica/canciones/{id}', 'musica', (W, b, p) => {
    const c = buscar(W.musica.canciones, p.id);
    if (Object.hasOwn(b, 'titulo')) c.titulo = texto(b.titulo, 150, 'titulo', 'Ponle un nombre a la canción.');
    for (const k of ['artista', 'album']) if (Object.hasOwn(b, k)) c[k] = texto(b[k], 120, k);
    if (Object.hasOwn(b, 'favorita')) c.favorita = !!b.favorita;
    return [200, c];
  });
  ruta('DELETE', '/api/musica/canciones/{id}', 'musica', (W, b, p) => { const c = quitar(W.musica.canciones, p.id); W.musica.listas.forEach((l) => { l.canciones = l.canciones.filter((x) => x !== c.id); }); return [200, { ok: true, uso: usoMusica(W) }]; });
  ruta('POST', '/api/musica/canciones/{id}/escuchada', 'musica', (W, b, p) => [200, { escuchas: ++buscar(W.musica.canciones, p.id).escuchas }]);
  ruta('POST', '/api/musica/listas', 'musica', (W, b, p, id) => { if (W.musica.listas.length >= 30) no('Llegaste al máximo de listas.'); const d = listaMusica(b); const l = { id: id(), ...d, canciones: [], enlaces: [] }; W.musica.listas.push(l); return [201, l]; }, suId);
  ruta('PATCH', '/api/musica/listas/{id}', 'musica', (W, b, p) => [200, Object.assign(buscar(W.musica.listas, p.id), listaMusica(b))]);
  ruta('DELETE', '/api/musica/listas/{id}', 'musica', (W, b, p) => { quitar(W.musica.listas, p.id); return [200, ok]; });
  ruta('PUT', '/api/musica/listas/{id}/canciones', 'musica', (W, b, p) => { const l = buscar(W.musica.listas, p.id); l.canciones = (b.canciones ?? []).map(Number).filter((c) => W.musica.canciones.some((x) => x.id === c)); return [200, l]; });
  ruta('DELETE', '/api/musica/enlaces/{id}', 'musica', (W, b, p) => { [W.musica, ...W.musica.listas].forEach((l) => { l.enlaces = l.enlaces.filter((e) => e.id !== +p.id); }); return [200, ok]; });
  ruta('POST', '/api/musica/enfoque', 'musica', (W, b) => {
    const m = numero(b.minutos, 1, 180, 'minutos') ?? no('Revisa los minutos.', 'minutos');
    const d = W.musica.dias.find((x) => x[0] === W.ahora().fecha);
    if (d) { d[1] += m; d[2]++; } else W.musica.dias.push([W.ahora().fecha, m, 1]);
    return [201, enfoque(W)];
  });
  ruta('PATCH', '/api/musica/ajustes', 'musica', (W, b) => {
    const c = Object.fromEntries([['trabajo', 5, 120], ['descanso', 1, 30], ['largo', 5, 60], ['cada', 2, 8]].map(([k, a, z]) => [k, numero(b[k], a, z, k) ?? no('Revisa los minutos.', k)]));
    W.musica.enfoque.config = c;
    return [200, c];
  });

  // Perfil y avisos
  const mezclar = (c, con, f) => `#${[1, 3, 5].map((i) => { const x = parseInt(c.slice(i, i + 2), 16); return dos(redondear(x + (con - x) * f).toString(16)); }).join('')}`;
  ruta('PATCH', '/api/perfil', 'perfil', (W, b) => {
    const P = W.perfil.perfil;
    const hay = (k) => Object.hasOwn(b, k);
    if (hay('usuario') && b.usuario !== P.usuario) no('Para cambiar tu nombre de usuario necesitas internet.', 'usuario');
    const junto = (v) => (v == null ? null : String(v).replace(/\s+/g, ' '));
    if (hay('nombre')) { P.nombre = junto(texto(b.nombre, 60, 'nombre', 'Escribe tu nombre.')); P.inicial = [...P.nombre][0].toUpperCase(); }
    if (hay('pronombres')) P.pronombres = junto(texto(b.pronombres, 30, 'pronombres'));
    if (hay('bio')) P.bio = texto(b.bio, 190, 'bio');
    if (hay('estado_emoji')) P.estado.emoji = junto(b.estado_emoji);
    if (hay('estado_texto')) P.estado.texto = junto(texto(b.estado_texto, 80, 'estado_texto'));
    if (hay('portada')) {
      P.portada = String(b.portada).toLowerCase();
      if (P.portada[0] === '#') P.colores = [mezclar(P.portada, 255, 0.22), mezclar(P.portada, 0, 0.38)];
      else if (P.portada !== 'propia' && W.perfil.portadas?.[P.portada]) P.colores = W.perfil.portadas[P.portada];
    }
    for (const [k, a] of [['tema', 'tema'], ['efecto', 'efecto'], ['fuente', 'fuente'], ['estilo_nombre', 'nombre']]) if (hay(k)) P.estilo[a] = b[k];
    return [200, P];
  });
  ruta('POST', '/api/tutoriales/{modulo}', 'perfil', () => [200, ok]);
  ruta('PATCH', '/api/tono', 'perfil', (W, b) => {
    const T = W.perfil.tono;
    if (Object.hasOwn(b, 'tono')) T.tono = b.tono;
    if (Object.hasOwn(b, 'alarma')) T.alarma = !!b.alarma;
    for (const k of ['recordatorios', 'gym']) if (Object.hasOwn(b, k)) T.grupos[k] = !!b[k];
    if (Object.hasOwn(b, 'gym_min')) T.grupos.gym_min = +b.gym_min;
    return [200, T];
  });

  // Gym: los formularios se guardan tal cual y se suben después; aquí solo cuenta el peso
  ruta('POST', '/app/gym/peso', 'gym', (W, b) => {
    const kg = numero(b.peso == null ? null : String(b.peso).replace(',', '.'), 20, 400, 'peso', 'Escribe tu peso en kg (entre 20 y 400).') ?? no('Escribe tu peso en kg (entre 20 y 400).', 'peso');
    if (esFecha(b.fecha) > W.ahora().fecha) no('La fecha no puede ser en el futuro.', 'fecha');
    ponerPeso(W, b.fecha, redondear(kg, 2));
    return [200, ok];
  });
  for (const [m, dir] of [['DELETE', '/app/gym/peso/{id}'], ['PUT', '/app/gym/meta'], ['PUT', '/app/gym/perfil'], ['POST', '/app/gym/rutinas'], ['POST', '/app/gym/rutinas/varias'], ['PUT', '/app/gym/rutinas/{id}'], ['DELETE', '/app/gym/rutinas/{id}'], ['DELETE', '/app/gym/entrenos/{id}'], ['PUT', '/app/gym/entrenos/{id}'], ['PUT', '/app/gym/ejercicios/{id}'], ['POST', '/app/gym/ejercicios/{id}/unir'], ['DELETE', '/app/gym/ejercicios/{id}'], ['POST', '/app/gym/alertas/{id}/silenciar']]) {
    ruta(m, dir, 'gym', (W, b, p) => {
      if (m === 'DELETE' && dir.includes('entrenos')) W.gym.entrenos = W.gym.entrenos.filter((w) => w.id !== +p.id);
      if (m === 'DELETE' && dir.includes('rutinas')) quitarRutinas(W, [+p.id]);
      return [200, ok];
    });
  }
  // Grupos de rutinas: solo las del activo cuentan en el calendario y en los consejos
  const verActivas = (W) => { if (W.gym.todas) W.gym.rutinas = W.gym.todas.filter((r) => !W.gym.grupo || r.grupo === W.gym.grupo); };
  function quitarRutinas(W, ids) {
    W.gym.rutinas = W.gym.rutinas.filter((r) => !ids.includes(r.id));
    if (W.gym.todas) W.gym.todas = W.gym.todas.filter((r) => !ids.includes(r.id));
  }
  const suyas = (b) => Object.values(b.ids ?? {}).map(Number);
  ruta('POST', '/app/gym/rutinas/eliminar', 'gym', (W, b) => { quitarRutinas(W, suyas(b)); return [200, ok]; });
  ruta('POST', '/app/gym/rutinas/mover', 'gym', (W, b) => {
    (W.gym.todas ?? []).forEach((r) => { if (suyas(b).includes(r.id)) r.grupo = +b.grupo; });
    verActivas(W);
    return [200, ok];
  });
  ruta('POST', '/app/gym/grupos', 'gym', (W, b) => { if (!String(b.nombre ?? '').trim()) no('Ponle un nombre al grupo.', 'nombre'); return [200, ok]; });
  ruta('PUT', '/app/gym/grupos/{id}', 'gym', (W, b) => { if (!String(b.nombre ?? '').trim()) no('Ponle un nombre al grupo.', 'nombre'); return [200, ok]; });
  ruta('POST', '/app/gym/grupos/{id}/activar', 'gym', (W, b, p) => { W.gym.grupo = +p.id; verActivas(W); return [200, ok]; });
  ruta('DELETE', '/app/gym/grupos/{id}', 'gym', (W, b, p) => {
    const quedan = (W.gym.grupos ?? []).filter((g) => g !== +p.id);
    if (!quedan.length) no('Es tu único grupo. Puedes eliminar sus rutinas o cambiarle el nombre.', 'grupo');
    quitarRutinas(W, (W.gym.todas ?? []).filter((r) => r.grupo === +p.id).map((r) => r.id));
    W.gym.grupos = quedan;
    if (W.gym.grupo === +p.id) W.gym.grupo = quedan[0];
    verActivas(W);
    return [200, ok];
  });

  // ================= El mundo =================
  function rutaDe(metodo, url) {
    const dir = url.split(/[?#]/)[0];
    for (const r of RUTAS) { if (r.metodo !== metodo) continue; const m = dir.match(r.re); if (m) return { ...r, p: m.groups ?? {} }; }
    return null;
  }

  /** Cambia los ids de mentira (negativos) por los de verdad cuando ya se subieron, en textos y objetos. */
  function traducir(x, mapa) {
    if (typeof x === 'number') return x < 0 ? mapa[x] ?? x : x;
    if (typeof x === 'string') return x.includes('-') ? x.replace(/(^|\/|u)(-\d{12,})(?=$|[/?#])/g, (t, a, n) => (mapa[n] ? a + mapa[n] : t)) : x;
    if (Array.isArray(x)) return x.map((y) => traducir(y, mapa));
    if (x && typeof x === 'object') return Object.fromEntries(Object.entries(x).map(([k, v]) => [traducir(k, mapa), traducir(v, mapa)]));
    return x;
  }

  function crear(partes, { mapa = {}, entrenos = [], reloj = null } = {}) {
    let quieto = null; // la hora del cambio que se está aplicando
    const W = {
      ...clon(partes),
      ms: () => quieto ?? (reloj ? reloj() : Date.now()),
      ahora: () => local(W.ms()),
      /** Hace un cambio. Lanza un Rechazo (con .estado y .json) si el servidor diría que no. */
      aplicar(op) {
        const r = rutaDe(op.metodo, traducir(op.url, mapa));
        if (!r) no('Esto necesita internet.', 'red');
        quieto = op.cuando ?? null;
        let n = 0;
        const id = () => { const t = -(op.tmp + n++); return mapa[t] ?? t; };
        try {
          const [estado, json] = r.hacer(W, limpiar(traducir(op.cuerpo ?? {}, mapa)), r.p, id);
          return { estado, json: json && clon(json) };
        } finally { quieto = null; }
      },
      leer(url) {
        const u = new URL(url, 'http://x');
        const q = u.searchParams;
        const f = {
          '/api/tasks': () => [...W.tareas.tareas.filter((t) => !t.done).sort((a, b) => orden(a.id) - orden(b.id)), ...W.tareas.tareas.filter((t) => t.done).sort(comparaHechas).slice(0, 30)].map(tareaJson),
          '/api/listas': () => W.tareas.listas,
          '/api/calendario': () => rango(W, esFecha(q.get('desde')), esFecha(q.get('hasta'))),
          '/api/calendario/alarmas': () => alarmas(W),
          '/api/deporte': () => leerDeporte(W),
          '/api/alimentacion': () => leerComida(W, q.get('fecha')),
          '/api/dinero': () => leerDinero(W, q.get('mes')),
          '/api/musica': () => ({ hoy: W.ahora().fecha, canciones: W.musica.canciones, listas: W.musica.listas, enlaces: W.musica.enlaces, uso: usoMusica(W), enfoque: enfoque(W) }),
        }[u.pathname];
        return f ? clon(f()) : undefined;
      },
      plata: (x) => plata(W, x),
      inicio: () => inicio(W),
      resumen: () => resumenTareas(W),
    };
    entrenos.forEach((e) => {
      if (W.gym.entrenos.some((w) => w.uuid === e.uuid)) return;
      const l = local(Date.parse(e.inicio));
      W.gym.entrenos.push({ id: null, uuid: e.uuid, rutina: e.rutina ?? null, title: e.nombre || 'Entreno', fecha: l.fecha, hora: l.hora, minutos: e.fin ? Math.floor((Date.parse(e.fin) - Date.parse(e.inicio)) / 60000) : null });
    });
    return W;
  }

  /**
   * "Repetir" y "usar una guardada" crean varias cosas y el servidor no dice cuáles: sin internet se
   * mandan una por una, para poder editarlas o borrarlas antes de que se suban.
   */
  function partir(W, op) {
    const r = rutaDe(op.metodo, op.url);
    if (!r || !/\/(repetir|usar)$/.test(op.url)) return null;
    const b = op.cuerpo;
    const items = op.url.endsWith('/repetir') ? deComida(W, b.desde, b.comida) : buscar(W.comida.guardadas, r.p.id).items;
    return items.map((i) => ({
      metodo: 'POST', url: '/api/alimentacion/entradas',
      cuerpo: { fecha: b.fecha, comida: b.comida, ...(i.food && alimento(W, i.food) ? { food: i.food, cantidad: i.qty } : { nombre: i.name, kcal: i.kcal, proteina: i.protein, carbos: i.carbs, grasa: i.fat }) },
    }));
  }

  window.MRMundo = { crear, rutaDe, partir, traducir, Rechazo };
})();
