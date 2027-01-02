<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\RoutineGroup;
use App\Support\GymGrupos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Grupos de rutinas: crear, renombrar, activar (solo uno a la vez) y eliminar. */
class RoutineGroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $nombre = $this->nombre($request);
        $user = $request->user();
        self::cabe($user);
        $grupo = DB::transaction(fn () => GymGrupos::crear($user, $nombre));

        return redirect("/app/gym?grupo={$grupo->id}")->with('aviso', "Grupo «{$grupo->name}» listo. Agrégale sus rutinas.");
    }

    public function update(Request $request, int $grupo): RedirectResponse
    {
        $g = $this->suyo($request, $grupo);
        $g->update(['name' => $this->nombre($request, $g)]);

        return redirect("/app/gym?grupo={$g->id}")->with('aviso', 'Grupo guardado.');
    }

    public function activar(Request $request, int $grupo): RedirectResponse
    {
        $g = $this->suyo($request, $grupo);
        GymGrupos::activar($request->user(), $g->id);

        return redirect('/app/gym')->with('aviso', "«{$g->name}» está activo.");
    }

    /** Se va con sus rutinas. Siempre queda al menos uno. */
    public function destroy(Request $request, int $grupo): RedirectResponse
    {
        $g = $this->suyo($request, $grupo);
        $user = $request->user();
        $otro = $user->routineGroups()->whereKeyNot($g->id)->orderBy('id')->first();
        if (! $otro) {
            throw ValidationException::withMessages(['grupo' => 'Es tu único grupo. Puedes eliminar sus rutinas o cambiarle el nombre.']);
        }

        DB::transaction(function () use ($user, $g, $otro) {
            $user->routines()->where('routine_group_id', $g->id)->delete();
            if ((int) $user->routine_group_id === $g->id) {
                GymGrupos::activar($user, $otro->id);
            }
            $g->delete();
        });

        return redirect('/app/gym')->with('aviso', "Grupo «{$g->name}» eliminado. Tus entrenos anteriores siguen en el historial.");
    }

    public static function cabe($user): void
    {
        if ($user->routineGroups()->count() >= RoutineGroup::MAXIMO) {
            throw ValidationException::withMessages(['nombre' => 'Puedes tener hasta '.RoutineGroup::MAXIMO.' grupos.']);
        }
    }

    private function nombre(Request $request, ?RoutineGroup $g = null): string
    {
        abort_unless(GymGrupos::listo(), 503);
        $nombre = trim(preg_replace('/\s+/u', ' ', $request->validate(['nombre' => ['required', 'string', 'max:40']], [
            'nombre.required' => 'Ponle un nombre al grupo.', 'nombre.max' => 'El nombre va hasta 40 letras.',
        ])['nombre']));
        $repetido = $request->user()->routineGroups()->when($g, fn ($q) => $q->whereKeyNot($g->id))->get()
            ->contains(fn ($x) => mb_strtolower($x->name) === mb_strtolower($nombre));
        if ($repetido) {
            throw ValidationException::withMessages(['nombre' => 'Ya tienes un grupo con ese nombre.']);
        }

        return $nombre;
    }

    private function suyo(Request $request, int $id): RoutineGroup
    {
        abort_unless(GymGrupos::listo(), 503);

        return $request->user()->routineGroups()->findOrFail($id);
    }
}
