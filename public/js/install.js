// Descargar e instalar desde la landing. En Windows, Android y Linux los botones grandes bajan el archivo de su sistema;
// en Mac instala el navegador y en iPhone se muestran los pasos. La sección es partials/descargar.blade.php.
(() => {
  const baja = document.getElementById('descargar');
  const seccion = document.getElementById('como-instalar');
  const botones = [...document.querySelectorAll('[data-install]')];
  const mensajes = [...document.querySelectorAll('[data-installed-msg]')];
  const iosSheet = document.getElementById('ios-sheet');
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  // Un iPad dice que es un Mac
  const sistema = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1 ? 'ios' : baja.dataset.sistema;

  // ---------- Pestañas ----------
  const tabs = [...baja.querySelectorAll('[role="tab"]')];
  const cuerpo = baja.querySelector('.baja-cuerpo');
  function elegir(k) {
    const antes = cuerpo.querySelector('.abierto');
    const panel = document.getElementById(`para-${k}`);
    if (antes === panel) return;
    const h = cuerpo.offsetHeight;
    tabs.forEach((t) => { const si = t.dataset.para === k; t.setAttribute('aria-selected', String(si)); t.tabIndex = si ? 0 : -1; });
    antes?.classList.remove('abierto', 'entra');
    panel.classList.add('abierto', 'entra');
    if (quieto.matches) return;
    // La sección crece o se achica suave
    cuerpo.style.height = '';
    const nueva = cuerpo.offsetHeight;
    cuerpo.style.height = `${h}px`;
    void cuerpo.offsetHeight;
    cuerpo.style.height = `${nueva}px`;
    clearTimeout(elegir.reloj);
    elegir.reloj = setTimeout(() => { cuerpo.style.height = ''; }, 480);
  }
  baja.querySelector('[role="tablist"]').addEventListener('click', (e) => { const t = e.target.closest('[data-para]'); if (t) elegir(t.dataset.para); });
  baja.querySelector('[role="tablist"]').addEventListener('keydown', (e) => {
    const paso = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
    if (!paso) return;
    e.preventDefault();
    const t = tabs[(tabs.indexOf(document.activeElement) + paso + tabs.length) % tabs.length];
    t.focus();
    elegir(t.dataset.para);
  });
  if (sistema !== baja.dataset.sistema) elegir(sistema);
  const mostrar = (k) => { elegir(k); seccion.scrollIntoView({ behavior: quieto.matches ? 'instant' : 'smooth' }); };

  // ---------- Copiar los comandos ----------
  baja.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-copiar]');
    if (!b) return;
    try { await navigator.clipboard.writeText(b.dataset.copiar); b.textContent = 'Copiado'; } catch { b.textContent = 'Cópialo a mano'; }
    setTimeout(() => { b.textContent = 'Copiar'; }, 1800);
  });

  // ---------- Instalar con el navegador (Mac, y como segunda opción en Android y Linux) ----------
  let pedido = null;
  addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); pedido = e; });
  const instalada = () => mensajes.forEach((m) => { m.hidden = false; });
  addEventListener('appinstalled', instalada);
  const SIN_PEDIDO = {
    android: 'En Chrome, toca el menú ⋮ y luego Instalar app',
    linux: 'En Chrome, toca el ícono de instalar de la barra de direcciones',
    mac: 'Toca el ícono de instalar de la barra de direcciones',
  };
  async function conNavegador(k, boton) {
    if (!pedido) { // el navegador no lo ofrece, o ya está instalada: se dice dónde está
      if (boton) boton.textContent = SIN_PEDIDO[k]; else mostrar(k);
      return;
    }
    const p = pedido;
    pedido = null;
    p.prompt();
    if ((await p.userChoice).outcome === 'accepted') instalada();
  }
  baja.querySelectorAll('[data-navegador]').forEach((b) => b.addEventListener('click', () => conNavegador(b.dataset.navegador, b)));

  // ---------- Los botones grandes ----------
  document.getElementById('ios-sheet-close').addEventListener('click', () => { iosSheet.hidden = true; });
  iosSheet.addEventListener('click', (e) => { if (e.target === iosSheet) iosSheet.hidden = true; });
  botones.forEach((b) => b.addEventListener('click', () => {
    if (sistema === 'ios') { iosSheet.hidden = false; return; }
    const archivo = document.querySelector(`#para-${sistema} [data-archivo]`);
    if (!archivo) return conNavegador(sistema);
    archivo.click();
    mostrar(sistema); // mientras baja, ve los pasos y qué hacer con la advertencia
  }));
})();
