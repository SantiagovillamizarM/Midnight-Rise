<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Workout;
use App\Models\WorkoutSet;
use App\Support\Gym;
use App\Support\GymAlertas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Entrenos: empezar, anotar series en vivo, terminar.
 * Las series se guardan solas (JSON) mientras se entrena: si se cierra la app, no se pierde nada.
 */
class WorkoutController extends Controller
{
    /** Empieza un entreno (de una rutina o libre). Si ya hay uno en curso, lleva a ese. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($enCurso = $user->workouts()->whereNull('finished_at')->first()) {
            return redirect("/app/gym/entrenos/{$enCurso->id}");
        }

        $rutina = $request->filled('rutina')
            ? $user->routines()->with('exercises')->findOrFail($request->integer('rutina'))
            : null;

        $workout = $user->workouts()->create([
            'name' => $rutina?->name ?? 'Entreno libre',
            'routine_id' => $rutina?->id,
            'started_at' => now(),
        ]);

        // Una fila por cada serie de la rutina, vacía: se llena mientras entrena
        foreach ($rutina?->exercises ?? [] as $i => $ejercicio) {
            for ($s = 0; $s < $ejercicio->pivot->sets; $s++) {
                $workout->sets()->create([
                    'exercise_id' => $ejercicio->id,
                    'position' => $i,
                    'target' => $ejercicio->pivot->reps,
                ]);
            }
        }

        // Malos hábitos que se ven desde antes de empezar (sin descanso, mismo músculo seguido…)
        return redirect("/app/gym/entrenos/{$workout->id}")->with('alertas', GymAlertas::alEmpezar($workout));
    }

    public function show(Request $request, Workout $workout): View
    {
        $this->esSuyo($request, $workout);
        $workout->load('sets.exercise');

        if (! $workout->enCurso()) {
            return view('app.gym.resumen', [
                'actual' => 'gym',
                'entreno' => $workout,
                'records' => Gym::records($workout),
                'recien' => $request->boolean('listo'),
                'alertas' => session('alertas', []),
            ]);
        }

        return view('app.gym.entreno', [
            'actual' => 'gym',
            'entreno' => $workout,
            'datos' => $this->datos($request, $workout) + ['alertas' => session('alertas', [])],
        ]);
    }

    /** Termina el entreno: se guardan solo las series marcadas como hechas. */
    public function finish(Request $request, Workout $workout): RedirectResponse
    {
        $this->esSuyo($request, $workout);
        abort_unless($workout->enCurso(), 409);

        $workout->sets()->where('done', false)->delete();

        if (! $workout->sets()->exists()) {
            $workout->delete();

            return redirect('/app/gym')->with('aviso', 'Entreno descartado: no marcaste ninguna serie.');
        }

        $workout->update(['finished_at' => now()]);

        return redirect("/app/gym/entrenos/{$workout->id}?listo=1")->with('alertas', GymAlertas::alTerminar($workout));
    }

    /** Descartar el entreno en curso o borrar uno del historial. */
    public function destroy(Request $request, Workout $workout): RedirectResponse
    {
        $this->esSuyo($request, $workout);
        $enCurso = $workout->enCurso();
        $workout->delete();

        return redirect('/app/gym')->with('aviso', $enCurso ? 'Entreno descartado.' : 'Entreno eliminado del historial.');
    }

    // ---------- Series (JSON, las usa public/js/gym-entreno.js) ----------

    /** Agrega una serie a un ejercicio del entreno, o un ejercicio nuevo con su primera serie. */
    public function addSet(Request $request, Workout $workout): JsonResponse
    {
        $this->esSuyo($request, $workout);
        abort_unless($workout->enCurso(), 409);

        $datos = $request->validate([
            'ejercicio' => ['nullable', 'integer'],
            'nombre' => ['required_without:ejercicio', 'nullable', 'string', 'max:80'],
            'musculo' => ['nullable', Rule::in(array_keys(Exercise::MUSCULOS))],
        ]);

        if (! empty($datos['ejercicio'])) {
            $ejercicio = $request->user()->exercises()->findOrFail($datos['ejercicio']);
            $ultima = $workout->sets()->where('exercise_id', $ejercicio->id)->reorder()->latest('id')->first();
            $posicion = $ultima?->position ?? (int) $workout->sets()->max('position') + 1;
        } else {
            $ejercicio = RoutineController::ejercicio($request->user(), $datos['nombre'], $datos['musculo'] ?? null);
            $ultima = null;
            $posicion = $workout->sets()->exists() ? (int) $workout->sets()->max('position') + 1 : 0;
        }

        $serie = $workout->sets()->create([
            'exercise_id' => $ejercicio->id,
            'position' => $posicion,
            'target' => $ultima?->target,
        ]);

        return response()->json([
            'serie' => $this->serieJson($serie),
            'ejercicio' => $this->ejercicioJson($ejercicio, $posicion, Gym::anterior($request->user(), [$ejercicio->id], $workout->id)[$ejercicio->id] ?? collect()),
        ], 201);
    }

