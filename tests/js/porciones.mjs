// Las cuentas de public/js/porciones.js con el catálogo de verdad. Lo llama tests/Feature/AlimentacionTest.php
// con un archivo: { catalogo, textos: [[clave, cantidad]], busquedas: [[texto, clave]] }.
import { readFileSync } from 'node:fs';

const D = JSON.parse(readFileSync(process.argv[2], 'utf8'));
globalThis.window = globalThis;
(0, eval)(readFileSync(new URL('../../public/js/porciones.js', import.meta.url), 'utf8'));
const A = Object.fromEntries(D.catalogo.map((a) => [a.clave, a]));

console.log(JSON.stringify({
  textos: D.textos.map(([k, c]) => MRPorciones.texto(A[k], c)),
  busquedas: D.busquedas.map(([t, k]) => { const l = MRPorciones.leer(t); return l && MRPorciones.calza(A[k], l); }),
  // Cada porción del catálogo se vuelve a leer igual: "1 tamal" son 400 g y 400 g es "1 tamal"
  raras: D.catalogo.flatMap((a) => MRPorciones.opciones(a).filter((o) => Math.abs(MRPorciones.total(o.n, o.medida) - a.porciones.find((p) => p.nombre === o.nombre).cantidad) > 0.02).map((o) => `${a.clave}: ${o.nombre}`)),
  dobles: D.catalogo.flatMap((a) => MRPorciones.opciones(a).map((o) => MRPorciones.contar(2, o.medida))),
}));
