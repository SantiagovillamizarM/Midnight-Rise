<?php

namespace Tests\Feature;

use App\Console\Commands\AvisarAgua;
use App\Models\User;
use App\Support\Comidas;
use App\Support\ComidasColombia;
use App\Support\ComidasTienda;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AlimentacionTest extends TestCase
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

    private function persona(): User
    {
        $u = User::factory()->create(['gym_sex' => 'hombre', 'gym_birthdate' => '1997-03-01', 'gym_height' => 175, 'gym_objective' => 'salud']);
        $u->bodyWeights()->create(['date' => '2027-03-01', 'weight' => 70]);

        return $u;
    }

    public function test_la_pagina_abre(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/alimentacion')->assertOk()->assertSee('Alimentación');
    }

    public function test_dos_tamales_suman_el_doble(): void
    {
        $this->actingAs($this->persona());
        $dia = ['fecha' => '2027-03-10', 'comida' => 'desayuno'];
        $e = $this->postJson('/api/alimentacion/entradas', $dia + ['food' => 'tamal', 'cantidad' => 800])->assertCreated()->json('entrada');
        $this->assertSame(1440, $e['kcal']);
        // El + de la lista: uno más
        $this->patchJson("/api/alimentacion/entradas/{$e['id']}", ['food' => 'tamal', 'cantidad' => 1200])->assertOk()->assertJsonPath('entrada.kcal', 2160);

        // Registro rápido de varios: queda cuántos fueron, y se puede volver a uno
        $r = $this->postJson('/api/alimentacion/entradas', $dia + ['nombre' => 'Empanada de la esquina', 'kcal' => 600, 'cantidad' => 2])->assertCreated()->json('entrada');
        $this->assertEquals([2, 'u', 600], [$r['cantidad'], $r['unidad'], $r['kcal']]);
        $this->patchJson("/api/alimentacion/entradas/{$r['id']}", ['nombre' => 'Empanada de la esquina', 'kcal' => 300, 'cantidad' => 1])
            ->assertOk()->assertJsonPath('entrada.cantidad', null)->assertJsonPath('entrada.kcal', 300);
    }

    public function test_las_porciones_se_cuentan_y_se_leen_del_buscador(): void
    {
        $node = (new ExecutableFinder)->find('node') ?? $this->markTestSkipped('Falta Node.');
        $textos = [
            ['tamal', 400, '1 tamal'], ['tamal', 800, '2 tamales'], ['tamal', 600, '1,5 tamales'], ['tamal', 200, '1/2 tamal'], ['tamal', 437, '437 g'],
            ['arepa', 160, '2 arepas medianas'], ['arroz', 80, '1/2 taza'], ['papa_frita', 230, '2 porciones medianas'], ['sushi', 55, '2 piezas'],
        ];
        $busquedas = [
            ['2 tamales', 'tamal', 800], ['dos tamales', 'tamal', 800], ['medio tamal', 'tamal', 200], ['2 tazas de arroz', 'arroz', 320], ['200 g de arroz', 'arroz', 200],
            ['200g arroz', 'arroz', 200], ['1,5 arepas', 'arepa', 120], ['2 tamales', 'arroz', null], ['2 tazas', 'arroz', null], ['tamal', 'tamal', null], ['1/2 arepa', 'arepa', 40],
            ['un migao', 'migao', 350], ['2 papas rellenas', 'papa_rellena', 400], ['tres aborrajados', 'aborrajado', 420], ['2 panes de arroz', 'pan_arroz', 30], ['3 mojojoyes', 'mojojoy', 30],
            ['2 bonice', 'bonice', 130], ['3 bon bon bum', 'bombon', 51], ['dos chocoramos', 'chocoramo', 130], ['un detodito', 'de_todito', 45],
        ];
        // Lo básico no se pierde entre cientos de platos
        $primeros = ['arroz' => 'arroz', 'huevo' => 'huevo', 'arepa' => 'arepa', 'papa' => 'papa', 'tamal' => 'tamal', 'pan' => 'pan', 'migao' => 'migao_aguapanela', 'papa rellena' => 'papa_rellena', 'arepa de huevo' => 'arepa_huevo', 'guajira' => 'friche', 'ibague' => 'tamal_tolimense', 'pasto' => 'cuy', 'tienda' => 'bonice', 'mecato' => 'cheese_tris', 'bon ice' => 'bonice'];
        $archivo = tempnam(sys_get_temp_dir(), 'mr');
        file_put_contents($archivo, json_encode(['catalogo' => Comidas::catalogo(), 'textos' => $textos, 'busquedas' => $busquedas, 'primeros' => array_keys($primeros)]));
        $p = new Process([$node, base_path('tests/js/porciones.mjs'), $archivo]);
        $p->run();
        @unlink($archivo);
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
        $r = json_decode($p->getOutput(), true);
        $this->assertSame(array_column($textos, 2), $r['textos']);
        $this->assertEquals(array_column($busquedas, 2), $r['busquedas']);
        $this->assertSame([], $r['raras']);
        foreach (array_values($primeros) as $i => $clave) {
            $this->assertContains($clave, $r['primeros'][$i]);
        }
        foreach (['arroz', 'huevo', 'arepa', 'papa', 'tamal', 'pan'] as $i => $clave) {
            $this->assertSame($clave, $r['primeros'][$i][0]);
        }
        foreach (['2 porciones', '2 patacones', '2 panes', '2 maracuyás', '2 cucharadas', '2 cuyes', '2 mojojoyes', '2 sándwiches', '2 × 1/4 de pollo'] as $x) {
            $this->assertContains($x, $r['dobles']);
        }
    }

    public function test_la_comida_colombiana_tiene_cuentas_coherentes(): void
    {
        $this->assertSame([], array_intersect_key(ComidasColombia::CATALOGO, ComidasTienda::CATALOGO), 'Claves repetidas');
        $nuevas = ComidasColombia::CATALOGO + ComidasTienda::CATALOGO;
        $claves = array_keys($nuevas);
        $comunes = array_diff_key(Comidas::CATALOGO, $nuevas);
        $this->assertGreaterThan(650, count($claves));
        $this->assertCount(count(Comidas::CATALOGO) - count($claves), $comunes);
        $nombres = array_map(fn ($a) => mb_strtolower($a[0]), Comidas::CATALOGO);
        $this->assertSame([], array_diff_key($nombres, array_unique($nombres)), 'Nombres repetidos');
        // El alcohol tiene calorías propias que no salen de los macros
        $alcohol = ['chicha', 'refajo', 'canelazo', 'hervido', 'aguardiente', 'ron', 'viche', 'arrechon', 'chirrinchi', 'sabajon', 'guarapo', 'michelada', 'four_loko',
            'cerveza_aguila', 'cerveza_aguila_light', 'cerveza_poker', 'cerveza_club', 'cerveza_costena', 'cerveza_corona', 'cola_pola'];
        foreach ($nuevas as $k => $a) {
            $this->assertCount(9, $a, $k);
            [$nombre, $unidad, $kcal, $p, $c, $g, $porciones, , $region] = $a;
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $k);
            $this->assertContains($unidad, ['g', 'ml'], $k);
            $this->assertNotSame('', $region, $k);
            $this->assertLessThanOrEqual(101, $p + $c + $g, $k);
            $this->assertNotEmpty($porciones, $k);
            foreach ($porciones as [$n, $cuanto]) {
                $this->assertTrue($cuanto >= 3 && $cuanto <= 1000, "{$k}: {$n}");
            }
            if (! in_array($k, $alcohol, true)) {
                $this->assertEqualsWithDelta(4 * $p + 4 * $c + 9 * $g, $kcal, max(8, $kcal * 0.06), "{$nombre}: las calorías no cuadran con los macros");
            }
        }
    }

    public function test_registrar_comida_con_el_catalogo_y_rapido(): void
    {
        $this->actingAs($this->persona());

        // 150 g de pechuga: 165 × 1,5 = 247,5 kcal y 46,5 g de proteína. Los números salen del servidor.
        $e = $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-10', 'comida' => 'almuerzo', 'food' => 'pollo', 'cantidad' => 150, 'kcal' => 1])
            ->assertCreated()->json('entrada');
        $this->assertSame(248, $e['kcal']);
        $this->assertEquals(46.5, $e['proteina']);
        $this->assertSame('Pechuga de pollo', $e['nombre']);

        $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-10', 'comida' => 'snack', 'nombre' => 'Postre de la abuela', 'kcal' => 320, 'grasa' => 12])->assertCreated();
        $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-10', 'comida' => 'snack', 'nombre' => 'Algo'])->assertJsonValidationErrors('kcal');
        $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-10', 'comida' => 'snack', 'food' => 'no-existe', 'cantidad' => 1])->assertStatus(422);
        $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-10', 'comida' => 'brunch', 'food' => 'pollo', 'cantidad' => 1])->assertJsonValidationErrors('comida');

        $d = $this->getJson('/api/alimentacion?fecha=2027-03-10')->assertOk()->json('dia');
        $this->assertSame(248 + 320, $d['totales']['kcal']);
        $this->assertCount(1, $d['comidas']['almuerzo']);
        $this->assertCount(1, $d['comidas']['snack']);

        // Cambiar la cantidad recalcula; mover de comida no toca los números
        $this->patchJson("/api/alimentacion/entradas/{$e['id']}", ['food' => 'pollo', 'cantidad' => 100])->assertJsonPath('entrada.kcal', 165);
        $this->patchJson("/api/alimentacion/entradas/{$e['id']}", ['comida' => 'cena'])->assertJsonPath('entrada.comida', 'cena')->assertJsonPath('entrada.kcal', 165);
    }

    public function test_meta_automatica_con_el_perfil(): void
    {
        $this->actingAs($this->persona());

        // Hombre, 30 años, 175 cm, 70 kg: BMR = 700 + 1093,75 − 150 + 5 = 1648,75 × 1,2 = 1978,5 → 1980
        $m = $this->getJson('/api/alimentacion')->json('meta');
        $this->assertTrue($m['completo']);
        $this->assertSame(1980, $m['kcal']);
        $this->assertSame(112, $m['proteina']); // 1,6 g/kg
        $this->assertSame(10, $m['agua']);      // 70 × 35 / 250

        // Bajar: −20 %. Lo escrito a mano manda.
        $m = $this->patchJson('/api/alimentacion/ajustes', ['objetivo' => 'bajar', 'actividad' => 'sentado'])->json('meta');
        $this->assertSame(1580, $m['kcal']);
        $this->assertSame(140, $m['proteina']);
        $m = $this->patchJson('/api/alimentacion/ajustes', ['kcal' => 2200, 'agua' => 12])->json('meta');
        $this->assertSame(2200, $m['kcal']);
        $this->assertTrue($m['manual']['kcal']);
        $this->assertSame(12, $m['agua']);
        $this->patchJson('/api/alimentacion/ajustes', ['kcal' => null])->assertJsonPath('meta.kcal', 1580);

        // El peso nuevo va al registro del gym
        $this->patchJson('/api/alimentacion/ajustes', ['peso' => '80,5'])->assertJsonPath('perfil.peso', 80.5);
        $this->patchJson('/api/alimentacion/ajustes', ['altura' => 40])->assertJsonValidationErrors('altura');
    }

    public function test_un_menor_no_baja_de_lo_que_gasta(): void
    {
        $u = User::factory()->create(['gym_sex' => 'mujer', 'gym_birthdate' => '2012-01-01', 'gym_height' => 160, 'nut_goal' => 'bajar']);
        $u->bodyWeights()->create(['date' => '2027-03-01', 'weight' => 55]);
        $m = $this->actingAs($u)->getJson('/api/alimentacion')->json('meta');
        $this->assertNotNull($m['nota']);
        $this->assertSame((int) (round($m['gasto'] / 10) * 10), $m['kcal']);
    }

    public function test_lo_quemado_en_deporte_y_gym(): void
    {
        $u = $this->persona();
        $this->actingAs($u);
        $this->postJson('/api/deporte/sesiones', ['sport' => 'yoga', 'fecha' => '2027-03-10', 'duracion' => 3600]); // 2,5 × 70 = 175
        $u->workouts()->create(['name' => 'Pierna', 'started_at' => Carbon::parse('2027-03-10 07:00', 'America/Bogota'), 'finished_at' => Carbon::parse('2027-03-10 08:00', 'America/Bogota')]);

        $q = $this->getJson('/api/alimentacion?fecha=2027-03-10')->json('dia.quemadas');
        $this->assertSame(175, $q['deporte']);
        $this->assertSame(350, $q['gym']); // 5 × 70 × 1
        $this->assertSame(525, $q['total']);
    }

    public function test_repetir_guardar_favoritos_y_propios(): void
    {
        $u = $this->persona();
        $this->actingAs($u);
        foreach (['huevo' => 100, 'arepa' => 80, 'tinto' => 100] as $f => $c) {
            $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-09', 'comida' => 'desayuno', 'food' => $f, 'cantidad' => $c]);
        }

        $this->postJson('/api/alimentacion/repetir', ['fecha' => '2027-03-10', 'desde' => '2027-03-09', 'comida' => 'desayuno'])->assertJsonPath('copiadas', 3);
        $this->postJson('/api/alimentacion/repetir', ['fecha' => '2027-03-10', 'desde' => '2027-03-09', 'comida' => 'cena'])->assertStatus(422);

        $g = $this->postJson('/api/alimentacion/guardadas', ['nombre' => 'Desayuno de siempre', 'fecha' => '2027-03-09', 'comida' => 'desayuno'])->assertCreated()->json();
        $this->assertCount(3, $g['items']);
        $this->postJson("/api/alimentacion/guardadas/{$g['id']}/usar", ['fecha' => '2027-03-11', 'comida' => 'cena'])->assertJsonPath('copiadas', 3);
        $this->assertSame(3, $u->foodEntries()->whereDate('date', '2027-03-11')->where('meal', 'cena')->count());

        $this->postJson('/api/alimentacion/favoritos', ['food' => 'huevo'])->assertJsonPath('favorito', true);
        $this->postJson('/api/alimentacion/favoritos', ['food' => 'huevo'])->assertJsonPath('favorito', false);

        // Alimento propio: 40 g = 180 kcal, 25 g de proteína → 20 g son 90 kcal
        $p = $this->postJson('/api/alimentacion/alimentos', ['nombre' => 'Barra proteína X', 'unidad' => 'g', 'base' => 40, 'kcal' => 180, 'proteina' => 25, 'porcion' => '1 barra', 'porcion_cantidad' => 40])
            ->assertCreated()->json();
        $this->postJson('/api/alimentacion/entradas', ['fecha' => '2027-03-10', 'comida' => 'snack', 'food' => $p['clave'], 'cantidad' => 20])->assertJsonPath('entrada.kcal', 90);

        $d = $this->getJson('/api/alimentacion')->json();
        $this->assertSame('huevo', collect($d['frecuentes'])->firstWhere('clave', 'huevo')['clave']);
        $this->assertSame(1, $d['racha'] >= 1 ? 1 : 0);
        $this->assertCount(1, $d['propios']);

        // Lo de otra persona no se toca
        $otro = User::factory()->create();
        $ajena = $otro->foodEntries()->create(['date' => '2027-03-10', 'meal' => 'cena', 'name' => 'X', 'kcal' => 1]);
        $this->deleteJson("/api/alimentacion/entradas/{$ajena->id}")->assertNotFound();
    }

    public function test_agua_racha_y_semana(): void
    {
        $u = $this->persona();
        $this->actingAs($u);
        $this->putJson('/api/alimentacion/agua', ['fecha' => '2027-03-10', 'vasos' => 5])->assertOk();
        foreach (['2027-03-08', '2027-03-09', '2027-03-10'] as $f) {
            $this->postJson('/api/alimentacion/entradas', ['fecha' => $f, 'comida' => 'almuerzo', 'food' => 'arroz', 'cantidad' => 160]);
        }

        $d = $this->getJson('/api/alimentacion')->json();
        $this->assertSame(5, $d['dia']['agua']);
        $this->assertSame(3, $d['racha']);
        $this->assertCount(7, $d['semana']);
        $this->assertSame(208, end($d['semana'])['kcal']);
    }

    public function test_aviso_de_agua_solo_si_va_atrasado(): void
    {
        $u = $this->persona();
        $u->update(['aviso_agua' => true, 'nut_timezone' => 'America/Bogota']);
        $u->pushSubscriptions()->create(['endpoint' => 'https://push.example/1', 'p256dh' => 'k', 'auth' => 't']);

        // 12:00 con 0 vasos (debería llevar 4 de 10): avisa
        $a = AvisarAgua::aviso($u, now());
        $this->assertNotNull($a);
        $this->assertStringContainsString('10 vasos', $a['body']);
        $this->artisan('agua:avisar')->assertSuccessful();
        $this->assertCount(1, Push::$fingidos);

        // Una hora después no repite (cada 2 h)
        Carbon::setTestNow(now()->addHour());
        $this->assertNull(AvisarAgua::aviso($u->fresh(), now()));

        // Si va al día, no molesta; de noche tampoco
        Carbon::setTestNow(now()->addHours(2));
        $u->waterDays()->create(['date' => '2027-03-10', 'glasses' => 8]);
        $this->assertNull(AvisarAgua::aviso($u->fresh(), now()));
        Carbon::setTestNow(Carbon::parse('2027-03-10 22:30', 'America/Bogota'));
        $u->waterDays()->update(['glasses' => 0]);
        $this->assertNull(AvisarAgua::aviso($u->fresh(), now()));
    }
}
