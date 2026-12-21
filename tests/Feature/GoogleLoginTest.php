<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'id-de-prueba',
            'services.google.client_secret' => 'secreto-de-prueba',
        ]);
    }

    /** Simula que Google devolvió esta cuenta. */
    private function googleDevuelve(array $datos = []): void
    {
        $datos += ['id' => 'g-123', 'email' => 'Santi@Gmail.com', 'name' => 'Santiago', 'avatar' => 'https://lh3.googleusercontent.com/a/foto', 'verificado' => true];

        $usuario = (new GoogleUser)->setRaw(['email_verified' => $datos['verificado']])->map([
            'id' => $datos['id'],
            'email' => $datos['email'],
            'name' => $datos['name'],
            'avatar' => $datos['avatar'],
        ]);

        $proveedor = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $proveedor->shouldReceive('redirectUrl')->andReturnSelf();
        $proveedor->shouldReceive('user')->andReturn($usuario);
        Socialite::shouldReceive('driver')->with('google')->andReturn($proveedor);
    }

    public function test_las_pantallas_muestran_el_boton_de_google(): void
    {
        $this->get('/app/entrar')->assertOk()->assertSee('Continuar con Google');
        $this->get('/app/registro')->assertOk()->assertSee('Continuar con Google');
    }

    public function test_el_boton_manda_a_google(): void
    {
        $this->get('/app/google')->assertRedirectContains('accounts.google.com');
    }

    public function test_sin_credenciales_avisa_en_vez_de_romperse(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/app/google')->assertRedirect('/app/entrar')->assertSessionHasErrors('google');
    }

    public function test_primera_vez_crea_la_cuenta_y_entra(): void
    {
        $this->googleDevuelve();

        $this->get('/app/google/vuelta?code=x&state=y')->assertRedirect('/app');

        $this->assertAuthenticated();
        $user = User::firstWhere('email', 'santi@gmail.com');
        $this->assertSame('g-123', $user->google_id);
        $this->assertSame('Santiago', $user->name);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->get('/app')->assertOk()->assertSee('Hola, Santiago');
    }

    public function test_la_segunda_vez_entra_a_la_misma_cuenta(): void
    {
        $existente = User::factory()->create(['email' => 'otro@correo.com', 'google_id' => 'g-123']);
        $this->googleDevuelve(['email' => 'cambie@gmail.com']);

        $this->get('/app/google/vuelta?code=x')->assertRedirect('/app');

        $this->assertAuthenticatedAs($existente);
        $this->assertSame(1, User::count());
    }

    public function test_si_ya_tenia_cuenta_con_ese_correo_se_conecta_google(): void
    {
        $existente = User::factory()->create(['email' => 'santi@gmail.com', 'password' => 'clave-segura-1']);
        $this->googleDevuelve();

        $this->get('/app/google/vuelta?code=x')->assertRedirect('/app');

        $this->assertAuthenticatedAs($existente);
        $this->assertSame('g-123', $existente->fresh()->google_id);
        $this->assertSame(1, User::count());
    }

    public function test_una_cuenta_con_correo_ajeno_pierde_la_contrasena_al_conectar_google(): void
    {
        // Alguien creó una cuenta con un correo que no es suyo (nunca verificado)
        $existente = User::factory()->unverified()->create(['email' => 'santi@gmail.com', 'password' => 'clave-del-intruso']);
        $this->googleDevuelve();

        $this->get('/app/google/vuelta?code=x')->assertRedirect('/app');

        $this->assertNull($existente->fresh()->password);
        $this->post('/app/salir');
        $this->post('/app/entrar', ['email' => 'santi@gmail.com', 'password' => 'clave-del-intruso'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_rechaza_correos_que_google_no_verifico(): void
    {
        $this->googleDevuelve(['verificado' => false]);

        $this->get('/app/google/vuelta?code=x')->assertRedirect('/app/entrar')->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_si_cancela_en_google_vuelve_con_aviso(): void
    {
        $this->get('/app/google/vuelta?error=access_denied')
            ->assertRedirect('/app/entrar')
            ->assertSessionHasErrors(['google' => 'Cancelaste el acceso con Google.']);
        $this->assertGuest();
    }

    public function test_si_google_falla_vuelve_con_aviso(): void
    {
        $proveedor = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $proveedor->shouldReceive('redirectUrl')->andReturnSelf();
        $proveedor->shouldReceive('user')->andThrow(new \Laravel\Socialite\Two\InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($proveedor);

        $this->get('/app/google/vuelta?code=x')->assertRedirect('/app/entrar')->assertSessionHasErrors('google');
        $this->assertGuest();
    }
}
