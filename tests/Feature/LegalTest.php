<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_leen_sin_cuenta_y_con_cuenta(): void
    {
        $this->get('/privacidad')->assertOk()->assertSee('Política de privacidad')->assertSee('Ley 1581');
        $this->get('/terminos')->assertOk()->assertSee('Términos de uso');
        $this->actingAs(User::factory()->create())->get('/privacidad')->assertOk();
    }

    public function test_muestran_el_contacto_configurado(): void
    {
        config(['legal.correo' => null, 'legal.responsable' => null]);
        $this->get('/privacidad')->assertDontSee('mailto:', false);
        config(['legal.correo' => 'hola@ejemplo.com', 'legal.responsable' => 'Ana Pérez']);
        foreach (['/privacidad', '/terminos'] as $url) {
            $this->get($url)->assertSee('mailto:hola@ejemplo.com', false)->assertSee('Ana Pérez');
        }
    }

    public function test_estan_enlazadas_donde_hacen_falta(): void
    {
        foreach (['/', '/app/registro', '/app/entrar'] as $url) {
            $this->get($url)->assertSee('href="/privacidad"', false)->assertSee('href="/terminos"', false);
        }
        $this->actingAs(User::factory()->create())->get('/app/perfil')->assertSee('href="/privacidad"', false)->assertSee('href="/terminos"', false);
    }
}
