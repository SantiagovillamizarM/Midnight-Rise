<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Support\Push;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Manda la notificación de los eventos del calendario que tienen aviso (corre cada minuto).
 * Cada repetición se avisa una sola vez; si el aviso se pasó hace mucho, no se manda tarde.
 */
#[Signature('calendario:avisar')]
#[Description('Envía las notificaciones de los eventos del calendario')]
class AvisarCalendario extends Command
{
    public const TOLERANCIA_MINUTOS = 90;

    public function handle(): int
    {
        $ahora = now();
        $desde = $ahora->copy()->subDays(2)->toDateString();
        $hasta = $ahora->copy()->addDays(3)->toDateString();
        $enviados = 0;

        Event::query()
            ->whereNotNull('remind_minutes')
            ->where('start_date', '<=', $hasta)
            ->where(fn ($q) => $q->whereNotNull('repeat')->orWhere('start_date', '>=', $desde))
            ->whereHas('user', fn ($q) => $q->where('aviso_recordatorios', true)->whereHas('pushSubscriptions'))
            ->with('user')
            ->chunkById(200, function ($eventos) use ($ahora, $desde, $hasta, &$enviados) {
                foreach ($eventos as $e) {
                    // La repetición más reciente cuyo aviso ya llegó
                    $toca = null;
                    foreach ($e->ocurrencias($desde, $hasta) as $f) {
                        if ($f < $e->start_date->toDateString()) {
                            continue;
                        }
                        $m = $e->momentoAviso($f);
                        if ($m && $m->lte($ahora)) {
                            $toca = [$f, $m];
                        }
                    }
                    if (! $toca) {
                        continue;
                    }
                    [$fecha, $momento] = $toca;
                    $inicio = $e->inicio($fecha)->utc();
                    if ($e->notified_for && $e->notified_for->equalTo($inicio)) {
                        continue;
                    }
                    $e->forceFill(['notified_for' => $inicio])->saveQuietly();
                    if ($momento->lt($ahora->copy()->subMinutes(self::TOLERANCIA_MINUTOS))) {
                        continue;
                    }
                    $enviados += Push::enviar($e->user, self::aviso($e, $fecha)) > 0 ? 1 : 0;
                }
            });

        $this->info("Avisos enviados: {$enviados}");

        return self::SUCCESS;
    }

    public static function aviso(Event $e, string $fecha): array
    {
        return [
            'title' => ($e->important ? '★ ' : '').$e->title,
            'body' => $e->textoAviso($fecha),
            'tag' => "ev-{$e->id}-{$fecha}",
            'url' => '/app/calendario',
            'alarma' => $e->alarm,
            'importante' => $e->important,
            'tipo' => 'evento',
        ];
    }
}
