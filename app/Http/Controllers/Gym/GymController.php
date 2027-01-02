<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Support\GymGrupos;
use App\Support\GymPeso;
use App\Support\GymPerfil;
use App\Support\GymRacha;
use App\Support\Zona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Pantalla principal del gym e historial. */
class GymController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        // Sin perfil no hay cómo aconsejar bien: primero se lo pedimos
        if (! GymPerfil::completo($user)) {
            return redirect('/app/gym/perfil');
        }
        $hoy = Zona::ahora();

        $todas = $user->routines()->with('exercises')->orderBy('name')->get();
        // Las del grupo activo: lo que toca hoy sale solo de aquí
        $rutinas = $todas->when($user->routine_group_id, fn ($l, $g) => $l->where('routine_group_id', $g)->values());

        // Entrenos de esta semana (lunes a hoy, en la hora del usuario)
        $semana = $user->workouts()
            ->whereNotNull('finished_at')
            ->where('started_at', '>=', $hoy->copy()->startOfWeek()->utc())
            ->with('sets')
            ->get();

        $enCurso = $user->workouts()->whereNull('finished_at')->latest('started_at')->first();

        // Últimas 8 semanas: actividad por día (anillo), volumen por semana (barras) y entrenos por rutina
        $desde = $hoy->copy()->startOfWeek()->subWeeks(7);
        $ocho = $user->workouts()->whereNotNull('finished_at')
            ->where('started_at', '>=', $desde->copy()->utc())->with('sets')->get();
        $series = fn ($w) => $w->sets->where('done', true)->where('warmup', false)->count();
        $porDia = $ocho->groupBy(fn ($w) => Zona::local($w->started_at)->format('Y-m-d'))
            ->map(fn ($g) => $g->sum($series));
        $dias = (int) $desde->diffInDays($hoy->copy()->startOfDay()) + 1;
        $registros = GymPeso::registros($user);

        return view('app.gym.index', [
            'actual' => 'gym',
            'enCurso' => $enCurso,
            // Para empezar un entreno sin internet (lo arma public/js/gym-inicio.js)
            'offline' => [
                'generado' => now()->getTimestamp(),
                'activo' => $enCurso?->uuid,
                'rutinas' => $todas->map(fn ($r) => [
                    'id' => $r->id,
                    'nombre' => $r->name,
                    'ejercicios' => $r->exercises->map(fn ($e) => [
                        'id' => $e->id,
                        'nombre' => $e->name,
                        'musculo' => $e->muscle,
                        'series' => $e->pivot->sets,
                        'reps' => $e->pivot->reps,
                        'superserie' => (bool) $e->pivot->superset,
                        'descanso' => $e->pivot->rest,
                    ])->values(),
                ])->values(),
            ],
            'rutinas' => $rutinas,
            'todas' => $todas,
            'grupos' => GymGrupos::lista($user),
            'conGrupos' => GymGrupos::listo(),
            'hoyToca' => $rutinas->filter(fn ($r) => $r->tocaEl($hoy->dayOfWeekIso))->values(),
            'semana' => [
                'entrenos' => $semana->count(),
                'series' => $semana->sum(fn ($w) => $w->sets->where('done', true)->where('warmup', false)->count()),
                'volumen' => $semana->sum(fn ($w) => $w->volumen()),
                'dias' => $semana->map(fn ($w) => Zona::local($w->started_at)->dayOfWeekIso)->unique()->values()->all(),
            ],
            'hoyDia' => $hoy->dayOfWeekIso,
            'racha' => GymRacha::calcular($user),
            'actividad' => collect(range($dias - 1, 0))->map(fn ($d) => [
                'fecha' => $f = $hoy->copy()->subDays($d)->startOfDay(),
                'series' => $porDia[$f->format('Y-m-d')] ?? 0,
            ])->values(),
            'semanas' => collect(range(7, 0))->map(function ($k) use ($hoy, $ocho) {
                $ini = $hoy->copy()->startOfWeek()->subWeeks($k);

                return [
                    'inicio' => $ini,
                    'volumen' => $ocho->filter(fn ($w) => Zona::local($w->started_at)->between($ini, $ini->copy()->endOfWeek()))
                        ->sum(fn ($w) => $w->volumen()),
                ];
            })->values(),
            'porRutina' => $ocho->groupBy(fn ($w) => $w->name)->map->count()->sortDesc(),
            'pesoSerie' => $registros->filter(fn ($r) => $r['fecha'] >= $hoy->copy()->subDays(45)->format('Y-m-d'))->pluck('tendencia')->values(),
            'peso' => $registros->last(),
            'ritmoPeso' => GymPeso::ritmo($registros, $hoy),
            'recientes' => $user->workouts()->whereNotNull('finished_at')->latest('started_at')->with('sets.exercise')->limit(3)->get(),
        ]);
    }

    /**
     * Calendario de un mes: días entrenados (más intenso con más series), días que toca
     * rutina, cifras del mes y la racha.
     */
    public function calendario(Request $request): View
    {
        $user = $request->user();
        $tz = Zona::actual();
        $hoy = Zona::ahora();
        $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mes')) ? $request->query('mes') : $hoy->format('Y-m');
        $inicio = Carbon::createFromFormat('Y-m-d H:i:s', "{$mes}-01 00:00:00", $tz)->locale('es');
        if ($inicio->gt($hoy)) {
            $inicio = $hoy->copy()->startOfMonth();
        }
        $fin = $inicio->copy()->endOfMonth();

        $entrenos = $user->workouts()->whereNotNull('finished_at')
            ->whereBetween('started_at', [$inicio->copy()->utc(), $fin->copy()->utc()])
            ->with('sets.exercise')->orderBy('started_at')->get();
        $porDia = $entrenos->groupBy(fn ($w) => Zona::local($w->started_at)->format('Y-m-d'));

        $rutinas = $user->rutinasActivas()->get(['id', 'name', 'days']);
        $dias = [];
        $dia = $inicio->copy()->startOfWeek(Carbon::MONDAY);
        $ultimo = $fin->copy()->endOfWeek(Carbon::SUNDAY);
        while ($dia->lte($ultimo)) {
            $clave = $dia->format('Y-m-d');
            $delDia = $porDia[$clave] ?? collect();
            $series = $delDia->sum(fn ($w) => $w->sets->where('done', true)->where('warmup', false)->count());
            $toca = $delDia->isEmpty() && $clave >= $hoy->format('Y-m-d')
                ? $rutinas->filter(fn ($r) => $r->tocaEl($dia->dayOfWeekIso))->pluck('name')->all()
                : [];
            $dias[] = [
                'fecha' => $clave,
                'n' => $dia->day,
                'delMes' => $dia->month === $inicio->month,
                'hoy' => $clave === $hoy->format('Y-m-d'),
                'futuro' => $clave > $hoy->format('Y-m-d'),
                'entrenos' => $delDia->pluck('name')->all(),
                'nivel' => $delDia->isEmpty() ? 0 : ($series >= 20 ? 3 : ($series >= 10 ? 2 : 1)),
                'series' => $series,
                'toca' => $toca,
            ];
            $dia->addDay();
        }

        return view('app.gym.calendario', [
            'actual' => 'gym',
            'mes' => $inicio,
            'anterior' => $inicio->copy()->subMonth()->format('Y-m'),
            'siguiente' => $inicio->copy()->addMonth()->lte($hoy) ? $inicio->copy()->addMonth()->format('Y-m') : null,
            'semanas' => array_chunk($dias, 7),
            'porDia' => $porDia,
            'cifras' => [
                'dias' => $porDia->count(),
                'entrenos' => $entrenos->count(),
                'series' => $entrenos->sum(fn ($w) => $w->sets->where('done', true)->where('warmup', false)->count()),
                'volumen' => $entrenos->sum(fn ($w) => $w->volumen()),
            ],
            'racha' => GymRacha::calcular($user),
            'metaElegida' => $user->gym_goal,
        ]);
    }

    /** Cambiar la meta de días por semana (0 = automática, según las rutinas). */
    public function meta(Request $request): RedirectResponse
    {
        $d = $request->validate(['meta' => ['required', 'integer', 'between:0,7']]);
        $request->user()->update(['gym_goal' => $d['meta'] ?: null]);

        return back()->with('aviso', 'Meta guardada.');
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
