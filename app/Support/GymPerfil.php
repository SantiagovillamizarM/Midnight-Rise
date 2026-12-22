<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * El perfil del gym: quién es la persona (edad, cuerpo, experiencia, objetivo, tiempo y
 * limitaciones). Con esto los consejos, las alertas y las sugerencias de peso se ajustan:
 * no es lo mismo aconsejar a alguien de 14 años que a alguien de 65, o a quien empieza que
 * a quien lleva años.
 */
class GymPerfil
{
    public const SEXOS = [
        'hombre' => 'Hombre',
        'mujer' => 'Mujer',
    ];

    public const NIVELES = [
        'cero' => ['Nunca he entrenado', 'Empiezo desde cero.'],
        'nuevo' => ['Menos de 6 meses', 'Ya conozco lo básico.'],
        'intermedio' => ['De 6 meses a 2 años', 'Entreno con constancia.'],
        'avanzado' => ['Más de 2 años', 'Tengo experiencia y técnica.'],
    ];

    public const OBJETIVOS = [
        'musculo' => ['Ganar músculo', 'Verte más grande y definido.'],
        'fuerza' => ['Ganar fuerza', 'Levantar más en los básicos.'],
        'grasa' => ['Perder grasa', 'Bajar de peso sin perder músculo.'],
        'salud' => ['Salud y bienestar', 'Sentirte bien y moverte mejor.'],
        'rendimiento' => ['Rendir en mi deporte', 'Más potencia, velocidad y aguante.'],
    ];

    public const MINUTOS = [30, 45, 60, 90];

    public const LIMITACIONES = [
        'espalda' => 'Espalda baja',
        'rodilla' => 'Rodillas',
        'hombro' => 'Hombros',
        'muneca' => 'Codos o muñecas',
        'cadera' => 'Cadera',
        'cuello' => 'Cuello',
        'presion' => 'Presión alta o corazón',
        'embarazo' => 'Embarazo',
    ];

    /** Edad mínima y máxima para usar el gym de la app. */
    public const EDAD_MIN = 10;

    public const EDAD_MAX = 100;

    public static function completo(User $user): bool
    {
        return $user->gym_profile_at !== null;
    }

    public static function edad(User $user): ?int
    {
        return $user->gym_birthdate ? (int) $user->gym_birthdate->diffInYears(Zona::ahora()) : null;
    }

    /** nino (< 14), joven (14-17), adulto o mayor (60+). */
    public static function etapa(User $user): ?string
    {
        $edad = self::edad($user);

        return match (true) {
            $edad === null => null,
            $edad < 14 => 'nino',
            $edad < 18 => 'joven',
            $edad >= 60 => 'mayor',
            default => 'adulto',
        };
    }

    public static function esMenor(User $user): bool
    {
        return in_array(self::etapa($user), ['nino', 'joven'], true);
    }

    /** Último peso corporal anotado. */
    public static function peso(User $user): ?float
    {
        $w = $user->bodyWeights()->orderByDesc('date')->value('weight');

        return $w !== null ? (float) $w : null;
    }

    /** Índice de masa corporal (solo como referencia general: no distingue músculo de grasa). */
    public static function imc(User $user, ?float $peso = null): ?float
    {
        $peso ??= self::peso($user);
        if (! $peso || ! $user->gym_height) {
            return null;
        }

        return round($peso / (($user->gym_height / 100) ** 2), 1);
    }

    public static function limitaciones(User $user): array
    {
        return array_values(array_intersect($user->gym_limits ?? [], array_keys(self::LIMITACIONES)));
    }

    public static function tiene(User $user, string $limitacion): bool
    {
        return in_array($limitacion, self::limitaciones($user), true);
    }

    /** ¿Tiene experiencia? (los avisos de "principiante" no le aplican) */
    public static function conExperiencia(User $user): bool
    {
        return in_array($user->gym_level, ['intermedio', 'avanzado'], true);
    }

