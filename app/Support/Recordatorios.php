<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Resumen de los recordatorios: completados por día (esta semana) y racha de días. */
class Recordatorios
{
    /** Anota que se completó (lo llama Task::completar). */
    public static function anotar(Task $t): void
    {
        DB::table('task_completions')->insert(['user_id' => $t->user_id, 'task_id' => $t->id, 'completed_at' => now()]);
    }

    /** "Deshacer" justo después de completar: borra la última anotación de ese recordatorio. */
    public static function desanotar(Task $t): void
    {
        $id = DB::table('task_completions')->where('task_id', $t->id)
            ->where('completed_at', '>=', now()->subMinutes(15))->max('id');
        if ($id) {
            DB::table('task_completions')->where('id', $id)->delete();
        }
    }

    /**
     * @return array{semana: list<array{fecha: string, dia: string, n: int}>, racha: int}
     *   semana: los últimos 7 días (hasta hoy). racha: días seguidos con algo completado
     *   SIN contar hoy (la pantalla le suma hoy cuando completa el primero).
     */
    public static function resumen(User $user, ?Carbon $ahora = null): array
    {
        $zona = Zona::actual();
        $hoy = ($ahora ?? now())->copy()->setTimezone($zona)->startOfDay();

        // Hasta 120 días atrás alcanza para la racha
        $dias = DB::table('task_completions')->where('user_id', $user->id)
            ->where('completed_at', '>=', $hoy->copy()->subDays(120)->utc())
            ->pluck('completed_at')
            ->map(fn ($c) => Carbon::parse($c, 'UTC')->setTimezone($zona)->toDateString())
            ->countBy();

        $semana = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $hoy->copy()->subDays($i);
            $semana[] = ['fecha' => $d->toDateString(), 'dia' => mb_strtoupper(mb_substr($d->locale('es')->minDayName, 0, 1)), 'n' => (int) ($dias[$d->toDateString()] ?? 0)];
        }

        $racha = 0;
        for ($d = $hoy->copy()->subDay(); isset($dias[$d->toDateString()]); $d->subDay()) {
            $racha++;
        }

        return ['semana' => $semana, 'racha' => $racha];
    }
}
