<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_sesion_la_app_manda_a_entrar(): void
    {
        $this->get('/app')->assertRedirect('/app/entrar');
    }

    public function test_las_pantallas_de_cuenta_cargan(): void
    {
        $this->get('/app/entrar')->assertOk()->assertSee('Bienvenido de vuelta');
        $this->get('/app/registro')->assertOk()->assertSee('Empieza tu noche');
    }

    public function test_crear_cuenta_inicia_sesion_y_entra_a_la_app(): void
    {
        $this->post('/app/registro', [
            'name' => 'Santi',
            'email' => '  Santi@Ejemplo.COM ',
            'password' => 'clave-segura-1',
            'password_confirmation' => 'clave-segura-1',
        ])->assertRedirect('/app');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'santi@ejemplo.com', 'name' => 'Santi']);
        $this->get('/app')->assertOk()->assertSee('Hola, Santi');
    }

    public function test_crear_cuenta_valida_los_datos_en_espanol(): void
    {
        User::factory()->create(['email' => 'repetido@ejemplo.com']);

        $this->from('/app/registro')->post('/app/registro', [
            'name' => '',
            'email' => 'repetido@ejemplo.com',
            'password' => 'corta',
            'password_confirmation' => 'otra',
        ])
            ->assertRedirect('/app/registro')
            ->assertSessionHasErrors([
                'name' => 'Dinos cómo te llamas.',
                'email' => 'Ya existe una cuenta con ese correo. ¿Quieres entrar?',
            ]);

        $this->assertGuest();
    }

    public function test_entrar_con_datos_correctos(): void
    {
        User::factory()->create(['email' => 'ana@ejemplo.com', 'password' => 'clave-segura-1']);

        $this->post('/app/entrar', ['email' => 'ANA@ejemplo.com', 'password' => 'clave-segura-1'])
            ->assertRedirect('/app');

        $this->assertAuthenticated();
    }

    public function test_entrar_con_contrasena_incorrecta_no_revela_si_existe_la_cuenta(): void
    {
        User::factory()->create(['email' => 'ana@ejemplo.com', 'password' => 'clave-segura-1']);

        $this->from('/app/entrar')->post('/app/entrar', ['email' => 'ana@ejemplo.com', 'password' => 'mala'])
            ->assertRedirect('/app/entrar')
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);

        $this->from('/app/entrar')->post('/app/entrar', ['email' => 'nadie@ejemplo.com', 'password' => 'mala'])
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);

        $this->assertGuest();
    }

    public function test_se_bloquea_tras_varios_intentos_fallidos(): void
    {
        User::factory()->create(['email' => 'ana@ejemplo.com', 'password' => 'clave-segura-1']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/app/entrar', ['email' => 'ana@ejemplo.com', 'password' => 'mala']);
        }

        // Ni siquiera con la contraseña correcta mientras dure el bloqueo
        $this->from('/app/entrar')->post('/app/entrar', ['email' => 'ana@ejemplo.com', 'password' => 'clave-segura-1'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_con_sesion_iniciada_entrar_y_registro_mandan_a_la_app(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/app/entrar')->assertRedirect('/app');
        $this->get('/app/registro')->assertRedirect('/app');
    }

    public function test_cerrar_sesion(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/app/salir')->assertRedirect('/app/entrar');

        $this->assertGuest();
    }
}
