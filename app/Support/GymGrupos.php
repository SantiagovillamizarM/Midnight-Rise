<?php

namespace App\Support;

use App\Models\RoutineGroup;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos de rutinas (uno por gimnasio, por ejemplo). Solo uno está activo: sus rutinas son las que salen en
 * "Hoy toca", Inicio, el calendario, los avisos y la racha (User::rutinasActivas).
 */
class GymGrupos
{
    public const PRIMERO = 'Mi gym';

    private static bool $listo = false;

    /** ¿Ya se corrió la migración? Mientras tanto todo sigue como antes, sin grupos. */
    public static function listo(): bool
    {
        return self::$listo = self::$listo || Schema::hasColumn('users', 'routine_group_id');
    }

    /** @return Collection<int, RoutineGroup> */
    public static function lista(User $user): Collection
    {
        return self::listo() ? $user->routineGroups()->orderBy('id')->get() : collect();
    }

    /** El grupo pedido si es suyo; si no, el activo. Si todavía no tiene ninguno, le crea el primero. */
    public static function para(User $user, mixed $id = null): ?RoutineGroup
    {
        if (! self::listo()) {
            return null;
        }

        return ($id ? $user->routineGroups()->find((int) $id) : null)
            ?? ($user->routine_group_id ? $user->routineGroups()->find($user->routine_group_id) : null)
            ?? $user->routineGroups()->orderBy('id')->first()
            ?? self::crear($user, self::PRIMERO);
    }

    /** Crea un grupo, o devuelve el que ya se llama así. El primero queda activo y recibe las rutinas sueltas. */
    public static function crear(User $user, string $nombre): RoutineGroup
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre));
        $suyos = $user->routineGroups()->get();
        if ($ya = $suyos->first(fn ($g) => mb_strtolower($g->name) === mb_strtolower($nombre))) {
            return $ya;
        }
        // Tenía rutinas sueltas: se quedan en su propio grupo, no en el nuevo
        if ($suyos->isEmpty() && $nombre !== self::PRIMERO && $user->routines()->exists()) {
            self::crear($user, self::PRIMERO);
        }
        $grupo = $user->routineGroups()->create(['name' => $nombre]);
        if (! $user->routine_group_id) {
            $user->routines()->whereNull('routine_group_id')->update(['routine_group_id' => $grupo->id]);
            self::activar($user, $grupo->id);
        }

        return $grupo;
    }

    public static function activar(User $user, ?int $id): void
    {
        $user->forceFill(['routine_group_id' => $id])->save();
    }
}
