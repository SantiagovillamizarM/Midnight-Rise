// Aviso de "Hay una versión nueva": solo para quien tiene instalado el .exe, el .apk o el .deb y se quedó atrás.
// Lo de la web llega solo; esto es para cuando cambia el instalador. Las versiones publicadas salen de Pwa::VERSIONES.
(() => {
  const publicadas = JSON.parse(document.currentScript.dataset.versiones);
  const ESPERA = 3 * 864e5; // "Más tarde" lo calla 3 días
  const leer = (k) => { try { return localStorage.getItem(k); } catch { return null; } };
  const poner = (k, v) => { try { localStorage.setItem(k, v); } catch { /* sin espacio */ } };

  /** a < b, por partes: 1.9 < 1.10 */
  function menor(a, b) {
    const [x, y] = [a, b].map((v) => String(v).split('.').map(Number));
    for (let i = 0; i < Math.max(x.length, y.length); i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) < (y[i] || 0);
    return false;
  }

  /** Qué tiene instalado. Los instaladores de antes no decían su versión: es la que había cuando se hizo este aviso. */
  function instalada() {
    if (window.MREscritorio === 'linux') return ['linux', window.MRVersion ?? '1.0.0'];
    if (window.MREscritorio) return ['windows', window.MRVersion ?? (window.MRVolumen ? '1.1' : '1.0')];
    // El .apk abre /app?apk=2: se recuerda, porque al cambiar de pantalla ya no está en la dirección
    const abre = new URLSearchParams(location.search).get('apk');
    if (/^\d+$/.test(abre ?? '')) poner('mr-apk-version', abre);
    let apk = null;
    try { apk = sessionStorage.getItem('mr-apk'); } catch { /* bloqueado */ }
    return apk || abre ? ['android', leer('mr-apk-version') ?? '1'] : null;
  }

  const PASOS = {
    windows: ['MidnightRise.exe', ['Descárgala.', 'Junto al reloj, clic derecho en la luna → <b>Cerrar del todo</b>.', 'Abre el archivo que descargaste y borra el anterior.']],
    android: ['MidnightRise.apk', ['Descárgala y ábrela desde el aviso de descarga.', 'Toca <b>Actualizar</b>. No desinstales la que tienes.']],
    linux: ['MidnightRise.deb', ['Descárgala y ábrela con doble clic para instalarla encima.', 'En la luna de la barra, toca <b>Cerrar del todo</b> y ábrela otra vez.']],
  };

  const tengo = instalada();
  const nueva = tengo && publicadas[tengo[0]];
  if (!nueva || !menor(tengo[1], nueva)) return;
  const [callada, hasta] = (leer('mr-version-luego') ?? '').split('|');
  if (callada === nueva && Date.now() < +hasta) return;

  const [archivo, pasos] = PASOS[tengo[0]];
  const caja = document.createElement('aside');
  caja.className = 'version';
  caja.setAttribute('role', 'status');
  caja.innerHTML = `
    <div class="version-cab">
      <svg aria-hidden="true"><use href="#i-descargar"/></svg>
      <p><strong>Hay una versión nueva de la app</strong><small>Tu cuenta y tus datos se quedan.</small></p>
    </div>
    <div class="version-pasos" inert><ol>${pasos.map((p) => `<li>${p}</li>`).join('')}</ol></div>
    <div class="version-botones">
      <a class="version-si" href="/descargas/${archivo}?v=${nueva}" download="${archivo}">Descargar</a>
      <button type="button" data-luego>Más tarde</button>
    </div>`;

  const cerrar = () => {
    caja.classList.add('sale');
    setTimeout(() => caja.remove(), 350);
  };
  caja.querySelector('a').addEventListener('click', (e) => {
    if (!navigator.onLine) { e.preventDefault(); caja.querySelector('small').textContent = 'Necesitas internet para descargarla.'; return; }
    // Mientras baja, se ven los pasos
    caja.classList.add('abierta');
    caja.querySelector('.version-pasos').inert = false;
    e.currentTarget.textContent = 'Descargar otra vez';
    caja.querySelector('[data-luego]').textContent = 'Cerrar';
  });
  caja.querySelector('[data-luego]').addEventListener('click', () => { poner('mr-version-luego', `${nueva}|${Date.now() + ESPERA}`); cerrar(); });

  // Espera a que Nox termine su tutorial para no hablar los dos a la vez
  function mostrar() {
    if (document.querySelector('.guia, dialog[open]') || document.visibilityState === 'hidden') return setTimeout(mostrar, 3000);
    document.body.append(caja);
  }
  setTimeout(mostrar, 2500);
})();
