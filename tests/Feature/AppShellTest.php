<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Modulos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicio_saluda_y_resume_los_recordatorios(): void
    {
        $user = User::factory()->create(['name' => 'Santiago Villamizar']);
        $user->tasks()->create(['title' => 'Comprar creatina']);
        $user->tasks()->create(['title' => 'Pagar el gym']);
        $user->tasks()->create(['title' => 'Ya hecha', 'done' => true]);

        $this->actingAs($user)->get('/app')
            ->assertOk()
            ->assertSee('Hola, Santiago')
            ->assertSee('Comprar creatina')
            ->assertSee('Pagar el gym')
            ->assertDontSee('Ya hecha')
            ->assertSeeInOrder(['<strong>2</strong>', 'pendientes', '1 hecho'], false);
    }

    public function test_inicio_no_muestra_recordatorios_de_otros(): void
    {
        $otro = User::factory()->create();
        $otro->tasks()->create(['title' => 'Secreto de otro']);

        $this->actingAs(User::factory()->create())->get('/app')
            ->assertOk()
            ->assertDontSee('Secreto de otro')
            ->assertSee('Nada pendiente');
    }

    public function test_la_navegacion_muestra_todos_los_modulos_y_marca_el_actual(): void
    {
        $respuesta = $this->actingAs(User::factory()->create())->get('/app/gym')->assertOk();

        foreach (Modulos::todos() as $m) {
            $respuesta->assertSee($m['nombre']);
        }
        $respuesta->assertSee('href="/app/gym" class="lado-link" title="Gym"  aria-current="page"', false);
    }

    public function test_recordatorios_carga_la_lista(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/recordatorios')
            ->assertOk()
            ->assertSee('Lo que tienes pendiente')
            ->assertSee('/js/tasks.js', false);
    }

    public function test_cada_modulo_abre_y_los_pendientes_muestran_en_construccion(): void
    {
        $user = User::factory()->create();

        foreach (Modulos::todos() as $slug => $m) {
            if ($m['listo']) {
                $this->actingAs($user)->get(Modulos::url($slug))->assertOk()->assertDontSee('En construcción');

                continue;
            }
            $this->actingAs($user)->get(Modulos::url($slug))
                ->assertOk()
                ->assertSee('En construcción')
                ->assertSee($m['nombre'])
                ->assertSee($m['planes'][0]);
        }
    }

    public function test_un_modulo_que_no_existe_da_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/nada-que-ver')->assertNotFound();
    }

    public function test_los_modulos_exigen_sesion(): void
    {
        $this->get('/app/gym')->assertRedirect('/app/entrar');
        $this->get('/app/recordatorios')->assertRedirect('/app/entrar');
    }

    public function test_muestra_la_foto_de_google_o_la_inicial(): void
    {
        $conFoto = User::factory()->create(['avatar' => 'https://lh3.googleusercontent.com/a/foto']);
        $this->actingAs($conFoto)->get('/app')->assertSee('https://lh3.googleusercontent.com/a/foto', false);

        $sinFoto = User::factory()->create(['name' => 'zoe']);
        $this->actingAs($sinFoto)->get('/app')->assertSee('Z')->assertDontSee('<img src', false);
    }
}
