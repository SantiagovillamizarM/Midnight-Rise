<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use App\Support\GymAlertas;
use App\Support\GymSuperseries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Superseries: ejercicios que se alternan sin descanso. */
class GymSuperseriesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_etiquetas(): void
    {
        $this->assertSame([null, 'A1', 'A2', null, 'B1', 'B2', 'B3'], GymSuperseries::etiquetas([false, false, true, false, false, true, true]));
        $this->assertSame([null], GymSuperseries::etiquetas([false]));
        $this->assertSame('AA', GymSuperseries::letra(26));
    }

    public function test_la_rutina_guarda_las_superseries_y_el_entreno_las_hereda(): void
    {
        $this->post('/app/gym/rutinas', [
            'nombre' => 'Brazo',
            'ejercicios' => [
                ['nombre' => 'Curl con barra', 'musculo' => 'brazo', 'series' => 3, 'reps' => '8-12', 'superserie' => 1], // el primero no puede
                ['nombre' => 'Extensión de tríceps en polea', 'musculo' => 'brazo', 'series' => 3, 'reps' => '10-12', 'superserie' => 1],
                ['nombre' => 'Elevaciones laterales', 'musculo' => 'hombro', 'series' => 2, 'reps' => '12-15', 'superserie' => 0],
            ],
        ])->assertRedirect('/app/gym');

        $rutina = $this->user->routines()->first();
        $this->assertSame([false, true, false], $rutina->exercises->map(fn ($e) => (bool) $e->pivot->superset)->all());

        // El inicio del gym (para empezar sin señal) lo trae
        $datos = $this->get('/app/gym')->assertOk()->viewData('offline');
        $this->assertSame([false, true, false], collect($datos['rutinas'][0]['ejercicios'])->pluck('superserie')->all());

        // Empezar desde el servidor
        $this->post('/app/gym/entrenos', ['rutina' => $rutina->id])->assertRedirect('/app/gym/en-vivo');
        $w = Workout::first();
        $this->assertSame([0 => 'A1', 1 => 'A2', 2 => null], $w->etiquetasSuperserie());
    }

    public function test_sincronizar_guarda_y_devuelve_la_superserie(): void
    {
        $uuid = (string) Str::uuid();
        $this->putJson('/app/gym/sincronizar', $this->entreno($uuid, [false, true, true]))->assertOk();
        $w = Workout::where('uuid', $uuid)->first();
        $this->assertSame([0 => 'A1', 1 => 'A2', 2 => 'A3'], $w->etiquetasSuperserie());

        $datos = $this->get('/app/gym/en-vivo')->viewData('datos');
        $this->assertSame([false, true, true], collect($datos['servidor']['ejercicios'])->pluck('superserie')->all());
    }

    public function test_al_terminar_sin_el_primero_de_la_superserie_el_otro_queda_suelto(): void
    {
        $uuid = (string) Str::uuid();
        // Press (solo), luego superserie Curl + Tríceps; el curl no se hizo
        $d = $this->entreno($uuid, [false, false, true], hechas: [true, false, true]);
        $d['fin'] = now()->toIso8601String();
        $this->putJson('/app/gym/sincronizar', $d)->assertOk();

        $w = Workout::where('uuid', $uuid)->first();
        $this->assertSame([0 => null, 2 => null], $w->etiquetasSuperserie());
    }

    public function test_pasar_de_un_ejercicio_a_otro_de_la_superserie_no_es_descanso_corto(): void
    {
        // Dos ejercicios aislados alternados cada 20 s: en superserie no hay alerta de descanso corto
        foreach ([[false, true], [false, false]] as $k => $juntos) {
            $w = new Workout(['name' => 'Brazo', 'started_at' => now()->subHour()]);
            $w->user()->associate($this->user);
            $w->save();
            $curl = $this->user->exercises()->firstOrCreate(['name' => 'Curl con barra'], ['muscle' => 'brazo']);
            $tri = $this->user->exercises()->firstOrCreate(['name' => 'Extensión de tríceps en polea'], ['muscle' => 'brazo']);
            $t = now()->subMinutes(30);
            for ($i = 0; $i < 4; $i++) {
                $w->sets()->create(['exercise_id' => $curl->id, 'position' => 0, 'weight' => 20, 'reps' => 10, 'done' => true, 'done_at' => $t->copy(), 'superset' => $juntos[0]]);
                $w->sets()->create(['exercise_id' => $tri->id, 'position' => 1, 'weight' => 20, 'reps' => 10, 'done' => true, 'done_at' => $t->copy()->addSeconds(20), 'superset' => $juntos[1]]);
                $t->addSeconds(150);
            }
            $metodo = new \ReflectionMethod(GymAlertas::class, 'descansoMuyCorto');
            $r = $metodo->invoke(null, $this->user, $w, ['segundos' => 45, 'veces' => 3], []);
            $k === 0 ? $this->assertNull($r) : $this->assertNotNull($r);
            $w->delete();
        }
    }

    public function test_editar_entreno_cambia_la_superserie(): void
    {
        $uuid = (string) Str::uuid();
        $d = $this->entreno($uuid, [false, false, false]);
        $d['fin'] = now()->toIso8601String();
        $this->putJson('/app/gym/sincronizar', $d)->assertOk();
        $w = Workout::where('uuid', $uuid)->first();

        $bloques = $this->get("/app/gym/entrenos/{$w->id}/editar")->viewData('bloques');
        $ejercicios = collect($bloques)->map(fn ($b, $i) => [
            'nombre' => $b['nombre'], 'musculo' => $b['musculo'], 'superserie' => $i === 2 ? 1 : 0,
            'series' => collect($b['series'])->map(fn ($s) => ['id' => $s['id'], 'peso' => $s['peso'], 'reps' => $s['reps']])->all(),
        ])->all();
        $this->put("/app/gym/entrenos/{$w->id}", [
            'nombre' => 'Torso', 'fecha' => now('America/Bogota')->subDay()->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 60,
            'ejercicios' => $ejercicios,
        ])->assertRedirect();

        $this->assertSame([0 => null, 1 => 'A1', 2 => 'A2'], $w->fresh()->etiquetasSuperserie());
        $this->get("/app/gym/entrenos/{$w->id}")->assertSee('A1')->assertSee('A2');
    }

    private function entreno(string $uuid, array $juntos, ?array $hechas = null): array
    {
        $nombres = ['Press banca', 'Curl con barra', 'Extensión de tríceps en polea'];

        return [
            'uuid' => $uuid,
            'nombre' => 'Torso',
            'inicio' => now()->subHour()->toIso8601String(),
            'ejercicios' => collect($juntos)->map(fn ($j, $i) => [
                'id' => null, 'nombre' => $nombres[$i], 'musculo' => null, 'posicion' => $i, 'superserie' => $j,
                'series' => [['uid' => "s{$i}", 'peso' => 20, 'reps' => 10, 'objetivo' => null, 'hecha' => $hechas[$i] ?? true, 'hecha_en' => now()->toIso8601String()]],
            ])->all(),
        ];
    }
}
