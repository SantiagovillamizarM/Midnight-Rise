<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Correo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Confirmar el correo con un código. No es obligatorio: la app se puede usar sin hacerlo. */
class ConfirmarCorreoController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->falta($request)) {
            return redirect('/app');
        }
        $user = $request->user();
        // Llegó desde el perfil o el código anterior venció: se manda uno
        if (! $request->session()->has('errors') && ! Correo::pendiente($user, Correo::CONFIRMAR) && ! Correo::demasiados(Correo::CONFIRMAR, $user->email)) {
            Correo::enviarLuego($user, Correo::CONFIRMAR);
        }

        return view('auth.confirmar', ['correo' => $user->email]);
    }

    /** Manda un código (otro, si ya había). */
    public function enviar(Request $request): RedirectResponse
    {
        if (! $this->falta($request)) {
            return redirect('/app');
        }
        $user = $request->user();
        if (Correo::demasiados(Correo::CONFIRMAR, $user->email)) {
            return redirect('/app/confirmar')->withErrors(['codigo' => 'Ya pediste varios códigos. Espera una hora e inténtalo de nuevo.']);
        }

        return Correo::enviar($user, Correo::CONFIRMAR)
            ? redirect('/app/confirmar')
            : redirect('/app/confirmar')->withErrors(['codigo' => 'No pudimos enviar el correo. Inténtalo más tarde.']);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->falta($request)) {
            return redirect('/app');
        }
        $request->merge(['codigo' => preg_replace('/\D/', '', (string) $request->input('codigo'))]);
        $d = $request->validate(['codigo' => ['required', 'digits:6']], ['codigo.*' => 'Escribe los 6 números del código.']);
        if (! Correo::comprobar($request->user(), Correo::CONFIRMAR, $d['codigo'])) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya venció. Revísalo o pide otro.']);
        }
        $request->user()->forceFill(['email_verified_at' => now()])->save();

        return redirect('/app');
    }

    private function falta(Request $request): bool
    {
        return Correo::listo() && $request->user()->email_verified_at === null;
    }
}
