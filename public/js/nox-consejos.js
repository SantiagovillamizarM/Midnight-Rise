// Lo que recomienda Nox en cada módulo. Dos clases:
//  - casos: salen de los datos de la persona ("Hoy toca Pierna", "Te quedan $ 40.000 en Restaurantes").
//  - comunes: consejos del tema que le sirven a cualquiera.
// Usa la copia de los datos que está en el dispositivo (sin-red.js), así que no pide nada al servidor y sirve sin internet.
// Cuándo y cómo lo dice está en nox-vivo.js. Lo prueba tests/Feature/ConsejosTest.php.
//
// Cada caso: { clave, peso, texto, cara, boton }. peso = qué tan urgente es (100 = lo más); los de 80 o más de
// cualquier módulo también salen en Inicio, menos los `inicial` (los de "todavía no has usado esto").
// boton: { texto, toca } toca ese botón de la pantalla, { texto, muestra } lleva hasta esa parte, { texto, ir } abre otra pantalla.
(() => {
  const NOMBRES = {
    inicio: 'Tu día', recordatorios: 'Recordatorios', calendario: 'Calendario', gym: 'Gym', entreno: 'Entreno', deporte: 'Deporte',
    alimentacion: 'Alimentación', dinero: 'Dinero', musica: 'Música', perfil: 'Tu perfil',
  };

  // ================= Los comunes =================
  const COMUNES = {
    inicio: [
      'Escoge las tres cosas que sí o sí van hoy. Lo demás es ganancia.',
      'Haz primero lo que más pereza te da. El resto del día se siente liviano.',
      'Mira tu día completo antes de empezar. Dos minutos aquí te ahorran varias carreras.',
      'Si algo toma menos de dos minutos, hazlo ya y no lo anotes.',
      'Deja un espacio libre entre una cosa y otra. Siempre sale algo de último momento.',
      'Antes de dormir, deja anotado lo primero de mañana. Vas a arrancar sin pensarlo.',
      'No llenes el día entero. Un plan que se cumple vale más que uno perfecto.',
      'Pega un hábito nuevo a uno que ya tienes: después del café, tus pendientes.',
      'Pon agua, comida, movimiento y sueño primero. Con eso, todo lo demás rinde más.',
      'Una vez a la semana revisa qué funcionó y qué no. Con diez minutos basta.',
    ],
    recordatorios: [
      'Escríbelo como una acción: “llamar al banco” funciona mejor que “banco”.',
      'Si un pendiente te da vueltas hace días, divídelo. Seguro el primer paso es pequeño.',
      'Ponle hora a lo que de verdad importa. Sin hora, casi siempre se corre para mañana.',
      'Deja lo importante para cuando tienes más energía y lo fácil para el resto.',
      'Junta lo parecido: todas las llamadas de una vez, todos los mandados en una salida.',
      'Usa grupos para separar casa, trabajo y estudio. Ver una lista corta anima más.',
      'Lo que haces todas las semanas, ponlo a repetir. Así no lo escribes nunca más.',
      'Si llevas un mes sin tocar un pendiente, bórralo. Si era importante, vuelve solo.',
      'Marca como importantes solo dos o tres. Si todo es importante, nada lo es.',
      'Anótalo apenas se te ocurra. La memoria es buena, pero se distrae.',
      'Las tareas grandes llevan pasos. Ábrela y agrégalos: tachar cada uno ayuda a seguir.',
      'Reserva un rato para lo pendiente en vez de responder todo apenas llega.',
    ],
    calendario: [
      'Pon también el tiempo de llegar, no solo la hora de la cita.',
      'Aparta en el calendario el tiempo para ti. Si no está, alguien más lo ocupa.',
      'Los cumpleaños, ponlos a repetir cada año. Quedas bien sin esforzarte.',
      'Mira la semana completa el domingo. Los choques se arreglan mejor con tiempo.',
      'Pide el aviso con tiempo de sobra: un día antes si hay que llevar algo.',
      'No pongas dos cosas pegadas. Quince minutos en medio salvan el día.',
      'Usa un color para cada tema. De un vistazo sabes cómo viene la semana.',
      'Escribe el lugar en el evento. Tu yo que va tarde te lo va a agradecer.',
      'Citas médicas, vacunas y vencimientos van aquí apenas te dan la fecha.',
      'Si una semana se ve muy llena, mueve algo hoy y no el mismo día.',
    ],
    gym: [
      'Calienta con dos o tres series livianas del primer ejercicio antes de cargar.',
      'Sube el peso cuando completes todas las repeticiones con buena técnica, no antes.',
      'Descansa de 2 a 3 minutos en los ejercicios pesados y cerca de 1 en los pequeños.',
      'Deja una o dos repeticiones guardadas en casi todas tus series. Rinde igual y te recuperas mejor.',
      'Baja el peso despacio, en dos o tres segundos. Esa parte también construye músculo.',
      'Trabaja cada músculo dos veces por semana. Suele rendir más que matarlo un solo día.',
      'Empieza por los ejercicios grandes: sentadilla, press, remo. Los pequeños van al final.',
      'Duerme de 7 a 9 horas. Tu músculo se construye ahí, no en la máquina.',
      'Si un dolor es punzante o está en la articulación, para. Eso no es esfuerzo.',
      'Anota cada serie. Superar lo de la semana pasada, aunque sea por una repetición, es progreso.',
      'Quédate con la misma rutina unas 6 a 8 semanas. Cambiarla a cada rato no deja ver el avance.',
      'No te saltes la espalda ni las piernas porque no se ven en el espejo.',
      'Cada seis u ocho semanas fuertes, baja la carga una semana. Vuelves con más fuerza.',
      'Si hoy tienes poco tiempo, haz solo los dos primeros ejercicios. Cuenta mucho más que faltar.',
    ],
    // Mientras entrena: cortos y sin botones
    entreno: [
      'Aprieta el abdomen antes de mover el peso.', 'Baja lento, sube con fuerza.', 'Suelta el aire al hacer el esfuerzo.',
      'Técnica primero. El peso no se va a ir.', 'Respeta el descanso. La próxima serie lo agradece.', 'Un trago de agua entre series.',
      'Si la última repetición salió fea, ese ya es tu límite de hoy.', 'Hombros atrás y abajo.', 'Anota la serie antes de que se te olvide.',
      'Recorrido completo. Media repetición es media ganancia.',
    ],
    deporte: [
      'Sube de a poco: cerca de un 10 % más por semana es una buena medida para no lesionarte.',
      'Calienta moviéndote: trote suave, rodillas arriba, círculos de cadera. Estirar quieto va al final.',
      'La mayoría de tus salidas deberían ser a un ritmo en el que puedas conversar.',
      'Toma agua antes de tener sed, sobre todo si hace calor.',
      'Cambia los zapatos de correr cada 500 a 800 km. Tus rodillas lo notan.',
      'Dos sesiones de fuerza por semana te hacen más resistente y menos frágil.',
      'Después de un partido duro, el día siguiente va suave: caminar o bici sin afán.',
      'Come algo con carbohidrato una o dos horas antes. Con el tanque vacío se rinde menos.',
      'Apunta cómo te sentiste en las notas. En un mes vas a ver patrones.',
      'La meta para la salud son unos 150 minutos de movimiento a la semana. Caminar rápido cuenta.',
      'Si vas a competir, no estrenes nada ese día: ni zapatos, ni comida, ni ritmo.',
      'Mejor tres sesiones cortas que una enorme el domingo.',
    ],
    alimentacion: [
      'Medio plato de verduras, un cuarto de proteína y un cuarto de carbohidrato. Con eso no fallas.',
      'Pon proteína en cada comida. Llena más y cuida el músculo.',
      'Come despacio. El cuerpo tarda unos 20 minutos en avisar que ya está lleno.',
      'Anota antes de comer, no después. Es más fácil decidir con el número a la vista.',
      'Fruta entera mejor que en jugo: misma dulzura, más fibra y te deja más lleno.',
      'Si te da hambre a deshoras, prueba primero con un vaso de agua y espera diez minutos.',
      'Deja lista la comida de mañana. El hambre con afán escoge mal.',
      'Las bebidas dulces suman sin llenar. Es de los cambios que más se notan.',
      'No hay alimentos prohibidos, hay porciones. Lo que te gusta también cabe.',
      'Fríjoles, lentejas y garbanzos: baratos, con proteína y con mucha fibra.',
      'Pesa o mide unos días lo que más comes. Después ya lo calculas a ojo.',
      'Mira la porción en la etiqueta: muchas veces el paquete trae dos o tres.',
      'Los fines de semana también cuentan. No para prohibirte, sino para no empezar de cero el lunes.',
      'Si comes por fuera, pide primero la proteína y la verdura, y después lo demás.',
    ],
    dinero: [
      'Aparta tu ahorro el día que te pagan. Lo que se deja para el final casi nunca queda.',
      'Antes de una compra que no planeaste, espera 24 horas. Si mañana todavía la quieres, va.',
      'Paga la tarjeta completa, no el mínimo. El mínimo es la forma más cara de comprar.',
      'Primero un colchón de un mes de gastos. Después piensas en lo demás.',
      'Revisa tus suscripciones una vez al mes. Lo que no usaste, cancélalo hoy.',
      'Ve al mercado con lista y sin hambre. Se nota en la cuenta.',
      'Cuando te suban el sueldo, sube tu ahorro ese mismo día.',
      'Si una compra va a cuotas, suma todas las cuotas antes de decir que sí.',
      'Ponle nombre a tu ahorro. Cuesta más gastarse “el viaje” que gastarse “los ahorros”.',
      'Anota el gasto en el momento. A la noche ya se te olvidó la mitad.',
      'Una oferta solo te ahorra plata si ibas a comprarlo de todas formas.',
      'Llama una vez al año a internet y celular y pide mejor precio. A veces basta con preguntar.',
      'Divide en doce los gastos de una vez al año, como el seguro o la matrícula, y guarda de a poco.',
      'Desconfía de lo que promete mucho, rápido y sin riesgo. Eso casi siempre termina mal.',
      'Si prestas plata, anótala. Cuidas la plata y también la amistad.',
      'Quita tu tarjeta guardada de las tiendas. Ese minuto de más te hace pensarlo dos veces.',
    ],
    musica: [
      'Para concentrarte, música sin letra. La letra compite con lo que estás leyendo.',
      'Arma una lista solo para entrenar y no la uses para nada más. Tu cabeza la asocia.',
      'Si usas audífonos, no pases del 60 % del volumen por mucho rato.',
      'Prueba 25 minutos de trabajo y 5 de descanso. Empezar cuesta menos si sabes que va a parar.',
      'En el descanso del enfoque, levántate. Mirar el celular no descansa.',
      'Pon la misma lista cada vez que estudies. Al tiempo, suena y ya estás en modo estudio.',
      'Para dormir, usa el temporizador: la música se apaga sola.',
      'Algo rápido y con fuerza te sirve para entrenar. Algo lento, para bajar revoluciones después.',
      'Antes de viajar, descarga tus canciones. Así suenan aunque no haya señal.',
      'Mientras te enfocas, deja el celular en otro cuarto. Verlo ya distrae.',
    ],
    perfil: [
      'No uses la misma contraseña en todo. Si una se filtra, caen todas.',
      'Una frase larga es mejor contraseña que una palabra rara y corta.',
      'Revisa de vez en cuando en qué dispositivos está abierta tu cuenta.',
      'Mantén tu peso y tu objetivo al día: de ahí salen tus metas de comida y de gym.',
      'Puedes descargar una copia de tus datos cuando quieras, en la pestaña Cuenta.',
      'Si un color no te convence, cámbialo. Este sitio es tuyo.',
    ],
  };

  // ================= Ayudas =================
  const dos = (n) => String(n).padStart(2, '0');
  const utc = (f) => new Date(`${f}T00:00:00Z`);
  const sumar = (f, n) => { const d = utc(f); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
  const entre = (a, b) => Math.round((utc(b) - utc(a)) / 864e5);
  const diaSemana = (f) => utc(f).getUTCDay() || 7; // 1 lunes … 7 domingo
  const diasDelMes = (f) => new Date(Date.UTC(+f.slice(0, 4), +f.slice(5, 7), 0)).getUTCDate();
  const suma = (l, f) => l.reduce((s, x) => s + (f(x) || 0), 0);
  const cuantos = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;
  const corto = (t, max = 38) => { const l = [...String(t).trim()]; return l.length > max ? `${l.slice(0, max - 1).join('').trim()}…` : l.join(''); };
  const cita = (t) => `«${corto(t)}»`;
  const hora12 = (v) => { const [h, m] = v.split(':').map(Number); return `${h % 12 || 12}:${dos(m)} ${h >= 12 ? 'p. m.' : 'a. m.'}`; };
  const laHora = (v) => `${+v.slice(0, 2) % 12 === 1 ? 'a la' : 'a las'} ${hora12(v)}`;
  const cuando = (n) => (n < 0 ? `hace ${cuantos(-n, 'día', 'días')}` : n === 0 ? 'hoy' : n === 1 ? 'mañana' : `en ${n} días`);

  // ================= Los casos de cada módulo =================
  const CASOS = {
    dinero(W, { hoy }) {
      const l = [];
      const D = W.leer('/api/dinero');
      const p = (n) => W.plata(n).replace(/ /g, '\u00a0');
      const anotar = { texto: 'Anotar un gasto', toca: '[data-nuevo="gasto"]' };
      if (!W.dinero.usa) l.push({ clave: 'empezar', peso: 90, inicial: true, texto: 'Empieza por lo más simple: anota el próximo gasto que hagas. Con una semana de datos ya te puedo decir en qué se te va.', boton: anotar });

      const saldo = suma(D.cuentas.filter((c) => !c.archivada), (c) => c.saldo);
      const fijo = D.fijos.find((f) => f.tipo === 'gasto' && !f.auto && entre(hoy, f.fecha) <= 3);
      if (fijo) {
        const n = entre(hoy, fijo.fecha);
        const ver = { texto: 'Ver mis pagos', muestra: '.dn-bloque:has(#dn-fijos)' };
        l.push(n < 0
          ? { clave: `fijo-${fijo.id}`, peso: 92, cara: 'enfadado', texto: `El pago de ${cita(fijo.nombre)} era ${cuando(n)}. Si ya lo hiciste, márcalo como pagado. Si no, sal de eso hoy.`, boton: ver }
          : { clave: `fijo-${fijo.id}`, peso: 95, texto: `${n === 0 ? 'Hoy' : n === 1 ? 'Mañana' : `En ${n} días`} toca pagar ${cita(fijo.nombre)}: ${p(fijo.monto)}. ${saldo < fijo.monto ? `En tus cuentas hay ${p(Math.max(0, saldo))}, así que no te alcanza todavía.` : 'Déjalo apartado y no lo cuentes como plata libre.'}`, boton: ver });
      }

      const dia = +hoy.slice(8);
      const quedan = diasDelMes(hoy) - dia + 1;
      const topes = D.categorias.filter((c) => c.tipo === 'gasto' && c.presupuesto > 0)
        .map((c) => ({ c, va: D.mes.por_categoria.find((x) => x.categoria === c.id)?.total ?? 0 })).map((x) => ({ ...x, r: x.va / x.c.presupuesto })).sort((a, b) => b.r - a.r);
      const t = topes[0];
      const verTopes = { texto: 'Ver en qué se va', muestra: '.dn-dona-caja' };
      if (t?.r > 1) l.push({ clave: `tope-${t.c.id}`, peso: 88, cara: 'enfadado', texto: `Te pasaste del tope de ${corto(t.c.nombre)} por ${p(t.va - t.c.presupuesto)}. Frena ahí y recupéralo bajando un poco en otra categoría.`, boton: verTopes });
      else if (t?.r >= 0.8) l.push({ clave: `tope-${t.c.id}`, peso: 86, texto: `En ${corto(t.c.nombre)} te quedan ${p(t.c.presupuesto - t.va)} para ${cuantos(quedan, 'día', 'días')}. ${quedan > 1 ? `Son ${p(Math.floor((t.c.presupuesto - t.va) / quedan))} por día.` : 'Ya casi cierras el mes.'}`, boton: verTopes });

      if (dia >= 8 && D.mes.ingresos > 0 && D.mes.proyeccion > D.mes.ingresos) l.push({ clave: 'ritmo', peso: 84, cara: 'sorprendido', texto: `A este ritmo cierras el mes gastando ${p(D.mes.proyeccion)}, y te entraron ${p(D.mes.ingresos)}. Todavía hay tiempo de bajarle.`, boton: verTopes });

      const debo = D.deudas.filter((d) => d.tipo === 'debo' && !d.cerrada && d.fecha && entre(hoy, d.fecha) <= 5).sort((a, b) => (a.fecha < b.fecha ? -1 : 1))[0];
      const verDeudas = { texto: 'Ver mis deudas', muestra: '.dn-deudas-caja' };
      if (debo) { const n = entre(hoy, debo.fecha); l.push({ clave: `deuda-${debo.id}`, peso: 87, texto: `Lo que le debes a ${corto(debo.persona)} ${n < 0 ? 'venció' : 'vence'} ${cuando(n)}: faltan ${p(debo.pendiente)}. Si no alcanzas, avísale antes y abona algo.`, boton: verDeudas }); }
      const meDeben = D.deudas.find((d) => d.tipo !== 'debo' && !d.cerrada && d.fecha && d.fecha < hoy);
      if (meDeben) l.push({ clave: `cobrar-${meDeben.id}`, peso: 60, cara: 'travieso', texto: `${corto(meDeben.persona)} quedó de pagarte ${p(meDeben.pendiente)} y ya pasó la fecha. Un mensaje amable no le hace daño a nadie.`, boton: verDeudas });

      const ultimo = W.dinero.movimientos.reduce((m, x) => (x.fecha <= hoy && x.fecha > m ? x.fecha : m), '');
      if (ultimo && entre(ultimo, hoy) >= 4) l.push({ clave: 'anotar', peso: 75, texto: `Llevas ${entre(ultimo, hoy)} días sin anotar nada. Revisa los movimientos del banco y ponte al día en un minuto.`, boton: anotar });
      const meta = D.metas.find((g) => !g.lista && g.por_mes && g.fecha >= hoy);
      if (meta && dia >= 10 && !(D.mes.ahorrado > 0)) l.push({ clave: `meta-${meta.id}`, peso: 70, texto: `Para llegar a tiempo a ${cita(meta.nombre)} te toca guardar ${p(meta.por_mes)} al mes. Este mes no has guardado nada todavía.`, boton: { texto: 'Ver mis metas', muestra: '.dn-bloque:has(#dn-metas)' } });

      // Las mismas que recomienda "Ahorra más" (dinero-ahorro.js solo está cargado en Dinero)
      const A = globalThis.MRAhorro;
      if (A && W.dinero.usa) {
        const C = A.resumen(D, D);
        A.recomendar(C, D.siguiendo).forEach((e, i) => {
          const dato = e.dato(C, p);
          l.push({ clave: `ahorro-${e.clave}`, peso: 58 - i, cara: 'feliz', texto: `${e.nombre}. ${dato && dato.length < 170 ? dato : e.corta}`, boton: { texto: 'Cómo se hace', toca: `.dn-reco [data-abrir-estrategia="${e.clave}"]` } });
        });
      }
      return l;
    },

    alimentacion(W, { h }) {
      const l = [];
      const C = W.leer('/api/alimentacion');
      if (!C.perfil.listo) return [{ clave: 'meta', peso: 90, inicial: true, texto: 'Dime tu edad, tu peso y qué buscas, y te calculo cuánto comer. Sin eso solo estoy adivinando.', boton: { texto: 'Calcular mi meta', toca: '#al-invita [data-abrir-meta], .al-meta-btn' } }];
      const { totales: T, agua, quemadas, comidas } = C.dia;
      const registros = Object.values(comidas).flat().length;
      const tope = C.meta.kcal + (C.ajustes.ejercicio ? quemadas.total : 0);
      const verComidas = { texto: 'Anotar', muestra: '#al-comidas' };
      if (!registros && h >= 10) l.push({ clave: 'nada', peso: 78, texto: h >= 19 ? 'Hoy no has anotado nada de comer. Si te acuerdas, ponlo por encima: un cálculo a ojo sirve más que un día en blanco.' : 'Hoy no has anotado nada de comer. Empieza por lo último que comiste, que todavía lo tienes fresco.', boton: verComidas });
      // Lo que ya debería llevar a esta hora, de 7 a. m. a 9 p. m.
      const deberia = C.meta.agua * Math.min(1, Math.max(0, (h - 7) / 14));
      if (h >= 10 && h < 22 && agua < deberia - 1.5) l.push({ clave: 'agua', peso: 76, texto: `Vas en ${agua} de ${C.meta.agua} vasos de agua. ${h >= 19 ? 'Toma uno o dos con calma, sin inundarte antes de dormir.' : 'Tómate uno ahora y deja otro servido a la mano.'}`, boton: { texto: 'Anotar agua', muestra: '.al-agua' } });
      const falta = Math.round(C.meta.proteina - T.proteina);
      if (registros && h >= 15 && falta >= 20) l.push({ clave: 'proteina', peso: 74, texto: `Te faltan ${falta} g de proteína hoy. ${falta >= 45 ? 'Reparte: una buena porción de pollo, carne o pescado en la cena, y un yogur griego o huevos aparte.' : 'Con una porción de pollo o pescado, o una lata de atún, quedas cerca.'}`, boton: verComidas });
      if (registros && h >= 19 && T.kcal < tope * 0.5) l.push({ clave: 'poco', peso: 79, texto: 'Vas muy por debajo de lo que tu cuerpo necesita hoy. No te saltes la cena: comer de menos también frena tus resultados.', boton: verComidas });
      if (T.kcal > tope * 1.1) l.push({ clave: 'pasado', peso: 60, cara: 'normal', texto: 'Hoy pasaste tu meta y no es grave. Mañana sigue normal, sin saltarte comidas para compensar. Lo que cuenta es la semana.' });
      if (quemadas.total > 150) l.push({ clave: 'entreno', peso: 58, cara: 'energizado', texto: 'Hoy te moviste. En la próxima comida pon proteína y algo de carbohidrato, como arroz, papa o fruta, para recuperarte.' });
      if (C.racha >= 3) l.push({ clave: 'racha', peso: 40, cara: 'feliz', texto: `Llevas ${C.racha} días seguidos anotando lo que comes. Guarda tus comidas de siempre y vas a tardar la mitad.` });
      return l;
    },

    gym(W, { hoy, h }) {
      const l = [];
      const { entrenos, rutinas, pesos } = W.gym;
      const hechos = new Set(entrenos.filter((w) => w.minutos != null).map((w) => w.fecha));
      const ver = { texto: 'Ver el entreno', muestra: '.g-hoy' };
      if (!entrenos.length && !rutinas.length) l.push({ clave: 'rutina', peso: 85, inicial: true, texto: 'Para empezar, tres días de cuerpo completo a la semana van muy bien. Crea tu rutina y dale un día fijo.', boton: { texto: 'Crear rutina', ir: '/app/gym/rutinas/nueva' } });
      const toca = rutinas.find((r) => r.dias.includes(diaSemana(hoy)));
      if (hechos.has(hoy)) l.push({ clave: 'hecho', peso: 72, cara: 'feliz', texto: 'Ya cumpliste hoy. Ahora come algo con proteína, toma agua y duerme bien, que ahí es donde creces.' });
      else if (toca) l.push({ clave: `toca-${toca.id}`, peso: 88, cara: 'energizado', texto: `Hoy toca ${cita(toca.nombre)}${toca.hora ? ` ${laHora(toca.hora)}` : ''}. ${h >= 20 ? 'Es tarde, pero una versión corta también cuenta: haz los dos ejercicios principales.' : 'Entra con dos series livianas antes de cargar.'}`, boton: ver });
      let seguidos = 0;
      for (let d = hechos.has(hoy) ? hoy : sumar(hoy, -1); hechos.has(d); d = sumar(d, -1)) seguidos++;
      if (seguidos >= 5) l.push({ clave: 'descanso', peso: 89, cara: 'pensativo', texto: `Llevas ${seguidos} días seguidos entrenando. Date uno de descanso o de caminata suave: el músculo se construye cuando paras.` });
      const ultimo = [...hechos].sort().at(-1);
      const sin = ultimo ? entre(ultimo, hoy) : 0;
      if (sin >= 5) l.push({ clave: 'volver', peso: 84, texto: `Hace ${sin} días que no entrenas. ${sin >= 14 ? 'Vuelve con la mitad de las series y menos peso. La fuerza regresa más rápido de lo que crees.' : 'Hoy haz algo corto: lo difícil es volver, no entrenar.'}`, boton: ver });
      const meta = W.perfil?.perfil?.cuerpo?.dias;
      if (meta && ultimo && sin < 5 && !hechos.has(hoy)) {
        const lunes = sumar(hoy, 1 - diaSemana(hoy));
        const faltan = meta - [...hechos].filter((f) => f >= lunes && f <= hoy).length;
        const quedan = 8 - diaSemana(hoy);
        if (faltan > 0 && faltan === quedan) l.push({ clave: 'semana', peso: 82, cara: 'enfadado', texto: `Te ${faltan === 1 ? 'falta 1 día' : `faltan ${faltan} días`} para tu meta de la semana y ${quedan === 1 ? 'solo queda hoy' : `quedan justo ${quedan}`}. Aquí ya no hay margen.`, boton: ver });
        else if (faltan <= 0) l.push({ clave: 'cumplida', peso: 50, cara: 'feliz', texto: 'Ya cumpliste tu meta de la semana. Si quieres más, que sea suave: movilidad o caminar.' });
      }
      const peso = pesos.at(-1)?.[0];
      if (!peso || entre(peso, hoy) >= 14) l.push({ clave: 'peso', peso: 56, texto: `${peso ? `Hace ${entre(peso, hoy)} días que no anotas tu peso.` : 'Aún no has anotado tu peso.'} Hazlo en la mañana, en ayunas, y mira la tendencia, no el número de un día.`, boton: { texto: 'Anotar mi peso', ir: '/app/gym/peso' } });
      return l;
    },

    deporte(W, { hoy }) {
      const l = [];
      const D = W.leer('/api/deporte');
      const registrar = { texto: 'Registrar', toca: '[data-registrar]' };
      if (!D.sesiones.length && !D.planeadas.length) return [{ clave: 'empezar', peso: 85, inicial: true, texto: 'Registra lo último que hiciste, así sea una caminata de 20 minutos. Desde ahí comparamos.', boton: registrar }];
      const nombre = (s) => s.title || (D.deportes.find((d) => d.clave === s.sport)?.nombre ?? 'Deporte');
      const plan = D.planeadas.find((s) => s.fecha >= hoy && entre(hoy, s.fecha) <= 1);
      if (plan) {
        const es = plan.fecha === hoy;
        l.push({ clave: `plan-${plan.id}`, peso: 86, cara: 'energizado', texto: `${es ? 'Hoy' : 'Mañana'} tienes ${cita(nombre(plan))}${plan.hora ? ` ${laHora(plan.hora)}` : ''}. ${es ? 'Come algo liviano una o dos horas antes y calienta diez minutos.' : 'Deja la maleta lista, toma agua y acuéstate temprano.'}` });
      }
      const seg = D.semanas.map((s) => s.segundos);
      const antes = seg.slice(-4, -1);
      const media = antes.reduce((a, b) => a + b, 0) / 3;
      if (antes.every((s) => s > 0) && media >= 3600 && seg.at(-1) > media * 1.5) l.push({ clave: 'subida', peso: 81, cara: 'sorprendido', texto: 'Esta semana llevas mucho más que las anteriores. Afloja un par de días: las lesiones llegan cuando se sube de golpe.' });
      const de = { sesiones: ['sesión', 'sesiones'], minutos: ['minuto', 'minutos'], km: ['km', 'km'], kcal: ['caloría', 'calorías'] };
      const metas = D.metas.map((g) => ({ ...g, falta: Math.round((g.meta - g.lleva) * 10) / 10 }));
      const m = metas.filter((g) => g.falta > 0).sort((a, b) => b.lleva / b.meta - a.lleva / a.meta)[0];
      const quedan = 8 - diaSemana(hoy);
      if (m && quedan <= 4) l.push({ clave: `meta-${m.id}`, peso: 77, texto: `Para tu meta de la semana te ${m.falta === 1 ? 'falta' : 'faltan'} ${String(m.falta).replace('.', ',')} ${de[m.metrica][m.falta === 1 ? 0 : 1]} y ${quedan === 1 ? 'solo queda hoy' : `quedan ${quedan} días`}. Repártelo y no lo dejes todo para el domingo.`, boton: { texto: 'Ver mis metas', muestra: '.dp-metas' } });
      else if (metas.length && !m) l.push({ clave: 'cumplidas', peso: 50, cara: 'feliz', texto: 'Cumpliste tus metas de la semana. Si te sobraron fuerzas, súbelas un poquito, no el doble.', boton: { texto: 'Ver mis metas', muestra: '.dp-metas' } });
      else if (!metas.length) l.push({ clave: 'sin-meta', peso: 52, texto: 'Ponte una meta por semana, aunque sea pequeña. Dos sesiones que cumples valen más que cinco que no.', boton: { texto: 'Poner una meta', toca: '[data-nueva-meta]' } });
      const ultima = D.sesiones[0];
      const sin = ultima ? entre(ultima.fecha, hoy) : 0;
      if (sin >= 8 && !plan) l.push({ clave: 'volver', peso: 74, texto: `Tu última sesión fue hace ${sin} días. Vuelve con algo fácil y corto, de esos que te dejan con ganas de más.`, boton: registrar });
      if (ultima?.fecha === hoy) l.push({ clave: 'hoy', peso: 66, cara: 'feliz', texto: 'Buena esa de hoy. Camina unos minutos para bajar pulsaciones, estira y repón agua.' });
      return l;
    },

    recordatorios(W, { hoy, h, hora }) {
      const l = [];
      const pend = W.tareas.tareas.filter((t) => !t.done);
      const escribir = { texto: 'Escribir uno', toca: '#task-input' };
      if (!pend.length && !W.tareas.hechos.length) return [{ clave: 'empezar', peso: 80, inicial: true, texto: 'Saca de la cabeza lo primero que estés tratando de no olvidar y escríbelo aquí. Yo te aviso.', boton: escribir }];
      const viejos = pend.filter((t) => t.fecha && t.fecha < hoy).sort((a, b) => (a.fecha < b.fecha ? -1 : 1));
      if (viejos.length) l.push({ clave: 'atrasados', peso: 90, cara: 'enfadado', texto: viejos.length === 1 ? `${cita(viejos[0].title)} se quedó atrás ${cuando(entre(hoy, viejos[0].fecha))}. Hazlo hoy, cámbiale la fecha o bórralo, pero decide.` : `Tienes ${viejos.length} pendientes atrasados. Empieza por ${cita(viejos[0].title)}, que es el más viejo. Los demás, muévelos o bórralos.`, boton: { texto: 'Verlos', muestra: '#task-list' } });
      const deHoy = pend.filter((t) => t.fecha === hoy);
      if (deHoy.length >= 7) l.push({ clave: 'muchos', peso: 76, texto: `Hay ${deHoy.length} cosas para hoy. Escoge las tres que importan y pasa el resto para mañana sin culpa.` });
      const sigue = deHoy.filter((t) => t.hora && t.hora > hora).sort((a, b) => (a.hora < b.hora ? -1 : 1))[0];
      if (sigue) l.push({ clave: `sigue-${sigue.id}`, peso: 70, texto: `Lo próximo es ${cita(sigue.title)} ${laHora(sigue.hora)}. Si hay que alistar algo, este es el momento.` });
      const importante = pend.find((t) => t.important && !t.fecha);
      if (importante) l.push({ clave: `importante-${importante.id}`, peso: 73, texto: `${cita(importante.title)} es importante y no tiene fecha. Ponle una, porque sin fecha siempre gana lo urgente.` });
      const sueltos = pend.filter((t) => !t.fecha).length;
      if (sueltos >= 5) l.push({ clave: 'sueltos', peso: 62, texto: `Tienes ${sueltos} pendientes sin fecha. Ponle día a dos y borra los que ya no van.` });
      const R = W.resumen();
      if (!deHoy.length && R.semana.at(-1).n > 0 && !viejos.length) l.push({ clave: 'limpio', peso: 60, cara: 'feliz', texto: h >= 18 ? 'Terminaste todo lo de hoy. Deja anotado lo primero de mañana y descansa.' : 'Terminaste todo lo de hoy. Adelanta algo de mañana o disfruta el rato, te lo ganaste.' });
      if (R.racha >= 3) l.push({ clave: 'racha', peso: 45, cara: 'feliz', texto: `Llevas ${R.racha} días seguidos completando algo. Para no perderla, basta con una cosa pequeña hoy.` });
      return l;
    },

    calendario(W, { hoy, hora }) {
      const l = [];
      const R = W.leer(`/api/calendario?desde=${hoy}&hasta=${sumar(hoy, 7)}`);
      const nuevo = { texto: 'Crear un evento', toca: '.cal-nuevo' };
      const conHora = R.eventos.filter((e) => e.hora && (e.fecha > hoy || e.hora >= hora)).sort((a, b) => (a.fecha + a.hora < b.fecha + b.hora ? -1 : 1));
      for (let i = 1; i < conHora.length; i++) {
        const [a, b] = [conHora[i - 1], conHora[i]];
        if (a.fecha !== b.fecha || a.id === b.id || !(a.hora_fin ? a.hora_fin > b.hora : a.hora === b.hora)) continue;
        l.push({ clave: `choque-${a.id}-${b.id}-${a.fecha}`, peso: 91, cara: 'sorprendido', texto: `${cita(a.title)} y ${cita(b.title)} se cruzan ${cuando(entre(hoy, a.fecha))}. Mueve uno ahora, que avisar con tiempo siempre cae mejor.` });
        break;
      }
      const manana = conHora.find((e) => e.fecha === sumar(hoy, 1));
      if (manana) l.push({ clave: `manana-${manana.id}-${manana.fecha}`, peso: 72, texto: `Mañana tienes ${cita(manana.title)} ${laHora(manana.hora)}. ${manana.aviso == null ? 'No tiene aviso: ábrelo y pídeme uno.' : 'Deja listo hoy lo que tengas que llevar.'}` });
      const pago = R.pagos.find((p) => p.tipo === 'gasto' && entre(hoy, p.fecha) <= 3);
      if (pago) l.push({ clave: `pago-${pago.id}-${pago.fecha}`, peso: 66, texto: `${cita(pago.title)} se paga ${cuando(entre(hoy, pago.fecha))}: ${pago.monto}. Que no te coja por sorpresa.` });
      const porDia = {};
      [...R.eventos, ...R.recordatorios.filter((t) => !t.done), ...R.deporte].forEach((x) => { porDia[x.fecha] = (porDia[x.fecha] ?? 0) + 1; });
      const lleno = Object.entries(porDia).filter(([f]) => f > hoy).sort((a, b) => b[1] - a[1])[0];
      if (lleno?.[1] >= 6) l.push({ clave: `lleno-${lleno[0]}`, peso: 74, texto: `El ${['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'][diaSemana(lleno[0]) - 1]} tienes ${lleno[1]} cosas. Pasa una para otro día y deja huecos para respirar.` });
      if (!R.eventos.length) l.push({ clave: 'vacio', peso: 58, inicial: true, texto: 'No hay eventos en los próximos días. Buen momento para apartar un rato para algo tuyo antes de que se llene.', boton: nuevo });
      return l;
    },

    musica(W, { h, guardadas }) {
      const l = [];
      const M = W.leer('/api/musica');
      const enlaces = M.enlaces.length + suma(M.listas, (x) => x.enlaces.length);
      if (!M.canciones.length && !enlaces) l.push({ clave: 'empezar', peso: 82, inicial: true, texto: 'Esto está muy callado. Sube tus canciones o pega un enlace de Spotify, que no ocupa espacio.', boton: { texto: 'Agregar de Spotify', toca: '.mu-cab [data-enlace-suelto]' } });
      if (M.uso.max && M.uso.bytes > M.uso.max * 0.85) l.push({ clave: 'espacio', peso: 78, cara: 'sorprendido', texto: `Ya usaste el ${Math.min(100, Math.floor((M.uso.bytes / M.uso.max) * 100))} % de tu espacio. Borra lo que no escuchas o agrega lo nuevo desde Spotify.`, boton: { texto: 'Agregar de Spotify', toca: '.mu-cab [data-enlace-suelto]' } });
      const faltan = M.canciones.length - (guardadas ?? M.canciones.length);
      if (faltan > 0) l.push({ clave: 'descargar', peso: 62, texto: `${faltan === 1 ? 'Tienes 1 canción' : `Tienes ${faltan} canciones`} sin descargar en este dispositivo. Bájalas con wifi y suenan aunque no haya señal.`, boton: { texto: 'Ver', muestra: '#mu-fuera' } });
      if (M.canciones.length >= 5 && !M.listas.length) l.push({ clave: 'listas', peso: 56, texto: 'Ya tienes suficientes canciones para armar listas. Empieza por una para entrenar y otra para concentrarte.', boton: { texto: 'Crear una lista', toca: '[data-nueva-lista]' } });
      const E = M.enfoque;
      const enfocar = { texto: 'Empezar enfoque', toca: '.mu-cab [data-abrir-enfoque]' };
      if (h >= 22 || h < 5) l.push({ clave: 'dormir', peso: 68, texto: 'Si vas a dormir con música, pon algo suave y usa el temporizador para que se apague sola.' });
      else if (E.hoy.sesiones >= 4) l.push({ clave: 'pausa', peso: 64, cara: 'pensativo', texto: `Llevas ${E.hoy.sesiones} bloques de enfoque hoy. Tómate un descanso largo, de esos en los que te levantas de la silla.` });
      else if (E.racha >= 2 && !E.hoy.sesiones) l.push({ clave: 'racha', peso: 65, texto: `Llevas ${E.racha} días seguidos enfocándote. Un bloque hoy y la racha sigue viva.`, boton: enfocar });
      else if (!E.hoy.sesiones) l.push({ clave: 'enfoque', peso: 54, texto: 'Si tienes algo pendiente que pide cabeza, pon un bloque de enfoque. Uno solo, y después decides si sigues.', boton: enfocar });
      return l;
    },

    perfil(W) {
      const P = W.perfil.perfil;
      const l = [];
      if (P.confirmarCorreo) l.push({ clave: 'correo', peso: 90, inicial: true, texto: 'Falta confirmar tu correo. Hazlo ya: es la única forma de recuperar tu cuenta si olvidas la contraseña.', boton: { texto: 'Confirmarlo', ir: '/app/confirmar' } });
      if (!P.cuerpo) l.push({ clave: 'cuerpo', peso: 60, texto: 'Completa tus datos de gym. Con tu altura, peso y objetivo te recomiendo cosas que sí van contigo.', boton: { texto: 'Completarlos', ir: '/app/gym/perfil' } });
      if (!P.usuario) l.push({ clave: 'usuario', peso: 55, texto: 'Todavía no tienes nombre de usuario. Escoge uno corto y fácil de recordar.' });
      if (!P.foto) l.push({ clave: 'foto', peso: 50, cara: 'travieso', texto: 'Ponle una foto a tu perfil. Yo ya puse mi cara, te toca a ti.' });
      if (!P.bio) l.push({ clave: 'bio', peso: 45, texto: 'Escribe en tu descripción lo que quieres lograr este año. Verlo seguido ayuda más de lo que parece.' });
      return l;
    },
  };

  /** El día, la hora y lo que no está en la copia (cuántas canciones hay descargadas). */
  function contexto(W, extra) {
    const { fecha, hora } = W.ahora();
    return { hoy: fecha, hora, h: +hora.slice(0, 2), ...extra };
  }
  // Un dato raro en un módulo no puede dejar a Nox sin hablar
  function casosDe(modulo, W, ctx) {
    try { return CASOS[modulo]?.(W, ctx) ?? []; } catch (e) { console.warn('Nox:', modulo, e); return []; }
  }
  const urgentes = (l) => l.sort((a, b) => b.peso - a.peso);

  /** Lo que tiene para decir según los datos, de lo más urgente a lo menos. `W` puede ser null (aún no hay copia). */
  function casos(modulo, W, extra = {}) {
    if (!W) return [];
    const ctx = contexto(W, extra);
    const poner = (m, l) => l.map((c) => ({ cara: 'pensativo', ...c, texto: c.texto.replaceAll('m..', 'm.'), clave: `${m}:${c.clave}`, modulo: m }));
    if (modulo !== 'inicio') return urgentes(poner(modulo, casosDe(modulo, W, ctx)));
    // En Inicio: lo más urgente de cada módulo, con un botón para ir allá
    const l = Object.keys(CASOS).flatMap((m) => {
      const [c] = urgentes(casosDe(m, W, ctx).filter((x) => x.peso >= 80 && !x.inicial));
      return c ? poner(m, [{ ...c, boton: { texto: `Ir a ${NOMBRES[m]}`, ir: `/app/${m}` } }]) : [];
    });
    return urgentes(l);
  }
  const comunes = (modulo) => (COMUNES[modulo] ?? []).map((texto, i) => ({ clave: `${modulo}:c${i}`, modulo, texto, cara: 'pensativo', comun: true }));

  window.NoxConsejos = { NOMBRES, casos, comunes };
})();
