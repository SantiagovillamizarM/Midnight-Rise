<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\SportSession;
use App\Support\Deportes;
use App\Support\Push;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Avisa los partidos y sesiones de deporte agendados (corre cada minuto). Cada uno se avisa una vez. */
#[Signature('deporte:avisar')]
#[Description('Envía los avisos de los partidos y sesiones de deporte agendados')]
class AvisarDeporte extends Command
{
    public function handle(): int
    {
        $ahora = now();
        $enviados = 0;

        SportSession::query()
            ->where('planned', true)
            ->whereNotNull('remind_minutes')
            ->whereNull('notified_for')
            ->whereBetween('date', [$ahora->copy()->subDays(2)->toDateString(), $ahora->copy()->addDays(3)->toDateString()])
            ->whereHas('user', fn ($q) => $q->where('aviso_recordatorios', true)->whereHas('pushSubscriptions'))
            ->with('user')
            ->chunkById(200, function ($sesiones) use ($ahora, &$enviados) {
                foreach ($sesiones as $s) {
                    $m = $s->momentoAviso();
                    if (! $m || $m->gt($ahora)) {
                        continue;
                    }
                    $s->forceFill(['notified_for' => $s->inicio()->utc()])->saveQuietly();
                    if ($m->lt($ahora->copy()->subMinutes(AvisarCalendario::TOLERANCIA_MINUTOS))) {
                        continue;
                    }
                    $enviados += Push::enviar($s->user, self::aviso($s)) > 0 ? 1 : 0;
                }
            });

        $this->info("Avisos enviados: {$enviados}");

        return self::SUCCESS;
    }

    public static function aviso(SportSession $s): array
    {
        $deporte = Deportes::deportes($s->user)[$s->sport]['nombre'] ?? 'Deporte';
        $titulo = $s->title ?: ($s->is_match ? "Partido de {$deporte}".($s->opponent ? " vs {$s->opponent}" : '') : $deporte);
        $min = (int) $s->remind_minutes;
        $hora = $s->time ? Event::hora12($s->time) : null;
        $cuando = match (true) {
            ! $hora => $min >= 1440 ? 'Mañana' : 'Hoy',
            $min === 0 => 'Ahora · '.$hora,
            $min >= 1440 => 'Mañana · '.$hora,
            $min >= 60 => 'En '.intdiv($min, 60).' h · '.$hora,
            default => "En {$min} min · {$hora}",
        };

        return [
            'title' => $titulo,
            'body' => $cuando.($s->notes ? ' · '.mb_strimwidth($s->notes, 0, 80, '…') : ''),
            'tag' => "dep-{$s->id}",
            'url' => '/app/deporte',
            'alarma' => true,
            'tipo' => 'evento',
        ];
    }
}
