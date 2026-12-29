// Botones "Instalar" de la landing. La app solo se usa instalada, así que
// estos botones son la única forma de entrar.
(() => {
  const botones = [...document.querySelectorAll('[data-install]')];
  const mensajes = [...document.querySelectorAll('[data-installed-msg]')];
  const iosSheet = document.getElementById('ios-sheet');
  const iosClose = document.getElementById('ios-sheet-close');
  const instrucciones = document.getElementById('como-instalar');

  const ua = navigator.userAgent;
  const isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const isAndroid = /android/i.test(ua);

  // Resalta las instrucciones del dispositivo actual
  const platform = isIOS ? 'ios' : isAndroid ? 'android' : 'desktop';
  document.querySelector(`[data-platform="${platform}"]`)?.classList.add('current');

  const mostrarInstalada = () => {
    botones.forEach((b) => (b.hidden = true));
    mensajes.forEach((m) => (m.hidden = false));
  };

  // iPhone: Apple no permite botón de instalar → mostramos instrucciones
  if (isIOS) {
    botones.forEach((b) => b.addEventListener('click', () => (iosSheet.hidden = false)));
    iosClose.addEventListener('click', () => (iosSheet.hidden = true));
    iosSheet.addEventListener('click', (e) => { if (e.target === iosSheet) iosSheet.hidden = true; });
    return;
  }

  // Windows: el programa (.exe), que sigue junto al reloj al cerrar la ventana. No se instala desde el navegador
  const programa = document.getElementById('bajar-windows');
  if (programa && /windows/i.test(ua)) {
    window.addEventListener('beforeinstallprompt', (e) => e.preventDefault());
    botones.forEach((b) => b.addEventListener('click', () => {
      programa.click();
      instrucciones.scrollIntoView({ behavior: 'smooth' });
    }));
    return;
  }

  // Android / Mac / Linux: el navegador avisa cuando la app se puede instalar
  let deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
  });

  botones.forEach((b) => b.addEventListener('click', async () => {
    // Navegador sin instalación directa (o ya instalada): mostrar los pasos
    if (!deferredPrompt) {
      instrucciones.scrollIntoView({ behavior: 'smooth' });
      return;
    }
    deferredPrompt.prompt();
    const { outcome } = await deferredPrompt.userChoice;
    deferredPrompt = null;
    if (outcome === 'accepted') mostrarInstalada();
  }));

  window.addEventListener('appinstalled', mostrarInstalada);
})();
