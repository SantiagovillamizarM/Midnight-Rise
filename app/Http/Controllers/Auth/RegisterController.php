<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Correo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Crear cuenta (dentro de la app instalada). */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'name.required' => 'Dinos cómo te llamas.',
            'name.max' => 'El nombre puede tener máximo 60 caracteres.',
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'Ese correo no parece válido.',
            'email.unique' => 'Ya existe una cuenta con ese correo. ¿Quieres entrar?',
            'password.required' => 'Crea una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $user = User::create($data);

        // Queda con la sesión iniciada en este dispositivo (como cualquier app)
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        if (! Correo::listo()) {
            return redirect('/app');
        }
        if (! Correo::demasiados(Correo::CONFIRMAR, $user->email)) {
            Correo::enviarLuego($user, Correo::CONFIRMAR);
        }

        return redirect('/app/confirmar');
    }
}
