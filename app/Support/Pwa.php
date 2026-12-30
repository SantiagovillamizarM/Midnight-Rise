<?php

namespace App\Support;

class Pwa
{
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

    /**
     * En Windows se usa el programa (.exe), que tiene volumen de Spotify y sigue junto al reloj al cerrarlo.
     * Ahí la página no lleva manifest, para que Edge y Chrome no ofrezcan instalar la versión web.
     */
    public static function enWindows(): bool
    {
        return str_contains((string) request()->userAgent(), 'Windows NT');
    }
}
