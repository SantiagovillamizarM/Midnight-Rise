<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Correo;
use App\Support\Perfil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "¿Olvidaste tu contraseña?": pide el correo, manda un código y con él se crea una nueva. */
class RecuperarController extends Controller
{
    public function create(): View
    {
        abort_unless(Correo::listo(), 404);

        return view('auth.olvide');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Correo::listo(), 404);
        $correo = $this->correo($request);
        if (Correo::demasiados(Correo::RECUPERAR, $correo)) {
            throw ValidationException::withMessages(['email' => 'Ya pediste varios códigos. Espera una hora e inténtalo de nuevo.']);
        }
        if ($user = User::where('email', $correo)->first()) {
            Correo::enviarLuego($user, Correo::RECUPERAR);
        }

        // En la sesión: en el celular la app puede recargarse mientras se mira el correo
        $request->session()->put('recuperar_correo', $correo);

        // Siempre lo mismo, exista o no la cuenta
        return redirect('/app/restablecer');
    }

    public function edit(Request $request): View|RedirectResponse
    {
        abort_unless(Correo::listo(), 404);

        $correo = $request->session()->get('recuperar_correo');

        return $correo ? view('auth.restablecer', ['correo' => $correo]) : redirect('/app/olvide');
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(Correo::listo(), 404);
        $correo = $this->correo($request);
        $request->merge(['codigo' => preg_replace('/\D/', '', (string) $request->input('codigo'))]);
        $d = $request->validate([
            'codigo' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'codigo.*' => 'Escribe los 6 números del código.',
            'password.required' => 'Crea una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $user = User::where('email', $correo)->first();
        if (! $user || ! Correo::comprobar($user, Correo::RECUPERAR, $d['codigo'])) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya venció. Revísalo o pide otro.']);
        }

        // Recibió el código, así que el correo es suyo. Los demás dispositivos tienen que volver a entrar
        $user->forceFill(['password' => $d['password'], 'email_verified_at' => $user->email_verified_at ?? now()])->setRememberToken(Str::random(60));
        $user->save();
        Perfil::cerrarSesiones($user, $request->session()->getId());
        RateLimiter::clear('login:'.$correo.'|'.$request->ip());

        $request->session()->forget('recuperar_correo');
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect('/app');
    }

    private function correo(Request $request): string
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        return $request->validate(['email' => ['required', 'string', 'email', 'max:255']], [
            'email.required' => 'Escribe tu correo.',
            'email.*' => 'Ese correo no parece válido.',
        ])['email'];
    }
}
