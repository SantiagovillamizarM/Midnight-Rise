// Revisa que la app sin internet (public/js/sin-red-mundo.js) dé lo mismo que el servidor.
// Lo llama tests/Feature/SinRedTest.php con un archivo: { zona, partes, pasos: [{ op, estado, json, lecturas: {url: json} }] }
import { readFileSync } from 'node:fs';

const D = JSON.parse(readFileSync(process.argv[2], 'utf8'));
globalThis.window = globalThis;
globalThis.document = { currentScript: { dataset: { zona: D.zona } } };
for (const f of ['zona', 'sin-red-mundo']) (0, eval)(readFileSync(new URL(`../../public/js/${f}.js`, import.meta.url), 'utf8'));

// Lo que no se puede (ni hace falta) saber sin internet
const APARTE = /\.(sesiones\[\d+\]\.(hace|actual)|push|sugerencias)$/;
const fallas = [];
// Como texto con los campos en orden alfabético: el servidor y el navegador no los mandan en el mismo orden
const texto = (x) => JSON.stringify(x, (_, v) => (v && typeof v === 'object' && !Array.isArray(v) ? Object.fromEntries(Object.entries(v).sort(([p], [q]) => (p < q ? -1 : 1))) : v));
function comparar(a, b, donde) {
  if (fallas.length > 25 || APARTE.test(donde)) return;
  if (Array.isArray(a) && !a.length && b && typeof b === 'object' && !Object.keys(b).length) return; // {} y [] vacíos
  // En estas el servidor no promete un orden (la pantalla las ordena)
  if (/\.(favoritos|eventos)$|\/alarmas$|agenda\.sin_hora$/.test(donde)) [a, b] = [a, b].map((l) => [...l].sort((x, y) => (texto(x) < texto(y) ? -1 : 1)));
  if (a && b && typeof a === 'object' && typeof b === 'object') {
    if (Array.isArray(a) && Array.isArray(b) && a.length !== b.length) return void fallas.push(`${donde}: ${a.length} en el servidor y ${b.length} aquí`);
    for (const k of new Set([...Object.keys(a), ...Object.keys(b)])) comparar(a[k], b[k], Array.isArray(a) ? `${donde}[${k}]` : `${donde}.${k}`);
    return;
  }
  if (typeof a === 'number' && typeof b === 'number' && Math.abs(a - b) < 1e-6) return;
  if (a !== b) fallas.push(`${donde}: servidor ${JSON.stringify(a)}, aquí ${JSON.stringify(b)}`);
}

const mapa = {};
const W = MRMundo.crear(D.partes, { mapa, reloj: () => D.ahora });
D.pasos.forEach((p, i) => {
  const nombre = `${i} ${p.op.metodo} ${p.op.url} ${JSON.stringify(p.op.cuerpo ?? {}).slice(0, 90)}`;
  D.ahora = p.op.cuando;
  if (p.op.metodo !== 'GET') {
    const tmp = 1e14 + i * 100;
    const r = MRMundo.rutaDe(p.op.metodo, p.op.url);
    if (!r) return void fallas.push(`${nombre}: no está en la lista`);
    if (p.estado < 300) r.ids(p.json).forEach((id, n) => { mapa[-(tmp + n)] = id; });
    let x;
    try { x = W.aplicar({ ...p.op, tmp }); } catch (e) { if (!e.estado) throw new Error(`${nombre}: ${e.stack}`); x = { estado: e.estado, json: p.json }; }
    if (x.estado !== p.estado) fallas.push(`${nombre}: servidor ${p.estado}, aquí ${x.estado} ${JSON.stringify(x.estado > 299 ? x : p.json).slice(0, 200)}`);
    else if (p.estado !== 204) { const { ids, ...json } = p.json; comparar(json, x.json, nombre); }
  }
  for (const [url, json] of Object.entries(p.lecturas)) comparar(json, url === '#resumen' ? W.resumen() : url === '#inicio' ? W.inicio() : W.leer(url), `${nombre} → ${url}`);
});
console.log(fallas.length ? fallas.join('\n') : `IGUAL ${D.pasos.length}`);
process.exit(fallas.length ? 1 : 0);
