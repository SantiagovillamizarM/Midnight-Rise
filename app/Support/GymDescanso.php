<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/** Descanso de cada ejercicio (segundos). Sin valor se usa el tiempo de siempre, que se recuerda en el dispositivo. */
class GymDescanso
{
    public const MAXIMO = 600;

    /** Tiempos para elegir. Los mismos de public/js/gym-leer.js (DESCANSOS). */
    public const OPCIONES = [15, 30, 45, 60, 75, 90, 105, 120, 150, 180, 210, 240, 300];

    private static bool $listo = false;

    /** ¿Ya se corrió la migración? Mientras tanto el gym sigue funcionando, sin guardar descansos. */
    public static function listo(): bool
    {
        return self::$listo = self::$listo || (Schema::hasColumn('workout_sets', 'rest') && Schema::hasColumn('routine_exercise', 'rest'));
    }

    /** ['rest' => 60], o nada si falta la migración. */
    public static function columna(mixed $segundos): array
    {
        return self::listo() ? ['rest' => $segundos ? max(5, min(self::MAXIMO, (int) $segundos)) : null] : [];
    }

    /** 45 → "45 s" · 60 → "1 min" · 90 → "1:30 min" */
    public static function texto(int $s): string
    {
        return $s < 60 ? "$s s" : intdiv($s, 60).($s % 60 ? ':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) : '').' min';
    }

    /** Opciones del selector, con el valor guardado aunque no sea de los de siempre. */
    public static function opciones(?int $actual = null): array
    {
        $l = self::OPCIONES;
        if ($actual && ! in_array($actual, $l, true)) {
            $l[] = $actual;
            sort($l);
        }

        return $l;
    }
}
