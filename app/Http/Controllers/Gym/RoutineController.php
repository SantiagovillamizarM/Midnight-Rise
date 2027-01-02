<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use App\Support\GymDescanso;
use App\Support\GymGrupos;
use App\Support\Zona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Crear, editar y borrar rutinas. */
class RoutineController extends Controller
{
    public function create(Request $request): View
    {
        return $this->formulario($request->user(), new Routine);
    }

    public function store(Request $request): RedirectResponse
    {
        $rutina = $request->user()->routines()->make();
        $this->guardar($request, $rutina);

        return redirect($this->volver($rutina->routine_group_id))->with('aviso', 'Rutina creada.');
    }

    /** Pegar una rutina escrita como texto: la lee el navegador (public/js/gym-leer.js). */
    public function pegar(): View
    {
        return view('app.gym.pegar', ['actual' => 'gym']);
    }

    /** Crea de una vez las rutinas que salieron del texto: todas o ninguna. */
    public function storeVarias(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'rutinas' => ['required', 'array', 'min:1', 'max:14'],
            'grupo' => ['nullable', 'string', 'max:20'],
            'grupo_nuevo' => ['exclude_unless:grupo,nuevo', 'required', 'string', 'max:40'],
            'reemplazar' => ['nullable', 'boolean'],
        ] + $this->reglas('rutinas.*.'), [
            'rutinas.required' => 'No hay ninguna rutina para crear.',
            'rutinas.max' => 'Se pueden crear hasta 14 rutinas a la vez.',
            'grupo_nuevo.required' => 'Ponle un nombre al grupo nuevo.',
        ] + $this->mensajes('rutinas.*.'));
        $user = $request->user();
        $rutinas = $d['rutinas'];

        [$grupo, $borradas] = DB::transaction(function () use ($user, $rutinas, $d) {
            if (($d['grupo'] ?? null) === 'nuevo' && GymGrupos::listo()) {
                RoutineGroupController::cabe($user);
                $grupo = GymGrupos::crear($user, $d['grupo_nuevo']);
            } else {
                $grupo = GymGrupos::para($user, $d['grupo'] ?? null);
            }
            $borradas = empty($d['reemplazar']) ? 0 : $user->routines()->when($grupo, fn ($q) => $q->where('routine_group_id', $grupo->id))->delete();
            foreach ($rutinas as $datos) {
                $this->escribir($user, $user->routines()->make(), ['grupo' => $grupo?->id] + $datos);
            }

            return [$grupo, $borradas];
        });
        $n = count($rutinas);

        return redirect($this->volver($grupo?->id))->with('aviso', ($n === 1 ? 'Rutina creada' : "{$n} rutinas creadas").match ($borradas) {
            0 => '.', 1 => ' y 1 anterior eliminada.', default => " y {$borradas} anteriores eliminadas.",
        });
    }

    /** Elimina varias de una vez. Los entrenos hechos con ellas se quedan. */
    public function destroyVarias(Request $request): RedirectResponse
    {
        $n = $request->user()->routines()->whereKey($this->ids($request))->delete();

        return redirect($this->volver($request->input('grupo')))->with('aviso', $n === 1 ? 'Rutina eliminada.' : "{$n} rutinas eliminadas.");
    }

    public function mover(Request $request): RedirectResponse
    {
        abort_unless(GymGrupos::listo(), 503);
        $ids = $this->ids($request);
        $grupo = $request->user()->routineGroups()->findOrFail($request->integer('grupo'));
        $n = $request->user()->routines()->whereKey($ids)->update(['routine_group_id' => $grupo->id]);

        return redirect($this->volver($grupo->id))->with('aviso', ($n === 1 ? 'Rutina movida' : "{$n} rutinas movidas")." a «{$grupo->name}».");
    }

    private function ids(Request $request): array
    {
        return $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']], ['ids.*' => 'Elige al menos una rutina.'])['ids'];
    }

    /** Al gym, con el grupo abierto si no es el activo. */
    private function volver(mixed $grupo): string
    {
        return $grupo && (int) $grupo !== (int) request()->user()->routine_group_id ? '/app/gym?grupo='.(int) $grupo : '/app/gym';
    }

    public function edit(Request $request, Routine $routine): View
    {
        $this->esSuya($request, $routine);

        return $this->formulario($request->user(), $routine->load('exercises'));
    }

    public function update(Request $request, Routine $routine): RedirectResponse
    {
        $this->esSuya($request, $routine);
        $this->guardar($request, $routine);

        return redirect($this->volver($routine->routine_group_id))->with('aviso', 'Rutina guardada.');
    }

    public function destroy(Request $request, Routine $routine): RedirectResponse
    {
        $this->esSuya($request, $routine);
        $routine->delete();

        return redirect($this->volver($routine->routine_group_id))->with('aviso', 'Rutina eliminada. Tus entrenos anteriores siguen en el historial.');
    }

    private function formulario(User $user, Routine $routine): View
    {
        return view('app.gym.rutina', [
            'actual' => 'gym',
            'rutina' => $routine, // el catálogo de ejercicios lo pone el partial _selector
        ]);
    }

    private function guardar(Request $request, Routine $routine): void
    {
        $this->escribir($request->user(), $routine, $request->validate($this->reglas() + ['grupo' => ['nullable', 'integer']], $this->mensajes()));
    }

    /** $p: '' para una rutina, 'rutinas.*.' para varias. */
    private function reglas(string $p = ''): array
    {
        return [
            "{$p}nombre" => ['required', 'string', 'max:60'],
            "{$p}dias" => ['nullable', 'array'],
            "{$p}dias.*" => ['integer', 'between:1,7'],
            "{$p}hora" => ['nullable', 'date_format:H:i'],
            "{$p}ejercicios" => ['required', 'array', 'min:1', 'max:30'],
            "{$p}ejercicios.*.nombre" => ['required', 'string', 'max:80'],
            "{$p}ejercicios.*.musculo" => ['nullable', Rule::in(array_keys(Exercise::MUSCULOS))],
            "{$p}ejercicios.*.series" => ['required', 'integer', 'between:1,10'],
            "{$p}ejercicios.*.reps" => ['required', 'string', 'regex:/^\d{1,3}(-\d{1,3})?$/'],
            "{$p}ejercicios.*.superserie" => ['nullable', 'boolean'],
            "{$p}ejercicios.*.descanso" => ['nullable', 'integer', 'between:5,'.GymDescanso::MAXIMO],
        ];
    }

    private function mensajes(string $p = ''): array
    {
        return [
            "{$p}nombre.required" => 'Ponle un nombre a la rutina.',
            "{$p}hora.*" => 'Revisa la hora de entrenar.',
            "{$p}ejercicios.required" => 'Agrega al menos un ejercicio.',
            "{$p}ejercicios.min" => 'Agrega al menos un ejercicio.',
            "{$p}ejercicios.*.nombre.required" => 'Cada ejercicio necesita un nombre.',
            "{$p}ejercicios.*.series.between" => 'Las series van de 1 a 10.',
            "{$p}ejercicios.*.descanso.*" => 'El descanso va de 5 segundos a 10 minutos.',
            "{$p}ejercicios.*.reps.regex" => 'Las repeticiones van como número (10) o rango (8-12).',
        ];
    }

    private function escribir(User $user, Routine $routine, array $datos): void
    {
        DB::transaction(function () use ($user, $routine, $datos) {
            $routine->fill([
                'name' => trim($datos['nombre']),
                'days' => collect($datos['dias'] ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all(),
                'hora' => $datos['hora'] ?? null,
                // La hora es la de quien la guarda (para avisar a tiempo aunque el servidor esté en otra zona)
                'timezone' => Zona::actual(),
            ]);
            // Si cambió la hora o los días, se puede volver a avisar hoy
            if ($routine->isDirty(['hora', 'days'])) {
                $routine->notified_on = null;
            }
            if (GymGrupos::listo() && (! $routine->routine_group_id || ! empty($datos['grupo']))) {
                $routine->routine_group_id = GymGrupos::para($user, $datos['grupo'] ?? null)->id;
            }
            $routine->save();

            $routine->exercises()->detach();

            foreach (array_values($datos['ejercicios']) as $i => $fila) {
                $ejercicio = self::ejercicio($user, $fila['nombre'], $fila['musculo'] ?? null);
                $routine->exercises()->attach($ejercicio->id, [
                    'position' => $i,
                    'sets' => (int) $fila['series'],
                    'reps' => $fila['reps'],
                    'superset' => $i > 0 && ! empty($fila['superserie']),
                ] + GymDescanso::columna($fila['descanso'] ?? null));
            }
        });
    }

    /** Busca el ejercicio del usuario por nombre (sin importar mayúsculas) o lo crea. */
    public static function ejercicio(User $user, string $nombre, ?string $musculo): Exercise
    {
        $nombre = preg_replace('/\s+/u', ' ', trim($nombre));

        $ejercicio = $user->exercises()->get()->first(
            fn (Exercise $e) => mb_strtolower($e->name) === mb_strtolower($nombre)
        );

        if (! $ejercicio) {
            return $user->exercises()->create(['name' => $nombre, 'muscle' => $musculo ?: 'otro']);
        }

        // Si antes no tenía grupo muscular y ahora se eligió uno, se guarda
        if ($musculo && $ejercicio->muscle === 'otro' && $musculo !== 'otro') {
            $ejercicio->update(['muscle' => $musculo]);
        }

        return $ejercicio;
    }

    private function esSuya(Request $request, Routine $routine): void
    {
        abort_unless($routine->user_id === $request->user()->id, 404);
    }
}
