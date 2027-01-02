// El lector de rutinas pegadas (public/js/gym-leer.js) con la biblioteca de verdad. Lo llama tests/Feature/GymPegarTest.php
// con un archivo: { biblioteca: [{ n, m }], textos: [texto] }. Contesta lo leído de cada uno.
import { readFileSync } from 'node:fs';

const D = JSON.parse(readFileSync(process.argv[2], 'utf8'));
globalThis.window = globalThis;
(0, eval)(readFileSync(new URL('../../public/js/gym-leer.js', import.meta.url), 'utf8'));
console.log(JSON.stringify(D.textos.map((t) => MRLeer.rutinas(t, D.biblioteca))));
