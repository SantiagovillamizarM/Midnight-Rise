<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Racha del gym, por semanas (lunes a domingo, en la hora del usuario): cuántas semanas
 * seguidas cumplió su meta de días entrenados. Los días de descanso no la rompen; solo
 * una semana que termina sin llegar a la meta.
 */
class GymRacha
{
    /** Meta de días por semana: la que eligió o, si no, los días de sus rutinas (o 3). */
    public static function meta(User $user): int
    {
        if ($user->gym_goal) {
            return (int) $user->gym_goal;
        }
        $dias = $user->rutinasActivas()->pluck('days')->flatten()->unique()->count();

        return $dias >= 1 && $dias <= 7 ? $dias : 3;
    }

    /**
     * Días (Y-m-d, hora del usuario) en que terminó al menos un entreno.
     *
     * @return Collection<int, string>
     */
    public static function dias(User $user, ?Carbon $desde = null): Collection
    {
        return $user->workouts()->whereNotNull('finished_at')
            ->when($desde, fn ($q) => $q->where('started_at', '>=', $desde->copy()->utc()))
            ->pluck('started_at')
            ->map(fn ($f) => Zona::local(Carbon::parse($f))->format('Y-m-d'))
            ->unique()->sort()->values();
    }

    /**
     * @return array{actual: int, mejor: int, meta: int, semana: int, faltan: int, cumplida: bool, entrenoHoy: bool, quedan: int, enRiesgo: bool, perdida: bool}
     */
    public static function calcular(User $user): array
    {
        $meta = self::meta($user);
        $hoy = Zona::ahora();
        $estaSemana = $hoy->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');

        // Días entrenados por semana (clave: el lunes de esa semana)
        $dias = self::dias($user, $hoy->copy()->subYears(2));
        $porDia = $dias->contains($hoy->format('Y-m-d'));
        $porSemana = $dias
            ->countBy(fn ($d) => Carbon::parse($d)->startOfWeek(Carbon::MONDAY)->format('Y-m-d'));

        $diasSemana = $porSemana[$estaSemana] ?? 0;
        $cumplida = $diasSemana >= $meta;

        // Racha actual: esta semana suma si ya cumplió; si no, aún está en juego y no la rompe
        $actual = $cumplida ? 1 : 0;
        $lunes = $hoy->copy()->startOfWeek(Carbon::MONDAY)->subWeek();
        while (($porSemana[$lunes->format('Y-m-d')] ?? 0) >= $meta) {
            $actual++;
            $lunes->subWeek();
        }

        // Mejor racha (de las semanas ya cerradas o cumplidas)
        $mejor = 0;
        $seguidas = 0;
        if ($porSemana->isNotEmpty()) {
            $lunes = Carbon::parse($porSemana->keys()->min());
            while ($lunes->format('Y-m-d') <= $estaSemana) {
                $seguidas = ($porSemana[$lunes->format('Y-m-d')] ?? 0) >= $meta ? $seguidas + 1 : 0;
                $mejor = max($mejor, $seguidas);
                $lunes->addWeek();
            }
        }
        $mejor = max($mejor, $actual);

        // ¿Le alcanzan los días que quedan de la semana para cumplir? (hoy cuenta si aún no entrena)
        $faltan = max(0, $meta - $diasSemana);
        $entrenoHoy = $porDia;
        $quedan = 7 - $hoy->dayOfWeekIso + ($entrenoHoy ? 0 : 1);

        return [
            'actual' => $actual,
            'mejor' => $mejor,
            'meta' => $meta,
            'semana' => $diasSemana,
            'faltan' => $faltan,
            'cumplida' => $cumplida,
            'entrenoHoy' => $entrenoHoy,
            'quedan' => $quedan,
            'enRiesgo' => $faltan > 0 && $faltan === $quedan,   // tiene que entrenar todos los días que quedan
            'perdida' => $faltan > $quedan,                     // esta semana ya no alcanza
        ];
    }
}
