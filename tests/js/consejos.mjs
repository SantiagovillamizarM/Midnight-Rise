// Las recomendaciones de Nox (public/js/nox-consejos.js) con los datos de una cuenta de prueba.
// Lo llama tests/Feature/ConsejosTest.php con un archivo: { zona, ahora, partes }. Contesta { modulo: { casos, comunes } }.
import { readFileSync } from 'node:fs';

const D = JSON.parse(readFileSync(process.argv[2], 'utf8'));
globalThis.window = globalThis;
globalThis.document = { currentScript: { dataset: { zona: D.zona } } };
for (const f of ['zona', 'sin-red-mundo', 'dinero-ahorro', 'nox-consejos']) (0, eval)(readFileSync(new URL(`../../public/js/${f}.js`, import.meta.url), 'utf8'));
// Un módulo que falla se calla en la app; aquí tiene que notarse
console.warn = (...x) => { console.error(...x); process.exitCode = 1; };

const W = MRMundo.crear(D.partes, { reloj: () => D.ahora });
console.log(JSON.stringify(Object.fromEntries(Object.keys(NoxConsejos.NOMBRES).map((m) => [m, { casos: NoxConsejos.casos(m, W, { guardadas: 0 }), comunes: NoxConsejos.comunes(m) }]))));
