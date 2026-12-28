<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Inicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InicioTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Lunes 10 a. m. en Bogotá
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'America/Bogota')->utc());
        $this->user = User::factory()->create(['timezone' => 'America/Bogota']);
        $this->actingAs($this->user);
    }

    private function tarea(string $titulo, ?string $fecha, ?string $hora = null, array $x = [])
    {
        $t = $this->user->tasks()->make(['title' => $titulo] + $x);
        $t->ponerFecha($fecha, $hora, 'America/Bogota');
        $t->save();

        return $t;
    }

    public function test_la_agenda_junta_todo_lo_de_hoy_en_orden(): void
    {
        $hoy = '2027-03-01';
        $evento = fn ($x) => $this->user->events()->create($x + ['all_day' => false, 'start_date' => $hoy, 'end_date' => $hoy, 'timezone' => 'America/Bogota', 'color' => 'lila']);
        $evento(['title' => 'Reunión', 'start_time' => '15:00', 'end_time' => '16:00']);
        $evento(['title' => 'Cumpleaños', 'all_day' => true]);
        $evento(['title' => 'De mañana', 'start_time' => '09:00', 'start_date' => '2027-03-02', 'end_date' => '2027-03-02']);
        $this->user->routines()->create(['name' => 'Pierna', 'days' => [1], 'hora' => '18:00']);
        $this->user->sportSessions()->create(['sport' => 'correr', 'date' => $hoy, 'time' => '06:30', 'duration_seconds' => 1800, 'planned' => false, 'timezone' => 'America/Bogota']);
        // 9 p. m. de Bogotá ya es martes en UTC: sigue siendo de hoy
        $this->tarea('Llamar', $hoy, '21:00');
        $this->tarea('Leer', $hoy);
        $this->tarea('Vieja', '2027-02-27');
        $this->tarea('Futura', '2027-03-05');
        foreach (range(1, 5) as $n) {
            $this->tarea("Suelta {$n}", null);
        }

        $a = $this->app->call(fn () => Inicio::agenda($this->user));
        $this->assertSame(['06:30', '15:00', '18:00', '21:00'], $a['con_hora']->pluck('hora')->all());
        $this->assertSame(['deporte', 'evento', 'gym', 'recordatorio'], $a['con_hora']->pluck('tipo')->all());
        $this->assertEqualsCanonicalizing(['Cumpleaños', 'Leer'], $a['sin_hora']->pluck('titulo')->all());
        $this->assertSame(['Vieja'], $a['atrasados']->pluck('titulo')->all());
        $this->assertSame(['Futura'], $a['proximos']->pluck('titulo')->all());
        $this->assertSame([3, 2], [$a['sin_fecha']->count(), $a['sin_fecha_mas']]);

        $this->get('/app')->assertOk()->assertSee('Hoy toca Pierna')->assertSee('<b id="in-pendientes">9</b>', false)
            ->assertDontSee('De mañana');
    }

    public function test_muestra_el_estado_de_cada_modulo(): void
    {
        $this->user->forceFill(['nut_setup_at' => now(), 'money_currency' => 'COP'])->save();
        $this->getJson('/api/dinero');
        $cuenta = $this->user->moneyAccounts()->first()->id;
        $this->user->moneyTransactions()->create(['type' => 'gasto', 'sign' => -1, 'amount' => 45000, 'date' => '2027-03-01', 'account_id' => $cuenta]);
        $this->user->recurringPayments()->create(['name' => 'Arriendo', 'type' => 'gasto', 'amount' => 900000, 'frequency' => 'mensual', 'next_date' => '2027-03-02', 'account_id' => $cuenta]);
        $this->user->waterDays()->create(['date' => '2027-03-01', 'glasses' => 4]);
        $this->user->focusSessions()->create(['date' => '2027-03-01', 'minutes' => 50]);

        $this->get('/app')->assertOk()
            ->assertSee('$ 45.000')->assertSee('Arriendo, mañana')
            ->assertSee('<b id="in-vasos">4</b>', false)->assertSee('50 min');
    }

    public function test_deshacer_uno_que_se_repite_lo_devuelve_a_hoy(): void
    {
        $t = $this->tarea('Creatina', '2027-03-01', '08:00', ['repeat' => 'diario']);
        $this->get('/app')->assertSee('data-hora-real="08:00"', false)->assertSee('data-repite', false);
        $this->patchJson("/api/tasks/{$t->id}", ['done' => true])->assertJsonPath('fecha', '2027-03-02');
        $this->patchJson("/api/tasks/{$t->id}", ['done' => false, 'deshacer' => true, 'fecha' => '2027-03-01', 'hora' => '08:00'])->assertJsonPath('fecha', '2027-03-01');
        $this->get('/app')->assertSee('Creatina')->assertSee('<b id="in-hechos">0</b>', false);
    }

    public function test_los_puntos_cercanos_del_arco_se_juntan(): void
    {
        $f = fn ($h, $t) => ['hora' => $h, 'titulo' => $t, 'color' => '#fff'];
        $p = Inicio::puntos(collect([$f('08:00', 'A'), $f('08:30', 'B'), $f('12:00', 'C')]));
        $this->assertSame([[480, 2], [720, 1]], array_map(fn ($x) => [$x['min'], $x['n']], $p));
        [$x, $y] = Inicio::enArco(720);
        $this->assertSame([50.0, 8.0], [$x, $y]);
    }

    public function test_una_cuenta_nueva_ve_por_donde_empezar(): void
    {
        $this->user->forceFill(['gym_profile_at' => null, 'gym_birthdate' => null])->save();
        $this->get('/app')->assertOk()->assertSee('Tu día está libre')->assertSee('Conoce a tu entrenador')
            ->assertSee('Calcula tu meta')->assertSee('Anota tu primer gasto')->assertSee('Registra tu primera sesión');
    }
}
