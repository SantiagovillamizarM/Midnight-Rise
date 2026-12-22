<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\BodyWeight;
use App\Support\GymPeso;
use App\Support\Zona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Peso corporal: anotarlo (uno por día), gráfica con tendencia y ritmo por semana. */
class BodyWeightController extends Controller
{
    public const RANGOS = ['1m' => ['1 mes', 1], '3m' => ['3 meses', 3], '1a' => ['1 año', 12], 'todo' => ['Todo', null]];

    public function index(Request $request): View
    {
        $user = $request->user();
        $hoy = Zona::ahora();
        $rango = array_key_exists($request->query('rango'), self::RANGOS) ? $request->query('rango') : '3m';
        $meses = self::RANGOS[$rango][1];

        $todos = GymPeso::registros($user);
        $vista = $meses ? $todos->filter(fn ($r) => $r['fecha'] >= $hoy->copy()->subMonths($meses)->format('Y-m-d'))->values() : $todos;
        $ultimo = $todos->last();
        $ritmo = GymPeso::ritmo($todos, $hoy);

        // Cambio en 30 días, comparando tendencias (no un día suelto contra otro)
        $hace30 = $todos->filter(fn ($r) => $r['fecha'] <= $hoy->copy()->subDays(30)->format('Y-m-d'))->last();

        return view('app.gym.peso', [
            'actual' => 'gym',
            'hoy' => $hoy->format('Y-m-d'),
            'ultimo' => $ultimo,
            'deHoy' => $todos->firstWhere('fecha', $hoy->format('Y-m-d')),
            'cambio30' => $ultimo && $hace30 ? round($ultimo['tendencia'] - $hace30['tendencia'], 1) : null,
            'ritmo' => $ritmo,
            'consejo' => GymPeso::consejo($ritmo, $ultimo['tendencia'] ?? null),
            'grafica' => GymPeso::grafica($vista),
            'rango' => $rango,
            'lista' => $todos->reverse()->take(30)->values(),
            'total' => $todos->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['peso' => str_replace(',', '.', trim((string) $request->input('peso')))]);
        $d = $request->validate([
            'peso' => ['required', 'numeric', 'between:20,400'],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Zona::ahora()->format('Y-m-d')],
        ], [
            'peso.*' => 'Escribe tu peso en kg (entre 20 y 400).',
            'fecha.before_or_equal' => 'La fecha no puede ser en el futuro.',
            'fecha.*' => 'Revisa la fecha.',
        ]);

        $request->user()->bodyWeights()->updateOrCreate(['date' => $d['fecha']], ['weight' => round((float) $d['peso'], 2)]);

        return redirect('/app/gym/peso')->with('aviso', 'Peso anotado.');
    }

    public function destroy(Request $request, BodyWeight $bodyWeight): RedirectResponse
    {
        abort_unless($bodyWeight->user_id === $request->user()->id, 404);
        $bodyWeight->delete();

        return redirect('/app/gym/peso')->with('aviso', 'Registro borrado.');
    }
}
