<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Cálculos del gym que se usan en varias pantallas. */
class Gym
{
    /** 62.5 → "62,5" · 60.0 → "60" · null → "—" */
    public static function kg(?float $peso): string
    {
        if ($peso === null) {
            return '—';
        }

        return rtrim(rtrim(number_format($peso, 2, ',', '.'), '0'), ',');
    }

    /** 12450 → "12.450" */
    public static function miles(float $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /** "60 × 8" o "8 reps" si no lleva peso. */
    public static function serie(?float $peso, ?int $reps): string
    {
        if ($peso === null || $peso == 0.0) {
            return ($reps ?? 0).' reps';
        }

        return self::kg($peso).' × '.($reps ?? 0);
    }

    /** 1RM estimado (fórmula de Epley): el peso que podrías levantar una sola vez. */
    public static function unaRep(?float $peso, ?int $reps): float
    {
        if (! $peso || ! $reps) {
            return 0.0;
        }

        return $reps === 1 ? $peso : $peso * (1 + $reps / 30);
    }

    /**
     * Lo que hizo la última vez en cada ejercicio (series hechas del último entreno terminado
     * que lo incluyó), sin contar el entreno $excepto.
     *
     * @param  list<int>  $ejercicios
     * @return array<int, Collection<int, WorkoutSet>> exercise_id => series en orden
     */
    public static function anterior(User $user, array $ejercicios, ?int $excepto = null): array
    {
        if (! $ejercicios) {
            return [];
        }

        // Último entreno terminado de cada ejercicio
        $ultimos = WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->whereNotNull('workouts.finished_at')
            ->when($excepto, fn ($q) => $q->where('workouts.id', '!=', $excepto))
            ->whereIn('workout_sets.exercise_id', $ejercicios)
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
            ->groupBy('workout_sets.exercise_id')
            ->selectRaw('workout_sets.exercise_id, max(workouts.finished_at) as ultimo')
            ->pluck('ultimo', 'exercise_id');

        $resultado = [];
        foreach ($ultimos as $ejercicio => $cuando) {
            $resultado[$ejercicio] = WorkoutSet::query()
                ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
                ->where('workouts.user_id', $user->id)
                ->where('workouts.finished_at', $cuando)
                ->where('workout_sets.exercise_id', $ejercicio)
                ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
                ->orderBy('workout_sets.id')
                ->get(['workout_sets.weight', 'workout_sets.reps', 'workout_sets.rir']);
        }

        return $resultado;
    }

    /**
     * Como anterior(), pero de TODOS los ejercicios en una sola consulta (último año).
     * La usa la pantalla del entreno en vivo, que debe funcionar sin internet aunque se
     * agregue cualquier ejercicio.
     *
     * @return array<int, list<array{peso: ?float, reps: ?int}>>
     */
    public static function anteriores(User $user, ?int $excepto = null): array
    {
        $series = WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->whereNotNull('workouts.finished_at')
            ->where('workouts.finished_at', '>=', now()->subYear())
            ->when($excepto, fn ($q) => $q->where('workouts.id', '!=', $excepto))
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
            ->orderByDesc('workouts.finished_at')
            ->orderBy('workout_sets.id')
            ->get(['workout_sets.exercise_id', 'workout_sets.workout_id', 'workout_sets.weight', 'workout_sets.reps', 'workout_sets.rir']);

        $resultado = [];
        $deCual = [];
        foreach ($series as $s) {
            $deCual[$s->exercise_id] ??= $s->workout_id; // el entreno más reciente de ese ejercicio
            if ($deCual[$s->exercise_id] === $s->workout_id) {
                $resultado[$s->exercise_id][] = ['peso' => $s->weight === null ? null : (float) $s->weight, 'reps' => $s->reps, 'rir' => $s->rir];
            }
        }

        return $resultado;
    }

    /**
     * Lo que anotó de cada ejercicio la última vez que lo hizo (solo si esa vez anotó algo:
     * una nota de hace varios entrenos ya no sirve).
     *
     * @return array<int, array{texto: string, fecha: string}> exercise_id => nota
     */
    public static function notasAnteriores(User $user, ?int $excepto = null): array
    {
        $filas = WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->whereNotNull('workouts.finished_at')
            ->where('workouts.finished_at', '>=', now()->subYear())
            ->when($excepto, fn ($q) => $q->where('workouts.id', '!=', $excepto))
            ->where('workout_sets.done', true)
            ->orderByDesc('workouts.finished_at')
            ->distinct()
            ->get(['workout_sets.exercise_id', 'workout_sets.workout_id', 'workout_sets.position', 'workouts.finished_at', 'workouts.exercise_notes']);

        $resultado = [];
        $visto = [];
        foreach ($filas as $f) {
            if (isset($visto[$f->exercise_id]) && $visto[$f->exercise_id] !== $f->workout_id) {
                continue; // ya se encontró su último entreno
            }
            $visto[$f->exercise_id] = $f->workout_id;
            $notas = is_string($f->exercise_notes) ? json_decode($f->exercise_notes, true) : $f->exercise_notes;
            $texto = $notas[(string) $f->position] ?? null;
            if ($texto !== null && $texto !== '' && ! isset($resultado[$f->exercise_id])) {
                $resultado[$f->exercise_id] = [
                    'texto' => $texto,
                    'fecha' => Zona::local(Carbon::parse($f->finished_at))->translatedFormat('j M'),
                ];
            }
        }

        return $resultado;
    }

    /**
     * Ejercicios en los que este entreno superó el mejor peso de todos los entrenos anteriores.
     *
     * @return array<int, float> exercise_id => nuevo récord (kg)
     */
    public static function records(Workout $workout): array
    {
        $records = [];

        foreach ($workout->sets->where('done', true)->where('warmup', false)->groupBy('exercise_id') as $ejercicio => $series) {
            $mejor = (float) $series->max('weight');
            if ($mejor <= 0) {
                continue;
            }

            $antes = WorkoutSet::query()
                ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
                ->where('workouts.user_id', $workout->user_id)
                ->whereNotNull('workouts.finished_at')
                ->where('workouts.id', '!=', $workout->id)
                ->where('workouts.started_at', '<', $workout->started_at)
                ->where('workout_sets.exercise_id', $ejercicio)
                ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
                ->max('workout_sets.weight');

            // Si es la primera vez que lo hace, no cuenta como récord (no hay con qué comparar)
            if ($antes !== null && $mejor > (float) $antes) {
                $records[$ejercicio] = $mejor;
            }
        }

        return $records;
    }
}
