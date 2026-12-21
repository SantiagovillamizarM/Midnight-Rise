<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\WorkoutSet;
use App\Support\Gym;
use App\Support\GymEjercicios;
use App\Support\Zona;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tus ejercicios y el progreso de cada uno. */
class ExerciseController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        // Mejor peso y última vez de cada ejercicio (solo entrenos terminados)
        $resumen = WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->whereNotNull('workouts.finished_at')
            ->where('workout_sets.done', true)
            ->groupBy('workout_sets.exercise_id')
            ->selectRaw('workout_sets.exercise_id, max(workout_sets.weight) as mejor, max(workouts.started_at) as ultima, count(distinct workouts.id) as veces')
            ->get()
            ->keyBy('exercise_id');

        return view('app.gym.ejercicios', [
            'actual' => 'gym',
            'ejercicios' => $user->exercises()->orderBy('name')->get(),
            'resumen' => $resumen,
        ]);
    }

    public function show(Request $request, Exercise $exercise): View
    {
        abort_unless($exercise->user_id === $request->user()->id, 404);

        // Cada entreno donde lo hizo, con sus series hechas
        $sesiones = WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $request->user()->id)
            ->whereNotNull('workouts.finished_at')
            ->where('workout_sets.exercise_id', $exercise->id)
            ->where('workout_sets.done', true)
            ->orderBy('workouts.started_at')
            ->orderBy('workout_sets.id')
            ->get(['workout_sets.*', 'workouts.started_at as fecha', 'workouts.name as entreno'])
            ->groupBy('workout_id')
            ->map(function ($series) {
                $mejor = $series->sortByDesc(fn ($s) => [(float) $s->weight, (int) $s->reps])->first();

                return [
                    'workout' => $series->first()->workout_id,
                    'entreno' => $series->first()->entreno,
                    'fecha' => Zona::local(\Illuminate\Support\Carbon::parse($series->first()->fecha, 'UTC')),
                    'series' => $series,
                    'mejor' => $mejor,
                    'unaRep' => $series->max(fn ($s) => Gym::unaRep($s->weight, $s->reps)),
                    'volumen' => $series->sum(fn ($s) => (float) $s->weight * (int) $s->reps),
                ];
            })
            ->values();

        $record = $sesiones->pluck('mejor')->sortByDesc(fn ($s) => [(float) $s->weight, (int) $s->reps])->first();

        return view('app.gym.ejercicio', [
            'actual' => 'gym',
            'ejercicio' => $exercise,
            'sesiones' => $sesiones->reverse()->values(),
            'record' => $record,
            'unaRep' => $sesiones->max('unaRep') ?? 0,
            'grafica' => $this->grafica($sesiones->take(-20)->values()),
            'tecnica' => GymEjercicios::tecnica($exercise->name),
        ]);
    }

    /** Puntos de la gráfica (mejor peso de cada sesión) ya escalados a un lienzo de 600×220. */
    private function grafica($sesiones): ?array
    {
        if ($sesiones->count() < 2) {
            return null;
        }

        $pesos = $sesiones->map(fn ($s) => (float) $s['mejor']->weight);
        $min = $pesos->min();
        $max = $pesos->max();
        $margen = max(($max - $min) * .15, 2.5);
        [$abajo, $arriba] = [max(0, $min - $margen), $max + $margen];

        $ancho = 600;
        $alto = 220;
        $n = $sesiones->count();

        $puntos = $sesiones->values()->map(fn ($s, $i) => [
            'x' => round(16 + $i * ($ancho - 32) / ($n - 1), 1),
            'y' => round($alto - 18 - (((float) $s['mejor']->weight - $abajo) / ($arriba - $abajo)) * ($alto - 36), 1),
            'peso' => (float) $s['mejor']->weight,
            'fecha' => $s['fecha']->translatedFormat('j M'),
        ]);

        $linea = $puntos->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ');

        return [
            'puntos' => $puntos,
            'linea' => $linea,
            'area' => "16,{$alto} {$linea} ".($ancho - 16).",{$alto}",
            'max' => $max,
            'min' => $min,
        ];
    }
}
