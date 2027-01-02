<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Lo que pasa cada día, de todos los módulos. Lo usan el calendario y el inicio. */
class Calendario
{
    /**
     * Todo lo que hay entre dos días (AAAA-MM-DD, incluidos), en la hora del usuario.
     *
     * @return array{eventos: list<array>, recordatorios: iterable<array>, gym: list<array>, deporte: iterable<array>, pagos: list<array>}
     */
    public static function rango(User $user, string $desde, string $hasta): array
    {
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
        $rutinas = $user->rutinasActivas()->get()->filter(fn ($r) => $r->days);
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

        return ['eventos' => $eventos, 'recordatorios' => $recordatorios, 'gym' => $gym, 'deporte' => $deporte, 'pagos' => $pagos];
    }
}
