<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DeporteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Push::fingir();
    }

    protected function tearDown(): void
    {
        Push::$fingidos = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_la_pagina_abre(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/deporte')->assertOk()->assertSee('Deporte');
    }

    public function test_registrar_una_carrera_y_sus_marcas(): void
    {
        $this->actingAs(User::factory()->create());

        $r = $this->postJson('/api/deporte/sesiones', ['sport' => 'correr', 'fecha' => '2027-03-01', 'duracion' => 1500, 'distancia' => 5000, 'vueltas' => [300, 300, 300, 300, 300]])
            ->assertCreated()->json();
        $claves = array_column($r['records'], 'clave');
        $this->assertContains('correr-5000', $claves);
        $this->assertContains('correr-ritmo', $claves);
        $this->assertSame([300, 300, 300, 300, 300], $r['sesion']['vueltas']);

        // Una más lenta no rompe el récord de ritmo, pero sí la de más distancia
        $r2 = $this->postJson('/api/deporte/sesiones', ['sport' => 'correr', 'fecha' => '2027-03-03', 'duracion' => 3600, 'distancia' => 10000])->json();
        $this->assertNotContains('correr-ritmo', array_column($r2['records'], 'clave'));
        $this->assertContains('correr-distancia', array_column($r2['records'], 'clave'));

        $marcas = collect($this->getJson('/api/deporte')->assertOk()->json('marcas'))->keyBy('clave');
        $this->assertSame('5:00 /km', $marcas['correr-ritmo']['valor']);
        $this->assertSame('25:00', $marcas['correr-5000']['valor']);
        $this->assertSame('1:00:00', $marcas['correr-10000']['valor']);
        $this->assertSame('10 km', $marcas['correr-distancia']['valor']);
    }

    public function test_partidos_de_equipo(): void
    {
        $this->actingAs(User::factory()->create());

        $s = $this->postJson('/api/deporte/sesiones', ['sport' => 'futbol', 'fecha' => '2027-03-01', 'partido' => true, 'rival' => 'Los Tigres',
            'a_favor' => 4, 'en_contra' => 1, 'goles' => 2, 'asistencias' => 1, 'minutos' => 90, 'posicion' => 'Delantero', 'distancia' => 9000])->assertCreated()->json('sesion');
        $this->assertSame(['ganado', 2, null], [$s['resultado'], $s['goles'], $s['distancia']]);
        $marcas = collect($this->getJson('/api/deporte')->json('marcas'))->keyBy('clave');
        $this->assertSame('4 – 1', $marcas['futbol-goleada']['valor']);
        $this->assertSame('2 goles', $marcas['futbol-goles']['valor']);
    }

    public function test_validaciones_y_ajenos(): void
    {
        $ajena = User::factory()->create()->sportSessions()->create(['sport' => 'correr', 'date' => '2027-03-01']);
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/deporte/sesiones', ['sport' => 'quidditch', 'fecha' => '2027-03-01'])->assertJsonValidationErrors('sport');
        $this->postJson('/api/deporte/sesiones', ['sport' => 'correr'])->assertJsonValidationErrors('fecha');
        $this->patchJson("/api/deporte/sesiones/{$ajena->id}", ['sport' => 'correr', 'fecha' => '2027-03-01'])->assertNotFound();
        $this->deleteJson("/api/deporte/sesiones/{$ajena->id}")->assertNotFound();
        $this->assertCount(0, $this->getJson('/api/deporte')->json('sesiones'));
    }

    public function test_deportes_propios(): void
    {
        $this->actingAs(User::factory()->create());

        $d = $this->postJson('/api/deporte/deportes', ['nombre' => 'Escalada', 'tipo' => 'generico'])->assertCreated()->json();
        $this->postJson('/api/deporte/sesiones', ['sport' => $d['clave'], 'fecha' => '2027-03-01', 'duracion' => 5400])->assertCreated();
        $this->assertContains('Escalada', array_column($this->getJson('/api/deporte')->json('deportes'), 'nombre'));

        // Al borrarlo se van sus sesiones
        $this->deleteJson('/api/deporte/deportes/'.substr($d['clave'], 1))->assertOk();
        $this->assertCount(0, $this->getJson('/api/deporte')->json('sesiones'));
    }

    public function test_metas_y_semanas(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-03 12:00', 'America/Bogota')); // miércoles
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/deporte/metas', ['metrica' => 'km', 'meta' => 20])->assertCreated();
        $this->postJson('/api/deporte/metas', ['metrica' => 'sesiones', 'sport' => 'futbol', 'meta' => 2])->assertCreated();
        $this->postJson('/api/deporte/metas', ['metrica' => 'pasos', 'meta' => 2])->assertJsonValidationErrors('metrica');
        $this->postJson('/api/deporte/sesiones', ['sport' => 'correr', 'fecha' => '2027-03-01', 'duracion' => 1800, 'distancia' => 6500]);
        $this->postJson('/api/deporte/sesiones', ['sport' => 'futbol', 'fecha' => '2027-03-02', 'duracion' => 3600]);
        $this->postJson('/api/deporte/sesiones', ['sport' => 'correr', 'fecha' => '2027-02-25', 'distancia' => 5000]); // semana pasada

        $j = $this->getJson('/api/deporte')->json();
        $this->assertCount(8, $j['semanas']);
        $this->assertSame(['2027-03-01', 2, 6500], [end($j['semanas'])['inicio'], end($j['semanas'])['sesiones'], end($j['semanas'])['metros']]);
        $this->assertSame([6.5, 1], array_column($j['metas'], 'lleva'));
    }

    public function test_agendado_aparece_en_el_calendario_y_avisa(): void
    {
        $u = User::factory()->create();
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.ejemplo.com/1', 'p256dh' => 'clave', 'auth' => 'auth']);
        $this->actingAs($u);
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'America/Bogota'));
        $this->postJson('/api/deporte/sesiones', ['sport' => 'futbol', 'fecha' => '2027-03-05', 'hora' => '19:00', 'partido' => true, 'rival' => 'Los Tigres', 'plan' => true, 'aviso' => 60, 'goles' => 3])
            ->assertCreated()->assertJsonPath('sesion.goles', null)->assertJsonPath('sesion.plan', true);

        $cal = $this->getJson('/api/calendario?desde=2027-03-01&hasta=2027-03-07')->json('deporte');
        $this->assertSame([['Fútbol vs Los Tigres', true]], array_map(fn ($d) => [$d['title'], $d['plan']], $cal));

        Carbon::setTestNow(Carbon::parse('2027-03-05 18:00', 'America/Bogota'));
        $this->artisan('deporte:avisar');
        $this->artisan('deporte:avisar');
        $this->assertCount(1, Push::$fingidos);
        $this->assertSame(['Partido de Fútbol vs Los Tigres', 'En 1 h · 7:00 p. m.'], [Push::$fingidos[0][1]['title'], Push::$fingidos[0][1]['body']]);
    }

    public function test_calorias_estimadas_con_el_peso_de_ese_dia(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Sin peso registrado: 70 kg. Correr 30 min a 10 km/h → MET 10,5 → 10,5 × 70 × 0,5 ≈ 368
        $s = $this->postJson('/api/deporte/sesiones', ['sport' => 'correr', 'fecha' => '2027-03-01', 'duracion' => 1800, 'distancia' => 5000])->json('sesion');
        $this->assertSame(368, $s['calorias']);
        $this->assertFalse($s['calorias_propias']);

        // Con peso: se usa el de esa fecha (80 kg) aunque después haya otro
        $user->bodyWeights()->create(['date' => '2027-02-01', 'weight' => 80]);
        $user->bodyWeights()->create(['date' => '2027-04-01', 'weight' => 60]);
        $yoga = $this->postJson('/api/deporte/sesiones', ['sport' => 'yoga', 'fecha' => '2027-03-02', 'duracion' => 3600])->json('sesion');
        $this->assertSame(200, $yoga['calorias']); // 2,5 × 80 × 1

        // Más rápido quema más
        $rapido = $this->postJson('/api/deporte/sesiones', ['sport' => 'bici', 'fecha' => '2027-03-03', 'duracion' => 3600, 'distancia' => 32000])->json('sesion');
        $lento = $this->postJson('/api/deporte/sesiones', ['sport' => 'bici', 'fecha' => '2027-03-03', 'duracion' => 3600, 'distancia' => 15000])->json('sesion');
        $this->assertGreaterThan($lento['calorias'] * 3, $rapido['calorias']);

        // Las del reloj se respetan; al borrarlas se vuelven a estimar
        $this->patchJson("/api/deporte/sesiones/{$yoga['id']}", ['sport' => 'yoga', 'fecha' => '2027-03-02', 'duracion' => 3600, 'calorias' => 250])
            ->assertOk()->assertJsonPath('sesion.calorias', 250)->assertJsonPath('sesion.calorias_propias', true);
        $this->patchJson("/api/deporte/sesiones/{$yoga['id']}", ['sport' => 'yoga', 'fecha' => '2027-03-02', 'duracion' => 1800])
            ->assertJsonPath('sesion.calorias', 100)->assertJsonPath('sesion.calorias_propias', false);

        // Lo agendado no tiene calorías
        $this->postJson('/api/deporte/sesiones', ['sport' => 'futbol', 'fecha' => '2027-05-01', 'plan' => true, 'calorias' => 500])->assertJsonPath('sesion.calorias', null);

        $this->getJson('/api/deporte')->assertJsonPath('peso.kg', 60)->assertJsonPath('peso.real', true);
    }

    public function test_meta_de_calorias(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-03 12:00', 'America/Bogota'));
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/deporte/metas', ['metrica' => 'kcal', 'meta' => 1000])->assertCreated();
        $this->postJson('/api/deporte/sesiones', ['sport' => 'yoga', 'fecha' => '2027-03-02', 'duracion' => 3600]); // 175 kcal

        $d = $this->getJson('/api/deporte')->json();
        $this->assertSame(175, end($d['semanas'])['calorias']);
        $this->assertSame(175, $d['metas'][0]['lleva']);
    }
}
