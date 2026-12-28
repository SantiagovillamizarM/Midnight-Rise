<?php

namespace Tests\Feature;

use App\Console\Commands\AvisarRecordatorios;
use App\Models\Task;
use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AvisosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Push::fingir();
    }

    protected function tearDown(): void
    {
        Push::$fingidos = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function conAvisos(): User
    {
        $u = User::factory()->create();
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.ejemplo.com/'.$u->id, 'p256dh' => 'clave', 'auth' => 'auth']);

        return $u;
    }

    /** Recordatorio con fecha y hora en Bogotá. */
    private function tarea(User $u, string $fecha, ?string $hora, array $extra = []): Task
    {
        $t = new Task($extra + ['title' => 'Tomar creatina']);
        $t->user_id = $u->id;
        $t->ponerFecha($fecha, $hora, 'America/Bogota');
        $t->save();

        return $t;
    }

    private function avisar(): array
    {
        Push::$fingidos = [];
        $this->artisan('recordatorios:avisar')->assertSuccessful();

        return array_map(fn ($x) => $x[1]['title'], Push::$fingidos);
    }

    public function test_activar_y_desactivar_en_un_dispositivo(): void
    {
        $u = User::factory()->create();
        $datos = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'BPk', 'auth' => 'xyz']];

        $this->actingAs($u)->postJson('/api/push', $datos)->assertCreated();
        $this->actingAs($u)->postJson('/api/push', $datos)->assertCreated(); // repetir no duplica
        $this->assertSame(1, $u->pushSubscriptions()->count());

        // El mismo dispositivo con otra cuenta: pasa a la otra
        $otro = User::factory()->create();
        $this->actingAs($otro)->postJson('/api/push', $datos)->assertCreated();
        $this->assertSame(0, $u->pushSubscriptions()->count());
        $this->assertSame(1, $otro->pushSubscriptions()->count());

        $this->actingAs($otro)->deleteJson('/api/push', ['endpoint' => $datos['endpoint']])->assertNoContent();
        $this->assertSame(0, $otro->pushSubscriptions()->count());
    }

    public function test_solo_acepta_direcciones_https(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/push', ['endpoint' => 'http://malo.local/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])
            ->assertUnprocessable();
    }

    public function test_avisa_a_su_hora_y_una_sola_vez(): void
    {
        $u = $this->conAvisos();
        $this->tarea($u, '2026-12-22', '10:00'); // 15:00 UTC

        Carbon::setTestNow('2026-12-22 14:59:00');
        $this->assertSame([], $this->avisar());

        Carbon::setTestNow('2026-12-22 15:00:20');
        $this->assertSame(['Tomar creatina'], $this->avisar());
        $this->assertSame([], $this->avisar(), 'No se repite');

        $aviso = AvisarRecordatorios::aviso(Task::first());
        $this->assertSame(['hecho', 'posponer'], array_column($aviso['actions'], 'action'));
        $this->assertStringContainsString('10:00 am', $aviso['body']);
    }

    public function test_los_de_todo_el_dia_se_avisan_a_las_8(): void
    {
        $u = $this->conAvisos();
        $this->tarea($u, '2026-12-22', null, ['title' => 'Pagar arriendo', 'important' => true]);

        Carbon::setTestNow('2026-12-22 12:59:00'); // 7:59 en Bogotá
        $this->assertSame([], $this->avisar());

        Carbon::setTestNow('2026-12-22 13:00:00'); // 8:00
        $this->assertSame(['★ Pagar arriendo'], $this->avisar());
    }

    public function test_no_avisa_tarde_ni_sin_dispositivos_ni_los_hechos(): void
    {
        $u = $this->conAvisos();
        $viejo = $this->tarea($u, '2026-12-22', '06:00', ['title' => 'Viejo']);
        $hecho = $this->tarea($u, '2026-12-22', '10:00', ['title' => 'Hecho']);
        $hecho->forceFill(['done' => true])->save();
        $this->tarea(User::factory()->create(), '2026-12-22', '10:00', ['title' => 'Sin dispositivo']);

        Carbon::setTestNow('2026-12-22 15:01:00');
        $this->assertSame([], $this->avisar());
        $this->assertTrue($viejo->fresh()->yaAvisado(), 'El viejo queda marcado para no revisarlo cada minuto');
    }

    public function test_al_posponer_o_repetir_vuelve_a_avisar(): void
    {
        $u = $this->conAvisos();
        $t = $this->tarea($u, '2026-12-22', '10:00', ['repeat' => 'diario']);

        Carbon::setTestNow('2026-12-22 15:00:00');
        $this->assertCount(1, $this->avisar());

        // Posponer 10 min desde la notificación
        $t->refresh()->posponer('10m');
        $t->save();
        $this->assertSame('10:10', $t->vence()->format('H:i'));
        Carbon::setTestNow('2026-12-22 15:10:00');
        $this->assertCount(1, $this->avisar());

        // Completarlo: pasa a mañana a las 10:00 (la serie no cambió por posponer)
        $t->refresh()->completar();
        $t->save();
        $this->assertSame('2026-12-23 10:00', $t->vence()->format('Y-m-d H:i'));
        Carbon::setTestNow('2026-12-23 15:00:00');
        $this->assertCount(1, $this->avisar());
    }

    public function test_botones_de_la_notificacion_con_url_firmada(): void
    {
        $u = $this->conAvisos();
        Carbon::setTestNow('2026-12-22 15:00:00');
        $t = $this->tarea($u, '2026-12-22', '10:00');
        $aviso = AvisarRecordatorios::aviso($t);

        // Sin firma o con la firma alterada: no
        $this->postJson("/avisos/{$t->id}/hecho")->assertForbidden();
        $otra = $this->tarea($u, '2026-12-22', '11:00');
        $alterada = $this->postJson(str_replace("/{$t->id}/", "/{$otra->id}/", $aviso['data']['hecho']));
        $this->assertSame(403, $alterada->status());
        $this->assertFalse($otra->fresh()->done);

        // Posponer (sin sesión ni CSRF, como lo manda el service worker)
        $this->postJson($aviso['data']['posponer'])->assertOk()->assertJson(['aviso' => '10:10 am']);
        $this->assertSame('10:10', $t->fresh()->vence()->format('H:i'));

        $this->postJson($aviso['data']['hecho'])->assertOk();
        $this->assertTrue($t->fresh()->done);
    }

    public function test_posponer_desde_la_app(): void
    {
        $u = User::factory()->create();
        Carbon::setTestNow('2026-12-22 15:00:00');
        $t = $this->tarea($u, '2026-12-22', '10:00');

        $this->actingAs($u)->postJson("/api/tasks/{$t->id}/posponer", ['cuanto' => 'manana'])
            ->assertOk()->assertJson(['fecha' => '2026-12-23', 'hora' => '09:00']);
        $this->actingAs($u)->postJson("/api/tasks/{$t->id}/posponer", ['cuanto' => 'siglo'])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson("/api/tasks/{$t->id}/posponer", ['cuanto' => '1h'])->assertNotFound();
    }

    public function test_probar_avisa_solo_si_hay_dispositivos(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/push/probar')->assertStatus(422);
        $this->actingAs($this->conAvisos())->postJson('/api/push/probar')->assertOk()->assertJson(['enviados' => 1]);
    }

    public function test_la_pagina_trae_la_clave_publica(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/recordatorios')
            ->assertOk()->assertSee('id="avisos"', false)->assertSee(Push::clavePublica());
    }

    public function test_el_resumen_cuenta_completados_y_racha(): void
    {
        $u = User::factory()->create();
        Carbon::setTestNow('2026-12-22 17:00:00'); // 12:00 en Bogotá
        $diaria = $this->tarea($u, '2026-12-22', '08:00', ['repeat' => 'diario']);
        $suelta = $this->tarea($u, '2026-12-22', null, ['title' => 'Suelta']);

        // Ayer y anteayer completó algo: racha de 2 (sin contar hoy)
        foreach (['2026-12-20 15:00:00', '2026-12-21 15:00:00'] as $c) {
            \DB::table('task_completions')->insert(['user_id' => $u->id, 'completed_at' => $c]);
        }

        $this->actingAs($u)->patchJson("/api/tasks/{$diaria->id}", ['done' => true])->assertOk()->assertJson(['repetido' => true]);
        $this->actingAs($u)->patchJson("/api/tasks/{$suelta->id}", ['done' => true])->assertOk();
        $r = \App\Support\Recordatorios::resumen($u);
        $this->assertSame(2, end($r['semana'])['n'], 'Cuentan también los que se repiten');
        $this->assertSame(2, $r['racha']);

        // Deshacer justo después: ya no cuenta
        $this->actingAs($u)->patchJson("/api/tasks/{$suelta->id}", ['done' => false, 'deshacer' => true])->assertOk();
        $r = \App\Support\Recordatorios::resumen($u);
        $this->assertSame(1, end($r['semana'])['n']);
        $this->assertSame('2026-12-22', end($r['semana'])['fecha']);
    }

    /** En Plesk PHP solo puede leer la carpeta del sitio: crear las claves no puede mirar fuera. */
    public function test_las_claves_se_crean_aunque_php_solo_pueda_leer_el_proyecto(): void
    {
        $codigo = <<<'PHP'
            require 'vendor/autoload.php';
            (require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $c = (new ReflectionMethod(App\Support\Push::class, 'crear'))->invoke(null);
            echo strlen($c['publicKey']), ' ', strlen($c['privateKey']);
            PHP;
        $p = new \Symfony\Component\Process\Process([PHP_BINARY, '-d', 'open_basedir='.base_path(), '-r', $codigo], base_path());
        $p->run();

        // 65 y 32 bytes en base64url
        $this->assertSame('87 43', trim($p->getOutput()), $p->getErrorOutput());
    }
}
