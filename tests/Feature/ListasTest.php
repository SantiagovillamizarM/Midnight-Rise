<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListasTest extends TestCase
{
    use RefreshDatabase;

    public function test_crear_editar_y_listar_listas(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u);

        $l = $this->postJson('/api/listas', ['name' => '  Trabajo ', 'color' => 'verde'])->assertCreated()->json();
        $this->assertSame(['name' => 'Trabajo', 'color' => 'verde'], ['name' => $l['name'], 'color' => $l['color']]);

        $this->patchJson("/api/listas/{$l['id']}", ['name' => 'Oficina', 'color' => 'oro'])->assertOk()->assertJson(['name' => 'Oficina', 'color' => 'oro']);
        $this->getJson('/api/listas')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Oficina');

        $this->postJson('/api/listas', ['name' => ''])->assertUnprocessable();
        $this->postJson('/api/listas', ['name' => 'X', 'color' => 'neon'])->assertUnprocessable();
    }

    public function test_no_se_tocan_las_listas_ajenas(): void
    {
        $ajena = User::factory()->create()->taskLists()->create(['name' => 'Secreta']);
        $this->actingAs(User::factory()->create());

        $this->patchJson("/api/listas/{$ajena->id}", ['name' => 'Mía'])->assertNotFound();
        $this->deleteJson("/api/listas/{$ajena->id}")->assertNotFound();
        $this->getJson('/api/listas')->assertJsonCount(0);
        // Ni ponerle un recordatorio propio
        $this->postJson('/api/tasks', ['title' => 'X', 'lista' => $ajena->id])->assertUnprocessable();
    }

    public function test_hay_un_maximo_de_listas(): void
    {
        $u = User::factory()->create();
        for ($i = 0; $i < TaskList::MAXIMO; $i++) {
            $u->taskLists()->create(['name' => "L{$i}"]);
        }
        $this->actingAs($u)->postJson('/api/listas', ['name' => 'Una más'])->assertUnprocessable()->assertJsonFragment(['message' => 'Llegaste al máximo de 20 grupos.']);
    }

    public function test_recordatorio_en_una_lista_y_al_borrarla_queda_sin_lista(): void
    {
        $u = User::factory()->create();
        $l = $u->taskLists()->create(['name' => 'Compras']);
        $this->actingAs($u);

        $t = $this->postJson('/api/tasks', ['title' => 'Leche', 'lista' => $l->id])->assertCreated()->assertJson(['lista' => $l->id])->json();
        $this->patchJson("/api/tasks/{$t['id']}", ['lista' => null])->assertOk()->assertJson(['lista' => null]);
        $this->patchJson("/api/tasks/{$t['id']}", ['lista' => $l->id])->assertOk();

        $this->deleteJson("/api/listas/{$l->id}")->assertNoContent();
        $this->assertNotNull(Task::find($t['id']), 'El recordatorio no se borra');
        $this->assertNull(Task::find($t['id'])->task_list_id);
    }

    public function test_pasos_de_un_recordatorio(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u);
        $t = $this->postJson('/api/tasks', ['title' => 'Mudanza'])->json();

        $r = $this->patchJson("/api/tasks/{$t['id']}", ['pasos' => [
            ['t' => ' Cajas ', 'd' => true],
            ['t' => 'Llamar al camión'],
            ['t' => '   '], // los vacíos se quitan
        ]])->assertOk()->json();
        $this->assertSame([['t' => 'Cajas', 'd' => true], ['t' => 'Llamar al camión', 'd' => false]], $r['pasos']);

        $this->patchJson("/api/tasks/{$t['id']}", ['pasos' => []])->assertOk()->assertJson(['pasos' => []]);
        $this->assertNull(Task::find($t['id'])->steps);

        $muchos = array_fill(0, Task::MAX_PASOS + 1, ['t' => 'x']);
        $this->patchJson("/api/tasks/{$t['id']}", ['pasos' => $muchos])->assertUnprocessable();
        $this->patchJson("/api/tasks/{$t['id']}", ['pasos' => [['t' => str_repeat('a', 201)]]])->assertUnprocessable();
    }

    public function test_la_pagina_trae_las_listas(): void
    {
        $u = User::factory()->create();
        $u->taskLists()->create(['name' => 'Gimnasio', 'color' => 'rosa']);

        $this->actingAs($u)->get('/app/recordatorios')->assertOk()
            ->assertSee('id="rec-listas"', false)
            ->assertSee('Gimnasio');
    }

    public function test_activar_la_racha_de_un_grupo(): void
    {
        $u = User::factory()->create();
        $l = $u->taskLists()->create(['name' => 'Gym']);
        $this->actingAs($u);

        $this->assertFalse($l->json()['racha'], 'Empieza sin racha');
        $this->patchJson("/api/listas/{$l->id}", ['racha' => true])->assertOk()->assertJson(['racha' => true]);
        $this->assertTrue($l->fresh()->streak);
        $this->patchJson("/api/listas/{$l->id}", ['racha' => false])->assertOk()->assertJson(['racha' => false]);
        $this->patchJson("/api/listas/{$l->id}", ['racha' => 'quizas'])->assertUnprocessable();
        $this->postJson('/api/listas', ['name' => 'Lectura', 'racha' => true])->assertCreated()->assertJson(['racha' => true]);
    }

    public function test_la_racha_de_un_grupo_cuenta_solo_lo_de_ese_grupo(): void
    {
        $u = User::factory()->create();
        \Illuminate\Support\Carbon::setTestNow('2026-12-22 17:00:00'); // 12:00 en Bogotá
        $gym = $u->taskLists()->create(['name' => 'Gym', 'streak' => true]);
        $casa = $u->taskLists()->create(['name' => 'Casa']);
        $fila = fn ($lista, $cuando) => \DB::table('task_completions')->insert(['user_id' => $u->id, 'task_list_id' => $lista->id, 'completed_at' => $cuando]);

        // Gym: anteayer y ayer (racha 2). Casa: solo ayer. Hace 4 días también gym, pero con un hueco.
        $fila($gym, '2026-12-18 15:00:00');
        $fila($gym, '2026-12-20 15:00:00');
        $fila($gym, '2026-12-21 15:00:00');
        $fila($casa, '2026-12-21 15:00:00');

        $g = \App\Support\Recordatorios::resumen($u)['grupos'];
        $this->assertSame(['dias' => 2, 'hoy' => 0], $g[$gym->id]);
        $this->assertSame(['dias' => 1, 'hoy' => 0], $g[$casa->id]);

        // Completar hoy un recordatorio del grupo lo anota en ese grupo
        $t = $u->tasks()->create(['title' => 'Pierna', 'task_list_id' => $gym->id]);
        $this->actingAs($u)->patchJson("/api/tasks/{$t->id}", ['done' => true])->assertOk();
        $this->assertSame(1, \App\Support\Recordatorios::resumen($u)['grupos'][$gym->id]['hoy']);

        // Si después se mueve a otro grupo, lo ya hecho sigue contando donde estaba
        $this->actingAs($u)->patchJson("/api/tasks/{$t->id}", ['lista' => $casa->id])->assertOk();
        $this->assertSame(1, \App\Support\Recordatorios::resumen($u)['grupos'][$gym->id]['hoy']);
        \Illuminate\Support\Carbon::setTestNow();
    }
}
