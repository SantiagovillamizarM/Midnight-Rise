<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Entrar (o crear la cuenta) con Google.
 *
 * 1. /app/google        → manda a la pantalla de Google para elegir la cuenta.
 * 2. /app/google/vuelta → Google regresa aquí; se busca o se crea el usuario y entra.
 */
class GoogleController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! self::configurado()) {
            return $this->fallo('Entrar con Google aún no está disponible.');
        }

        return $this->google()->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! self::configurado()) {
            return $this->fallo('Entrar con Google aún no está disponible.');
        }

        // La persona canceló en la pantalla de Google
        if ($request->has('error')) {
            return $this->fallo('Cancelaste el acceso con Google.');
        }

        try {
            $google = $this->google()->user();
        } catch (Throwable $e) {
            Log::warning('Entrar con Google falló', ['error' => $e->getMessage()]);

            return $this->fallo('No se pudo entrar con Google. Inténtalo de nuevo.');
        }

        $correo = Str::lower(trim((string) $google->getEmail()));

        // Solo correos que Google confirmó que son de esa persona
        if ($correo === '' || ($google->user['email_verified'] ?? false) !== true) {
            return $this->fallo('Tu cuenta de Google no tiene un correo verificado.');
        }

        $avatar = $google->getAvatar();
        $avatar = is_string($avatar) && strlen($avatar) <= 500 ? $avatar : null;

        $user = $this->usuario((string) $google->getId(), $correo, $google->getName(), $avatar);

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended('/app');
    }

    /** ¿Están puestas las credenciales de Google en el .env? */
    public static function configurado(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** Busca al usuario por su cuenta de Google o por su correo; si no existe, lo crea. */
    private function usuario(string $googleId, string $correo, ?string $nombre, ?string $avatar): User
    {
        // Ya había entrado antes con Google
        if ($user = User::where('google_id', $googleId)->first()) {
            $user->update(['avatar' => $avatar]);

            return $user;
        }

        // Ya tenía cuenta con ese correo (creada con contraseña): se le conecta Google
        if ($user = User::where('email', $correo)->first()) {
            if ($user->email_verified_at === null) {
                // Nadie había comprobado que ese correo fuera suyo. Si alguien registró
                // el correo de otra persona, su contraseña y sus sesiones dejan de servir:
                // la cuenta queda en manos de quien de verdad es dueño del correo.
                $user->password = null;
                $user->setRememberToken(Str::random(60));
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }
            }

            $user->forceFill([
                'google_id' => $googleId,
                'avatar' => $avatar,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            return $user;
        }

        // Primera vez: cuenta nueva sin contraseña
        $nombre = trim((string) $nombre) ?: Str::before($correo, '@');

        $user = new User([
            'name' => Str::limit($nombre, 60, ''),
            'email' => $correo,
            'google_id' => $googleId,
            'avatar' => $avatar,
        ]);
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    /**
     * Google regresa a la misma dirección desde la que se abrió la app (127.0.0.1, localhost
     * o el dominio real); así la sesión no se pierde en el camino.
     */
    private function google(): Provider
    {
        return Socialite::driver('google')->redirectUrl(url('/app/google/vuelta'));
    }

    private function fallo(string $mensaje): RedirectResponse
    {
        return redirect('/app/entrar')->withErrors(['google' => $mensaje]);
    }
}
