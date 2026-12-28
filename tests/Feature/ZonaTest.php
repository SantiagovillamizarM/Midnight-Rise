<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Dinero;
use App\Support\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ZonaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_la_elegida_manda_sobre_la_del_dispositivo(): void
    {
        // En Bogotá todavía es 10; en Madrid ya es 11
        Carbon::setTestNow(Carbon::parse('2027-03-10 20:00', 'America/Bogota'));
        $u = User::factory()->create();
        $this->actingAs($u)->withUnencryptedCookie('tz', 'America/Bogota');
        $this->getJson('/api/dinero')->assertJsonPath('hoy', '2027-03-10');

        $this->putJson('/api/perfil/zona', ['zona' => 'Europe/Madrid'])->assertOk()->assertJson(['zona' => 'Europe/Madrid', 'actual' => 'Europe/Madrid']);
        $this->getJson('/api/dinero')->assertJsonPath('hoy', '2027-03-11');
        $this->get('/app/perfil')->assertOk()->assertSee('data-zona="Europe/Madrid"', false);

        // Automática otra vez
        $this->putJson('/api/perfil/zona', ['zona' => null])->assertOk()->assertJson(['zona' => null, 'actual' => 'America/Bogota']);
        $this->getJson('/api/dinero')->assertJsonPath('hoy', '2027-03-10');
    }

    public function test_solo_acepta_zonas_que_existen(): void
    {
        $this->putJson('/api/perfil/zona', ['zona' => 'Europe/Madrid'])->assertUnauthorized();
        $u = User::factory()->create();
        $this->actingAs($u)->putJson('/api/perfil/zona', ['zona' => 'Marte/Olimpo'])->assertJsonValidationErrors('zona');
        $this->putJson('/api/perfil/zona', [])->assertJsonValidationErrors('zona');
        $this->assertNull($u->fresh()->timezone);
        // Chrome usa nombres viejos: antes caían en Bogotá
        $this->assertSame('America/Buenos_Aires', Zona::valida('America/Buenos_Aires'));
        $this->assertSame(Zona::POR_DEFECTO, Zona::valida('Marte/Olimpo'));
        $this->assertSame('CO', Zona::lista()['America/Bogota']);
    }

    public function test_lo_guardado_conserva_su_hora(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-10 09:00', 'America/Bogota'));
        $u = User::factory()->create();
        $otro = User::factory()->create();
        $this->actingAs($u);
        $t = $u->tasks()->make(['title' => 'Pastilla', 'repeat' => 'diario']);
        $t->ponerFecha('2027-03-11', '08:00', 'America/Bogota');
        $t->save();
        $avisado = $u->tasks()->make(['title' => 'Avisado']);
        $avisado->ponerFecha('2027-03-10', '08:30', 'America/Bogota');
        $avisado->notified_for = $avisado->due_at;
        $avisado->save();
        $hecho = $u->tasks()->make(['title' => 'Hecho', 'done' => true]);
        $hecho->ponerFecha('2027-03-01', '08:00', 'America/Bogota');
        $hecho->save();
        $ajeno = $otro->tasks()->make(['title' => 'Ajeno']);
        $ajeno->ponerFecha('2027-03-11', '08:00', 'America/Bogota');
        $ajeno->save();
        $e = $u->events()->create(['title' => 'Cita', 'all_day' => false, 'start_date' => '2027-03-12', 'end_date' => '2027-03-12', 'start_time' => '15:00', 'remind_minutes' => 0, 'timezone' => 'America/Bogota']);
        $r = $u->routines()->create(['name' => 'Pierna', 'days' => [1], 'hora' => '06:00', 'timezone' => 'America/Bogota']);

        $this->putJson('/api/perfil/zona', ['zona' => 'Europe/Madrid'])->assertOk();

        $t->refresh();
        $this->assertSame('2027-03-11 08:00', $t->vence()->format('Y-m-d H:i'));
        $this->assertSame('2027-03-11 07:00', $t->due_at->utc()->format('Y-m-d H:i'));
        // La serie sigue a las 8:00, también después del cambio de hora de marzo
        $this->assertSame('2027-04-01 08:00', $t->siguiente(Carbon::parse('2027-03-31 12:00', 'Europe/Madrid'))->setTimezone('Europe/Madrid')->format('Y-m-d H:i'));
        $this->assertTrue($avisado->fresh()->yaAvisado());
        $this->assertSame('America/Bogota', $hecho->fresh()->timezone);
        $this->assertSame('America/Bogota', $ajeno->fresh()->timezone);
        $this->assertSame('2027-03-12 14:00', $e->fresh()->momentoAviso('2027-03-12')->utc()->format('Y-m-d H:i'));
        $this->assertSame('Europe/Madrid', $r->fresh()->timezone);
    }

    public function test_monedas_nuevas(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u);
        foreach (array_keys(Dinero::simbolos()) as $cod) {
            $this->assertMatchesRegularExpression('/^[A-Z]{3}$/', $cod);
        }
        $this->patchJson('/api/dinero/ajustes', ['moneda' => 'BRL'])->assertOk();
        $this->getJson('/api/dinero')->assertJsonPath('moneda', 'BRL');
        $this->patchJson('/api/dinero/ajustes', ['moneda' => 'XXX'])->assertJsonValidationErrors('moneda');
        $this->get('/app/dinero')->assertOk()->assertSee('Real brasileño');
        $this->get('/app/perfil')->assertOk()->assertSee('Yen japonés');

        $this->assertSame('$ 1.250.000', Dinero::formato(1250000));
        $this->assertSame('US$ 12,50', Dinero::formato(12.5, 'USD'));
        $this->assertSame('12,50 €', Dinero::formato(12.5, 'EUR'));
        $this->assertSame('R$ 12,50', Dinero::formato(12.5, 'BRL'));
        $this->assertSame('¥ 1.300', Dinero::formato(1300, 'JPY'));
    }
}