    /**
     * Tope de peso recomendado para un menor en un ejercicio: una fracción de su peso corporal
     * (los parámetros están en la alerta "menor-mucho-peso" del JSON). Null si es adulto.
     */
    public static function topeMenor(User $user, string $ejercicio): ?float
    {
        $etapa = self::etapa($user);
        if (! in_array($etapa, ['nino', 'joven'], true)) {
            return null;
        }

        $p = collect(GymAlertas::lista()['alertas'])->firstWhere('id', 'menor-mucho-peso')['parametros'] ?? null;
        if (! $p) {
            return null;
        }

        $peso = self::peso($user) ?? (float) $p['peso_supuesto'][$etapa];
        $nombre = Str::lower(Str::ascii($ejercicio));
        $veces = (float) $p['veces_por_defecto'];
        foreach ($p['limites'] as $l) {
            foreach ($l['nombres'] as $clave) {
                if (str_contains($nombre, Str::lower(Str::ascii($clave)))) {
                    $veces = (float) $l['veces_peso'];
                    break 2;
                }
            }
        }
        if ($etapa === 'nino') {
            $veces *= (float) $p['factor_nino'];
        }

        // Redondeado a 2,5 kg hacia abajo, y nunca menos de 2,5 kg
        return max(2.5, floor($peso * $veces / 2.5) * 2.5);
    }

    /** ¿Le aplica un consejo con filtro "para"? (sin filtro = para todos) */
    public static function aplica(?array $para, User $user): bool
    {
        if (! $para) {
            return true;
        }
        $edad = self::edad($user);

        return (! isset($para['edad_max']) || ($edad !== null && $edad <= $para['edad_max']))
            && (! isset($para['edad_min']) || ($edad !== null && $edad >= $para['edad_min']))
            && (! isset($para['objetivo']) || in_array($user->gym_objective, $para['objetivo'], true))
            && (! isset($para['nivel']) || in_array($user->gym_level, $para['nivel'], true))
            && (! isset($para['sexo']) || $user->gym_sex === $para['sexo'])
            && (! isset($para['limitaciones']) || array_intersect($para['limitaciones'], self::limitaciones($user)));
    }

    /** Frases cortas de lo que la app ajustó con el perfil (para mostrar al terminar de llenarlo). */
    public static function ajustes(User $user): array
    {
        $edad = self::edad($user);
        $lista = [];

        if (self::esMenor($user)) {
            $lista[] = "Como tienes {$edad} años, te avisaremos si cargas más peso del recomendable para tu edad y las sugerencias suben de a poco.";
        } elseif (self::etapa($user) === 'mayor') {
            $lista[] = 'Te avisaremos si intentas pesos máximos (1 a 3 repeticiones): a tu edad rinden más las series de 6 a 12.';
        }

        if (in_array($user->gym_level, ['cero', 'nuevo'], true)) {
            $lista[] = 'Mientras empiezas, te cuidaremos de subir el peso demasiado rápido.';
        }

        $lista[] = match ($user->gym_objective) {
            'fuerza' => 'Para ganar fuerza, revisaremos que hagas series pesadas (3 a 6 reps) en los básicos.',
            'grasa' => 'Para perder grasa, los consejos se enfocan en mantener la fuerza mientras bajas de peso.',
            'salud' => 'Para tu salud, los consejos priorizan la constancia, la técnica y moverte bien.',
            'rendimiento' => 'Para tu deporte, verás consejos de potencia, velocidad y prevención de lesiones.',
            default => 'Para ganar músculo, revisaremos que entrenes en el rango de 6 a 15 repeticiones.',
        };

        if ($l = self::limitaciones($user)) {
            $zonas = collect($l)->map(fn ($k) => Str::lower(self::LIMITACIONES[$k]))->join(', ', ' y ');
            $lista[] = "Te avisaremos cuando un ejercicio cargue tu zona sensible ({$zonas}) y te daremos alternativas.";
        }

        return $lista;
    }
}
