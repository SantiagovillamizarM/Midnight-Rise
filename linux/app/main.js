// Midnight Rise para Linux: lo mismo que escritorio/MidnightRise.cs en Windows. Abre la app en su ventana y, al
// cerrarla con la X, se queda en la barra de arriba (música, Spotify y alarmas siguen).
// El motor es Electron con soporte de Spotify (castlabs). No va en el paquete: lo baja paquete/bajar-motor.
const { app, BrowserWindow, Menu, Notification, Tray, components, ipcMain, nativeImage, screen, session, shell } = require('electron');
const { execFile } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const arg = (n) => process.argv.find((a) => a.startsWith(`--${n}=`))?.slice(n.length + 3);
const SITIO = new URL(arg('url') ?? 'https://midnightrise.cybertec.net.co').origin;
const NOMBRE = 'Midnight Rise';
const icono = path.join(__dirname, 'icono.png');
let ventana = null;
let bandeja = null;
let salir = false;

app.setName(NOMBRE);
app.setPath('userData', path.join(app.getPath('appData'), arg('datos') ?? 'midnight-rise'));
// Escondida debe seguir sonando y vigilando las alarmas a tiempo, así que no se le frena el reloj
app.commandLine.appendSwitch('autoplay-policy', 'no-user-gesture-required');
app.commandLine.appendSwitch('disable-background-timer-throttling');
app.commandLine.appendSwitch('disable-renderer-backgrounding');
app.commandLine.appendSwitch('disable-features', 'IntensiveWakeUpThrottling');
app.commandLine.appendSwitch('lang', 'es');
// Google y Spotify no dejan entrar a un navegador que no conocen: se presenta como el Chrome que lleva dentro
app.userAgentFallback = app.userAgentFallback.replace(/ (Electron|midnight-rise|Midnight Rise|MidnightRise)\/\S+/gi, '');

// Una sola a la vez: abrirla de nuevo muestra la que está escondida
if (!app.requestSingleInstanceLock()) app.quit();
else {
  app.on('second-instance', mostrar);
  app.on('window-all-closed', () => {});
  app.on('before-quit', () => { salir = true; });
  app.on('will-quit', volumenAlSalir);
  app.whenReady().then(empezar);
}

const dato = (n) => path.join(app.getPath('userData'), n);
const mia = (url) => { try { return new URL(url).origin === SITIO; } catch { return false; } };
const de = (url, dominio) => { try { const u = new URL(url); return u.protocol === 'https:' && (u.hostname === dominio || u.hostname.endsWith(`.${dominio}`)); } catch { return false; } };
const afuera = (url) => { if (/^(https?|mailto):/i.test(url)) shell.openExternal(url).catch(() => {}); };

async function empezar() {
  permisos();
  crearBandeja();
  // La pieza que necesita Spotify (Widevine) se baja la primera vez; sin internet no se espera
  await Promise.race([components?.whenReady().catch((e) => console.error('Widevine:', e.message)), new Promise((ok) => setTimeout(ok, 12000))]);
  crearVentana(!process.argv.includes('--segundo-plano'));
}

function permisos() {
  const deja = (url, permiso) => (mia(url) ? ['notifications', 'clipboard-sanitized-write', 'clipboard-read', 'fullscreen', 'media', 'mediaKeySystem', 'persistent-storage', 'wake-lock', 'screen-wake-lock'].includes(permiso)
    : de(url, 'spotify.com') && ['mediaKeySystem', 'clipboard-sanitized-write', 'fullscreen'].includes(permiso));
  const s = session.defaultSession;
  s.setPermissionRequestHandler((w, permiso, si, d) => si(deja(d.requestingUrl ?? w?.getURL(), permiso)));
  s.setPermissionCheckHandler((w, permiso, origen) => deja(origen, permiso));
}

function crearVentana(ver) {
  ventana = new BrowserWindow({
    ...lugar(), minWidth: 400, minHeight: 560, show: false, title: NOMBRE, icon: icono, backgroundColor: '#000000', autoHideMenuBar: true,
    webPreferences: { preload: path.join(__dirname, 'puente.js'), contextIsolation: true, sandbox: true, nodeIntegration: false, spellcheck: false, additionalArguments: [`--mr-sitio=${SITIO}`, `--mr-version=${require('./package.json').version}`] },
  });
  Menu.setApplicationMenu(null);
  const w = ventana.webContents;
  if (ver) { ventana.show(); if (leer('ventana.json')?.max) ventana.maximize(); }

  // Solo se saca al navegador lo que sale de la app. Entrar con Google pasa por varias direcciones suyas antes de volver
  w.on('will-navigate', (e) => { if (e.isMainFrame === false || mia(e.url) || de(e.url, 'accounts.google.com') || !mia(w.getURL())) return; e.preventDefault(); afuera(e.url); });
  // Entrar a Spotify o a Google se hace aquí, para que la sesión quede en la app; lo demás, en el navegador
  w.setWindowOpenHandler(({ url }) => {
    if (de(url, 'spotify.com') || de(url, 'accounts.google.com')) return { action: 'allow', overrideBrowserWindowOptions: { icon: icono, autoHideMenuBar: true, backgroundColor: '#000000', webPreferences: { preload: undefined, sandbox: true } } };
    afuera(url);
    return { action: 'deny' };
  });
  w.on('did-fail-load', (e, codigo, texto, url, principal) => { if (principal && codigo !== -3) { w.loadFile(path.join(__dirname, 'sin-conexion.html')); clearTimeout(reintento); reintento = setTimeout(ir, 10000); } });
  w.on('render-process-gone', () => setTimeout(ir, 500));

  ventana.on('close', (e) => {
    guardarLugar();
    if (salir) return;
    e.preventDefault();
    ventana.hide(); // la página sabe que no se ve: para las animaciones, no el sonido
    if (!fs.existsSync(dato('avisado'))) {
      fs.writeFileSync(dato('avisado'), '');
      avisar('Sigo aquí', 'La música y las alarmas siguen. Para volver, toca la luna de la barra o abre la app otra vez.');
    }
  });
  ventana.on('closed', () => { ventana = null; }); // la propia página la cerró: se crea otra al volver
  ir();
}
let reintento = 0;
function ir() { clearTimeout(reintento); if (ventana && !ventana.isDestroyed()) ventana.loadURL(`${SITIO}/app`).catch(() => {}); }

