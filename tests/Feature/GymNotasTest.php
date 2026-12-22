<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Support\Gym;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Notas: del entreno, de cada ejercicio en el entreno y la nota fija del ejercicio. */
class GymNotasTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function sincronizar(string $uuid, array $extra = [], array $ejercicio = []): \Illuminate\Testing\TestResponse
    {
        return $this->putJson('/app/gym/sincronizar', [
            'uuid' => $uuid,
            'nombre' => 'Pierna',
            'inicio' => now()->subHour()->toIso8601String(),
            'ejercicios' => [[
                'id' => null, 'nombre' => 'Sentadilla', 'musculo' => 'pierna', 'posicion' => 0,
                'series' => [['uid' => 's1', 'peso' => 60, 'reps' => 8, 'objetivo' => null, 'hecha' => true, 'hecha_en' => now()->toIso8601String()]],
                ...$ejercicio,
            ]],
            ...$extra,
        ]);
    }

    public function test_el_celular_sube_las_notas_y_las_recibe_de_vuelta(): void
    {
        $uuid = (string) Str::uuid();
        $this->sincronizar($uuid, ['nota' => "  Dormí mal \r\n poca energía  "], ['nota' => 'Me molestó el hombro', 'fija' => 'Barra alta'])->assertOk();

        $w = Workout::where('uuid', $uuid)->first();
        $this->assertSame("Dormí mal\npoca energía", $w->note);
        $this->assertSame(['0' => 'Me molestó el hombro'], $w->exercise_notes);
        $this->assertSame('Barra alta', Exercise::where('name', 'Sentadilla')->value('note'));

        // La pantalla en vivo las trae (nota del entreno, del ejercicio y la fija en el catálogo)
        $datos = $this->get('/app/gym/en-vivo')->assertOk()->viewData('datos');
        $this->assertSame("Dormí mal\npoca energía", $datos['servidor']['nota']);
        $this->assertSame('Me molestó el hombro', $datos['servidor']['ejercicios'][0]['nota']);
        $this->assertSame('Barra alta', $datos['catalogo']->firstWhere('name', 'Sentadilla')->note);
    }

    public function test_la_nota_fija_solo_cambia_si_el_celular_la_manda(): void
    {
        $uuid = (string) Str::uuid();
        $this->sincronizar($uuid, [], ['fija' => 'Barra alta'])->assertOk();
        $this->sincronizar($uuid)->assertOk(); // sin "fija": no se toca
        $this->assertSame('Barra alta', Exercise::where('name', 'Sentadilla')->value('note'));

        $this->sincronizar($uuid, [], ['fija' => ''])->assertOk(); // la borró
        $this->assertNull(Exercise::where('name', 'Sentadilla')->value('note'));
        $this->assertNull(Workout::where('uuid', $uuid)->value('exercise_notes'));
    }

    public function test_notas_muy_largas_se_rechazan(): void
    {
        $this->sincronizar((string) Str::uuid(), ['nota' => str_repeat('a', 1001)])->assertUnprocessable();
        $this->sincronizar((string) Str::uuid(), [], ['nota' => str_repeat('a', 501)])->assertUnprocessable();
    }

    public function test_la_nota_de_la_vez_pasada_sale_solo_del_ultimo_entreno(): void
    {
        $ej = $this->user->exercises()->create(['name' => 'Press banca', 'muscle' => 'pecho']);
        $otro = $this->user->exercises()->create(['name' => 'Remo', 'muscle' => 'espalda']);
        $entreno = function (int $dias, array $notas) use ($ej, $otro) {
            $w = new Workout(['name' => 'Torso', 'started_at' => now()->subDays($dias), 'finished_at' => now()->subDays($dias)->addHour(), 'exercise_notes' => $notas]);
            $w->user()->associate($this->user);
            $w->save();
            $w->sets()->create(['exercise_id' => $otro->id, 'position' => 0, 'weight' => 40, 'reps' => 10, 'done' => true, 'done_at' => $w->started_at]);
            $w->sets()->create(['exercise_id' => $ej->id, 'position' => 1, 'weight' => 60, 'reps' => 8, 'done' => true, 'done_at' => $w->started_at]);
        };
        $entreno(9, ['0' => 'Remo viejo', '1' => 'Hombro raro']);
        $entreno(2, ['1' => 'Subir a 62,5']);

        $notas = Gym::notasAnteriores($this->user);
        $this->assertSame('Subir a 62,5', $notas[$ej->id]['texto']);
        // En el último entreno no anotó nada del remo: la nota de hace 9 días ya no sirve
        $this->assertArrayNotHasKey($otro->id, $notas);
    }

    public function test_resumen_editar_y_pagina_del_ejercicio_muestran_las_notas(): void
    {
        $uuid = (string) Str::uuid();
        $this->sincronizar($uuid, ['nota' => 'Dormí mal', 'fin' => now()->toIso8601String()], ['nota' => 'Me molestó el hombro', 'fija' => 'Barra alta'])->assertOk();
        $w = Workout::where('uuid', $uuid)->first();
        $ej = Exercise::where('name', 'Sentadilla')->first();

        $this->get("/app/gym/entrenos/{$w->id}")->assertSee('Dormí mal')->assertSee('Me molestó el hombro');
        $this->get("/app/gym/entrenos/{$w->id}/editar")->assertSee('Dormí mal')->assertSee('Me molestó el hombro');
        $this->get("/app/gym/ejercicios/{$ej->id}")->assertSee('Barra alta')->assertSee('Me molestó el hombro');
    }

    public function test_editar_entreno_cambia_las_notas_y_las_mueve_con_el_ejercicio(): void
    {
        $uuid = (string) Str::uuid();
        $this->sincronizar($uuid, ['fin' => now()->toIso8601String()], ['nota' => 'Me molestó el hombro'])->assertOk();
        $w = Workout::where('uuid', $uuid)->first();
        $serie = $w->sets()->first();

        $this->put("/app/gym/entrenos/{$w->id}", [
            'nombre' => 'Pierna', 'fecha' => now('America/Bogota')->subDay()->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 60,
            'nota' => 'Con dolor de rodilla',
            'ejercicios' => [
                ['nombre' => 'Prensa', 'musculo' => 'pierna', 'nota' => 'Asiento 3', 'series' => [['peso' => '100', 'reps' => 10]]],
                ['nombre' => 'Sentadilla', 'musculo' => 'pierna', 'nota' => '  ', 'series' => [['id' => $serie->id, 'peso' => '60', 'reps' => 8]]],
            ],
        ])->assertRedirect("/app/gym/entrenos/{$w->id}");

        $w->refresh();
        $this->assertSame('Con dolor de rodilla', $w->note);
        $this->assertSame(['0' => 'Asiento 3'], $w->exercise_notes); // la vacía se quita
    }

    public function test_la_nota_fija_se_edita_en_la_pagina_del_ejercicio_y_se_hereda_al_unir(): void
    {
        $a = $this->user->exercises()->create(['name' => 'Sentadila', 'muscle' => 'pierna']);
        $b = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);

        $this->put("/app/gym/ejercicios/{$a->id}", ['nombre' => 'Sentadila', 'musculo' => 'pierna', 'nota' => 'Barra alta'])->assertRedirect();
        $this->assertSame('Barra alta', $a->fresh()->note);

        $this->post("/app/gym/ejercicios/{$a->id}/unir", ['destino' => $b->id])->assertRedirect();
        $this->assertSame('Barra alta', $b->fresh()->note);
    }
}
