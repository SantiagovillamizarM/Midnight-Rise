<?php

namespace App\Console\Commands;

use App\Models\Routine;
use App\Support\Push;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Grupo de avisos "Gym": "Prepárate para entrenar" un rato antes de la hora de cada rutina
 * (los minutos los elige cada quien). Corre cada minuto con el programador de Laravel.
 * No avisa si ese día ya entrenó, ni si apagó el grupo.
 */
#[Signature('gym:avisar')]
#[Description('Avisa "prepárate para entrenar" antes de la hora de cada rutina')]
class AvisarGym extends Command
{
    public function handle(): int
    {
        $ahora = now();
        $enviados = 0;

        Routine::query()
            ->whereNotNull('hora')
            ->whereHas('user', fn ($q) => $q->where('aviso_gym', true)->whereHas('pushSubscriptions'))
            ->with('user')
            ->chunkById(200, function ($rutinas) use ($ahora, &$enviados) {
                foreach ($rutinas as $r) {
                    $u = $r->user;
                    if ($u->routine_group_id && (int) $r->routine_group_id !== (int) $u->routine_group_id) {
                        continue; // es de un grupo que no está activo
                    }
                    $toca = $r->avisoPendiente($ahora, $u->aviso_gym_min ?: 30);
                    if (! $toca) {
                        continue;
                    }
                    // Se marca antes de enviar: un día se avisa una sola vez
                    $r->forceFill(['notified_on' => $toca['fecha']])->saveQuietly();

                    $inicioDelDia = $toca['inicio']->copy()->startOfDay();
                    if ($u->workouts()->where('started_at', '>=', $inicioDelDia)->exists()) {
                        continue; // ese día ya entrenó (o está entrenando)
                    }
                    $enviados += Push::enviar($u, self::aviso($r, $toca['inicio'], $ahora)) > 0 ? 1 : 0;
                }
            });

        $this->info("Avisos del gym enviados: {$enviados}");

        return self::SUCCESS;
    }

    public static function aviso(Routine $r, Carbon $inicio, Carbon $ahora): array
    {
        $faltan = max(1, (int) round($ahora->diffInMinutes($inicio, true)));
        $hora = $r->horaTexto();

        return [
            'title' => 'Prepárate para entrenar',
            'body' => "{$r->name} a las {$hora} (en {$faltan} min). Come algo ligero, toma agua y alista tu ropa.",
            'tag' => 'gym-'.$r->id,
            'grupo' => 'gym',
            'url' => '/app/gym',
            'alarma' => false,
            'actions' => [['action' => 'abrir', 'title' => 'Ver la rutina']],
        ];
    }
}
