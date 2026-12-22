<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Support\GymPerfil;
use App\Support\Zona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * El perfil del gym: se pide al entrar por primera vez y se puede editar cuando quiera.
 * Con él se ajustan los consejos, las alertas y las sugerencias de peso.
 */
class GymPerfilController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('app.gym.perfil', [
            'actual' => 'gym',
            'user' => $user,
            'primeraVez' => ! GymPerfil::completo($user),
            'peso' => GymPerfil::peso($user),
            'hoy' => Zona::ahora(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $hoy = Zona::ahora();
        $request->merge([
            'peso' => str_replace(',', '.', trim((string) $request->input('peso'))),
            'limitaciones' => array_values((array) $request->input('limitaciones', [])),
        ]);

        $d = $request->validate([
            'nacimiento' => ['required', 'date_format:Y-m-d',
                'before_or_equal:'.$hoy->copy()->subYears(GymPerfil::EDAD_MIN)->format('Y-m-d'),
                'after:'.$hoy->copy()->subYears(GymPerfil::EDAD_MAX + 1)->format('Y-m-d')],
            'sexo' => ['required', Rule::in(array_keys(GymPerfil::SEXOS))],
            'altura' => ['required', 'integer', 'between:100,230'],
            'peso' => ['required', 'numeric', 'between:25,300'],
            'nivel' => ['required', Rule::in(array_keys(GymPerfil::NIVELES))],
            'objetivo' => ['required', Rule::in(array_keys(GymPerfil::OBJETIVOS))],
            'dias' => ['required', 'integer', 'between:1,7'],
            'minutos' => ['required', 'integer', Rule::in(GymPerfil::MINUTOS)],
            'limitaciones' => ['array'],
            'limitaciones.*' => [Rule::in(array_keys(GymPerfil::LIMITACIONES))],
        ], [
            'nacimiento.before_or_equal' => 'Para usar el gym de la app necesitas tener al menos '.GymPerfil::EDAD_MIN.' años.',
            'nacimiento.after' => 'Revisa tu fecha de nacimiento.',
            'nacimiento.*' => 'Escribe tu fecha de nacimiento.',
            'sexo.*' => 'Elige una opción.',
            'altura.*' => 'Escribe tu altura en centímetros (entre 100 y 230).',
            'peso.*' => 'Escribe tu peso en kg (entre 25 y 300).',
            'nivel.*' => 'Elige tu experiencia.',
            'objetivo.*' => 'Elige tu objetivo principal.',
            'dias.*' => 'Elige cuántos días por semana (de 1 a 7).',
            'minutos.*' => 'Elige cuánto tiempo tienes por entreno.',
            'limitaciones.*' => 'Revisa las molestias que marcaste.',
        ]);

        $primeraVez = ! GymPerfil::completo($user);
        $limitaciones = array_values(array_unique($d['limitaciones'] ?? []));
        if ($d['sexo'] !== 'mujer') {
            $limitaciones = array_values(array_diff($limitaciones, ['embarazo']));
        }

        $user->update([
            'gym_birthdate' => $d['nacimiento'],
            'gym_sex' => $d['sexo'],
            'gym_height' => (int) $d['altura'],
            'gym_level' => $d['nivel'],
            'gym_objective' => $d['objetivo'],
            'gym_goal' => (int) $d['dias'],
            'gym_minutes' => (int) $d['minutos'],
            'gym_limits' => $limitaciones,
            'gym_profile_at' => now(),
        ]);

        // El peso va al registro de peso corporal (solo si cambió, para no ensuciar la gráfica)
        $peso = round((float) $d['peso'], 2);
        $ultimo = GymPerfil::peso($user);
        if ($ultimo === null || abs($ultimo - $peso) >= 0.05) {
            $user->bodyWeights()->updateOrCreate(['date' => $hoy->format('Y-m-d')], ['weight' => $peso]);
        }

        return redirect('/app/gym')->with([
            'perfil' => GymPerfil::ajustes($user->refresh()),
            'perfilNuevo' => $primeraVez,
        ]);
    }
}
