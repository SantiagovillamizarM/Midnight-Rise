<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sugerencia para la próxima vez en cada ejercicio, con "doble progresión":
 * - Llegó al tope del rango de reps en todas las series de trabajo → sube el peso.
 * - Quedó dentro del rango → mismo peso, 1 rep más por serie.
 * - No llegó al mínimo ni en su mejor serie → baja ~10 %.
 * Sin peso (dominadas, fondos…): más reps y, al llegar al tope, lastre o una variante más difícil.
 * Menores de edad (con $topeMenor): suben de a medio paso y nunca por encima del tope para su edad.
 */
class GymProgresion
{
    /** Rango cuando el ejercicio no viene de una rutina. */
    private const RANGO_COMPUESTO = [6, 10];

    private const RANGO_AISLADO = [8, 12];

    /**
     * @param  list<array{peso: ?float, reps: ?int, rir?: ?int}>  $series  lo que hizo la última vez, en orden
     * @param  ?float  $topeMenor  tope de peso para un menor de edad (GymPerfil::topeMenor), null si es adulto
     * @return array{accion: string, peso: ?float, reps: string, titulo: string, porque: string}|null
     */
    public static function sugerir(array $series, ?string $objetivo, string $musculo, string $nombre, ?float $topeMenor = null): ?array
    {
        if (in_array($musculo, ['cardio', 'otro'], true)) {
            return null; // minutos, movilidad… no van por peso × reps
        }

        $series = array_values(array_filter($series, fn ($s) => ($s['reps'] ?? 0) > 0));
        if (! $series) {
            return null;
        }

        $tipo = GymAlertas::tipo($nombre);
        [$min, $max] = self::rango($objetivo) ?? ($tipo === 'compuesto' ? self::RANGO_COMPUESTO : self::RANGO_AISLADO);
        $rango = $min === $max ? (string) $max : "{$min}-{$max}";
        $tope = max(array_map(fn ($s) => (float) ($s['peso'] ?? 0), $series));

        // ---------- Sin peso ----------
        if ($tope <= 0) {
            $reps = array_column($series, 'reps');
            $hizo = self::lista($reps);
            if (($objetivo !== null && min($reps) >= $max) || min($reps) >= 20) {
                return self::r('lastre', null, $rango, 'Agrega peso',
                    "Ya haces {$hizo}. Usa lastre (2,5–5 kg) o una variante más difícil para seguir progresando.");
            }

            return self::r('reps', null, $rango, 'Busca 1 rep más por serie',
                "La vez pasada hiciste {$hizo}. Cuando llegues a {$max} en todas, agrega peso.");
        }

        // ---------- Con peso: las series de trabajo (sin calentamientos) ----------
        $trabajo = array_values(array_filter($series, fn ($s) => (float) ($s['peso'] ?? 0) >= $tope * 0.9));
        $reps = array_column($trabajo, 'reps');
        $hizo = self::lista($reps);
        $equipo = GymEjercicios::equipo($nombre);
        $paso = self::paso($tope, $musculo, $tipo, $equipo);
        if ($topeMenor !== null) {
            $paso = max(1, $paso / 2); // a su edad, de a poco
        }

        // Subir, sin pasar el tope de un menor de edad
        $subir = function (string $porque) use ($tope, $paso, $rango, $topeMenor) {
            $peso = self::redondear($tope + $paso, $tope);
            if ($topeMenor !== null && $peso > $topeMenor) {
                if ($tope >= $topeMenor) {
                    return self::r('mantener', $tope, $rango, 'Quédate en '.Gym::kg($tope).' kg',
                        'Por tu edad, lo recomendable es no pasar de '.Gym::kg($topeMenor).' kg en este ejercicio. Sigue progresando con más repeticiones o una serie más.');
                }
                $peso = $topeMenor;
                $porque .= ' (Por tu edad, el tope recomendado aquí es '.Gym::kg($topeMenor).' kg.)';
            }

            return self::r('subir', $peso, $rango, 'Sube a '.Gym::kg($peso).' kg', $porque);
        };

        if (min($reps) >= $max) {
            return $subir(count($reps) === 1
                ? "La vez pasada hiciste {$hizo} con ".Gym::kg($tope).' kg: ya pasaste el rango de '.$rango.' reps.'
                : 'La vez pasada llegaste a '.$max.' reps o más en todas las series con '.Gym::kg($tope).' kg.');
        }

        // Con RIR: si en todas le sobraban 3 o más reps, el peso le queda liviano aunque no llegara al tope
        $rir = array_column($trabajo, 'rir');
        if (count($rir) === count($trabajo) && ! in_array(null, $rir, true) && min($rir) >= 3 && min($reps) >= $min) {
            return $subir('La vez pasada te quedaban 3 o más reps en reserva en todas las series con '.Gym::kg($tope).' kg: el peso te queda liviano.');
        }

        if (max($reps) < $min) {
            $peso = self::redondear(max($tope * 0.9, $tope - 2 * $paso), $tope, abajo: true);
            if ($peso < $tope && $peso > 0) {
                return self::r('bajar', $peso, $rango, 'Baja a '.Gym::kg($peso).' kg',
                    "Con ".Gym::kg($tope)." kg hiciste {$hizo}, menos de {$min}. Con un poco menos de peso harás series mejores y progresarás más rápido.");
            }
        }

        return self::r('mantener', $tope, $rango, 'Repite '.Gym::kg($tope).' kg',
            "Busca 1 rep más por serie hasta llegar a {$max} en todas (la vez pasada: {$hizo}).");
    }

