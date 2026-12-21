<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Detecta malos hábitos del gym con los datos del usuario.
 *
 * La lista (textos, niveles y números de cada regla) vive en resources/data/gym-malos-habitos.json.
 * Aquí solo están los "detectores": cada uno revisa una situación y, si aplica, devuelve los
 * datos para llenar el mensaje ({ejercicio}, {peso}…). Para ajustar una regla se edita el JSON.
 *
 * Momentos: "serie" (al marcar una serie), "inicio" (al empezar) y "final" (al terminar).
 * Cada alerta sale una sola vez por entreno y el usuario puede silenciarla para siempre.
 */
class GymAlertas
{
    public const ARCHIVO = 'data/gym-malos-habitos.json';

    private static ?array $lista = null;

    /** Todo el JSON (alertas, consejos, niveles). */
    public static function lista(): array
    {
        return self::$lista ??= json_decode(file_get_contents(resource_path(self::ARCHIVO)), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Consejo del día (cambia cada día, igual para todo el día). */
    public static function consejoDelDia(): array
    {
        $consejos = self::lista()['consejos'];

        return $consejos[Zona::ahora()->dayOfYear % count($consejos)];
    }

    public static function alMarcarSerie(WorkoutSet $set): array
    {
        return self::revisar('serie', $set->workout, ['serie' => $set]);
    }

    public static function alEmpezar(Workout $workout): array
    {
        return self::revisar('inicio', $workout);
    }

    public static function alTerminar(Workout $workout): array
    {
        return self::revisar('final', $workout);
    }

    /** Corre los detectores del momento y devuelve las alertas nuevas (ya con el texto listo). */
    private static function revisar(string $momento, Workout $workout, array $contexto = []): array
    {
        $user = $workout->user;
        $vistas = $workout->alerts ?? [];
        $silenciadas = $user->muted_alerts ?? [];
        $nuevas = [];

        foreach (self::lista()['alertas'] as $regla) {
            if ($regla['momento'] !== $momento || in_array($regla['id'], $vistas, true) || in_array($regla['id'], $silenciadas, true)) {
                continue;
            }

            $metodo = Str::camel($regla['detector']);
            if (! method_exists(self::class, $metodo)) {
                Log::warning("Alerta del gym con detector desconocido: {$regla['detector']}");

                continue;
            }

            $datos = self::$metodo($user, $workout, $regla['parametros'] ?? [], $contexto);
            if ($datos === null) {
                continue;
            }

            $nuevas[] = self::armar($regla, $datos);
            $vistas[] = $regla['id'];
        }

        if ($nuevas) {
            $workout->forceFill(['alerts' => $vistas])->saveQuietly();
        }

        return $nuevas;
    }

    /** Reemplaza {variables} en los textos. */
    private static function armar(array $regla, array $datos): array
    {
        $reemplazos = collect($datos)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => is_float($v) ? Gym::kg($v) : (string) $v])->all();
        $texto = fn (?string $t) => $t === null ? null : strtr($t, $reemplazos);

        return [
            'id' => $regla['id'],
            'nivel' => $regla['nivel'],
            'titulo' => $texto($regla['titulo']),
            'mensaje' => $texto($regla['mensaje']),
            'consejo' => $texto($regla['consejo'] ?? null),
        ];
    }

    // =====================================================================
    // Ayudas: historial del usuario
    // =====================================================================

    /** Series hechas de entrenos ya terminados (sin contar el actual). */
    private static function historial(User $user, ?Workout $excepto = null)
    {
        return WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->whereNotNull('workouts.finished_at')
            ->when($excepto, fn ($q) => $q->where('workouts.id', '!=', $excepto->id))
            ->where('workout_sets.done', true);
    }

    private static function entrenosTerminados(User $user, Workout $actual): int
    {
        return $user->workouts()->whereNotNull('finished_at')->where('id', '!=', $actual->id)->count();
    }

    private static function mejorPeso(User $user, int $ejercicio, Workout $actual): float
    {
        return (float) self::historial($user, $actual)->where('workout_sets.exercise_id', $ejercicio)->max('workout_sets.weight');
    }

    /** Días desde el último entreno terminado (null si nunca ha entrenado). */
    private static function diasSinEntrenar(User $user, Workout $actual): ?int
    {
        $ultimo = $user->workouts()->whereNotNull('finished_at')->where('id', '!=', $actual->id)->max('finished_at');

        return $ultimo ? (int) floor(\Illuminate\Support\Carbon::parse($ultimo)->diffInDays($actual->started_at, true)) : null;
    }

