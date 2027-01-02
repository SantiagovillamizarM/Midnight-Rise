<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\GymEjercicios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Pegar una rutina escrita como texto: lo que entiende el navegador y lo que guarda el servidor. */
class GymPegarTest extends TestCase
{
    use RefreshDatabase;

    /** Lee los textos con public/js/gym-leer.js y los deja cortos: "Pecho [1]" => ["Press banca 4x8-12", "+ Flexiones 3x15", "Prensa de piernas 3x12 ?"] */
    private function leer(string ...$textos): array
    {
        $node = (new ExecutableFinder)->find('node') ?? $this->markTestSkipped('Falta Node.');
        $biblioteca = array_map(fn ($e) => ['n' => $e['nombre'], 'm' => $e['musculo']], GymEjercicios::lista()['ejercicios']);
        $archivo = tempnam(sys_get_temp_dir(), 'mr');
        file_put_contents($archivo, json_encode(compact('biblioteca', 'textos'), JSON_THROW_ON_ERROR));
        $p = new Process([$node, base_path('tests/js/rutinas.mjs'), $archivo]);
        $p->run();
        @unlink($archivo);
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());

        return array_map(fn ($r) => [
            'rutinas' => collect($r['rutinas'])->mapWithKeys(fn ($x) => [
                $x['nombre'].' ['.implode(',', $x['dias']).']' => array_map(fn ($e) => ($e['superserie'] ? '+ ' : '')."{$e['nombre']} {$e['series']}x{$e['reps']}".($e['duda'] ? ' ?' : ''), $x['ejercicios']),
            ])->all(),
            'sobran' => $r['sobran'],
        ], json_decode($p->getOutput(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_entiende_rutinas_escritas_de_muchas_formas(): void
    {
        [$simple, $chat, $tabla, $notas, $whatsapp, $basura] = $this->leer(
            "Lunes - Pecho\nPress banca 4x8-12\nAperturas 3x12\n\nMiércoles - Espalda\nDominadas 4x8\nRemo con barra 4x10",
            "### **Día 1: Empuje (pecho y tríceps)** 💪\n1. **Press de banca** – 4 series de 8-10 repeticiones (descanso 2 min)\n2. Elevaciones laterales: 3 series x 15 reps\n3. Fondos: 3 series al fallo\n\n### Día 2: Piernas\n- Sentadilla: 4x6-8 @ 80kg RIR 2\n- Plancha: 3 x 30-60 segundos\n> Descansa 90 segundos entre series\n\n### Día 3: Descanso",
            "| Ejercicio | Series | Repeticiones |\n|---|---|---|\n| Press militar | 4 | 8-12 |\n| Mi invento | 3 | 10 |",
            "lunes y jueves\npecho y triceps\npress banca 4*10\npress frances 3*12,10,8\nA1. Curl martillo 3x10\nA2. Triceps con cuerda 3x12\n\nmartes/viernes: pierna\nsentadila 4x10\nprensa 12x3\ncurl femoral\n4x12\nhip thrust",
            '[12/3/24, 10:00 a. m.] Juan: Lunes: press banca 4x10, aperturas 3x12 + flexiones al fallo 3x15',
            "hola, ¿cómo vas?\nmañana te la paso",
        );

        $this->assertSame(['Pecho [1]' => ['Press banca 4x8-12', 'Aperturas con mancuernas 3x12'], 'Espalda [3]' => ['Dominadas 4x8', 'Remo con barra 4x10']], $simple['rutinas']);
        $this->assertSame([
            'Empuje []' => ['Press banca 4x8-10', 'Elevaciones laterales 3x15', 'Fondos en paralelas 3x8-12 ?'],
            'Piernas []' => ['Sentadilla 4x6-8', 'Plancha 3x30-60'],
        ], $chat['rutinas']);
        $this->assertSame(['Descansa 90 segundos entre series'], $chat['sobran']);
        $this->assertSame(['Mi rutina []' => ['Press militar 4x8-12', 'Mi invento 3x10']], $tabla['rutinas']);
        $this->assertSame([
            'Pecho y triceps [1,4]' => ['Press banca 4x10', 'Press francés 3x8-12', 'Curl martillo 3x10', '+ Extensión de tríceps con cuerda 3x12'],
            'Pierna [2,5]' => ['Sentadilla 4x10', 'Prensa de piernas 3x12 ?', 'Curl femoral acostado 4x12', 'Hip thrust 3x8-12 ?'],
        ], $notas['rutinas']);
        $this->assertSame(['Lunes [1]' => ['Press banca 4x10', 'Aperturas con mancuernas 3x12', '+ Flexiones 3x15']], $whatsapp['rutinas']);
        $this->assertSame([], $basura['rutinas']);
    }

    public function test_lee_un_plan_completo_con_tablas_notas_y_resumenes(): void
    {
        [$r] = $this->leer(<<<'TXT'
            # Plan de ejemplo

            ## Información general
            - Objetivo: ganar fuerza.
            - Duración: 60-90 minutos.
            - Intensidad: RIR 2-3.

            ## Distribución semanal
            - Lunes: Torso.
            - Martes: recuperación y cardio.
            - Miércoles: Pierna.

            ## Lunes — Torso

            | Ejercicio | Series | Repeticiones | Descanso |
            |---|---:|---:|---:|
            | Press banca con barra | 3 | 6-10 | 3 min |
            | Dominadas asistidas | 3 | 4-8 | 2-3 min |
            | Remo con mancuernas y pecho apoyado | 3 | 10-15 | 90 seg |

            Total: 9 series efectivas.

            ## Martes — Recuperación
            - Cardio suave: 20-25 minutos.
            - Caminadora o bicicleta estática.

            ## Miércoles — Pierna

            Énfasis en femorales.

            | Ejercicio | Series | Repeticiones | Descanso |
            |---|---:|---:|---:|
            | Peso muerto rumano con barra | 3 | 6-10 | 3-4 min |
            | Prensa inclinada | 3 | 10-15 | 3 min |
            | Curl femoral deslizante | 2 | 8-15 | 2 min |

            Total: 8 series efectivas.

            ## Volumen semanal
            | Grupo muscular | Series directas |
            |---|---:|
            | Pecho | 9 |
            | Abdomen | 6 |

            Total semanal: 17 series efectivas.

            ## Intensidad
            | Semana | RIR | Objetivo |
            |---|---|---|
            | 2 | 2-3 | Adaptación |

            ## Reglas
            1. Mantener el peso hasta llegar al máximo del rango en todas las series.
            - Utilizar soportes de seguridad en el press banca.
            - Nivel de energía del 1 al 10.
            TXT);
        $this->assertSame([
            'Torso [1]' => ['Press banca 3x6-10', 'Dominadas asistidas en máquina 3x4-8', 'Remo en banco inclinado con mancuernas 3x10-15'],
            'Pierna [3]' => ['Peso muerto rumano 3x6-10', 'Prensa de piernas 3x10-15', 'Curl femoral deslizante 2x8-15'],
        ], $r['rutinas']);
    }

    public function test_reconoce_cada_ejercicio_de_la_biblioteca_sin_cambiarlo_por_otro(): void
    {
        $nombres = array_column(GymEjercicios::lista()['ejercicios'], 'nombre');
        foreach (array_chunk($nombres, 25) as $grupo) {
            $textos[] = "Lunes\n".implode("\n", array_map(fn ($n) => mb_strtolower($n).' 3x10', $grupo));
        }
        $leidos = collect($this->leer(...$textos))->flatMap(fn ($r) => array_merge(...array_values($r['rutinas'])))->all();
        $this->assertSame(array_map(fn ($n) => "$n 3x10", $nombres), $leidos);
    }

    private function rutina(string $nombre, array $extra = []): array
    {
        return $extra + ['nombre' => $nombre, 'dias' => ['1', '4'], 'ejercicios' => [
            1000 => ['nombre' => 'Press banca', 'musculo' => 'pecho', 'series' => '4', 'reps' => '8-12', 'superserie' => '0'],
            1003 => ['nombre' => 'Flexiones', 'musculo' => 'pecho', 'series' => '3', 'reps' => '15', 'superserie' => '1'],
        ]];
    }

    public function test_crea_todas_las_rutinas_o_ninguna(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/app/gym/rutinas/pegar')->assertOk()->assertSee('Pega tu rutina')->assertSee('/js/gym-leer.js', false);

        // Una mala: no se crea ninguna
        $this->post('/app/gym/rutinas/varias', ['rutinas' => [0 => $this->rutina('Pecho'), 2 => $this->rutina('')]])
            ->assertSessionHasErrors(['rutinas.2.nombre' => 'Ponle un nombre a la rutina.']);
        $this->post('/app/gym/rutinas/varias', [])->assertSessionHasErrors('rutinas');
        $this->assertSame(0, $u->routines()->count());

        $this->post('/app/gym/rutinas/varias', ['rutinas' => [0 => $this->rutina('Pecho'), 2 => $this->rutina('Otra')]])
            ->assertRedirect('/app/gym')->assertSessionHas('aviso', '2 rutinas creadas.');
        $this->assertSame(['Pecho', 'Otra'], $u->routines()->orderBy('id')->pluck('name')->all());
        $r = $u->routines()->first();
        $this->assertSame([1, 4], $r->days);
        $this->assertSame([['Press banca', 4, '8-12', 0], ['Flexiones', 3, '15', 1]], $r->exercises->map(fn ($e) => [$e->name, (int) $e->pivot->sets, $e->pivot->reps, (int) $e->pivot->superset])->all());
        $this->assertSame(2, $u->exercises()->count()); // los repetidos no se duplican
    }

    public function test_necesita_haber_entrado(): void
    {
        $this->get('/app/gym/rutinas/pegar')->assertRedirect();
        $this->post('/app/gym/rutinas/varias', ['rutinas' => [$this->rutina('X')]])->assertRedirect();
    }
}
