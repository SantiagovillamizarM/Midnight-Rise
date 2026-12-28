<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** El inicio: lo que hay hoy (de todos los módulos, por hora) y el estado de cada módulo. */
class Inicio
{
    public const LILA = '#9aa6ff';

    public const VERDE = '#7fe0a8';

    public const NARANJA = '#ffa26b';

    public const DORADO = '#f5c46b';

    /** Recordatorios sin fecha que se muestran (los demás, en su módulo). */
    public const SIN_FECHA = 3;

    /**
     * La agenda de hoy: lo atrasado, lo que tiene hora (en orden), lo de todo el día, los próximos recordatorios y algunos sin fecha.
     * Cada fila: tipo, id, titulo, detalle, hora ("15:00" o null), fin, color, icono, url, hecho y, en los recordatorios, lo que hace falta para marcarlos.
     *
     * @return array{atrasados: Collection, con_hora: Collection, sin_hora: Collection, proximos: Collection, sin_fecha: Collection, sin_fecha_mas: int}
     */
    public static function agenda(User $user): array
    {
        $hoy = Zona::ahora()->toDateString();
        $r = Calendario::rango($user, $hoy, $hoy);
        $filas = collect();

        foreach ($r['eventos'] as $e) {
            $empiezaHoy = $e['fecha'] === $hoy && $e['hora'];
            $filas->push(self::fila('evento', $e['id'], $e['title'], [
                'detalle' => collect([$empiezaHoy && $e['hora_fin'] && $e['fecha_fin'] === $hoy ? 'Hasta las '.Event::hora12($e['hora_fin']) : null, $e['location']])->filter()->implode(' · '),
                'hora' => $empiezaHoy ? $e['hora'] : null,
                'fin' => $empiezaHoy && $e['fecha_fin'] === $hoy ? $e['hora_fin'] : null,
                'color' => TaskList::COLORES[$e['color']] ?? self::LILA, 'icono' => 'calendario', 'url' => '/app/calendario',
            ]));
        }
        foreach ($r['gym'] as $g) {
            $filas->push(self::fila('gym', $g['id'], $g['title'], [
                'detalle' => $g['tipo'] === 'plan' ? 'Entreno de hoy' : ($g['minutos'] === null ? 'En curso' : $g['minutos'].' min de entreno'),
                'hora' => $g['hora'], 'color' => self::VERDE, 'icono' => 'pesa', 'url' => $g['tipo'] === 'plan' ? '/app/gym' : $g['url'],
                'hecho' => $g['tipo'] === 'hecho' && $g['minutos'] !== null,
                'en_curso' => $g['tipo'] === 'hecho' && $g['minutos'] === null,
            ]));
        }
        foreach ($r['deporte'] as $d) {
            $filas->push(self::fila('deporte', $d['id'], $d['title'], [
                'detalle' => collect([$d['marcador'], $d['distancia'], $d['duracion']])->filter()->implode(' · ') ?: $d['deporte'],
                'hora' => $d['hora'], 'color' => self::NARANJA, 'icono' => 'rayo', 'url' => '/app/deporte', 'hecho' => ! $d['plan'],
            ]));
        }
        foreach ($r['pagos'] as $p) {
            $filas->push(self::fila('pago', $p['id'], $p['title'], [
                'detalle' => ($p['tipo'] === 'ingreso' ? 'Te entran ' : 'Toca pagar ').$p['monto'],
                'color' => self::DORADO, 'icono' => 'moneda', 'url' => '/app/dinero',
            ]));
        }

        $tareas = $user->tasks()->where('done', false)->orderBy('due_at')->orderByDesc('important')->latest()->get();
        $hechasHoy = $user->tasks()->where('done', true)->whereNotNull('due_at')->where('done_at', '>=', now()->subDays(2))->get();
        $diaDe = fn (Task $t) => $t->vence()?->toDateString();
        foreach ($tareas->concat($hechasHoy)->filter(fn ($t) => $diaDe($t) === $hoy) as $t) {
            $filas->push(self::recordatorio($t));
        }
        $sinFecha = $tareas->whereNull('due_at')->sortByDesc('important')->values();

        return [
            'atrasados' => $tareas->filter(fn ($t) => $t->due_at && $diaDe($t) < $hoy)->sortByDesc('important')->map(fn ($t) => self::recordatorio($t))->values(),
            'con_hora' => $filas->whereNotNull('hora')->sortBy('hora')->values(),
            'sin_hora' => $filas->whereNull('hora')->sortBy('hecho')->values(),
            'proximos' => $tareas->filter(fn ($t) => $t->due_at && $diaDe($t) > $hoy)->take(3)->map(fn ($t) => self::recordatorio($t))->values(),
            'sin_fecha' => $sinFecha->take(self::SIN_FECHA)->map(fn ($t) => self::recordatorio($t)),
            'sin_fecha_mas' => max(0, $sinFecha->count() - self::SIN_FECHA),
        ];
    }

    private static function fila(string $tipo, int $id, string $titulo, array $x): array
    {
        return $x + ['tipo' => $tipo, 'id' => $id, 'titulo' => $titulo, 'detalle' => '', 'hora' => null, 'fin' => null, 'hecho' => false, 'en_curso' => false, 'importante' => false, 'fecha' => null, 'repite' => false];
    }

