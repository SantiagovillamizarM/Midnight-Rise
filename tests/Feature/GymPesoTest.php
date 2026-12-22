<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\GymPeso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Peso corporal: anotar, tendencia, ritmo y página. */
class GymPesoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 08:00', 'America/Bogota'));
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_anotar_uno_por_dia_con_coma_y_validar(): void
    {
        $this->post('/app/gym/peso', ['peso' => '72,5', 'fecha' => '2026-12-16'])->assertRedirect('/app/gym/peso');
        $this->post('/app/gym/peso', ['peso' => '72,1', 'fecha' => '2026-12-16'])->assertRedirect(); // el mismo día: reemplaza
        $this->assertSame(1, $this->user->bodyWeights()->count());
        $this->assertSame(72.1, $this->user->bodyWeights()->first()->weight);

        $this->post('/app/gym/peso', ['peso' => '72', 'fecha' => '2026-12-17'])->assertSessionHasErrors('fecha'); // futuro
        $this->post('/app/gym/peso', ['peso' => '7', 'fecha' => '2026-12-15'])->assertSessionHasErrors('peso');
        $this->post('/app/gym/peso', ['peso' => 'abc', 'fecha' => '2026-12-15'])->assertSessionHasErrors('peso');
        $this->assertSame(1, $this->user->bodyWeights()->count());
    }

    public function test_borrar_solo_lo_suyo(): void
    {
        $r = $this->user->bodyWeights()->create(['date' => '2026-12-10', 'weight' => 70]);
        $otro = User::factory()->create()->bodyWeights()->create(['date' => '2026-12-10', 'weight' => 80]);

        $this->delete("/app/gym/peso/{$otro->id}")->assertNotFound();
        $this->delete("/app/gym/peso/{$r->id}")->assertRedirect();
        $this->assertSame(0, $this->user->bodyWeights()->count());
        $this->assertSame(1, $otro->user->bodyWeights()->count());
    }

    public function test_tendencia_y_ritmo(): void
    {
        // Baja 0,5 kg por semana, con ruido de ±0,4 día a día
        foreach (range(0, 27) as $i) {
            $fecha = Carbon::parse('2026-12-16')->subDays(27 - $i)->format('Y-m-d');
            $this->user->bodyWeights()->create(['date' => $fecha, 'weight' => 80 - $i * 0.5 / 7 + ($i % 2 ? 0.4 : -0.4)]);
        }
        $registros = GymPeso::registros($this->user);
        $this->assertSame(28, $registros->count());
        // La tendencia (promedio de 7 días) quita casi todo el ruido
        $this->assertEqualsWithDelta(80 - 24 * 0.5 / 7, $registros->last()['tendencia'], 0.1);

        $ritmo = GymPeso::ritmo($registros, Carbon::parse('2026-12-16'));
        $this->assertEqualsWithDelta(-0.5, $ritmo, 0.1);
        $this->assertSame('bien', GymPeso::consejo($ritmo, 78)['nivel']);
        $this->assertSame('alto', GymPeso::consejo(-1.2, 78)['nivel']);
        $this->assertSame('medio', GymPeso::consejo(0.6, 78)['nivel']);
    }

    public function test_ritmo_necesita_datos_suficientes(): void
    {
        $this->user->bodyWeights()->create(['date' => '2026-12-14', 'weight' => 70]);
        $this->user->bodyWeights()->create(['date' => '2026-12-15', 'weight' => 70.2]);
        $this->user->bodyWeights()->create(['date' => '2026-12-16', 'weight' => 70.1]);
        $this->assertNull(GymPeso::ritmo(GymPeso::registros($this->user), Carbon::parse('2026-12-16'))); // solo 2 días de diferencia
    }

    public function test_pagina_e_inicio(): void
    {
        $this->get('/app/gym/peso')->assertOk()->assertSee('Anota tu peso');
        $this->get('/app/gym')->assertOk()->assertSee('Peso corporal');

        foreach (['2026-11-10' => 75, '2026-11-20' => 74.6, '2026-12-01' => 74.2, '2026-12-16' => 73.6] as $f => $p) {
            $this->user->bodyWeights()->create(['date' => $f, 'weight' => $p]);
        }
        $r = $this->get('/app/gym/peso?rango=1a')->assertOk()->assertSee('73,6')->assertSee('Cambiar el de hoy');
        $this->assertNotNull($r->viewData('grafica'));
        $this->assertSame(4, $r->viewData('grafica')['puntos']->count());
        $this->assertSame(3, $this->get('/app/gym/peso?rango=1m')->viewData('grafica')['puntos']->count());
        $this->get('/app/gym')->assertSeeText('73,6 kg');
    }
}
