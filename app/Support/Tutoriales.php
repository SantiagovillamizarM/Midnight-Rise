<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Tutoriales de Nox: la bienvenida en Inicio y uno corto por módulo. Sale solo la primera vez que se abre (por cuenta) y se puede
 * repetir con el botón "Tutorial" de la cabecera. Lo pinta public/js/guia.js.
 *
 * Cada paso: [título, frase, expresión de Nox, elementos que señala]. En "elementos" va un selector CSS
 * (o varios con coma, por orden de preferencia); si ninguno se ve en pantalla, el paso se salta. null = Nox en el centro.
 * {nombre} se cambia por el nombre de la persona.
 */
class Tutoriales
{
    private const PASOS = [
        // La bienvenida a toda la app
        'inicio' => [
            ['Bienvenida', 'Hey, {nombre}. Soy Nox. Vivo en esta app y desde hoy estoy de tu lado.', 'travieso', null],
            ['Midnight Rise', 'Aquí llevas todo tu día en un solo lugar: pendientes, entrenos, comida, plata y música.', 'energizado', null],
            ['Tu día', 'Lo de hoy sale aquí, venga del módulo que venga. También puedes anotar un pendiente rápido.', 'normal', '#in-agenda'],
            ['Cómo vas', 'Cada tarjeta te resume un módulo. Entra desde ella cuando quieras ver más.', 'pensativo', '.in-gym'],
            // Uno es de PC y el otro de celular: sale el que se vea
            ['El menú', 'Desde aquí llegas a todo. La primera vez que entres a un módulo, te enseño a usarlo.', 'normal', '.lado'],
            ['El menú', 'Desde aquí llegas a todo; lo que no veas está en Más. La primera vez que entres a un módulo, te enseño a usarlo.', 'normal', '.abajo'],
            ['Tu cuenta', 'Tu perfil y tus ajustes están aquí. Y si un día te canso, también me puedes esconder.', 'enfadado', '.cuenta, .arriba-avatar'],
        ],
        'recordatorios' => [
            ['Recordatorios', 'Aquí me dejas todo lo que no quieres olvidar. Tú lo escribes y yo te aviso a la hora.', 'travieso', null],
            ['Escríbelo', 'Escribe aquí lo que tienes que hacer y toca Agregar. Así de simple.', 'normal', '.rc-nuevo-fila'],
            ['Cuándo', 'Elige el día, la hora y si se repite. Con día pero sin hora, te aviso a las 8:00 a. m.', 'pensativo', '.rec-opciones'],
            ['Avisos', 'Activa los avisos en cada dispositivo que uses. Sin esto no te puedo avisar con la app cerrada.', 'enfadado', '#avisos'],
            ['Grupos', 'Separa tus pendientes por grupos: casa, trabajo, estudio… Toca uno para ver solo lo suyo.', 'normal', '#rec-listas'],
            ['Tu lista', 'Tus pendientes salen aquí. Márcalos cuando los termines y el anillo de arriba se va llenando.', 'feliz', '#task-list, #empty'],
        ],
        'calendario' => [
            ['Calendario', 'Todo lo que tiene fecha en la app termina aquí: eventos, recordatorios, gym, deporte y pagos.', 'normal', null],
            ['El mes', 'Cada color es un tipo de cosa. Toca un día para ver qué tienes.', 'pensativo', '.cal-dias'],
            ['El día', 'Aquí sale lo del día que tocaste, en orden de hora.', 'normal', '.cal-agenda'],
            ['Nuevo evento', 'Crea citas, cumpleaños o viajes. Puedes pedirme que te avise antes.', 'energizado', '.cal-nuevo'],
            ['Moverte', 'Con las flechas cambias de mes, y Hoy te trae de vuelta si te pierdes.', 'travieso', '.cal-ir-hoy'],
        ],
        // Sale después del perfil: la presentación de antes está en public/js/nox.js
        'gym' => [
            ['Gym', 'Listo, {nombre}, ya te conozco. Ahora sí te explico cómo funciona el gym.', 'energizado', null],
            ['Tu entreno', 'Aquí te digo qué toca hoy. Tocas el botón para empezar y vas anotando cada serie.', 'normal', '.g-hoy'],
            ['Tu semana', 'El anillo cuenta los días que entrenaste frente a tu meta. No me lo dejes a medias.', 'enfadado', '.g-orbita'],
            ['Tus rutinas', 'Arma tus rutinas y dales un día. Si no sabes por dónde empezar, hay plantillas.', 'pensativo', '.g-rutinas-celda'],
            ['Tu peso', 'Anota tu peso cada tanto y te muestro hacia dónde va.', 'normal', '.g-peso-celda'],
            ['Más herramientas', 'Tus ejercicios, el calendario, la calculadora de discos y tu perfil, por si algo cambia.', 'travieso', '.g-herramientas'],
        ],
        'deporte' => [
            ['Deporte', 'Fútbol, correr, bici, lo que sea. Si te mueves fuera del gym, se anota aquí.', 'energizado', null],
            ['En vivo', 'Toca Empezar sesión y uso el cronómetro mientras juegas o entrenas. Al terminar, guardas.', 'normal', '.dp-empezar'],
            ['Registrar', '¿Ya lo hiciste? Regístralo aquí. También puedes agendar el próximo partido.', 'pensativo', '.dp-registrar'],
            ['Metas', 'Ponte una meta por semana y mira cuánto te falta. Yo voy contando.', 'enfadado', '.dp-metas'],
            ['Tu avance', 'Compara tus últimas 8 semanas por tiempo, distancia, sesiones o calorías.', 'feliz', '.dp-semanas'],
            ['Historial', 'Todas tus sesiones quedan aquí. Toca una para verla o corregirla.', 'normal', '.dp-historial'],
        ],
        'alimentacion' => [
            ['Alimentación', 'Anotas lo que comes y yo hago las cuentas: calorías, proteína y agua.', 'travieso', null],
            ['Primero, tu meta', 'Con tu edad, peso y objetivo calculo cuánto deberías comer. Empieza por aquí.', 'pensativo', '#al-invita, .al-meta-btn'],
            ['Anota lo que comes', 'Toca Añadir en cada comida, busca el alimento y dime cuánto fue.', 'normal', '.al-comida .al-anadir'],
            ['Atajos', 'Aquí repites lo mismo del día anterior o guardas la comida completa para usarla después.', 'energizado', '.al-comida .al-comida-menu'],
            ['Lo que te queda', 'El anillo te dice cuántas calorías te quedan hoy y cómo vas de proteína, carbos y grasa.', 'normal', '.al-balance'],
            ['Agua', 'Un toque por cada vaso. No me hagas recordártelo.', 'enfadado', '.al-agua'],
        ],
        'dinero' => [
            ['Dinero', 'Vamos a ver en qué se te va la plata. Sin regaños. Bueno, alguno.', 'travieso', null],
            ['Tus cuentas', 'Crea una por cada sitio donde tienes dinero: efectivo, banco, tarjeta. Pon cuánto hay hoy.', 'normal', '.dn-cuentas-caja'],
            ['Gastos e ingresos', 'Anota cada gasto o ingreso apenas pase. El tercer botón mueve dinero entre tus cuentas.', 'energizado', '.dn-acciones'],
            ['Ahorra más', 'Miro tus números y te digo qué estrategia de ahorro te conviene. No tienes que buscar nada por tu cuenta.', 'feliz', '.dn-ahorro'],
            ['En qué se va', 'Mira qué categoría pesa más y ponle un tope en Presupuestos.', 'pensativo', '.dn-dona-caja'],
            ['Pagos fijos', 'Arriendo, internet, suscripciones: guárdalos una vez y te aviso antes de que toquen.', 'normal', '.dn-bloque:has(#dn-fijos)'],
            ['Metas de ahorro', 'Ponle nombre y valor a lo que quieres, y ve sumando poco a poco.', 'feliz', '.dn-bloque:has(#dn-metas)'],
            ['Deudas', 'Lo que debes y lo que te deben. Cada abono queda anotado.', 'enfadado', '.dn-deudas-caja'],
        ],
        'musica' => [
            ['Música', 'Tu música, dentro de la app. Sigue sonando aunque cambies de pantalla.', 'energizado', null],
            ['Sube canciones', 'Sube los archivos de música que tengas guardados. Solo los escuchas tú.', 'normal', '.mu-acciones label'],
            ['Spotify', '¿Te quedaste sin espacio? Añade canciones, discos o listas de Spotify pegando el enlace. No ocupan nada.', 'pensativo', '.mu-cab [data-enlace-suelto]'],
            ['Tu cuenta', 'Eso sí: entra a tu cuenta de Spotify para escuchar las canciones. Si no, solo suena una muestra. El enlace para entrar está en este botón.', 'normal', '.mu-cab [data-enlace-suelto]'],
            ['Listas', 'Arma listas para cada momento, como entrenar o estudiar.', 'feliz', '.mu-bloque:has(#mu-listas)'],
            ['Enfoque', 'Bloques para concentrarte con descansos. La música suena mientras trabajas y para cuando descansas.', 'travieso', '.mu-cab [data-abrir-enfoque]'],
        ],
    ];

