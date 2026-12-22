<?php

namespace Tests\Feature;

use App\Models\Routine;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function crearRutina(array $extra = []): Routine
    {
        $this->post('/app/gym/rutinas', $extra + [
            'nombre' => 'Pierna',
            'dias' => [1, 4],
            'ejercicios' => [
                ['nombre' => 'Sentadilla', 'musculo' => 'pierna', 'series' => 3, 'reps' => '6-8'],
                ['nombre' => 'Prensa', 'musculo' => 'pierna', 'series' => 2, 'reps' => '10'],
            ],
        ])->assertRedirect('/app/gym');

        return $this->user->routines()->latest('id')->first();
    }

    /** Entrena una rutina marcando todas las series con este peso y reps, y termina. */
    private function entrenar(Routine $rutina, float $peso, int $reps): Workout
    {
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $w = $this->user->workouts()->whereNull('finished_at')->first();
        foreach ($w->sets as $s) {
            $this->patchJson("/app/gym/series/{$s->id}", ['peso' => $peso, 'reps' => $reps, 'hecha' => true])->assertOk();
        }
        $this->post("/app/gym/entrenos/{$w->id}/terminar");

        return $w->fresh();
    }

    public function test_el_gym_vacio_invita_a_crear_la_primera_rutina(): void
    {
        $this->get('/app/gym')->assertOk()->assertSee('Arma tu primera rutina')->assertSee('Crear rutina');
    }

    public function test_crear_rutina_con_sus_ejercicios_y_dias(): void
    {
        $rutina = $this->crearRutina();

        $this->assertSame([1, 4], $rutina->days);
        $this->assertSame(['Sentadilla', 'Prensa'], $rutina->exercises->pluck('name')->all());
        $this->assertSame(3, $rutina->exercises[0]->pivot->sets);
        $this->assertSame('10', $rutina->exercises[1]->pivot->reps);
        $this->get('/app/gym')->assertSee('Pierna')->assertSee('Lun')->assertSee('Jue');
    }

    public function test_los_ejercicios_se_reusan_sin_importar_mayusculas(): void
    {
        $this->crearRutina();
        $this->crearRutina(['nombre' => 'Pierna B', 'ejercicios' => [['nombre' => '  sentadilla ', 'series' => 4, 'reps' => '5']]]);

        $this->assertSame(2, $this->user->exercises()->count());
    }

    public function test_la_rutina_valida_los_datos(): void
    {
        $this->post('/app/gym/rutinas', ['nombre' => '', 'ejercicios' => []])
            ->assertSessionHasErrors(['nombre', 'ejercicios']);

        $this->post('/app/gym/rutinas', ['nombre' => 'X', 'ejercicios' => [['nombre' => 'A', 'series' => 3, 'reps' => 'muchas']]])
            ->assertSessionHasErrors('ejercicios.0.reps');
    }

    public function test_editar_y_borrar_rutina(): void
    {
        $rutina = $this->crearRutina();

        $this->get("/app/gym/rutinas/{$rutina->id}")->assertOk()->assertSee('Sentadilla');
        $this->put("/app/gym/rutinas/{$rutina->id}", [
            'nombre' => 'Pierna pesada',
            'ejercicios' => [['nombre' => 'Peso muerto', 'musculo' => 'espalda', 'series' => 5, 'reps' => '5']],
        ])->assertRedirect('/app/gym');

        $rutina->refresh();
        $this->assertSame('Pierna pesada', $rutina->name);
        $this->assertSame([], $rutina->days);
        $this->assertSame(['Peso muerto'], $rutina->exercises->pluck('name')->all());

        $this->delete("/app/gym/rutinas/{$rutina->id}")->assertRedirect('/app/gym');
        $this->assertModelMissing($rutina);
    }

    public function test_no_se_pueden_tocar_rutinas_ni_entrenos_ajenos(): void
    {
        $otro = User::factory()->create();
        $suya = $otro->routines()->create(['name' => 'Ajena']);
        $entreno = $otro->workouts()->create(['name' => 'Ajeno', 'started_at' => now()]);
        $ejercicio = $otro->exercises()->create(['name' => 'Curl']);
        $serie = $entreno->sets()->create(['exercise_id' => $ejercicio->id]);

        $this->get("/app/gym/rutinas/{$suya->id}")->assertNotFound();
        $this->delete("/app/gym/rutinas/{$suya->id}")->assertNotFound();
        $this->get("/app/gym/entrenos/{$entreno->id}")->assertNotFound();
        $this->patchJson("/app/gym/series/{$serie->id}", ['reps' => 99])->assertNotFound();
        $this->postJson("/app/gym/entrenos/{$entreno->id}/series", ['ejercicio' => $ejercicio->id])->assertNotFound();
        $this->get("/app/gym/ejercicios/{$ejercicio->id}")->assertNotFound();
        $this->post('/app/gym/entrenos', ['rutina' => $suya->id])->assertNotFound();
    }

    /** Los datos que recibe la pantalla del entreno en vivo. */
    private function datosEnVivo(): array
    {
        $html = $this->get('/app/gym/en-vivo')->assertOk()->getContent();
        preg_match('/<script type="application\/json" id="datos-entreno">(.*?)<\/script>/s', $html, $m);

        return json_decode(html_entity_decode($m[1]), true);
    }

    public function test_empezar_un_entreno_crea_las_series_de_la_rutina(): void
    {
        $rutina = $this->crearRutina();

        $respuesta = $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $w = $this->user->workouts()->first();

        $respuesta->assertRedirect('/app/gym/en-vivo');
        $this->assertSame(5, $w->sets()->count());
        $this->assertSame('6-8', $w->sets()->first()->target);

        // La pantalla recibe las series de cada ejercicio (3 de sentadilla, 2 de prensa)
        $datos = $this->datosEnVivo();
        $this->assertSame($w->uuid, $datos['servidor']['uuid']);
        $this->assertSame([3, 2], array_map(fn ($e) => count($e['series']), $datos['servidor']['ejercicios']));
        $this->get('/app/gym/en-vivo')->assertOk()->assertSee('En curso')->assertSee('Sentadilla');
        $this->get("/app/gym/entrenos/{$w->id}")->assertRedirect('/app/gym/en-vivo');
        $this->get('/app/gym')->assertSee('Tienes un entreno en curso');
    }

    public function test_solo_puede_haber_un_entreno_en_curso(): void
    {
        $rutina = $this->crearRutina();
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $primero = $this->user->workouts()->first();

        $this->post('/app/gym/entrenos')->assertRedirect('/app/gym/en-vivo');
        $this->assertSame(1, $this->user->workouts()->count());
    }

    public function test_anotar_series_agregar_ejercicios_y_quitar_series(): void
    {
        $this->post('/app/gym/entrenos'); // libre
        $w = $this->user->workouts()->first();
        $this->assertSame('Entreno libre', $w->name);

        $r = $this->postJson("/app/gym/entrenos/{$w->id}/series", ['nombre' => 'Hip thrust', 'musculo' => 'gluteo'])
            ->assertCreated()->json();
        $this->assertSame('Hip thrust', $r['ejercicio']['nombre']);

        $otra = $this->postJson("/app/gym/entrenos/{$w->id}/series", ['ejercicio' => $r['ejercicio']['id']])->assertCreated()->json();
        $this->assertSame($r['ejercicio']['posicion'], $otra['ejercicio']['posicion']);

        $this->patchJson("/app/gym/series/{$r['serie']['id']}", ['peso' => '80.5', 'reps' => 10, 'hecha' => true])
            ->assertOk()->assertJsonPath('serie.peso', 80.5)->assertJsonPath('serie.hecha', true);

        // Solo cambia lo que se manda
        $this->patchJson("/app/gym/series/{$r['serie']['id']}", ['reps' => 12])->assertJsonPath('serie.peso', 80.5);

        $this->deleteJson("/app/gym/series/{$otra['serie']['id']}")->assertNoContent();
        $this->assertSame(1, $w->sets()->count());
    }

    public function test_terminar_guarda_solo_las_series_hechas(): void
    {
        $rutina = $this->crearRutina();
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $w = $this->user->workouts()->first();
        $primera = $w->sets()->first();
        $this->patchJson("/app/gym/series/{$primera->id}", ['peso' => 100, 'reps' => 8, 'hecha' => true]);

        $this->post("/app/gym/entrenos/{$w->id}/terminar")->assertRedirect("/app/gym/entrenos/{$w->id}?listo=1");

        $w->refresh();
        $this->assertNotNull($w->finished_at);
        $this->assertSame(1, $w->sets()->count());
        $this->get("/app/gym/entrenos/{$w->id}?listo=1")->assertOk()->assertSee('¡Buen trabajo!')->assertSee('100 × 8');

        // Terminado ya no se puede editar
        $this->patchJson("/app/gym/series/{$primera->id}", ['reps' => 1])->assertStatus(409);
    }

    public function test_terminar_sin_series_hechas_descarta_el_entreno(): void
    {
        $rutina = $this->crearRutina();
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $w = $this->user->workouts()->first();

        $this->post("/app/gym/entrenos/{$w->id}/terminar")->assertRedirect('/app/gym')->assertSessionHas('aviso');
        $this->assertModelMissing($w);
    }

    public function test_muestra_lo_de_la_vez_pasada_y_detecta_records(): void
    {
        $rutina = $this->crearRutina();
        $this->travel(-3)->days();
        $this->entrenar($rutina, 100, 8);
        $this->travelBack();

        // El siguiente entreno muestra lo anterior en los datos de la pantalla
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id]);
        $w = $this->user->workouts()->whereNull('finished_at')->first();
        $sentadillaId = $w->sets()->first()->exercise_id;
        $this->assertSame([['peso' => 100, 'reps' => 8, 'rir' => null]], array_slice($this->datosEnVivo()['anteriores'][$sentadillaId], 0, 1));

        // Sube de peso en la sentadilla → récord
        $sentadilla = $w->sets()->first();
        $this->patchJson("/app/gym/series/{$sentadilla->id}", ['peso' => 105, 'reps' => 6, 'hecha' => true]);
        $this->post("/app/gym/entrenos/{$w->id}/terminar");

        $this->get("/app/gym/entrenos/{$w->id}?listo=1")->assertSee('Récord 105 kg')->assertSee('rompiste un récord');
    }

    public function test_progreso_del_ejercicio_e_historial(): void
    {
        $rutina = $this->crearRutina();
        $this->travel(-7)->days();
        $this->entrenar($rutina, 90, 8);
        $this->travel(4)->days();
        $this->entrenar($rutina, 97.5, 6);
        $this->travelBack();

        $sentadilla = $this->user->exercises()->where('name', 'Sentadilla')->first();
        $this->get("/app/gym/ejercicios/{$sentadilla->id}")
            ->assertOk()
            ->assertSee('Mejor peso por entreno')
            ->assertSee('97,5')
            ->assertSee('117'); // 1RM estimado (Epley): 97,5 × (1 + 6/30) = 117

        $this->get('/app/gym/ejercicios')->assertOk()->assertSee('Sentadilla')->assertSee('Mejor: 97,5 kg');
        $this->get('/app/gym/historial')->assertOk()->assertSee('2 entrenos')->assertSee('Sentadilla · Prensa');
        $this->get('/app/gym')->assertSee('Últimos entrenos')->assertDontSee('Cuando termines tu primer entreno');
    }

    public function test_el_gym_ya_no_esta_en_construccion(): void
    {
        $this->get('/app/gym')->assertOk()->assertDontSee('En construcción');
        $this->get('/app')->assertSee('href="/app/gym"', false);
    }
}
