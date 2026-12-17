<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_sesion_la_api_responde_401(): void
    {
        $this->getJson('/api/tasks')->assertUnauthorized();
        $this->postJson('/api/tasks', ['title' => 'Hola'])->assertUnauthorized();
    }

    public function test_cada_usuario_ve_solo_sus_tareas(): void
    {
        $ana = User::factory()->create();
        $beto = User::factory()->create();
        $ana->tasks()->create(['title' => 'Tarea de Ana']);
        $beto->tasks()->create(['title' => 'Tarea de Beto']);

        $this->actingAs($ana)->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.title', 'Tarea de Ana');
    }

    public function test_crear_tarea_queda_a_nombre_del_usuario(): void
    {
        $ana = User::factory()->create();

        $this->actingAs($ana)->postJson('/api/tasks', ['title' => 'Entrenar'])
            ->assertCreated()
            ->assertJsonPath('title', 'Entrenar');

        $this->assertDatabaseHas('tasks', ['title' => 'Entrenar', 'user_id' => $ana->id]);
    }

    public function test_no_se_pueden_tocar_tareas_ajenas(): void
    {
        $ana = User::factory()->create();
        $tareaDeBeto = User::factory()->create()->tasks()->create(['title' => 'Privada']);

        $this->actingAs($ana)->patchJson("/api/tasks/{$tareaDeBeto->id}", ['done' => true])->assertNotFound();
        $this->actingAs($ana)->deleteJson("/api/tasks/{$tareaDeBeto->id}")->assertNotFound();

        $this->assertDatabaseHas('tasks', ['id' => $tareaDeBeto->id, 'done' => false]);
    }

    public function test_completar_y_borrar_tarea_propia(): void
    {
        $ana = User::factory()->create();
        $tarea = $ana->tasks()->create(['title' => 'Leer']);

        $this->actingAs($ana)->patchJson("/api/tasks/{$tarea->id}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('done', true);

        $this->actingAs($ana)->deleteJson("/api/tasks/{$tarea->id}")->assertNoContent();
        $this->assertDatabaseMissing('tasks', ['id' => $tarea->id]);
    }
}
