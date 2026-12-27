<?php

namespace App\Console\Commands;

use App\Http\Controllers\DineroController;
use App\Models\RecurringPayment;
use App\Support\Dinero;
use App\Support\Push;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Pagos fijos: avisa unos días antes (a las 9 a. m. de la persona) y anota solos los
 * automáticos el día que tocan. Corre cada minuto.
 */
#[Signature('dinero:avisar')]
#[Description('Avisa los pagos fijos que se acercan y anota los automáticos')]
class AvisarDinero extends Command
{
    public function handle(): int
    {
        $ahora = now();
        $avisos = 0;
        $anotados = 0;

        RecurringPayment::query()
            ->where(fn ($q) => $q->whereNotNull('remind_days')->orWhere('auto', true))
            ->where('next_date', '<=', $ahora->copy()->addDays(8)->toDateString())
            ->with('user')
            ->chunkById(200, function ($fijos) use ($ahora, &$avisos, &$anotados) {
                foreach ($fijos as $f) {
                    $u = $f->user;
                    // 1) Aviso
                    if ($aviso = self::aviso($f, $ahora)) {
                        $f->forceFill(['notified_for' => $f->next_date->toDateString()])->saveQuietly();
                        if ($u->pushSubscriptions()->exists()) {
                            $avisos += Push::enviar($u, $aviso) > 0 ? 1 : 0;
                        }
                    }
                    // 2) Los automáticos se anotan el día que tocan, desde la hora del aviso (y se ponen al día si quedaron atrás)
                    for ($i = 0; $f->auto && $i < 12 && self::toca($f, $ahora); $i++) {
                        DineroController::registrarFijo($f, $f->next_date->toDateString());
                        $f->refresh();
                        $anotados++;
                    }
                }
            });

        $this->info("Avisos de pagos enviados: {$avisos} · anotados solos: {$anotados}");

        return self::SUCCESS;
    }

    private static function toca(RecurringPayment $f, Carbon $ahora): bool
    {
        $local = $ahora->copy()->setTimezone($f->zona());
        $hoy = $local->toDateString();
        $fecha = $f->next_date->toDateString();

        return $fecha < $hoy || ($fecha === $hoy && $local->hour >= RecurringPayment::HORA_AVISO);
    }

    /** El aviso que toca ahora, o null. */
    public static function aviso(RecurringPayment $f, Carbon $ahora): ?array
    {
        $momento = $f->momentoAviso();
        if (! $momento || $ahora->lt($momento) || $f->notified_for?->toDateString() === $f->next_date->toDateString()) {
            return null;
        }
        $local = $ahora->copy()->setTimezone($f->zona())->startOfDay();
        $dias = (int) $local->diffInDays(Carbon::parse($f->next_date->toDateString(), $f->zona()), false);
        if ($dias < 0) {
            return null; // ya pasó
        }
        $cuando = match ($dias) {
            0 => 'Hoy',
            1 => 'Mañana',
            default => 'En '.$dias.' días ('.$f->next_date->locale('es')->translatedFormat('l j').')',
        };
        $monto = Dinero::formato($f->amount, $f->user->money_currency ?: 'COP');
        $ingreso = $f->type === 'ingreso';

        return [
            'title' => $ingreso ? "Te llega: {$f->name}" : "Pago: {$f->name}",
            'body' => "{$cuando} · {$monto}".($f->auto ? ' · se anota solo' : ($ingreso ? '' : ' · márcalo como pagado en Dinero')),
            'tag' => "pago-{$f->id}",
            'url' => '/app/dinero',
        ];
    }
}
