<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Task;
use App\Models\TaskList;
use App\Support\Deportes;
use App\Support\Dinero;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Calendario: los eventos propios + los recordatorios con fecha + los entrenos (hechos y los
 * que tocan según las rutinas), todo en una sola vista.
 */
class CalendarioController extends Controller
{
    public function index(): View
    {
        return view('app.calendario', ['actual' => 'calendario']);
    }

    /** Todo lo que pasa entre dos fechas (máximo ~2 meses por pedido). */
    public function datos(Request $request): JsonResponse
    {
        $v = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $desde = $v['desde'];
        $hasta = $v['hasta'];
        abort_if(Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) > 70, 422, 'Pide máximo 70 días.');
        $user = $request->user();

        // Eventos (cada repetición por separado)
        $eventos = [];
        $user->events()
            ->where('start_date', '<=', $hasta)
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('repeat')->where('end_date', '>=', $desde))
                ->orWhere(fn ($q) => $q->whereNotNull('repeat')->where(fn ($q) => $q->whereNull('repeat_until')->orWhere('repeat_until', '>=', Carbon::parse($desde)->subDays(40)->toDateString()))))
            ->get()
            ->each(function (Event $e) use ($desde, $hasta, &$eventos) {
                foreach ($e->ocurrencias($desde, $hasta) as $f) {
                    $eventos[] = $e->json($f);
                }
            });

        // Recordatorios con fecha en el rango (los que se repiten, en su próxima fecha)
        $recordatorios = $user->tasks()->whereNotNull('due_at')
            ->whereBetween('due_at', [Carbon::parse($desde)->subDay()->startOfDay(), Carbon::parse($hasta)->addDays(2)->endOfDay()])
            ->get()
            ->map(fn (Task $t) => $t->json())
            ->filter(fn ($t) => $t['fecha'] >= $desde && $t['fecha'] <= $hasta)
            ->map(fn ($t) => [
                'id' => $t['id'], 'title' => $t['title'], 'fecha' => $t['fecha'], 'hora' => $t['hora'],
                'done' => $t['done'], 'importante' => $t['important'], 'repeat' => $t['repeat'],
            ])->values();

        // Gym: entrenos hechos y los que tocan según los días de cada rutina
        $zona = Zona::actual();
        $entrenos = $user->workouts()
            ->whereBetween('started_at', [Carbon::parse($desde, $zona)->startOfDay()->utc(), Carbon::parse($hasta, $zona)->endOfDay()->utc()])
            ->with('routine')->get();
        $gym = $entrenos->map(function ($w) {
            $l = Zona::local($w->started_at);

            return [
                'id' => $w->id, 'tipo' => 'hecho', 'title' => $w->name ?: ($w->routine?->name ?? 'Entreno'),
                'fecha' => $l->toDateString(), 'hora' => $l->format('H:i'), 'minutos' => $w->finished_at ? $w->minutos() : null,
                'url' => "/app/gym/entrenos/{$w->id}",
            ];
        })->values()->all();
        $hechosPorDia = $entrenos->groupBy(fn ($w) => Zona::local($w->started_at)->toDateString());
        $hoy = Zona::ahora()->toDateString();
        $rutinas = $user->routines()->get()->filter(fn ($r) => $r->days);
        for ($d = Carbon::parse(max($desde, $hoy)); $d->toDateString() <= $hasta; $d->addDay()) {
            $f = $d->toDateString();
            foreach ($rutinas as $r) {
                if (! $r->tocaEl($d->dayOfWeekIso)) {
                    continue;
                }
                // Si ya entrenó ese día con esa rutina, no se muestra como pendiente
                if (($hechosPorDia[$f] ?? collect())->contains('routine_id', $r->id)) {
                    continue;
                }
                $gym[] = ['id' => $r->id, 'tipo' => 'plan', 'title' => $r->name, 'fecha' => $f, 'hora' => $r->hora, 'url' => "/app/gym/rutinas/{$r->id}"];
            }
        }

        // Deporte: sesiones hechas y agendadas
        $catalogo = Deportes::deportes($user);
        $deporte = $user->sportSessions()->whereBetween('date', [$desde, $hasta])->orderBy('time')->get()->map(fn ($s) => [
            'id' => $s->id, 'title' => $s->title ?: (($catalogo[$s->sport]['nombre'] ?? 'Deporte').($s->is_match && $s->opponent ? ' vs '.$s->opponent : '')),
            'deporte' => $catalogo[$s->sport]['nombre'] ?? 'Deporte', 'fecha' => $s->date->toDateString(), 'hora' => $s->time,
            'plan' => $s->planned, 'partido' => $s->is_match, 'resultado' => $s->resultado(),
            'marcador' => $s->score_for !== null && $s->score_against !== null ? "{$s->score_for} – {$s->score_against}" : null,
            'duracion' => $s->duration_seconds ? Deportes::duracion($s->duration_seconds) : null,
            'distancia' => $s->distance_m ? Deportes::distancia($s->distance_m, $catalogo[$s->sport]['medida'] ?? null) : null,
            'calorias' => $s->calories,
        ])->values();

        // Dinero: pagos e ingresos fijos en las fechas que tocan
        $moneda = $user->money_currency ?: 'COP';
        $pagos = [];
        foreach ($user->recurringPayments()->where('next_date', '<=', $hasta)->get() as $f) {
            foreach ($f->ocurrencias($desde, $hasta) as $fecha) {
                $pagos[] = ['id' => $f->id, 'title' => $f->name, 'fecha' => $fecha, 'tipo' => $f->type, 'monto' => Dinero::formato($f->amount, $moneda), 'auto' => $f->auto];
            }
        }

        return response()->json(['eventos' => $eventos, 'recordatorios' => $recordatorios, 'gym' => $gym, 'deporte' => $deporte, 'pagos' => $pagos]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->events()->count() >= Event::MAXIMO, 422, 'Llegaste al máximo de eventos.');
        $e = $user->events()->create($this->validar($request));

        return response()->json($e->json(), 201);
    }

    public function update(Request $request, Event $evento): JsonResponse
    {
        abort_unless($evento->user_id === $request->user()->id, 404);
        $datos = $this->validar($request);
        // Si cambió cuándo empieza o el aviso, se puede volver a avisar
        $evento->fill($datos);
        if ($evento->isDirty(['start_date', 'start_time', 'all_day', 'remind_minutes', 'repeat'])) {
            $evento->notified_for = null;
        }
        $evento->save();

        return response()->json($evento->json());
    }

    public function destroy(Request $request, Event $evento): JsonResponse
    {
        abort_unless($evento->user_id === $request->user()->id, 404);
        $evento->delete();

        return response()->json(['ok' => true]);
    }

    /** Avisos de las próximas horas, para que la app abierta suene a tiempo (alarma.js). */
    public function alarmas(Request $request): JsonResponse
    {
        $ahora = now();
        $hoy = Zona::ahora();
        $desde = $hoy->copy()->subDay()->toDateString();
        $hasta = $hoy->copy()->addDays(2)->toDateString();
        $lista = [];
        $request->user()->events()->whereNotNull('remind_minutes')->where('start_date', '<=', $hasta)
            ->where(fn ($q) => $q->whereNotNull('repeat')->orWhere('start_date', '>=', $desde))
            ->get()
            ->each(function (Event $e) use ($desde, $hasta, $ahora, &$lista) {
                foreach ($e->ocurrencias($desde, $hasta) as $f) {
                    $m = $e->momentoAviso($f);
                    if ($f < $e->start_date->toDateString() || ! $m || $m->lt($ahora->copy()->subHours(2)) || $m->gt($ahora->copy()->addHours(30))) {
                        continue;
                    }
                    $lista[] = [
                        'clave' => "ev-{$e->id}-{$f}", 'title' => $e->title, 'body' => $e->textoAviso($f),
                        'cuando' => $m->toIso8601String(), 'alarma' => $e->alarm, 'importante' => $e->important,
                    ];
                }
            });

        // Partidos y sesiones de deporte agendados con aviso
        $request->user()->sportSessions()->where('planned', true)->whereNotNull('remind_minutes')
            ->whereBetween('date', [$desde, $hasta])->get()
            ->each(function ($s) use ($ahora, &$lista) {
                $m = $s->momentoAviso();
                if (! $m || $m->lt($ahora->copy()->subHours(2)) || $m->gt($ahora->copy()->addHours(30))) {
                    return;
                }
                $a = \App\Console\Commands\AvisarDeporte::aviso($s);
                $lista[] = ['clave' => $a['tag'], 'title' => $a['title'], 'body' => $a['body'], 'cuando' => $m->toIso8601String(), 'alarma' => true, 'importante' => false];
            });

        return response()->json($lista);
    }

    private function validar(Request $request): array
    {
        $v = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', Rule::in(array_keys(TaskList::COLORES))],
            'todo_dia' => ['boolean'],
            'inicio' => ['required', 'date_format:Y-m-d'],
            'fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'hora' => ['nullable', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'date_format:H:i'],
            'repeat' => ['nullable', Rule::in(array_keys(Task::REPETIR))],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'aviso' => ['nullable', 'integer', Rule::in(array_keys(Event::AVISOS))],
            'alarma' => ['boolean'],
            'importante' => ['boolean'],
        ], [
            'title.required' => 'Ponle un nombre al evento.',
            'fin.after_or_equal' => 'El evento no puede terminar antes de empezar.',
            'hasta.after_or_equal' => 'La repetición no puede terminar antes de que empiece el evento.',
        ]);

        // Sin hora de inicio = de todo el día
        $todoDia = ($v['todo_dia'] ?? false) || empty($v['hora']);
        $fin = $v['fin'] ?? $v['inicio'];
        $horaFin = $todoDia ? null : ($v['hora_fin'] ?? null);
        if ($horaFin && $fin === $v['inicio'] && $horaFin <= $v['hora']) {
            throw ValidationException::withMessages(['hora_fin' => 'La hora de fin tiene que ser después de la de inicio.']);
        }

        return [
            'title' => trim($v['title']),
            'notes' => isset($v['notes']) && trim($v['notes']) !== '' ? trim($v['notes']) : null,
            'location' => isset($v['location']) && trim($v['location']) !== '' ? trim($v['location']) : null,
            'color' => $v['color'] ?? 'indigo',
            'all_day' => $todoDia,
            'start_date' => $v['inicio'],
            'start_time' => $todoDia ? null : $v['hora'],
            'end_date' => $fin,
            'end_time' => $horaFin,
            'repeat' => $v['repeat'] ?? null,
            'repeat_until' => ! empty($v['repeat']) ? ($v['hasta'] ?? null) : null,
            'remind_minutes' => $v['aviso'] ?? null,
            'alarm' => $v['alarma'] ?? true,
            'important' => $v['importante'] ?? false,
            'timezone' => Zona::actual(),
        ];
    }
}
