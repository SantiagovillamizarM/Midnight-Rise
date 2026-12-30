<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Lo que recomienda Nox según el módulo (public/js/nox-consejos.js), con datos reales de una cuenta. */
class ConsejosTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Miércoles 10 de marzo de 2027, 5 p. m. en Bogotá
        Carbon::setTestNow(Carbon::parse('2027-03-10 17:00', 'America/Bogota'));
        $this->user = User::factory()->create(['timezone' => 'America/Bogota']);
        $this->actingAs($this->user);
    }

    public function test_cuenta_nueva_cada_modulo_dice_por_donde_empezar(): void
    {
        $c = $this->consejos();

        foreach (['dinero', 'alimentacion', 'gym', 'deporte', 'recordatorios', 'calendario', 'musica'] as $m) {
            $this->assertNotEmpty($c[$m]['casos'], $m);
            $this->assertTrue($c[$m]['casos'][0]['inicial'] ?? false, $m);
        }
        // Inicio no se llena de "todavía no has usado esto"
        $this->assertSame([], $c['inicio']['casos']);
    }

    public function test_todos_los_modulos_tienen_consejos_comunes_y_caben_en_el_globo(): void
    {
        foreach ($this->consejos() as $m => $c) {
            $this->assertGreaterThanOrEqual(6, count($c['comunes']), $m);
            foreach ([...$c['comunes'], ...$c['casos']] as $x) {
                $this->assertLessThanOrEqual(240, mb_strlen($x['texto']), $x['texto']);
                $this->assertDoesNotMatchRegularExpression('/undefined|NaN|null|\[object/', $x['texto']);
            }
        }
    }

    public function test_recomienda_con_los_numeros_de_la_persona_y_solo_en_su_modulo(): void
    {
        $d = $this->getJson('/api/dinero')->json();
        $cuenta = $d['cuentas'][0]['id'];
        $cat = collect($d['categorias'])->firstWhere('tipo', 'gasto');
        $this->patchJson("/api/dinero/categorias/{$cat['id']}", ['nombre' => $cat['nombre'], 'tipo' => 'gasto', 'color' => $cat['color'], 'icono' => $cat['icono'], 'presupuesto' => 100000])->assertOk();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'ingreso', 'monto' => 500000, 'cuenta' => $cuenta, 'fecha' => '2027-03-01'])->assertCreated();
        $this->postJson('/api/dinero/movimientos', ['tipo' => 'gasto', 'monto' => 90000, 'cuenta' => $cuenta, 'categoria' => $cat['id'], 'fecha' => '2027-03-09'])->assertCreated();
        $this->postJson('/api/dinero/fijos', ['nombre' => 'Internet', 'tipo' => 'gasto', 'monto' => 80000, 'frecuencia' => 'mensual', 'fecha' => '2027-03-11', 'auto' => false])->assertCreated();
        $this->postJson('/api/tasks', ['title' => 'Pagar la matrícula', 'fecha' => '2027-03-07'])->assertCreated();
        $this->postJson('/api/eventos', ['title' => 'Dentista', 'inicio' => '2027-03-11', 'hora' => '09:00', 'hora_fin' => '10:00', 'color' => 'indigo'])->assertCreated();
        $this->postJson('/api/eventos', ['title' => 'Reunión', 'inicio' => '2027-03-11', 'hora' => '09:30', 'color' => 'indigo'])->assertCreated();
        $this->patchJson('/api/alimentacion/ajustes', ['sexo' => 'hombre', 'nacimiento' => '1998-01-01', 'altura' => 175, 'peso' => 75, 'actividad' => 'sentado', 'objetivo' => 'mantener'])->assertOk();

        $c = $this->consejos();
        $textos = fn (string $m) => str_replace("\u{a0}", ' ', implode("\n", array_column($c[$m]['casos'], 'texto')));

        $this->assertStringContainsString('Mañana toca pagar «Internet»: $ 80.000', $textos('dinero'));
        $this->assertStringContainsString('te quedan $ 10.000 para 22 días', $textos('dinero'));
        $this->assertStringContainsString('ahorro-', implode(' ', array_column($c['dinero']['casos'], 'clave')));
        $this->assertStringContainsString('«Pagar la matrícula» se quedó atrás hace 3 días', $textos('recordatorios'));
        $this->assertStringContainsString('se cruzan mañana', $textos('calendario'));
        $this->assertStringContainsString('Vas en 0 de', $textos('alimentacion'));
        $this->assertStringNotContainsString('Internet', $textos('gym').$textos('recordatorios').$textos('alimentacion'));

        // De lo más urgente a lo menos, y en Inicio lo más urgente de cada módulo con su enlace
        $pesos = array_column($c['dinero']['casos'], 'peso');
        $this->assertSame(collect($pesos)->sortDesc()->values()->all(), $pesos);
        $this->assertSame('dinero', $c['inicio']['casos'][0]['modulo']);
        $this->assertSame(['texto' => 'Ir a Dinero', 'ir' => '/app/dinero'], $c['inicio']['casos'][0]['boton']);
        $this->assertCount(3, $c['inicio']['casos']);
    }

    public function test_gym_y_deporte_miran_lo_que_ya_se_hizo(): void
    {
        foreach (range(0, 4) as $i) {
            $f = now()->subDays($i);
            $this->user->workouts()->create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Pierna', 'started_at' => $f->copy()->subHours(2)->utc(), 'finished_at' => $f->copy()->subHour()->utc()]);
        }
        $this->postJson('/api/deporte/sesiones', ['sport' => 'futbol', 'fecha' => '2027-03-11', 'hora' => '19:00', 'plan' => true])->assertCreated();
        $c = $this->consejos();

        $this->assertStringContainsString('Llevas 5 días seguidos entrenando', $c['gym']['casos'][0]['texto']);
        $this->assertStringContainsString('Mañana tienes «Fútbol» a las 7:00 p. m. Deja', $c['deporte']['casos'][0]['texto']);
    }

    /** Los botones apuntan a cosas que existen en la pantalla de su módulo. */
    public function test_los_botones_llevan_a_algo_que_existe(): void
    {
        $js = file_get_contents(public_path('js/nox-consejos.js'));
        preg_match_all("#ir: '(/app[^']*)'#", $js, $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $url) {
            $this->assertNotSame(404, $this->get($url)->status(), $url);
        }
        $html = implode('', array_map(fn ($m) => file_get_contents(resource_path("views/app/$m.blade.php")), ['dinero', 'alimentacion', 'gym/index', 'deporte', 'recordatorios', 'calendario', 'musica']));
        preg_match_all("#(?:toca|muestra): '([^']+)'#", $js, $m);
        foreach (array_unique($m[1]) as $selector) {
            preg_match_all('#[.\#]([\w-]+)|\[([\w-]+)#', $selector, $partes, PREG_SET_ORDER);
            foreach ($partes as $p) {
                $this->assertStringContainsString($p[1] ?: $p[2], $html, $selector);
            }
        }
        $this->get('/app/dinero')->assertOk()->assertSee('/js/nox-consejos.js', false);
    }

    private function consejos(): array
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('Hace falta Node para probar lo que corre en el navegador.');
        }
        $partes = $this->actingAs($this->user->fresh())->getJson('/api/copia')->assertOk()->json('partes');
        $archivo = tempnam(sys_get_temp_dir(), 'mr');
        file_put_contents($archivo, json_encode(['zona' => 'America/Bogota', 'ahora' => now()->getTimestampMs(), 'partes' => $partes], JSON_THROW_ON_ERROR));
        $p = new Process([$node, base_path('tests/js/consejos.mjs'), $archivo]);
        $p->run();
        @unlink($archivo);
        $this->assertTrue($p->isSuccessful(), $p->getOutput().$p->getErrorOutput());

        return json_decode($p->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
