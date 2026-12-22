<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use App\Support\GymRacha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Racha por semanas y calendario del gym. */
class GymRachaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Miércoles 16 de diciembre de 2026, mediodía en Bogotá
        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00', 'America/Bogota'));
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Un entreno terminado ese día (hora de Bogotá), con n series de trabajo. */
    private function entreno(string $dia, int $series = 3, string $hora = '18:00'): Workout
    {
        $inicio = Carbon::parse("{$dia} {$hora}", 'America/Bogota')->utc();
        $w = new Workout(['name' => 'Pierna', 'started_at' => $inicio, 'finished_at' => $inicio->copy()->addHour()]);
        $w->user()->associate($this->user);
        $w->save();
        $ej = $this->user->exercises()->firstOrCreate(['name' => 'Sentadilla'], ['muscle' => 'pierna']);
        for ($i = 0; $i < $series; $i++) {
            $w->sets()->create(['exercise_id' => $ej->id, 'position' => 0, 'weight' => 60, 'reps' => 8, 'done' => true, 'done_at' => $inicio]);
        }

        return $w;
    }

    public function test_meta_automatica_elegida_y_por_defecto(): void
    {
        $this->assertSame(3, GymRacha::meta($this->user));

        $this->user->routines()->create(['name' => 'Pierna', 'days' => [1, 4]]);
        $this->user->routines()->create(['name' => 'Torso', 'days' => [2, 4]]);
        $this->assertSame(3, GymRacha::meta($this->user->fresh())); // lunes, martes, jueves

        $this->put('/app/gym/meta', ['meta' => 2])->assertRedirect();
        $this->assertSame(2, GymRacha::meta($this->user->fresh()));

        $this->put('/app/gym/meta', ['meta' => 0])->assertRedirect();
        $this->assertNull($this->user->fresh()->gym_goal);
        $this->put('/app/gym/meta', ['meta' => 8])->assertSessionHasErrors('meta');
    }

    public function test_racha_por_semanas_cumplidas(): void
    {
        $this->user->update(['gym_goal' => 2]);
        // Semana del 23 nov: 1 día (no cumple) → corta
        $this->entreno('2026-11-24');
        // Semanas del 30 nov y 7 dic: cumplen
        $this->entreno('2026-12-01');
        $this->entreno('2026-12-03');
        $this->entreno('2026-12-07');
        $this->entreno('2026-12-07', hora: '20:00'); // mismo día: cuenta una vez
        $this->entreno('2026-12-10');
        // Esta semana (14 dic): 1 día hasta ahora → aún en juego, no rompe
        $this->entreno('2026-12-14');

        $r = GymRacha::calcular($this->user->fresh());
        $this->assertSame(2, $r['actual']);
        $this->assertSame(1, $r['semana']);
        $this->assertSame(1, $r['faltan']);
        $this->assertFalse($r['cumplida']);
        $this->assertFalse($r['enRiesgo']);

        // Cumple esta semana: suma
        $this->entreno('2026-12-16', hora: '07:00');
        $r = GymRacha::calcular($this->user->fresh());
        $this->assertSame(3, $r['actual']);
        $this->assertTrue($r['cumplida']);
        $this->assertSame(3, $r['mejor']);
    }

    public function test_semana_sin_cumplir_rompe_la_racha_y_queda_la_mejor(): void
    {
        $this->user->update(['gym_goal' => 1]);
        foreach (['2026-11-02', '2026-11-09', '2026-11-16'] as $d) {
            $this->entreno($d);
        }
        // Semana del 23 nov y del 30 nov sin entrenar; 7 dic sí
        $this->entreno('2026-12-08');

        $r = GymRacha::calcular($this->user->fresh());
        $this->assertSame(1, $r['actual']); // solo la semana pasada; esta aún no cuenta
        $this->assertSame(3, $r['mejor']);
    }

    public function test_en_riesgo_y_perdida(): void
    {
        // Miércoles: quedan miércoles a domingo (5 días)
        $this->user->update(['gym_goal' => 5]);
        $r = GymRacha::calcular($this->user->fresh());
        $this->assertTrue($r['enRiesgo']);
        $this->assertFalse($r['perdida']);

        $this->user->update(['gym_goal' => 6]);
        $this->assertTrue(GymRacha::calcular($this->user->fresh())['perdida']);

        // Si ya entrenó hoy, hoy no cuenta como día disponible
        $this->user->update(['gym_goal' => 5]);
        $this->entreno('2026-12-16', hora: '07:00');
        $r = GymRacha::calcular($this->user->fresh());
        $this->assertSame(4, $r['faltan']);
        $this->assertSame(4, $r['quedan']);
        $this->assertTrue($r['enRiesgo']);
    }

    public function test_calendario_del_mes(): void
    {
        $this->user->routines()->create(['name' => 'Pierna', 'days' => [5]]); // viernes
        $this->entreno('2026-12-01', 4);
        $this->entreno('2026-12-02', 12);
        $this->entreno('2026-12-03', 25);
        $this->entreno('2026-11-20');

        $r = $this->get('/app/gym/calendario')->assertOk()
            ->assertSee('Diciembre 2026')
            ->assertSee('Toca: Pierna');
        $dias = collect($r->viewData('semanas'))->flatten(1)->keyBy('fecha');
        $this->assertSame(1, $dias['2026-12-01']['nivel']);
        $this->assertSame(2, $dias['2026-12-02']['nivel']);
        $this->assertSame(3, $dias['2026-12-03']['nivel']);
        $this->assertSame(['Pierna'], $dias['2026-12-18']['toca']); // viernes que viene
        $this->assertSame([], $dias['2026-12-11']['toca']);          // viernes pasado: ya no
        $this->assertSame(3, $r->viewData('cifras')['dias']);
        $this->assertSame(41, $r->viewData('cifras')['series']);

        // Otro mes; el futuro no se puede abrir (muestra el actual)
        $this->get('/app/gym/calendario?mes=2026-11')->assertOk()->assertSee('Noviembre 2026');
        $this->get('/app/gym/calendario?mes=2027-03')->assertOk()->assertSee('Diciembre 2026');
        $this->get('/app/gym/calendario?mes=basura')->assertOk()->assertSee('Diciembre 2026');

        // La racha también sale en el inicio del gym
        $this->get('/app/gym')->assertOk()->assertSee('de racha')->assertSee('Ver calendario');
    }
}
