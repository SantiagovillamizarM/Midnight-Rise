<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use App\Support\GymProgresion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sugerir el próximo peso (doble progresión). */
class GymProgresionTest extends TestCase
{
    use RefreshDatabase;

    private static function s(array $pares): array
    {
        return array_map(fn ($p) => ['peso' => $p[0], 'reps' => $p[1]], $pares);
    }

    public function test_llego_al_tope_en_todas_sube(): void
    {
        $r = GymProgresion::sugerir(self::s([[60, 12], [60, 12], [60, 12]]), '8-12', 'pecho', 'Press banca');
        $this->assertSame('subir', $r['accion']);
        $this->assertSame(62.5, $r['peso']);
        $this->assertSame('Sube a 62,5 kg', $r['titulo']);
        $this->assertSame('8-12', $r['reps']);
    }

    public function test_cuanto_sube_segun_el_ejercicio(): void
    {
        $sube = fn ($peso, $musculo, $nombre) => GymProgresion::sugerir(self::s([[$peso, 10], [$peso, 10]]), '8-10', $musculo, $nombre)['peso'];

        $this->assertSame(105.0, $sube(100, 'pierna', 'Sentadilla'));            // pierna compuesto: 5 kg
        $this->assertSame(42.5, $sube(40, 'espalda', 'Remo con barra'));          // 2,5 kg
        $this->assertSame(14.0, $sube(12, 'hombro', 'Elevaciones laterales'));   // mancuernas: de 2 en 2
        $this->assertSame(60.0, $sube(55, 'pierna', 'Extensión de cuádriceps')); // máquina pesada: 5
        $this->assertSame(9.0, $sube(8, 'brazo', 'Curl con mancuernas'));        // liviano: 1 kg
    }

    public function test_dentro_del_rango_repite_el_peso(): void
    {
        $r = GymProgresion::sugerir(self::s([[60, 10], [60, 9], [60, 8]]), '8-12', 'pecho', 'Press banca');
        $this->assertSame('mantener', $r['accion']);
        $this->assertSame(60.0, $r['peso']);
        $this->assertSame('Repite 60 kg', $r['titulo']);
        $this->assertStringContainsString('10, 9 y 8 reps', $r['porque']);
        $this->assertStringContainsString('hasta llegar a 12', $r['porque']);
    }

    public function test_si_una_serie_no_llego_al_tope_no_sube(): void
    {
        $r = GymProgresion::sugerir(self::s([[60, 12], [60, 12], [60, 11]]), '8-12', 'pecho', 'Press banca');
        $this->assertSame('mantener', $r['accion']);
    }

    public function test_sin_llegar_al_minimo_baja(): void
    {
        $r = GymProgresion::sugerir(self::s([[100, 5], [100, 4], [100, 4]]), '8-12', 'pierna', 'Sentadilla');
        $this->assertSame('bajar', $r['accion']);
        $this->assertSame(90.0, $r['peso']);
        $this->assertStringContainsString('menos de 8', $r['porque']);
    }

    public function test_las_series_de_calentamiento_no_cuentan(): void
    {
        // 40 × 12 es calentamiento: lo que manda es 80 × 8, 8 (rango 6-8 → sube)
        $r = GymProgresion::sugerir(self::s([[40, 12], [80, 8], [80, 8]]), '6-8', 'pierna', 'Sentadilla');
        $this->assertSame('subir', $r['accion']);
        $this->assertSame(85.0, $r['peso']);
    }

    public function test_sin_rutina_usa_un_rango_segun_el_tipo(): void
    {
        // Compuesto sin objetivo: 6-10. Con 10 en todas, sube.
        $this->assertSame('subir', GymProgresion::sugerir(self::s([[60, 10], [60, 10]]), null, 'pecho', 'Press banca')['accion']);
        // Aislado sin objetivo: 8-12. Con 10, mantiene.
        $r = GymProgresion::sugerir(self::s([[12, 10], [12, 10]]), null, 'brazo', 'Curl con mancuernas');
        $this->assertSame(['mantener', '8-12'], [$r['accion'], $r['reps']]);
    }

    public function test_reps_fijas(): void
    {
        $this->assertSame('subir', GymProgresion::sugerir(self::s([[100, 5], [100, 5], [100, 5]]), '5', 'pierna', 'Sentadilla')['accion']);
        $this->assertSame('mantener', GymProgresion::sugerir(self::s([[100, 5], [100, 4]]), '5', 'pierna', 'Sentadilla')['accion']);
    }

    public function test_peso_corporal(): void
    {
        $r = GymProgresion::sugerir(self::s([[null, 8], [null, 7], [null, 6]]), '6-10', 'espalda', 'Dominadas');
        $this->assertSame(['reps', null], [$r['accion'], $r['peso']]);
        $this->assertStringContainsString('8, 7 y 6 reps', $r['porque']);

        $r = GymProgresion::sugerir(self::s([[null, 10], [null, 10], [0, 10]]), '6-10', 'espalda', 'Dominadas');
        $this->assertSame('lastre', $r['accion']);

        // Sin rutina no sabe el tope: pide lastre recién desde 20 reps
        $this->assertSame('reps', GymProgresion::sugerir(self::s([[null, 15]]), null, 'pecho', 'Flexiones')['accion']);
        $this->assertSame('lastre', GymProgresion::sugerir(self::s([[null, 20], [null, 22]]), null, 'pecho', 'Flexiones')['accion']);
    }

    public function test_sin_sugerencia_para_cardio_o_sin_datos(): void
    {
        $this->assertNull(GymProgresion::sugerir(self::s([[null, 20]]), null, 'cardio', 'Caminadora'));
        $this->assertNull(GymProgresion::sugerir([], '8-12', 'pecho', 'Press banca'));
        $this->assertNull(GymProgresion::sugerir(self::s([[60, null], [60, 0]]), '8-12', 'pecho', 'Press banca'));
    }

    public function test_rango(): void
    {
        $this->assertSame([8, 12], GymProgresion::rango('8-12'));
        $this->assertSame([10, 10], GymProgresion::rango('10'));
        $this->assertSame([8, 12], GymProgresion::rango('12-8'));
        $this->assertNull(GymProgresion::rango('libre'));
        $this->assertNull(GymProgresion::rango(null));
    }

    public function test_llega_a_la_pantalla_en_vivo_y_a_la_del_ejercicio(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $press = $user->exercises()->create(['name' => 'Press banca', 'muscle' => 'pecho']);
        $rutina = $user->routines()->create(['name' => 'Empuje']);
        $rutina->exercises()->attach($press->id, ['position' => 0, 'sets' => 3, 'reps' => '6-8']);

        $w = new Workout(['name' => 'Empuje', 'started_at' => now()->subDays(2), 'finished_at' => now()->subDays(2)->addHour()]);
        $w->user()->associate($user);
        $w->save();
        foreach ([8, 8, 8] as $reps) {
            $w->sets()->create(['exercise_id' => $press->id, 'weight' => 60, 'reps' => $reps, 'done' => true]);
        }

        $datos = $this->get('/app/gym/en-vivo')->assertOk()->viewData('datos');
        $sug = json_decode(json_encode($datos['sugerencias']), true)[$press->id];
        $this->assertSame('mantener', $sug['']['accion']); // sin rutina: 6-10, hizo 8
        $this->assertSame('subir', $sug['6-8']['accion']);   // en la rutina: 6-8, llegó al tope
        $this->assertSame(62.5, $sug['6-8']['peso']);

        $this->get("/app/gym/ejercicios/{$press->id}")->assertSee('Próxima vez: Sube a 62,5 kg');
    }
}
