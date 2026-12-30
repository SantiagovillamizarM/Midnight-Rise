// Arma public/descargas/MidnightRise.deb (Ubuntu, Linux Mint, Debian…) desde cualquier sistema. Uso: node linux/construir.mjs
// Un .deb es un archivo "ar" con dos .tar.gz adentro: aquí se escriben a mano, no hace falta Linux.
import { gzipSync } from 'node:zlib';
import { readFileSync, readdirSync, writeFileSync } from 'node:fs';

const aqui = new URL('.', import.meta.url);
const lee = (f) => readFileSync(new URL(f, aqui));
const texto = (f) => Buffer.from(lee(f).toString('utf8').replace(/\r\n/g, '\n')); // en Linux un \r rompe los scripts
const VERSION = JSON.parse(lee('app/package.json')).version;
const FECHA = 1767225600; // fija: sin cambios, sale el mismo archivo

function tar(archivos) {
  const partes = [];
  const poner = (nombre, datos, modo, tipo) => {
    const b = Buffer.alloc(512);
    const oct = (v, i, n) => b.write(v.toString(8).padStart(n - 1, '0') + '\0', i, 'latin1');
    b.write(nombre, 0); oct(modo, 100, 8); oct(0, 108, 8); oct(0, 116, 8); oct(datos.length, 124, 12); oct(FECHA, 136, 12);
    b.write('        ', 148); b.write(tipo, 156); b.write('ustar\0' + '00', 257, 'latin1'); b.write('root', 265); b.write('root', 297);
    b.write(b.reduce((s, x) => s + x, 0).toString(8).padStart(6, '0') + '\0 ', 148, 'latin1');
    partes.push(b, datos, Buffer.alloc((512 - (datos.length % 512)) % 512));
  };
  const carpetas = new Set(['./']);
  for (const n of Object.keys(archivos)) n.split('/').slice(0, -1).reduce((p, x) => { const c = `${p}${x}/`; if (x !== '.') carpetas.add(c); return c; }, '');
  [...carpetas].forEach((c) => poner(c, Buffer.alloc(0), 0o755, '5'));
  Object.entries(archivos).forEach(([n, [datos, modo = 0o644]]) => poner(n, datos, modo, '0'));
  return gzipSync(Buffer.concat([...partes, Buffer.alloc(1024)]), { level: 9 });
}

const datos = {
  ...Object.fromEntries(readdirSync(new URL('app/', aqui)).map((f) => [`./opt/midnight-rise/app/${f}`, [/\.png$/.test(f) ? lee(`app/${f}`) : texto(`app/${f}`)]])),
  './opt/midnight-rise/bajar-motor': [texto('paquete/bajar-motor'), 0o755],
  './opt/midnight-rise/apparmor': [texto('paquete/apparmor')],
  './usr/bin/midnight-rise': [texto('paquete/midnight-rise'), 0o755],
  './usr/share/applications/midnight-rise.desktop': [texto('paquete/midnight-rise.desktop')],
  './usr/share/icons/hicolor/512x512/apps/midnight-rise.png': [lee('app/icono.png')],
};
const control = `Package: midnight-rise
Version: ${VERSION}
Architecture: amd64
Maintainer: Midnight Rise <rise@cybertec.net.co>
Installed-Size: 330000
Section: utils
Priority: optional
Homepage: https://midnightrise.cybertec.net.co
Depends: curl, ca-certificates, unzip, pulseaudio-utils, xdg-utils, libnotify4, libnss3, libxss1, libxtst6, libgbm1, libsecret-1-0, libgtk-3-0t64 | libgtk-3-0, libatspi2.0-0t64 | libatspi2.0-0, libasound2t64 | libasound2
Recommends: libnotify-bin, pkexec | policykit-1
Description: Tu protocolo para ser mejor cada día
 Gym, alimentación, dinero, calendario, recordatorios y tu música en una sola app.
 Al cerrar la ventana sigue en la barra: la música y las alarmas no paran.
`;
const scripts = { './control': [Buffer.from(control)], './postinst': [texto('paquete/postinst'), 0o755], './postrm': [texto('paquete/postrm'), 0o755] };
const pieza = (n, d) => Buffer.concat([Buffer.from(n.padEnd(16) + String(FECHA).padEnd(12) + '0'.padEnd(6) + '0'.padEnd(6) + '100644'.padEnd(8) + String(d.length).padEnd(10) + '`\n', 'latin1'), d, Buffer.alloc(d.length % 2, '\n')]);
const deb = Buffer.concat([Buffer.from('!<arch>\n'), pieza('debian-binary', Buffer.from('2.0\n')), pieza('control.tar.gz', tar(scripts)), pieza('data.tar.gz', tar(datos))]);
writeFileSync(new URL('../public/descargas/MidnightRise.deb', aqui), deb);
console.log(`MidnightRise.deb ${VERSION} ${(deb.length / 1024).toFixed(0)} KB`);
