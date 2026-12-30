<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dinero → "Ahorra más": las estrategias que sigue cada persona. */
class AhorroTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_las_estrategias_que_sigue(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/dinero')->assertOk()->assertJsonPath('siguiendo', []);
        $this->patchJson('/api/dinero/ajustes', ['siguiendo' => ['primero', '52semanas']])->assertOk()->assertExactJson(['siguiendo' => ['primero', '52semanas']]);
        $this->getJson('/api/dinero')->assertJsonPath('siguiendo', ['primero', '52semanas'])->assertJsonPath('moneda', 'COP');
        $this->patchJson('/api/dinero/ajustes', ['moneda' => 'USD'])->assertOk();
        $this->getJson('/api/dinero')->assertJsonPath('siguiendo', ['primero', '52semanas']);
        $this->patchJson('/api/dinero/ajustes', ['siguiendo' => []])->assertOk();
        $this->getJson('/api/dinero')->assertJsonPath('siguiendo', []);
        $this->actingAs(User::factory()->create())->getJson('/api/dinero')->assertJsonPath('siguiendo', []);
    }

    public function test_no_acepta_cualquier_cosa(): void
    {
        $this->actingAs(User::factory()->create());
        $this->patchJson('/api/dinero/ajustes', [])->assertJsonValidationErrors('moneda');
        $this->patchJson('/api/dinero/ajustes', ['siguiendo' => ['<b>']])->assertJsonValidationErrors('siguiendo.0');
        $this->patchJson('/api/dinero/ajustes', ['siguiendo' => ['a', 'a']])->assertUnprocessable();
    }

    public function test_los_iconos_de_las_estrategias_existen(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/dinero')->assertOk()->assertSee('dn-ahorro', false)->assertSee('/js/dinero-ahorro.js', false);
        preg_match_all("/icono: '([a-z-]+)'/", file_get_contents(public_path('js/dinero-ahorro.js')), $m);
        $iconos = file_get_contents(resource_path('views/partials/app-iconos.blade.php'));
        $this->assertCount(21, $m[1]);
        foreach ($m[1] as $i) {
            $this->assertStringContainsString("id=\"i-{$i}\"", $iconos);
        }
    }
}
