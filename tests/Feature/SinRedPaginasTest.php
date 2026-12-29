<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lo que las páginas necesitan para abrir y guardar sin internet. */
class SinRedPaginasTest extends TestCase
{
    use RefreshDatabase;

    public function test_todas_las_pantallas_cargan_el_modo_sin_internet(): void
    {
        $user = User::factory()->create();
        foreach (['/app', '/app/recordatorios', '/app/calendario', '/app/deporte', '/app/alimentacion', '/app/dinero', '/app/musica', '/app/perfil', '/app/gym/ejercicios'] as $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $mundo = strpos($html, '/js/sin-red-mundo.js');
            $red = strpos($html, '/js/sin-red.js');
            $this->assertNotFalse($mundo, $url);
            $this->assertGreaterThan($mundo, $red, "$url: primero los datos y después quien los usa");
            $this->assertStringContainsString('name="mr-usuario"', $html, $url);
            $this->assertStringContainsString('data-red=""', $html, $url);
        }
    }

    public function test_las_pantallas_de_entrada_no_guardan_nada(): void
    {
        $this->get('/app/entrar')->assertOk()->assertDontSee('/js/sin-red.js');
    }

    public function test_la_copia_solo_trae_lo_de_quien_la_pide(): void
    {
        $this->getJson('/api/copia')->assertUnauthorized();
        [$a, $b] = User::factory()->count(2)->create();
        $this->actingAs($b)->postJson('/api/tasks', ['title' => 'Secreto de B'])->assertSuccessful();
        $r = $this->actingAs($a)->getJson('/api/copia')->assertOk()->assertJsonPath('usuario', $a->id);
        $this->assertStringNotContainsString('Secreto de B', $r->getContent());
    }
}
