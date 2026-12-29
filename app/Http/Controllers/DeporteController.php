<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\SportGoal;
use App\Models\SportSession;
use App\Models\UserSport;
use App\Support\Deportes;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Deporte: entrenos y partidos, mejores marcas, metas de la semana y deportes propios. */
class DeporteController extends Controller
{
    public function index(): View
    {
        return view('app.deporte', ['actual' => 'deporte']);
    }

    /** Todo lo que necesita la página. */
    public function datos(Request $request): JsonResponse
    {
        $user = $request->user();
        $semanas = Deportes::semanas($user);

        return response()->json([
            'deportes' => array_values(Deportes::deportes($user)),
            'sesiones' => $user->sportSessions()->where('planned', false)->orderByDesc('date')->orderByDesc('time')->orderByDesc('id')->limit(300)->get()->map->json(),
            'planeadas' => $user->sportSessions()->where('planned', true)->orderBy('date')->orderBy('time')->get()->map->json(),
            'marcas' => Deportes::marcas($user),
            'semanas' => $semanas,
            'metas' => Deportes::metas($user, $semanas),
            'peso' => Deportes::peso($user),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $antes = Deportes::marcas($user);
        $s = $user->sportSessions()->create($this->validar($request));
        $this->calcularCalorias($s);

        return response()->json(['sesion' => $s->json(), 'records' => Deportes::nuevas($antes, Deportes::marcas($user), $s->id)], 201);
    }

    public function update(Request $request, SportSession $sesion): JsonResponse
    {
        abort_unless($sesion->user_id === $request->user()->id, 404);
        $antes = Deportes::marcas($request->user());
        $sesion->fill($this->validar($request));
        if ($sesion->isDirty(['date', 'time', 'remind_minutes', 'planned'])) {
            $sesion->notified_for = null;
        }
        $this->calcularCalorias($sesion);

        return response()->json(['sesion' => $sesion->json(), 'records' => Deportes::nuevas($antes, Deportes::marcas($request->user()), $sesion->id)]);
    }

    /** Si la persona no escribió las calorías, se estiman con su peso de ese día. Guarda la sesión. */
    private function calcularCalorias(SportSession $s): void
    {
        if ($s->planned) {
            $s->calories = null;
            $s->calories_manual = false;
        } elseif (! $s->calories_manual) {
            $user = $s->user;
            $tipo = Deportes::deportes($user)[$s->sport]['tipo'] ?? 'generico';
            $s->calories = Deportes::calorias($s->sport, $tipo, $s->duration_seconds, $s->distance_m, Deportes::peso($user, $s->date->toDateString())['kg']);
        }
        $s->save();
    }

    public function destroy(Request $request, SportSession $sesion): JsonResponse
    {
        abort_unless($sesion->user_id === $request->user()->id, 404);
        $sesion->delete();

        return response()->json(['ok' => true]);
    }

    // ---------- Deportes propios ----------

    public function crearDeporte(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->userSports()->count() >= UserSport::MAXIMO, 422, 'Llegaste al máximo de deportes propios.');
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:40'],
            'tipo' => ['required', Rule::in(array_keys(Deportes::TIPOS))],
        ], ['nombre.required' => 'Ponle un nombre al deporte.']);
        $s = $user->userSports()->create(['name' => trim($v['nombre']), 'kind' => $v['tipo']]);

