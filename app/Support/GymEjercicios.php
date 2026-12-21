<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Biblioteca de ejercicios para elegir (resources/data/gym-ejercicios.json).
 * No se guardan en la base de datos: cuando alguien elige uno, se crea en su cuenta
 * como cualquier ejercicio escrito a mano (RoutineController::ejercicio).
 */
class GymEjercicios
{
    public const ARCHIVO = 'data/gym-ejercicios.json';

    private static ?array $lista = null;

    public static function lista(): array
    {
        return self::$lista ??= json_decode(file_get_contents(resource_path(self::ARCHIVO)), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Lo que ve el selector: los ejercicios del usuario (marcados como suyos, con el músculo
     * que él les puso) más los de la biblioteca que aún no tiene. Ordenado por músculo y nombre.
     *
     * @return list<array{n: string, m: string, e: ?string, t: bool}>
     */
    public static function catalogo(User $user): array
    {
        $clave = fn (string $nombre) => mb_strtolower(trim($nombre));
        $biblioteca = collect(self::lista()['ejercicios'])->keyBy(fn ($e) => $clave($e['nombre']));
        $suyos = $user->exercises()->get(['name', 'muscle'])->keyBy(fn ($e) => $clave($e->name));

        $todos = $suyos->map(fn (Exercise $e, $k) => [
            'n' => $e->name,
            'm' => $e->muscle,
            'e' => $biblioteca[$k]['equipo'] ?? null,
            't' => true,
        ])->union($biblioteca->map(fn ($e) => [
            'n' => $e['nombre'],
            'm' => $e['musculo'],
            'e' => $e['equipo'],
            't' => false,
        ]));

        $orden = array_flip(array_keys(Exercise::MUSCULOS));

        return $todos->values()
            ->sortBy([fn ($a, $b) => ($orden[$a['m']] ?? 99) <=> ($orden[$b['m']] ?? 99), fn ($a, $b) => strcmp(Str::lower(Str::ascii($a['n'])), Str::lower(Str::ascii($b['n'])))])
            ->values()
            ->all();
    }
}
