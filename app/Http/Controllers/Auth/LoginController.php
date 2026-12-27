<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Entrar y salir de la cuenta (dentro de la app instalada). */
class LoginController extends Controller
{
    /** Intentos fallidos permitidos por minuto (por correo + IP) antes de bloquear. */
    private const MAX_INTENTOS = 5;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        // También se puede entrar con el @usuario (sin arroba en medio = no es un correo)
        $entrada = (string) $request->input('email');
        $esUsuario = $entrada !== '' && (str_starts_with($entrada, '@') || ! str_contains($entrada, '@'));

        $credentials = $request->validate([
            'email' => ['required', 'string', $esUsuario ? 'max:21' : 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Escribe tu correo o tu usuario.',
            'email.email' => 'Ese correo no parece válido.',
            'email.max' => 'Ese usuario no parece válido.',
            'password.required' => 'Escribe tu contraseña.',
        ]);

        if ($esUsuario) {
            $usuario = \App\Support\Perfil::limpiarUsuario($credentials['email']);
            $credentials = ['username' => $usuario, 'password' => $credentials['password']];
            $credentials['email'] = '@'.$usuario; // solo para la llave de intentos
        }

        $llave = 'login:'.$credentials['email'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($llave, self::MAX_INTENTOS)) {
            $segundos = RateLimiter::availableIn($llave);

            throw ValidationException::withMessages([
                'email' => "Demasiados intentos. Espera {$segundos} segundos e inténtalo de nuevo.",
            ]);
        }

        $intento = $esUsuario ? ['username' => $credentials['username'], 'password' => $credentials['password']] : $credentials;

        if (! Auth::attempt($intento, remember: $request->boolean('remember'))) {
            RateLimiter::hit($llave, 60);

            // Mismo mensaje si el correo no existe o la contraseña está mal (no revela qué cuentas existen)
            throw ValidationException::withMessages([
                'email' => $esUsuario ? 'El usuario o la contraseña no son correctos.' : 'El correo o la contraseña no son correctos.',
            ]);
        }

        RateLimiter::clear($llave);
        $request->session()->regenerate();

        return redirect()->intended('/app');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/app/entrar');
    }
}
