<?php

namespace App\Support;

class Pwa
{
    /**
     * Versión publicada de cada instalador. A quien tenga una anterior le sale "Hay una versión nueva" (public/js/version.js).
     * Para publicar otra: se sube el número en su código (MidnightRise.cs, build.gradle o package.json), se arma con su
     * construir y se pone el mismo aquí. PwaTest revisa que coincidan.
     */
    public const VERSIONES = ['windows' => '1.1', 'android' => '1', 'linux' => '1.0.0'];

    /**
     * Nombre de la app instalada. En la PC de desarrollo lleva "(dev)"
     * para distinguirla de la versión real cuando tienes las dos instaladas.
     */
    public static function nombre(): string
    {
        $nombre = config('app.name');

        return app()->isLocal() ? "{$nombre} (dev)" : $nombre;
    }

    /**
     * Ruta de un archivo de /public con su versión (?v=fecha de modificación).
     * Cada vez que el archivo cambia, la URL cambia y los dispositivos
     * descargan la versión nueva sin tener que subir números a mano.
     */
    public static function asset(string $ruta): string
    {
        $archivo = public_path(ltrim($ruta, '/'));

        return is_file($archivo) ? $ruta.'?v='.filemtime($archivo) : $ruta;
    }

    /** Desde qué sistema se está viendo la página: windows, android, ios, mac o linux. */
    public static function sistema(): string
    {
        $ua = (string) request()->userAgent();

        return match (true) {
            str_contains($ua, 'Windows NT') => 'windows',
            str_contains($ua, 'Android') => 'android',
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'ios',
            str_contains($ua, 'Macintosh') => 'mac',
            (bool) preg_match('/Linux|X11/', $ua) => 'linux',
            default => 'windows',
        };
    }

    /**
     * En Windows se usa el programa (.exe), que tiene volumen de Spotify y sigue junto al reloj al cerrarlo.
     * Ahí la página no lleva manifest, para que Edge y Chrome no ofrezcan instalar la versión web.
     * En Android y Linux sí: es la otra forma de instalarla (teléfonos que bloquean el .apk, Fedora, Arch…).
     */
    public static function enWindows(): bool
    {
        return str_contains((string) request()->userAgent(), 'Windows NT');
    }

    /** Lo que dice el botón grande de la portada. */
    public static function boton(): string
    {
        return ['windows' => 'Descargar para Windows', 'android' => 'Descargar para Android', 'linux' => 'Descargar para Linux', 'ios' => 'Instalar en iPhone', 'mac' => 'Instalar en Mac'][self::sistema()];
    }

    public static function peso(string $archivo): string
    {
        $kb = filesize(public_path("descargas/$archivo")) / 1024;

        return $kb < 1000 ? round($kb).' KB' : str_replace('.', ',', (string) round($kb / 1024, 1)).' MB';
    }

    public static function huella(string $archivo): string
    {
        return hash_file('sha256', public_path("descargas/$archivo"));
    }
}
