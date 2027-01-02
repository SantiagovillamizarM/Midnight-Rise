// Entiende una rutina escrita como texto (WhatsApp, notas, ChatGPT, una tabla de Excel) y la separa en rutinas.
// MRLeer.rutinas(texto, biblioteca) → { rutinas: [{ nombre, dias, ejercicios: [{ nombre, musculo, series, reps, superserie, duda }] }], sobran: [líneas] }
// biblioteca: [{ n: nombre, m: músculo }]. Lo usa gym-pegar.js y se prueba en tests/js/rutinas.mjs.
window.MRLeer = (() => {
  const MAX_RUTINAS = 14;
  const MAX_EJERCICIOS = 30;
  const plano = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

  // ---------- Días ----------
  const DIAS = { lunes: 1, martes: 2, miercoles: 3, jueves: 4, viernes: 5, sabados: 6, sabado: 6, domingos: 7, domingo: 7, monday: 1, tuesday: 2, wednesday: 3, thursday: 4, friday: 5, saturday: 6, sunday: 7, lun: 1, mar: 2, mie: 3, jue: 4, vie: 5, sab: 6, dom: 7 };
  const NOMBRES = [null, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
  const DIA = new RegExp(`(?<![a-z])(${Object.keys(DIAS).join('|')})(?![a-z])`, 'g');
  const DIA_N = /^(?:dia|day|entreno|sesion|rutina|workout)\s*(\d{1,2}|[a-e])(?![a-z0-9])/;
  const DESCANSO = /\b(descanso|descansar|rest|libre|off)\b/;

  // ---------- Series y repeticiones ----------
  const N = '\\d{1,3}';
  const UNIDAD = '(?:\\s*(?:segundos?|segs?|s|"|minutos?|mins?)(?![a-z]))?';
  const REPS = `(?:${N}${UNIDAD}(?:\\s*(?:-|a|to|/|,)\\s*${N}${UNIDAD})*|amrap|max(?:imo|imas)?|(?:al\\s+)?fallo)`;
  const SERIES = '(?:series?|sets?|rondas?)';
  const DETRAS = '(?:\\s*(?:repeticiones|reps?|rep\\.?)(?![a-z]))?(?:\\s*(?:por|c/|cada)\\s*(?:lado|pierna|brazo|mano|u)(?![a-z]))?';
  const FORMAS = [
    // 4x8-12 · 4 series x 10 · 4 series de 8 a 12 repeticiones · 3 x al fallo
    new RegExp(`(\\d{1,2})\\s*(?:${SERIES}\\s*)?(?:x|de|of)\\s*(${REPS})(?![a-z0-9])${DETRAS}`),
    // series: 4, reps: 8-12 · 4 series, 10 reps · 4 series 10
    new RegExp(`${SERIES}\\s*:\\s*(\\d{1,2})\\D{1,6}?(?:repeticiones|reps?)\\s*:?\\s*(${REPS})(?![a-z0-9])`),
    new RegExp(`(\\d{1,2})\\s*${SERIES}[\\s,;/-]*(${REPS})(?![a-z0-9])${DETRAS}`),
    // 4 series (sin decir cuántas)
    new RegExp(`(\\d{1,2})\\s*${SERIES}(?![a-z])`),
    // Press banca 4 8-12 (columnas de una tabla)
    new RegExp(`(?<=[a-z)][\\s,;|]+)(\\d{1,2})[\\s,;|]+(${REPS})(?=\\s*$|\\s*[|,;])`),
    // Press banca 10 reps
    new RegExp(`()(${REPS})\\s*(?:repeticiones|reps?)(?![a-z])${DETRAS}`),
  ];

  function leerReps(t) {
    if (!t) return { reps: '8-12', duda: true };
    if (/amrap|max|fallo/.test(t)) return { reps: '8-12', duda: true };
    const enMin = /min/.test(t);
    const nums = [...t.matchAll(/\d{1,3}/g)].map((m) => +m[0] * (enMin && +m[0] < 10 ? 60 : 1)).filter((n) => n > 0 && n <= 999);
    if (!nums.length) return { reps: '8-12', duda: true };
    const [a, b] = [Math.min(...nums), Math.max(...nums)];
    return { reps: a === b ? `${a}` : `${a}-${b}`, duda: false };
  }

  /** { antes, despues, series, reps, duda } o null */
  function medida(linea) {
    // "4x10 - 90 seg": lo de después del guion es el descanso, no un rango de repeticiones
    linea = linea.replace(/(\d+)( +)[-–—]( +)(\d+)(?=\s*(?:"|''|s\b|seg|(min|m\b|')))/gi, (todo, a, x, y, b, min) => ((min ? +a >= 5 : +b > 3 * a) ? `${a}${x}|${y}${b}` : todo));
    const p = plano(linea); // mismo largo que la línea: ya viene compuesta (NFC) y sin emojis
    if (p.length !== linea.length) return null;
    for (const re of FORMAS) {
      const m = p.match(re);
      if (!m) continue;
      let series = +m[1] || 3;
      let r = leerReps(m[2]);
      if (!m[1]) r = { ...r, duda: true };
      if (series > 10 && +r.reps <= 10) [series, r] = [+r.reps, { reps: `${series}`, duda: true }]; // "12x3": 3 series de 12
      if (series > 10) { series = 10; r.duda = true; }
      return { antes: linea.slice(0, m.index), despues: linea.slice(m.index + m[0].length), series, ...r };
    }
    return null;
  }

  // ---------- Descansos ----------
  const DESCANSOS = [15, 30, 45, 60, 75, 90, 105, 120, 150, 180, 210, 240, 300]; // los de App\Support\GymDescanso
  const NUM = '(\\d{1,3}(?:[.,]\\d+)?)';
  const TIEMPO = `(?:(\\d{1,2}):(\\d{2})(?!\\d)(?:\\s*min\\w*)?|${NUM}(?:\\s*(minutos?|mins?|m|segundos?|segs?|s|'|"))?(?:\\s*(?:-|a|to|y)\\s*${NUM})?\\s*(minutos?|mins?|m|segundos?|segs?|s|''|'|")(?![a-z]))`;
  const PALABRA = '(?:descans\\w*|rest(?![a-z])|pausas?(?![a-z])|desc\\.)';
  /** "2-3 min" → 150; "90 seg" → 90; "1:30" → 90. Lo ajusta al tiempo más cercano de la lista. */
  function segundos(m) {
    let s;
    if (m[1]) s = +m[1] * 60 + +m[2];
    else {
      const f = (u) => (/^(?:m|'$)/.test(u) ? 60 : 1);
      const a = parseFloat(m[3].replace(',', '.')) * f(m[4] ?? m[6]);
      const b = m[5] ? parseFloat(m[5].replace(',', '.')) * f(m[6]) : a;
      s = (a + b) / 2;
    }
    if (!(s >= 5 && s <= 600)) return null;
    return DESCANSOS.reduce((x, y) => (Math.abs(y - s) <= Math.abs(x - s) ? y : x));
  }
  const buscarTiempo = (t) => { const m = plano(t).match(new RegExp(TIEMPO)); return m ? segundos(m) : null; };
  /** El descanso de la línea de un ejercicio. `libre`: vale cualquier tiempo, aunque no diga "descanso" */
  function descansoEn(t, libre) {
    const p = plano(t);
    const m = p.match(new RegExp(`${PALABRA}[^\\d]{0,14}${TIEMPO}`)) ?? p.match(new RegExp(`${TIEMPO}\\s*(?:de\\s*)?${PALABRA}`)) ?? (libre ? p.match(new RegExp(TIEMPO)) : null);
    return m ? segundos(m) : null;
  }
  const MUSCULO = [['hombro', /hombro|deltoid/], ['pecho', /pecho|pectoral/], ['espalda', /espalda|dorsal|trapecio/], ['brazo', /brazo|bicep|tricep/], ['gluteo', /gluteo/], ['pierna', /pierna|cuadricep|femoral|isquio|gemelo|pantorrilla/], ['core', /abdom|core/], ['cardio', /cardio/]];
  /** "Hombro 1 min, pecho y espalda 2 min" → [[['hombro'], 60], [['pecho', 'espalda'], 120]] */
  function porMusculo(t) {
    const p = plano(t);
    const tiempos = [...p.matchAll(new RegExp(TIEMPO, 'g'))].map((m) => ({ i: m.index, f: m.index + m[0].length, s: segundos(m) })).filter((x) => x.s);
    const en = (x) => MUSCULO.filter(([, re]) => re.test(x)).map(([k]) => k);
    const antes = tiempos.map((x, i) => [en(p.slice(tiempos[i - 1]?.f ?? 0, x.i)), x.s]);
    if (antes.length && antes[0][0].length) return antes.filter((x) => x[0].length);
    return tiempos.map((x, i) => [en(p.slice(x.f, tiempos[i + 1]?.i)), x.s]).filter((x) => x[0].length); // "1 min para hombro"
  }

  // ---------- Nombres ----------
  const mayuscula = (s) => s.replace(/^./u, (c) => c.toUpperCase());
  function limpiarNombre(s) {
    return mayuscula(s
      .replace(/\(([^)]*)\)?/g, (t, x) => (/\d|descans|rir|rpe|opcional/i.test(x) ? ' ' : ` ${x} `))
      .replace(/\b\d+(?:[.,]\d+)?\s*(?:kgs?|kilos?|lbs?|libras?)\b/gi, ' ')
      .replace(/\b(?:rir|rpe)\s*:?\s*\d[\d.,-]*/gi, ' ')
      .replace(/\b(?:descansos?|descansa|descansar|rest|desc\.|pausas?(?=\s*(?:de\s*|:\s*)?\d))(?![a-z]).*$/i, ' ')
      .replace(/\b\d+(?:[.,]\d+)?\s*(?:-\s*\d+\s*)?(?:minutos?|mins?|segundos?|segs?|s)\b/gi, ' ')
      .replace(/\b(?:al fallo|amrap)\b/gi, ' ')
      .replace(/[@|]/g, ' ')
      .replace(/\s+/g, ' ')
      .replace(/^[\s:;,.\-–—=→>+/]+|[\s:;,.\-–—=→>+/]+$/g, '')
      .trim()).slice(0, 80).trim();
  }

  const VACIAS = new Set(['de', 'del', 'con', 'en', 'la', 'el', 'los', 'las', 'al', 'a', 'para', 'por', 'un', 'una', 'the', 'with']);
  const raiz = (p) => (p.length > 4 && p.endsWith('es') && !/[aeiou]es$/.test(p) && /[nlrd]es$/.test(p) ? p.slice(0, -2) : p.length > 3 && p.endsWith('s') ? p.slice(0, -1) : p);
  const palabras = (s) => plano(s).split(/[^a-z0-9]+/).filter((p) => p && !VACIAS.has(p)).map(raiz);
  const llave = (s) => [...new Set(palabras(s))].sort().join(' ');

  // Otras formas de decirle a lo mismo
  const ALIAS = {
    'press plano': 'Press banca', 'press pecho': 'Press banca', 'press plano con barra': 'Press banca', 'press banca con barra': 'Press banca', 'press banca plano': 'Press banca', 'banca plana': 'Press banca', 'bench press': 'Press banca',
    'press inclinado': 'Press inclinado con barra', 'incline bench press': 'Press inclinado con barra', 'press plano con mancuernas': 'Press banca con mancuernas', 'press mancuernas': 'Press banca con mancuernas',
    squat: 'Sentadilla', 'back squat': 'Sentadilla', 'sentadilla libre': 'Sentadilla', 'sentadilla con barra': 'Sentadilla', 'sentadilla trasera': 'Sentadilla', 'sentadilla profunda': 'Sentadilla', 'front squat': 'Sentadilla frontal', 'hack squat': 'Sentadilla hack', hack: 'Sentadilla hack',
    bulgaras: 'Sentadilla búlgara', prensa: 'Prensa de piernas', 'leg press': 'Prensa de piernas', 'prensa 45': 'Prensa de piernas', 'prensa inclinada': 'Prensa de piernas', desplantes: 'Zancadas con mancuernas', zancadas: 'Zancadas con mancuernas', estocadas: 'Zancadas con mancuernas', lunges: 'Zancadas con mancuernas',
    'extension de piernas': 'Extensión de cuádriceps', 'extensiones de cuadriceps': 'Extensión de cuádriceps', 'leg extension': 'Extensión de cuádriceps', 'sillon de cuadriceps': 'Extensión de cuádriceps', 'curl femoral': 'Curl femoral acostado', 'curl de pierna': 'Curl femoral acostado', 'curl de isquiotibiales': 'Curl femoral acostado', 'leg curl': 'Curl femoral acostado', femoral: 'Curl femoral acostado',
    pantorrilla: 'Elevación de talones de pie', pantorrillas: 'Elevación de talones de pie', gemelos: 'Elevación de talones de pie', 'elevacion de gemelos': 'Elevación de talones de pie', 'elevacion de pantorrillas': 'Elevación de talones de pie', 'elevacion de talones': 'Elevación de talones de pie', 'calf raise': 'Elevación de talones de pie',
    deadlift: 'Peso muerto', 'peso muerto convencional': 'Peso muerto', 'peso muerto con barra': 'Peso muerto', 'romanian deadlift': 'Peso muerto rumano', rdl: 'Peso muerto rumano', 'peso muerto rumano con barra': 'Peso muerto rumano', 'hip thrusts': 'Hip thrust', 'empuje de cadera': 'Hip thrust', 'hip thrust con barra': 'Hip thrust',
    'pull up': 'Dominadas', 'pull ups': 'Dominadas', 'chin ups': 'Dominadas supinas', 'lat pulldown': 'Jalón al pecho', jalones: 'Jalón al pecho', 'jalon en polea': 'Jalón al pecho', 'jalon polea alta': 'Jalón al pecho', 'barbell row': 'Remo con barra', 'remo con mancuerna': 'Remo con mancuerna a una mano', 'remo en polea': 'Remo en polea baja', 'remo sentado': 'Remo en polea baja', 'remo bajo': 'Remo en polea baja', 'remo gironda': 'Remo en polea baja',
    'dominadas asistidas': 'Dominadas asistidas en máquina', 'remo con pecho apoyado': 'Remo en banco inclinado con mancuernas', 'remo con mancuernas y pecho apoyado': 'Remo en banco inclinado con mancuernas', 'remo con mancuernas pecho apoyado': 'Remo en banco inclinado con mancuernas',
    'overhead press': 'Press militar', 'press hombro': 'Press militar', 'press militar con barra': 'Press militar', 'press militar con mancuernas': 'Press de hombro con mancuernas', laterales: 'Elevaciones laterales', 'vuelos laterales': 'Elevaciones laterales', 'elevaciones laterales con mancuernas': 'Elevaciones laterales', 'lateral raise': 'Elevaciones laterales', pajaros: 'Pájaros con mancuernas', 'facepull': 'Face pull', 'remo al cuello': 'Remo al mentón',
    aperturas: 'Aperturas con mancuernas', 'pec deck': 'Aperturas en máquina (pec deck)', 'aperturas en maquina': 'Aperturas en máquina (pec deck)', 'peck deck': 'Aperturas en máquina (pec deck)', crossover: 'Cruce de poleas', 'cruces en polea': 'Cruce de poleas', fondos: 'Fondos en paralelas', dips: 'Fondos en paralelas', 'push ups': 'Flexiones', 'flexiones de pecho': 'Flexiones', lagartijas: 'Flexiones',
    'curl de biceps': 'Curl con mancuernas', 'curl biceps con barra': 'Curl con barra', 'curl de biceps con mancuernas': 'Curl con mancuernas', 'curl de biceps en polea': 'Curl en polea', 'curl predicador': 'Curl en banco Scott', 'curl scott': 'Curl en banco Scott', 'curl alterno': 'Curl alterno con mancuernas', 'hammer curl': 'Curl martillo', 'curl martillo con mancuernas': 'Curl martillo',
    'triceps en polea': 'Extensión de tríceps en polea', 'extension de triceps': 'Extensión de tríceps en polea', 'triceps con cuerda': 'Extensión de tríceps con cuerda', 'triceps cuerda': 'Extensión de tríceps con cuerda', 'press frances con barra': 'Press francés', rompecraneos: 'Press francés', 'skull crusher': 'Press francés',
    plank: 'Plancha', crunch: 'Crunch abdominal', crunches: 'Crunch abdominal', abdominales: 'Crunch abdominal', 'elevacion de piernas': 'Elevación de piernas acostado', 'russian twist': 'Giros rusos', 'paseo de granjero': 'Paseo del granjero', 'caminata del granjero': 'Paseo del granjero',
    trotadora: 'Caminadora', cinta: 'Caminadora', bicicleta: 'Bicicleta estática', bici: 'Bicicleta estática', eliptica: 'Elíptica', cuerda: 'Saltar la cuerda', 'saltar lazo': 'Saltar la cuerda', encogimientos: 'Encogimientos con mancuernas', 'aductores': 'Aductores en máquina', 'abductores': 'Abductores en máquina',
  };
  // Si no está en la biblioteca, al menos se adivina el músculo
  const PISTAS = [
    ['gluteo', /gluteo|hip thrust|abduc|rumano/], ['core', /abdom|plancha|crunch|\bcore|oblicu|elevacion\w* de (?:pierna|rodilla)/], ['pierna', /sentadilla|squat|prensa|cuadricep|femoral|isquio|zancada|desplante|pantorrilla|gemelo|talon|pierna|aduc/],
    ['brazo', /bicep|tricep|curl|antebrazo|muneca/], ['espalda', /espalda|dominada|\bremo|jalon|dorsal|lumbar|pull|peso muerto/],
    ['hombro', /hombro|militar|lateral|frontal|deltoid|trapecio/], ['pecho', /pecho|banca|apertura|pectoral|flexion|fondo/], ['cardio', /cardio|trot|correr|bici|eliptic|caminad|saltar/],
  ];

  function indice(biblioteca) {
    const exactos = new Map();
    const sueltos = new Map();
    for (const e of biblioteca) {
      exactos.set(plano(e.n).trim(), e);
      const k = llave(e.n);
      if (!sueltos.has(k)) sueltos.set(k, e);
    }
    for (const [de, a] of Object.entries(ALIAS)) {
      const e = exactos.get(plano(a));
      if (e && !sueltos.has(llave(de))) sueltos.set(llave(de), e);
    }
    return { exactos, sueltos };
  }

  /** ¿Se diferencian en una sola letra? ("sentadila") */
  function casiIguales(a, b) {
    if (Math.abs(a.length - b.length) > 1 || a === b) return a === b;
    let i = 0;
    while (i < a.length && a[i] === b[i]) i++;
    let j = 0;
    while (j < a.length - i && j < b.length - i && a[a.length - 1 - j] === b[b.length - 1 - j]) j++;
    return Math.max(a.length, b.length) - i - j <= 1;
  }

  function reconocer(nombre, idx) {
    const k = llave(nombre);
    const e = idx.exactos.get(plano(nombre).trim()) ?? idx.sueltos.get(k);
    if (e) return e;
    if (k.length < 7) return null;
    for (const [otra, x] of idx.sueltos) if (otra.length >= 7 && casiIguales(k, otra)) return x;
    return null;
  }

  // ---------- Líneas ----------
  const EMOJI = /[\p{Extended_Pictographic}\u{1F1E6}-\u{1F1FF}\u{1F3FB}-\u{1F3FF}\uFE0F\u200D\u20E3]/gu;
  function limpiarLinea(l) {
    const titulo = /^\s*(#{1,6}\s|\*\*[^*]+\*\*:?\s*$|\*[^*]+\*:?\s*$|_[^_]+_:?\s*$)/.test(l);
    const t = l.normalize('NFC').replace(/[\u200E\u200F\u202A-\u202E]/g, '')
      .replace(/^\s*\[[^\]]*\d{1,2}:\d{2}[^\]]*\]\s*[^:]{1,40}:\s*/, '') // [12/3/24, 10:00] Juan:
      .replace(/^\s*\d{1,2}\/\d{1,2}\/\d{2,4},?\s+\d{1,2}:\d{2}[^-]{0,12}-\s*[^:]{1,40}:\s*/, '') // 12/3/24, 10:00 - Juan:
      .replace(EMOJI, ' ').replace(/[×✕✖]/g, 'x').replace(/[–—−]/g, '-').replace(/\t/g, ' | ')
      .replace(/(\d)\s*\*\s*(\d)/g, '$1x$2').replace(/[*_`#]+/g, '').replace(/^\s*>+/, '').replace(/^\s*\|/, '').replace(/\|\s*$/, '')
      .replace(/[\u00A0 ]+/g, ' ').trim();
    return { t, titulo };
  }
  const VINETA = /^(?:[-•·▪◦‣○●+]\s*|\(?\d{1,2}\s*[.)]-?\s+|\d{1,2}[.)](?=\p{L})|\d{1,2}\s*-\s+(?=\p{L}))+/u;
  const ORDEN = /^([A-Ha-h])\s?([1-4])\s*[.):-]\s*/; // A1. A2. = superserie

  /** "Lunes y jueves - Pecho" → { dias: [1, 4], nombre: 'Pecho', rotulo: 'Lunes y jueves' } */
  function encabezado(t) {
    const p = plano(t);
    const dias = [...new Set([...p.matchAll(DIA)].map((m) => DIAS[m[1]]))].sort();
    const dn = p.match(DIA_N);
    let nombre = t;
    if (p.length === t.length) {
      if (dias.length) { // se quitan los días y lo que los une
        let r = '';
        let i = 0;
        for (const m of p.matchAll(DIA)) { r += t.slice(i, m.index) + '\u0000'; i = m.index + m[0].length; }
        nombre = (r + t.slice(i)).replace(/\u0000(?:\s*(?:,|y|e|\/|-|&|and)\s*\u0000)+/gi, '\u0000').replace(/\b(?:los|las|el)\s*\u0000/gi, ' ').replace(/\u0000/g, ' ');
      } else if (dn) nombre = t.slice(dn[0].length);
    }
    // "Empuje (pecho y hombro)" → "Empuje"; "(pecho y hombro)" → "Pecho y hombro"
    const fuera = limpiarNombre(nombre.replace(/\([^)]*\)?/g, ' '));
    nombre = (/\p{L}{2}/u.test(fuera) ? fuera : limpiarNombre(nombre.replace(/[()[\]]/g, ' '))).slice(0, 60).trim();
    if (nombre.length > 3 && nombre === nombre.toUpperCase()) nombre = mayuscula(nombre.toLowerCase());
    const rotulo = dias.length ? dias.map((d) => NOMBRES[d]).join(' y ') : dn ? mayuscula(t.slice(0, dn[0].length).trim()) : '';
    return { dias, nombre, rotulo, esDia: dias.length > 0 || !!dn };
  }

  // ---------- Todo el texto ----------
  function rutinas(texto, biblioteca = []) {
    const idx = indice(biblioteca);
    const lineas = [];
    let columna = null; // la tabla tiene columna de descanso: { u: 'min' | 's' }
    for (const cruda of String(texto).split(/\r?\n/)) {
      let { t, titulo } = limpiarLinea(cruda);
      if (!t) { lineas.push({ tipo: 'vacia' }); continue; }
      if (/^[|\s:=-]+$/.test(t)) continue; // la raya de una tabla
      const titulos = /^\s*(?:#\s*\|\s*)?(?:ejercicios?|exercise)\s*[|,;]/i.test(t);
      if (titulos) columna = new RegExp(PALABRA).test(plano(t)) ? { u: /min/.test(plano(t)) ? 'min' : 's' } : null;
      if (titulos || /^ejercicios?:?$/i.test(t)) continue; // sus títulos
      t = t.replace(VINETA, '').trim();
      // "Total: 19 series efectivas" es la cuenta, no un ejercicio
      const rige = descansoEn(t, false);
      if (!medida(t) && !encabezado(t).esDia && (rige || /^descansos?\b/i.test(t) || (porMusculo(t).length && t.length < 60))) { lineas.push({ tipo: 'descanso', t, s: rige, cruda }); continue; }
      if (/^(?:sub)?total\b/i.test(t) || /\bseries\s+(?:efectivas|totales|semanales|en total)\b/i.test(t)) { lineas.push({ tipo: 'vacia' }); continue; }
      // "Lunes: press banca 4x10, remo 4x8" → el día y cada ejercicio por su lado
      const dos = t.match(/^([^:|]{2,45}):\s*(.+)$/);
      if (dos && medida(dos[2]) && encabezado(dos[1]).esDia && !medida(dos[1])) { lineas.push({ tipo: 'texto', t: dos[1], cruda, titulo: true }); t = dos[2].trim(); }
      const orden = t.match(ORDEN);
      if (orden) t = t.slice(orden[0].length);
      const superserie = /^(?:bi|super|tri)\s?-?series?\s*[:\-]?\s*/i.exec(t);
      if (superserie && superserie[0].length < t.length) t = t.slice(superserie[0].length);
      // Varios en una línea: con coma van aparte; con "+" van en superserie
      const partes = t.split(/\s*([,;]\s*(?=\p{L})|\s[+/&]\s+(?=\p{L}))/u);
      const pedazos = partes.filter((_, i) => i % 2 === 0);
      const conMedida = pedazos.length > 1 && pedazos.filter((x) => medida(x)).length > 1 ? pedazos : [t];
      conMedida.forEach((x, i) => {
        const m = medida(x);
        const unido = (i > 0 && (!!superserie || /[+/&]/.test(partes[i * 2 - 1]))) || (!!orden && +orden[2] > 1);
        if (!m) return lineas.push({ tipo: 'texto', t: x, cruda, titulo: titulo || /:\s*$/.test(x), unido });
        // En una tabla, el descanso puede venir sin unidad: "| 90 |"
        const sola = columna && x.includes('|') ? m.despues.match(/\|\s*(\d{1,3})\s*$/)?.[1] : null;
        const descanso = descansoEn(x, false) ?? buscarTiempo(m.despues) ?? (sola ? buscarTiempo(`${sola} ${columna.u}`) : null);
        const a = limpiarNombre(m.antes);
        const d = limpiarNombre(m.despues);
        let nombre = /\p{L}{2}/u.test(a) ? a : d;
        if (nombre === a && /^(?:con|en)\s\p{L}/iu.test(d) && d.split(' ').length < 5) nombre = `${a} ${d.toLowerCase()}`; // "Curl 3x12 con mancuernas"
        lineas.push(/\p{L}{2}/u.test(nombre) ? { tipo: 'ejercicio', nombre, m: { ...m, descanso }, cruda, unido } : { tipo: 'medida', m: { ...m, descanso }, cruda });
      });
    }

    const salida = [];
    const sobran = [];
    let actual = null;
    let antesVacia = true;
    let cabezaSuelta = null; // un título justo antes del día o después: "Lunes" + "Pecho y tríceps"
    const reglas = {}; // "Descanso hombro: 1 min"
    let general = null; // "Descansa 90 s entre series", sin ejercicios alrededor
    let hablaDescansos = false; // está en una lista titulada "Descansos"
    const ultimo = lineas.findLastIndex((l) => l.tipo === 'ejercicio' || l.tipo === 'medida');
    const abrir = (c, descanso = null) => { actual = { nombre: c.nombre, rotulo: c.rotulo, dias: c.dias, descanso, ejercicios: [] }; salida.push(actual); };
    const sumar = (nombre, m, unido, duda = false) => {
      if (!actual) abrir({ nombre: '', rotulo: '', dias: [] });
      const e = reconocer(nombre, idx);
      const p = plano(nombre);
      actual.ejercicios.push({
        nombre: e?.n ?? nombre, musculo: e?.m ?? PISTAS.find(([, re]) => re.test(p))?.[0] ?? '', series: m?.series ?? 3, reps: m?.reps ?? '8-12', descanso: m?.descanso ?? null,
        superserie: !!unido && actual.ejercicios.length > 0, duda: duda || !m || m.duda, nuevo: !e,
      });
    };

    lineas.forEach((l, i) => {
      if (l.tipo === 'vacia') { antesVacia = true; return; }
      const sigue = lineas.slice(i + 1).find((x) => x.tipo !== 'vacia');
      const tras = antesVacia;
      antesVacia = false;
      if (l.tipo === 'descanso') {
        const r = porMusculo(l.t);
        if (!l.s && !r.length) { hablaDescansos = true; return; }
        if (!l.s && !hablaDescansos) { sobran.push(l.cruda.trim()); return; }
        if (r.length) r.forEach(([ms, s]) => ms.forEach((k) => { reglas[k] = s; }));
        else if (actual && i < ultimo) actual.descanso = l.s;
        else general = l.s;
        return;
      }
      hablaDescansos = false;
      if (l.tipo === 'ejercicio') { cabezaSuelta = null; return sumar(l.nombre, l.m, l.unido); }
      if (l.tipo === 'medida') { // "4x10" solo: es del ejercicio de arriba si quedó sin medida
        const u = actual?.ejercicios.at(-1);
        if (u && u.espera) { Object.assign(u, { series: l.m.series, reps: l.m.reps, duda: l.m.duda, descanso: l.m.descanso }); delete u.espera; } else sobran.push(l.cruda.trim());
        return;
      }
      const c = encabezado(l.t);
      const conocido = reconocer(limpiarNombre(l.t), idx);
      if (c.esDia && l.t.length < 70) {
        if (DESCANSO.test(plano(l.t)) && !c.nombre.replace(/descans\w*|libre|rest|off|activo/gi, '').trim()) { actual = null; cabezaSuelta = null; return; }
        abrir(c, descansoEn(l.t, false));
        cabezaSuelta = c.nombre ? null : actual;
        return;
      }
      if (sigue?.tipo === 'medida') { sumar(limpiarNombre(l.t), null, l.unido); actual.ejercicios.at(-1).espera = true; cabezaSuelta = null; return; }
      if (cabezaSuelta && !conocido && c.nombre && l.t.length < 50) { cabezaSuelta.nombre = c.nombre; cabezaSuelta = null; return; }
      if (conocido && !l.titulo) { cabezaSuelta = null; return sumar(limpiarNombre(l.t), null, l.unido); }
      const hayDespues = sigue && (sigue.tipo === 'ejercicio' || (sigue.tipo === 'texto' && !!reconocer(limpiarNombre(sigue.t), idx)));
      const nota = /^(calentamiento|estiramiento|enfriamiento|descanso|nota|notas|tip|tips|warm|objetivo|duracion|recuerda)/.test(plano(l.t));
      if (hayDespues && !nota && c.nombre && l.t.length < 60 && (l.titulo || tras || !actual)) {
        // Un título dentro del mismo día ("Pecho", "Tríceps") no abre otra rutina: la del día sigue
        if (actual?.dias.length && actual.ejercicios.length && !l.titulo) return;
        if (actual?.dias.length || actual?.rotulo) { if (!actual.nombre) actual.nombre = c.nombre; return; }
        return abrir(c);
      }
      sobran.push(l.cruda.trim());
    });

    const listas = salida.filter((r) => r.ejercicios.length);
    listas.forEach((r, i) => {
      r.nombre = (r.nombre || r.rotulo || (listas.length > 1 ? `Rutina ${i + 1}` : 'Mi rutina')).slice(0, 60);
      // Gana lo más preciso: el del ejercicio, el del músculo, el de la rutina y el general
      r.ejercicios.forEach((e) => { delete e.espera; e.descanso ??= reglas[e.musculo] ?? r.descanso ?? general; });
      if (r.ejercicios.length > MAX_EJERCICIOS) sobran.push(...r.ejercicios.splice(MAX_EJERCICIOS).map((e) => e.nombre));
      delete r.rotulo;
      delete r.descanso;
    });
    if (listas.length > MAX_RUTINAS) sobran.push(...listas.splice(MAX_RUTINAS).map((r) => r.nombre));
    return { rutinas: listas, sobran: sobran.map((l) => l.replace(/^[#>|\s*•-]+|[|\s*]+$/g, '').replace(/\s*\|\s*/g, ' · ')) };
  }

  return { rutinas, reconocer: (nombre, biblioteca) => reconocer(nombre, indice(biblioteca)) };
})();
