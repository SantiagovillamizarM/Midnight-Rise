<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Support\Zona;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pantalla principal del gym e historial. */
class GymController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $hoy = Zona::ahora();

        $rutinas = $user->routines()->with('exercises')->orderBy('name')->get();

        // Entrenos de esta semana (lunes a hoy, en la hora del usuario)
        $semana = $user->workouts()
            ->whereNotNull('finished_at')
            ->where('started_at', '>=', $hoy->copy()->startOfWeek()->utc())
            ->with('sets')
            ->get();

        $enCurso = $user->workouts()->whereNull('finished_at')->latest('started_at')->first();

        return view('app.gym.index', [
            'actual' => 'gym',
            'enCurso' => $enCurso,
            // Para empezar un entreno sin internet (lo arma public/js/gym-inicio.js)
            'offline' => [
                'generado' => now()->getTimestamp(),
                'activo' => $enCurso?->uuid,
                'rutinas' => $rutinas->map(fn ($r) => [
                    'id' => $r->id,
                    'nombre' => $r->name,
                    'ejercicios' => $r->exercises->map(fn ($e) => [
                        'id' => $e->id,
                        'nombre' => $e->name,
                        'musculo' => $e->muscle,
                        'series' => $e->pivot->sets,
                        'reps' => $e->pivot->reps,
                        'superserie' => (bool) $e->pivot->superset,
                    ])->values(),
                ])->values(),
            ],
            'rutinas' => $rutinas,
            'hoyToca' => $rutinas->filter(fn ($r) => $r->tocaEl($hoy->dayOfWeekIso))->values(),
            'semana' => [
                'entrenos' => $semana->count(),
                'series' => $semana->sum(fn ($w) => $w->sets->where('done', true)->where('warmup', false)->count()),
                'volumen' => $semana->sum(fn ($w) => $w->volumen()),
                'dias' => $semana->map(fn ($w) => Zona::local($w->started_at)->dayOfWeekIso)->unique()->values()->all(),
            ],
            'hoyDia' => $hoy->dayOfWeekIso,
            'recientes' => $user->workouts()->whereNotNull('finished_at')->latest('started_at')->with('sets')->limit(3)->get(),
        ]);
    }

    public function historial(Request $request): View
    {
        return view('app.gym.historial', [
            'actual' => 'gym',
            'entrenos' => $request->user()->workouts()
                ->whereNotNull('finished_at')
                ->latest('started_at')
                ->with('sets.exercise')
                ->paginate(15),
        ]);
    }
}