    /** Series hechas por grupo muscular desde una fecha (incluye el entreno actual si ya tiene series hechas). */
    private static function seriesPorMusculo(User $user, \DateTimeInterface $desde): Collection
    {
        return WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->join('exercises', 'exercises.id', '=', 'workout_sets.exercise_id')
            ->where('workouts.user_id', $user->id)
            ->where('workouts.started_at', '>=', $desde)
            ->where('workout_sets.done', true)
            ->groupBy('exercises.muscle')
            ->selectRaw('exercises.muscle, count(*) as series')
            ->pluck('series', 'muscle')
            ->map(fn ($n) => (int) $n);
    }

    /** Límite de peso para principiantes según el nombre del ejercicio. */
    private static function limite(string $nombre, array $p): float
    {
        $nombre = Str::lower(Str::ascii($nombre));
        foreach ($p['limites'] ?? [] as $l) {
            foreach ($l['nombres'] as $clave) {
                if (str_contains($nombre, Str::lower(Str::ascii($clave)))) {
                    return (float) $l['kg'];
                }
            }
        }

        return (float) ($p['kg_por_defecto'] ?? 50);
    }

    private static function plural(int $n, string $uno, string $varios): string
    {
        return $n === 1 ? $uno : $varios;
    }

    // =====================================================================
    // Detectores. Cada uno recibe (usuario, entreno, parámetros del JSON, contexto)
    // y devuelve null (todo bien) o los datos para el mensaje.
    // =====================================================================

    // ---------- Al marcar una serie ----------

    private static function principiantePesoAlto(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $entrenos = self::entrenosTerminados($user, $w) + 1; // contando el de hoy
        if ($entrenos > $p['max_entrenos'] || ! $s->weight || $s->weight <= self::limite($s->exercise->name, $p)) {
            return null;
        }

        return ['entrenos' => $entrenos, 'entrenos_texto' => self::plural($entrenos, 'entreno', 'entrenos'), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name];
    }

    private static function saltoDePeso(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $mejor = self::mejorPeso($user, $s->exercise_id, $w);
        if (! $mejor || ! $s->weight || $s->weight - $mejor < $p['min_kg'] || $s->weight <= $mejor * (1 + $p['porcentaje'] / 100)) {
            return null;
        }

        return ['ejercicio' => $s->exercise->name, 'anterior' => $mejor, 'peso' => (float) $s->weight, 'porcentaje' => (int) round(($s->weight / $mejor - 1) * 100)];
    }

    private static function maximosPrincipiante(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $entrenos = self::entrenosTerminados($user, $w) + 1;
        if ($entrenos > $p['max_entrenos'] || ! $s->reps || $s->reps > $p['max_reps'] || (float) $s->weight < $p['min_kg']) {
            return null;
        }

        return ['reps' => $s->reps, 'reps_texto' => self::plural($s->reps, 'repetición', 'repeticiones'), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name, 'entrenos' => $entrenos];
    }

    private static function pausaPesoCompleto(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $dias = self::diasSinEntrenar($user, $w);
        if ($dias === null || $dias < $p['dias_pausa'] || ! $s->weight) {
            return null;
        }
        $mejor = self::mejorPeso($user, $s->exercise_id, $w);
        if (! $mejor || $s->weight < $mejor * $p['porcentaje_seguro'] / 100) {
            return null;
        }

        return ['dias' => $dias, 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name, 'anterior' => $mejor];
    }

    private static function sinCalentar(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $otrasHechas = $w->sets()->where('done', true)->where('id', '!=', $s->id)->exists();
        if ($otrasHechas || ! $s->weight) {
            return null;
        }
        $mejor = self::mejorPeso($user, $s->exercise_id, $w);
        if ($mejor < $p['min_kg'] || $s->weight < $mejor * $p['porcentaje'] / 100) {
            return null;
        }

        return ['ejercicio' => $s->exercise->name, 'peso' => (float) $s->weight];
    }

    private static function repsMuyAltas(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        if (! $s->reps || $s->reps < $p['min_reps'] || in_array($s->exercise->muscle, $p['excluir_musculos'] ?? [], true)) {
            return null;
        }

        return ['reps' => $s->reps, 'ejercicio' => $s->exercise->name];
    }

    private static function descansoMuyCorto(User $user, Workout $w, array $p, array $c): ?array
    {
        $tiempos = $w->sets()->where('done', true)->whereNotNull('done_at')->reorder('done_at')->pluck('done_at');
        $cortos = 0;
        for ($i = 1; $i < $tiempos->count(); $i++) {
            if ($tiempos[$i - 1]->diffInSeconds($tiempos[$i], true) < $p['segundos']) {
                $cortos++;
            }
        }

        return $cortos >= $p['veces'] ? ['segundos' => $p['segundos']] : null;
    }

    private static function demasiadasSeries(User $user, Workout $w, array $p, array $c): ?array
    {
        $n = $w->sets()->where('done', true)->count();

        return $n >= $p['series'] ? ['series' => $n] : null;
    }

