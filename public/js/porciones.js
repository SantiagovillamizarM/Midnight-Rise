// Contar porciones: "2 tamales" en vez de "800 g". En la base siempre se guarda el total (gramos, ml o unidades).
// Una medida es { uno: 'tamal', varios: 'tamales', tam: 400 }. Lo usa alimentacion.js y se prueba en tests/js/porciones.mjs.
window.MRPorciones = (() => {
  const num = (n, dec = 2) => Number(n).toLocaleString('es-CO', { maximumFractionDigits: dec });
  const normal = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
  const FRACCION = { 0.5: '1/2', 0.25: '1/4', 0.75: '3/4' };

  // ---------- Plurales ----------
  const QUIETAS = new Set(['de', 'del', 'con', 'sin', 'para', 'en', 'a', 'al', 'y']);
  function plural(p) {
    if (/[sx]$/i.test(p)) return p;
    if (/z$/i.test(p)) return `${p.slice(0, -1)}ces`;
    if (/[aeiouáéó]$/i.test(p)) return `${p}s`;
    if (/[áéíóú]n$/i.test(p)) return `${p.slice(0, -2)}${{ á: 'a', é: 'e', í: 'i', ó: 'o', ú: 'u' }[p.at(-2).toLowerCase()]}nes`;
    if (/([dlnríy]|ch)$/i.test(p)) return `${p}es`; // cuyes, sándwiches
    return `${p}s`; // scoop, snack…
  }
  /** "arepa mediana" → "arepas medianas"; "vaso de leche" → "vasos de leche" */
  function enPlural(frase) {
    let sigue = true;
    return frase.split(' ').map((p) => { if (QUIETAS.has(p.toLowerCase())) sigue = false; return sigue ? plural(p) : p; }).join(' ');
  }
  const enSingular = (frase) => frase.split(' ').map((p) => p.replace(/([aeiou])s$/i, '$1')).join(' ');

  // ---------- Medidas de un alimento ----------
  /** "3 cucharadas" → [3, "cucharadas"]; "1/2 taza" → [0.5, "taza"]; "Porción mediana" → [1, "porción mediana"] */
  function partir(nombre) {
    const m = nombre.trim().match(/^(?:(\d+)\/(\d+)|(\d+(?:[.,]\d+)?))\s+(.+)$/);
    if (!m || /^de\s/i.test(m[4])) return [1, m ? nombre.trim() : nombre.trim().replace(/^./, (c) => c.toLowerCase())];
    const n = m[1] ? +m[1] / +m[2] : parseFloat(m[3].replace(',', '.'));
    return n > 0 ? [n, m[4]] : [1, nombre.trim()];
  }

  /** Las porciones del alimento: [{ nombre, n, medida }]. "1 huevo", "2 huevos" y "3 huevos" son la misma medida. */
  function opciones(a) {
    const medidas = [];
    const lista = a.porciones.map((p) => {
      const [n, resto] = partir(p.nombre);
      const tam = p.cantidad / n;
      const uno = n > 1 ? enSingular(resto) : resto;
      let medida = medidas.find((m) => normal(m.uno) === normal(uno) && Math.abs(m.tam - tam) < tam * 0.02);
      if (!medida) medidas.push(medida = { uno, varios: /^\d/.test(uno) ? null : enPlural(uno), tam });
      return { nombre: p.nombre, n, medida };
    });
    if (a.unidad === 'u' && !lista.length) lista.push({ nombre: '1 unidad', n: 1, medida: { uno: 'unidad', varios: 'unidades', tam: 1 } });
    return lista;
  }

  /** "2 tamales", "1/2 taza", "1,5 arepas" */
  function contar(n, m) {
    if (!m.varios) return n === 1 ? m.uno : `${num(n)} × ${m.uno}`;
    return `${FRACCION[n] ?? num(n)} ${n > 1 ? m.varios : m.uno}`;
  }

  const entero = (n, cada = 1) => { const x = Math.round(n / cada) * cada; return x > 0 && Math.abs(n - x) < 0.02 ? x : null; };

  /** ¿Cuántas porciones son 800 g? { n, medida }, o null si no da cuentas redondas (se muestra en gramos). */
  function medir(a, cantidad) {
    const ops = opciones(a);
    const exacta = ops.find((o) => Math.abs(o.n * o.medida.tam - cantidad) < 0.02);
    if (exacta) return { n: exacta.n, medida: exacta.medida };
    for (const cada of [1, 0.5]) {
      const c = ops.map((o) => ({ n: entero(cantidad / o.medida.tam, cada), medida: o.medida })).filter((x) => x.n && x.n <= 30);
      if (c.length) return c.reduce((x, y) => (y.n < x.n ? y : x));
    }
    return null;
  }

  function texto(a, cantidad) {
    const m = medir(a, cantidad);
    return m ? contar(m.n, m.medida) : `${num(cantidad, 1)} ${a.unidad === 'u' ? (cantidad === 1 ? 'unidad' : 'unidades') : a.unidad}`;
  }

  /** + y −: de a una; por debajo de una, la mitad. */
  const paso = (n, sentido) => (sentido > 0 ? (n < 1 ? 1 : n + 1) : n > 1 ? Math.max(0.5, n - 1) : 0.5);
  const total = (n, m) => +(n * m.tam).toFixed(2);

  // ---------- "2 tamales" o "200 g de arroz" en el buscador ----------
  const NUMEROS = { un: 1, una: 1, uno: 1, dos: 2, tres: 3, cuatro: 4, cinco: 5, seis: 6, siete: 7, ocho: 8, nueve: 9, diez: 10, medio: 0.5, media: 0.5 };
  /** { n, palabras, medida: 'g' | 'ml' | null } o null si no empieza con un número */
  function leer(busqueda) {
    const m = normal(busqueda).match(/^(?:(\d+)\/(\d+)|(\d+(?:[.,]\d+)?)|([a-z]+))(?:\s*(gr?|gramos?|ml|mililitros?)(?=\s)|\s)\s*(?:de\s+)?(\S.*)$/);
    if (!m) return null;
    const n = m[1] ? +m[1] / +m[2] : m[3] ? parseFloat(m[3].replace(',', '.')) : NUMEROS[m[4]];
    if (!(n > 0) || n > 10000) return null;
    return { n, medida: m[5] ? (m[5][0] === 'g' ? 'g' : 'ml') : null, palabras: m[6].split(/\s+/).filter((p) => p !== 'de') };
  }
  const formas = (p) => [p, p.replace(/s$/, ''), p.length > 4 ? p.replace(/es$/, '') : p, p.replace(/ces$/, 'z')];
  const esta = (p, donde) => formas(p).some((f) => f && donde.includes(f));

  /** Cantidad total de este alimento para lo leído, o null si no es este alimento. "2 tazas de arroz" elige la taza. */
  function calza(a, leido) {
    const ops = opciones(a);
    let op = null;
    for (const p of leido.palabras) {
      if (esta(p, a.buscar)) continue;
      const o = ops.find((x) => esta(p, normal(x.medida.uno)));
      if (!o) return null;
      op ??= o;
    }
    if (op && leido.palabras.every((p) => !esta(p, a.buscar))) return null; // "2 tazas" a secas no es ningún alimento
    if (leido.medida) return leido.medida === a.unidad ? leido.n : null;
    op ??= ops[0];
    if (!op) return leido.n >= 10 ? leido.n : a.base * leido.n;
    return total(leido.n, op.medida);
  }

  /**
   * Qué tan arriba sale en el buscador (menos es mejor): primero lo que se llama así, luego lo que lo lleva en el
   * nombre, luego en otros nombres o región, y al final lo que solo lo tiene dentro de otra palabra ("pan" en "panela").
   */
  function lugar(a, palabras) {
    const utiles = palabras.filter((p) => !QUIETAS.has(p));
    if (!utiles.length) return 3;
    const en = (texto) => normal(texto).split(/[^a-z0-9]+/).flatMap(formas);
    const igual = (p, lista) => formas(p).some((f) => lista.includes(f));
    const nombre = en(a.nombre);
    if (utiles.every((p) => igual(p, nombre))) return igual(utiles[0], en(a.nombre.split(' ')[0])) ? 0 : 1;
    return utiles.every((p) => igual(p, en(a.buscar))) ? 2 : 3;
  }

  return { opciones, medir, contar, texto, paso, total, leer, calza, esta, lugar, enPlural };
})();
