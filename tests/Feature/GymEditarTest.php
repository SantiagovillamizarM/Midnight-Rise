<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Corregir entrenos terminados y editar, unir o borrar ejercicios. */
class GymEditarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 20:00:00'); // UTC = 15:00 en Bogotá
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ejercicio(string $nombre, string $musculo = 'pecho'): Exercise
    {
        return $this->user->exercises()->create(['name' => $nombre, 'muscle' => $musculo]);
    }

    /** Entreno terminado ayer a las 18:00 (Bogotá), 60 min. $series = [[ejercicio, peso, reps, posicion]] */
    private function entreno(array $series, ?User $de = null, bool $terminado = true): Workout
    {
        $inicio = Carbon::parse('2026-12-19 23:00:00'); // 18:00 Bogotá
        $w = new Workout(['name' => 'Empuje', 'started_at' => $inicio, 'finished_at' => $terminado ? $inicio->copy()->addHour() : null]);
        $w->user()->associate($de ?? $this->user);
        $w->save();
        foreach ($series as $i => [$ej, $peso, $reps, $pos]) {
            $w->sets()->create(['exercise_id' => $ej->id, 'position' => $pos, 'weight' => $peso, 'reps' => $reps,
                'done' => $terminado, 'done_at' => $terminado ? $inicio->copy()->addMinutes(10 + $i * 5) : null]);
        }

        return $w;
    }

    public function test_la_pantalla_de_editar_muestra_el_entreno(): void
    {
        $press = $this->ejercicio('Press banca');
        $w = $this->entreno([[$press, 60, 10, 0], [$press, 62.5, 8, 0]]);

        $this->get("/app/gym/entrenos/{$w->id}")->assertSee("/app/gym/entrenos/{$w->id}/editar");
        $this->get("/app/gym/entrenos/{$w->id}/editar")->assertOk()
            ->assertSee('value="Press banca"', false)
            ->assertSee('value="62,5"', false)
            ->assertSee('value="2026-12-19"', false)
            ->assertSee('value="18:00"', false)
            ->assertSee('value="60"', false)
            ->assertSee('id="selector"', false);
    }

    public function test_no_se_puede_editar_el_de_otro_ni_el_que_sigue_en_curso(): void
    {
        $otro = User::factory()->create();
        $ajeno = $this->entreno([], $otro);
        $this->get("/app/gym/entrenos/{$ajeno->id}/editar")->assertNotFound();
        $this->put("/app/gym/entrenos/{$ajeno->id}", [])->assertNotFound();

        $enCurso = $this->entreno([], null, false);
        $this->get("/app/gym/entrenos/{$enCurso->id}/editar")->assertRedirect('/app/gym/en-vivo');
        $this->put("/app/gym/entrenos/{$enCurso->id}", [])->assertStatus(409);
    }

    public function test_corregir_series_ejercicios_y_hora(): void
    {
        $press = $this->ejercicio('Press banca');
        $militar = $this->ejercicio('Press militar', 'hombro');
        $w = $this->entreno([[$press, 60, 10, 0], [$press, 60, 8, 0], [$militar, 40, 10, 1]]);
        [$s1, $s2, $s3] = $w->sets->all();
        $horaS1 = $s1->done_at->copy();

        $this->put("/app/gym/entrenos/{$w->id}", [
            'nombre' => 'Empuje pesado',
            'fecha' => '2026-12-19',
            'hora' => '17:30', // media hora antes
            'duracion' => 75,
            'ejercicios' => [
                // El militar ahora va primero; el press queda segundo
                'a' => ['nombre' => 'Press militar', 'musculo' => 'hombro', 'series' => [
                    ['id' => $s3->id, 'peso' => '42,5', 'reps' => 9],
                ]],
                'b' => ['nombre' => 'Press banca', 'musculo' => 'pecho', 'series' => [
                    ['id' => $s1->id, 'peso' => '65', 'reps' => 10],
                    ['id' => '', 'peso' => '65', 'reps' => 7],   // serie nueva
                    ['id' => '', 'peso' => '', 'reps' => ''],    // en blanco: se ignora
                ]],                                                // $s2 se quitó
                'c' => ['nombre' => 'Fondos en paralelas', 'musculo' => 'pecho', 'series' => [
                    ['id' => '', 'peso' => '', 'reps' => 12],     // peso corporal
                ]],
            ],
        ])->assertRedirect("/app/gym/entrenos/{$w->id}")->assertSessionHas('aviso');

        $w->refresh()->load('sets.exercise');
        $this->assertSame('Empuje pesado', $w->name);
        $this->assertSame('2026-12-19 22:30:00', $w->started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-19 23:45:00', $w->finished_at->format('Y-m-d H:i:s'));

        $filas = $w->sets->map(fn ($s) => [$s->exercise->name, $s->position, $s->weight, $s->reps])->all();
        $this->assertSame([
            ['Press militar', 0, 42.5, 9],
            ['Press banca', 1, 65.0, 10],
            ['Press banca', 1, 65.0, 7],
            ['Fondos en paralelas', 2, null, 12],
        ], $filas);
        $this->assertNull($w->sets->firstWhere('id', $s2->id));

        // La serie que ya existía corre su hora lo mismo que el inicio (−30 min)
        $this->assertTrue($w->sets->firstWhere('id', $s1->id)->done_at->eq($horaS1->subMinutes(30)));
        $this->assertTrue($w->sets->every(fn ($s) => $s->done && $s->done_at->between($w->started_at, $w->finished_at)));
        $this->assertSame('pecho', $this->user->exercises()->where('name', 'Fondos en paralelas')->value('muscle'));

        $this->get("/app/gym/entrenos/{$w->id}")->assertSee('Entreno actualizado.')->assertSee('42,5 × 9');
    }

    public function test_errores_al_editar(): void
    {
        $press = $this->ejercicio('Press banca');
        $w = $this->entreno([[$press, 60, 10, 0]]);
        $base = ['nombre' => 'Empuje', 'fecha' => '2026-12-19', 'hora' => '18:00', 'duracion' => 60];
        $id = $w->sets->first()->id;

        $this->from("/app/gym/entrenos/{$w->id}/editar")->put("/app/gym/entrenos/{$w->id}", $base + [
            'ejercicios' => [['nombre' => 'Press banca', 'series' => [['id' => $id, 'peso' => '60', 'reps' => '']]]],
        ])->assertSessionHasErrors()->assertRedirect("/app/gym/entrenos/{$w->id}/editar");

        $this->put("/app/gym/entrenos/{$w->id}", $base + [
            'ejercicios' => [['nombre' => 'Press banca', 'series' => [['id' => $id, 'peso' => '', 'reps' => '']]]],
        ])->assertSessionHasErrors('ejercicios');

        $this->put("/app/gym/entrenos/{$w->id}", ['fecha' => '2026-12-21'] + $base + [
            'ejercicios' => [['nombre' => 'Press banca', 'series' => [['id' => $id, 'peso' => '60', 'reps' => 10]]]],
        ])->assertSessionHasErrors('fecha');

        // Nada cambió
        $this->assertSame(60.0, $w->sets()->first()->weight);
        $this->assertSame(1, $w->sets()->count());
    }

    public function test_hoy_la_hora_de_fin_no_pasa_de_ahora(): void
    {
        $press = $this->ejercicio('Press banca');
        $w = $this->entreno([[$press, 60, 10, 0]]);

        $this->put("/app/gym/entrenos/{$w->id}", [
            'nombre' => 'Empuje', 'fecha' => '2026-12-20', 'hora' => '14:30', 'duracion' => 120,
            'ejercicios' => [['nombre' => 'Press banca', 'series' => [['id' => $w->sets->first()->id, 'peso' => '60', 'reps' => 10]]]],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($w->refresh()->finished_at->eq(now()));
    }

    public function test_renombrar_y_cambiar_musculo(): void
    {
        $e = $this->ejercicio('Press banka', 'otro');

        $this->get("/app/gym/ejercicios/{$e->id}")->assertSee('Editar ejercicio');
        $this->put("/app/gym/ejercicios/{$e->id}", ['nombre' => '  Press   banca ', 'musculo' => 'pecho'])
            ->assertRedirect("/app/gym/ejercicios/{$e->id}");

        $this->assertSame(['Press banca', 'pecho'], [$e->fresh()->name, $e->fresh()->muscle]);
        // Ahora que coincide con la biblioteca, sale cómo se hace
        $this->get("/app/gym/ejercicios/{$e->id}")->assertSee('Ejercicio actualizado.')->assertSee('Cómo se hace');
    }

    public function test_renombrar_a_uno_que_ya_existe_ofrece_unirlos(): void
    {
        $malo = $this->ejercicio('Press banka');
        $bueno = $this->ejercicio('Press banca');

        $this->from("/app/gym/ejercicios/{$malo->id}")
            ->put("/app/gym/ejercicios/{$malo->id}", ['nombre' => 'press BANCA', 'musculo' => 'pecho'])
            ->assertRedirect("/app/gym/ejercicios/{$malo->id}")
            ->assertSessionHas('unir_con', $bueno->id);

        $this->assertSame('Press banka', $malo->fresh()->name);
        $this->get("/app/gym/ejercicios/{$malo->id}")->assertSee('¿Quieres unirlos?')->assertSee('Unir con «Press banca»');
    }

    public function test_unir_pasa_series_y_rutinas_al_otro(): void
    {
        $malo = $this->ejercicio('Press banka', 'otro');
        $bueno = $this->ejercicio('Press banca', 'otro');
        $w1 = $this->entreno([[$malo, 60, 10, 0], [$bueno, 50, 10, 1]]);
        $w2 = $this->entreno([[$malo, 70, 5, 0]]);

        $conLosDos = $this->user->routines()->create(['name' => 'A']);
        $conLosDos->exercises()->attach([$malo->id => ['position' => 0], $bueno->id => ['position' => 1]]);
        $soloMalo = $this->user->routines()->create(['name' => 'B']);
        $soloMalo->exercises()->attach([$malo->id => ['position' => 0, 'sets' => 5, 'reps' => '5']]);
        $malo->update(['muscle' => 'pecho']);

        $this->post("/app/gym/ejercicios/{$malo->id}/unir", ['destino' => $bueno->id])
            ->assertRedirect("/app/gym/ejercicios/{$bueno->id}");

        $this->assertNull($malo->fresh());
        $this->assertSame(3, $bueno->sets()->count());
        $this->assertSame(0, DB::table('workout_sets')->where('exercise_id', $malo->id)->count());
        $this->assertSame([$bueno->id], $conLosDos->exercises()->pluck('exercises.id')->all());
        $this->assertSame([[$bueno->id, 5, '5']], $soloMalo->exercises()->get()->map(fn ($e) => [$e->id, $e->pivot->sets, $e->pivot->reps])->all());
        $this->assertSame('pecho', $bueno->fresh()->muscle); // se queda con el músculo que sí tenía
        $this->get("/app/gym/ejercicios/{$bueno->id}")->assertSee('70 × 5');
    }

    public function test_eliminar_ejercicio(): void
    {
        $press = $this->ejercicio('Press banca');
        $curl = $this->ejercicio('Curl', 'brazo');
        $soloPress = $this->entreno([[$press, 60, 10, 0]]);
        $mixto = $this->entreno([[$press, 60, 10, 0], [$curl, 20, 10, 1]]);
        $r = $this->user->routines()->create(['name' => 'A']);
        $r->exercises()->attach([$press->id => ['position' => 0], $curl->id => ['position' => 1]]);

        $this->get("/app/gym/ejercicios/{$press->id}")->assertSee('Se borrarán sus 2 series y se quitará de la rutina «A»', false);
        $this->delete("/app/gym/ejercicios/{$press->id}")->assertRedirect('/app/gym/ejercicios');

        $this->assertNull($press->fresh());
        $this->assertNull($soloPress->fresh()); // se quedó sin series
        $this->assertSame([$curl->id], $mixto->sets()->pluck('exercise_id')->all());
        $this->assertSame([$curl->id], $r->exercises()->pluck('exercises.id')->all());
    }

    public function test_no_se_une_ni_borra_un_ejercicio_del_entreno_en_curso(): void
    {
        $press = $this->ejercicio('Press banca');
        $otro = $this->ejercicio('Press plano');
        $enCurso = $this->entreno([], null, false);
        $enCurso->sets()->create(['exercise_id' => $press->id, 'position' => 0]);

        $this->delete("/app/gym/ejercicios/{$press->id}")->assertSessionHasErrors('ejercicio');
        $this->post("/app/gym/ejercicios/{$press->id}/unir", ['destino' => $otro->id])->assertSessionHasErrors('ejercicio');
        $this->assertNotNull($press->fresh());
    }

    public function test_los_ejercicios_de_otro_no_se_tocan(): void
    {
        $otro = User::factory()->create();
        $ajeno = $otro->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $mio = $this->ejercicio('Sentadilla', 'pierna');

        $this->put("/app/gym/ejercicios/{$ajeno->id}", ['nombre' => 'X', 'musculo' => 'pierna'])->assertNotFound();
        $this->delete("/app/gym/ejercicios/{$ajeno->id}")->assertNotFound();
        $this->post("/app/gym/ejercicios/{$ajeno->id}/unir", ['destino' => $mio->id])->assertNotFound();
        $this->post("/app/gym/ejercicios/{$mio->id}/unir", ['destino' => $ajeno->id])->assertSessionHasErrors('destino');
        $this->assertNotNull($ajeno->fresh());
    }
}
