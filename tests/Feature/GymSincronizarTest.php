<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** El gym sin internet: el celular manda el entreno completo (PUT /app/gym/sincronizar). */
class GymSincronizarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /** Un entreno como lo guarda el celular. */
    private function entreno(array $cambios = []): array
    {
        return array_merge([
            'uuid' => (string) Str::uuid(),
            'rutina' => null,
            'nombre' => 'Pierna',
            'inicio' => now()->subMinutes(30)->toIso8601String(),
            'fin' => null,
            'ejercicios' => [
                ['id' => null, 'nombre' => 'Sentadilla', 'musculo' => 'pierna', 'posicion' => 0, 'series' => [
                    ['uid' => 'a1', 'peso' => 40, 'reps' => 10, 'objetivo' => '8-12', 'hecha' => true, 'hecha_en' => now()->subMinutes(20)->toIso8601String()],
                    ['uid' => 'a2', 'peso' => 40, 'reps' => null, 'objetivo' => '8-12', 'hecha' => false, 'hecha_en' => null],
                ]],
            ],
        ], $cambios);
    }

    private function subir(array $entreno)
    {
        return $this->putJson('/app/gym/sincronizar', $entreno);
    }

    public function test_crea_el_entreno_y_reenviar_no_duplica_nada(): void
    {
        $e = $this->entreno();

        $r = $this->subir($e)->assertOk()->json();
        $this->subir($e)->assertOk();
        $this->subir($e)->assertOk();

        $this->assertSame(1, Workout::count());
        $w = Workout::first();
        $this->assertSame($e['uuid'], $w->uuid);
        $this->assertTrue($w->enCurso());
        $this->assertSame(2, $w->sets()->count());
        $this->assertSame(1, $this->user->exercises()->count());
        $this->assertSame($w->id, $r['id']);
        $this->assertSame($this->user->exercises()->first()->id, $r['ejercicios'][0]); // posición 0 → id del ejercicio creado
        $this->assertFalse($r['terminado']);

        // La hora de la serie es la del celular, no la de la subida
        $this->assertTrue($w->sets()->where('uid', 'a1')->first()->done_at->lt(now()->subMinutes(15)));
    }

    public function test_los_cambios_se_aplican_y_lo_que_se_quito_se_borra(): void
    {
        $e = $this->entreno();
        $this->subir($e);

        $e['ejercicios'][0]['series'][0]['peso'] = 45;
        array_pop($e['ejercicios'][0]['series']); // quitó la segunda serie
        $e['ejercicios'][] = ['id' => null, 'nombre' => 'Prensa', 'musculo' => 'pierna', 'posicion' => 1, 'series' => [
            ['uid' => 'b1', 'peso' => 100, 'reps' => 12, 'objetivo' => null, 'hecha' => true, 'hecha_en' => now()->toIso8601String()],
        ]];
        $r = $this->subir($e)->assertOk()->json();

        $w = Workout::first();
        $this->assertSame(['a1', 'b1'], $w->sets()->pluck('uid')->all());
        $this->assertSame(45.0, $w->sets()->where('uid', 'a1')->first()->weight);
        $this->assertSame([0, 1], array_map('intval', array_keys($r['ejercicios'])));
    }

    public function test_terminar_y_que_el_reintento_no_cambie_nada(): void
    {
        $e = $this->entreno(['fin' => now()->toIso8601String()]);

        $r = $this->subir($e + ['ir' => true])->assertOk()->json();
        $w = Workout::first();
        $this->assertFalse($w->enCurso());
        $this->assertSame(['a1'], $w->sets()->pluck('uid')->all()); // la serie sin hacer no se guarda
        $this->assertSame("/app/gym/entrenos/{$w->id}?listo=1", $r['url']);
        $this->get($r['url'])->assertOk()->assertSee('Pierna');

        // Llega otra vez lo mismo (la respuesta anterior se perdió por la señal)
        $e['ejercicios'][0]['series'][0]['peso'] = 999;
        $this->subir($e)->assertOk()->assertJson(['terminado' => true]);
        $this->assertSame(40.0, $w->sets()->first()->weight);
        $this->assertSame(1, Workout::count());
    }

    public function test_terminar_sin_ninguna_serie_hecha_lo_descarta(): void
    {
        $e = $this->entreno(['fin' => now()->toIso8601String()]);
        $e['ejercicios'][0]['series'][0]['hecha'] = false;

        $this->subir($e)->assertOk()->assertJson(['terminado' => true, 'url' => '/app/gym']);
        $this->assertSame(0, Workout::count());
    }

    public function test_descartar(): void
    {
        $e = $this->entreno();
        $this->subir($e);

        $this->subir($e + ['descartado' => true])->assertOk()->assertJson(['descartado' => true]);
        $this->assertSame(0, Workout::count());

        // Descartar algo que nunca llegó tampoco falla
        $this->subir($this->entreno(['descartado' => true]))->assertOk();
        $this->assertSame(0, Workout::count());
    }

    public function test_no_se_puede_tocar_el_entreno_de_otro(): void
    {
        $e = $this->entreno();
        $this->subir($e);

        $this->actingAs(User::factory()->create());
        $this->subir($e)->assertNotFound();
        $this->subir($e + ['descartado' => true])->assertNotFound();
        $this->assertSame(1, Workout::count());
    }

    public function test_sin_sesion_responde_401(): void
    {
        auth()->logout();
        $this->subir($this->entreno())->assertUnauthorized();
    }

    public function test_datos_invalidos(): void
    {
        $e = $this->entreno(['uuid' => 'no-es-uuid']);
        $this->subir($e)->assertUnprocessable();

        $e = $this->entreno();
        $e['ejercicios'][0]['series'][1]['uid'] = 'a1'; // uid repetido
        $this->subir($e)->assertUnprocessable();
    }

    public function test_alertas_al_subir_series_y_una_sola_vez(): void
    {
        $e = $this->entreno();
        $e['ejercicios'][0]['series'][0]['peso'] = 80; // principiante con mucho peso

        $alertas = $this->subir($e)->json('alertas');
        $this->assertContains('principiante-mucho-peso', array_column($alertas, 'id'));

        // Reenviar lo mismo no repite la alerta
        $this->assertNotContains('principiante-mucho-peso', array_column($this->subir($e)->json('alertas'), 'id'));
    }

    public function test_horas_del_celular_en_el_futuro_se_recortan(): void
    {
        $e = $this->entreno(['inicio' => now()->addDays(3)->toIso8601String()]);
        $e['ejercicios'][0]['series'][0]['hecha_en'] = now()->addDays(3)->toIso8601String();
        $this->subir($e)->assertOk();

        $w = Workout::first();
        $this->assertTrue($w->started_at->lte(now()));
        $this->assertTrue($w->sets()->first()->done_at->lte(now()));
    }

    public function test_la_pantalla_en_vivo_trae_lo_necesario_para_funcionar_sin_internet(): void
    {
        $e = $this->entreno();
        $this->subir($e);

        $html = $this->get('/app/gym/en-vivo')->assertOk()->getContent();
        preg_match('/<script type="application\/json" id="datos-entreno">(.*?)<\/script>/s', $html, $m);
        $datos = json_decode(html_entity_decode($m[1]), true);

        $this->assertSame($e['uuid'], $datos['servidor']['uuid']);
        $this->assertSame(['a1', 'a2'], array_column($datos['servidor']['ejercicios'][0]['series'], 'uid'));
        $this->assertIsInt($datos['servidor']['revision']);
        $this->assertIsInt($datos['generado']);
        $this->assertArrayHasKey('pierna', $datos['musculos']);
        $this->assertSame('Sentadilla', $datos['catalogo'][0]['name']);
        $this->assertStringContainsString('gym-sync.js', $html);
    }

    public function test_sin_entreno_en_curso_la_pantalla_en_vivo_igual_abre(): void
    {
        // (Si el celular tiene uno guardado, el JS lo muestra; si no, vuelve al inicio del gym)
        $this->get('/app/gym/en-vivo')->assertOk()->assertSee('"servidor":null', false);
    }

    public function test_el_inicio_del_gym_trae_las_rutinas_para_empezar_sin_internet(): void
    {
        $sentadilla = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $rutina = $this->user->routines()->create(['name' => 'Pierna', 'days' => [1]]);
        $rutina->exercises()->attach($sentadilla->id, ['position' => 0, 'sets' => 4, 'reps' => '6-8']);

        $this->get('/app/gym')->assertOk()
            ->assertSee('id="datos-gym"', false)
            ->assertSee('"series":4,"reps":"6-8"', false)
            ->assertSee('data-empezar', false);
    }

    public function test_entreno_libre_recomienda_hacer_una_rutina(): void
    {
        $this->get('/app/gym')->assertOk()
            ->assertSee('id="g-libre-aviso"', false)
            ->assertSee('Mejor con una rutina')
            ->assertSee('Armarla toma un minuto'); // aún no tiene rutinas

        $this->user->routines()->create(['name' => 'Pierna']);
        $this->get('/app/gym')->assertSee('Puedes empezar una de tus rutinas');
    }

    public function test_token_nuevo(): void
    {
        $this->getJson('/app/gym/token')->assertOk()->assertJsonStructure(['token']);
    }
}