    private static function entrenoEterno(User $user, Workout $w, array $p, array $c): ?array
    {
        if ($w->minutos() < $p['minutos']) {
            return null;
        }
        $horas = intdiv($p['minutos'], 60);

        return ['minutos' => $p['minutos'], 'horas' => $horas.' '.self::plural($horas, 'hora', 'horas')];
    }

    // ---------- Al empezar ----------

    private static function sinDiasDeDescanso(User $user, Workout $w, array $p, array $c): ?array
    {
        $tz = Zona::actual();
        $dias = $user->workouts()
            ->whereNotNull('finished_at')
            ->where('started_at', '>=', now()->subDays($p['dias'] - 1)->startOfDay())
            ->pluck('started_at')
            ->map(fn ($f) => $f->copy()->setTimezone($tz)->toDateString())
            ->push(Zona::ahora()->toDateString())
            ->unique()
            ->count();

        return $dias >= $p['entrenos'] ? ['entrenos' => $dias, 'dias' => $p['dias']] : null;
    }

    private static function mismoMusculoSeguido(User $user, Workout $w, array $p, array $c): ?array
    {
        $hoy = $w->sets()->with('exercise')->get()->pluck('exercise.muscle')->unique();
        if ($hoy->isEmpty()) {
            return null;
        }

        $recientes = self::historial($user, $w)
            ->join('exercises', 'exercises.id', '=', 'workout_sets.exercise_id')
            ->where('workouts.finished_at', '>=', now()->subHours($p['horas']))
            ->whereIn('exercises.muscle', $p['musculos'])
            ->groupBy('exercises.muscle')
            ->selectRaw('exercises.muscle, count(*) as series')
            ->pluck('series', 'muscle');

        foreach ($recientes as $musculo => $series) {
            if ($series >= $p['min_series'] && $hoy->contains($musculo)) {
                return ['horas' => $p['horas'], 'series' => (int) $series, 'musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo)];
            }
        }

        return null;
    }

    private static function vueltaTrasPausa(User $user, Workout $w, array $p, array $c): ?array
    {
        $dias = self::diasSinEntrenar($user, $w);

        return $dias !== null && $dias >= $p['dias'] ? ['dias' => $dias] : null;
    }

    // ---------- Al terminar ----------

    private static function saltarsePierna(User $user, Workout $w, array $p, array $c): ?array
    {
        $desde = now()->subDays($p['dias']);
        if ($user->workouts()->whereNotNull('finished_at')->where('started_at', '>=', $desde)->count() < $p['min_entrenos']) {
            return null;
        }
        $m = self::seriesPorMusculo($user, $desde);
        $pierna = ($m['pierna'] ?? 0) + ($m['gluteo'] ?? 0);
        $torso = ($m['pecho'] ?? 0) + ($m['espalda'] ?? 0) + ($m['hombro'] ?? 0) + ($m['brazo'] ?? 0);

        return $pierna === 0 && $torso >= $p['min_series_torso'] ? ['dias' => $p['dias'], 'series_torso' => $torso] : null;
    }

    private static function empujeSinJalon(User $user, Workout $w, array $p, array $c): ?array
    {
        $m = self::seriesPorMusculo($user, now()->subDays($p['dias']));
        $empuje = ($m['pecho'] ?? 0) + ($m['hombro'] ?? 0);
        $jalon = $m['espalda'] ?? 0;

        return $empuje >= $p['min_series_empuje'] && $empuje > $jalon * $p['proporcion'] ? ['empuje' => $empuje, 'jalon' => $jalon] : null;
    }

    private static function estancado(User $user, Workout $w, array $p, array $c): ?array
    {
        foreach ($w->sets()->where('done', true)->with('exercise')->get()->groupBy('exercise_id') as $ejercicio => $series) {
            // Mejor peso de cada uno de los últimos N entrenos con este ejercicio (incluye el de hoy)
            $mejores = self::historial($user)
                ->where('workout_sets.exercise_id', $ejercicio)
                ->groupBy('workouts.id')
                ->orderByDesc(\Illuminate\Support\Facades\DB::raw('max(workouts.started_at)'))
                ->limit($p['sesiones'])
                ->selectRaw('max(workout_sets.weight) as mejor')
                ->pluck('mejor')
                ->map(fn ($v) => (float) $v);

            if ($mejores->count() === $p['sesiones'] && $mejores->first() > 0 && $mejores->unique()->count() === 1) {
                return ['ejercicio' => $series->first()->exercise->name, 'sesiones' => $p['sesiones'], 'peso' => $mejores->first()];
            }
        }

        return null;
    }

    private static function volumenSemanalExcesivo(User $user, Workout $w, array $p, array $c): ?array
    {
        $m = self::seriesPorMusculo($user, now()->subDays($p['dias']))->except(['cardio', 'otro'])->sortDesc();
        $musculo = $m->keys()->first();

        return $musculo && $m[$musculo] > $p['series']
            ? ['musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo), 'series' => $m[$musculo]]
            : null;
    }
}
