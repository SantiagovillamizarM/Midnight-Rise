<?php

namespace App\Support;

use App\Models\User;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Zona horaria del usuario: la que eligió en Ajustes (users.timezone) o, en automático, la de su
 * dispositivo (el navegador la guarda en la cookie "tz", ver layouts/app). En la base de datos todo
 * se guarda en UTC; solo para mostrar fechas y saber "qué día es hoy" se usa la zona del usuario.
 * En el navegador, la misma cuenta la hace public/js/zona.js.
 */
class Zona
{
    public const POR_DEFECTO = 'America/Bogota';

    public static function actual(): string
    {
        $elegida = auth()->user()?->timezone;

        return self::existe($elegida) ? $elegida : self::dispositivo();
    }

    /** La del dispositivo desde el que se abre la app. */
    public static function dispositivo(): string
    {
        return self::valida(request()?->cookie('tz'));
    }

    /** La zona si existe; si no, la de por defecto. */
    public static function valida(mixed $zona): string
    {
        return self::existe($zona) ? $zona : self::POR_DEFECTO;
    }

    /** Acepta también los nombres viejos: Chrome dice "America/Buenos_Aires" o "Asia/Calcutta". */
    public static function existe(mixed $zona): bool
    {
        static $todas = null;
        $todas ??= array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));

        return is_string($zona) && isset($todas[$zona]);
    }

    /** Las que se pueden elegir: zona → código del país (el nombre en español lo pone perfil.js). */
    public static function lista(): array
    {
        $lista = [];
        foreach (DateTimeZone::listIdentifiers() as $id) {
            $pais = (new DateTimeZone($id))->getLocation()['country_code'] ?? '';
            $lista[$id] = preg_match('/^[A-Z]{2}$/', $pais) ? $pais : '';
        }

        return $lista;
    }

    /**
     * Cambia la zona de la cuenta (null = automática). Lo que ya tenía hora conserva esa hora en la
     * zona nueva: un recordatorio de las 8:00 sigue siendo a las 8:00.
     */
    public static function cambiar(User $user, ?string $elegida): void
    {
        $zona = $elegida ?? self::dispositivo();

        DB::transaction(function () use ($user, $elegida, $zona) {
            $user->forceFill(['timezone' => $elegida, 'nut_timezone' => $zona])->save();

            // La misma hora de reloj, en la zona nueva
            $mover = fn (?Carbon $f, string $de) => $f
                ? Carbon::createFromFormat('Y-m-d H:i:s', $f->copy()->setTimezone($de)->format('Y-m-d H:i:s'), $zona)->utc()
                : null;

            foreach ($user->tasks()->where('done', false)->whereNotNull('due_at')->get() as $t) {
                $de = $t->zona();
                $t->forceFill([
                    'due_at' => $mover($t->due_at, $de),
                    'repeat_from' => $mover($t->repeat_from, $de),
                    'notified_for' => $mover($t->notified_for, $de), // para no volver a avisar lo ya avisado
                    'timezone' => $zona,
                ])->saveQuietly();
            }
            foreach ($user->events()->get() as $e) {
                $e->forceFill(['notified_for' => $mover($e->notified_for, $e->zona()), 'timezone' => $zona])->saveQuietly();
            }
            // Estos guardan la fecha y la hora sueltas: basta con cambiar la zona
            $user->sportSessions()->where('planned', true)->update(['timezone' => $zona]);
            $user->routines()->whereNotNull('hora')->update(['timezone' => $zona]);
            $user->recurringPayments()->update(['timezone' => $zona]);
        });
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