        return response()->json(Deportes::deportes($user)["u{$s->id}"], 201);
    }

    /** Borra un deporte propio con sus sesiones y metas. */
    public function borrarDeporte(Request $request, UserSport $deporte): JsonResponse
    {
        abort_unless($deporte->user_id === $request->user()->id, 404);
        $request->user()->sportSessions()->where('sport', "u{$deporte->id}")->delete();
        $request->user()->sportGoals()->where('sport', "u{$deporte->id}")->delete();
        $deporte->delete();

        return response()->json(['ok' => true]);
    }

    // ---------- Metas semanales ----------

    public function crearMeta(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->sportGoals()->count() >= SportGoal::MAXIMO, 422, 'Llegaste al máximo de metas.');
        $v = $request->validate([
            'metrica' => ['required', Rule::in(array_keys(SportGoal::METRICAS))],
            'sport' => ['nullable', Rule::in(array_keys(Deportes::deportes($user)))],
            'meta' => ['required', 'integer', 'min:1', 'max:10000'],
        ], ['meta.min' => 'La meta tiene que ser de al menos 1.']);
        $g = $user->sportGoals()->create(['metric' => $v['metrica'], 'sport' => $v['sport'] ?? null, 'target' => $v['meta']]);

        return response()->json(['ok' => true, 'id' => $g->id], 201);
    }

    public function borrarMeta(Request $request, SportGoal $meta): JsonResponse
    {
        abort_unless($meta->user_id === $request->user()->id, 404);
        $meta->delete();

        return response()->json(['ok' => true]);
    }

    private function validar(Request $request): array
    {
        $deportes = Deportes::deportes($request->user());
        $v = $request->validate([
            'sport' => ['required', Rule::in(array_keys($deportes))],
            'title' => ['nullable', 'string', 'max:255'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['nullable', 'date_format:H:i'],
            'duracion' => ['nullable', 'integer', 'min:0', 'max:172800'],
            'distancia' => ['nullable', 'integer', 'min:0', 'max:2000000'],
            'calorias' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'partido' => ['boolean'],
            'rival' => ['nullable', 'string', 'max:80'],
            'a_favor' => ['nullable', 'integer', 'min:0', 'max:999'],
            'en_contra' => ['nullable', 'integer', 'min:0', 'max:999'],
            'goles' => ['nullable', 'integer', 'min:0', 'max:999'],
            'asistencias' => ['nullable', 'integer', 'min:0', 'max:999'],
            'minutos' => ['nullable', 'integer', 'min:0', 'max:600'],
            'posicion' => ['nullable', 'string', 'max:40'],
            'vueltas' => ['nullable', 'array', 'max:300'],
            'vueltas.*' => ['integer', 'min:0', 'max:172800'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'plan' => ['boolean'],
            'aviso' => ['nullable', 'integer', Rule::in(array_keys(Event::AVISOS))],
        ], ['sport.required' => 'Elige un deporte.', 'sport.in' => 'Elige un deporte.']);

        $tipo = $deportes[$v['sport']]['tipo'];
        $plan = $v['plan'] ?? false;
        $equipo = $tipo === 'equipo';
        $limpio = fn ($x) => isset($x) && trim((string) $x) !== '' ? trim($x) : null;

        return [
            'sport' => $v['sport'],
            'title' => $limpio($v['title'] ?? null),
            'date' => $v['fecha'],
            'time' => $v['hora'] ?? null,
            'timezone' => Zona::actual(),
            'duration_seconds' => $plan ? null : ($v['duracion'] ?? null ?: null),
            'distance_m' => $plan || $tipo !== 'distancia' ? null : ($v['distancia'] ?? null ?: null),
            'calories' => $plan ? null : ($v['calorias'] ?? null),
            'calories_manual' => ! $plan && isset($v['calorias']),
            'is_match' => $equipo && ($v['partido'] ?? false),
            'opponent' => $equipo ? $limpio($v['rival'] ?? null) : null,
            'score_for' => $equipo && ! $plan ? ($v['a_favor'] ?? null) : null,
            'score_against' => $equipo && ! $plan ? ($v['en_contra'] ?? null) : null,
            'goals' => $equipo && ! $plan ? ($v['goles'] ?? null) : null,
            'assists' => $equipo && ! $plan ? ($v['asistencias'] ?? null) : null,
            'minutes_played' => $equipo && ! $plan ? ($v['minutos'] ?? null) : null,
            'position' => $equipo ? $limpio($v['posicion'] ?? null) : null,
            'laps' => $plan ? null : ($v['vueltas'] ?? null ?: null),
            'notes' => $limpio($v['notas'] ?? null),
            'planned' => $plan,
            'remind_minutes' => $plan ? ($v['aviso'] ?? null) : null,
        ];
    }
}
