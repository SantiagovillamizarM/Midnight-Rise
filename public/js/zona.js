// Zona horaria de la cuenta en el navegador (la misma cuenta la hace App\Support\Zona en el servidor).
// Si la persona eligió una zona en Ajustes, "hoy" y "ahora" salen de esa zona y no de la del dispositivo.
// Va en el <head> sin defer: los demás archivos ya la encuentran lista.
(() => {
  const existe = (z) => { try { new Intl.DateTimeFormat('en', { timeZone: z }); return true; } catch { return false; } };
  let zona = document.currentScript?.dataset.zona || null;
  if (zona && !existe(zona)) zona = null;
  let fmt = null;

  function formato() {
    fmt ||= new Intl.DateTimeFormat('en-US', { timeZone: zona, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric' });
    return fmt;
  }
  // [año, mes, día, hora, minuto, segundo] de un instante en la zona elegida
  function partes(ms) {
    const p = {};
    for (const x of formato().formatToParts(ms)) p[x.type] = +x.value;
    return [p.year, p.month, p.day, p.hour, p.minute, p.second];
  }

  window.MRZona = {
    /** La elegida, o null si es automática. */
    get zona() { return zona; },
    dispositivo: () => Intl.DateTimeFormat().resolvedOptions().timeZone,
    poner(z) { zona = z && existe(z) ? z : null; fmt = null; },
    /** Un instante como Date cuyos getHours(), getDate()… dan la hora de la zona elegida. Solo para mostrar o comparar. */
    local(instante) {
      const d = new Date(instante);
      if (!zona) return d;
      const [a, m, dia, h, mi, s] = partes(d.getTime());
      return new Date(a, m - 1, dia, h, mi, s, d.getMilliseconds());
    },
    ahora() { return this.local(Date.now()); },
    /** El instante real (Date) de una fecha y hora de reloj en la zona elegida. Mes de 1 a 12. */
    instante(a, m, d, h = 0, mi = 0) {
      if (!zona) return new Date(a, m - 1, d, h, mi);
      const reloj = Date.UTC(a, m - 1, d, h, mi);
      let ms = reloj;
      // Dos vueltas: la segunda corrige si justo ahí hay cambio de hora
      for (let i = 0; i < 2; i++) {
        const [a2, m2, d2, h2, mi2, s2] = partes(ms);
        ms += reloj - Date.UTC(a2, m2 - 1, d2, h2, mi2, s2);
      }
      return new Date(ms);
    },
  };
})();
