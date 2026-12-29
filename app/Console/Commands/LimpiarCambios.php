<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Olvida los cambios subidos hace más de 30 días (ver App\Http\Middleware\CambioUnico): ya nadie los va a repetir. */
#[Signature('cambios:limpiar')]
#[Description('Borra el registro de cambios subidos hace más de 30 días')]
class LimpiarCambios extends Command
{
    public const DIAS = 30;

    public function handle(): int
    {
        $n = DB::table('cambios_subidos')->where('created_at', '<', now()->subDays(self::DIAS))->delete();
        $this->info("Cambios olvidados: {$n}");

        return self::SUCCESS;
    }
}
