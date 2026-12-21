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
}
