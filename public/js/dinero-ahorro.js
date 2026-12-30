// Dinero → "Ahorra más": estrategias de ahorro explicadas y calculadas con los números de la persona.
// Aquí están los textos y las cuentas; dinero.js pone los datos y abre los formularios (metas, topes, abonos).
// Todo se calcula en el dispositivo, así que también funciona sin internet.
(() => {
  const GRUPOS = { empezar: 'Lo básico', gastar: 'Gastar menos', deudas: 'Salir de deudas', retos: 'Retos', crecer: 'A futuro' };
  // Por ícono, porque cada quien les cambia el nombre a sus categorías
  const NECESARIOS = ['carrito', 'bus', 'casa', 'cruz', 'libro', 'rayo', 'gota'];
  const suma = (l, f = (x) => x) => l.reduce((s, x) => s + f(x), 0);
  const prom = (l) => (l.length ? suma(l) / l.length : 0);
  /** 183.420 → 180.000: una cifra fácil de recordar. */
  function redondo(n) {
    if (!(n > 0)) return 0;
    const p = 10 ** (Math.floor(Math.log10(n)) - 1);
    return Math.round(n / p) * p;
  }

  /** Lo que se necesita saber de la persona. `D` es lo de ahora y `B` el mes actual (se puede estar viendo otro). */
  function resumen(D, B) {
    const dia = +D.hoy.slice(8, 10);
    const antes = B.meses.filter((m) => m.mes < D.hoy.slice(0, 7));
    const conIng = antes.filter((m) => m.ingresos > 0).slice(-3);
    const conGas = antes.filter((m) => m.gastos > 0).slice(-3);
    const cat = (id) => D.categorias.find((c) => c.id === id);
    const gastos = B.mes.movimientos.filter((t) => t.tipo === 'gasto');
    const ing = conIng.length ? prom(conIng.map((m) => m.ingresos)) : B.mes.ingresos;
    const gas = conGas.length ? prom(conGas.map((m) => m.gastos)) : (dia >= 7 ? B.mes.proyeccion : B.mes.gastos) || 0;
    const porCat = B.mes.por_categoria.map((p) => ({ ...p, c: cat(p.categoria) }));
    const necesario = suma(porCat.filter((p) => NECESARIOS.includes(p.c?.icono)), (p) => p.total);
    const debo = D.deudas.filter((d) => d.tipo === 'debo' && !d.cerrada && d.pendiente > 0).sort((a, b) => a.pendiente - b.pendiente);
    const fijos = D.fijos.filter((f) => f.tipo === 'gasto');
    const metas = D.metas.filter((g) => !g.lista);
    const saldo = suma(D.cuentas.filter((c) => !c.archivada), (c) => c.saldo);
    const guardado = suma(D.metas, (g) => g.lleva);
    const chico = (ing || gas) * 0.005;
    const hormigas = gastos.filter((t) => t.monto <= chico);
    return {
      dia, ing, gas, gastos, porCat, necesario, gustos: B.mes.gastos - necesario, debo, fijos, metas, chico, hormigas,
      gastado: B.mes.gastos, sobra: ing - gas, tasa: ing > 0 ? (ing - gas) / ing : null, tengo: saldo + guardado,
      colchon: gas > 0 ? Math.max(0, saldo + guardado) / gas : null,
      emergencia: D.metas.find((g) => /emergencia|imprevisto|colch[oó]n/i.test(g.nombre)),
      subs: fijos.filter((f) => f.frecuencia !== 'anual' && cat(f.categoria)?.icono === 'play'),
      anuales: fijos.filter((f) => f.frecuencia === 'anual'),
      mensuales: fijos.filter((f) => f.frecuencia !== 'anual'),
      gusto: porCat.filter((p) => p.c && !NECESARIOS.includes(p.c.icono)).sort((a, b) => b.total - a.total)[0],
      fuera: porCat.find((p) => p.c?.icono === 'cubiertos'),
      quietos: B.mes.dias.slice(0, dia).filter((v) => !v).length,
      conTope: D.categorias.filter((c) => c.tipo === 'gasto' && c.presupuesto).length,
      pago: D.fijos.find((f) => f.tipo === 'ingreso')?.fecha,
      hay: ing > 0 || gas > 0,
    };
  }

  /** ¿Cuánto conviene apartar al mes? Parte de lo que sobra y nunca más del 20 % de lo que entra. */
  const apartar = (C) => redondo(C.ing * (C.tasa === null ? 0.1 : C.tasa >= 0.25 ? 0.2 : C.tasa >= 0.12 ? 0.1 : 0.05));

  // Cada una: puntos(C) = qué tanto le conviene (0 = no aplica), dato(C) = su caso con números,
  // mes(C) = cuánto podría ahorrar al mes, accion(C) = el botón. `p` es el formato de plata.
  const LISTA = [
    {
      clave: 'primero', grupo: 'empezar', icono: 'alcancia', color: '#7fe0a8', nombre: 'Págate primero',
      corta: 'Aparta tu ahorro el día que te pagan, no lo que sobre al final.',
      porque: 'Cuando se ahorra “lo que quede”, casi nunca queda. Si sale de primero, te acostumbras a vivir con el resto.',
      pasos: ['Elige un porcentaje que no te ahogue: 5 % ya es un buen comienzo.', 'El día que te paguen, pásalo a una meta o a otra cuenta antes de gastar.', 'Si tu banco lo permite, prográmalo para que pase solo.', 'Cada tres meses, sube un punto.'],
      puntos: (C) => (C.ing ? 70 + (C.metas.length ? 0 : 12) + (C.tasa !== null && C.tasa < 0.1 ? 8 : 0) : 60),
      mes: apartar,
      dato: (C, p) => (C.ing ? `Te entran unos ${p(redondo(C.ing))} al mes. Apartar ${p(apartar(C))} apenas llegue tu pago son ${p(apartar(C) * 12)} en un año.` : null),
      accion: (C) => ({ t: 'recordar', texto: 'Recordármelo cada mes', titulo: 'Apartar mi ahorro antes de gastar', repeat: 'mensual', fecha: C.pago }),
    },
    {
      clave: '503020', grupo: 'empezar', icono: 'grafica', color: '#9aa6ff', nombre: 'Regla 50/30/20',
      corta: 'La mitad para lo necesario, 30 % para gustos y 20 % para ahorrar o pagar deudas.',
      porque: 'Es una guía sencilla: con tres montones ves de una si algo está pesando demasiado, sin controlar cada peso.',
      pasos: ['Suma lo necesario: casa, mercado, transporte, salud y estudio.', 'Compara con la mitad de lo que te entra.', 'Si lo necesario pasa del 50 %, baja primero los gustos, no el ahorro.', 'Si 20 % es mucho ahora, empieza con 70/20/10.'],
      puntos: (C) => (C.ing && C.dia >= 8 ? (C.gustos > C.ing * 0.3 ? 84 : 46) : 52),
      dato: (C, p) => (C.ing ? `Con lo que te entra serían unos ${p(redondo(C.ing) * 0.5)} para lo necesario, ${p(redondo(C.ing) * 0.3)} para gustos y ${p(redondo(C.ing) * 0.2)} para ahorrar.${C.gastado ? ` Este mes llevas ${p(C.necesario)} en lo necesario y ${p(C.gustos)} en lo demás.` : ''}` : null),
      barras: (C) => (C.ing && C.gastado ? [['Necesario', C.necesario / C.ing, 0.5], ['Gustos y lo demás', C.gustos / C.ing, 0.3], ['Te queda', Math.max(0, 1 - C.gastado / C.ing), 0.2]] : null),
      accion: () => ({ t: 'topes', texto: 'Poner topes por categoría' }),
    },
    {
      clave: 'emergencia', grupo: 'empezar', icono: 'escudo', color: '#6fd6ff', nombre: 'Fondo de emergencia',
      corta: 'Un colchón para que un imprevisto no termine en una deuda.',
      porque: 'Un daño, una urgencia médica o quedarse sin trabajo se paga con lo guardado y no con un préstamo.',
      pasos: ['Primera meta: un mes de tus gastos.', 'Después, llévalo de 3 a 6 meses. Más cerca de 6 si tus ingresos cambian o alguien depende de ti.', 'Guárdalo aparte, donde lo puedas sacar rápido.', 'Úsalo solo para emergencias y vuelve a llenarlo.'],
      puntos: (C) => (C.emergencia?.lista ? 0 : C.emergencia ? 58 : C.colchon !== null && C.colchon < 3 ? 90 : 66),
      dato: (C, p) => (C.gas ? `Gastas unos ${p(redondo(C.gas))} al mes. ${C.emergencia ? `En «${C.emergencia.nombre}» llevas ${p(C.emergencia.lleva)}.` : `Tu primera meta serían ${p(redondo(C.gas))}, y completo entre ${p(redondo(C.gas) * 3)} y ${p(redondo(C.gas) * 6)}.`}` : null),
      accion: (C) => (C.emergencia ? { t: 'aportar', texto: 'Aportar al fondo', meta: C.emergencia } : { t: 'meta', texto: 'Crear mi fondo', nombre: 'Fondo de emergencia', monto: redondo(C.gas) || null }),
    },
    {
      clave: 'sobres', grupo: 'empezar', icono: 'correo', color: '#ffd76b', nombre: 'Método de los sobres',
      corta: 'Cada categoría tiene su plata del mes. Cuando se acaba, se acaba.',
      porque: 'Un límite claro por categoría frena más que decir “voy a gastar menos” en general.',
      pasos: ['Escoge las 3 categorías donde más se te va la mano.', 'Ponle a cada una un tope mensual realista, no perfecto.', 'La app te avisa al llegar al 80 %.', 'Si te falta en una, pásalo de otra: el total no cambia.'],
      puntos: (C) => (C.conTope >= 3 ? 0 : C.gastado ? 64 : 40),
      dato: (C) => (C.conTope ? `Ya tienes tope en ${C.conTope} ${C.conTope === 1 ? 'categoría' : 'categorías'}. Con 3 cubres casi todo lo que se te va.` : 'Todavía no le has puesto tope a ninguna categoría.'),
      accion: () => ({ t: 'topes', texto: 'Armar mis sobres' }),
    },
    {
      clave: 'nombre', grupo: 'empezar', icono: 'estrella', color: '#c3a6ff', nombre: 'Ahorro con nombre y fecha',
      corta: 'No ahorres “por ahorrar”: ponle nombre, valor y fecha.',
      porque: 'Es más fácil decirle que no a una compra cuando sabes a qué le estás diciendo que sí.',
      pasos: ['Escribe qué quieres y cuánto cuesta de verdad.', 'Ponle fecha: la app te dice cuánto guardar cada mes.', 'Ten pocas metas a la vez, dos o tres.', 'Celebra cuando llegues a la mitad.'],
      puntos: (C) => (C.metas.length ? 0 : 62),
      dato: (C, p) => (C.metas.length ? `Tienes ${C.metas.length} ${C.metas.length === 1 ? 'meta' : 'metas'} en marcha y te faltan ${p(suma(C.metas, (g) => g.falta))} en total.` : 'Aún no tienes ninguna meta de ahorro.'),
      accion: () => ({ t: 'meta', texto: 'Crear una meta' }),
    },

    {
      clave: 'hormiga', grupo: 'gastar', icono: 'lista', color: '#ffb86b', nombre: 'Caza los gastos hormiga',
      corta: 'Compras chiquitas que no se sienten, pero suman a fin de mes.',
      porque: 'Como cada una es pequeña no la piensas. Al verlas juntas, decides cuáles valen la pena.',
      pasos: ['Anota todo durante dos semanas, hasta el café.', 'Deja las que de verdad disfrutas.', 'Cambia las que son costumbre: agua o merienda desde la casa.', 'Pasa a una meta lo que dejes de gastar, o se irá en otra cosa.'],
      puntos: (C) => { const s = suma(C.hormigas, (t) => t.monto); return C.hormigas.length >= 6 ? Math.min(88, 60 + (s / (C.ing || C.gas)) * 500) : 28; },
      mes: (C) => (C.hormigas.length >= 6 ? redondo((suma(C.hormigas, (t) => t.monto) / C.dia) * 30 * 0.5) : 0),
      dato: (C, p) => (C.hormigas.length ? `Este mes ${C.hormigas.length === 1 ? 'va 1 gasto' : `van ${C.hormigas.length} gastos`} de ${p(redondo(C.chico))} o menos: ${p(suma(C.hormigas, (t) => t.monto))} en total.` : C.gastos.length ? 'Este mes no veo casi gastos chiquitos. ¿Los estás anotando todos?' : null),
      accion: () => ({ t: 'nuevo', texto: 'Anotar un gasto' }),
    },
    {
      clave: 'suscripciones', grupo: 'gastar', icono: 'play', color: '#5cc8ff', nombre: 'Limpia tus suscripciones',
      corta: 'Cancela las que no usaste este mes. Volver toma dos minutos.',
      porque: 'Se cobran solas, así que nadie decide si siguen valiendo la pena.',
      pasos: ['Mira el extracto y busca cobros que se repiten.', 'Cancela hoy lo que no usaste en 30 días.', 'Rota: una plataforma de series a la vez.', 'Revisa si hay plan familiar o de estudiante.'],
      puntos: (C) => (C.subs.length >= 2 ? 78 : C.subs.length ? 44 : 30),
      mes: (C) => (C.subs.length ? redondo(Math.min(...C.subs.map((f) => f.monto))) : 0),
      dato: (C, p) => (C.subs.length ? `Tienes ${C.subs.length} ${C.subs.length === 1 ? 'suscripción' : 'suscripciones'} por ${p(suma(C.subs, (f) => f.monto))} al mes: ${p(suma(C.subs, (f) => f.monto) * 12)} al año.` : 'No tienes suscripciones en tus pagos fijos. Agrégalas y te digo cuánto suman al año.'),
      accion: (C) => ({ t: 'fijos', texto: C.subs.length ? 'Revisar mis pagos fijos' : 'Agregar una', nuevo: !C.subs.length }),
    },
    {
      clave: 'espera', grupo: 'gastar', icono: 'crono', color: '#ff8fb1', nombre: 'Espera 24 horas',
      corta: 'Antes de comprar algo que no planeaste, déjalo para mañana.',
      porque: 'Las ganas de comprar bajan rápido. Si mañana todavía lo quieres, lo compras tranquilo.',
      pasos: ['¿No estaba planeado? Espera un día.', '¿Es caro? Espera un mes.', 'Quita tu tarjeta guardada de las tiendas y las notificaciones de ofertas.', 'Haz una lista de deseos con la fecha y revísala después.'],
      puntos: (C) => (C.gustos > C.ing * 0.25 && C.ing ? 68 : 45),
      dato: () => 'Cuando te antojes de algo, toca el botón y mañana te pregunto si todavía lo quieres.',
      accion: () => ({ t: 'recordar', texto: 'Pregúntame mañana', titulo: '¿Todavía quiero comprarlo?', manana: true }),
    },
    {
      clave: 'horas', grupo: 'gastar', icono: 'reloj', color: '#f5c46b', nombre: 'Precio en horas de tu vida',
      corta: 'Antes de pagar, piensa cuántas horas trabajaste para eso.',
      porque: '“Son dos días de trabajo” se siente distinto a un número en una etiqueta.',
      pasos: ['Divide lo que ganas al mes entre las horas que trabajas.', 'Divide el precio entre tu hora.', 'Pregúntate si lo cambiarías por ese tiempo.'],
      puntos: (C) => (C.ing ? 42 : 20),
      dato: (C, p) => (C.ing ? `Si trabajas unas 180 horas al mes, tu hora vale cerca de ${p(redondo(C.ing / 180))}. Algo de ${p(redondo(C.ing * 0.1))} te cuesta unas 18 horas.` : null),
      accion: () => ({ t: 'meta', texto: 'Mejor lo ahorro' }),
    },
    {
      clave: 'cocina', grupo: 'gastar', icono: 'cubiertos', color: '#ff9b8a', nombre: 'Menú y lista de mercado',
      corta: 'Planea la semana, compra con lista y cocina para dos días.',
      porque: 'Con la comida pasa todos los días: un cambio pequeño se repite muchas veces al mes.',
      pasos: ['Decide el domingo qué vas a comer en la semana.', 'Mira qué ya tienes y compra solo lo de la lista.', 'No vayas al mercado con hambre.', 'Cocina de más y lleva el almuerzo dos o tres días.'],
      puntos: (C) => (C.fuera && C.ing && C.fuera.total > C.ing * 0.08 ? 76 : C.fuera ? 50 : 32),
      mes: (C) => (C.fuera && C.dia >= 5 ? redondo(((C.fuera.total / C.dia) * 30) / 4) : 0),
      dato: (C, p) => (C.fuera ? `En ${C.fuera.c.nombre} llevas ${p(C.fuera.total)} este mes. Bajarlo una cuarta parte es dejar de pedir más o menos una de cada cuatro veces.` : null),
      accion: () => ({ t: 'recordar', texto: 'Recordármelo los domingos', titulo: 'Planear el menú y la lista de mercado', repeat: 'semanal', domingo: true }),
    },
    {
      clave: 'recorte', grupo: 'gastar', icono: 'ajustes', color: '#f5a3ff', nombre: 'Baja 10 % una sola categoría',
      corta: 'No recortes todo a la vez: escoge la que más pesa y bájala un poco.',
      porque: 'Quitarse todo dura una semana. Un ajuste pequeño en un solo lugar se mantiene.',
      pasos: ['Mira cuál gusto pesa más este mes.', 'Ponle un tope 10 % más bajo.', 'Cuando lo cumplas dos meses, sigue con otra.'],
      puntos: (C) => (C.gusto && C.dia >= 8 && !C.gusto.c.presupuesto ? 72 : C.gusto ? 38 : 0),
      mes: (C) => (C.gusto ? redondo((C.gusto.total / C.dia) * 30 * 0.1) : 0),
      dato: (C, p) => (C.gusto ? `Lo que más pesa fuera de lo necesario es ${C.gusto.c.nombre}: ${p(C.gusto.total)} este mes.` : null),
      accion: (C) => (C.gusto ? { t: 'tope', texto: `Poner tope a ${C.gusto.c.nombre}`, cat: C.gusto.c, monto: redondo((C.gusto.total / C.dia) * 30 * 0.9) } : { t: 'topes', texto: 'Ver mis categorías' }),
    },
    {
      clave: 'renegociar', grupo: 'gastar', icono: 'celular', color: '#6fd6ff', nombre: 'Pide mejor precio en tus pagos fijos',
      corta: 'Una llamada al año a internet, celular y seguros puede bajar la cuenta.',
      porque: 'Lo haces una vez y ahorras todos los meses sin volver a pensar en eso.',
      pasos: ['Busca cuánto cobra la competencia por lo mismo.', 'Llama y pregunta qué descuento hay por quedarte.', 'Quita lo que no usas: canales, datos o coberturas repetidas.', 'Anota cuándo se acaba la promoción.'],
      puntos: (C) => (C.mensuales.length >= 3 ? 66 : C.mensuales.length ? 48 : 26),
      dato: (C, p) => (C.mensuales.length ? `Tus pagos fijos suman ${p(suma(C.mensuales, (f) => f.monto))} al mes. Cada 10 % que bajes son ${p(redondo(suma(C.mensuales, (f) => f.monto) * 1.2))} al año.` : null),
      accion: () => ({ t: 'recordar', texto: 'Recordármelo cada año', titulo: 'Pedir mejor precio en internet, celular y seguros', repeat: 'anual' }),
    },

    {
      clave: 'nieve', grupo: 'deudas', icono: 'mano', color: '#f5c46b', nombre: 'Bola de nieve',
      corta: 'Paga primero la deuda más pequeña y usa esa cuota para la siguiente.',
      porque: 'Ver una deuda en cero motiva a seguir. Es la mejor si has empezado a pagar y te has rendido.',
      pasos: ['Paga el mínimo en todas, sin falta.', 'Todo lo extra va a la más pequeña.', 'Al terminarla, pasa toda esa cuota a la siguiente.', 'No tomes deudas nuevas mientras tanto.'],
      puntos: (C) => (C.debo.length >= 2 ? 92 : C.debo.length ? 74 : 0),
      dato: (C, p) => (C.debo.length ? `Debes ${p(suma(C.debo, (d) => d.pendiente))}. Empieza por ${C.debo[0].persona}, que es ${C.debo.length > 1 ? 'la más pequeña' : 'la única'}: faltan ${p(C.debo[0].pendiente)}.` : 'No tienes deudas anotadas. ¡Bien!'),
      accion: (C) => (C.debo.length ? { t: 'abonar', texto: `Abonar a ${C.debo[0].persona}`, deuda: C.debo[0] } : { t: 'deuda', texto: 'Anotar una deuda' }),
    },
    {
      clave: 'avalancha', grupo: 'deudas', icono: 'grafica', color: '#ff9b8a', nombre: 'Avalancha',
      corta: 'Paga primero la deuda que cobra más intereses.',
      porque: 'Es la forma en que menos intereses terminas pagando. Casi siempre la tarjeta de crédito va de primera.',
      pasos: ['Escribe la tasa de interés de cada deuda.', 'Paga el mínimo en todas.', 'Todo lo extra va a la de tasa más alta.', 'Si otro banco te ofrece menos tasa, compara antes de pasarla.'],
      puntos: (C) => (C.debo.length >= 2 ? 70 : 0),
      dato: (C, p) => (C.debo.length ? `Tienes ${C.debo.length} ${C.debo.length === 1 ? 'deuda' : 'deudas'} por ${p(suma(C.debo, (d) => d.pendiente))}. Mira en tus extractos cuál cobra más.` : 'No tienes deudas anotadas. Si aparece una, esta es la forma más barata de salir.'),
      accion: (C) => (C.debo.length ? { t: 'verDeudas', texto: 'Ver mis deudas' } : { t: 'deuda', texto: 'Anotar una deuda' }),
    },

    {
      clave: '52semanas', grupo: 'retos', icono: 'calendario', color: '#7fe0a8', nombre: 'Reto de las 52 semanas',
      corta: 'Cada semana guardas un poquito más que la anterior.',
      porque: 'Empieza tan fácil que no da pereza, y en un año juntas una cifra seria.',
      pasos: ['Semana 1: guardas una vez tu cuota. Semana 2: dos veces. Y así.', 'Si diciembre te queda pesado, hazlo al revés: de la más grande a la más chica.', 'Escoge un día fijo de la semana.', 'Si fallas una semana, sigue con la que toca.'],
      reto: (C) => { const c = redondo((C.ing * 12 * 0.04) / 1378); return c > 0 ? { cuota: c, total: c * 1378 } : null; },
      puntos: (C) => (C.ing && C.tasa > 0.05 ? 54 : 36),
      dato(C, p) { const r = this.reto(C); return r ? `Con una cuota de ${p(r.cuota)}: la primera semana guardas ${p(r.cuota)}, la última ${p(r.cuota * 52)}, y terminas con ${p(r.total)}.` : null; },
      accion(C) { const r = this.reto(C); return { t: 'meta', texto: 'Empezar el reto', nombre: 'Reto 52 semanas', monto: r?.total, dias: 364 }; },
    },
    {
      clave: 'cero', grupo: 'retos', icono: 'pausa', color: '#9aa6ff', nombre: 'Días sin gastar',
      corta: 'Escoge dos días a la semana en los que no compras nada.',
      porque: 'Corta la costumbre de gastar todos los días y te obliga a usar lo que ya tienes.',
      pasos: ['Los pagos fijos no cuentan.', 'Deja listo el almuerzo y el transporte la noche anterior.', 'Empieza con dos días y sube a tres.', 'Trata de no compensar gastando más al día siguiente.'],
      puntos: (C) => (C.gastos.length && C.dia >= 10 && C.quietos < C.dia / 4 ? 65 : 34),
      dato: (C) => (C.gastos.length ? `Este mes llevas ${C.quietos} ${C.quietos === 1 ? 'día' : 'días'} sin gastar de ${C.dia}. Dos por semana serían unos ${Math.round((C.dia / 7) * 2)}.` : null),
      accion: () => ({ t: 'recordar', texto: 'Recordármelo cada semana', titulo: 'Hoy es día sin gastar', repeat: 'semanal', manana: true }),
    },
    {
      clave: 'redondeo', grupo: 'retos', icono: 'moneda', color: '#ffd76b', nombre: 'Redondea y guarda',
      corta: 'Redondea cada compra hacia arriba y guarda la diferencia.',
      porque: 'Ahorras de a poquitos que no se notan, sin cambiar lo que compras.',
      pasos: ['Compraste algo de 12.300: piensa que costó 13.000.', 'Guarda los 700 de diferencia.', 'Hazlo una vez por semana con la suma, no compra por compra.'],
      unidad(C) { const m = [...C.gastos].map((t) => t.monto).sort((a, b) => a - b)[Math.floor(C.gastos.length / 2)]; return m ? 10 ** Math.floor(Math.log10(m)) : 0; },
      suma(C) { const u = this.unidad(C); return u ? suma(C.gastos, (t) => Math.ceil(t.monto / u - 1e-9) * u - t.monto) : 0; },
      puntos: (C) => (C.gastos.length >= 10 ? 50 : 30),
      mes(C) { return C.dia >= 5 ? redondo((this.suma(C) / C.dia) * 30) : 0; },
      dato(C, p) { const s = this.suma(C); return s > 0 ? `Redondeando de a ${p(this.unidad(C))}, este mes ya habrías guardado ${p(s)}.` : null; },
      accion(C) { const s = Math.round(this.suma(C)); return C.metas.length ? { t: 'aportar', texto: 'Guardarlo en una meta', meta: C.metas[0], monto: s || null } : { t: 'meta', texto: 'Crear la alcancía', nombre: 'Redondeo' }; },
    },
    {
      clave: 'kakebo', grupo: 'retos', icono: 'libro', color: '#ff8fb1', nombre: 'Kakebo: cuatro preguntas',
      corta: 'Un método japonés: cada semana miras tus gastos y te haces cuatro preguntas.',
      porque: 'No se trata de prohibirte cosas, sino de darte cuenta. Casi siempre con mirar ya se gasta menos.',
      pasos: ['¿Cuánto tengo?', '¿Cuánto quiero ahorrar?', '¿Cuánto estoy gastando?', '¿Cómo puedo mejorar la otra semana?'],
      puntos: () => 40,
      dato: (C, p) => (C.hay ? `Hoy tienes ${p(C.tengo)} entre cuentas y metas, y este mes van ${p(C.gastado)} en gastos.` : null),
      accion: () => ({ t: 'recordar', texto: 'Recordármelo los domingos', titulo: 'Revisar mi semana de gastos', notas: '¿Cuánto tengo? ¿Cuánto quiero ahorrar? ¿Cuánto estoy gastando? ¿Cómo puedo mejorar?', repeat: 'semanal', domingo: true }),
    },

    {
      clave: 'aumento', grupo: 'crecer', icono: 'arriba', color: '#7fe0a8', nombre: 'Guarda la mitad de cada aumento',
      corta: 'Cuando ganes más, la mitad va al ahorro y la otra mitad la disfrutas.',
      porque: 'No sientes que te quitaste nada, porque esa plata antes no la tenías.',
      pasos: ['Decídelo hoy, antes de que llegue el aumento.', 'Úsalo también con primas, ventas y regalos.', 'El primer mes con más sueldo, sube tu ahorro ese mismo día.'],
      puntos: (C) => (C.tasa !== null && C.tasa >= 0.1 ? 48 : 34),
      dato: (C, p) => (C.ing ? `Si te suben un 8 %, serían unos ${p(redondo(C.ing * 0.08))} más al mes: ${p(redondo(C.ing * 0.08) / 2)} para ahorrar y ${p(redondo(C.ing * 0.08) / 2)} para ti.` : null),
      accion: () => ({ t: 'meta', texto: 'Crear una meta' }),
    },
    {
      clave: 'anuales', grupo: 'crecer', icono: 'repetir', color: '#c3a6ff', nombre: 'Prepárate para los gastos del año',
      corta: 'Seguros, matrículas, impuestos y diciembre no son sorpresa: guarda de a poco.',
      porque: 'Divididos en doce no duelen. Juntos, terminan en la tarjeta de crédito.',
      pasos: ['Haz la lista de lo que pagas una vez al año.', 'Suma todo y divídelo en 12.', 'Guarda esa parte cada mes en una meta aparte.', 'Cuando llegue el cobro, la plata ya está.'],
      puntos: (C) => (C.anuales.length ? 73 : 37),
      dato: (C, p) => { const s = suma(C.anuales, (f) => f.monto); return s ? `Tus pagos de cada año suman ${p(s)}: guardar ${p(Math.ceil(s / 12))} al mes los deja cubiertos.` : 'No tienes pagos anuales anotados. Piensa en seguros, impuestos, matrículas y regalos de fin de año.'; },
      accion: (C) => ({ t: 'meta', texto: 'Crear la meta', nombre: 'Gastos del año', monto: suma(C.anuales, (f) => f.monto) || null, dias: 365 }),
    },
    {
      clave: 'crecer', grupo: 'crecer', icono: 'banco', color: '#5cc8ff', nombre: 'Que tu ahorro no pierda valor',
      corta: 'La plata quieta compra menos cada año. Guárdala donde te dé intereses.',
      porque: 'Si los precios suben y tu ahorro no, en realidad estás perdiendo.',
      pasos: ['Primero ten tu fondo de emergencia y paga las deudas caras.', 'Compara cuentas de ahorro que paguen intereses y no cobren cuota.', 'Para lo que no vas a tocar en meses, mira un depósito a plazo fijo.', 'Revisa que la entidad esté vigilada y tenga seguro de depósitos.', 'Desconfía de quien prometa ganancias altas y seguras: así son las estafas.'],
      puntos: (C) => (C.colchon !== null && C.colchon >= 3 && !C.debo.length ? 71 : 22),
      dato: (C, p) => (C.tengo > 0 ? `Tienes ${p(C.tengo)} entre cuentas y metas. Por cada 5 % de interés al año, serían cerca de ${p(redondo(C.tengo * 0.05))}.` : null),
      accion: () => ({ t: 'recordar', texto: 'Recordarme comparar', titulo: 'Comparar cuentas de ahorro que den intereses', manana: true }),
    },
  ];

  /** Las 3 que más le convienen: sin las que ya hace y de grupos distintos si se puede. */
  function recomendar(C, siguiendo) {
    const l = LISTA.filter((e) => !siguiendo.includes(e.clave)).map((e) => ({ e, n: e.puntos(C) })).filter((x) => x.n > 0).sort((a, b) => b.n - a.n);
    const elegidas = [];
    for (const x of l) if (elegidas.length < 3 && !elegidas.some((y) => y.e.grupo === x.e.grupo)) elegidas.push(x);
    for (const x of l) if (elegidas.length < 3 && !elegidas.includes(x)) elegidas.push(x);
    return elegidas.sort((a, b) => b.n - a.n).map((x) => x.e);
  }

  window.MRAhorro = { GRUPOS, LISTA, resumen, recomendar };
})();
