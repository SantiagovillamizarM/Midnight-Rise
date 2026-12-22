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
     * Cómo se hace un ejercicio de la biblioteca (por nombre, sin importar mayúsculas).
     *
     * @return array{pasos: list<string>, ojo: ?string}|null
     */
    public static function tecnica(string $nombre): ?array
    {
        $e = self::porNombre()[mb_strtolower(trim($nombre))] ?? null;

        return $e && ! empty($e['pasos']) ? ['pasos' => $e['pasos'], 'ojo' => $e['ojo'] ?? null] : null;
    }

    /** Equipo de un ejercicio de la biblioteca (barra, mancuernas, maquina…), o null si no está. */
    public static function equipo(string $nombre): ?string
    {
        return self::porNombre()[mb_strtolower(trim($nombre))]['equipo'] ?? null;
    }

    private static function porNombre(): array
    {
        static $mapa = null;

        return $mapa ??= collect(self::lista()['ejercicios'])->keyBy(fn ($e) => mb_strtolower(trim($e['nombre'])))->all();
    }

    /**
     * Lo que ve el selector: los ejercicios del usuario (marcados como suyos, con el músculo
     * que él les puso) más los de la biblioteca que aún no tiene. Ordenado por músculo y nombre.
     *
     * p y o: cómo se hace (pasos) y el error más común, si está en la biblioteca.
     *
     * @return list<array{n: string, m: string, e: ?string, t: bool, p?: list<string>, o?: string}>
     */
    public static function catalogo(User $user): array
    {
        $clave = fn (string $nombre) => mb_strtolower(trim($nombre));
        $biblioteca = collect(self::porNombre());
        $suyos = $user->exercises()->get(['name', 'muscle'])->keyBy(fn ($e) => $clave($e->name));

        $todos = $suyos->map(fn (Exercise $e, $k) => [
            'n' => $e->name,
            'm' => $e->muscle,
            'e' => $biblioteca[$k]['equipo'] ?? null,
            't' => true,
        ] + self::como($biblioteca[$k] ?? null))->union($biblioteca->map(fn ($e) => [
            'n' => $e['nombre'],
            'm' => $e['musculo'],
            'e' => $e['equipo'],
            't' => false,
        ] + self::como($e)));

        $orden = array_flip(array_keys(Exercise::MUSCULOS));

        return $todos->values()
            ->sortBy([fn ($a, $b) => ($orden[$a['m']] ?? 99) <=> ($orden[$b['m']] ?? 99), fn ($a, $b) => strcmp(Str::lower(Str::ascii($a['n'])), Str::lower(Str::ascii($b['n'])))])
            ->values()
            ->all();
    }

    private static function como(?array $e): array
    {
        return $e && ! empty($e['pasos']) ? ['p' => $e['pasos'], 'o' => $e['ojo'] ?? null] : [];
    }
}
