// Nox, la mascota: se presenta antes del formulario del perfil del gym (escribiendo sus frases)
// y después comenta cada paso. Si ya lo vio en este dispositivo, va directo al formulario.
// Expresiones y efectos: nox-core.js (carga al final de la página, por eso se espera a DOMContentLoaded).
addEventListener('DOMContentLoaded', () => {
  const N = window.NoxCore;
  const intro = document.getElementById('nox-intro');
  const contenido = document.getElementById('pf-contenido');
  const form = document.getElementById('pf');
  const suave = !matchMedia('(prefers-reduced-motion: reduce)').matches;
  const VISTO = 'mr-nox-intro';

  // ---------- Escribir como si hablara ----------
  function escribir(caja, texto, nox) {
    let i = 0;
    let reloj = null;
    let avisar;
    const listo = new Promise((ok) => { avisar = ok; });
    const terminar = () => {
      clearInterval(reloj);
      caja.textContent = texto;
      nox?.classList.remove('hablando');
      avisar();
    };
    if (!suave) {
      terminar();
    } else {
      nox?.classList.add('hablando');
      caja.textContent = '';
      reloj = setInterval(() => {
        i += 1;
        caja.textContent = texto.slice(0, i);
        if (i >= texto.length) terminar();
      }, 24);
    }
    return { listo, terminar };
  }

  // Chispazo y expresión cuando dice algo nuevo
  function chispa(nox, expresion) {
    if (!nox || !N) return;
    N.expresion(nox, expresion || 'normal');
    N.zap(nox);
  }

  // ---------- Presentación ----------
  if (intro) {
    let visto = false;
    try { visto = localStorage.getItem(VISTO) === '1'; } catch {}
    if (visto) {
      intro.remove();
      contenido.classList.remove('pf-esperando');
    } else {
      const nombre = intro.dataset.nombre;
      // [frase, expresión, efecto]
      const FRASES = [
        [`Hey${nombre ? `, ${nombre}` : ''}. Soy Nox, tu compañero de entreno.`, 'travieso', 'descarga'],
        ['Antes de mover un solo kilo necesito conocerte: tu edad, tu cuerpo, tu experiencia y lo que quieres lograr.', 'curioso'],
        ['Con eso ajusto los consejos, las alertas y el peso que te sugiero. Nada de cargar 200 kilos a los 12 años.', 'enfadado', 'brusco'],
        ['Son 6 pasos cortos, menos de un minuto, y solo lo ves tú. ¿Listo?', 'energizado', 'estirar'],
      ];
      const texto = document.getElementById('nox-texto');
      const seguir = document.getElementById('nox-seguir');
      const saltar = document.getElementById('nox-saltar');
      const pasos = document.getElementById('nox-pasos');
      const nox = intro.querySelector('.nox');
      let n = -1;
      let actual = null;
      pasos.innerHTML = FRASES.map(() => '<i></i>').join('');

      const decir = () => {
        n += 1;
        [...pasos.children].forEach((p, k) => p.classList.toggle('on', k <= n));
        const ultima = n === FRASES.length - 1;
        seguir.innerHTML = `${ultima ? 'Empecemos' : 'Siguiente'} <svg aria-hidden="true"><use href="#i-flecha"/></svg>`;
        seguir.classList.toggle('final', ultima);
        saltar.hidden = ultima;
        const [frase, cara, efecto] = FRASES[n];
        if (efecto && N) N[efecto](nox);
        chispa(nox, cara);
        actual = escribir(texto, frase, nox);
        actual.listo.then(() => { actual = null; });
      };

      const empezar = () => {
        try { localStorage.setItem(VISTO, '1'); } catch {}
        actual?.terminar();
        N?.expresion(nox, 'energizado');
        nox.classList.add('poder');
        N?.onda(nox);
        setTimeout(() => { N?.fragmentos(nox, 20); intro.classList.add('saliendo'); }, suave ? 250 : 0);
        setTimeout(() => {
          intro.remove();
          contenido.classList.remove('pf-esperando');
          contenido.classList.add('pf-aparece');
          scrollTo({ top: 0 });
          form.querySelector('.pf-paso:not([hidden]) input')?.focus({ preventScroll: true });
        }, suave ? 650 : 0);
      };

      const avanzar = () => {
        if (actual) return actual.terminar(); // primero termina la frase
        if (n >= FRASES.length - 1) return empezar();
        decir();
      };

      seguir.addEventListener('click', avanzar);
      saltar.addEventListener('click', empezar);
      intro.querySelector('.nox-globo').addEventListener('click', (e) => { if (!e.target.closest('button')) avanzar(); });
      addEventListener('keydown', function tecla(e) {
        if (!document.body.contains(intro)) return removeEventListener('keydown', tecla);
        if (e.key === 'Enter' && !e.target.closest('button')) { e.preventDefault(); avanzar(); }
        if (e.key === 'Escape') empezar();
      });

      // Tocarlo: reacciona
      nox.style.cursor = 'pointer';
      nox.addEventListener('click', () => {
        if (!N) return;
        const r = Math.random();
        if (r < .33) { N.expresion(nox, 'feliz', 1400); N.descarga(nox); }
        else if (r < .66) { N.expresion(nox, 'glitch', 800); N.interferencia(); }
        else { N.expresion(nox, 'sorprendido', 1200); N.estirar(nox); }
      });
      // Mientras espera, mira para los lados
      const mirar = setInterval(() => {
        if (!document.body.contains(nox)) return clearInterval(mirar);
        if (!actual && N && Math.random() < .5) N.girar(nox, Math.random() < .5 ? 'i' : 'd', 1000);
      }, 3500);

      setTimeout(decir, suave ? 650 : 0);
      seguir.focus({ preventScroll: true });
    }
  }

  // ---------- Comentario en cada paso ----------
  const dice = document.getElementById('nox-dice');
  const mini = document.getElementById('nox-mini');
  if (!form || !dice) return;
  const POR_PASO = [
    ['Empecemos por lo básico. Tu edad me dice qué tan fuerte te puedo exigir sin riesgo.', 'curioso'],
    ['Altura y peso: con esto calculo cargas y te aviso si algo no cuadra.', 'pensativo'],
    ['Sé honesto con tu nivel. Aquí nadie te juzga, y yo menos.', 'travieso'],
    ['¿Qué quieres lograr? Todo vale, pero eso cambia cómo entrenas.', 'energizado'],
    ['Prefiero 3 días que cumplas a 6 que se quedan en el papel.', 'enfadado'],
    ['Último paso. Si algo te duele, dímelo y ajusto los consejos para cuidarte.', 'feliz'],
  ];
  let hablando = null;
  const comentar = (i) => {
    if (!POR_PASO[i]) return;
    hablando?.terminar();
    const chico = mini.querySelector('.nox');
    chispa(chico, POR_PASO[i][1]);
    hablando = escribir(dice, POR_PASO[i][0], chico);
  };
  form.addEventListener('pf-paso', (e) => comentar(e.detail));
  // El paso con el que arrancó (gym-perfil.js ya lo mostró antes de que cargara este archivo)
  comentar(+(form.querySelector('.pf-paso:not([hidden])')?.dataset.paso ?? 0));
});
