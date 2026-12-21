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

    /** Termina el entreno y devuelve el HTML del resumen (con las alertas del final). */
    private function terminar(Workout $w): string
    {
        $this->post("/app/gym/entrenos/{$w->id}/terminar");

        return $this->get("/app/gym/entrenos/{$w->id}?listo=1")->getContent();
    }

    public function test_subir_repeticiones_con_el_mismo_peso_no_es_estancarse(): void
    {
        $e = $this->ejercicio('Press militar', 'hombro');
        $this->pasado(12, $e, 40, 6);
        $this->pasado(8, $e, 40, 7);
        $this->pasado(4, $e, 40, 8);
        [$w] = $this->empezar();
        $this->serie($w, $e, 40, 9);

        $this->assertStringNotContainsString('Estancado', $this->terminar($w));
    }

    public function test_demasiados_basicos_pesados_el_mismo_dia(): void
    {
        [$w] = $this->empezar();
        $this->assertNotContains('basicos-pesados-mismo-dia', $this->ids($this->serie($w, $this->ejercicio('Sentadilla'), 40, 5)));
        $this->serie($w, $this->ejercicio('Peso muerto', 'espalda'), 40, 5);
        $alertas = $this->serie($w, $this->ejercicio('Press banca', 'pecho'), 30, 5);

        $a = collect($alertas)->firstWhere('id', 'basicos-pesados-mismo-dia');
        $this->assertStringContainsString('Sentadilla, Peso muerto y Press banca', $a['mensaje']);
    }

    public function test_descansos_eternos(): void
    {
        [$w] = $this->empezar();
        $e = $this->ejercicio('Curl', 'brazo');
        $ids = [];
        foreach (range(0, 5) as $i) {
            $this->travel(7)->minutes();
            $ids = [...$ids, ...$this->ids($this->serie($w, $e, 10, 12))];
        }

        $this->assertContains('descansos-eternos', $ids);
    }

    public function test_sin_jalon_vertical_y_sin_tren_posterior(): void
    {
        $remo = $this->ejercicio('Remo con barra', 'espalda');
        $prensa = $this->ejercicio('Prensa');
        foreach ([15, 10, 5] as $d) {
            $this->pasado($d, $remo, 40, 10, 4);
            $this->pasado($d, $prensa, 80, 10, 3);
        }
        [$w] = $this->empezar();
        $this->serie($w, $remo, 40, 10);
        $html = $this->terminar($w);

        $this->assertStringContainsString('Te falta el jalón vertical', $html);
        $this->assertStringContainsString('Olvidas femoral y glúteo', $html);
    }

    public function test_con_dominadas_y_peso_muerto_rumano_no_alerta(): void
    {
        $remo = $this->ejercicio('Remo con barra', 'espalda');
        $prensa = $this->ejercicio('Prensa');
        foreach ([15, 10, 5] as $d) {
            $this->pasado($d, $remo, 40, 10, 4);
            $this->pasado($d, $prensa, 80, 10, 3);
        }
        $this->pasado(3, $this->ejercicio('Dominadas', 'espalda'), 0, 8);
        $this->pasado(3, $this->ejercicio('Peso muerto rumano', 'gluteo'), 50, 8);
        [$w] = $this->empezar();
        $this->serie($w, $remo, 40, 10);
        $html = $this->terminar($w);

        $this->assertStringNotContainsString('Te falta el jalón vertical', $html);
        $this->assertStringNotContainsString('Olvidas femoral', $html);
    }

    public function test_bajar_mucho_el_peso_de_un_entreno_a_otro(): void
    {
        $e = $this->ejercicio('Sentadilla');
        foreach ([20, 16, 12, 8, 4] as $d) {
            $this->pasado($d, $e, 100);
        }
        [$w] = $this->empezar();
        $this->serie($w, $e, 70, 8);

        $this->assertStringContainsString('pasaste de 100 kg la vez pasada a 70 kg hoy', $this->terminar($w));
    }

    public function test_series_incompletas_tres_veces_seguidas(): void
    {
        $sentadilla = $this->ejercicio('Sentadilla');
        $rutina = $this->user->routines()->create(['name' => 'Pierna']);
        $rutina->exercises()->attach($sentadilla->id, ['position' => 0, 'sets' => 4, 'reps' => '8']);

        foreach (range(1, 3) as $vez) {
            $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
            $w = $this->user->workouts()->whereNull('finished_at')->first();
            foreach ($w->sets()->take(2)->get() as $s) {
                $this->patchJson("/app/gym/series/{$s->id}", ['peso' => 30, 'reps' => 8, 'hecha' => true]);
            }
            $html = $this->terminar($w);
            $this->travel(3)->days();
        }

        $this->assertStringContainsString('Las últimas 3 veces que hiciste Pierna', $html);
    }

    public function test_solo_fines_de_semana(): void
    {
        $this->travelTo(now()->next('Sunday')->setTime(15, 0));
        $e = $this->ejercicio('Sentadilla');
        foreach ([1, 7, 8, 14] as $d) {
            $this->pasado($d, $e, 40); // sábados y domingos
        }
        [$w] = $this->empezar();
        $this->serie($w, $e, 40, 8);

        $this->assertStringContainsString('Todo el gym en el fin de semana', $this->terminar($w));
    }

    public function test_aislados_antes_del_compuesto(): void
    {
        [$w] = $this->empezar();
        $triceps = $this->ejercicio('Extensión de tríceps', 'brazo');
        foreach (range(1, 3) as $i) {
            $this->serie($w, $triceps, 15, 12);
        }
        $a = collect($this->serie($w, $this->ejercicio('Press banca', 'pecho'), 30, 8))->firstWhere('id', 'aislado-antes-de-compuesto');

        $this->assertStringContainsString('Antes de Press banca ya hiciste 3 series de Extensión de tríceps', $a['mensaje']);
    }

    public function test_compuesto_primero_y_aislados_despues_no_alerta(): void
    {
        [$w] = $this->empezar();
        $ids = $this->ids($this->serie($w, $this->ejercicio('Press banca', 'pecho'), 30, 8));
        foreach (range(1, 3) as $i) {
            $ids = [...$ids, ...$this->ids($this->serie($w, $this->ejercicio('Extensión de tríceps', 'brazo'), 15, 12))];
        }
        $this->assertNotContains('aislado-antes-de-compuesto', $ids);
    }

    public function test_un_mes_sin_ejercicios_compuestos(): void
    {
        $curl = $this->ejercicio('Curl de bíceps', 'brazo');
        $laterales = $this->ejercicio('Elevaciones laterales', 'hombro');
        foreach ([25, 21, 17, 13, 9, 5] as $d) {
            $this->pasado($d, $curl, 10, 12, 4);
            $this->pasado($d, $laterales, 6, 15, 4);
        }
        [$w] = $this->empezar();
        $this->serie($w, $curl, 10, 12);

        $this->assertStringContainsString('Solo ejercicios aislados', $this->terminar($w));
    }

    public function test_sin_ejercicios_unilaterales(): void
    {
        $sentadilla = $this->ejercicio('Sentadilla');
        foreach ([24, 21, 18, 15, 12, 9, 6, 3] as $d) {
            $this->pasado($d, $sentadilla, 40);
        }
        [$w] = $this->empezar();
        $this->serie($w, $sentadilla, 40, 8);
        $this->assertStringContainsString('Nada a una pierna o un brazo', $this->terminar($w));

        // Con una búlgara ya no
        [$w] = $this->empezar();
        $this->serie($w, $this->ejercicio('Sentadilla búlgara'), 10, 10);
        $this->assertStringNotContainsString('Nada a una pierna', $this->terminar($w));
    }

    /** Hace la rutina marcando las series de los ejercicios dados (en ese orden, con un minuto entre cada una). */
    private function hacerRutina($rutina, array $ejercicios): string
    {
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $w = $this->user->workouts()->whereNull('finished_at')->first();
        foreach ($ejercicios as $e) {
            foreach ($w->sets()->where('exercise_id', $e->id)->get() as $s) {
                $this->travel(1)->minutes();
                $this->patchJson("/app/gym/series/{$s->id}", ['peso' => 30, 'reps' => 8, 'hecha' => true]);
            }
        }
        $html = $this->terminar($w);
        $this->travel(3)->days();

        return $html;
    }

    public function test_ejercicio_abandonado_de_la_rutina(): void
    {
        $sentadilla = $this->ejercicio('Sentadilla');
        $femoral = $this->ejercicio('Curl femoral');
        $rutina = $this->user->routines()->create(['name' => 'Pierna']);
        $rutina->exercises()->attach($sentadilla->id, ['position' => 0, 'sets' => 2, 'reps' => '8']);
        $rutina->exercises()->attach($femoral->id, ['position' => 1, 'sets' => 2, 'reps' => '10']);

        $this->hacerRutina($rutina, [$sentadilla, $femoral]);
        foreach (range(1, 3) as $vez) {
            $html = $this->hacerRutina($rutina, [$sentadilla]);
        }

        $this->assertStringContainsString('Curl femoral sigue en tu rutina Pierna', $html);
        $this->assertStringNotContainsString('Siempre dejas series sin hacer', $html); // no avisa dos veces lo mismo
    }

    public function test_cambiar_el_orden_de_la_rutina_cada_vez(): void
    {
        $a = $this->ejercicio('Sentadilla');
        $b = $this->ejercicio('Prensa');
        $c = $this->ejercicio('Curl femoral');
        $rutina = $this->user->routines()->create(['name' => 'Pierna']);
        foreach ([$a, $b, $c] as $i => $e) {
            $rutina->exercises()->attach($e->id, ['position' => $i, 'sets' => 1, 'reps' => '8']);
        }

        $this->assertStringNotContainsString('Cambias el orden', $this->hacerRutina($rutina, [$a, $b, $c]));
        foreach (range(1, 3) as $vez) {
            $html = $this->hacerRutina($rutina, [$c, $b, $a]);
        }

        $this->assertStringContainsString('Cambias el orden cada vez', $html);
    }

    public function test_muchas_variantes_del_mismo_ejercicio(): void
    {
        [$w] = $this->empezar();
        $ids = [];
        foreach (['Curl con barra', 'Curl martillo', 'Curl de pierna'] as $n) {
            $ids = [...$ids, ...$this->ids($this->serie($w, $this->ejercicio($n, 'brazo'), 10, 10))];
        }
        $this->assertNotContains('variantes-repetidas', $ids); // el curl de pierna no cuenta

        $this->serie($w, $this->ejercicio('Curl en polea', 'brazo'), 10, 10);
        $a = collect($this->serie($w, $this->ejercicio('Curl concentrado', 'brazo'), 10, 10))->firstWhere('id', 'variantes-repetidas');

        $this->assertStringContainsString('4 variantes de curl de bíceps: Curl con barra, Curl martillo, Curl en polea y Curl concentrado', $a['mensaje']);
    }

    public function test_muy_poco_volumen_de_un_musculo(): void
    {
        $sentadilla = $this->ejercicio('Sentadilla');
        $press = $this->ejercicio('Press banca', 'pecho');
        foreach ([[18, 16], [11, 9], [4, 2]] as [$a, $b]) {
            $this->pasado($a, $sentadilla, 40, 8, 4)->sets()->create(['exercise_id' => $press->id, 'weight' => 30, 'reps' => 8, 'done' => true]);
            $this->pasado($b, $sentadilla, 40, 8, 4);
        }
        [$w] = $this->empezar();
        $this->serie($w, $sentadilla, 40, 8);

        $html = $this->terminar($w);
        $this->assertStringContainsString('Muy poco trabajo de pecho', $html);
        $this->assertStringNotContainsString('Muy poco trabajo de pierna', $html);
    }

    public function test_ocho_semanas_con_un_solo_ejercicio_para_un_musculo(): void
    {
        $press = $this->ejercicio('Press banca', 'pecho');
        foreach ([52, 45, 38, 31, 24, 17, 10, 3] as $d) {
            $this->pasado($d, $press, 40 + $d % 5);
        }
        [$w] = $this->empezar();
        $this->serie($w, $press, 45, 8);

        $this->assertStringContainsString('Todo tu pecho es Press banca', $this->terminar($w));
    }

    public function test_rendimiento_bajando_varias_sesiones_seguidas(): void
    {
        $e = $this->ejercicio('Sentadilla');
        $this->pasado(9, $e, 100);
        $this->pasado(6, $e, 95);
        $this->pasado(3, $e, 90);
        [$w] = $this->empezar();
        $this->serie($w, $e, 85, 8);

        $html = $this->terminar($w);
        $this->assertStringContainsString('Tu rendimiento viene bajando', $html);
        $this->assertStringContainsString('(-15%)', $html);
    }

    public function test_un_mal_dia_suelto_no_es_rendimiento_en_bajada(): void
    {
        $e = $this->ejercicio('Sentadilla');
        $this->pasado(9, $e, 90);
        $this->pasado(6, $e, 100);
        $this->pasado(3, $e, 95);
        [$w] = $this->empezar();
        $this->serie($w, $e, 85, 8);

        $this->assertStringNotContainsString('Tu rendimiento viene bajando', $this->terminar($w));
    }

    public function test_hace_muchos_menos_entrenos_de_los_planeados(): void
    {
        $e = $this->ejercicio('Sentadilla');
        $rutina = $this->user->routines()->create(['name' => 'Full', 'days' => [1, 3, 5]]);
        $rutina->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->pasado(20, $e, 40);
        $this->pasado(10, $e, 40);
        [$w] = $this->empezar();
        $this->serie($w, $e, 40, 8);

        $this->assertStringContainsString('hiciste 3 de los 12 entrenos', $this->terminar($w));
    }

    public function test_todo_un_musculo_en_un_solo_dia(): void
    {
        $press = $this->ejercicio('Press banca', 'pecho');
        foreach ([16, 9, 2] as $d) {
            $this->pasado($d, $press, 40, 8, 12);
        }
        [$w] = $this->empezar();
        $this->serie($w, $press, 40, 8);

        $this->assertStringContainsString('Todo el pecho en un solo día', $this->terminar($w));
    }

    public function test_repartir_el_musculo_en_dos_dias_no_alerta(): void
    {
        $press = $this->ejercicio('Press banca', 'pecho');
        foreach ([[17, 15], [10, 8], [3, 1]] as [$a, $b]) {
            $this->pasado($a, $press, 40, 8, 6);
            $this->pasado($b, $press, 40, 8, 6);
        }
        [$w] = $this->empezar();
        $this->serie($w, $press, 40, 8);

        $this->assertStringNotContainsString('en un solo día', $this->terminar($w));
    }

    public function test_superseries_con_basicos_pesados(): void
    {
        [$w] = $this->empezar();
        $sentadilla = $this->ejercicio('Sentadilla');
        $muerto = $this->ejercicio('Peso muerto', 'espalda');
        $ids = [];
        foreach (range(1, 3) as $i) {
            $this->travel(2)->minutes();
            $ids = [...$ids, ...$this->ids($this->serie($w, $sentadilla, 40, 8))];
            $this->travel(10)->seconds();
            $ids = [...$ids, ...$this->ids($this->serie($w, $muerto, 50, 8))];
        }

        $this->assertContains('superseries-pesadas', $ids);
    }

    public function test_superseries_de_accesorios_no_alertan(): void
    {
        [$w] = $this->empezar();
        $ids = [];
        foreach (range(1, 3) as $i) {
            $this->travel(2)->minutes();
            $ids = [...$ids, ...$this->ids($this->serie($w, $this->ejercicio('Curl de bíceps', 'brazo'), 10, 12))];
            $this->travel(10)->seconds();
            $ids = [...$ids, ...$this->ids($this->serie($w, $this->ejercicio('Extensión de tríceps', 'brazo'), 10, 12))];
        }

        $this->assertNotContains('superseries-pesadas', $ids);
    }

    public function test_el_gym_muestra_un_consejo_del_dia(): void
    {
        $consejo = GymAlertas::consejoDelDia();

        $this->get('/app/gym')->assertOk()->assertSee('Consejo del día')->assertSee($consejo['titulo']);
    }
}
