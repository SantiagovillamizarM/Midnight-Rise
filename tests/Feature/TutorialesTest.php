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
        $this->actingAs(User::factory()->create());

        foreach (Tutoriales::modulos() as $m) {
            $g = $this->guia("/app/$m");
            $this->assertSame($m, $g['modulo']);
            $this->assertFalse($g['visto']);
            $this->assertNull($g['pasos'][0]['en'], 'Empieza con Nox en el centro');
            $this->assertSame('[data-guia-abrir]', end($g['pasos'])['en']);
            $this->get("/app/$m")->assertSee('data-guia-abrir', false);
        }
        $this->assertNull($this->guia('/app'));
    }

    public function test_verlo_se_recuerda_en_la_cuenta_y_solo_para_ese_modulo(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/tutoriales/dinero')->assertOk();
        $this->postJson('/api/tutoriales/dinero')->assertOk();

        $this->assertSame(['dinero'], $user->fresh()->tutoriales);
        $this->assertTrue($this->guia('/app/dinero')['visto']);
        $this->assertFalse($this->guia('/app/musica')['visto']);
        $this->assertNull(User::factory()->create()->fresh()->tutoriales);
    }

    public function test_un_modulo_que_no_existe_o_sin_sesion_no_entra(): void
    {
        $this->postJson('/api/tutoriales/dinero')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/tutoriales/nada')->assertNotFound();
    }
}