    /**
     * Sugerencias de todos los ejercicios con historial, por objetivo de reps: para la pantalla
     * en vivo, que debe funcionar sin internet. La clave "" es para cuando no viene de una rutina.
     *
     * @param  array<int, list<array{peso: ?float, reps: ?int}>>  $anteriores  Gym::anteriores()
     * @return array<int, array<string, array>>
     */
    public static function todas(User $user, array $anteriores): array
    {
        if (! $anteriores) {
            return [];
        }

        $ejercicios = $user->exercises()->whereIn('id', array_keys($anteriores))->get(['id', 'name', 'muscle'])->keyBy('id');
        $objetivos = DB::table('routine_exercise')
            ->join('routines', 'routines.id', '=', 'routine_exercise.routine_id')
            ->where('routines.user_id', $user->id)
            ->whereIn('routine_exercise.exercise_id', array_keys($anteriores))
            ->get(['routine_exercise.exercise_id', 'routine_exercise.reps'])
            ->groupBy('exercise_id');

        $menor = GymPerfil::esMenor($user);
        $resultado = [];
        foreach ($anteriores as $id => $series) {
            $e = $ejercicios[$id] ?? null;
            if (! $e) {
                continue;
            }
            $topeMenor = $menor ? GymPerfil::topeMenor($user, $e->name) : null;
            foreach (['', ...($objetivos[$id] ?? collect())->pluck('reps')->unique()] as $objetivo) {
                if ($s = self::sugerir($series, $objetivo === '' ? null : $objetivo, $e->muscle, $e->name, $topeMenor)) {
                    $resultado[$id][$objetivo] = $s;
                }
            }
        }

        return $resultado;
    }

    /** Para la página del ejercicio: con el objetivo de la primera rutina que lo tenga. */
    public static function de(User $user, Exercise $ejercicio): ?array
    {
        $series = Gym::anterior($user, [$ejercicio->id])[$ejercicio->id] ?? null;
        if (! $series) {
            return null;
        }
        $objetivo = DB::table('routine_exercise')
            ->join('routines', 'routines.id', '=', 'routine_exercise.routine_id')
            ->where('routines.user_id', $user->id)
            ->where('routine_exercise.exercise_id', $ejercicio->id)
            ->orderBy('routines.id')
            ->value('routine_exercise.reps');

        return self::sugerir(
            $series->map(fn ($s) => ['peso' => $s->weight === null ? null : (float) $s->weight, 'reps' => $s->reps, 'rir' => $s->rir])->all(),
            $objetivo, $ejercicio->muscle, $ejercicio->name,
            GymPerfil::esMenor($user) ? GymPerfil::topeMenor($user, $ejercicio->name) : null
        );
    }

    /** "8-12" → [8, 12]; "10" → [10, 10] */
    public static function rango(?string $objetivo): ?array
    {
        if (! $objetivo || ! preg_match('/^(\d{1,3})(?:-(\d{1,3}))?$/', trim($objetivo), $m)) {
            return null;
        }
        $a = (int) $m[1];
        $b = isset($m[2]) ? (int) $m[2] : $a;

        return $a > 0 ? [min($a, $b), max($a, $b)] : null;
    }

    /** Cuánto subir: lo que permiten los discos o mancuernas normales de un gym. */
    private static function paso(float $peso, string $musculo, ?string $tipo, ?string $equipo): float
    {
        if ($peso < 10) {
            return 1;
        }

        return match (true) {
            $equipo === 'mancuernas' => 2,
            $tipo === 'compuesto' && in_array($musculo, ['pierna', 'gluteo'], true) && $peso >= 40 => 5,
            in_array($equipo, ['maquina', 'polea'], true) && $peso >= 50 => 5,
            default => 2.5,
        };
    }

    /** Redondea a 0,5 kg y se asegura de que cambie respecto al peso anterior. */
    private static function redondear(float $peso, float $antes, bool $abajo = false): float
    {
        $r = $abajo ? floor($peso * 2) / 2 : round($peso * 2) / 2;
        if (! $abajo && $r <= $antes) {
            $r = $antes + 0.5;
        }

        return $r;
    }

    /** [10, 9, 8] → "10, 9 y 8 reps" */
    private static function lista(array $reps): string
    {
        $reps = array_map('intval', $reps);
        $ultimo = array_pop($reps);

        return ($reps ? implode(', ', $reps).' y ' : '').$ultimo.' '.($ultimo === 1 && ! $reps ? 'rep' : 'reps');
    }

    private static function r(string $accion, ?float $peso, string $reps, string $titulo, string $porque): array
    {
        return compact('accion', 'peso', 'reps', 'titulo', 'porque');
    }
}
