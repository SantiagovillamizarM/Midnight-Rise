<?php

namespace Tests\Feature;

use App\Models\Playlist;
use App\Models\User;
use App\Support\Inicio;
use App\Support\Musica;
use App\Support\Push;
use App\Support\Recordatorios;
use App\Support\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * La app sin internet hace las mismas cuentas que el servidor: se hacen los mismos cambios en los dos lados
 * (aquí con la API; en Node con public/js/sin-red-mundo.js) y todas las respuestas tienen que dar igual.
 */
class SinRedTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $pasos = [];

    protected function setUp(): void
    {
        parent::setUp();
        Push::fingir();
        Carbon::setTestNow(Carbon::parse('2027-03-10 14:20:30', 'America/Bogota'));
        $this->user = User::factory()->create(['timezone' => 'America/Bogota']);
    }

    protected function tearDown(): void
    {
        Push::$fingidos = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_la_copia_trae_solo_lo_propio_y_las_partes_pedidas(): void
    {
        $otro = User::factory()->create();
        $otro->tasks()->create(['title' => 'Ajeno']);
        $this->user->tasks()->create(['title' => 'Mío']);

        $r = $this->actingAs($this->user)->getJson('/api/copia')->assertOk();
        $this->assertSame(['Mío'], array_column($r->json('partes.tareas.tareas'), 'title'));
        $this->assertSame($this->user->id, $r->json('usuario'));
        $this->assertCount(8, $r->json('partes'));

        $this->assertSame(['dinero'], array_keys($this->getJson('/api/copia?partes=dinero,nada')->json('partes')));
        auth()->logout();
        $this->getJson('/api/copia')->assertUnauthorized();
    }

    public function test_grupos_de_rutinas(): void
    {
        $u = $this->user;
        foreach (['Conjunto' => ['Torso' => [1, 4], 'Pierna' => [2, 5]], 'Grande' => ['Empuje' => [3], 'Jalón' => [3, 6]], 'Viaje' => ['Cuerpo' => [7]]] as $nombre => $rutinas) {
            $g[$nombre] = \App\Support\GymGrupos::crear($u, $nombre)->id;
            foreach ($rutinas as $r => $dias) {
                $ids[$r] = $u->routines()->forceCreate(['user_id' => $u->id, 'name' => $r, 'days' => $dias, 'routine_group_id' => $g[$nombre]])->id;
            }
        }
        $this->empezar();
        $this->paso('POST', "/app/gym/grupos/{$g['Grande']}/activar");
        $this->paso('POST', '/app/gym/rutinas/mover', ['ids' => [$ids['Torso'], $ids['Empuje']], 'grupo' => $g['Grande']]);
        $this->paso('POST', '/app/gym/rutinas/eliminar', ['ids' => [$ids['Jalón'], $ids['Pierna']]]);
        $this->paso('PUT', "/app/gym/grupos/{$g['Viaje']}", ['nombre' => 'Vacaciones']);
        $this->paso('DELETE', "/app/gym/grupos/{$g['Conjunto']}");
        $this->paso('DELETE', "/app/gym/grupos/{$g['Grande']}"); // era el activo: queda el otro
        $this->paso('DELETE', "/app/gym/grupos/{$g['Viaje']}"); // el único: no se puede
        $this->comparar();
    }

    public function test_recordatorios_y_calendario(): void
    {
        $u = $this->user;
        $rutina = $u->routines()->create(['name' => 'Pierna', 'days' => [1, 3, 5], 'hora' => '18:00']);
        $u->workouts()->create(['name' => 'Pierna', 'routine_id' => $rutina->id, 'started_at' => now()->subDays(2), 'finished_at' => now()->subDays(2)->addMinutes(55)]);
        $this->empezar();

        $lista = $this->paso('POST', '/api/listas', ['name' => ' Casa ', 'color' => 'verde', 'racha' => true])['id'];
        $this->paso('PATCH', "/api/listas/{$lista}", ['name' => 'Hogar', 'racha' => false]);
        $a = $this->paso('POST', '/api/tasks', ['title' => 'Pagar luz', 'fecha' => '2027-03-10', 'hora' => '15:00', 'lista' => $lista, 'important' => true, 'pasos' => [['t' => ' uno '], ['t' => ''], ['t' => 'dos', 'd' => true]]])['id'];
        $this->paso('POST', '/api/tasks', ['title' => 'Solo hora', 'hora' => '20:00']);
        $this->paso('POST', '/api/tasks', ['title' => 'Atrasado', 'fecha' => '2027-03-08', 'notes' => '  ']);
        $this->paso('POST', '/api/tasks', ['title' => 'Sin fecha']);
        $this->paso('POST', '/api/tasks', ['title' => 'Otro año', 'fecha' => '2028-01-15', 'hora' => '09:05']);
        $this->paso('PATCH', "/api/tasks/{$a}", ['done' => true]);
        $this->paso('PATCH', "/api/tasks/{$a}", ['done' => false, 'deshacer' => true]);
        foreach ([['diario', '2027-03-10', '08:00'], ['laborables', '2027-03-05', null], ['semanal', '2027-02-22', '16:00'], ['mensual', '2027-01-31', '07:00'], ['anual', '2026-03-10', null], ['mensual', '2027-03-31', null]] as [$rep, $f, $h]) {
            $id = $this->paso('POST', '/api/tasks', ['title' => "R {$rep}", 'fecha' => $f, 'hora' => $h, 'repeat' => $rep, 'lista' => $lista])['id'];
            $this->paso('PATCH', "/api/tasks/{$id}", ['done' => true]);
            $this->paso('POST', "/api/tasks/{$id}/posponer", ['cuanto' => '3h']);
            $this->travel(1)->days();
            $this->paso('PATCH', "/api/tasks/{$id}", ['done' => true]);
        }
        $b = $this->paso('POST', '/api/tasks', ['title' => 'Repite sin fecha', 'repeat' => 'diario'])['id'];
        foreach (['10m', '1h', 'manana', 'nunca'] as $c) {
            $this->paso('POST', "/api/tasks/{$b}/posponer", ['cuanto' => $c]);
        }
        $this->paso('PATCH', "/api/tasks/{$b}", ['fecha' => null]);
        $this->paso('PATCH', "/api/tasks/{$b}", ['title' => '', 'lista' => 999]);
        $this->paso('DELETE', "/api/tasks/{$a}");
        $this->paso('DELETE', "/api/tasks/{$a}");
        $this->paso('DELETE', "/api/listas/{$lista}");

        // Eventos
        $base = ['title' => 'Cita', 'inicio' => '2027-03-17', 'fin' => '2027-03-17', 'hora' => '16:00', 'hora_fin' => '17:30', 'location' => 'Centro', 'aviso' => 60];
        $e = $this->paso('POST', '/api/eventos', $base)['id'];
        $this->paso('PATCH', "/api/eventos/{$e}", ['aviso' => 1440, 'color' => 'rosa'] + $base);
        $this->paso('POST', '/api/eventos', ['hora_fin' => '15:00'] + $base);
        $this->paso('POST', '/api/eventos', ['title' => 'Viaje', 'todo_dia' => true, 'inicio' => '2027-03-15', 'fin' => '2027-03-19', 'aviso' => 0]);
        foreach (['diario', 'laborables', 'semanal', 'mensual', 'anual'] as $rep) {
            $this->paso('POST', '/api/eventos', ['title' => $rep, 'inicio' => '2026-08-31', 'repeat' => $rep, 'hasta' => $rep === 'diario' ? '2027-03-20' : null, 'aviso' => 30, 'hora' => $rep === 'semanal' ? '10:00' : null]);
        }
        $this->paso('DELETE', "/api/eventos/{$e}");
        $this->paso('POST', '/api/eventos', ['title' => '', 'inicio' => '2027-03-15']);

        $this->comparar();
    }

    public function test_dinero(): void
    {
        $this->empezar();
        $c1 = $this->user->moneyAccounts()->first()->id;
        $gasto = $this->user->moneyCategories()->where('kind', 'gasto')->first()->id;
        $ingreso = $this->user->moneyCategories()->where('kind', 'ingreso')->first()->id;
        $u = '/api/dinero';
        $this->paso('PATCH', "{$u}/ajustes", ['siguiendo' => ['primero', '52semanas']]);
        $this->paso('PATCH', "{$u}/ajustes", ['siguiendo' => []]);

        $c2 = $this->paso('POST', "{$u}/cuentas", ['nombre' => 'Banco', 'tipo' => 'banco', 'color' => '#9aa6ff', 'inicial' => '1.250.000,55'])['id'];
        $this->paso('POST', "{$u}/movimientos", ['tipo' => 'ingreso', 'monto' => '2.000.000', 'cuenta' => $c1, 'categoria' => $ingreso, 'fecha' => '2027-03-01', 'nota' => 'Sueldo']);
        $this->paso('POST', "{$u}/movimientos", ['tipo' => 'ingreso', 'monto' => 5, 'cuenta' => $c1, 'categoria' => $gasto, 'fecha' => '2027-03-01']);
        $cat = $this->paso('POST', "{$u}/categorias", ['nombre' => 'Mascota', 'tipo' => 'gasto', 'icono' => 'patita', 'color' => '#7fe0a8', 'presupuesto' => '100.000'])['id'];
        $ids = [];
        foreach ([['10,50', '2027-03-02'], ['79.000', '2027-03-10'], ['1.005', '2027-02-28'], ['30000', '2027-03-10'], ['12', '2026-11-30'], ['7', '2027-03-31']] as $i => [$m, $f]) {
            $ids[] = $this->paso('POST', "{$u}/movimientos", ['tipo' => 'gasto', 'monto' => $m, 'cuenta' => $i % 2 ? $c1 : $c2, 'categoria' => $i === 2 ? $gasto : $cat, 'fecha' => $f])['movimiento']['id'];
        }
        $this->paso('POST', "{$u}/movimientos", ['tipo' => 'gasto', 'monto' => '33,33', 'cuenta' => $c1, 'fecha' => '2027-03-05']);
        $t = $this->paso('POST', "{$u}/movimientos", ['tipo' => 'transferencia', 'monto' => '100.000', 'cuenta' => $c1, 'destino' => $c2, 'fecha' => '2027-03-09'])['movimiento']['id'];
        $this->paso('POST', "{$u}/movimientos", ['tipo' => 'transferencia', 'monto' => '1', 'cuenta' => $c1, 'destino' => $c1, 'fecha' => '2027-03-09']);
        $this->paso('POST', "{$u}/movimientos", ['tipo' => 'gasto', 'monto' => '0', 'cuenta' => $c1, 'fecha' => '2027-03-09']);
        $this->paso('PATCH', "{$u}/movimientos/{$ids[0]}", ['tipo' => 'gasto', 'monto' => '20', 'cuenta' => $c1, 'categoria' => $cat, 'fecha' => '2027-02-10', 'nota' => ' x ']);
        $this->paso('PATCH', "{$u}/movimientos/{$t}", ['tipo' => 'ingreso', 'monto' => '1', 'cuenta' => $c2, 'fecha' => '2027-03-09']);
        $this->paso('DELETE', "{$u}/movimientos/{$ids[3]}");
        $this->paso('PATCH', "{$u}/categorias/{$cat}", ['nombre' => 'Gato', 'tipo' => 'gasto', 'icono' => 'patita', 'color' => '#7fe0a8', 'presupuesto' => null]);

        $f = $this->paso('POST', "{$u}/fijos", ['nombre' => 'Arriendo', 'tipo' => 'gasto', 'monto' => '900.000', 'categoria' => $cat, 'frecuencia' => 'mensual', 'fecha' => '2027-01-31', 'aviso' => 3])['id'];
        $this->paso('POST', "{$u}/fijos/{$f}/pagar", []);
        $this->paso('POST', "{$u}/fijos/{$f}/pagar", ['monto' => '950.000', 'cuenta' => $c2, 'fecha' => '2027-03-02']);
        $f2 = $this->paso('POST', "{$u}/fijos", ['nombre' => 'Dominio', 'tipo' => 'gasto', 'monto' => '80', 'cuenta' => $c2, 'frecuencia' => 'anual', 'fecha' => '2027-03-14', 'auto' => true])['id'];
        $this->paso('PATCH', "{$u}/fijos/{$f2}", ['nombre' => 'Dominio', 'tipo' => 'gasto', 'monto' => '85', 'cuenta' => $c2, 'frecuencia' => 'anual', 'fecha' => '2027-03-20', 'auto' => false]);
        $this->paso('PATCH', "{$u}/ajustes", ['moneda' => 'EUR']);

        $m = $this->paso('POST', "{$u}/metas", ['nombre' => 'Viaje', 'meta' => '1.000', 'fecha' => '2027-09-01', 'color' => '#7fe0a8'])['id'];
        $this->paso('POST', "{$u}/metas/{$m}/aportar", ['monto' => '400', 'cuenta' => $c1, 'fecha' => '2027-03-10']);
        $this->paso('POST', "{$u}/metas/{$m}/aportar", ['monto' => '500', 'cuenta' => $c1, 'fecha' => '2027-03-10', 'retirar' => true]);
        $this->paso('POST', "{$u}/metas/{$m}/aportar", ['monto' => '100', 'cuenta' => $c2, 'fecha' => '2027-03-10', 'retirar' => true]);
        $this->paso('POST', "{$u}/metas/{$m}/aportar", ['monto' => '700', 'cuenta' => $c1, 'fecha' => '2027-03-10']);
        $this->paso('PATCH', "{$u}/metas/{$m}", ['nombre' => 'Mar', 'meta' => '2.000', 'fecha' => '2027-04-05', 'color' => '#7fe0a8']);
        $m2 = $this->paso('POST', "{$u}/metas", ['nombre' => 'Moto', 'meta' => '9', 'color' => '#7fe0a8'])['id'];
        $this->paso('POST', "{$u}/metas/{$m2}/aportar", ['monto' => '3', 'cuenta' => $c1, 'fecha' => '2027-03-10']);
        $this->paso('DELETE', "{$u}/metas/{$m2}");

        $d = $this->paso('POST', "{$u}/deudas", ['tipo' => 'debo', 'persona' => 'Ana', 'monto' => '300', 'cuenta' => $c1, 'fecha' => '2027-04-01'])['id'];
        $this->paso('POST', "{$u}/deudas/{$d}/abonar", ['monto' => '400', 'cuenta' => $c1, 'fecha' => '2027-03-10']);
        $ab = $this->paso('POST', "{$u}/deudas/{$d}/abonar", ['monto' => '100,10', 'cuenta' => $c1, 'fecha' => '2027-03-10'])['movimiento'];
        $this->paso('POST', "{$u}/deudas/{$d}/abonar", ['monto' => '199,90', 'cuenta' => $c2, 'fecha' => '2027-03-10']);
        $this->paso('DELETE', "{$u}/movimientos/{$ab}");
        $d2 = $this->paso('POST', "{$u}/deudas", ['tipo' => 'medeben', 'persona' => 'Luis', 'monto' => '50', 'cuenta' => $c2, 'nota' => 'ojo'])['id'];
        $this->paso('POST', "{$u}/deudas/{$d2}/abonar", ['monto' => '20', 'cuenta' => $c1, 'fecha' => '2027-03-10']);
        $this->paso('DELETE', "{$u}/deudas/{$d2}");

        $this->paso('DELETE', "{$u}/categorias/{$cat}");
        $this->paso('DELETE', "{$u}/fijos/{$f}");
        $this->paso('DELETE', "{$u}/cuentas/{$c2}");
        $this->paso('PATCH', "{$u}/cuentas/{$c1}", ['nombre' => 'Bolsillo', 'tipo' => 'efectivo', 'color' => '#7fe0a8', 'inicial' => '-10', 'archivada' => true]);
        $this->paso('DELETE', "{$u}/cuentas/{$c2}", ['confirmar' => true]);
        $this->paso('DELETE', "{$u}/cuentas/{$c1}", ['confirmar' => true]);

        $this->comparar();
    }

    public function test_comida_y_deporte(): void
    {
        $u = $this->user;
        $u->bodyWeights()->create(['date' => '2027-03-01', 'weight' => 81.35]);
        $u->workouts()->create(['name' => 'Fuerza', 'started_at' => now()->subHours(3), 'finished_at' => now()->subHours(2)]);
        $u->foodEntries()->create(['date' => '2027-01-02', 'meal' => 'cena', 'food' => 'arepa', 'name' => 'Arepa', 'qty' => 80, 'unit' => 'g', 'kcal' => 175.2, 'protein' => 3.7, 'carbs' => 34.4, 'fat' => 2.6]);
        $this->empezar();
        $a = '/api/alimentacion';

        $propio = $this->paso('POST', "{$a}/alimentos", ['nombre' => 'Ñame árabe', 'unidad' => 'g', 'base' => 30, 'kcal' => '120', 'proteina' => 3.3, 'porcion' => 'bola', 'porcion_cantidad' => 45])['clave'];
        $this->paso('POST', "{$a}/alimentos", ['nombre' => 'Té', 'unidad' => 'ml', 'base' => 100, 'kcal' => 0]);
        $ids = [];
        foreach ([['2027-03-10', 'desayuno', 'huevo', 100], ['2027-03-10', 'desayuno', $propio, 37], ['2027-03-09', 'cena', 'arroz_pollo', 333], ['2027-03-08', 'cena', 'huevo', 50], ['2027-03-10', 'snack', 'huevo', 75]] as [$f, $c, $k, $q]) {
            $ids[] = $this->paso('POST', "{$a}/entradas", ['fecha' => $f, 'comida' => $c, 'food' => $k, 'cantidad' => $q])['entrada']['id'];
        }
        // Registro rápido de varios, y uno más después
        $varios = $this->paso('POST', "{$a}/entradas", ['fecha' => '2027-03-10', 'comida' => 'snack', 'nombre' => 'Empanada', 'kcal' => 600, 'grasa' => 30.4, 'cantidad' => 2])['entrada']['id'];
        $this->paso('PATCH', "{$a}/entradas/{$varios}", ['nombre' => 'Empanada', 'kcal' => 900, 'grasa' => 45.6, 'cantidad' => 3]);
        $this->paso('POST', "{$a}/entradas", ['fecha' => '2027-03-10', 'comida' => 'cena', 'nombre' => 'Rápido', 'kcal' => 450.6, 'grasa' => 12.25]);
        $this->paso('POST', "{$a}/entradas", ['fecha' => '2027-03-10', 'comida' => 'cena']);
        $this->paso('PATCH', "{$a}/entradas/{$ids[0]}", ['comida' => 'almuerzo']);
        $this->paso('PATCH', "{$a}/entradas/{$ids[0]}", ['food' => 'huevo', 'cantidad' => 155]);
        $this->paso('POST', "{$a}/repetir", ['fecha' => '2027-03-10', 'desde' => '2027-03-09', 'comida' => 'cena']);
        $this->paso('POST', "{$a}/repetir", ['fecha' => '2027-03-10', 'desde' => '2027-03-01', 'comida' => 'cena']);
        $g = $this->paso('POST', "{$a}/guardadas", ['nombre' => 'De siempre', 'fecha' => '2027-03-10', 'comida' => 'cena'])['id'];
        $this->paso('POST', "{$a}/guardadas/{$g}/usar", ['fecha' => '2027-03-07', 'comida' => 'almuerzo']);
        $this->paso('POST', "{$a}/favoritos", ['food' => $propio]);
        $this->paso('POST', "{$a}/favoritos", ['food' => 'huevo']);
        $this->paso('POST', "{$a}/favoritos", ['food' => 'huevo']);
        $this->paso('PUT', "{$a}/agua", ['fecha' => '2027-03-10', 'vasos' => 5]);
        $this->paso('PUT', "{$a}/agua", ['fecha' => '2027-03-10', 'vasos' => 7]);
        $this->paso('PATCH', "{$a}/ajustes", ['sexo' => 'hombre', 'nacimiento' => '1995-03-11', 'altura' => 178, 'peso' => '80,5', 'actividad' => 'ligero', 'objetivo' => 'bajar']);
        $this->paso('PATCH', "{$a}/ajustes", ['nacimiento' => '2012-01-01', 'vaso_ml' => 300]);
        $this->paso('PATCH', "{$a}/ajustes", ['kcal' => 2222, 'proteina' => 150, 'ejercicio' => false, 'aviso_agua' => true, 'aviso_desde' => 9, 'aviso_hasta' => 20]);
        $this->paso('PATCH', "{$a}/ajustes", ['kcal' => 10]);
        $this->paso('DELETE', "{$a}/entradas/{$ids[2]}");
        $this->paso('DELETE', "{$a}/guardadas/{$g}");
        $this->paso('DELETE', "{$a}/alimentos/".substr($propio, 1));

        $d = '/api/deporte';
        $mio = $this->paso('POST', "{$d}/deportes", ['nombre' => 'Patinaje', 'tipo' => 'distancia'])['clave'];
        $s = [];
        foreach ([
            ['sport' => 'correr', 'fecha' => '2027-03-08', 'duracion' => 1500, 'distancia' => 5100, 'vueltas' => [300, 305]], ['sport' => 'correr', 'fecha' => '2027-03-10', 'hora' => '06:30', 'duracion' => 1440, 'distancia' => 5050, 'title' => 'Mañanera'],
            ['sport' => 'caminar', 'fecha' => '2027-03-09', 'duracion' => 3000, 'distancia' => 3500], ['sport' => 'bici', 'fecha' => '2027-02-20', 'duracion' => 5400, 'distancia' => 41234], ['sport' => 'natacion', 'fecha' => '2027-02-10', 'duracion' => 1801, 'distancia' => 1250],
            ['sport' => 'futbol', 'fecha' => '2027-03-10', 'duracion' => 5400, 'partido' => true, 'rival' => 'Águilas', 'a_favor' => 3, 'en_contra' => 1, 'goles' => 1, 'asistencias' => 2], ['sport' => 'futbol', 'fecha' => '2027-03-10', 'partido' => true, 'a_favor' => 0, 'en_contra' => 0],
            ['sport' => $mio, 'fecha' => '2027-03-09', 'duracion' => 45, 'distancia' => 900], ['sport' => 'yoga', 'fecha' => '2027-03-10', 'duracion' => 1200, 'calorias' => 77, 'notas' => ' suave '],
            ['sport' => 'futbol', 'fecha' => '2027-03-11', 'hora' => '19:00', 'plan' => true, 'partido' => true, 'rival' => 'Leones', 'aviso' => 120], ['sport' => 'tenis', 'fecha' => '2027-03-11', 'plan' => true, 'aviso' => 1440, 'notas' => str_repeat('nota larga ', 12)],
            ['sport' => 'nada', 'fecha' => '2027-03-11'],
        ] as $x) {
            $s[] = $this->paso('POST', "{$d}/sesiones", $x)['sesion']['id'] ?? null;
        }
        $this->paso('PATCH', "{$d}/sesiones/{$s[0]}", ['sport' => 'correr', 'fecha' => '2027-03-08', 'duracion' => 1300, 'distancia' => 5000]);
        $this->paso('PATCH', "{$d}/sesiones/{$s[9]}", ['sport' => 'futbol', 'fecha' => '2027-03-11', 'plan' => false, 'duracion' => 60]);
        foreach ([['sesiones', null, 4], ['km', 'correr', 20], ['minutos', $mio, 90], ['kcal', null, 1500], ['km', null, 0]] as [$m, $k, $n]) {
            $this->paso('POST', "{$d}/metas", ['metrica' => $m, 'sport' => $k, 'meta' => $n]);
        }
        $this->paso('DELETE', "{$d}/metas/".$u->sportGoals()->first()->id);
        $this->paso('DELETE', "{$d}/sesiones/{$s[1]}");
        $this->paso('DELETE', "{$d}/deportes/".substr($mio, 1));

        $this->comparar();
    }

    public function test_musica_y_perfil(): void
    {
        $u = $this->user;
        $this->actingAs($u)->get('/app/musica')->assertOk();
        $this->getJson('/api/musica')->assertOk();
        $c = [];
        foreach (['Uno', 'Dos', 'Tres'] as $i => $t) {
            $c[] = $u->songs()->create(['title' => $t, 'artist' => null, 'album' => null, 'duration' => 100 + $i, 'file' => "{$i}.mp3", 'mime' => 'audio/mpeg', 'size' => 1000 * ($i + 1)])->id;
        }
        foreach ([1, 2, 4] as $d) {
            $u->focusSessions()->create(['date' => now()->subDays($d)->toDateString(), 'minutes' => 25]);
        }
        $lista0 = $u->playlists()->first()->id;
        $enlace = $u->musicLinks()->create(['playlist_id' => $lista0, 'kind' => 'spotify', 'ref' => 'track/abcdefghijklmnop', 'url' => 'https://open.spotify.com/track/abcdefghijklmnop', 'title' => 'S', 'position' => 0])->id;
        $this->empezar();
        $m = '/api/musica';
        $this->paso('PATCH', "{$m}/canciones/{$c[0]}", ['titulo' => ' Uno bis ', 'artista' => ' ', 'favorita' => true]);
        $this->paso('PATCH', "{$m}/canciones/{$c[0]}", ['titulo' => '']);
        $this->paso('POST', "{$m}/canciones/{$c[1]}/escuchada");
        $l = $this->paso('POST', "{$m}/listas", ['nombre' => 'Viaje', 'momento' => 'otra', 'color' => '#ff8fa3'])['id'];
        $this->paso('PUT', "{$m}/listas/{$l}/canciones", ['canciones' => [$c[2], $c[0], $c[1]]]);
        $this->paso('PATCH', "{$m}/listas/{$l}", ['nombre' => 'Paseo', 'momento' => 'dormir', 'color' => '#ff8fa3']);
        $this->paso('DELETE', "{$m}/canciones/{$c[0]}");
        $this->paso('DELETE', "{$m}/listas/{$u->playlists()->skip(1)->first()->id}");
        $this->paso('DELETE', "{$m}/enlaces/{$enlace}");
        $this->paso('POST', "{$m}/enfoque", ['minutos' => 25]);
        $this->paso('POST', "{$m}/enfoque", ['minutos' => 50]);
        $this->paso('PATCH', "{$m}/ajustes", ['trabajo' => 50, 'descanso' => 10, 'largo' => 20, 'cada' => 3]);

        $this->paso('PATCH', '/api/perfil', ['nombre' => ' Ana   María ', 'bio' => " hola\nmundo ", 'pronombres' => '', 'estado_emoji' => '🔥', 'estado_texto' => 'a  tope']);
        $this->paso('PATCH', '/api/perfil', ['portada' => 'aurora', 'tema' => [200, 300, 40], 'efecto' => array_key_last(\App\Support\Perfil::EFECTOS)]);
        $this->paso('PATCH', '/api/perfil', ['portada' => '#AB12F0', 'nombre' => 'Ñandú']);
        $this->paso('PATCH', '/api/perfil', ['nombre' => '']);
        $this->paso('PATCH', '/api/tono', ['tono' => 'campana', 'alarma' => false, 'gym' => false]);
        $this->paso('POST', '/api/tutoriales/dinero');

        $this->comparar();
    }

    // ---------- Ayudas ----------

    private array $partes;

    private function empezar(): void
    {
        $this->partes = $this->actingAs($this->user)->getJson('/api/copia')->assertOk()->json('partes');
        $this->paso('GET', '/');
    }

    /** Un cambio en el servidor y, después, cómo queda todo. */
    private function paso(string $metodo, string $url, array $cuerpo = []): array
    {
        $r = $metodo === 'GET' ? null : $this->actingAs($this->user)->json($metodo, $url, $cuerpo);
        if ($r && $r->status() >= 500) {
            $r->assertOk();
        }
        $hoy = Zona::ahora()->toDateString();
        $lee = fn (string $u) => $this->getJson($u)->assertOk()->json();
        $lecturas = [];
        foreach (['/api/tasks', '/api/listas', '/api/deporte', '/api/alimentacion', '/api/alimentacion?fecha=2027-03-09', '/api/dinero', '/api/dinero?mes=2027-02', '/api/musica', '/api/calendario/alarmas', "/api/calendario?desde={$hoy}&hasta={$hoy}", '/api/calendario?desde=2027-03-01&hasta=2027-04-30'] as $u) {
            $lecturas[$u] = $lee($u);
        }
        $user = $this->user->fresh();
        $lecturas['#resumen'] = json_decode(json_encode(Recordatorios::resumen($user)), true);
        $d = Inicio::deporte($user);
        $lecturas['#inicio'] = json_decode(json_encode([
            'hoy' => $hoy, 'agenda' => Inicio::agenda($user), 'hechos' => collect(Recordatorios::resumen($user)['semana'])->last()['n'],
            'comida' => array_diff_key(Inicio::comida($user), ['fecha' => 1]), 'dinero' => Inicio::dinero($user),
            'deporte' => $d + ['duracion' => \App\Support\Deportes::duracion($d['semana']['segundos']), 'distancia' => \App\Support\Deportes::distancia($d['semana']['metros'])],
            'enfoque' => Musica::enfoque($user, $hoy),
        ]), true);
        // Los formularios del gym contestan llevando a otra página: aquí cuenta como hecho
        $gym = $r?->status() === 302 && str_starts_with($url, '/app/gym/');
        $this->pasos[] = [
            'op' => ['metodo' => $metodo, 'url' => $url, 'cuerpo' => (object) $cuerpo, 'cuando' => now()->getTimestampMs()],
            'estado' => $gym ? 200 : $r?->status(), 'json' => $gym ? ['ok' => true] : ($r?->getContent() ? $r->json() : null), 'lecturas' => $lecturas,
        ];

        return $r && $r->isSuccessful() && $r->status() !== 204 ? $r->json() : [];
    }

    private function comparar(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('Hace falta Node para comparar con el navegador.');
        }
        $archivo = tempnam(sys_get_temp_dir(), 'mr');
        file_put_contents($archivo, json_encode(['zona' => 'America/Bogota', 'partes' => $this->partes, 'pasos' => $this->pasos], JSON_THROW_ON_ERROR));
        $p = new Process([$node, base_path('tests/js/comparar.mjs'), $archivo]);
        $p->run();
        @unlink($archivo);
        $this->assertTrue($p->isSuccessful(), $p->getOutput().$p->getErrorOutput());
        $this->assertStringContainsString('IGUAL', $p->getOutput());
    }
}
