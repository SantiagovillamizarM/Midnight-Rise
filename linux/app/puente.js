// Corre antes que cada página: le dice que está en el programa y manda sus avisos al escritorio
// (Electron no tiene avisos push; aquí no hacen falta porque la app sigue abierta).
const { contextBridge, ipcRenderer } = require('electron');

const sitio = process.argv.find((a) => a.startsWith('--mr-sitio='))?.slice(11);
const version = process.argv.find((a) => a.startsWith('--mr-version='))?.slice(13);
if (process.isMainFrame && location.protocol === 'file:') {
  contextBridge.exposeInMainWorld('reintentar', () => ipcRenderer.send('reintentar'));
} else if (process.isMainFrame && location.origin === sitio) {
  contextBridge.executeInMainWorld({
    func: (avisar, volumen, version) => {
      window.MREscritorio = 'linux';
      window.MRVersion = version; // para avisar cuando haya otra (public/js/version.js)
      window.MRVolumen = (v) => volumen(+v);
      delete window.PushManager;
      if (window.Notification) {
        Object.defineProperty(Notification, 'permission', { get: () => 'granted' });
        Notification.requestPermission = () => Promise.resolve('granted');
      }
      if (window.ServiceWorkerRegistration) ServiceWorkerRegistration.prototype.showNotification = (t, o) => { avisar(String(t ?? ''), String(o?.body ?? '')); return Promise.resolve(); };
    },
    args: [(t, x) => ipcRenderer.send('aviso', t, x), (v) => ipcRenderer.send('volumen', v), version],
  });
}
