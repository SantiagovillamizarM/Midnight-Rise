<?php

namespace Tests\Feature;

use App\Models\Routine;
use App\Models\User;
use App\Support\GymGrupos;
use App\Support\Inicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Grupos de rutinas (uno activo) y eliminar, mover o reemplazar varias a la vez. */
class GymGruposTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = User::factory()->create());
    }

    private function rutina(string $nombre, ?int $grupo = null, ?User $de = null): Routine
    {
        $r = ($de ?? $this->user)->routines()->make(['name' => $nombre, 'days' => [1, 2, 3, 4, 5, 6, 7], 'hora' => '18:00']);
        $r->routine_group_id = $grupo;
        $r->save();

        return $r;
    }

    private function datos(string ...$nombres): array
    {
        return array_map(fn ($n) => ['nombre' => $n, 'dias' => [1], 'ejercicios' => [['nombre' => 'Sentadilla', 'musculo' => 'pierna', 'series' => 3, 'reps' => '8']]], $nombres);
    }

    private function nombres(?int $grupo = null): array
    {
        return $this->user->routines()->when($grupo, fn ($q) => $q->where('routine_group_id', $grupo))->orderBy('id')->pluck('name')->all();
    }

    public function test_la_primera_rutina_crea_el_primer_grupo_y_queda_activo(): void
    {
        $this->post('/app/gym/rutinas', $this->datos('Pierna')[0])->assertRedirect('/app/gym')->assertSessionHasNoErrors();
        $g = $this->user->routineGroups()->sole();
        $this->assertSame(['Mi gym', $g->id, $g->id], [$g->name, $this->user->fresh()->routine_group_id, Routine::first()->routine_group_id]);
    }

    public function test_crear_un_grupo_no_se_lleva_las_rutinas_que_ya_habia(): void
    {
        $this->rutina('Suelta');
        $this->post('/app/gym/grupos', ['nombre' => '  Gym   grande '])->assertSessionHasNoErrors();
        $this->assertSame(['Mi gym', 'Gym grande'], $this->user->routineGroups()->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Suelta'], $this->nombres($this->user->fresh()->routine_group_id));

        $this->post('/app/gym/grupos', ['nombre' => 'GYM GRANDE'])->assertSessionHasErrors('nombre');
        $this->post('/app/gym/grupos', ['nombre' => ''])->assertSessionHasErrors('nombre');
    }

    public function test_solo_cuentan_las_del_grupo_activo(): void
    {
        $a = GymGrupos::crear($this->user, 'Conjunto')->id;
        $b = GymGrupos::crear($this->user, 'Grande')->id;
        $this->rutina('Del conjunto', $a);
        $this->rutina('Del grande', $b);
        $this->user->update(['gym_profile_at' => now()]);

        $ver = function (string $si, string $no) {
            $u = $this->user->fresh();
            $this->actingAs($u);
            $hoy = now()->toDateString();
            $this->assertSame($si, Inicio::gym($u)['rutina']->name);
            $agenda = json_encode($this->getJson("/api/calendario?desde={$hoy}&hasta={$hoy}")->json());
            $this->assertStringContainsString($si, $agenda);
            $this->assertStringNotContainsString($no, $agenda);
            $this->get('/app/recordatorios')->assertViewHas('rutinasConHora', fn ($l) => $l->pluck('nombre')->all() === [$si]);
            $this->assertSame([$si], array_column($this->getJson('/api/copia')->json('partes.gym.rutinas'), 'nombre'));
        };
        $ver('Del conjunto', 'Del grande');
        $this->post("/app/gym/grupos/{$b}/activar")->assertRedirect('/app/gym');
        $this->assertSame($b, $this->user->fresh()->routine_group_id);
        $ver('Del grande', 'Del conjunto');
    }

    public function test_la_pantalla_muestra_cada_grupo_y_empezar_sin_internet_los_trae_todos(): void
    {
        $this->user->forceFill(['gym_profile_at' => now()])->save();
        $a = GymGrupos::crear($this->user, 'Conjunto')->id;
        $b = GymGrupos::crear($this->user, 'Grande')->id;
        $this->rutina('Uno', $a);
        $this->rutina('Dos', $b);
        $r = $this->get("/app/gym?grupo={$b}");
        $r->assertOk()->assertSee('data-panel="'.$a.'"', false)->assertSee('data-panel="'.$b.'"', false)
            ->assertViewHas('offline', fn ($o) => count($o['rutinas']) === 2)->assertViewHas('rutinas', fn ($l) => $l->pluck('name')->all() === ['Uno']);
    }

    public function test_elimina_y_mueve_varias_pero_solo_las_suyas(): void
    {
        $a = GymGrupos::crear($this->user, 'Conjunto')->id;
        $b = GymGrupos::crear($this->user, 'Grande')->id;
        [$x, $y, $z] = [$this->rutina('X', $a), $this->rutina('Y', $a), $this->rutina('Z', $a)];
        $ajena = $this->rutina('Ajena', null, $otro = User::factory()->create());
        $suGrupo = GymGrupos::crear($otro, 'Ajeno')->id;
        $w = $this->user->workouts()->create(['name' => 'X', 'routine_id' => $x->id, 'started_at' => now(), 'finished_at' => now()]);

        $this->post('/app/gym/rutinas/eliminar', ['ids' => [$x->id, $y->id, $ajena->id], 'grupo' => $a])->assertRedirect('/app/gym')->assertSessionHas('aviso', '2 rutinas eliminadas.');
        $this->assertSame(['Z'], $this->nombres());
        $this->assertModelExists($ajena);
        $this->assertNull($w->fresh()->routine_id); // el entreno se queda

        $this->post('/app/gym/rutinas/mover', ['ids' => [$z->id, $ajena->id], 'grupo' => $b])->assertRedirect("/app/gym?grupo={$b}");
        $this->assertSame(['Z'], $this->nombres($b));
        $this->assertNotSame($b, $ajena->fresh()->routine_group_id);
        $this->post('/app/gym/rutinas/mover', ['ids' => [$z->id], 'grupo' => $suGrupo])->assertNotFound();
        $this->post('/app/gym/rutinas/eliminar', [])->assertSessionHasErrors('ids');

        $this->post("/app/gym/grupos/{$suGrupo}/activar")->assertNotFound();
        $this->delete("/app/gym/grupos/{$suGrupo}")->assertNotFound();
        $this->put("/app/gym/grupos/{$suGrupo}", ['nombre' => 'Mío'])->assertNotFound();
    }

    public function test_pegar_reemplaza_solo_las_del_grupo_elegido(): void
    {
        $a = GymGrupos::crear($this->user, 'Conjunto')->id;
        $b = GymGrupos::crear($this->user, 'Grande')->id;
        $this->rutina('A1', $a);
        $this->rutina('B1', $b);

        $this->post('/app/gym/rutinas/varias', ['grupo' => (string) $b, 'reemplazar' => '1', 'rutinas' => $this->datos('B2', 'B3')])
            ->assertRedirect("/app/gym?grupo={$b}")->assertSessionHas('aviso', '2 rutinas creadas y 1 anterior eliminada.');
        $this->assertSame([['A1'], ['B2', 'B3']], [$this->nombres($a), $this->nombres($b)]);

        // Sin marcarlo, se suman; y si algo está mal no se borra nada
        $this->post('/app/gym/rutinas/varias', ['grupo' => (string) $b, 'rutinas' => $this->datos('B4')]);
        $mala = $this->datos('C');
        $mala[0]['ejercicios'][0]['reps'] = 'muchas';
        $this->post('/app/gym/rutinas/varias', ['grupo' => (string) $b, 'reemplazar' => '1', 'rutinas' => $mala])->assertSessionHasErrors();
        $this->assertSame(['B2', 'B3', 'B4'], $this->nombres($b));

        $this->post('/app/gym/rutinas/varias', ['grupo' => 'nuevo', 'grupo_nuevo' => 'Viaje', 'rutinas' => $this->datos('V1')])->assertSessionHasNoErrors();
        $this->assertSame(['V1'], $this->nombres($this->user->routineGroups()->firstWhere('name', 'Viaje')->id));
        $this->assertSame($a, $this->user->fresh()->routine_group_id); // el activo no cambia
        $this->post('/app/gym/rutinas/varias', ['grupo' => 'nuevo', 'grupo_nuevo' => '', 'rutinas' => $this->datos('V1')])->assertSessionHasErrors('grupo_nuevo');
    }

    public function test_eliminar_un_grupo_se_lleva_sus_rutinas_y_siempre_queda_uno_activo(): void
    {
        $a = GymGrupos::crear($this->user, 'Conjunto')->id;
        $b = GymGrupos::crear($this->user, 'Grande')->id;
        $this->rutina('A1', $a);
        $this->rutina('B1', $b);
        $this->delete("/app/gym/grupos/{$a}")->assertRedirect('/app/gym');
        $this->assertSame([['B1'], $b], [$this->nombres(), $this->user->fresh()->routine_group_id]);
        $this->delete("/app/gym/grupos/{$b}")->assertSessionHasErrors('grupo');
        $this->assertSame(['B1'], $this->nombres());
    }

    /** Las rutinas de antes quedan en "Mi gym"; y mientras falte la migración, el gym sigue funcionando. */
    public function test_la_migracion_conserva_todo_y_sin_ella_no_se_cae(): void
    {
        $this->post('/app/gym/rutinas', $this->datos('Pierna')[0]);
        $ruta = ['--path' => 'database/migrations/2027_01_22_000000_create_routine_groups_table.php'];
        $listo = new \ReflectionProperty(GymGrupos::class, 'listo');
        $this->artisan('migrate:rollback', $ruta);
        $listo->setValue(null, false);
        try {
            $this->actingAs($this->user = $this->user->fresh());
            $this->get('/app/gym')->assertSuccessful();
            $this->get('/app/gym/rutinas/pegar')->assertOk();
            $this->get('/app/gym/rutinas/nueva')->assertOk();
            $this->getJson('/api/copia')->assertOk();
            $this->post('/app/gym/rutinas/varias', ['reemplazar' => '1', 'rutinas' => $this->datos('A', 'B')])->assertSessionHasNoErrors();
            $this->post('/app/gym/rutinas/eliminar', ['ids' => [Routine::firstWhere('name', 'B')->id]])->assertSessionHasNoErrors();
            $this->assertSame(['A'], $this->nombres());
        } finally {
            $this->artisan('migrate', $ruta);
            $listo->setValue(null, false);
        }
        $g = $this->user->routineGroups()->sole();
        $this->assertSame(['Mi gym', $g->id], [$g->name, $this->user->fresh()->routine_group_id]);
        $this->assertSame(['A'], $this->nombres($g->id));
        $this->assertSame(1, DB::table('routine_exercise')->count()); // los ejercicios siguen ahí
    }
}
