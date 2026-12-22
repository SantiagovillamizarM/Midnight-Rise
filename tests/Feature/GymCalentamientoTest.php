<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Support\Gym;
use App\Support\GymProgresion;
use App\Support\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Series de calentamiento: se guardan, se ven, pero no cuentan como trabajo. */
class GymCalentamientoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function serie(string $uid, ?float $peso, ?int $reps, bool $calentamiento = false, bool $hecha = true): array
    {
        return ['uid' => $uid, 'peso' => $peso, 'reps' => $reps, 'objetivo' => $calentamiento ? null : '8-12',
            'hecha' => $hecha, 'calentamiento' => $calentamiento, 'hecha_en' => $hecha ? now()->toIso8601String() : null];
    }

    private function subir(array $series, array $extra = [], ?string $uuid = null)
    {
        return $this->putJson('/app/gym/sincronizar', array_merge([
            'uuid' => $uuid ?? (string) Str::uuid(),
            'nombre' => 'Pierna',
            'inicio' => now()->subMinutes(40)->toIso8601String(),
            'ejercicios' => [['id' => null, 'nombre' => 'Sentadilla', 'musculo' => 'pierna', 'posicion' => 0, 'series' => $series]],
        ], $extra));
    }

    /** Entreno terminado hace $dias con [peso, reps, calentamiento]. */
    private function pasado(int $dias, Exercise $e, array $series): Workout
    {
        $w = new Workout(['name' => 'Pierna', 'started_at' => now()->subDays($dias), 'finished_at' => now()->subDays($dias)->addHour()]);
        $w->user()->associate($this->user);
        $w->save();
        foreach ($series as [$peso, $reps, $cal]) {
            $w->sets()->create(['exercise_id' => $e->id, 'weight' => $peso, 'reps' => $reps, 'done' => true, 'warmup' => $cal, 'done_at' => $w->started_at]);
        }

        return $w;
    }

    public function test_se_guarda_y_vuelve_al_celular(): void
    {
        $uuid = (string) Str::uuid();
        // El calentamiento se agregó después (uid y id mayores), pero vuelve primero
        $this->subir([$this->serie('t1', 80, 10)], [], $uuid)->assertOk();
        $this->subir([$this->serie('c1', 40, 8, true), $this->serie('t1', 80, 10)], [], $uuid)->assertOk();

        $w = Workout::firstWhere('uuid', $uuid);
        $this->assertSame([false, true], $w->sets()->reorder('id')->pluck('warmup')->all());

        $series = $this->get('/app/gym/en-vivo')->viewData('datos')['servidor']['ejercicios'][0]['series']->all();
        $this->assertSame([true, false], array_column($series, 'calentamiento'));

        // Sin el campo (versión vieja de la app en el celular) es una serie normal
        $this->subir([['uid' => 'x', 'peso' => 50, 'reps' => 5, 'objetivo' => null, 'hecha' => true, 'hecha_en' => null]])->assertOk();
        $this->assertFalse(Workout::latest('id')->first()->sets()->first()->warmup);
    }

    public function test_no_cuenta_en_volumen_series_ni_records(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $this->pasado(10, $e, [[60, 8, false]]);
        // Un calentamiento raro con más peso que la serie de trabajo no es récord
        $w = $this->pasado(1, $e, [[20, 10, true], [100, 1, true], [70, 8, false], [70, 8, false]]);
        $w->load('sets');

        $this->assertSame(1120.0, $w->volumen());
        $this->assertSame([$e->id => 70.0], Gym::records($w));
        $this->assertSame([['peso' => 70.0, 'reps' => 8, 'rir' => null], ['peso' => 70.0, 'reps' => 8, 'rir' => null]], Gym::anteriores($this->user)[$e->id]);

        $this->get("/app/gym/entrenos/{$w->id}")->assertOk()
            ->assertSee('<dd>2</dd>', false)          // 2 series de trabajo
            ->assertSee('class="calent"', false);      // los calentamientos se ven, marcados
        $this->get("/app/gym/ejercicios/{$e->id}")->assertSee('70 × 8')->assertDontSee('100 × 1');
        $this->get('/app/gym/historial')->assertSee('2 series');
    }

    public function test_la_sugerencia_ignora_los_calentamientos(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        // Calentamientos con muchas reps y poco peso; trabajo 80 × 6
        $this->pasado(2, $e, [[40, 12, true], [60, 12, true], [80, 6, false], [80, 6, false]]);

        $s = GymProgresion::de($this->user, $e);
        $this->assertSame(['mantener', 80.0], [$s['accion'], $s['peso']]);
        $this->assertStringContainsString('6 y 6 reps', $s['porque']);
    }

    public function test_calentar_evita_la_alerta_y_el_calentamiento_no_dispara_alertas(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        foreach (range(30, 10, -4) as $d) {
            $this->pasado($d, $e, [[100, 5, false]]);
        }

        // En frío: avisa
        $frio = $this->subir([$this->serie('t1', 100, 5)])->json('alertas');
        $this->assertContains('sin-calentar', array_column($frio, 'id'));
        $this->putJson('/app/gym/sincronizar', ['uuid' => Workout::latest('id')->value('uuid'), 'nombre' => 'x', 'inicio' => now()->toIso8601String(), 'descartado' => true]);

        // Con calentamientos antes: no avisa. Y un calentamiento de 30 reps no dispara "reps muy altas"
        $uuid = (string) Str::uuid();
        $a1 = $this->subir([$this->serie('c1', 20, 30, true)], [], $uuid)->json('alertas');
        $this->assertSame([], array_values(array_filter(array_column($a1, 'id'), fn ($id) => $id !== 'sin-descanso')));
        $a2 = $this->subir([$this->serie('c1', 20, 30, true), $this->serie('t1', 100, 5)], [], $uuid)->json('alertas');
        $this->assertNotContains('sin-calentar', array_column($a2, 'id'));
    }

    public function test_editar_marca_y_desmarca_calentamientos(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $w = $this->pasado(1, $e, [[40, 10, false], [80, 8, false]]);
        [$s1, $s2] = $w->sets()->orderBy('id')->get()->all();
        $inicio = Zona::local($w->started_at);
        $base = ['nombre' => 'Pierna', 'fecha' => $inicio->format('Y-m-d'), 'hora' => $inicio->format('H:i'), 'duracion' => 60];

        $this->get("/app/gym/entrenos/{$w->id}/editar")->assertSee('data-calentamiento', false);

        $this->put("/app/gym/entrenos/{$w->id}", $base + ['ejercicios' => [['nombre' => 'Sentadilla', 'series' => [
            ['id' => $s1->id, 'peso' => '40', 'reps' => 10, 'calentamiento' => '1'],
            ['id' => $s2->id, 'peso' => '80', 'reps' => 8, 'calentamiento' => '0'],
        ]]]])->assertSessionHasNoErrors();
        $this->assertSame([true, false], $w->sets()->orderBy('id')->pluck('warmup')->all());

        // Solo calentamientos: no se puede
        $this->put("/app/gym/entrenos/{$w->id}", $base + ['ejercicios' => [['nombre' => 'Sentadilla', 'series' => [
            ['id' => $s1->id, 'peso' => '40', 'reps' => 10, 'calentamiento' => '1'],
        ]]]])->assertSessionHasErrors('ejercicios');
        $this->assertSame(2, $w->sets()->count());
    }
}
