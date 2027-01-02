<?php

namespace App\Support;

use App\Http\Controllers\AlimentacionController;
use App\Http\Controllers\MusicaController;
use App\Http\Controllers\PerfilController;
use App\Models\Event;
use App\Models\SportSession;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * La copia de los datos de la cuenta que la app guarda en el dispositivo para funcionar sin internet
 * (la baja public/js/sin-red.js y hace las cuentas public/js/sin-red-mundo.js, que repite las de aquí).
 * Son los datos sin procesar: con ellos el navegador arma cualquier mes, día o semana.
 */
class Copia
{
    public const PARTES = ['tareas', 'eventos', 'gym', 'deporte', 'comida', 'dinero', 'musica', 'perfil'];

    /** Cuántos días atrás se guardan de lo que crece cada día. */
    public const DIAS_DINERO = 400;

    public const DIAS_COMIDA = 70;

    public const DIAS_GYM = 120;

    /** @param  list<string>  $partes */
    public static function de(Request $request, array $partes): array
    {
        $user = $request->user();
        $hoy = Zona::ahora()->startOfDay();
        $copia = [];
        foreach (array_intersect(self::PARTES, $partes) as $p) {
            $copia[$p] = $p === 'perfil' ? self::perfil($request) : self::{$p}($user, $hoy, $request);
        }

        return $copia;
    }

    private static function tareas(User $user, Carbon $hoy): array
    {
        $pendientes = $user->tasks()->where('done', false)->orderBy('id')->get();
        $hechas = $user->tasks()->where('done', true)->orderByDesc('done_at')->orderByDesc('updated_at')->limit(30)->get();
        $zona = Zona::actual();

        return [
            'tareas' => $pendientes->concat($hechas)->map(fn (Task $t) => $t->json() + [
                // Desde dónde se cuenta la repetición (no cambia al posponer)
                'base' => $t->repeat_from?->copy()->setTimezone($t->zona())->format('Y-m-d H:i'),
            ])->values(),
            'listas' => $user->taskLists()->orderBy('position')->orderBy('id')->get()->map->json(),
            // Lo completado por día y grupo, para el resumen y las rachas: [fecha, grupo, cuántos]
            'hechos' => DB::table('task_completions')->where('user_id', $user->id)
                ->where('completed_at', '>=', $hoy->copy()->subDays(370)->utc())->get(['task_list_id', 'completed_at'])
                ->countBy(fn ($c) => Carbon::parse($c->completed_at, 'UTC')->setTimezone($zona)->toDateString().'|'.$c->task_list_id)
                ->map(fn ($n, $k) => [substr($k, 0, 10), (int) substr($k, 11) ?: null, $n])->values(),
            'max' => ['listas' => TaskList::MAXIMO],
        ];
    }

    private static function eventos(User $user): array
    {
        return ['eventos' => $user->events()->orderBy('id')->get()->map(fn (Event $e) => $e->json())];
    }

    private static function gym(User $user, Carbon $hoy): array
    {
        $rutinas = fn ($q) => $q->orderBy('id')->get()->filter(fn ($r) => $r->days)->values()
            ->map(fn ($r) => ['id' => $r->id, 'nombre' => $r->name, 'dias' => $r->days, 'hora' => $r->hora, 'grupo' => $r->routine_group_id === null ? null : (int) $r->routine_group_id]);

        return [
            'entrenos' => $user->workouts()->where('started_at', '>=', $hoy->copy()->subDays(self::DIAS_GYM)->utc())->with('routine')->orderBy('id')->get()
                ->map(function ($w) {
                    $l = Zona::local($w->started_at);

                    return [
                        'id' => $w->id, 'uuid' => $w->uuid, 'rutina' => $w->routine_id, 'title' => $w->name ?: ($w->routine?->name ?? 'Entreno'),
                        'fecha' => $l->toDateString(), 'hora' => $l->format('H:i'), 'minutos' => $w->finished_at ? $w->minutos() : null,
                    ];
                }),
            'rutinas' => $rutinas($user->rutinasActivas()),
            // Las de todos los grupos, para poder activar otro sin internet
            'todas' => $rutinas($user->routines()),
            'grupos' => GymGrupos::lista($user)->pluck('id'),
            'grupo' => $user->routine_group_id === null ? null : (int) $user->routine_group_id,
            'pesos' => $user->bodyWeights()->orderBy('date')->get()->map(fn ($p) => [Carbon::parse($p->date)->toDateString(), (float) $p->weight]),
        ];
    }

