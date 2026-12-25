<?php

namespace Tests\Feature;

use App\Console\Commands\AvisarRecordatorios;
use App\Models\Routine;
use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GymAvisosTest extends TestCase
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

    private function conAvisos(array $extra = []): User
    {
        $u = User::factory()->create($extra);
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.ejemplo.com/'.$u->id, 'p256dh' => 'clave', 'auth' => 'auth']);

        return $u;
    }

    /** Ahora (hora de Bogotá). El 2027-01-04 es lunes. */
    private function a(string $cuando): void
    {
        Carbon::setTestNow(Carbon::parse($cuando, 'America/Bogota')->utc());
    }

    private function rutina(User $u, array $dias = [1], ?string $hora = '18:00'): Routine
    {
        return $u->routines()->create(['name' => 'Pierna', 'days' => $dias, 'hora' => $hora, 'timezone' => 'America/Bogota']);
    }

    private function avisos(): array
    {
        return array_values(array_filter(Push::$fingidos, fn ($a) => ($a[1]['grupo'] ?? null) === 'gym'));
    }

    public function test_avisa_media_hora_antes_una_sola_vez(): void
    {
        $u = $this->conAvisos();
        $this->rutina($u);

        $this->a('2027-01-04 17:29');
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());

        $this->a('2027-01-04 17:30');
        $this->artisan('gym:avisar');
        $this->assertCount(1, $this->avisos());
        $aviso = $this->avisos()[0][1];
        $this->assertSame('Prepárate para entrenar', $aviso['title']);
        $this->assertStringContainsString('Pierna a las 6:00 p. m. (en 30 min)', $aviso['body']);
        $this->assertFalse($aviso['alarma']);

        $this->a('2027-01-04 17:35');
        $this->artisan('gym:avisar');
        $this->assertCount(1, $this->avisos());
    }

    public function test_respeta_los_minutos_elegidos_y_los_dias(): void
    {
        $u = $this->conAvisos(['aviso_gym_min' => 10]);
        $this->rutina($u, [2]); // martes

        $this->a('2027-01-04 17:50'); // lunes: no toca
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());

        $this->a('2027-01-05 17:45');
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());
        $this->a('2027-01-05 17:50');
        $this->artisan('gym:avisar');
        $this->assertCount(1, $this->avisos());
    }

    public function test_no_avisa_tarde_si_el_servidor_se_atraso(): void
    {
        $u = $this->conAvisos();
        $this->rutina($u);

        $this->a('2027-01-04 17:46');
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());
    }

    public function test_entreno_despues_de_medianoche_se_avisa_el_dia_anterior(): void
    {
        $u = $this->conAvisos();
        $this->rutina($u, [2], '00:15'); // martes 00:15

        $this->a('2027-01-04 23:45'); // lunes
        $this->artisan('gym:avisar');
        $this->assertCount(1, $this->avisos());
    }

    public function test_grupo_gym_apagado_no_avisa(): void
    {
        $u = $this->conAvisos(['aviso_gym' => false]);
        $this->rutina($u);

        $this->a('2027-01-04 17:30');
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());
    }

    public function test_si_ya_entreno_ese_dia_no_avisa(): void
    {
        $u = $this->conAvisos();
        $r = $this->rutina($u);
        $u->workouts()->create(['name' => 'Mañana', 'started_at' => Carbon::parse('2027-01-04 07:00', 'America/Bogota')->utc(), 'finished_at' => Carbon::parse('2027-01-04 08:00', 'America/Bogota')->utc()]);

        $this->a('2027-01-04 17:30');
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());
        $this->assertSame('2027-01-04', $r->fresh()->notified_on);
    }

    public function test_sin_hora_o_sin_dias_no_avisa(): void
    {
        $u = $this->conAvisos();
        $this->rutina($u, [1], null);
        $this->rutina($u, [], '18:00');

        $this->a('2027-01-04 17:30');
        $this->artisan('gym:avisar');
        $this->assertCount(0, $this->avisos());
    }

    public function test_la_rutina_guarda_la_hora(): void
    {
        $u = User::factory()->create();
        $datos = [
            'nombre' => 'Empuje', 'dias' => [1, 4], 'hora' => '06:30',
            'ejercicios' => [['nombre' => 'Press banca', 'musculo' => 'pecho', 'series' => 3, 'reps' => '8-12']],
        ];

        $this->actingAs($u)->withUnencryptedCookie('tz', 'America/Mexico_City')->post('/app/gym/rutinas', $datos)->assertRedirect('/app/gym');
        $r = $u->routines()->first();
        $this->assertSame('06:30', $r->hora);
        $this->assertSame('America/Mexico_City', $r->timezone);
        $this->assertSame('6:30 a. m.', $r->horaTexto());

        $this->actingAs($u)->get('/app/gym')->assertSee('a las 6:30 a. m.');
        $this->actingAs($u)->get("/app/gym/rutinas/{$r->id}")->assertSee('value="06:30"', false)->assertSee('30 min antes');

        $this->actingAs($u)->put("/app/gym/rutinas/{$r->id}", ['hora' => '25:00'] + $datos)->assertSessionHasErrors('hora');
        // Quitar la hora
        $this->actingAs($u)->put("/app/gym/rutinas/{$r->id}", ['hora' => null] + $datos)->assertRedirect('/app/gym');
        $this->assertNull($r->fresh()->hora);
    }

    public function test_activar_y_apagar_los_grupos(): void
    {
        $u = User::factory()->create();

        $this->actingAs($u)->patchJson('/api/tono', ['gym' => false, 'gym_min' => 45, 'recordatorios' => false])
            ->assertOk()->assertJson(['grupos' => ['gym' => false, 'gym_min' => 45, 'recordatorios' => false]]);
        $this->assertFalse($u->fresh()->aviso_gym);

        $this->actingAs($u)->patchJson('/api/tono', ['gym_min' => 7])->assertStatus(422);
    }

    public function test_grupo_recordatorios_apagado_no_avisa(): void
    {
        $u = $this->conAvisos(['aviso_recordatorios' => false]);
        $u->tasks()->create(['title' => 'Algo', 'due_at' => now()->subMinute()]);

        $this->artisan(AvisarRecordatorios::class);
        $this->assertCount(0, Push::$fingidos);

        $u->update(['aviso_recordatorios' => true]);
        $u->tasks()->update(['notified_for' => null]);
        $this->artisan(AvisarRecordatorios::class);
        $this->assertCount(1, Push::$fingidos);
    }

    public function test_la_pagina_de_recordatorios_lista_las_rutinas_con_hora(): void
    {
        $u = User::factory()->create();
        $this->rutina($u, [1, 3], '18:00');

        $this->actingAs($u)->get('/app/recordatorios')->assertOk()->assertSee('"rutinas":[{"nombre":"Pierna"', false)->assertSee('"hora":"6:00 p. m."', false);
    }
}
