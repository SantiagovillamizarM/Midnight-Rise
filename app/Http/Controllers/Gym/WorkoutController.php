<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Workout;
use App\Models\WorkoutSet;
use App\Support\Gym;
use App\Support\GymAlertas;
use App\Support\GymDescanso;
use App\Support\GymProgresion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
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

        if ($user->workouts()->whereNull('finished_at')->exists()) {
            return redirect('/app/gym/en-vivo');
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
                    'superset' => $i > 0 && $ejercicio->pivot->superset,
                ] + GymDescanso::columna($ejercicio->pivot->rest));
            }
        }

        // Malos hábitos que se ven desde antes de empezar (sin descanso, mismo músculo seguido…)
        return redirect('/app/gym/en-vivo')->with('alertas', GymAlertas::alEmpezar($workout));
    }

    /** Resumen de un entreno terminado. El que sigue en curso se ve en /app/gym/en-vivo. */
    public function show(Request $request, Workout $workout): View|RedirectResponse
    {
        $this->esSuyo($request, $workout);

        if ($workout->enCurso()) {
            session()->reflash();

            return redirect('/app/gym/en-vivo');
        }

        $workout->load('sets.exercise');

        return view('app.gym.resumen', [
            'actual' => 'gym',
            'entreno' => $workout,
            'records' => Gym::records($workout),
            'recien' => $request->boolean('listo'),
            'alertas' => session('alertas', []),
        ]);
    }

    /**
     * Entreno en vivo. La página funciona sin internet: el service worker la guarda y el JS
     * trabaja sobre la copia del entreno que vive en el celular (public/js/gym-sync.js).
     * Aquí van el entreno en curso según el servidor (si hay) y lo necesario para anotar
     * cualquier ejercicio sin conexión (catálogo y lo de la vez pasada).
     */
    public function vivo(Request $request): View
    {
        $user = $request->user();
        $enCurso = $user->workouts()->whereNull('finished_at')->latest('started_at')->with('sets.exercise')->first();
        $anteriores = Gym::anteriores($user);

        return view('app.gym.entreno', [
            'actual' => 'gym',
            'datos' => [
                'generado' => now()->getTimestamp(),
                'servidor' => $enCurso ? $this->estado($enCurso) : null,
                'anteriores' => (object) $anteriores,
                'sugerencias' => (object) GymProgresion::todas($user, $anteriores),
                'notas' => (object) Gym::notasAnteriores($user),
                'catalogo' => $user->exercises()->orderBy('name')->get(['id', 'name', 'muscle', 'note']),
                'musculos' => Exercise::MUSCULOS,
                'alertas' => session('alertas', []),
            ],
        ]);
    }

    /**
     * Recibe el entreno completo tal como está en el celular y deja el servidor igual.
     * Se puede llamar las veces que sea con lo mismo (reintentos sin señal) sin duplicar nada:
     * el entreno se reconoce por su uuid y cada serie por su uid.
     */
    public function sincronizar(Request $request): JsonResponse
    {
        $user = $request->user();
        $d = $request->validate([
            'uuid' => ['required', 'uuid'],
            'rutina' => ['nullable', 'integer'],
            'nombre' => ['required', 'string', 'max:80'],
            'inicio' => ['required', 'date'],
            'fin' => ['nullable', 'date'],
            'descartado' => ['sometimes', 'boolean'],
            'ir' => ['sometimes', 'boolean'],
            'nota' => ['nullable', 'string', 'max:1000'],
            'ejercicios' => ['sometimes', 'array', 'max:60'],
            'ejercicios.*.id' => ['nullable', 'integer'],
            'ejercicios.*.nombre' => ['required', 'string', 'max:80'],
            'ejercicios.*.musculo' => ['nullable', Rule::in(array_keys(Exercise::MUSCULOS))],
            'ejercicios.*.posicion' => ['required', 'integer', 'min:0', 'max:1000', 'distinct'],
            'ejercicios.*.nota' => ['nullable', 'string', 'max:500'],
            'ejercicios.*.superserie' => ['sometimes', 'boolean'],
            'ejercicios.*.descanso' => ['sometimes', 'nullable', 'integer', 'between:5,'.GymDescanso::MAXIMO],
            'ejercicios.*.fija' => ['sometimes', 'nullable', 'string', 'max:300'],
            'ejercicios.*.series' => ['sometimes', 'array', 'max:60'],
            'ejercicios.*.series.*.uid' => ['required', 'string', 'max:40', 'distinct'],
            'ejercicios.*.series.*.peso' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'ejercicios.*.series.*.reps' => ['nullable', 'integer', 'min:0', 'max:500'],
            'ejercicios.*.series.*.objetivo' => ['nullable', 'string', 'max:10'],
            'ejercicios.*.series.*.hecha' => ['required', 'boolean'],
            'ejercicios.*.series.*.calentamiento' => ['sometimes', 'boolean'],
            'ejercicios.*.series.*.rir' => ['nullable', 'integer', 'min:0', 'max:5'],
            'ejercicios.*.series.*.hecha_en' => ['nullable', 'date'],
        ]);
        $ir = $d['ir'] ?? false;

        $workout = Workout::where('uuid', $d['uuid'])->first();
        abort_if($workout && $workout->user_id !== $user->id, 404);

        if ($d['descartado'] ?? false) {
            $workout?->delete();

            return response()->json(['descartado' => true, 'url' => '/app/gym']);
        }

        // Ya estaba terminado: es un reintento de algo que ya llegó
        if ($workout && ! $workout->enCurso()) {
            return response()->json($this->respuesta($workout, [], []));
        }

        // Las horas vienen del celular: nunca en el futuro ni antes de empezar
        $ahora = now();
        $hora = function (?string $f, ?Carbon $desde = null) use ($ahora): ?Carbon {
            if ($f === null) {
                return null;
            }
            $t = Carbon::parse($f)->utc();
            if ($t->gt($ahora)) {
                $t = $ahora->copy();
            }

            return $desde && $t->lt($desde) ? $desde->copy() : $t;
        };

        $nuevo = ! $workout;
        if ($nuevo) {
            $rutina = isset($d['rutina']) ? $user->routines()->find($d['rutina']) : null;
            $workout = new Workout([
                'name' => $d['nombre'],
                'routine_id' => $rutina?->id,
                'started_at' => $hora($d['inicio']),
            ]);
            $workout->uuid = $d['uuid'];
            $workout->user()->associate($user);
            $workout->save();
        }
        $workout->setRelation('user', $user);

        // Series: se crean o actualizan por uid; las que ya no están en el celular se borran
        $existentes = $workout->sets()->get()->keyBy('uid');
        $vistas = [];
        $recienHechas = [];
        $ids = [];
        $notas = [];
        // Superseries: el primero (por posición) no va junto con nadie
        $primera = collect($d['ejercicios'] ?? [])->min('posicion');
        foreach ($d['ejercicios'] ?? [] as $e) {
            $junto = ($e['superserie'] ?? false) && $e['posicion'] !== $primera;
            $ejercicio = (! empty($e['id']) ? $user->exercises()->find($e['id']) : null)
                ?? RoutineController::ejercicio($user, $e['nombre'], $e['musculo'] ?? null);
            $ids[$e['posicion']] = $ejercicio->id;
            if (($nota = self::texto($e['nota'] ?? null)) !== null) {
                $notas[(string) $e['posicion']] = $nota;
            }
            // La nota fija solo viene si la cambió en el celular
            if (array_key_exists('fija', $e) && $ejercicio->note !== self::texto($e['fija'])) {
                $ejercicio->update(['note' => self::texto($e['fija'])]);
            }

            foreach ($e['series'] ?? [] as $s) {
                $serie = $existentes[$s['uid']] ?? new WorkoutSet(['uid' => $s['uid']]);
                $eraHecha = $serie->exists && $serie->done;
                $serie->fill([
                    'exercise_id' => $ejercicio->id,
                    'position' => $e['posicion'],
                    'weight' => $s['peso'] === null ? null : round((float) $s['peso'], 2),
                    'reps' => $s['reps'],
                    'target' => $s['objetivo'] ?? null,
                    'done' => $s['hecha'],
                    'warmup' => $s['calentamiento'] ?? false,
                    'superset' => $junto,
                    'rir' => ($s['calentamiento'] ?? false) ? null : ($s['rir'] ?? null),
                    'done_at' => $s['hecha'] ? ($hora($s['hecha_en'] ?? null, $workout->started_at) ?? $serie->done_at ?? $ahora) : null,
                ] + (array_key_exists('descanso', $e) ? GymDescanso::columna($e['descanso']) : [])); // una app sin actualizar no lo manda
                $serie->uid = $s['uid'];
                $serie->setRelation('workout', $workout);
                $workout->sets()->save($serie);
                $vistas[] = $s['uid'];
                if ($serie->done && ! $eraHecha) {
                    $recienHechas[] = $serie;
                }
            }
        }
        $workout->sets()->whereNotIn('uid', $vistas)->delete();
        $workout->forceFill(['note' => self::texto($d['nota'] ?? null), 'exercise_notes' => $notas ?: null]);
        if ($workout->isDirty()) {
            $workout->save();
        }

        // Malos hábitos: al empezar (si el entreno es nuevo) y por cada serie que se marcó
        $alertas = $nuevo ? GymAlertas::alEmpezar($workout) : [];
        foreach (collect($recienHechas)->sortBy('done_at') as $serie) {
            array_push($alertas, ...GymAlertas::alMarcarSerie($serie->load('exercise')));
        }

        if (empty($d['fin'])) {
            $workout->touch();

            return response()->json($this->respuesta($workout, $alertas, $ids));
        }

        // Terminar: se guardan solo las series hechas
        $this->superseriesSinHuecos($workout);
        $workout->sets()->where('done', false)->delete();
        if (! $workout->sets()->exists()) {
            $workout->delete();
            if ($ir) {
                session()->flash('aviso', 'Entreno descartado: no marcaste ninguna serie.');
            }

            return response()->json(['terminado' => true, 'url' => '/app/gym', 'alertas' => []]);
        }

        $workout->forceFill(['finished_at' => $hora($d['fin'], $workout->started_at)])->save();
        $alertas = [...$alertas, ...GymAlertas::alTerminar($workout)];
        if ($ir) {
            session()->flash('alertas', $alertas); // para el resumen, que es lo siguiente que se abre
        }

        return response()->json($this->respuesta($workout, $alertas, $ids));
    }

    /** Token CSRF nuevo para el celular (si la página guardada sin internet tenía uno viejo). */
    public function token(): JsonResponse
    {
        return response()->json(['token' => csrf_token()]);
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

    /** El entreno en el mismo formato que la copia del celular. */
    private function estado(Workout $workout): array
    {
        return [
            'uuid' => $workout->uuid,
            'id' => $workout->id,
            'rutina' => $workout->routine_id,
            'nombre' => $workout->name,
            'inicio' => $workout->started_at->toIso8601String(),
            'revision' => $workout->updated_at->getTimestamp(),
            'nota' => $workout->note,
            'ejercicios' => $workout->sets->groupBy('position')->map(fn ($series, $posicion) => [
                'id' => $series->first()->exercise_id,
                'nombre' => $series->first()->exercise->name,
                'musculo' => $series->first()->exercise->muscle,
                'posicion' => (int) $posicion,
                'nota' => $workout->notaDe((int) $posicion),
                'superserie' => (bool) $series->first()->superset,
                'descanso' => $series->max('rest'),
                'series' => $series->map(fn (WorkoutSet $s) => [
                    'uid' => $s->uid,
                    'peso' => $s->weight,
                    'reps' => $s->reps,
                    'objetivo' => $s->target,
                    'hecha' => $s->done,
                    'calentamiento' => $s->warmup,
                    'rir' => $s->rir,
                    'hecha_en' => $s->done_at?->toIso8601String(),
                ])->values(),
            ])->values(),
        ];
    }

    /** Lo que recibe el celular después de sincronizar. */
    private function respuesta(Workout $workout, array $alertas, array $ids): array
    {
        $terminado = ! $workout->enCurso();

        return [
            'id' => $workout->id,
            'revision' => $workout->updated_at->getTimestamp(),
            'terminado' => $terminado,
            'url' => $terminado ? "/app/gym/entrenos/{$workout->id}?listo=1" : null,
            'ejercicios' => (object) $ids, // posición => id (para los ejercicios nuevos que se crearon aquí)
            'alertas' => $alertas,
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

    /**
     * Antes de borrar los ejercicios que quedaron sin ninguna serie hecha: si se va el
     * primero de una superserie, el que seguía no debe quedar unido al ejercicio de antes.
     */
    private function superseriesSinHuecos(Workout $workout): void
    {
        $porPosicion = $workout->sets()->get()->groupBy('position')->sortKeys();
        $cadena = true; // ¿desde el último que queda, todo ha ido unido?
        $hayAnterior = false;
        foreach ($porPosicion as $pos => $series) {
            $junto = (bool) $series->first()->superset;
            $queda = $series->contains('done', true);
            if ($queda) {
                $debe = $hayAnterior && $junto && $cadena;
                if ($debe !== $junto) {
                    $workout->sets()->where('position', $pos)->update(['superset' => $debe]);
                }
                $hayAnterior = true;
                $cadena = true;
            } else {
                $cadena = $cadena && $junto;
            }
        }
    }

    /** Texto de una nota sin espacios de más; vacía = sin nota. */
    public static function texto(?string $t): ?string
    {
        $lineas = array_map(fn ($l) => trim(preg_replace('/[ \t]+/', ' ', $l)), explode("\n", str_replace("\r", '', (string) $t)));
        $t = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lineas)));

        return $t === '' ? null : $t;
    }

    private function esSuyo(Request $request, Workout $workout): void
    {
        abort_unless($workout->user_id === $request->user()->id, 404);
    }
}
