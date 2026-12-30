<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Tutoriales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TutorialesTest extends TestCase
{
    use RefreshDatabase;

    /** Lo que recibe guia.js en esa pantalla. */
    private function guia(string $url): ?array
    {
        $html = $this->get($url)->assertOk()->getContent();

        return preg_match('/id="datos-guia">(.*?)<\/script>/s', $html, $m) ? json_decode($m[1], true) : null;
    }

    public function test_cada_modulo_trae_su_tutorial_y_el_boton_para_repetirlo(): void
    {
        $this->actingAs(User::factory()->create(['gym_profile_at' => now()]));

        foreach (Tutoriales::modulos() as $m) {
            $url = $m === 'inicio' ? '/app' : "/app/$m";
            $g = $this->guia($url);
            $this->assertSame($m, $g['modulo']);
            $this->assertFalse($g['visto']);
            $this->assertNull($g['pasos'][0]['en'], 'Empieza con Nox en el centro');
            $this->assertSame('[data-guia-abrir]', end($g['pasos'])['en']);
            $this->get($url)->assertSee('data-guia-abrir', false);
        }
        $this->assertNull($this->guia('/app/perfil'));
        $this->assertNull($this->guia('/app/gym/ejercicios'), 'Solo en la pantalla principal del módulo');
    }

    public function test_la_bienvenida_de_inicio_saluda_por_el_nombre(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Laura <b> Gómez']));

        $g = $this->guia('/app');
        $this->assertStringStartsWith('Hey, Laura.', $g['pasos'][0]['frase']);
        $this->assertStringNotContainsString('{nombre}', json_encode($g));
    }

    public function test_en_el_gym_primero_se_presenta_nox_y_el_tutorial_sale_con_el_perfil_listo(): void
    {
        $user = User::factory()->create(['gym_profile_at' => null]);
        $this->actingAs($user);

        $this->get('/app/gym')->assertRedirect('/app/gym/perfil');
        $this->get('/app/gym/perfil')->assertSee('id="nox-intro"', false)->assertDontSee('id="datos-guia"', false);

        $user->forceFill(['gym_profile_at' => now()])->save();
        $this->assertFalse($this->guia('/app/gym')['visto']);
        $this->get('/app/gym/perfil')->assertDontSee('id="nox-intro"', false);
    }

    public function test_verlo_se_recuerda_en_la_cuenta_y_solo_para_ese_modulo(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/tutoriales/dinero')->assertOk();
        $this->postJson('/api/tutoriales/dinero')->assertOk();

        $this->assertSame(['dinero@2'], $user->fresh()->tutoriales);
        $this->assertTrue($this->guia('/app/dinero')['visto']);
        $this->assertFalse($this->guia('/app/musica')['visto']);
        $this->assertNull(User::factory()->create()->fresh()->tutoriales);
    }

    public function test_a_quien_ya_lo_vio_solo_le_muestra_lo_nuevo_y_una_vez(): void
    {
        $user = User::factory()->create(['name' => 'Laura Gómez']);
        $user->forceFill(['tutoriales' => ['dinero', 'calendario']])->save();
        $this->actingAs($user);

        $g = $this->guia('/app/dinero');
        $this->assertFalse($g['visto']);
        $this->assertSame(['Hay algo nuevo', 'Ahorra más', 'Todas las estrategias', 'Eso es todo'], array_column($g['nuevos'], 'titulo'));
        $this->assertStringStartsWith('Laura,', $g['nuevos'][0]['frase']);
        $this->assertGreaterThan(count($g['nuevos']), count($g['pasos']), 'El botón repite el tutorial completo');
        $this->assertTrue($this->guia('/app/calendario')['visto'], 'Sin novedades no vuelve a salir');

        $this->postJson('/api/tutoriales/dinero')->assertOk();
        $this->assertSame(['calendario', 'dinero@2'], $user->fresh()->tutoriales);
        $g = $this->guia('/app/dinero');
        $this->assertTrue($g['visto']);
        $this->assertSame([], $g['nuevos']);
    }

    public function test_quien_nunca_lo_ha_visto_recibe_el_completo(): void
    {
        $this->actingAs(User::factory()->create());
        $g = $this->guia('/app/musica');
        $this->assertSame([], $g['nuevos']);
        $this->assertContains('Sin internet', array_column($g['pasos'], 'titulo'));
    }

    public function test_un_modulo_que_no_existe_o_sin_sesion_no_entra(): void
    {
        $this->postJson('/api/tutoriales/dinero')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/tutoriales/nada')->assertNotFound();
    }
}
