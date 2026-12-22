<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Support\GymProgresion;
use App\Support\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** RIR: reps en reserva por serie (opcional). */
class GymRirTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function serie(string $uid, float $peso, int $reps, ?int $rir, bool $calentamiento = false): array
    {
        return ['uid' => $uid, 'peso' => $peso, 'reps' => $reps, 'rir' => $rir, 'objetivo' => null,
            'hecha' => true, 'calentamiento' => $calentamiento, 'hecha_en' => now()->toIso8601String()];
    }

    /** Termina un entreno por /sincronizar (como el celular) y devuelve las alertas. */
    private function terminar(array $ejercicios): array
    {
        return $this->putJson('/app/gym/sincronizar', [
            'uuid' => (string) Str::uuid(),
            'nombre' => 'Entreno',
            'inicio' => now()->subHour()->toIso8601String(),
            'fin' => now()->toIso8601String(),
            'ir' => true,
            'ejercicios' => $ejercicios,
        ])->assertOk()->json('alertas') ?? session('alertas', []);
    }

    private function pasado(int $dias, Exercise $e, array $series): void
    {
        $w = new Workout(['name' => 'Entreno', 'started_at' => now()->subDays($dias), 'finished_at' => now()->subDays($dias)->addHour()]);
        $w->user()->associate($this->user);
        $w->save();
        foreach ($series as [$peso, $reps, $rir]) {
            $w->sets()->create(['exercise_id' => $e->id, 'weight' => $peso, 'reps' => $reps, 'rir' => $rir, 'done' => true, 'done_at' => $w->started_at]);
        }
    }

    private function ids(array $alertas): array
    {
        return array_column($alertas, 'id');
    }

    public function test_se_guarda_y_vuelve_al_celular(): void
    {
        $uuid = (string) Str::uuid();
        $this->putJson('/app/gym/sincronizar', [
            'uuid' => $uuid, 'nombre' => 'Pierna', 'inicio' => now()->subMinutes(20)->toIso8601String(),
            'ejercicios' => [['id' => null, 'nombre' => 'Sentadilla', 'musculo' => 'pierna', 'posicion' => 0, 'series' => [
                $this->serie('c1', 40, 8, 4, true),   // calentamiento: el RIR no se guarda
                $this->serie('t1', 80, 8, 2),
                $this->serie('t2', 80, 7, null),       // no lo anotó
            ]]],
        ])->assertOk();

        $w = Workout::firstWhere('uuid', $uuid);
        $this->assertSame([null, 2, null], $w->sets->pluck('rir')->all());
        $series = $this->get('/app/gym/en-vivo')->viewData('datos')['servidor']['ejercicios'][0]['series']->all();
        $this->assertSame([null, 2, null], array_column($series, 'rir'));
        $this->get('/app/gym/en-vivo')->assertSee('id="rir-pref"', false);

        $this->putJson('/app/gym/sincronizar', [
            'uuid' => (string) Str::uuid(), 'nombre' => 'x', 'inicio' => now()->toIso8601String(),
            'ejercicios' => [['nombre' => 'Sentadilla', 'posicion' => 0, 'series' => [$this->serie('z', 80, 8, 9)]]],
        ])->assertUnprocessable();
    }

    public function test_resumen_y_editar(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Press banca', 'muscle' => 'pecho']);
        $this->pasado(1, $e, [[60, 10, 2], [60, 9, null]]);
        $w = Workout::first();
        [$s1, $s2] = $w->sets->all();

        $this->get("/app/gym/entrenos/{$w->id}")->assertSee('RIR 2');
        $this->get("/app/gym/entrenos/{$w->id}/editar")->assertSee('placeholder="–"', false);

        $inicio = Zona::local($w->started_at);
        $base = ['nombre' => 'Entreno', 'fecha' => $inicio->format('Y-m-d'), 'hora' => $inicio->format('H:i'), 'duracion' => 60];
        $this->put("/app/gym/entrenos/{$w->id}", $base + ['ejercicios' => [['nombre' => 'Press banca', 'series' => [
            ['id' => $s1->id, 'peso' => '60', 'reps' => 10, 'rir' => ''],
            ['id' => $s2->id, 'peso' => '60', 'reps' => 9, 'rir' => '0'],
        ]]]])->assertSessionHasNoErrors();
        $this->assertSame([null, 0], $w->sets()->pluck('rir')->all());

        $this->put("/app/gym/entrenos/{$w->id}", $base + ['ejercicios' => [['nombre' => 'Press banca', 'series' => [
            ['id' => $s1->id, 'peso' => '60', 'reps' => 10, 'rir' => '7'],
        ]]]])->assertSessionHasErrors();
    }

    public function test_la_sugerencia_sube_si_sobraban_reps(): void
    {
        $s = fn (array $rir) => array_map(fn ($r) => ['peso' => 60.0, 'reps' => 9, 'rir' => $r], $rir);

        $sube = GymProgresion::sugerir($s([3, 4, 5]), '8-12', 'pecho', 'Press banca');
        $this->assertSame(['subir', 62.5], [$sube['accion'], $sube['peso']]);
        $this->assertStringContainsString('reps en reserva', $sube['porque']);

        // Una serie exigente o sin anotar: se queda en doble progresión normal
        $this->assertSame('mantener', GymProgresion::sugerir($s([3, 4, 1]), '8-12', 'pecho', 'Press banca')['accion']);
        $this->assertSame('mantener', GymProgresion::sugerir($s([3, 4, null]), '8-12', 'pecho', 'Press banca')['accion']);
        // Por debajo del rango no sube aunque diga que le sobraban
        $bajo = array_map(fn ($r) => ['peso' => 60.0, 'reps' => 6, 'rir' => $r], [4, 4]);
        $this->assertNotSame('subir', GymProgresion::sugerir($bajo, '8-12', 'pecho', 'Press banca')['accion']);
    }

    public function test_alerta_lejos_del_fallo(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Press banca', 'muscle' => 'pecho']);
        $this->pasado(5, $e, array_fill(0, 8, [60, 10, 4]));

        $alertas = $this->terminar([['nombre' => 'Press banca', 'musculo' => 'pecho', 'posicion' => 0, 'series' => [
            $this->serie('a', 60, 10, 5), $this->serie('b', 60, 10, 4), $this->serie('c', 60, 10, 2),
        ]]]);
        $a = collect($alertas)->firstWhere('id', 'lejos-del-fallo');
        $this->assertNotNull($a);
        $this->assertStringContainsString('en el 91% de tus series (10 de 11)', $a['mensaje']);
        $this->assertNotContains('siempre-al-fallo', $this->ids($alertas));
    }

    public function test_alerta_siempre_al_fallo(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $this->pasado(3, $e, array_fill(0, 8, [100, 5, 0]));

        $alertas = $this->terminar([['nombre' => 'Sentadilla', 'musculo' => 'pierna', 'posicion' => 0, 'series' => [
            $this->serie('a', 100, 5, 0), $this->serie('b', 100, 5, 0), $this->serie('c', 100, 4, 1),
        ]]]);
        $a = collect($alertas)->firstWhere('id', 'siempre-al-fallo');
        $this->assertNotNull($a);
        $this->assertStringContainsString('en el 91% de tus series, incluidas 10 de ejercicios compuestos', $a['mensaje']);
    }

    public function test_sin_rir_hoy_o_con_pocos_datos_no_hay_alertas_de_rir(): void
    {
        $e = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $this->pasado(3, $e, array_fill(0, 12, [100, 5, 0]));

        // Hoy no anotó RIR
        $hoy = [['nombre' => 'Sentadilla', 'musculo' => 'pierna', 'posicion' => 0, 'series' => [
            $this->serie('a', 100, 5, null), $this->serie('b', 100, 5, null), $this->serie('c', 100, 5, null),
        ]]];
        $this->assertNotContains('siempre-al-fallo', $this->ids($this->terminar($hoy)));

        // Pocas series con RIR en total
        Workout::query()->delete();
        $this->pasado(3, $e, [[100, 5, 0]]);
        $hoy[0]['series'] = [$this->serie('a', 100, 5, 0), $this->serie('b', 100, 5, 0), $this->serie('c', 100, 5, 0)];
        $this->assertNotContains('siempre-al-fallo', $this->ids($this->terminar($hoy)));
    }
}
