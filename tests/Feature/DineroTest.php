<?php

namespace Tests\Feature;

use App\Console\Commands\AvisarDinero;
use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DineroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Push::fingir();
        Carbon::setTestNow(Carbon::parse('2027-03-10 12:00', 'America/Bogota'));
    }

    protected function tearDown(): void
    {
        Push::$fingidos = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Usuario con sus categorías y su cuenta de efectivo creadas. */
    private function persona(): array
    {
        $u = User::factory()->create();
        $d = $this->actingAs($u)->getJson('/api/dinero')->assertOk()->json();
        $cat = collect($d['categorias'])->keyBy('nombre');

        return [$u, $d['cuentas'][0]['id'], $cat];
    }

    public function test_la_pagina_abre(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/dinero')->assertOk()->assertSee('Dinero');
    }

    public function test_la_primera_vez_trae_categorias_y_efectivo(): void
    {
        [, , $cat] = $this->persona();
        $d = $this->getJson('/api/dinero')->json();
        $this->assertCount(1, $d['cuentas']);
        $this->assertSame('Efectivo', $d['cuentas'][0]['nombre']);
        $this->assertTrue($cat->has('Mercado'));
        $this->assertSame('ingreso', $cat['Salario']['tipo']);
        $this->assertSame('COP', $d['moneda']);
    }

    public function test_gastos_ingresos_transferencias_y_saldos(): void
    {
        [, $efectivo, $cat] = $this->persona();
        $banco = $this->postJson('/api/dinero/cuentas', ['nombre' => 'Bancolombia', 'tipo' => 'banco', 'color' => '#9aa6ff', 'inicial' => '1.000.000'])->assertCreated()->json('id');

        $this->postJson('/api/dinero/movimientos', ['tipo' => 'ingreso', 'monto' => '2.500.000', 'cuenta' => $banco, 'categoria' => $cat['Salario']['id'], 'fecha' => '2027-03-01'])->assertCreated();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 85000, 'cuenta' => $banco, 'categoria' => $cat['Mercado']['id'], 'fecha' => '2027-03-05', 'nota' => 'D1'])->assertCreated();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'transferencia', 'monto' => 200000, 'cuenta' => $banco, 'destino' => $efectivo, 'fecha' => '2027-03-06'])->assertCreated();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 15000, 'cuenta' => $efectivo, 'categoria' => $cat['Transporte']['id'], 'fecha' => '2027-03-08'])->assertCreated();

        // Validaciones
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 0, 'cuenta' => $banco, 'fecha' => '2027-03-08'])->assertJsonValidationErrors('monto');
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'transferencia', 'monto' => 5, 'cuenta' => $banco, 'destino' => $banco, 'fecha' => '2027-03-08'])->assertJsonValidationErrors('destino');
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 5, 'cuenta' => $banco, 'categoria' => $cat['Salario']['id'], 'fecha' => '2027-03-08'])->assertStatus(422);

        $d = $this->getJson('/api/dinero')->json();
        $saldos = collect($d['cuentas'])->pluck('saldo', 'nombre');
        $this->assertEquals(1000000 + 2500000 - 85000 - 200000, $saldos['Bancolombia']);
        $this->assertEquals(200000 - 15000, $saldos['Efectivo']);
        $this->assertEquals(2500000, $d['mes']['ingresos']);
        $this->assertEquals(100000, $d['mes']['gastos']); // la transferencia no es gasto
        $this->assertEquals(85000, $d['mes']['por_categoria'][0]['total']);
        $this->assertEquals(85000, $d['mes']['dias'][4]); // 5 de marzo
        $this->assertEquals(round(100000 / 10 * 31, 2), $d['mes']['proyeccion']);
        $this->assertCount(4, $d['mes']['movimientos']);
        $this->assertEquals(2500000, end($d['meses'])['ingresos']);

        // Otra persona no ve ni toca nada
        $mov = $d['mes']['movimientos'][0]['id'];
        $this->actingAs(User::factory()->create())->deleteJson("/api/dinero/movimientos/{$mov}")->assertNotFound();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 5, 'cuenta' => $banco, 'fecha' => '2027-03-08'])->assertJsonValidationErrors('cuenta');
    }

    public function test_presupuesto_avisa_cerca_y_pasado(): void
    {
        [, $efectivo, $cat] = $this->persona();
        $salidas = $cat['Salidas'];
        $this->patchJson("/api/dinero/categorias/{$salidas['id']}", ['nombre' => 'Salidas', 'tipo' => 'gasto', 'icono' => 'copa', 'color' => '#ff8fb1', 'presupuesto' => '200.000'])
            ->assertJsonPath('presupuesto', 200000);

        $g = fn ($m) => $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => $m, 'cuenta' => $efectivo, 'categoria' => $salidas['id'], 'fecha' => '2027-03-09'])->json('alerta');
        $this->assertNull($g(100000));
        $this->assertSame('cerca', $g(70000)['nivel']);   // 170.000 = 85 %
        $this->assertNull($g(10000));                     // ya avisó "cerca"
        $this->assertSame('pasado', $g(30000)['nivel']);  // 210.000
    }

    public function test_metas_de_ahorro(): void
    {
        [, $efectivo] = $this->persona();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'ingreso', 'monto' => 1000000, 'cuenta' => $efectivo, 'fecha' => '2027-03-01']);
        $meta = $this->postJson('/api/dinero/metas', ['nombre' => 'Viaje', 'meta' => '600.000', 'fecha' => '2027-09-10', 'color' => '#7fe0a8'])->assertCreated()->json('id');

        $this->postJson("/api/dinero/metas/{$meta}/aportar", ['monto' => 400000, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertJsonPath('cumplida', false);
        $this->postJson("/api/dinero/metas/{$meta}/aportar", ['monto' => 500000, 'retirar' => true, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertStatus(422);
        $this->postJson("/api/dinero/metas/{$meta}/aportar", ['monto' => 50000, 'retirar' => true, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertJsonPath('lleva', 350000);
        $this->postJson("/api/dinero/metas/{$meta}/aportar", ['monto' => 250000, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertJsonPath('cumplida', true);

        $d = $this->getJson('/api/dinero')->json();
        $m = $d['metas'][0];
        $this->assertEquals(600000, $m['lleva']);
        $this->assertTrue($m['lista']);
        $this->assertEquals(1000000 - 600000, $d['cuentas'][0]['saldo']);
        $this->assertEquals(0, $d['mes']['gastos']); // ahorrar no es gastar
        $this->assertEquals(600000, $d['mes']['ahorrado']);

        // Borrar la meta devuelve la plata a la cuenta
        $this->deleteJson("/api/dinero/metas/{$meta}")->assertOk();
        $this->assertEquals(1000000, $this->getJson('/api/dinero')->json('cuentas.0.saldo'));
    }

    public function test_cuanto_ahorrar_por_mes(): void
    {
        $this->persona();
        $this->postJson('/api/dinero/metas', ['nombre' => 'Moto', 'meta' => 6000000, 'fecha' => '2027-09-10', 'color' => '#7fe0a8']);
        $this->assertEquals(1000000, $this->getJson('/api/dinero')->json('metas.0.por_mes')); // 6 meses
    }

    public function test_deudas_y_abonos(): void
    {
        [, $efectivo] = $this->persona();
        // Me prestaron 300.000 (entran a efectivo) y presté 100.000 (salen)
        $debo = $this->postJson('/api/dinero/deudas', ['tipo' => 'debo', 'persona' => 'Mamá', 'monto' => 300000, 'cuenta' => $efectivo])->assertCreated()->json('id');
        $cobro = $this->postJson('/api/dinero/deudas', ['tipo' => 'medeben', 'persona' => 'Juan', 'monto' => 100000, 'cuenta' => $efectivo, 'fecha' => '2027-04-01'])->assertCreated()->json('id');
        $this->assertEquals(200000, $this->getJson('/api/dinero')->json('cuentas.0.saldo'));

        $this->postJson("/api/dinero/deudas/{$debo}/abonar", ['monto' => 100000, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertJsonPath('pendiente', 200000);
        $this->postJson("/api/dinero/deudas/{$debo}/abonar", ['monto' => 999999, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertStatus(422);
        $this->postJson("/api/dinero/deudas/{$cobro}/abonar", ['monto' => 100000, 'cuenta' => $efectivo, 'fecha' => '2027-03-10'])->assertJsonPath('cerrada', true);

        $d = $this->getJson('/api/dinero')->json();
        $this->assertEquals(200000 - 100000 + 100000, $d['cuentas'][0]['saldo']);
        $deudas = collect($d['deudas'])->keyBy('persona');
        $this->assertEquals(200000, $deudas['Mamá']['pendiente']);
        $this->assertTrue($deudas['Juan']['cerrada']);
        $this->assertEquals(0, $d['mes']['gastos']);
    }

    public function test_pagos_fijos_pagar_avisar_y_automaticos(): void
    {
        [$u, $efectivo, $cat] = $this->persona();
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.example/1', 'p256dh' => 'k', 'auth' => 't']);

        $arriendo = $this->postJson('/api/dinero/fijos', [
            'nombre' => 'Arriendo', 'tipo' => 'gasto', 'monto' => '900.000', 'cuenta' => $efectivo, 'categoria' => $cat['Casa y servicios']['id'],
            'frecuencia' => 'mensual', 'fecha' => '2027-03-12', 'aviso' => 2, 'auto' => false,
        ])->assertCreated()->json();
        $netflix = $this->postJson('/api/dinero/fijos', [
            'nombre' => 'Netflix', 'tipo' => 'gasto', 'monto' => 38900, 'cuenta' => $efectivo, 'frecuencia' => 'mensual', 'fecha' => '2027-03-10', 'auto' => true,
        ])->json();

        // 12:00 del 10: el arriendo avisa (2 días antes, desde las 9) y Netflix se anota solo
        $this->artisan('dinero:avisar')->assertSuccessful();
        $this->assertCount(1, Push::$fingidos);
        $this->assertStringContainsString('Arriendo', Push::$fingidos[0][1]['title']);
        $d = $this->getJson('/api/dinero')->json();
        $this->assertEquals(38900, $d['mes']['gastos']);
        $this->assertSame('2027-04-10', collect($d['fijos'])->firstWhere('id', $netflix['id'])['fecha']);

        // No repite el aviso
        $this->artisan('dinero:avisar');
        $this->assertCount(1, Push::$fingidos);

        // "Ya lo pagué" con otro monto: anota y pasa al mes siguiente
        $this->postJson("/api/dinero/fijos/{$arriendo['id']}/pagar", ['monto' => 950000])->assertCreated()->assertJsonPath('fijo.fecha', '2027-04-12');
        $this->assertEquals(38900 + 950000, $this->getJson('/api/dinero')->json('mes.gastos'));

        // Sale en el calendario
        $pagos = $this->getJson('/api/calendario?desde=2027-04-01&hasta=2027-05-31')->json('pagos');
        $this->assertCount(4, $pagos); // arriendo y netflix en abril y mayo
        $this->assertSame('$ 900.000', collect($pagos)->firstWhere('title', 'Arriendo')['monto']);
    }

    public function test_el_31_se_queda_en_fin_de_mes(): void
    {
        [$u, $efectivo] = $this->persona();
        $f = $u->recurringPayments()->create(['name' => 'Tarjeta', 'type' => 'gasto', 'amount' => 1, 'account_id' => $efectivo, 'frequency' => 'mensual', 'next_date' => '2027-01-31']);
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'], $f->ocurrencias('2027-01-01', '2027-04-30'));
    }

    public function test_borrar_cuenta_con_movimientos_pide_confirmar(): void
    {
        [, $efectivo] = $this->persona();
        $otra = $this->postJson('/api/dinero/cuentas', ['nombre' => 'Nequi', 'tipo' => 'digital', 'color' => '#c3a6ff'])->json('id');
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 5000, 'cuenta' => $otra, 'fecha' => '2027-03-10']);
        $this->deleteJson("/api/dinero/cuentas/{$otra}")->assertStatus(422);
        $this->deleteJson("/api/dinero/cuentas/{$otra}?confirmar=1")->assertOk();
        $this->deleteJson("/api/dinero/cuentas/{$efectivo}")->assertStatus(422); // la última no
    }
}
