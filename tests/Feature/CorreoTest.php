<?php

namespace Tests\Feature;

use App\Mail\CodigoCorreo;
use App\Models\User;
use App\Support\Correo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CorreoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp']);
        Mail::fake();
    }

    /** El último código enviado a ese correo. */
    private function codigo(string $correo): ?string
    {
        return Mail::sent(CodigoCorreo::class, fn ($m) => $m->hasTo($correo))->last()?->codigo;
    }

    private function restablecer(string $correo, ?string $codigo, string $clave = 'clave-nueva-2')
    {
        return $this->post('/app/restablecer', ['email' => $correo, 'codigo' => $codigo, 'password' => $clave, 'password_confirmation' => $clave]);
    }

    public function test_recuperar_la_contrasena_con_el_codigo(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['email' => 'ana@ejemplo.com', 'password' => 'clave-vieja-1', 'email_verified_at' => null]);
        DB::table('sessions')->insert(['id' => 'otra', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->get('/app/entrar')->assertSee('/app/olvide');
        $this->post('/app/olvide', ['email' => ' Ana@Ejemplo.com '])->assertRedirect('/app/restablecer');
        $this->get('/app/restablecer')->assertOk()->assertSee('ana@ejemplo.com');
        $this->get('/app/restablecer')->assertOk(); // recargar no pierde el correo

        $codigo = $this->codigo('ana@ejemplo.com');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);
        $this->restablecer('ana@ejemplo.com', substr($codigo, 0, 3).' '.substr($codigo, 3))->assertRedirect('/app');

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('clave-nueva-2', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'otra']);

        // No sirve dos veces
        Auth::logout();
        $this->restablecer('ana@ejemplo.com', $codigo, 'clave-tercera-3')->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_no_revela_si_el_correo_tiene_cuenta(): void
    {
        $this->post('/app/olvide', ['email' => 'nadie@ejemplo.com'])->assertRedirect('/app/restablecer')->assertSessionHasNoErrors();
        Mail::assertNothingSent();
        $this->restablecer('nadie@ejemplo.com', '123456')
            ->assertSessionHasErrors(['codigo' => 'El código no es correcto o ya venció. Revísalo o pide otro.']);
    }

    public function test_el_codigo_vence_y_se_bloquea_tras_cinco_fallos(): void
    {
        $user = User::factory()->create();
        Correo::enviar($user, Correo::RECUPERAR);
        $bueno = $this->codigo($user->email);
        $malo = $bueno === '000000' ? '111111' : '000000';

        $this->assertFalse(Correo::comprobar($user, Correo::CONFIRMAR, $bueno), 'Es de otro tipo');
        foreach (range(1, 5) as $_) {
            $this->assertFalse(Correo::comprobar($user, Correo::RECUPERAR, $malo));
        }
        $this->assertFalse(Correo::comprobar($user, Correo::RECUPERAR, $bueno));

        Correo::enviar($user, Correo::RECUPERAR);
        $this->travel(Correo::MINUTOS + 1)->minutes();
        $this->assertFalse(Correo::comprobar($user, Correo::RECUPERAR, $this->codigo($user->email)));
    }

    public function test_hay_un_limite_de_codigos_por_hora(): void
    {
        User::factory()->create(['email' => 'ana@ejemplo.com']);
        foreach (range(1, 5) as $_) {
            $this->post('/app/olvide', ['email' => 'ana@ejemplo.com'])->assertSessionHasNoErrors();
        }
        $this->post('/app/olvide', ['email' => 'ana@ejemplo.com'])->assertSessionHasErrors('email');
        Mail::assertSentCount(5);
    }

    public function test_al_crear_la_cuenta_se_confirma_el_correo(): void
    {
        $this->post('/app/registro', ['name' => 'Ana', 'email' => 'ana@ejemplo.com', 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1'])
            ->assertRedirect('/app/confirmar');
        $this->get('/app/confirmar')->assertOk()->assertSee('ana@ejemplo.com');
        Mail::assertSentCount(1);
        $this->get('/app')->assertOk(); // no es obligatorio

        $this->post('/app/confirmar', ['codigo' => '12'])->assertSessionHasErrors('codigo');
        $this->post('/app/confirmar', ['codigo' => $this->codigo('ana@ejemplo.com')])->assertRedirect('/app');
        $this->assertNotNull(Auth::user()->fresh()->email_verified_at);
        $this->get('/app/confirmar')->assertRedirect('/app');
    }

    public function test_cambiar_el_correo_pide_confirmar_el_nuevo(): void
    {
        $user = User::factory()->create(['password' => 'clave-segura-1']);
        $this->actingAs($user)->putJson('/api/perfil/correo', ['correo' => 'nuevo@ejemplo.com', 'contrasena' => 'clave-segura-1'])
            ->assertOk()->assertJson(['confirmarCorreo' => true]);
        $this->assertNotNull($this->codigo('nuevo@ejemplo.com'));
    }

    public function test_sin_correo_configurado_no_se_ofrece_nada(): void
    {
        config(['mail.default' => 'log']);
        $this->get('/app/entrar')->assertDontSee('/app/olvide');
        $this->get('/app/olvide')->assertNotFound();
        $this->post('/app/registro', ['name' => 'Ana', 'email' => 'ana@ejemplo.com', 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1'])
            ->assertRedirect('/app');
        $this->artisan('correo:probar', ['correo' => 'a@b.co'])->assertFailed();
    }

    public function test_el_correo_trae_el_codigo_y_el_texto_correcto(): void
    {
        $m = new CodigoCorreo('012345', Correo::RECUPERAR, "Ana <b>O'Neil");
        $m->assertHasSubject('012345 es tu código de '.config('app.name'));
        $m->assertSeeInHtml('012345');
        $m->assertSeeInHtml('contraseña nueva');
        $m->assertSeeInText('012345');
        $m->assertSeeInHtml('src="data:image/jpeg;base64,', false);
        (new CodigoCorreo('012345', Correo::CONFIRMAR, 'Ana'))->assertSeeInHtml('Confirma que eres tú');
    }

    public function test_el_correo_de_prueba_usa_el_mismo_diseno(): void
    {
        $this->artisan('correo:probar', ['correo' => 'a@b.co'])->assertSuccessful();
        $this->assertSame('000000', $this->codigo('a@b.co'));
    }
}
