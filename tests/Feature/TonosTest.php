<?php

namespace Tests\Feature;

use App\Console\Commands\AvisarRecordatorios;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TonosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_por_defecto_suena_con_campana(): void
    {
        $u = User::factory()->create();
        $j = $u->fresh()->tonoJson();

        $this->assertSame('campana', $j['tono']);
        $this->assertTrue($j['alarma']);
        $this->assertNull($j['propio']);
        $this->actingAs($u)->get('/app/recordatorios')->assertOk()->assertSee('id="datos-tono"', false)->assertSee('alarma.js');
    }

    public function test_elegir_tono_y_solo_notificacion(): void
    {
        $u = User::factory()->create();

        $this->actingAs($u)->patchJson('/api/tono', ['tono' => 'digital', 'alarma' => false])
            ->assertOk()->assertJson(['tono' => 'digital', 'alarma' => false]);
        $this->assertSame('digital', $u->fresh()->rec_tono);

        $this->actingAs($u)->patchJson('/api/tono', ['tono' => 'inventado'])->assertStatus(422);
        // "propio" solo vale si subió uno
        $this->actingAs($u)->patchJson('/api/tono', ['tono' => 'propio'])->assertStatus(422);
    }

    public function test_subir_escuchar_y_quitar_un_tono_propio(): void
    {
        $u = User::factory()->create();
        $archivo = UploadedFile::fake()->create('Mi canción.mp3', 300, 'audio/mpeg');

        $j = $this->actingAs($u)->post('/api/tono/archivo', ['archivo' => $archivo], ['Accept' => 'application/json'])
            ->assertCreated()->assertJson(['tono' => 'propio', 'propio' => ['nombre' => 'Mi canción']])->json();
        $ruta = $u->fresh()->rec_tono_archivo;
        Storage::disk('local')->assertExists($ruta);
        $this->assertStringStartsWith('/api/tono/archivo?v=', $j['propio']['url']);

        $this->actingAs($u)->get('/api/tono/archivo')->assertOk();
        // Otra persona no lo puede descargar (recibe el suyo, que no existe)
        $this->actingAs(User::factory()->create())->get('/api/tono/archivo')->assertNotFound();
        // El archivo no queda en la información pública del usuario
        $this->assertArrayNotHasKey('rec_tono_archivo', $u->fresh()->toArray());

        // Subir otro reemplaza (y borra) el anterior
        $this->actingAs($u)->post('/api/tono/archivo', ['archivo' => UploadedFile::fake()->create('otro.ogg', 100, 'audio/ogg')], ['Accept' => 'application/json'])->assertCreated();
        Storage::disk('local')->assertMissing($ruta);

        $this->actingAs($u)->deleteJson('/api/tono/archivo')->assertOk()->assertJson(['tono' => 'campana', 'propio' => null]);
        $this->assertSame([], Storage::disk('local')->allFiles('tonos'));
    }

    public function test_rechaza_archivos_que_no_son_audio_o_muy_grandes(): void
    {
        $u = User::factory()->create();

        $this->actingAs($u)->post('/api/tono/archivo', ['archivo' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->actingAs($u)->post('/api/tono/archivo', ['archivo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->actingAs($u)->post('/api/tono/archivo', ['archivo' => UploadedFile::fake()->create('largo.mp3', 3000, 'audio/mpeg')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['archivo' => 'pesa mucho']);
        $this->assertNull($u->fresh()->rec_tono_archivo);
    }

    public function test_cada_recordatorio_elige_tono_o_solo_notificacion(): void
    {
        $u = User::factory()->create();

        $id = $this->actingAs($u)->postJson('/api/tasks', ['title' => 'Sin elegir'])->assertCreated()->assertJson(['alarma' => null])->json('id');
        $this->assertTrue(Task::find($id)->suena());

        $this->actingAs($u)->patchJson("/api/tasks/$id", ['alarma' => false])->assertOk()->assertJson(['alarma' => false]);
        $this->assertFalse(Task::find($id)->suena());

        // Sin elegir, sigue la preferencia
        $otro = $this->actingAs($u)->postJson('/api/tasks', ['title' => 'Otro'])->json('id');
        $u->update(['rec_alarma' => false]);
        $this->assertFalse(Task::find($otro)->suena());

        $this->actingAs($u)->patchJson("/api/tasks/$id", ['alarma' => 'quizas'])->assertStatus(422);
    }

    public function test_el_aviso_dice_si_suena(): void
    {
        $u = User::factory()->create();
        $con = $u->tasks()->create(['title' => 'Con tono', 'due_at' => now()]);
        $sin = $u->tasks()->create(['title' => 'Sin tono', 'due_at' => now(), 'alarm' => false]);

        $this->assertTrue(AvisarRecordatorios::aviso($con->fresh())['alarma']);
        $this->assertFalse(AvisarRecordatorios::aviso($sin->fresh())['alarma']);
    }
}
