// Inicio del gym: empezar un entreno funciona sin internet.
// El entreno se arma aquí mismo con los datos de la rutina y se guarda en el celular
// (MRGym, gym-sync.js); el servidor se entera cuando haya señal.
(() => {
  const G = window.MRGym;
  if (!G) return;
  const datos = JSON.parse(document.getElementById('datos-gym').textContent);
  const activoServidor = datos.activo && !G.yaTerminado(datos.activo) ? datos.activo : null;
  G.reconciliar(datos.generado, activoServidor);

  // Entreno empezado en el celular que el servidor aún no conoce: se muestra "Continuar"
  const local = G.activo();
  if (local && local.uuid !== activoServidor) {
    document.getElementById('g-local-nombre').textContent = local.nombre;
    document.getElementById('g-local').hidden = false;
    document.querySelectorAll('form[data-empezar], .g-hoy:not(#g-local)').forEach((el) => { el.hidden = true; });
  }

  // "Entreno libre": antes recomienda organizarse con una rutina (se puede apagar)
  const aviso = document.getElementById('g-libre-aviso');
  const NO_RECOMENDAR = 'mr-gym-libre-sin-aviso';
  let libreConfirmado = false;
  aviso?.querySelector('[data-libre="igual"]').addEventListener('click', () => {
    if (aviso.querySelector('[data-libre="no-mostrar"]').checked) localStorage.setItem(NO_RECOMENDAR, '1');
    libreConfirmado = true;
    aviso.close();
    document.querySelector('form.g-libre').requestSubmit();
  });
  // Tocar fuera de la ventana la cierra
  aviso?.addEventListener('click', (ev) => { if (ev.target === aviso) aviso.close(); });

  // Empezar: con rutina (o libre) → se arma el entreno y se va a la pantalla en vivo
  document.addEventListener('submit', (ev) => {
    const form = ev.target.closest('form[data-empezar]');
    if (!form) return;
    ev.preventDefault();

    if (G.activo() || activoServidor) {
      MRNav.ir('/app/gym/en-vivo');
      return;
    }

    const libre = !form.elements.rutina;
    if (libre && aviso && !libreConfirmado && localStorage.getItem(NO_RECOMENDAR) !== '1') {
      aviso.showModal();
      return;
    }

    const rutina = datos.rutinas.find((r) => r.id === +(form.elements.rutina?.value || 0)) ?? null;
    const entreno = {
      uuid: G.uuid(),
      id: null,
      rutina: rutina?.id ?? null,
      nombre: rutina?.nombre ?? 'Entreno libre',
      inicio: new Date().toISOString(),
      fin: null,
      ejercicios: (rutina?.ejercicios ?? []).map((x, i) => ({
        id: x.id,
        nombre: x.nombre,
        musculo: x.musculo,
        posicion: i,
        superserie: i > 0 && !!x.superserie,
        descanso: x.descanso ?? null,
        series: Array.from({ length: x.series }, () => ({ uid: G.uuid(), peso: null, reps: null, objetivo: x.reps, hecha: false, hecha_en: null })),
      })),
    };
    // Se sube desde la pantalla en vivo (aquí se cortaría al cambiar de página)
    G.guardar(entreno, { sinSubir: true });
    MRNav.ir('/app/gym/en-vivo');
  });

  // Entrenos terminados sin señal que todavía no se suben
  const nota = document.getElementById('g-pendientes');
  let habia = 0;
  function pintar(d) {
    const n = d.terminadosSinSubir;
    nota.hidden = !n;
    if (n) {
      nota.textContent = d.sinSesion
        ? 'Tienes entrenos guardados en el celular. Entra de nuevo a tu cuenta para subirlos.'
        : `${n === 1 ? 'Tienes 1 entreno guardado' : `Tienes ${n} entrenos guardados`} en el celular. Se sube${n === 1 ? '' : 'n'} solo${n === 1 ? '' : 's'} cuando haya señal.`;
    }
    // Se acaba de subir: recarga para que aparezca en "Últimos entrenos"
    if (habia && !n && navigator.onLine) MRNav.ir(location.href, { reemplazar: true });
    habia = n;
  }
  addEventListener('mr-gym-estado', (ev) => pintar(ev.detail));
  pintar(G.estado());
})();
