<?php

namespace Tests\Feature;

use App\Models\Song;
use App\Models\User;
use App\Support\Musica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MusicaTest extends TestCase
{
    use RefreshDatabase;

    private function mp3(int $tam = 2_500_000): string
    {
        return 'ID3'.chr(3).str_repeat("\0", 6).str_repeat('A', $tam - 10);
    }

    /** Sube un archivo por partes como lo hace la pantalla. */
    private function subir(User $u, string $datos, string $nombre = 'Artista - Canción.mp3', array $extra = []): \Illuminate\Testing\TestResponse
    {
        $ini = $this->actingAs($u)->postJson('/api/musica/subir', ['nombre' => $nombre, 'tamano' => strlen($datos)])->assertCreated();
        $id = $ini->json('id');
        $parte = $ini->json('parte');
        foreach (str_split($datos, $parte) as $n => $trozo) {
            $this->call('POST', "/api/musica/subir/{$id}/parte?n={$n}", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $trozo)->assertOk();
        }

        return $this->postJson("/api/musica/subir/{$id}/terminar", ['titulo' => 'Canción', 'artista' => 'Artista', 'duracion' => 215] + $extra);
    }

    public function test_la_pagina_abre_y_crea_las_listas_por_momento(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/app/musica')->assertOk()->assertSee('Subir canciones');
        $d = $this->getJson('/api/musica')->assertOk();
        $this->assertSame(['entrenar', 'enfocar', 'dormir'], array_column($d->json('listas'), 'momento'));
        $this->assertSame(25, $d->json('enfoque.config.trabajo'));
        $this->getJson('/api/musica')->assertOk();
        $this->assertSame(3, $u->playlists()->count(), 'no se duplican');
    }

    public function test_subir_por_partes_reproducir_y_borrar(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $this->actingAs($u)->getJson('/api/musica');
        $lista = $u->playlists()->where('moment', 'entrenar')->first();
        $portada = 'data:image/jpeg;base64,'.base64_encode("\xFF\xD8\xFF\xE0".str_repeat('x', 200));

        $r = $this->subir($u, $this->mp3(), extra: ['lista' => $lista->id, 'portada' => $portada])->assertCreated();
        $c = $r->json('cancion');
        $this->assertSame('Canción', $c['titulo']);
        $this->assertSame(215, $c['duracion']);
        $this->assertNotNull($c['portada']);
        $this->assertSame(2_500_000, $r->json('uso.bytes'));
        $song = Song::find($c['id']);
        Storage::assertExists(Song::carpeta($u->id).'/'.$song->file);
        $this->assertSame([$song->id], $lista->songs()->pluck('songs.id')->all());
        $this->assertSame([], Storage::directories("musica-tmp/{$u->id}"), 'no quedan restos de la subida');

        // Se sirve con soporte de rangos (para adelantar la canción)
        $audio = $this->get($c['audio'], ['Range' => 'bytes=0-9']);
        $audio->assertStatus(206);
        $this->assertSame('audio/mpeg', $audio->headers->get('Content-Type'));
        $this->get($c['portada'])->assertOk();

        // Nadie más la puede oír
        $otro = User::factory()->create();
        $this->actingAs($otro)->get($c['audio'])->assertNotFound();
        $this->actingAs($otro)->deleteJson("/api/musica/canciones/{$song->id}")->assertNotFound();

        // Escuchada y favorita
        $this->actingAs($u)->postJson("/api/musica/canciones/{$song->id}/escuchada")->assertOk()->assertJson(['escuchas' => 1]);
        $this->patchJson("/api/musica/canciones/{$song->id}", ['favorita' => true, 'titulo' => 'Otra'])->assertOk()->assertJson(['favorita' => true, 'titulo' => 'Otra']);

        // Borrar: se va el archivo y sale de las listas
        $this->deleteJson("/api/musica/canciones/{$song->id}")->assertOk()->assertJson(['uso' => ['bytes' => 0]]);
        Storage::assertMissing(Song::carpeta($u->id).'/'.$song->file);
        $this->assertSame(0, $lista->songs()->count());
    }

    public function test_rechaza_lo_que_no_es_audio_y_las_partes_desordenadas(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/api/musica/subir', ['nombre' => 'virus.exe', 'tamano' => 5000])->assertStatus(422);
        $this->postJson('/api/musica/subir', ['nombre' => 'enorme.mp3', 'tamano' => (Song::MAX_MB_ARCHIVO + 1) * 1024 * 1024])->assertStatus(422);

        // Dice ser MP3 pero no lo es
        $this->subir($u, str_repeat('MZ', 3000), 'falso.mp3')->assertStatus(422)->assertJsonFragment(['message' => 'Ese archivo no parece ser una canción.']);
        $this->assertSame(0, $u->songs()->count());

        // Parte fuera de orden
        $id = $this->postJson('/api/musica/subir', ['nombre' => 'a.mp3', 'tamano' => 3000])->json('id');
        $this->call('POST', "/api/musica/subir/{$id}/parte?n=1", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'xxx')->assertStatus(409);
        // Terminar sin haber subido todo
        $this->postJson("/api/musica/subir/{$id}/terminar", ['titulo' => 'a'])->assertStatus(422);
        // La subida de otro usuario no existe para mí
        $otro = User::factory()->create();
        $this->actingAs($otro)->postJson("/api/musica/subir/{$id}/terminar", ['titulo' => 'a'])->assertNotFound();
    }

    public function test_listas_orden_y_canciones_ajenas(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $this->actingAs($u)->getJson('/api/musica');
        $a = Song::find($this->subir($u, $this->mp3(5000))->json('cancion.id'));
        $b = Song::find($this->subir($u, $this->mp3(5000))->json('cancion.id'));

        $l = $this->postJson('/api/musica/listas', ['nombre' => 'Cardio', 'momento' => 'entrenar', 'color' => '#ff8fa3'])->assertCreated()->json();
        $this->assertSame('pesa', $l['icono']);
        $this->putJson("/api/musica/listas/{$l['id']}/canciones", ['canciones' => [$b->id, $a->id]])->assertOk()->assertJson(['canciones' => [$b->id, $a->id]]);
        $this->putJson("/api/musica/listas/{$l['id']}/canciones", ['canciones' => [$a->id]])->assertOk()->assertJson(['canciones' => [$a->id]]);

        $otro = User::factory()->create();
        $ajena = $otro->songs()->create(['title' => 'x', 'file' => 'x.mp3', 'mime' => 'audio/mpeg', 'size' => 1]);
        $this->putJson("/api/musica/listas/{$l['id']}/canciones", ['canciones' => [$ajena->id]])->assertStatus(422);
        $this->actingAs($otro)->patchJson("/api/musica/listas/{$l['id']}", ['nombre' => 'mía', 'momento' => 'otra', 'color' => '#ffffff'])->assertNotFound();

        // Borrar la lista no borra las canciones
        $this->actingAs($u)->deleteJson("/api/musica/listas/{$l['id']}")->assertOk();
        $this->assertSame(2, $u->songs()->count());
    }

    public function test_reconoce_enlaces_de_spotify_y_youtube(): void
    {
        $this->assertSame(['kind' => 'spotify', 'ref' => 'playlist/37i9dQZF1DX0XUsuxWHRQd'], Musica::enlace('https://open.spotify.com/playlist/37i9dQZF1DX0XUsuxWHRQd?si=abc'));
        $this->assertSame(['kind' => 'spotify', 'ref' => 'track/4uLU6hMCjMI75M1A2tKUQC'], Musica::enlace('https://open.spotify.com/intl-es/track/4uLU6hMCjMI75M1A2tKUQC'));
        $this->assertSame(['kind' => 'spotify', 'ref' => 'album/1DFixLWuPkv3KT3TnV35m3'], Musica::enlace('spotify:album:1DFixLWuPkv3KT3TnV35m3'));
        $this->assertSame(['kind' => 'youtube', 'ref' => 'v=dQw4w9WgXcQ'], Musica::enlace('https://youtu.be/dQw4w9WgXcQ?t=10'));
        $this->assertSame(['kind' => 'youtube', 'ref' => 'v=dQw4w9WgXcQ&list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG'], Musica::enlace('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG'));
        $this->assertSame(['kind' => 'youtube', 'ref' => 'list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG'], Musica::enlace('https://music.youtube.com/playlist?list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG'));
        $this->assertSame(['kind' => 'youtube', 'ref' => 'v=abcdefghijk'], Musica::enlace('https://m.youtube.com/shorts/abcdefghijk'));
        $this->assertNull(Musica::enlace('https://evil.com/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(Musica::enlace('javascript:alert(1)'));
        $this->assertNull(Musica::enlace('https://youtube.com/watch?v=<script>'));
    }

    public function test_enlaces_sueltos_sin_lista(): void
    {
        Http::fake(['*' => Http::response(['title' => 'Lofi'])]);
        $u = User::factory()->create();
        $this->actingAs($u);
        $a = $this->postJson('/api/musica/enlaces', ['url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertCreated()->assertJsonPath('lista', null)->assertJsonPath('titulo', 'Lofi')->json('id');
        $b = $this->postJson('/api/musica/enlaces', ['url' => 'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC', 'lista' => null, 'titulo' => 'Mi tema'])->assertCreated()->json('id');
        $d = $this->getJson('/api/musica')->json();
        $this->assertSame([$b, $a], array_column($d['enlaces'], 'id'));
        $this->assertSame([], array_merge(...array_column($d['listas'], 'enlaces')));
        // Una lista ajena no sirve, y nadie más los ve ni los borra
        $otro = User::factory()->create();
        $ajena = $otro->playlists()->create(['name' => 'X', 'moment' => 'otra', 'color' => '#ffffff']);
        $this->postJson('/api/musica/enlaces', ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'lista' => $ajena->id])->assertJsonValidationErrors('lista');
        $this->actingAs($otro)->deleteJson("/api/musica/enlaces/{$a}")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/musica')->json('enlaces'));
        $this->actingAs($u)->deleteJson("/api/musica/enlaces/{$a}")->assertOk();
        $this->assertCount(1, $this->getJson('/api/musica')->json('enlaces'));
    }

    public function test_guarda_enlaces_con_titulo_del_servicio(): void
    {
        Http::fake(['open.spotify.com/oembed*' => Http::response(['title' => 'Lofi para estudiar', 'thumbnail_url' => 'https://i.scdn.co/image/abc'])]);
        $u = User::factory()->create();
        $this->actingAs($u)->getJson('/api/musica');
        $lista = $u->playlists()->where('moment', 'enfocar')->first();

        $e = $this->postJson('/api/musica/enlaces', ['url' => 'https://open.spotify.com/playlist/37i9dQZF1DX0XUsuxWHRQd', 'lista' => $lista->id])->assertCreated()->json();
        $this->assertSame('Lofi para estudiar', $e['titulo']);
        $this->assertSame('https://open.spotify.com/embed/playlist/37i9dQZF1DX0XUsuxWHRQd?utm_source=generator&theme=0', $e['embed']);
        $this->assertSame('https://i.scdn.co/image/abc', $e['miniatura']);

        Http::fake(['*' => Http::response('', 500)]);
        $y = $this->postJson('/api/musica/enlaces', ['url' => 'https://www.youtube.com/playlist?list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG', 'lista' => $lista->id])->assertCreated()->json();
        $this->assertSame('YouTube', $y['titulo']);
        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/videoseries?list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG', $y['embed']);

        $this->postJson('/api/musica/enlaces', ['url' => 'https://vimeo.com/123', 'lista' => $lista->id])->assertStatus(422);
        $this->assertCount(2, $this->getJson('/api/musica')->json('listas.1.enlaces'));
        $this->deleteJson("/api/musica/enlaces/{$e['id']}")->assertOk();
    }

    public function test_enfoque_cuenta_minutos_y_racha(): void
    {
        $u = User::factory()->create();
        $hoy = now('America/Bogota');
        $u->focusSessions()->create(['date' => $hoy->copy()->subDays(1)->toDateString(), 'minutes' => 25]);
        $u->focusSessions()->create(['date' => $hoy->copy()->subDays(2)->toDateString(), 'minutes' => 50]);
        $u->focusSessions()->create(['date' => $hoy->copy()->subDays(4)->toDateString(), 'minutes' => 25]);

        $d = $this->actingAs($u)->getJson('/api/musica')->json('enfoque');
        $this->assertSame(2, $d['racha'], 'hoy aún no rompe la racha');
        $this->assertSame(0, $d['hoy']['minutos']);

        $r = $this->postJson('/api/musica/enfoque', ['minutos' => 25])->assertCreated()->json();
        $this->assertSame(3, $r['racha']);
        $this->assertSame(['minutos' => 25, 'sesiones' => 1], $r['hoy']);
        $this->assertSame(25, end($r['semana'])['minutos']);

        $this->patchJson('/api/musica/ajustes', ['trabajo' => 50, 'descanso' => 10, 'largo' => 20, 'cada' => 3])->assertOk()->assertJson(['trabajo' => 50]);
        $this->assertSame(50, $this->getJson('/api/musica')->json('enfoque.config.trabajo'));
        $this->patchJson('/api/musica/ajustes', ['trabajo' => 1, 'descanso' => 10, 'largo' => 20, 'cada' => 3])->assertStatus(422);
    }

    public function test_el_mini_reproductor_esta_en_todas_las_pantallas(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/app/gym')->assertOk()->assertSee('/js/musica-player.js', false)->assertSee('/css/musica-mini.css', false);
    }

    /** navegar.js cambia de pantalla sin recargar: necesita saber qué scripts son del layout y cuáles de la pantalla. */
    public function test_la_musica_no_se_corta_al_cambiar_de_pantalla(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/app', '/app/musica', '/app/dinero', '/app/gym'] as $ruta) {
            $html = $this->get($ruta)->assertOk()->getContent();
            [$layout, $pantalla] = explode('<template id="scripts-pantalla"></template>', $html);
            // En la cabecera puede haber de los dos; entre <body> y la marca, fuera de <main>, solo del layout
            $layout = preg_replace(['/^.*<body/s', '/<main.*<\/main>/s'], '', $layout);
            $this->assertDoesNotMatchRegularExpression('/<script (?!data-fijo)[^>]*src=/', $layout, $ruta);
            $this->assertStringNotContainsString('data-fijo', $pantalla, $ruta);
            $this->assertLessThan(strpos($html, '/js/zona.js'), strpos($html, '/js/navegar.js'), $ruta);
        }
    }
}
