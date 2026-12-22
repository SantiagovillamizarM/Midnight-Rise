<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\WorkoutSet;
use App\Support\Gym;
use App\Support\GymEjercicios;
use App\Support\GymProgresion;
use App\Support\Zona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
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
        $this->esSuyo($request, $exercise);

        // Cada entreno donde lo hizo, con sus series hechas
        $sesiones = WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $request->user()->id)
            ->whereNotNull('workouts.finished_at')
            ->where('workout_sets.exercise_id', $exercise->id)
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
            ->orderBy('workouts.started_at')
            ->orderBy('workout_sets.id')
            ->get(['workout_sets.*', 'workouts.started_at as fecha', 'workouts.name as entreno', 'workouts.exercise_notes as notas'])
            ->groupBy('workout_id')
            ->map(function ($series) {
                $mejor = $series->sortByDesc(fn ($s) => [(float) $s->weight, (int) $s->reps])->first();
                $notas = json_decode((string) $series->first()->notas, true) ?: [];

                return [
                    'workout' => $series->first()->workout_id,
                    'entreno' => $series->first()->entreno,
                    'fecha' => Zona::local(\Illuminate\Support\Carbon::parse($series->first()->fecha, 'UTC')),
                    'series' => $series,
                    'nota' => $notas[(string) $series->first()->position] ?? null,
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
            'sugerencia' => GymProgresion::de($request->user(), $exercise),
            'otros' => $request->user()->exercises()->whereKeyNot($exercise->id)->orderBy('name')->get(['id', 'name', 'muscle']),
            'enRutinas' => $exercise->routines()->pluck('name'),
            'totalSeries' => $exercise->sets()->count(),
        ]);
    }

    /**
     * Cambiar nombre y músculo. Si el nombre nuevo ya es otro ejercicio suyo, no se guarda:
     * la página ofrece unirlos (para no tener el historial partido en dos).
     */
    public function update(Request $request, Exercise $exercise): RedirectResponse
    {
        $this->esSuyo($request, $exercise);
        $d = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'musculo' => ['required', Rule::in(array_keys(Exercise::MUSCULOS))],
            'nota' => ['nullable', 'string', 'max:300'],
        ], [
            'nota.max' => 'La nota fija es muy larga (máximo 300 letras).',
            'nombre.required' => 'Ponle un nombre al ejercicio.',
            'nombre.max' => 'El nombre es muy largo (máximo 80 letras).',
        ]);
        $nombre = preg_replace('/\s+/u', ' ', trim($d['nombre']));

        $otro = $request->user()->exercises()->whereKeyNot($exercise->id)->get()
            ->first(fn (Exercise $e) => mb_strtolower($e->name) === mb_strtolower($nombre));
        if ($otro) {
            return back()->withInput()->with('unir_con', $otro->id);
        }

        $exercise->update(['name' => $nombre, 'muscle' => $d['musculo'], 'note' => WorkoutController::texto($d['nota'] ?? null)]);

        return redirect("/app/gym/ejercicios/{$exercise->id}")->with('aviso', 'Ejercicio actualizado.');
    }

    /** Une este ejercicio con otro: sus series y rutinas pasan al otro, y este se borra. */
    public function unir(Request $request, Exercise $exercise): RedirectResponse
    {
        $this->esSuyo($request, $exercise);
        $destino = $request->user()->exercises()->whereKeyNot($exercise->id)->find($request->integer('destino'));
        if (! $destino) {
            return back()->withErrors(['destino' => 'Elige con cuál ejercicio unirlo.']);
        }
        if ($error = $this->enUso($request, $exercise)) {
            return back()->withErrors(['ejercicio' => $error]);
        }

        DB::transaction(function () use ($exercise, $destino) {
            WorkoutSet::where('exercise_id', $exercise->id)->update(['exercise_id' => $destino->id]);

            // En las rutinas: si ya tenía el otro, se quita el repetido; si no, se reemplaza
            foreach (DB::table('routine_exercise')->where('exercise_id', $exercise->id)->get() as $fila) {
                $yaEsta = DB::table('routine_exercise')->where('routine_id', $fila->routine_id)->where('exercise_id', $destino->id)->exists();
                $yaEsta
                    ? DB::table('routine_exercise')->where('id', $fila->id)->delete()
                    : DB::table('routine_exercise')->where('id', $fila->id)->update(['exercise_id' => $destino->id]);
            }

            if ($destino->muscle === 'otro' && $exercise->muscle !== 'otro') {
                $destino->update(['muscle' => $exercise->muscle]);
            }
            if (! $destino->note && $exercise->note) {
                $destino->update(['note' => $exercise->note]); // que no se pierda la nota fija
            }
            $exercise->delete();
        });

        return redirect("/app/gym/ejercicios/{$destino->id}")
            ->with('aviso', "Listo: el historial de «{$exercise->name}» ahora está en «{$destino->name}».");
    }

    /** Borra el ejercicio con todas sus series y lo quita de las rutinas. */
    public function destroy(Request $request, Exercise $exercise): RedirectResponse
    {
        $this->esSuyo($request, $exercise);
        if ($error = $this->enUso($request, $exercise)) {
            return back()->withErrors(['ejercicio' => $error]);
        }

        DB::transaction(function () use ($request, $exercise) {
            $entrenos = WorkoutSet::where('exercise_id', $exercise->id)->distinct()->pluck('workout_id');
            WorkoutSet::where('exercise_id', $exercise->id)->delete();
            DB::table('routine_exercise')->where('exercise_id', $exercise->id)->delete();
            $exercise->delete();

            // Entrenos que se quedaron sin ninguna serie
            $request->user()->workouts()->whereIn('id', $entrenos)->whereNotNull('finished_at')
                ->whereDoesntHave('sets')->delete();
        });

        return redirect('/app/gym/ejercicios')->with('aviso', "«{$exercise->name}» se eliminó.");
    }

    /** No se puede unir ni borrar un ejercicio del entreno en curso (el celular aún lo está usando). */
    private function enUso(Request $request, Exercise $exercise): ?string
    {
        $enCurso = $request->user()->workouts()->whereNull('finished_at')
            ->whereHas('sets', fn ($q) => $q->where('exercise_id', $exercise->id))->exists();

        return $enCurso ? 'Este ejercicio está en tu entreno en curso. Termínalo primero.' : null;
    }

    private function esSuyo(Request $request, Exercise $exercise): void
    {
        abort_unless($exercise->user_id === $request->user()->id, 404);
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
