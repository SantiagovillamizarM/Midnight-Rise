<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Zona horaria del dispositivo del usuario. El navegador la guarda en la cookie "tz"
 * (ver layouts/app). En la base de datos todo se guarda en UTC; solo para mostrar
 * fechas y saber "qué día es hoy" se usa la zona del usuario.
 */
class Zona
{
    public const POR_DEFECTO = 'America/Bogota';

    public static function actual(): string
    {
        $tz = request()?->cookie('tz');

        return is_string($tz) && in_array($tz, timezone_identifiers_list(), true) ? $tz : self::POR_DEFECTO;
    }

    /** Ahora, en la hora del usuario. */
    public static function ahora(): Carbon
    {
        return now()->setTimezone(self::actual());
    }

    /** Una fecha guardada (UTC) pasada a la hora del usuario y en español. */
    public static function local(?\DateTimeInterface $fecha): ?Carbon
    {
        return $fecha ? Carbon::instance($fecha)->setTimezone(self::actual())->locale('es') : null;
    }
}
