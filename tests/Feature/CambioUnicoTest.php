<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Lo hecho sin internet se sube después: una sola vez y con la fecha en que se hizo. */
class CambioUnicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-10 12:00', 'America/Bogota'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_el_mismo_cambio_dos_veces_se_guarda_una(): void
    {
        $user = User::factory()->create();
        $op = ['X-MR-Op' => (string) Str::uuid()];

        $uno = $this->actingAs($user)->postJson('/api/tasks', ['title' => 'Pan'], $op)->assertCreated();
        $dos = $this->actingAs($user)->postJson('/api/tasks', ['title' => 'Pan'], $op)->assertCreated();

        $this->assertSame(1, $user->tasks()->count());
        $this->assertSame($uno->json(), $dos->json());
        $dos->assertHeader('X-MR-Repetido', '1');

        // Otro código u otra persona: es otro cambio
        $this->actingAs($user)->postJson('/api/tasks', ['title' => 'Pan'], ['X-MR-Op' => (string) Str::uuid()])->assertCreated();
        $otro = User::factory()->create();
        $this->actingAs($otro)->postJson('/api/tasks', ['title' => 'Pan'], $op)->assertCreated();
        $this->assertSame(2, $user->tasks()->count());
        $this->assertSame(1, $otro->tasks()->count());
    }

    public function test_si_falla_se_puede_volver_a_intentar_con_el_mismo_codigo(): void
    {
        $user = User::factory()->create();
        $op = ['X-MR-Op' => (string) Str::uuid()];

        $this->actingAs($user)->postJson('/api/tasks', ['title' => ''], $op)->assertUnprocessable();
        $this->assertSame(0, DB::table('cambios_subidos')->count());
        $this->actingAs($user)->postJson('/api/tasks', ['title' => 'Ahora sí'], $op)->assertCreated();
    }

    public function test_queda_con_la_fecha_en_que_se_hizo(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/dinero')->assertOk();
        $cuenta = $user->moneyAccounts()->first();
        $enviar = fn (Carbon $cuando) => $this->actingAs($user)->postJson('/api/dinero/deudas', [
            'tipo' => 'debo', 'persona' => 'Ana', 'monto' => '5000', 'cuenta' => $cuenta->id,
        ], ['X-MR-Op' => (string) Str::uuid(), 'X-MR-Cuando' => (string) $cuando->getTimestampMs()])->assertSuccessful();
        $fechas = fn () => DB::table('money_transactions')->orderBy('id')->pluck('date')->map(fn ($f) => substr($f, 0, 10))->all();

        $enviar(now()->subDays(2));
        $enviar(now()->addDays(3));   // reloj adelantado: vale la hora del servidor
        $enviar(now()->subYear());    // reloj muy atrasado: igual
        $this->assertSame(['2027-03-08', '2027-03-10', '2027-03-10'], $fechas());
        $this->assertSame('2027-03-10', now('America/Bogota')->toDateString()); // el reloj vuelve a su lugar
    }

    public function test_los_formularios_del_gym_responden_en_json(): void
    {
        $user = User::factory()->create();
        $h = fn () => ['X-MR-Op' => (string) Str::uuid(), 'Accept' => 'application/json'];

        $this->actingAs($user)->post('/app/gym/peso', ['peso' => '70.5', 'fecha' => '2027-03-10'], $h())
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, $user->bodyWeights()->count());
        $this->actingAs($user)->post('/app/gym/peso', ['peso' => 'x'], $h())->assertUnprocessable();
        // Sin el código, como siempre
        $this->actingAs($user)->post('/app/gym/peso', ['peso' => '71', 'fecha' => '2027-03-09'])->assertRedirect();
    }

    public function test_guarda_aunque_falte_correr_las_migraciones(): void
    {
        \Illuminate\Support\Facades\Schema::drop('cambios_subidos');
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/tasks', ['title' => 'Pan'], ['X-MR-Op' => (string) Str::uuid()])->assertSuccessful();
        $this->assertSame(1, $user->tasks()->count());
    }

    public function test_olvida_lo_viejo(): void
    {
        $user = User::factory()->create();
        foreach ([31, 29] as $dias) {
            DB::table('cambios_subidos')->insert(['user_id' => $user->id, 'uuid' => (string) Str::uuid(), 'estado' => 200, 'created_at' => now()->subDays($dias)]);
        }
        $this->artisan('cambios:limpiar')->assertSuccessful();
        $this->assertSame(1, DB::table('cambios_subidos')->count());
    }
}