function mostrar() {
  if (!ventana) { if (bandeja || app.isReady()) crearVentana(true); return; }
  if (ventana.isMinimized()) ventana.restore();
  ventana.show();
  ventana.focus();
}

// ---------- Junto al reloj ----------
function crearBandeja() {
  try { bandeja = new Tray(nativeImage.createFromPath(path.join(__dirname, 'bandeja.png'))); } catch { return; } // algunos escritorios no tienen
  bandeja.setToolTip(NOMBRE);
  bandeja.setContextMenu(Menu.buildFromTemplate([
    { label: `Abrir ${NOMBRE}`, click: mostrar },
    { label: 'Abrir al iniciar sesión', type: 'checkbox', checked: fs.existsSync(autoarranque()), click: (m) => alIniciar(m.checked) },
    { type: 'separator' },
    { label: 'Cerrar del todo', click: () => { salir = true; app.quit(); } },
  ]));
  bandeja.on('click', mostrar);
}
const autoarranque = () => path.join(app.getPath('appData'), 'autostart', 'midnight-rise.desktop');
function alIniciar(si) {
  if (!si) return fs.rmSync(autoarranque(), { force: true });
  fs.mkdirSync(path.dirname(autoarranque()), { recursive: true });
  fs.writeFileSync(autoarranque(), '[Desktop Entry]\nType=Application\nName=Midnight Rise\nExec=/usr/bin/midnight-rise --segundo-plano\nIcon=midnight-rise\n');
}

// ---------- Lo que manda la página (puente.js) ----------
const suya = (e) => mia(e.senderFrame?.url ?? '');
ipcMain.on('reintentar', ir);
ipcMain.on('aviso', (e, titulo, texto) => { if (suya(e)) avisar(String(titulo), String(texto)); });
ipcMain.on('volumen', (e, v) => { if (suya(e) && Number.isFinite(v)) { nivel = Math.min(1, Math.max(0, v)); ponerVolumen(); } });

const vivos = new Set(); // que no se los lleve el recolector antes de tocarlos
function avisar(titulo, texto) {
  const n = new Notification({ title: titulo || NOMBRE, body: texto, icon: icono });
  vivos.add(n);
  n.on('click', mostrar);
  n.on('close', () => vivos.delete(n));
  n.show();
}

// ---------- Volumen ----------
// El reproductor de Spotify no deja cambiar su volumen desde la página: se baja el sonido de esta app en el
// mezclador del sistema (PulseAudio o PipeWire), no el del computador. Cada sonido nuevo abre otra línea, por eso se repite.
let nivel = 1;
let relojVolumen = null;
const pactl = (...a) => new Promise((ok) => execFile('pactl', a, { env: { ...process.env, LC_ALL: 'C' }, timeout: 3000 }, (e, s) => ok(e ? '' : s)));
async function ponerVolumen() {
  relojVolumen ??= setInterval(ponerVolumen, 1500);
  const mios = new Set(app.getAppMetrics().map((p) => String(p.pid)));
  for (const parte of (await pactl('list', 'sink-inputs')).split(/\n(?=Sink Input #)/)) {
    const id = parte.match(/^Sink Input #(\d+)/)?.[1];
    if (!id || !mios.has(parte.match(/application\.process\.id = "(\d+)"/)?.[1])) continue;
    const ahora = +parte.match(/Volume:.*?(\d+)%/)?.[1];
    // El 65536 es el 100 %. pactl usa una curva cúbica y la barra ya trae la suya
    const pide = Math.round(Math.cbrt(nivel) * 100);
    if (ahora !== pide) await pactl('set-sink-input-volume', id, `${pide}%`);
  }
}
// El sistema recuerda el volumen de cada app: que no quede bajo
function volumenAlSalir(e) {
  if (!relojVolumen || nivel === 1) return;
  e.preventDefault();
  clearInterval(relojVolumen);
  nivel = 1;
  Promise.race([ponerVolumen(), new Promise((ok) => setTimeout(ok, 1500))]).finally(() => { clearInterval(relojVolumen); relojVolumen = null; app.quit(); });
}

// ---------- Dónde estaba la ventana ----------
function leer(n) { try { return JSON.parse(fs.readFileSync(dato(n), 'utf8')); } catch { return null; } }
function lugar() {
  const a = screen.getPrimaryDisplay().workArea;
  const v = leer('ventana.json');
  // Solo si se sigue viendo (pudieron quitar un monitor)
  if (v && screen.getAllDisplays().some(({ workArea: p }) => Math.min(p.x + p.width, v.x + v.width) - Math.max(p.x, v.x) > 200 && Math.min(p.y + p.height, v.y + v.height) - Math.max(p.y, v.y) > 100)) return { x: v.x, y: v.y, width: v.width, height: v.height };
  return { width: Math.round(a.width * 0.75), height: Math.round(a.height * 0.85), center: true };
}
function guardarLugar() { try { fs.writeFileSync(dato('ventana.json'), JSON.stringify({ ...ventana.getNormalBounds(), max: ventana.isMaximized() })); } catch {} }
