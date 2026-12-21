<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Support\GymAlertas;
use App\Support\GymEjercicios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Biblioteca de ejercicios para elegir (resources/data/gym-ejercicios.json). */
class GymEjerciciosTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_biblioteca_esta_bien_armada(): void
    {
        $lista = GymEjercicios::lista();
        $ejercicios = $lista['ejercicios'];

        $this->assertGreaterThanOrEqual(200, count($ejercicios));

        $nombres = array_map(fn ($e) => Str::lower(Str::ascii($e['nombre'])), $ejercicios);
        $this->assertSame([], array_values(array_diff_assoc($nombres, array_unique($nombres))), 'Hay ejercicios repetidos');

        foreach ($ejercicios as $e) {
            $this->assertArrayHasKey($e['musculo'], Exercise::MUSCULOS, "Músculo desconocido en {$e['nombre']}");
            $this->assertArrayHasKey($e['equipo'], $lista['equipos'], "Equipo desconocido en {$e['nombre']}");
            $this->assertLessThanOrEqual(80, mb_strlen($e['nombre']));
        }
    }

    public function test_todos_los_ejercicios_explican_como_hacerlos(): void
    {
        foreach (GymEjercicios::lista()['ejercicios'] as $e) {
            $this->assertGreaterThanOrEqual(2, count($e['pasos'] ?? []), "Faltan pasos en {$e['nombre']}");
            $this->assertLessThanOrEqual(5, count($e['pasos']), "Demasiados pasos en {$e['nombre']}");
            foreach ($e['pasos'] as $paso) {
                $this->assertMatchesRegularExpression('/^\p{Lu}.{5,200}[.!?]$/u', $paso, "Paso raro en {$e['nombre']}");
            }
            $this->assertNotEmpty($e['ojo'] ?? null, "Falta el ojo en {$e['nombre']}");
        }

        $this->assertNull(GymEjercicios::tecnica('Mi ejercicio inventado'));
        $this->assertStringContainsString('omóplatos', implode(' ', GymEjercicios::tecnica('  press BANCA ')['pasos']));
    }

    public function test_la_pagina_del_ejercicio_muestra_como_se_hace(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $hip = $user->exercises()->create(['name' => 'Hip thrust', 'muscle' => 'gluteo']);
        $raro = $user->exercises()->create(['name' => 'Mi ejercicio raro', 'muscle' => 'otro']);

        $this->get("/app/gym/ejercicios/{$hip->id}")->assertOk()
            ->assertSee('Cómo se hace')
            ->assertSee('Espalda alta apoyada en el borde de un banco')
            ->assertSee('Ojo:');
        $this->get("/app/gym/ejercicios/{$raro->id}")->assertOk()->assertDontSee('Cómo se hace');
    }

    public function test_las_alertas_saben_clasificar_todos_los_ejercicios_de_fuerza(): void
    {
        // Para detectar malos hábitos (aislado antes de compuesto, sin compuestos…) cada
        // ejercicio de fuerza tiene que ser reconocido como compuesto o aislado.
        $sinClasificar = collect(GymEjercicios::lista()['ejercicios'])
            ->reject(fn ($e) => in_array($e['musculo'], ['core', 'cardio', 'otro'], true))
            ->filter(fn ($e) => GymAlertas::tipo($e['nombre']) === null)
            ->pluck('nombre')
            ->all();

        $this->assertSame([], $sinClasificar);

        // Algunos casos que importan
        $this->assertSame('aislado', GymAlertas::tipo('Press francés'));
        $this->assertSame('aislado', GymAlertas::tipo('Curl femoral acostado'));
        $this->assertSame('compuesto', GymAlertas::tipo('Sentadilla búlgara'));
        $this->assertTrue(GymAlertas::unilateral('Remo con mancuerna a una mano'));
        $this->assertFalse(GymAlertas::unilateral('Remo en banco inclinado con mancuernas'));
    }

    public function test_el_catalogo_junta_los_propios_y_la_biblioteca_sin_repetir(): void
    {
        $user = User::factory()->create();
        $user->exercises()->create(['name' => 'sentadilla', 'muscle' => 'gluteo']); // ya lo tenía, en minúscula y otro músculo
        $user->exercises()->create(['name' => 'Mi ejercicio raro', 'muscle' => 'otro']);

        $catalogo = collect(GymEjercicios::catalogo($user));

        $sentadillas = $catalogo->filter(fn ($e) => Str::lower($e['n']) === 'sentadilla');
        $this->assertCount(1, $sentadillas);
        $this->assertSame(['n' => 'sentadilla', 'm' => 'gluteo', 'e' => 'barra', 't' => true], array_intersect_key($sentadillas->first(), array_flip(['n', 'm', 'e', 't'])));
        $this->assertNotEmpty($sentadillas->first()['p']); // los propios también traen cómo se hace
        $this->assertArrayNotHasKey('p', $catalogo->firstWhere('n', 'Mi ejercicio raro'));
        $this->assertTrue($catalogo->firstWhere('n', 'Mi ejercicio raro')['t']);
        $this->assertFalse($catalogo->firstWhere('n', 'Press banca')['t']);
        $this->assertSame(count(GymEjercicios::lista()['ejercicios']) + 1, $catalogo->count());
    }

    public function test_el_selector_esta_en_la_rutina_y_en_el_entreno_en_vivo(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/app/gym/rutinas/nueva', '/app/gym/en-vivo'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="selector"', false)
                ->assertSee('id="datos-biblioteca"', false)
                ->assertSee('Hip thrust')
                ->assertSee('gym-selector.js');
        }
    }

    public function test_elegir_uno_de_la_biblioteca_lo_crea_en_la_cuenta_con_su_musculo(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/app/gym/rutinas', [
            'nombre' => 'Glúteo',
            'ejercicios' => [['nombre' => 'Hip thrust', 'musculo' => 'gluteo', 'series' => 4, 'reps' => '8-10']],
        ])->assertRedirect();

        $this->assertSame('gluteo', $user->exercises()->where('name', 'Hip thrust')->value('muscle'));
    }
}