    /** Solo en la pantalla principal del módulo, no en las de adentro (/app/gym/peso, etc.). */
    public static function enPantalla(?string $modulo, string $ruta): bool
    {
        return isset(self::PASOS[$modulo ?? '']) && '/'.trim($ruta, '/') === Modulos::url($modulo);
    }

    /** @return list<string> */
    public static function modulos(): array
    {
        return array_keys(self::PASOS);
    }

    /** Lo que necesita guia.js. Al final siempre se enseña dónde repetirlo. */
    public static function de(User $user, string $modulo): array
    {
        $pasos = [...self::PASOS[$modulo], ['Eso es todo', 'Si algo se te olvida, toca aquí y te lo explico otra vez.', 'feliz', '[data-guia-abrir]']];

        $nombre = Str::before(trim($user->name), ' ') ?: $user->name;

        return [
            'modulo' => $modulo,
            'cuenta' => $user->id,
            'visto' => in_array($modulo, $user->tutoriales ?? [], true),
            'pasos' => array_map(fn ($p) => ['titulo' => $p[0], 'frase' => str_replace('{nombre}', $nombre, $p[1]), 'cara' => $p[2], 'en' => $p[3]], $pasos),
        ];
    }

    public static function marcar(User $user, string $modulo): void
    {
        $user->forceFill(['tutoriales' => array_values(array_unique([...($user->tutoriales ?? []), $modulo]))])->save();
    }
}
