<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Perfil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PerfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_pagina_abre_y_el_menu_lleva_al_perfil(): void
    {
        $u = User::factory()->create(['name' => 'Luna Pérez']);
        $this->actingAs($u)->get('/app/perfil')->assertOk()->assertSee('Cómo te ven')->assertSee('Borrar mi cuenta');
        $this->get('/app')->assertOk()->assertSee('href="/app/perfil"', false);
    }

    public function test_cambia_nombre_frase_portada_y_usuario(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->patchJson('/api/perfil', ['nombre' => '  Luna   Rise ', 'usuario' => '@Luna.Rise', 'bio' => 'Constancia', 'portada' => 'aurora'])
            ->assertOk()->assertJsonPath('usuario', 'luna.rise')->assertJsonPath('nombre', 'Luna Rise')->assertJsonPath('portada', 'aurora');
        $this->assertSame('luna.rise', $u->fresh()->username);
        // Aparece en la barra en vez del correo
        $this->get('/app')->assertSee('@luna.rise');
        // Se puede quitar
        $this->patchJson('/api/perfil', ['usuario' => ''])->assertOk()->assertJsonPath('usuario', null);
        $this->patchJson('/api/perfil', ['portada' => 'arcoiris'])->assertUnprocessable();
    }

    public function test_el_usuario_tiene_reglas_y_no_se_repite(): void
    {
        User::factory()->create(['username' => 'tomado']);
        $u = User::factory()->create();
        $this->actingAs($u);
        foreach (['ab', 'con espacio', 'ñandú', '.punto', 'admin', 'tomado', str_repeat('a', 21)] as $malo) {
            $this->patchJson('/api/perfil', ['usuario' => $malo])->assertUnprocessable();
        }
        $this->getJson('/api/perfil/usuario-libre?u=tomado')->assertJson(['libre' => false]);
        $this->getJson('/api/perfil/usuario-libre?u=@Libre_1')->assertJson(['libre' => true, 'usuario' => 'libre_1']);
        $this->assertSame([], array_filter(Perfil::sugerencias($u), fn ($s) => Perfil::problemaUsuario($s, $u) !== null));
    }

    public function test_sube_y_quita_la_foto(): void
    {
        Storage::fake('local');
        $u = User::factory()->create(['avatar' => 'https://lh3.googleusercontent.com/a/x']);
        $this->actingAs($u)->postJson('/api/perfil/foto', ['foto' => UploadedFile::fake()->image('yo.jpg', 512, 512)])->assertOk()->assertJsonPath('fotoPropia', true);
        $u->refresh();
        Storage::disk('local')->assertExists("perfil/{$u->id}/{$u->photo}");
        $this->assertStringStartsWith('/app/perfil/foto?v=', $u->fotoUrl());
        $this->get('/app/perfil/foto')->assertOk();
        $this->get('/app')->assertSee($u->fotoUrl(), false);
        // No acepta lo que no es imagen
        $this->postJson('/api/perfil/foto', ['foto' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertUnprocessable();
        // Volver a la de Google
        $viejo = $u->photo;
        $this->deleteJson('/api/perfil/foto', ['modo' => 'google'])->assertOk()->assertJsonPath('foto', 'https://lh3.googleusercontent.com/a/x');
        Storage::disk('local')->assertMissing("perfil/{$u->id}/{$viejo}");
        // Sin foto: la inicial
        $this->deleteJson('/api/perfil/foto', ['modo' => 'ninguna'])->assertOk()->assertJsonPath('foto', null);
        $this->get('/app/perfil/foto')->assertNotFound();
    }

    public function test_cambiar_correo_pide_la_contrasena(): void
    {
        User::factory()->create(['email' => 'otro@prueba.local']);
        $u = User::factory()->create(['password' => 'clave-segura-1']);
        $this->actingAs($u)->putJson('/api/perfil/correo', ['correo' => 'nuevo@prueba.local', 'contrasena' => 'mala'])->assertUnprocessable();
        $this->putJson('/api/perfil/correo', ['correo' => 'otro@prueba.local', 'contrasena' => 'clave-segura-1'])->assertUnprocessable();
        $this->putJson('/api/perfil/correo', ['correo' => ' Nuevo@Prueba.local ', 'contrasena' => 'clave-segura-1'])->assertOk()->assertJsonPath('correo', 'nuevo@prueba.local');
        $this->assertNull($u->fresh()->email_verified_at);
    }

    public function test_cambiar_contrasena_cierra_las_otras_sesiones(): void
    {
        config(['session.driver' => 'database']);
        $u = User::factory()->create(['password' => 'clave-vieja-1']);
        DB::table('sessions')->insert(['id' => 'otra-sesion', 'user_id' => $u->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Mozilla/5.0 (iPhone) Safari/604.1', 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($u)->putJson('/api/perfil/contrasena', ['actual' => 'mala', 'nueva' => 'clave-nueva-1', 'nueva_confirmation' => 'clave-nueva-1'])->assertUnprocessable();
        $this->putJson('/api/perfil/contrasena', ['actual' => 'clave-vieja-1', 'nueva' => 'corta', 'nueva_confirmation' => 'corta'])->assertUnprocessable();
        $this->putJson('/api/perfil/contrasena', ['actual' => 'clave-vieja-1', 'nueva' => 'clave-nueva-1', 'nueva_confirmation' => 'clave-nueva-1'])->assertOk()->assertJsonPath('tieneContrasena', true);
        $this->assertTrue(Hash::check('clave-nueva-1', $u->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'otra-sesion']);
        $this->assertAuthenticatedAs($u);
    }

    public function test_cuenta_de_google_crea_su_contrasena_y_entra_con_usuario(): void
    {
        $u = User::factory()->create(['password' => null, 'google_id' => 'g-1', 'username' => 'luna']);
        $this->actingAs($u)->putJson('/api/perfil/contrasena', ['nueva' => 'clave-nueva-1', 'nueva_confirmation' => 'clave-nueva-1'])->assertOk()->assertJsonPath('tieneContrasena', true);
        auth()->logout();
        $this->post('/app/entrar', ['email' => '@Luna', 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->post('/app/entrar', ['email' => 'luna', 'password' => 'clave-nueva-1'])->assertRedirect('/app');
        $this->assertAuthenticatedAs($u);
    }

    public function test_lista_y_cierra_sesiones(): void
    {
        config(['session.driver' => 'database']);
        $u = User::factory()->create();
        $otro = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'pc-1', 'user_id' => $u->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120 Safari/537.36', 'payload' => '', 'last_activity' => time() - 60],
            ['id' => 'cel-1', 'user_id' => $u->id, 'ip_address' => '2.2.2.2', 'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile', 'payload' => '', 'last_activity' => time() - 3600],
            ['id' => 'ajena', 'user_id' => $otro->id, 'ip_address' => '3.3.3.3', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()],
        ]);
        $lista = Perfil::sesiones($u, 'nada');
        $this->assertCount(2, $lista);
        $this->assertSame('Chrome en Windows', $lista[0]['dispositivo']['nombre']);
        $this->assertSame('celular', $lista[1]['dispositivo']['tipo']);
        $this->assertStringNotContainsString('pc-1', json_encode($lista));

        $this->actingAs($u)->deleteJson('/api/perfil/sesiones/'.Perfil::llaveSesion('pc-1'))->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'pc-1']);
        $this->deleteJson('/api/perfil/sesiones/'.Perfil::llaveSesion('ajena'))->assertNotFound();
        $this->assertGreaterThanOrEqual(1, $this->deleteJson('/api/perfil/sesiones')->assertOk()->json('cerradas'));
        $this->assertDatabaseMissing('sessions', ['id' => 'cel-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'ajena']);
    }

    public function test_exporta_los_datos_sin_secretos(): void
    {
        $u = User::factory()->create(['username' => 'luna', 'password' => 'clave-segura-1']);
        $u->tasks()->create(['title' => 'Comprar pan']);
        $r = $this->actingAs($u)->get('/app/perfil/exportar')->assertOk();
        $this->assertStringContainsString('midnight-rise-luna', $r->headers->get('content-disposition'));
        $json = $r->streamedContent();
        $this->assertStringContainsString('Comprar pan', $json);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('remember_token', $json);
        $this->assertSame('luna', json_decode($json, true)['cuenta']['username']);
    }

    public function test_borra_la_cuenta_con_sus_archivos(): void
    {
        Storage::fake('local');
        $u = User::factory()->create(['password' => 'clave-segura-1']);
        $u->tasks()->create(['title' => 'Algo']);
        $this->assertDatabaseHas('tasks', ['user_id' => $u->id]);
        Storage::put("perfil/{$u->id}/f.jpg", 'x');
        Storage::put("musica/{$u->id}/c.mp3", 'x');
        $this->actingAs($u)->deleteJson('/api/perfil', ['confirmar' => 'borrar', 'contrasena' => 'clave-segura-1'])->assertUnprocessable();
        $this->deleteJson('/api/perfil', ['confirmar' => 'BORRAR', 'contrasena' => 'mala'])->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $u->id]);
        $this->deleteJson('/api/perfil', ['confirmar' => 'BORRAR', 'contrasena' => 'clave-segura-1'])->assertOk()->assertJson(['ir' => '/']);
        $this->assertDatabaseMissing('users', ['id' => $u->id]);
        $this->assertDatabaseMissing('tasks', ['user_id' => $u->id]);
        Storage::disk('local')->assertMissing("perfil/{$u->id}/f.jpg");
        Storage::disk('local')->assertMissing("musica/{$u->id}/c.mp3");
        $this->assertGuest();
    }
}
