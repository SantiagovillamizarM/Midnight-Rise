<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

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
        $this->get('/', ['User-Agent' => $windows])->assertOk()->assertDontSee('rel="manifest"', false);

        foreach (['Mozilla/5.0 (Linux; Android 15) Chrome/143.0.0.0 Mobile', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/143.0.0.0'] as $otro) {
            $this->get('/', ['User-Agent' => $otro])->assertOk()->assertSee('rel="manifest"', false);
        }
    }

    public function test_la_portada_ofrece_lo_del_dispositivo_y_deja_ver_los_demas(): void
    {
        $sistemas = [
            'windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/143', 'Descargar para Windows'],
            'android' => ['Mozilla/5.0 (Linux; Android 15) Chrome/143 Mobile', 'Descargar para Android'],
            'linux' => ['Mozilla/5.0 (X11; Linux x86_64) Chrome/143', 'Descargar para Linux'],
            'ios' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari', 'Instalar en iPhone'],
            'mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/143', 'Instalar en Mac'],
        ];
        foreach ($sistemas as $k => [$ua, $boton]) {
            $html = $this->get('/', ['User-Agent' => $ua])->assertOk()->assertSee('data-sistema="'.$k.'"', false)->getContent();
            $this->assertSame(1, substr_count($html, 'baja-panel abierto'), $k);
            $this->assertStringContainsString("abierto\" id=\"para-$k\"", $html);
            $this->assertGreaterThanOrEqual(2, substr_count($html, $boton), $k); // arriba y al final
            // En iPhone y Mac no hay archivo: se agrega desde el navegador
            foreach (['ios', 'mac'] as $x) {
                $this->assertMatchesRegularExpression('/data-navegador="'.$x.'">.*Agregar desde el navegador</', $html);
            }
            foreach (['exe', 'apk', 'deb'] as $x) {
                $this->assertStringContainsString("/descargas/MidnightRise.$x?v=", $html);
                $this->assertStringContainsString(hash_file('sha256', public_path("descargas/MidnightRise.$x")), $html);
            }
        }
    }

    public function test_el_apk_y_el_sitio_se_reconocen(): void
    {
        $apk = file_get_contents(public_path('descargas/MidnightRise.apk'));
        $this->assertSame('PK', substr($apk, 0, 2));
        $sitio = json_decode(file_get_contents(public_path('.well-known/assetlinks.json')), true)[0]['target'];
        $this->assertStringContainsString("applicationId = '{$sitio['package_name']}'", file_get_contents(base_path('android/app/build.gradle')));
        $this->assertStringContainsString("android-app://{$sitio['package_name']}", file_get_contents(resource_path('views/partials/solo-instalada.blade.php')));
        // El certificado con el que se firmó va dentro del .apk: su huella es la que anuncia el sitio
        $huella = strtolower(str_replace(':', '', $sitio['sha256_cert_fingerprints'][0]));
        $hay = false;
        for ($i = 0; ($i = strpos($apk, "\x30\x82", $i)) !== false && ! $hay; $i++) {
            $hay = hash('sha256', substr($apk, $i, unpack('n', substr($apk, $i + 2, 2))[1] + 4)) === $huella;
        }
        $this->assertTrue($hay, 'El .apk está firmado con otra clave.');
        // Sin esta pantalla declarada la app se cierra al abrir en Android 8 o más nuevo
        $this->assertStringContainsString('trusted.ManageDataLauncherActivity', file_get_contents(base_path('android/app/src/main/AndroidManifest.xml')));
        // La firma nunca va en el proyecto
        $this->assertSame([], glob(base_path('android/{,*/,*/*/}*.jks'), GLOB_BRACE));
    }

    public function test_el_paquete_de_linux_esta_al_dia(): void
    {
        // Si se cambia algo en linux/ y se olvida correr construir.mjs, el .deb queda viejo
        $deb = file_get_contents(public_path('descargas/MidnightRise.deb'));
        $this->assertStringStartsWith("!<arch>\ndebian-binary", $deb);
        $tar = gzdecode(substr($deb, strpos($deb, 'data.tar.gz') + 60));
        foreach (['app/main.js', 'app/puente.js', 'app/sin-conexion.html', 'paquete/bajar-motor', 'paquete/midnight-rise'] as $f) {
            $this->assertTrue(str_contains($tar, str_replace("\r\n", "\n", file_get_contents(base_path("linux/$f")))), $f);
        }
        $this->assertFalse(str_contains($tar, "/bin/sh\r"));
    }

    /** El aviso de versión nueva: si se publica un instalador y se olvida un número, aquí se nota. */
    public function test_las_versiones_anunciadas_son_las_publicadas(): void
    {
        ['windows' => $w, 'android' => $a, 'linux' => $l] = \App\Support\Pwa::VERSIONES;
        $this->assertStringContainsString("AssemblyVersion(\"{$w}.0.0\")", file_get_contents(base_path('escritorio/MidnightRise.cs')));
        $this->assertStringContainsString(mb_convert_encoding("{$w}.0.0", 'UTF-16LE'), file_get_contents(public_path('descargas/MidnightRise.exe')));
        $this->assertStringContainsString("versionCode = {$a} ", file_get_contents(base_path('android/app/build.gradle')));
        $this->assertSame($l, json_decode(file_get_contents(base_path('linux/app/package.json')), true)['version']);

        // La 1 del .apk y la 1.1 del .exe salieron antes de este aviso y no dicen cuál son. Las que sigan tienen que decirlo
        if ((int) $a > 1) {
            $manifest = file_get_contents('zip://'.public_path('descargas/MidnightRise.apk').'#AndroidManifest.xml');
            $this->assertStringContainsString("/app?apk={$a}", str_replace("\0", '', $manifest));
        }
        if (version_compare($w, '1.1', '>')) {
            $this->assertStringContainsString(mb_convert_encoding('window.MRVersion', 'UTF-16LE'), file_get_contents(public_path('descargas/MidnightRise.exe')));
        }
        $this->actingAs(\App\Models\User::factory()->create())->get('/app')->assertOk()->assertSee("data-versiones='{\"windows\":\"{$w}\"", false);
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
