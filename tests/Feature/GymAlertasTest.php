<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Support\GymAlertas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GymAlertasTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function ejercicio(string $nombre, string $musculo = 'pierna'): Exercise
    {
        return $this->user->exercises()->firstOrCreate(['name' => $nombre], ['muscle' => $musculo]);
    }

    /** Un entreno ya terminado hace $dias días con $series series de peso × reps. */
    private function pasado(int $dias, Exercise $e, float $peso, int $reps = 8, int $series = 3): Workout
    {
        $inicio = now()->subDays($dias);
        $w = $this->user->workouts()->create(['name' => 'X', 'started_at' => $inicio, 'finished_at' => $inicio->copy()->addHour()]);
        for ($i = 0; $i < $series; $i++) {
            $w->sets()->create(['exercise_id' => $e->id, 'weight' => $peso, 'reps' => $reps, 'done' => true, 'done_at' => $inicio->copy()->addMinutes(2 * $i)]);
        }

        return $w;
    }

    /** Empieza un entreno libre y devuelve [entreno, alertas al empezar]. */
    private function empezar(): array
    {
        $r = $this->post('/app/gym/entrenos');

        return [$this->user->workouts()->whereNull('finished_at')->first(), session('alertas', [])];
    }

    /** Agrega una serie del ejercicio, la marca y devuelve los ids de las alertas. */
    private function serie(Workout $w, Exercise $e, float $peso, int $reps): array
    {
        $id = $this->postJson("/app/gym/entrenos/{$w->id}/series", ['ejercicio' => $e->id])->json('serie.id');

        return $this->patchJson("/app/gym/series/{$id}", ['peso' => $peso, 'reps' => $reps, 'hecha' => true])
            ->assertOk()->json('alertas');
    }

    private function ids(array $alertas): array
    {
        return array_column($alertas, 'id');
    }

    public function test_el_json_esta_bien_armado(): void
    {
        $lista = GymAlertas::lista();
        $ids = array_column($lista['alertas'], 'id');

        $this->assertSame(count($ids), count(array_unique($ids)), 'Hay ids de alertas repetidos');
        $this->assertNotEmpty($lista['consejos']);

        foreach ($lista['alertas'] as $a) {
            foreach (['id', 'categoria', 'nivel', 'momento', 'detector', 'titulo', 'mensaje', 'consejo'] as $campo) {
                $this->assertArrayHasKey($campo, $a, "A la alerta {$a['id']} le falta '{$campo}'");
            }
            $this->assertArrayHasKey($a['nivel'], $lista['niveles'], "Nivel desconocido en {$a['id']}");
            $this->assertContains($a['momento'], ['serie', 'inicio', 'final'], "Momento desconocido en {$a['id']}");
            $this->assertTrue(method_exists(GymAlertas::class, Str::camel($a['detector'])), "No existe el detector {$a['detector']}");
        }
        foreach ($lista['consejos'] as $c) {
            $this->assertNotEmpty($c['titulo']);
            $this->assertNotEmpty($c['mensaje']);
        }
    }

    public function test_principiante_con_mucho_peso_recibe_alerta_una_sola_vez(): void
    {
        [$w] = $this->empezar();
        $sentadilla = $this->ejercicio('Sentadilla');

        $alertas = $this->serie($w, $sentadilla, 60, 5);
        $this->assertContains('principiante-mucho-peso', $this->ids($alertas));
        $a = collect($alertas)->firstWhere('id', 'principiante-mucho-peso');
        $this->assertSame('alto', $a['nivel']);
        $this->assertStringContainsString('Llevas 1 entreno y pusiste 60 kg en Sentadilla', $a['mensaje']);

        // La misma situación en el mismo entreno no se repite
        $this->assertNotContains('principiante-mucho-peso', $this->ids($this->serie($w, $sentadilla, 60, 5)));
    }

    public function test_peso_razonable_de_principiante_no_alerta(): void
    {
        [$w] = $this->empezar();

        $this->assertSame([], $this->serie($w, $this->ejercicio('Sentadilla'), 30, 10));
        $this->assertSame([], $this->serie($w, $this->ejercicio('Curl con mancuerna', 'brazo'), 10, 12));
    }

    public function test_el_limite_depende_del_ejercicio(): void
    {
        [$w] = $this->empezar();

        // 20 kg en curl es mucho para empezar; en prensa no
        $this->assertContains('principiante-mucho-peso', $this->ids($this->serie($w, $this->ejercicio('Curl de bíceps', 'brazo'), 20, 10)));
        [$w2] = [$w];
        $this->assertNotContains('principiante-mucho-peso', $this->ids($this->serie($w2, $this->ejercicio('Prensa'), 20, 10)));
    }

    public function test_silenciar_una_alerta_para_siempre(): void
    {
        $this->postJson('/app/gym/alertas/principiante-mucho-peso/silenciar')->assertNoContent();
        $this->postJson('/app/gym/alertas/no-existe/silenciar')->assertNotFound();

        [$w] = $this->empezar();
        $this->assertNotContains('principiante-mucho-peso', $this->ids($this->serie($w, $this->ejercicio('Sentadilla'), 80, 5)));
    }

    public function test_salto_brusco_de_peso(): void
    {
        $press = $this->ejercicio('Press banca', 'pecho');
        foreach (range(20, 10, -2) as $d) {
            $this->pasado($d, $press, 60); // ya no es principiante (6 entrenos)
        }
        [$w] = $this->empezar();

        $alertas = $this->serie($w, $press, 62.5, 8);
        $this->assertNotContains('salto-de-peso', $this->ids($alertas));

        $alertas = $this->serie($w, $press, 75, 5);
        $a = collect($alertas)->firstWhere('id', 'salto-de-peso');
        $this->assertNotNull($a);
        $this->assertStringContainsString('era 60 kg y ahora pusiste 75 kg (+25%)', $a['mensaje']);
    }

    public function test_entrar_en_frio_con_el_peso_fuerte(): void
    {
        $sentadilla = $this->ejercicio('Sentadilla');
        foreach (range(30, 10, -3) as $d) {
            $this->pasado($d, $sentadilla, 100);
        }
        [$w] = $this->empezar();

        $this->assertContains('sin-calentar', $this->ids($this->serie($w, $sentadilla, 100, 5)));
    }

    public function test_descansos_muy_cortos(): void
    {
        [$w] = $this->empezar();
        $e = $this->ejercicio('Plancha', 'core');
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids = [...$ids, ...$this->ids($this->serie($w, $e, 0, 10))];
        }

        $this->assertContains('descanso-muy-corto', $ids);
    }

    public function test_al_empezar_sin_dias_de_descanso(): void
    {
        $e = $this->ejercicio('Sentadilla');
        foreach (range(1, 5) as $d) {
            $this->pasado($d, $e, 40);
        }

        [, $alertas] = $this->empezar();

        $this->assertContains('sin-dias-de-descanso', $this->ids($alertas));
    }

    public function test_al_empezar_mismo_musculo_seguido(): void
    {
        $sentadilla = $this->ejercicio('Sentadilla');
        $w = $this->user->workouts()->create(['name' => 'Ayer', 'started_at' => now()->subHours(20), 'finished_at' => now()->subHours(19)]);
        for ($i = 0; $i < 8; $i++) {
            $w->sets()->create(['exercise_id' => $sentadilla->id, 'weight' => 40, 'reps' => 8, 'done' => true]);
        }
        $rutina = $this->user->routines()->create(['name' => 'Pierna']);
        $rutina->exercises()->attach($sentadilla->id, ['position' => 0, 'sets' => 3, 'reps' => '8']);

        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $alertas = collect(session('alertas'));

        $this->assertStringContainsString('8 series de pierna', $alertas->firstWhere('id', 'mismo-musculo-seguido')['mensaje']);
    }

    public function test_al_volver_de_una_pausa(): void
    {
        $e = $this->ejercicio('Sentadilla');
        $this->pasado(40, $e, 80);
        $this->pasado(20, $e, 80);

        [$w, $alertas] = $this->empezar();
        $this->assertContains('vuelta-tras-pausa', $this->ids($alertas));

        // Llegan a la pantalla del entreno para mostrarse (una sola vez)
        $this->get("/app/gym/entrenos/{$w->id}")->assertSee('vuelta-tras-pausa');
        $this->get("/app/gym/entrenos/{$w->id}")->assertDontSee('vuelta-tras-pausa');

        // Y si mete su peso de antes de una
        $this->assertContains('pausa-peso-completo', $this->ids($this->serie($w, $e, 80, 5)));
    }

    public function test_al_terminar_saltarse_pierna(): void
    {
        $press = $this->ejercicio('Press banca', 'pecho');
        $remo = $this->ejercicio('Remo', 'espalda');
        foreach ([12, 9, 6, 3] as $d) {
            $w = $this->pasado($d, $press, 50, 8, 4);
            $w->sets()->create(['exercise_id' => $remo->id, 'weight' => 50, 'reps' => 8, 'done' => true]);
            $w->sets()->create(['exercise_id' => $remo->id, 'weight' => 50, 'reps' => 8, 'done' => true]);
        }

        [$w] = $this->empezar();
        $this->serie($w, $press, 50, 8);
        $this->post("/app/gym/entrenos/{$w->id}/terminar");

        $this->get("/app/gym/entrenos/{$w->id}?listo=1")
            ->assertSee('Para tener en cuenta')
            ->assertSee('Te estás saltando la pierna');
    }

    public function test_al_terminar_estancado(): void
    {
        $e = $this->ejercicio('Press militar', 'hombro');
        foreach ([12, 8, 4] as $d) {
            $this->pasado($d, $e, 40);
        }
        [$w] = $this->empezar();
        $this->serie($w, $e, 40, 8);
        $this->post("/app/gym/entrenos/{$w->id}/terminar");

        $this->get("/app/gym/entrenos/{$w->id}?listo=1")->assertSee('Estancado en Press militar');
    }

    public function test_el_gym_muestra_un_consejo_del_dia(): void
    {
        $consejo = GymAlertas::consejoDelDia();

        $this->get('/app/gym')->assertOk()->assertSee('Consejo del día')->assertSee($consejo['titulo']);
    }
}
