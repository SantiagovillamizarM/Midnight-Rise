<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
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
        $this->guardar($request, $request->user()->routines()->make());

        return redirect('/app/gym')->with('aviso', 'Rutina creada.');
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

        return redirect('/app/gym')->with('aviso', 'Rutina guardada.');
    }

    public function destroy(Request $request, Routine $routine): RedirectResponse
    {
        $this->esSuya($request, $routine);
        $routine->delete();

        return redirect('/app/gym')->with('aviso', 'Rutina eliminada. Tus entrenos anteriores siguen en el historial.');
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
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'dias' => ['nullable', 'array'],
            'dias.*' => ['integer', 'between:1,7'],
            'hora' => ['nullable', 'date_format:H:i'],
            'ejercicios' => ['required', 'array', 'min:1', 'max:30'],
            'ejercicios.*.nombre' => ['required', 'string', 'max:80'],
            'ejercicios.*.musculo' => ['nullable', Rule::in(array_keys(Exercise::MUSCULOS))],
            'ejercicios.*.series' => ['required', 'integer', 'between:1,10'],
            'ejercicios.*.reps' => ['required', 'string', 'regex:/^\d{1,3}(-\d{1,3})?$/'],
            'ejercicios.*.superserie' => ['nullable', 'boolean'],
        ], [
            'nombre.required' => 'Ponle un nombre a la rutina.',
            'hora.*' => 'Revisa la hora de entrenar.',
            'ejercicios.required' => 'Agrega al menos un ejercicio.',
            'ejercicios.min' => 'Agrega al menos un ejercicio.',
            'ejercicios.*.nombre.required' => 'Cada ejercicio necesita un nombre.',
            'ejercicios.*.series.between' => 'Las series van de 1 a 10.',
            'ejercicios.*.reps.regex' => 'Las repeticiones van como número (10) o rango (8-12).',
        ]);

        DB::transaction(function () use ($request, $routine, $datos) {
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
            $routine->save();

            $routine->exercises()->detach();

            foreach (array_values($datos['ejercicios']) as $i => $fila) {
                $ejercicio = self::ejercicio($request->user(), $fila['nombre'], $fila['musculo'] ?? null);
                $routine->exercises()->attach($ejercicio->id, [
                    'position' => $i,
                    'sets' => (int) $fila['series'],
                    'reps' => $fila['reps'],
                    'superset' => $i > 0 && ! empty($fila['superserie']),
                ]);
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
