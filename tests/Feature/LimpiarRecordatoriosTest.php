<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Los recordatorios de una sola vez, ya hechos, se borran a los 30 días. */
class LimpiarRecordatoriosTest extends TestCase
{
    use RefreshDatabase;

    public function test_borra_solo_los_de_una_vez_hechos_hace_mas_de_30_dias(): void
    {
        $u = User::factory()->create();
        $viejo = $u->tasks()->create(['title' => 'Viejo', 'done' => true, 'done_at' => now()->subDays(31)]);
        $reciente = $u->tasks()->create(['title' => 'Reciente', 'done' => true, 'done_at' => now()->subDays(29)]);
        $pendiente = $u->tasks()->create(['title' => 'Pendiente', 'done' => false]);
        $rutina = $u->tasks()->create(['title' => 'Rutina', 'done' => true, 'done_at' => now()->subDays(40), 'repeat' => 'diario', 'due_at' => now()]);
        DB::table('task_completions')->insert(['user_id' => $u->id, 'task_id' => $viejo->id, 'completed_at' => now()->subDays(31)]);

        $this->artisan('recordatorios:limpiar')->expectsOutputToContain('Recordatorios borrados: 1')->assertSuccessful();

        $this->assertModelMissing($viejo);
        $this->assertModelExists($reciente);
        $this->assertModelExists($pendiente);
        $this->assertModelExists($rutina);
        // Lo completado sigue contando en el resumen y las rachas
        $this->assertSame(1, DB::table('task_completions')->where('user_id', $u->id)->count());
    }

    public function test_esta_programado_cada_dia(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('recordatorios:limpiar');
    }
}