    public static function recordatorio(Task $t): array
    {
        $v = $t->vence();
        $hoy = $v && $v->toDateString() === Zona::ahora()->toDateString();

        return self::fila('recordatorio', $t->id, $t->title, [
            'detalle' => collect([$v && ! $hoy ? $t->cuando() : null, $t->repeat ? Task::REPETIR[$t->repeat] : null])->filter()->implode(' · '),
            'hora' => $hoy && ! $t->all_day ? $v->format('H:i') : null,
            'color' => $t->important ? self::DORADO : self::LILA, 'icono' => 'check', 'url' => '/app/recordatorios',
            'hecho' => $t->done, 'importante' => $t->important,
            // Para deshacer uno que se repite (al completarlo pasa a la próxima fecha)
            'fecha' => $v?->toDateString(), 'hora_real' => $v && ! $t->all_day ? $v->format('H:i') : null, 'repite' => (bool) $t->repeat && $v,
        ]);
    }

    /**
     * Puntos del arco del día: lo que cae en la misma hora se junta en uno solo.
     *
     * @return list<array{min: int, color: string, n: int, titulo: string}>
     */
    public static function puntos(Collection $conHora): array
    {
        $puntos = [];
        foreach ($conHora as $f) {
            [$h, $m] = array_map('intval', explode(':', $f['hora']));
            $min = $h * 60 + $m;
            $u = count($puntos) - 1;
            if ($u >= 0 && $min - $puntos[$u]['min'] < 50) {
                $puntos[$u]['n']++;
                $puntos[$u]['titulo'] .= ', '.$f['titulo'];

                continue;
            }
            $puntos[] = ['min' => $min, 'color' => $f['color'], 'n' => 1, 'titulo' => Event::hora12($f['hora']).' · '.$f['titulo']];
        }

        return $puntos;
    }

    /** Dónde queda un minuto del día en el arco, en % del ancho y del alto (la misma cuenta la hace inicio.js). */
    public static function enArco(float $min): array
    {
        $t = max(0, min(1, $min / 1440));

        return [round(3 + $t * 94, 2), round(96 - (sin(M_PI * $t) ** .55) * 88, 2)];
    }

    /** El trazo del arco, en un lienzo de 100 × 100. */
    public static function trazo(): string
    {
        return 'M'.collect([0, 1, 3, 6, 10, 15, 22, ...range(30, 1410, 15), 1418, 1425, 1430, 1434, 1437, 1439, 1440])->map(fn ($m) => implode(' ', self::enArco($m)))->implode('L');
    }

    // ---------- Tarjetas ----------

    public static function gym(User $user): array
    {
        $ahora = Zona::ahora();
        $lunes = $ahora->copy()->startOfWeek(Carbon::MONDAY);
        $hoyToca = $user->routines()->with('exercises')->orderBy('name')->get()->first(fn ($r) => $r->tocaEl($ahora->dayOfWeekIso));

        return [
            'perfil' => GymPerfil::completo($user),
            'en_curso' => $user->workouts()->whereNull('finished_at')->latest('started_at')->first(),
            'rutina' => $hoyToca,
            'rutinas' => $user->routines()->exists(),
            'racha' => GymRacha::calcular($user),
            'dias' => GymRacha::dias($user, $lunes)->map(fn ($d) => Carbon::parse($d)->dayOfWeekIso)->all(),
            'hoy' => $ahora->dayOfWeekIso,
        ];
    }

    public static function comida(User $user): array
    {
        $hoy = Zona::ahora()->toDateString();

        return [
            'lista' => $user->nut_setup_at !== null,
            'meta' => Comidas::meta($user),
            'totales' => Comidas::totales($user->foodEntries()->whereDate('date', $hoy)->get()),
            'agua' => (int) ($user->waterDays()->whereDate('date', $hoy)->value('glasses') ?? 0),
            'fecha' => $hoy,
        ];
    }

    public static function dinero(User $user): array
    {
        $ahora = Zona::ahora();
        $mes = Dinero::mes($user, $ahora->format('Y-m'), $ahora->toDateString());
        $moneda = $user->money_currency ?: 'COP';
        $dias = array_slice($mes['dias'], 0, $ahora->day);
        $fijo = $user->recurringPayments()->where('type', 'gasto')->where('next_date', '>=', $ahora->toDateString())->orderBy('next_date')->first();
        $faltan = $fijo ? (int) Carbon::parse($ahora->toDateString())->diffInDays($fijo->next_date) : null;

        return [
            'usa' => $user->moneyTransactions()->exists(),
            'mes' => Dinero::formato($mes['gastos'], $moneda),
            'hoy' => Dinero::formato(end($dias) ?: 0, $moneda),
            'dias' => $dias,
            'proximo' => $fijo ? [
                'nombre' => $fijo->name, 'monto' => Dinero::formato($fijo->amount, $moneda),
                'cuando' => match (true) {
                    $faltan === 0 => 'hoy',
                    $faltan === 1 => 'mañana',
                    $faltan < 15 => "en {$faltan} días",
                    default => 'el '.$fijo->next_date->locale('es')->translatedFormat('j \d\e F'),
                },
            ] : null,
        ];
    }

    public static function deporte(User $user): array
    {
        $semanas = Deportes::semanas($user, 6);
        $proxima = $user->sportSessions()->where('planned', true)->where('date', '>=', Zona::ahora()->toDateString())->orderBy('date')->orderBy('time')->first();

        return [
            'usa' => $user->sportSessions()->exists(),
            'semana' => end($semanas),
            'semanas' => $semanas,
            'proxima' => $proxima ? ($proxima->title ?: (Deportes::deportes($user)[$proxima->sport]['nombre'] ?? 'Deporte'))
                .' · '.$proxima->date->locale('es')->translatedFormat('D j M') : null,
        ];
    }
}