    private static function deporte(User $user): array
    {
        return [
            // Todas: las marcas personales salen del historial completo
            'sesiones' => $user->sportSessions()->orderBy('id')->get()->map(fn (SportSession $s) => $s->json()),
            'deportes' => array_values(Deportes::deportes($user)),
            'metas' => $user->sportGoals()->orderBy('id')->get()->map(fn ($g) => ['id' => $g->id, 'metrica' => $g->metric, 'sport' => $g->sport, 'meta' => $g->target]),
        ];
    }

    private static function comida(User $user, Carbon $hoy, Request $request): array
    {
        $desde = $hoy->copy()->subDays(self::DIAS_COMIDA)->toDateString();

        return [
            'entradas' => $user->foodEntries()->where('date', '>=', $desde)->orderBy('id')->get()
                ->map(fn ($e) => ['id' => $e->id, 'fecha' => $e->date->toDateString(), 'comida' => $e->meal] + $e->copia()),
            // Los días con algo registrado antes de esa fecha (para la racha)
            'antes' => $user->foodEntries()->where('date', '<', $desde)->where('date', '>=', $hoy->copy()->subDays(400)->toDateString())
                ->distinct()->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->values(),
            'agua' => $user->waterDays()->where('date', '>=', $desde)->get()->map(fn ($w) => [$w->date->toDateString(), (int) $w->glasses]),
            'propios' => $user->foods()->orderBy('name')->get()->map(fn ($f) => Comidas::propioJson($f)),
            'favoritos' => $user->foodFavorites()->pluck('food'),
            'guardadas' => $user->savedMeals()->orderBy('name')->get()->map(fn ($g) => ['id' => $g->id, 'nombre' => $g->name, 'items' => $g->items]),
            'ajustes' => app(AlimentacionController::class)->ajustesJson($user),
            'perfil' => ['objetivo_propio' => $user->nut_goal, 'objetivo_gym' => $user->gym_objective] + Comidas::perfil($user),
            'manual' => ['kcal' => $user->nut_kcal, 'proteina' => $user->nut_protein, 'carbos' => $user->nut_carbs, 'grasa' => $user->nut_fat, 'agua' => $user->nut_water, 'vaso_ml' => $user->nut_glass_ml],
            'catalogo' => array_map(fn ($a) => array_slice($a, 0, 6), Comidas::CATALOGO),
        ];
    }

    private static function dinero(User $user, Carbon $hoy): array
    {
        Dinero::preparar($user);
        $desde = $hoy->copy()->subDays(self::DIAS_DINERO)->startOfMonth();

        return [
            'desde' => $desde->format('Y-m'),
            'moneda' => $user->money_currency ?: 'COP',
            'simbolos' => Dinero::simbolos(),
            'sin_decimales' => Dinero::SIN_DECIMALES,
            'usa' => $user->moneyTransactions()->exists(),
            'cuentas' => Dinero::saldos($user),
            'categorias' => $user->moneyCategories()->orderBy('position')->orderBy('id')->get()->map->json(),
            'movimientos' => $user->moneyTransactions()->where('date', '>=', $desde->toDateString())->orderBy('id')->get()->map->json(),
            'fijos' => $user->recurringPayments()->orderBy('id')->get()->map->json(),
            'metas' => Dinero::metas($user, $hoy->toDateString()),
            'deudas' => Dinero::deudas($user),
            'siguiendo' => $user->money_tips ?? [],
        ];
    }

    private static function musica(User $user, Carbon $hoy, Request $request): array
    {
        return app(MusicaController::class)->datos($request)->getData(true) + [
            'dias' => $user->focusSessions()->where('date', '>=', $hoy->copy()->subDays(120)->toDateString())->get()
                ->groupBy(fn ($s) => $s->date->toDateString())->map(fn ($l, $f) => [$f, (int) $l->sum('minutes'), $l->count()])->values(),
        ];
    }

    private static function perfil(Request $request): array
    {
        return ['perfil' => app(PerfilController::class)->datos($request), 'tono' => $request->user()->tonoJson(), 'portadas' => array_map(fn ($p) => [$p[1], $p[2]], Perfil::PORTADAS)];
    }
}
