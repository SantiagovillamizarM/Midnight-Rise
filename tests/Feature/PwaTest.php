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

    public function test_en_pc_se_instala_desde_edge_y_no_con_un_exe(): void
    {
        $this->get('/')->assertOk()->assertSee('PC · Microsoft Edge')->assertSee('microsoft-edge:', false)->assertDontSee('.exe', false);
    }

    public function test_la_app_acepta_el_programa_de_windows(): void
    {
        $this->get('/')->assertOk()->assertSee('window.MREscritorio', false);
        $this->get('/app/entrar')->assertOk()->assertSee('window.MREscritorio', false);
        $this->assertSame('MZ', file_get_contents(public_path('descargas/MidnightRise.exe'), length: 2));
    }
}
