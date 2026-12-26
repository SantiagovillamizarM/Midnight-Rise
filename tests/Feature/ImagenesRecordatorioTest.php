<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImagenesRecordatorioTest extends TestCase
{
    use RefreshDatabase;

    public function test_subir_ver_y_quitar_una_imagen(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $t = $u->tasks()->create(['title' => 'Comprar esto']);
        $this->actingAs($u);

        $r = $this->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image('foto.jpg', 800, 600)], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $this->assertCount(1, $r['imagenes']);
        $nombre = $r['imagenes'][0]['nombre'];
        Storage::disk('local')->assertExists("recordatorios/{$u->id}/{$nombre}");

        $this->get($r['imagenes'][0]['url'])->assertOk();

        $this->deleteJson("/api/tasks/{$t->id}/imagenes/{$nombre}")->assertOk()->assertJson(['imagenes' => []]);
        Storage::disk('local')->assertMissing("recordatorios/{$u->id}/{$nombre}");
    }

    public function test_no_acepta_otros_archivos_ni_mas_del_maximo(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $t = $u->tasks()->create(['title' => 'X']);
        $this->actingAs($u);

        $this->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image('enorme.jpg')->size(Task::MAX_KB_IMAGEN + 1)], ['Accept' => 'application/json'])->assertUnprocessable();

        for ($i = 0; $i < Task::MAX_IMAGENES; $i++) {
            $this->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image("f{$i}.png")], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image('otra.png')], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_nadie_ve_ni_toca_las_imagenes_ajenas(): void
    {
        Storage::fake('local');
        $dueno = User::factory()->create();
        $t = $dueno->tasks()->create(['title' => 'Privado']);
        $r = $this->actingAs($dueno)->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->json();
        $nombre = $r['imagenes'][0]['nombre'];

        $this->actingAs(User::factory()->create());
        $this->get("/app/recordatorios/imagen/{$t->id}/{$nombre}")->assertNotFound();
        $this->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertNotFound();
        $this->deleteJson("/api/tasks/{$t->id}/imagenes/{$nombre}")->assertNotFound();
    }

    public function test_al_borrar_el_recordatorio_se_borran_sus_imagenes(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $t = $u->tasks()->create(['title' => 'Viejo', 'done' => true, 'done_at' => now()->subDays(40)]);
        $r = $this->actingAs($u)->post("/api/tasks/{$t->id}/imagenes", ['imagen' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->json();
        $nombre = $r['imagenes'][0]['nombre'];

        $this->artisan('recordatorios:limpiar')->assertSuccessful();
        $this->assertModelMissing($t);
        Storage::disk('local')->assertMissing("recordatorios/{$u->id}/{$nombre}");
    }
}