    public function updateSet(Request $request, WorkoutSet $set): JsonResponse
    {
        $this->esSuyo($request, $set->workout);
        abort_unless($set->workout->enCurso(), 409);

        $datos = $request->validate([
            'peso' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'reps' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:500'],
            'hecha' => ['sometimes', 'boolean'],
        ]);

        // Solo cambia lo que llegó (el JS manda peso, reps o hecha por separado)
        $cambios = [];
        if (array_key_exists('peso', $datos)) {
            $cambios['weight'] = $datos['peso'] === null ? null : round((float) $datos['peso'], 2);
        }
        if (array_key_exists('reps', $datos)) {
            $cambios['reps'] = $datos['reps'];
        }
        if (array_key_exists('hecha', $datos)) {
            $cambios['done'] = $datos['hecha'];
            $cambios['done_at'] = $datos['hecha'] ? now() : null;
        }
        $set->update($cambios);

        // Al marcar una serie se revisan los malos hábitos (mucho peso de principiante, saltos…)
        $alertas = ($datos['hecha'] ?? false) ? GymAlertas::alMarcarSerie($set->load('exercise', 'workout.user')) : [];

        return response()->json(['serie' => $this->serieJson($set), 'alertas' => $alertas]);
    }

    public function destroySet(Request $request, WorkoutSet $set): JsonResponse
    {
        $this->esSuyo($request, $set->workout);
        abort_unless($set->workout->enCurso(), 409);
        $set->delete();

        return response()->json(null, 204);
    }

    /** "No volver a mostrar" en una alerta. */
    public function silenciar(Request $request, string $alerta): JsonResponse
    {
        abort_unless(collect(GymAlertas::lista()['alertas'])->contains('id', $alerta), 404);

        $user = $request->user();
        $user->forceFill(['muted_alerts' => array_values(array_unique([...($user->muted_alerts ?? []), $alerta]))])->save();

        return response()->json(null, 204);
    }

    // ---------- Ayudas ----------

    /** Todo lo que necesita la pantalla del entreno en vivo. */
    private function datos(Request $request, Workout $workout): array
    {
        $porEjercicio = $workout->sets->groupBy('position');
        $anterior = Gym::anterior($request->user(), $workout->sets->pluck('exercise_id')->unique()->values()->all(), $workout->id);

        return [
            'id' => $workout->id,
            'inicio' => $workout->started_at->toIso8601String(),
            'ejercicios' => $porEjercicio->map(function ($series, $posicion) use ($anterior) {
                $ejercicio = $series->first()->exercise;

                return array_merge($this->ejercicioJson($ejercicio, (int) $posicion, $anterior[$ejercicio->id] ?? collect()), [
                    'series' => $series->map(fn ($s) => $this->serieJson($s))->values(),
                ]);
            })->values(),
            'catalogo' => $request->user()->exercises()->orderBy('name')->get(['id', 'name', 'muscle']),
            'musculos' => Exercise::MUSCULOS,
        ];
    }

    private function ejercicioJson(Exercise $ejercicio, int $posicion, $anterior): array
    {
        return [
            'id' => $ejercicio->id,
            'nombre' => $ejercicio->name,
            'musculo' => $ejercicio->musculo(),
            'posicion' => $posicion,
            'url' => "/app/gym/ejercicios/{$ejercicio->id}",
            'anterior' => $anterior->map(fn ($s) => ['peso' => $s->weight === null ? null : (float) $s->weight, 'reps' => $s->reps])->values(),
            'series' => [],
        ];
    }

    private function serieJson(WorkoutSet $set): array
    {
        return [
            'id' => $set->id,
            'peso' => $set->weight,
            'reps' => $set->reps,
            'objetivo' => $set->target,
            'hecha' => $set->done,
        ];
    }

    private function esSuyo(Request $request, Workout $workout): void
    {
        abort_unless($workout->user_id === $request->user()->id, 404);
    }
}
