<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Comidas;
use App\Support\Push;
use App\Support\Zona;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * "Toma agua": cada N horas dentro de la franja que eligió la persona, solo si va
 * atrasada con sus vasos (si ya va al día, no molesta). Corre cada minuto.
 */
#[Signature('agua:avisar')]
#[Description('Recuerda tomar agua a quien va atrasado con su meta de vasos')]
class AvisarAgua extends Command
{
    public function handle(): int
    {
        $ahora = now();
        $enviados = 0;

        User::query()->where('aviso_agua', true)->whereHas('pushSubscriptions')
            ->chunkById(200, function ($users) use ($ahora, &$enviados) {
                foreach ($users as $u) {
                    $aviso = self::aviso($u, $ahora);
                    if (! $aviso) {
                        continue;
                    }
                    $u->forceFill(['aviso_agua_at' => $ahora])->saveQuietly();
                    $enviados += Push::enviar($u, $aviso) > 0 ? 1 : 0;
                }
            });

        $this->info("Avisos de agua enviados: {$enviados}");

        return self::SUCCESS;
    }

    /** El aviso que le toca ahora, o null. */
    public static function aviso(User $u, Carbon $ahora): ?array
    {
        $zona = in_array($u->nut_timezone, timezone_identifiers_list(), true) ? $u->nut_timezone : Zona::POR_DEFECTO;
        $local = $ahora->copy()->setTimezone($zona);
        $desde = (int) $u->aviso_agua_desde;
        $hasta = (int) $u->aviso_agua_hasta;
        $minuto = $local->hour * 60 + $local->minute;
        if ($minuto < $desde * 60 || $minuto >= $hasta * 60) {
            return null;
        }
        // Cada N horas (con 2 min de margen por si el programador se retrasa)
        if ($u->aviso_agua_at && $u->aviso_agua_at->gt($ahora->copy()->subMinutes($u->aviso_agua_horas * 60 - 2))) {
            return null;
        }
        $meta = Comidas::meta($u)['agua'];
        $lleva = (int) ($u->waterDays()->whereDate('date', $local->toDateString())->value('glasses') ?? 0);
        $deberia = (int) floor($meta * ($minuto - $desde * 60) / (($hasta - $desde) * 60));
        if ($lleva >= $meta || $lleva >= $deberia) {
            return null;
        }
        $faltan = $meta - $lleva;

        return [
            'title' => 'Toma agua 💧',
            'body' => $lleva ? "Llevas {$lleva} de {$meta} vasos hoy. Te faltan {$faltan}: un vaso ahora te ayuda." : "Hoy no has anotado agua. Tu meta son {$meta} vasos: empieza con uno.",
            'tag' => 'agua',
            'url' => '/app/alimentacion',
        ];
    }
}
