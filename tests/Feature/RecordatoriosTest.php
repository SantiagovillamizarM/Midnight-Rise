<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RecordatoriosTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function crear(User $u, array $datos): array
    {
        return $this->actingAs($u)->withCookie('tz', 'America/Bogota')
            ->postJson('/api/tasks', $datos)->assertCreated()->json();
    }

    public function test_guarda_fecha_y_hora_en_la_zona_del_usuario(): void
    {
        $u = User::factory()->create();
        $t = $this->crear($u, ['title' => 'Médico', 'fecha' => '2026-12-22', 'hora' => '20:30', 'notes' => 'Llevar exámenes', 'important' => true]);

        $this->assertSame(['2026-12-22', '20:30', 'Llevar exámenes', true], [$t['fecha'], $t['hora'], $t['notes'], $t['important']]);
        // 20:30 en Bogotá (UTC-5) son las 01:30 del día siguiente en UTC
        $this->assertSame('2026-12-23 01:30:00', Task::find($t['id'])->due_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_sin_hora_es_de_todo_el_dia_y_hora_sola_es_para_hoy(): void
    {
        Carbon::setTestNow('2026-12-21 15:00:00'); // 10:00 en Bogotá
        $u = User::factory()->create();

        $dia = $this->crear($u, ['title' => 'Pagar', 'fecha' => '2026-12-24']);
        $this->assertSame(['2026-12-24', null], [$dia['fecha'], $dia['hora']]);

        $hora = $this->crear($u, ['title' => 'Llamar', 'hora' => '18:00']);
        $this->assertSame(['2026-12-21', '18:00'], [$hora['fecha'], $hora['hora']]);
    }

    public function test_valida_fecha_hora_y_repetir(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/api/tasks', ['title' => 'X', 'fecha' => '21/12/2026', 'hora' => '25:00', 'repeat' => 'cada rato'])
            ->assertUnprocessable()->assertJsonValidationErrors(['fecha', 'hora', 'repeat']);
    }

    public function test_completar_uno_que_se_repite_lo_pasa_a_la_proxima_fecha(): void
    {
        Carbon::setTestNow('2026-12-21 15:00:00');
        $u = User::factory()->create();
        $t = $this->crear($u, ['title' => 'Tomar vitaminas', 'fecha' => '2026-12-21', 'hora' => '08:00', 'repeat' => 'diario']);

        $this->actingAs($u)->patchJson("/api/tasks/{$t['id']}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('repetido', true)
            ->assertJsonPath('done', false)
            ->assertJsonPath('fecha', '2026-12-22')
            ->assertJsonPath('hora', '08:00');
    }

    public function test_cada_tipo_de_repeticion(): void
    {
        $ahora = Carbon::parse('2026-12-18 12:00', 'America/Bogota'); // viernes
        $casos = [
            ['diario', '2026-12-18', '2026-12-19'],
            ['laborables', '2026-12-18', '2026-12-21'], // del viernes al lunes
            ['semanal', '2026-12-18', '2026-12-25'],
            ['mensual', '2026-01-31', '2026-12-31'], // atrasado: salta hasta después de hoy
            ['mensual', '2026-12-31', '2027-01-31'], // aún no llega: la siguiente a esa
            ['anual', '2024-02-29', '2027-02-28'],
        ];
        foreach ($casos as [$repetir, $desde, $esperado]) {
            $t = new Task(['repeat' => $repetir]);
            $t->ponerFecha($desde, null, 'America/Bogota');
            $this->assertSame($esperado, $t->siguiente($ahora)->setTimezone('America/Bogota')->toDateString(), "$repetir desde $desde");
        }
    }

    public function test_cada_mes_el_31_vuelve_al_31_despues_de_febrero(): void
    {
        Carbon::setTestNow('2027-01-31 15:00:00');
        $u = User::factory()->create();
        $t = $this->crear($u, ['title' => 'Arriendo', 'fecha' => '2027-01-31', 'repeat' => 'mensual']);

        Carbon::setTestNow('2027-02-01 15:00:00');
        $this->actingAs($u)->patchJson("/api/tasks/{$t['id']}", ['done' => true])->assertJsonPath('fecha', '2027-02-28');
        Carbon::setTestNow('2027-03-01 15:00:00');
        $this->actingAs($u)->patchJson("/api/tasks/{$t['id']}", ['done' => true])->assertJsonPath('fecha', '2027-03-31');
    }

    public function test_un_dia_entero_no_vence_hasta_que_termina(): void
    {
        $t = new Task;
        $t->ponerFecha('2026-12-21', null, 'America/Bogota');
        $this->assertFalse($t->vencido(Carbon::parse('2026-12-21 23:59', 'America/Bogota')));
        $this->assertTrue($t->vencido(Carbon::parse('2026-12-22 00:01', 'America/Bogota')));

        $t->ponerFecha('2026-12-21', '09:00', 'America/Bogota');
        $this->assertTrue($t->vencido(Carbon::parse('2026-12-21 09:01', 'America/Bogota')));
    }

    public function test_completar_uno_normal_guarda_cuando_y_quitar_la_fecha_quita_repetir(): void
    {
        $u = User::factory()->create();
        $t = $this->crear($u, ['title' => 'Comprar', 'fecha' => '2026-12-22', 'repeat' => 'semanal']);

        $this->actingAs($u)->patchJson("/api/tasks/{$t['id']}", ['fecha' => null])
            ->assertOk()->assertJsonPath('fecha', null)->assertJsonPath('repeat', null);

        $r = $this->actingAs($u)->patchJson("/api/tasks/{$t['id']}", ['done' => true])->assertOk()->json();
        $this->assertTrue($r['done']);
        $this->assertNotNull($r['done_at']);
    }

    public function test_el_inicio_muestra_primero_los_vencidos(): void
    {
        Carbon::setTestNow('2026-12-21 15:00:00');
        $u = User::factory()->create();
        $this->crear($u, ['title' => 'Sin fecha']);
        $this->crear($u, ['title' => 'Para el viernes', 'fecha' => '2026-12-25']);
        $this->crear($u, ['title' => 'Se me pasó', 'fecha' => '2026-12-19']);

        $this->actingAs($u)->get('/app')->assertOk()
            ->assertSeeInOrder(['Se me pasó', 'Para el viernes', 'Sin fecha'])
            ->assertSee('1 vencido');
    }
}
