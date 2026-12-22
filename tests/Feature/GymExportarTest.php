<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Descargar los datos del gym en CSV. */
class GymExportarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /** @return list<list<string>> filas del CSV (sin BOM) */
    private function filas(string $url): array
    {
        $r = $this->get($url)->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $texto = $r->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}", $texto);
        $texto = substr($texto, 3);
        $f = fopen('php://memory', 'r+');
        fwrite($f, $texto);
        rewind($f);
        $filas = [];
        while (($fila = fgetcsv($f, null, ';', '"', '')) !== false) {
            $filas[] = $fila;
        }

        return $filas;
    }

    public function test_series_en_csv(): void
    {
        $inicio = Carbon::parse('2026-12-10 18:00', 'America/Bogota')->utc();
        $w = new Workout(['name' => 'Pierna', 'started_at' => $inicio, 'finished_at' => $inicio->copy()->addMinutes(50),
            'note' => '=HYPERLINK("http://malo")', 'exercise_notes' => ['0' => 'Barra alta']]);
        $w->user()->associate($this->user);
        $w->save();
        $sent = $this->user->exercises()->create(['name' => 'Sentadilla', 'muscle' => 'pierna']);
        $prensa = $this->user->exercises()->create(['name' => 'Prensa', 'muscle' => 'pierna']);
        $w->sets()->create(['exercise_id' => $sent->id, 'position' => 0, 'weight' => 40, 'reps' => 8, 'warmup' => true, 'done' => true, 'done_at' => $inicio]);
        $w->sets()->create(['exercise_id' => $sent->id, 'position' => 0, 'weight' => 82.5, 'reps' => 8, 'rir' => 2, 'done' => true, 'done_at' => $inicio]);
        $w->sets()->create(['exercise_id' => $prensa->id, 'position' => 1, 'weight' => 150, 'reps' => 10, 'rir' => 5, 'superset' => true, 'done' => true, 'done_at' => $inicio]);
        $w->sets()->create(['exercise_id' => $prensa->id, 'position' => 1, 'weight' => 150, 'reps' => null, 'done' => false]); // sin hacer: no va

        // Otro usuario: no sale
        $otro = User::factory()->create();
        $o = new Workout(['name' => 'Ajeno', 'started_at' => $inicio, 'finished_at' => $inicio]);
        $o->user()->associate($otro);
        $o->save();

        $filas = $this->filas('/app/gym/exportar/series.csv');
        $this->assertSame('Fecha', $filas[0][0]);
        $this->assertSame('Músculo', $filas[0][6]);
        $this->assertCount(4, $filas); // títulos + 3 series hechas

        [$c, $s1, $p1] = array_slice($filas, 1);
        $this->assertSame(['2026-12-10', '18:00', 'Pierna', '', '50', 'Sentadilla', 'Pierna', '1', 'A1', 'C1', 'Calentamiento', '40', '8', '', ''], array_slice($c, 0, 15));
        $this->assertSame(['1', 'Trabajo', '82,5', '8', '2', '660', 'Barra alta'], array_slice($s1, 9, 7));
        $this->assertSame(['A2', '1', 'Trabajo', '150', '10', '5+', '1500'], array_slice($p1, 8, 7));
        // La nota que parece fórmula no se ejecuta en Excel
        $this->assertSame('\'=HYPERLINK("http://malo")', $s1[16]);
    }

    public function test_peso_en_csv_y_acceso(): void
    {
        $this->user->bodyWeights()->create(['date' => '2026-12-01', 'weight' => 72.5]);
        $this->user->bodyWeights()->create(['date' => '2026-12-08', 'weight' => 72]);
        $this->assertSame([['Fecha', 'Peso (kg)'], ['2026-12-01', '72,5'], ['2026-12-08', '72']], $this->filas('/app/gym/exportar/peso.csv'));

        auth()->logout();
        $this->get('/app/gym/exportar/series.csv')->assertRedirect();
    }

    public function test_botones_de_descarga(): void
    {
        $w = new Workout(['name' => 'Pierna', 'started_at' => now()->subHour(), 'finished_at' => now()]);
        $w->user()->associate($this->user);
        $w->save();
        $this->get('/app/gym/historial')->assertSee('/app/gym/exportar/series.csv')->assertSee('Descargar mis datos');
        $this->user->bodyWeights()->create(['date' => now()->format('Y-m-d'), 'weight' => 70]);
        $this->get('/app/gym/peso')->assertSee('/app/gym/exportar/peso.csv');
    }
}
