<?php

namespace Tests\Feature;

use App\Models\Routine;
use App\Models\User;
use App\Models\Workout;
use App\Support\GymDescanso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Descanso propio de cada ejercicio: se guarda en la rutina y llega al entreno en vivo. */
class GymDescansoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = User::factory()->create());
    }

    private function datos(mixed $descanso): array
    {
        return ['nombre' => 'Hombro', 'ejercicios' => [
            ['nombre' => 'Press militar', 'musculo' => 'hombro', 'series' => 2, 'reps' => '8-12', 'descanso' => $descanso],
            ['nombre' => 'Curl con barra', 'musculo' => 'brazo', 'series' => 1, 'reps' => '10', 'descanso' => ''],
        ]];
    }

    public function test_la_rutina_lo_guarda_y_el_entreno_lo_hereda(): void
    {
        $this->post('/app/gym/rutinas', $this->datos('60'))->assertRedirect('/app/gym')->assertSessionHasNoErrors();
        $r = Routine::first();
        $this->assertSame([60, null], $r->exercises->map(fn ($e) => $e->pivot->rest)->all());

        $this->get("/app/gym/rutinas/{$r->id}")->assertOk();
        $this->assertMatchesRegularExpression('/<option value="60"\s+selected/', $this->get("/app/gym/rutinas/{$r->id}")->getContent());
        $this->get('/app/gym')->assertOk()->assertViewHas('offline', fn ($o) => $o['rutinas'][0]['ejercicios'][0]['descanso'] === 60);

        $this->post('/app/gym/entrenos', ['rutina' => $r->id]);
        $this->assertSame([60, 60, null], Workout::first()->sets->pluck('rest')->all());
        $this->get('/app/gym/en-vivo')->assertViewHas('datos', fn ($d) => array_column($d['servidor']['ejercicios']->all(), 'descanso') === [60, null]);
    }

    public function test_rechaza_tiempos_imposibles(): void
    {
        foreach (['2', '601', 'mucho'] as $malo) {
            $this->post('/app/gym/rutinas', $this->datos($malo))->assertSessionHasErrors('ejercicios.0.descanso');
        }
        $this->assertSame(0, Routine::count());
    }

    public function test_sincronizar_lo_cambia_y_una_app_sin_actualizar_no_lo_borra(): void
    {
        $e = ['uuid' => (string) Str::uuid(), 'nombre' => 'X', 'inicio' => now()->subMinutes(5)->toIso8601String(), 'ejercicios' => [
            ['nombre' => 'Press militar', 'musculo' => 'hombro', 'posicion' => 0, 'descanso' => 75, 'series' => [['uid' => 'a', 'peso' => null, 'reps' => null, 'hecha' => false]]],
        ]];
        $this->putJson('/app/gym/sincronizar', $e)->assertOk();
        $this->assertSame(75, Workout::first()->sets()->first()->rest);

        unset($e['ejercicios'][0]['descanso']);
        $this->putJson('/app/gym/sincronizar', $e)->assertOk();
        $this->assertSame(75, Workout::first()->sets()->first()->rest);

        $e['ejercicios'][0]['descanso'] = null;
        $this->putJson('/app/gym/sincronizar', $e)->assertOk();
        $this->assertNull(Workout::first()->sets()->first()->rest);
    }

    public function test_textos(): void
    {
        $this->assertSame(['45 s', '1 min', '1:30 min', '10 min'], array_map(GymDescanso::texto(...), [45, 60, 90, 600]));
        $this->assertContains(100, GymDescanso::opciones(100));
    }

    /** El sitio se actualiza antes de correr la migración: el gym no se puede caer mientras tanto. */
    public function test_funciona_aunque_falte_la_migracion(): void
    {
        $listo = new \ReflectionProperty(GymDescanso::class, 'listo');
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2027_01_21_000000_add_rest_to_gym.php']);
        $listo->setValue(null, false);
        try {
            $this->assertFalse(GymDescanso::listo());
            $this->post('/app/gym/rutinas', $this->datos('60'))->assertRedirect('/app/gym')->assertSessionHasNoErrors();
            $r = Routine::first();
            $this->get('/app/gym')->assertOk();
            $this->get("/app/gym/rutinas/{$r->id}")->assertOk();
            $this->post('/app/gym/entrenos', ['rutina' => $r->id])->assertRedirect('/app/gym/en-vivo');
            $this->get('/app/gym/en-vivo')->assertOk();
            $this->putJson('/app/gym/sincronizar', ['uuid' => (string) Str::uuid(), 'nombre' => 'X', 'inicio' => now()->toIso8601String(), 'ejercicios' => [
                ['nombre' => 'Remo', 'musculo' => 'espalda', 'posicion' => 0, 'descanso' => 75, 'series' => [['uid' => 'z', 'peso' => null, 'reps' => null, 'hecha' => false]]],
            ]])->assertOk();
        } finally {
            $this->artisan('migrate');
            $listo->setValue(null, false);
        }
    }
}
