<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaTest extends TestCase
{
    public function test_en_desarrollo_la_app_se_llama_dev(): void
    {
        $this->app['env'] = 'local';

        $this->get('/manifest.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('name', config('app.name').' (dev)')
            ->assertJsonPath('start_url', '/app');
    }

    public function test_en_produccion_la_app_lleva_su_nombre_real(): void
    {
        $this->app['env'] = 'production';

        $this->get('/manifest.json')
            ->assertOk()
            ->assertJsonPath('name', config('app.name'))
            ->assertJsonPath('short_name', config('app.name'));
    }

    public function test_css_y_js_llevan_la_fecha_del_archivo_como_version(): void
    {
        $css = '/css/landing.css?v='.filemtime(public_path('css/landing.css'));
        $js = '/js/landing.js?v='.filemtime(public_path('js/landing.js'));

        $this->get('/')
            ->assertOk()
            ->assertSee($css, false)
            ->assertSee($js, false);
    }

    public function test_en_windows_se_descarga_el_programa(): void
    {
        $this->get('/')->assertOk()->assertSee('/descargas/MidnightRise.exe?v=', false)->assertDontSee('microsoft-edge:', false);
        $this->assertSame('MZ', file_get_contents(public_path('descargas/MidnightRise.exe'), length: 2));
    }

    public function test_en_windows_el_navegador_no_ofrece_instalar_la_version_web(): void
    {
        $windows = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/143.0.0.0 Safari/537.36 Edg/143.0.0.0';
        $this->get('/', ['User-Agent' => $windows])->assertOk()->assertDontSee('rel="manifest"', false)->assertSee('Descargar para Windows')->assertDontSee('Instalar ahora');

        foreach (['Mozilla/5.0 (Linux; Android 15) Chrome/143.0.0.0 Mobile', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/143.0.0.0'] as $otro) {
            $this->get('/', ['User-Agent' => $otro])->assertOk()->assertSee('rel="manifest"', false)->assertSee('Instalar ahora');
        }
    }

    public function test_la_app_acepta_el_programa_de_windows(): void
    {
        $this->get('/')->assertOk()->assertSee('window.MREscritorio', false);
        $this->get('/app/entrar')->assertOk()->assertSee('window.MREscritorio', false);
        $this->assertSame('MZ', file_get_contents(public_path('descargas/MidnightRise.exe'), length: 2));
    }

    public function test_el_programa_publicado_trae_el_volumen_de_spotify(): void
    {
        // Si se cambia MidnightRise.cs y se olvida correr construir.ps1, el .exe queda viejo
        $exe = file_get_contents(public_path('descargas/MidnightRise.exe'));
        $this->assertStringContainsString(mb_convert_encoding('window.MRVolumen', 'UTF-16LE'), $exe);
        $this->assertStringContainsString('window.MRVolumen', file_get_contents(public_path('js/musica-player.js')));
    }
}
