<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Support\GymAlertas;
use App\Support\GymPerfil;
use App\Support\GymProgresion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymPerfilTest extends TestCase
{
    use RefreshDatabase;

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'nacimiento' => now()->subYears(30)->format('Y-m-d'),
            'sexo' => 'mujer',
            'altura' => 165,
            'peso' => '62,5',
            'nivel' => 'nuevo',
            'objetivo' => 'fuerza',
            'dias' => 4,
            'minutos' => 60,
            'limitaciones' => ['rodilla'],
        ], $cambios);
    }

    /** Usuario con perfil de cierta edad (y peso corporal anotado si se da). */
    private function usuario(int $edad, ?float $peso = null, array $extra = []): User
    {
        $user = User::factory()->create(['gym_birthdate' => now()->subYears($edad)->subDays(10)] + $extra);
        if ($peso) {
            $user->bodyWeights()->create(['date' => now()->format('Y-m-d'), 'weight' => $peso]);
        }
        $this->actingAs($user);

        return $user;
    }

    private function serie(User $user, string $nombre, string $musculo, float $peso, int $reps): array
    {
        $e = $user->exercises()->firstOrCreate(['name' => $nombre], ['muscle' => $musculo]);
        $w = $user->workouts()->whereNull('finished_at')->first() ?? $user->workouts()->create(['name' => 'X', 'started_at' => now()]);
        $id = $this->postJson("/app/gym/entrenos/{$w->id}/series", ['ejercicio' => $e->id])->json('serie.id');

        return $this->patchJson("/app/gym/series/{$id}", ['peso' => $peso, 'reps' => $reps, 'hecha' => true])
            ->assertOk()->json('alertas');
    }

    public function test_sin_perfil_el_gym_pide_llenarlo_primero(): void
    {
        $this->actingAs(User::factory()->sinPerfilGym()->create());

        $this->get('/app/gym')->assertRedirect('/app/gym/perfil');
        $this->get('/app/gym/perfil')->assertOk()->assertSee('Cuéntanos de ti')->assertSee('Listo, a entrenar');
    }

    public function test_guarda_el_perfil_y_el_peso_y_muestra_lo_que_se_ajusto(): void
    {
        $user = User::factory()->sinPerfilGym()->create();
        $this->actingAs($user);

        $this->put('/app/gym/perfil', $this->datos())->assertRedirect('/app/gym');

        $user->refresh();
        $this->assertTrue(GymPerfil::completo($user));
        $this->assertSame(30, GymPerfil::edad($user));
        $this->assertSame('mujer', $user->gym_sex);
        $this->assertSame(165, $user->gym_height);
        $this->assertSame(4, (int) $user->gym_goal);
        $this->assertSame(['rodilla'], $user->gym_limits);
        $this->assertSame(62.5, GymPerfil::peso($user));

        $this->get('/app/gym')->assertOk()
            ->assertSee('La app ya te conoce')
            ->assertSee('series pesadas')
            ->assertSee('rodillas');
    }

    public function test_editar_muestra_los_datos_y_no_duplica_el_peso(): void
    {
        $user = $this->usuario(40, 80, ['gym_height' => 181, 'gym_objective' => 'grasa']);

        $this->get('/app/gym/perfil')->assertOk()
            ->assertSee('Tu perfil')
            ->assertSee('value="181"', false)
            ->assertSee('value="80"', false)
            ->assertSee('value="grasa" required checked', false);

        $this->put('/app/gym/perfil', $this->datos(['peso' => '80', 'sexo' => 'hombre', 'limitaciones' => ['embarazo', 'hombro']]))->assertRedirect('/app/gym');
        $this->assertSame(1, $user->bodyWeights()->count());
        $this->assertSame(['hombro'], $user->refresh()->gym_limits, 'Embarazo solo aplica a mujer');
    }

    public function test_valida_los_datos(): void
    {
        $this->actingAs(User::factory()->sinPerfilGym()->create());

        $this->from('/app/gym/perfil')->put('/app/gym/perfil', $this->datos([
            'nacimiento' => now()->subYears(8)->format('Y-m-d'),
            'altura' => 40,
            'peso' => 'mucho',
            'objetivo' => 'volar',
            'limitaciones' => ['pie'],
        ]))->assertRedirect('/app/gym/perfil')
            ->assertSessionHasErrors(['nacimiento', 'altura', 'peso', 'objetivo', 'limitaciones.0']);

        $this->followingRedirects()->from('/app/gym/perfil')
            ->put('/app/gym/perfil', $this->datos(['nacimiento' => now()->subYears(8)->format('Y-m-d')]))
            ->assertSee('al menos 10 años')
            ->assertSee('value="165"', false); // lo que ya había escrito sigue ahí
    }

    public function test_un_nino_de_12_con_200_kilos_recibe_la_alerta(): void
    {
        $user = $this->usuario(12, 40);
        $alertas = $this->serie($user, 'Sentadilla con barra', 'pierna', 200, 5);

        $alerta = collect($alertas)->firstWhere('id', 'menor-mucho-peso');
        $this->assertNotNull($alerta);
        $this->assertStringContainsString('12 años', $alerta['mensaje']);
        // 40 kg × 1,0 × 0,6 = 24 → 22,5 kg
        $this->assertStringContainsString('22,5', $alerta['mensaje']);
        // No se le muestra el aviso genérico de principiante: el de su edad es más preciso
        $this->assertNotContains('principiante-peso-alto', array_column($alertas, 'id'));
    }

    public function test_un_menor_con_peso_razonable_no_recibe_la_alerta(): void
    {
        $user = $this->usuario(16, 60);

        $this->assertSame(35.0, GymPerfil::topeMenor($user, 'Press banca')); // 60 × 0,6 = 36 → 35
        $this->assertNotContains('menor-mucho-peso', array_column($this->serie($user, 'Press banca', 'pecho', 25, 10), 'id'));
        $this->assertContains('menor-mucho-peso', array_column($this->serie($user, 'Sentadilla', 'pierna', 80, 10), 'id'));
    }

    public function test_un_adulto_no_tiene_tope_de_edad(): void
    {
        $user = $this->usuario(28, 75);

        $this->assertNull(GymPerfil::topeMenor($user, 'Sentadilla'));
        $this->assertNotContains('menor-mucho-peso', array_column($this->serie($user, 'Sentadilla', 'pierna', 200, 5), 'id'));
    }

    public function test_un_menor_no_debe_hacer_maximos(): void
    {
        $user = $this->usuario(15, 55);

        $this->assertContains('menor-maximos', array_column($this->serie($user, 'Peso muerto', 'espalda', 40, 1), 'id'));
    }

    public function test_un_mayor_de_60_recibe_aviso_por_maximos(): void
    {
        $user = $this->usuario(67, 70, ['gym_level' => 'avanzado']);

        $this->assertContains('mayor-maximos', array_column($this->serie($user, 'Sentadilla', 'pierna', 90, 2), 'id'));
    }

    public function test_avisa_si_el_ejercicio_carga_una_zona_sensible(): void
    {
        $user = $this->usuario(35, 80, ['gym_limits' => ['rodilla']]);

        $alerta = collect($this->serie($user, 'Zancadas con mancuernas', 'pierna', 12, 10))->firstWhere('id', 'zona-sensible');
        $this->assertNotNull($alerta);
        $this->assertStringContainsString('las rodillas', $alerta['titulo']);
        $this->assertNull(collect($this->serie($user, 'Curl de bíceps', 'brazo', 12, 10))->firstWhere('id', 'zona-sensible'));
    }

    public function test_con_experiencia_no_le_sale_el_aviso_de_principiante(): void
    {
        $user = $this->usuario(30, 80, ['gym_level' => 'avanzado']);

        $this->assertNotContains('principiante-peso-alto', array_column($this->serie($user, 'Sentadilla', 'pierna', 160, 5), 'id'));
    }

    public function test_los_consejos_personalizados_respetan_el_filtro(): void
    {
        $nino = $this->usuario(13);
        $adulto = User::factory()->create(['gym_objective' => 'grasa', 'gym_limits' => ['espalda']]);

        $this->assertTrue(GymPerfil::aplica(['edad_max' => 17], $nino));
        $this->assertFalse(GymPerfil::aplica(['edad_max' => 17], $adulto));
        $this->assertTrue(GymPerfil::aplica(['objetivo' => ['grasa']], $adulto));
        $this->assertTrue(GymPerfil::aplica(['limitaciones' => ['espalda', 'rodilla']], $adulto));
        $this->assertFalse(GymPerfil::aplica(['limitaciones' => ['hombro']], $adulto));

        // En los días pares sale uno para su perfil
        $this->travelTo(now()->startOfYear()->addDays(9)->setTime(17, 0)); // día 10 del año
        $consejo = GymAlertas::consejoDelDia($nino);
        $this->assertTrue(GymPerfil::aplica($consejo['para'] ?? [], $nino));
        $this->assertArrayHasKey('para', $consejo);
    }

    public function test_la_sugerencia_de_un_menor_no_pasa_su_tope(): void
    {
        $series = [['peso' => 22.5, 'reps' => 12], ['peso' => 22.5, 'reps' => 12], ['peso' => 22.5, 'reps' => 12]];

        $adulto = GymProgresion::sugerir($series, '8-12', 'pierna', 'Sentadilla');
        $this->assertSame('subir', $adulto['accion']);

        $menor = GymProgresion::sugerir($series, '8-12', 'pierna', 'Sentadilla', 22.5);
        $this->assertSame('mantener', $menor['accion']);
        $this->assertSame(22.5, $menor['peso']);
        $this->assertStringContainsString('tu edad', $menor['porque']);

        $cerca = GymProgresion::sugerir($series, '8-12', 'pierna', 'Sentadilla', 24.0);
        $this->assertSame(24.0, $cerca['peso']);
    }
}
