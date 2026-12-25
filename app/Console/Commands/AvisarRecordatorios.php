<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Support\Push;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * Manda la notificación de los recordatorios que ya llegaron a su hora (corre cada minuto
 * con el programador de Laravel). Cada fecha se avisa una sola vez; los que se pasaron hace
 * mucho (p. ej. el servidor estuvo apagado) no se avisan tarde.
 */
#[Signature('recordatorios:avisar')]
#[Description('Envía las notificaciones de los recordatorios que llegaron a su hora')]
class AvisarRecordatorios extends Command
{
    /** Hasta cuánto tarde todavía vale la pena avisar. */
    public const TOLERANCIA_MINUTOS = 90;

    public function handle(): int
    {
        $ahora = now();
        $enviados = 0;

        Task::query()
            ->where('done', false)
            ->whereNotNull('due_at')
            // Margen amplio en la consulta (los de todo el día se avisan a las 8:00 de su día);
            // el momento exacto se revisa abajo
            ->whereBetween('due_at', [$ahora->copy()->subDays(2), $ahora->copy()->addDay()])
            ->whereHas('user', fn ($q) => $q->where('aviso_recordatorios', true)->whereHas('pushSubscriptions'))
            ->with('user')
            ->chunkById(200, function ($tareas) use ($ahora, &$enviados) {
                foreach ($tareas as $t) {
                    $momento = $t->momentoAviso();
                    if ($t->yaAvisado() || ! $momento || $momento->gt($ahora)) {
                        continue;
                    }
                    // Se marca antes de enviar: si el envío falla, no se reintenta cada minuto
                    $t->forceFill(['notified_for' => $t->due_at])->saveQuietly();
                    if ($momento->lt($ahora->copy()->subMinutes(self::TOLERANCIA_MINUTOS))) {
                        continue;
                    }
                    $enviados += Push::enviar($t->user, self::aviso($t)) > 0 ? 1 : 0;
                }
            });

        $this->info("Avisos enviados: {$enviados}");

        return self::SUCCESS;
    }

    /** Lo que muestra la notificación, con los botones "Hecho" y "En 10 min". */
    public static function aviso(Task $t): array
    {
        $cuando = $t->all_day ? 'Hoy' : 'Ahora · '.$t->vence()->format('g:i a');
        $nota = $t->notes ? ' — '.mb_strimwidth(preg_replace('/\s+/', ' ', $t->notes), 0, 90, '…') : '';
        $hasta = now()->addDays(3);

        return [
            'title' => ($t->important ? '★ ' : '').$t->title,
            'body' => $cuando.$nota,
            'tag' => 'rec-'.$t->id,
            'url' => '/app/recordatorios',
            // Con tono: la notificación se queda en pantalla y, si la app está abierta, suena el tono elegido
            'alarma' => $t->suena(),
            'actions' => [
                ['action' => 'hecho', 'title' => 'Hecho'],
                ['action' => 'posponer', 'title' => 'En 10 min'],
            ],
            'data' => [
                'hecho' => URL::temporarySignedRoute('avisos.hecho', $hasta, ['task' => $t->id], false),
                'posponer' => URL::temporarySignedRoute('avisos.posponer', $hasta, ['task' => $t->id, 'cuanto' => '10m'], false),
            ],
        ];
    }
}
