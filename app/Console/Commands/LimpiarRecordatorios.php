<?php

namespace App\Console\Commands;

use App\Models\Task;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Borra los recordatorios hechos que eran de una sola vez (sin repetir) cuando ya pasaron
 * 30 días desde que se completaron. Los que se repiten nunca quedan "hechos", así que no se tocan.
 * Lo ya completado sigue contando en el resumen y en las rachas (task_completions se queda).
 */
#[Signature('recordatorios:limpiar')]
#[Description('Borra los recordatorios de una sola vez completados hace más de 30 días')]
class LimpiarRecordatorios extends Command
{
    public const DIAS = 30;

    public function handle(): int
    {
        $limite = now()->subDays(self::DIAS);
        $borrados = 0;
        // Uno por uno (no en bloque) para que también se borren sus imágenes
        Task::query()
            ->where('done', true)
            ->whereNull('repeat')
            ->where(fn ($q) => $q->where('done_at', '<', $limite)
                ->orWhere(fn ($q) => $q->whereNull('done_at')->where('updated_at', '<', $limite)))
            ->lazyById()
            ->each(function (Task $t) use (&$borrados) {
                $t->delete();
                $borrados++;
            });

        $this->info("Recordatorios borrados: {$borrados}");

        return self::SUCCESS;
    }
}
