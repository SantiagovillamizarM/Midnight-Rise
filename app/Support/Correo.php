<?php

namespace App\Support;

use App\Mail\CodigoCorreo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Códigos por correo. Son códigos y no enlaces porque la app se usa instalada: un enlace se abriría en el navegador.
 */
class Correo
{
    public const RECUPERAR = 'recuperar';

    public const CONFIRMAR = 'confirmar';

    public const MINUTOS = 15;

    /** Fallos permitidos por código. */
    private const MAX_INTENTOS = 5;

    /** Correos por hora a una misma dirección. */
    private const MAX_ENVIOS = 5;

    /** ¿El servidor puede enviar correos? Sin SMTP en el .env no se ofrece nada que dependa de ellos. */
    public static function listo(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null, ''], true);
    }

    /** ¿Hay que esperar para pedir otro? Cuenta el intento aunque no exista la cuenta, para no revelarlo. */
    public static function demasiados(string $tipo, string $correo): bool
    {
        $llave = "codigo:$tipo:".sha1($correo);
        if (RateLimiter::tooManyAttempts($llave, self::MAX_ENVIOS)) {
            return true;
        }
        RateLimiter::hit($llave, 3600);

        return false;
    }

    /** Crea un código nuevo (el anterior deja de servir) y lo envía. False si el correo no salió. */
    public static function enviar(User $user, string $tipo): bool
    {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::table('codigos_correo')->updateOrInsert(
            ['user_id' => $user->id, 'tipo' => $tipo],
            ['correo' => $user->email, 'codigo' => Hash::make($codigo), 'intentos' => 0, 'vence_at' => now()->addMinutes(self::MINUTOS)],
        );

        try {
            Mail::to($user->email)->send(new CodigoCorreo($codigo, $tipo, $user->name));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Lo envía después de responder: la pantalla no espera, ni se nota por la demora si la cuenta existe. */
    public static function enviarLuego(User $user, string $tipo): void
    {
        defer(fn () => self::enviar($user, $tipo));
    }

    /** ¿Ya tiene un código que todavía sirve? */
    public static function pendiente(User $user, string $tipo): bool
    {
        return DB::table('codigos_correo')->where('user_id', $user->id)->where('tipo', $tipo)
            ->where('correo', $user->email)->where('vence_at', '>', now())->where('intentos', '<', self::MAX_INTENTOS)->exists();
    }

    /** ¿Es el código correcto? Si lo es, se gasta: no sirve dos veces. */
    public static function comprobar(User $user, string $tipo, string $codigo): bool
    {
        $fila = fn () => DB::table('codigos_correo')->where('user_id', $user->id)->where('tipo', $tipo);
        // Se cuenta el intento antes de mirar, para que muchos a la vez no se salten el límite
        $vigente = $fila()->where('correo', $user->email)->where('vence_at', '>', now())
            ->where('intentos', '<', self::MAX_INTENTOS)->increment('intentos');

        if (! $vigente || ! Hash::check($codigo, (string) $fila()->value('codigo'))) {
            return false;
        }

        return $fila()->delete() === 1;
    }
}
