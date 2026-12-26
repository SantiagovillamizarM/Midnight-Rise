<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CalendarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Push::fingir();
    }

    protected function tearDown(): void
    {
        Push::$fingidos = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_la_pagina_abre(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/calendario')->assertOk()->assertSee('Calendario');
    }

    public function test_crear_editar_y_borrar_eventos(): void
    {
        $this->actingAs(User::factory()->create());

        $e = $this->postJson('/api/eventos', [
            'title' => ' Cita médica ', 'inicio' => '2027-03-10', 'hora' => '15:00', 'hora_fin' => '16:30',
            'location' => 'Clínica', 'color' => 'verde', 'aviso' => 30, 'importante' => true,
        ])->assertCreated()->json();
        $this->assertSame(['Cita médica', false, '15:00', '16:30', '2027-03-10', 30, true],
            [$e['title'], $e['todo_dia'], $e['hora'], $e['hora_fin'], $e['fin'], $e['aviso'], $e['importante']]);

        // Sin hora: de todo el día
        $this->patchJson("/api/eventos/{$e['id']}", ['title' => 'Viaje', 'inicio' => '2027-03-10', 'fin' => '2027-03-12'])
            ->assertOk()->assertJson(['todo_dia' => true, 'hora' => null, 'fin' => '2027-03-12']);

        $this->deleteJson("/api/eventos/{$e['id']}")->assertOk();
        $this->assertDatabaseCount('events', 0);
    }

    public function test_validaciones(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/eventos', ['title' => '', 'inicio' => '2027-03-10'])->assertJsonValidationErrors('title');
        $this->postJson('/api/eventos', ['title' => 'X', 'inicio' => '2027-03-10', 'fin' => '2027-03-09'])->assertJsonValidationErrors('fin');
        $this->postJson('/api/eventos', ['title' => 'X', 'inicio' => '2027-03-10', 'hora' => '15:00', 'hora_fin' => '14:00'])->assertJsonValidationErrors('hora_fin');
        $this->postJson('/api/eventos', ['title' => 'X', 'inicio' => '2027-03-10', 'color' => 'neon'])->assertJsonValidationErrors('color');
        $this->postJson('/api/eventos', ['title' => 'X', 'inicio' => '2027-03-10', 'aviso' => 7])->assertJsonValidationErrors('aviso');
        // Varios días: la hora de fin puede ser "antes" si termina otro día
        $this->postJson('/api/eventos', ['title' => 'Turno', 'inicio' => '2027-03-10', 'fin' => '2027-03-11', 'hora' => '22:00', 'hora_fin' => '06:00'])->assertCreated();
    }

    public function test_no_se_tocan_los_eventos_ajenos(): void
    {
        $ajeno = User::factory()->create()->events()->create(['title' => 'Secreto', 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'all_day' => true]);
        $this->actingAs(User::factory()->create());

        $this->patchJson("/api/eventos/{$ajeno->id}", ['title' => 'Mío', 'inicio' => '2027-03-10'])->assertNotFound();
        $this->deleteJson("/api/eventos/{$ajeno->id}")->assertNotFound();
        $this->getJson('/api/calendario?desde=2027-03-01&hasta=2027-03-31')->assertJsonCount(0, 'eventos');
    }

    public function test_repeticiones(): void
    {
        $u = User::factory()->create();
        $mk = fn (array $a) => $u->events()->create($a + ['title' => 'X', 'all_day' => true]);

        $semanal = $mk(['start_date' => '2027-03-01', 'end_date' => '2027-03-01', 'repeat' => 'semanal']); // lunes
        $this->assertSame(['2027-03-01', '2027-03-08', '2027-03-15', '2027-03-22', '2027-03-29'], $semanal->ocurrencias('2027-03-01', '2027-03-31'));

        // El 31: solo en los meses que lo tienen
        $mensual = $mk(['start_date' => '2027-01-31', 'end_date' => '2027-01-31', 'repeat' => 'mensual']);
        $this->assertSame(['2027-01-31', '2027-03-31'], $mensual->ocurrencias('2027-01-01', '2027-04-30'));

        // Hasta una fecha
        $diario = $mk(['start_date' => '2027-03-01', 'end_date' => '2027-03-01', 'repeat' => 'diario', 'repeat_until' => '2027-03-03']);
        $this->assertSame(['2027-03-01', '2027-03-02', '2027-03-03'], $diario->ocurrencias('2027-02-20', '2027-03-31'));

        // Un viaje que empezó antes del rango también aparece
        $viaje = $mk(['start_date' => '2027-02-27', 'end_date' => '2027-03-02']);
        $this->assertSame(['2027-02-27'], $viaje->ocurrencias('2027-03-01', '2027-03-31'));
        $this->assertSame([], $viaje->ocurrencias('2027-03-03', '2027-03-31'));
    }

    public function test_datos_junta_eventos_recordatorios_y_gym(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-01 12:00', 'America/Bogota'));
        $u = User::factory()->create();
        $this->actingAs($u);
        $u->events()->create(['title' => 'Clase', 'start_date' => '2027-03-02', 'end_date' => '2027-03-02', 'start_time' => '18:00', 'repeat' => 'semanal']);
        $this->postJson('/api/tasks', ['title' => 'Pagar luz', 'fecha' => '2027-03-05', 'hora' => '09:00'])->assertCreated();
        $u->routines()->create(['name' => 'Pierna', 'days' => [3], 'hora' => '07:00']); // miércoles
        $u->workouts()->create(['name' => 'Pecho', 'started_at' => Carbon::parse('2027-03-01 08:00', 'America/Bogota'), 'finished_at' => Carbon::parse('2027-03-01 09:00', 'America/Bogota')]);

        $j = $this->getJson('/api/calendario?desde=2027-03-01&hasta=2027-03-14')->assertOk()->json();
        $this->assertSame(['2027-03-02', '2027-03-09'], array_column($j['eventos'], 'fecha'));
        $this->assertSame(['Pagar luz'], array_column($j['recordatorios'], 'title'));
        $this->assertSame([['hecho', '2027-03-01'], ['plan', '2027-03-03'], ['plan', '2027-03-10']],
            array_map(fn ($g) => [$g['tipo'], $g['fecha']], $j['gym']));

        $this->getJson('/api/calendario?desde=2027-03-01&hasta=2027-08-01')->assertStatus(422);
    }

    public function test_avisa_una_vez_a_su_momento(): void
    {
        $u = User::factory()->create();
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.ejemplo.com/1', 'p256dh' => 'clave', 'auth' => 'auth']);
        $e = $u->events()->create(['title' => 'Reunión', 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'start_time' => '15:00',
            'remind_minutes' => 15, 'location' => 'Oficina', 'timezone' => 'America/Bogota', 'important' => true]);

        Carbon::setTestNow(Carbon::parse('2027-03-10 14:40', 'America/Bogota'));
        $this->artisan('calendario:avisar')->assertSuccessful();
        $this->assertCount(0, Push::$fingidos);

        Carbon::setTestNow(Carbon::parse('2027-03-10 14:45', 'America/Bogota'));
        $this->artisan('calendario:avisar');
        $this->artisan('calendario:avisar');
        $this->assertCount(1, Push::$fingidos);
        $aviso = Push::$fingidos[0][1];
        $this->assertSame(['★ Reunión', 'En 15 min · 3:00 p. m. · Oficina', true], [$aviso['title'], $aviso['body'], $aviso['importante']]);

        // La app abierta también lo ve en /api/calendario/alarmas
        $this->actingAs($u)->getJson('/api/calendario/alarmas')->assertOk()->assertJsonPath('0.clave', "ev-{$e->id}-2027-03-10");
    }

    public function test_los_que_se_repiten_avisan_cada_vez(): void
    {
        $u = User::factory()->create();
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.ejemplo.com/1', 'p256dh' => 'clave', 'auth' => 'auth']);
        $u->events()->create(['title' => 'Cumple', 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'all_day' => true,
            'repeat' => 'diario', 'remind_minutes' => 0, 'timezone' => 'America/Bogota']);

        foreach (['2027-03-10 08:00', '2027-03-11 08:01'] as $t) {
            Carbon::setTestNow(Carbon::parse($t, 'America/Bogota'));
            $this->artisan('calendario:avisar');
        }
        $this->assertCount(2, Push::$fingidos);
        $this->assertSame('Hoy · todo el día', Push::$fingidos[1][1]['body']);
    }
}
