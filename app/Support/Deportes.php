<?php

namespace App\Support;

use App\Models\SportSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Catálogo de deportes, mejores marcas y números de la semana.
 *
 * Tipos de deporte:
 * - distancia: tiempo + distancia (ritmo por km, por 100 m en natación o velocidad en bici)
 * - equipo:    partidos y entrenos (marcador, goles, asistencias, minutos, posición)
 * - generico:  tiempo y notas
 */
class Deportes
{
    /** clave => [nombre, tipo, icono, medida] (medida: ritmo | ritmo100 | velocidad | null) */
    public const CATALOGO = [
        'correr' => ['Correr', 'distancia', 'correr', 'ritmo'],
        'caminar' => ['Caminar', 'distancia', 'caminar', 'ritmo'],
        'bici' => ['Bici', 'distancia', 'bici', 'velocidad'],
        'natacion' => ['Natación', 'distancia', 'nadar', 'ritmo100'],
        'futbol' => ['Fútbol', 'equipo', 'balon', null],
        'baloncesto' => ['Baloncesto', 'equipo', 'balon', null],
        'voleibol' => ['Voleibol', 'equipo', 'balon', null],
        'tenis' => ['Tenis', 'generico', 'raqueta', null],
        'boxeo' => ['Boxeo', 'generico', 'guante', null],
        'artes' => ['Artes marciales', 'generico', 'guante', null],
        'yoga' => ['Yoga', 'generico', 'hoja', null],
        'otro' => ['Otro', 'generico', 'rayo', null],
    ];

    public const TIPOS = ['distancia' => 'Distancia y tiempo', 'equipo' => 'Deporte de equipo', 'generico' => 'Tiempo y notas'];

    /** Distancias clásicas de carrera (metros => nombre) para "Mejor 5 km", etc. */
    public const DISTANCIAS = [5000 => '5 km', 10000 => '10 km', 21097 => 'Media maratón', 42195 => 'Maratón'];

    /** Todos los deportes de la persona: los de la app + los propios. */
    public static function deportes(User $user): array
    {
        $lista = [];
        foreach (self::CATALOGO as $k => [$nombre, $tipo, $icono, $medida]) {
            $lista[$k] = ['clave' => $k, 'nombre' => $nombre, 'tipo' => $tipo, 'icono' => $icono, 'medida' => $medida, 'propio' => false];
        }
        foreach ($user->userSports()->orderBy('name')->get() as $s) {
            $lista["u{$s->id}"] = [
                'clave' => "u{$s->id}", 'nombre' => $s->name, 'tipo' => $s->kind, 'propio' => true,
                'icono' => ['distancia' => 'correr', 'equipo' => 'balon', 'generico' => 'rayo'][$s->kind] ?? 'rayo',
                'medida' => $s->kind === 'distancia' ? 'ritmo' : null,
            ];
        }

        return $lista;
    }

    /** Las sesiones hechas (no las agendadas). */
    private static function hechas(User $user): Collection
    {
        return $user->sportSessions()->where('planned', false)->orderBy('date')->orderBy('id')->get();
    }

    /**
     * Mejores marcas, calculadas con todas las sesiones hechas.
     *
     * @return list<array{clave: string, sport: string, titulo: string, valor: string, sesion: int, fecha: string}>
     */
    public static function marcas(User $user, ?Collection $sesiones = null): array
    {
        $sesiones ??= self::hechas($user);
        $deportes = self::deportes($user);
        $marcas = [];
        $poner = function (string $clave, SportSession $s, string $titulo, string $valor) use (&$marcas) {
            $marcas[$clave] = ['clave' => $clave, 'sport' => $s->sport, 'titulo' => $titulo, 'valor' => $valor, 'sesion' => $s->id, 'fecha' => $s->date->toDateString()];
        };
        // El mejor de una lista (el primero que lo logra se queda la marca si hay empate)
        $mejor = fn (Collection $l, callable $valor, bool $menor = false) => $l->reduce(function ($m, $s) use ($valor, $menor) {
            if (! $m) {
                return $s;
            }

            return ($menor ? $valor($s) < $valor($m) : $valor($s) > $valor($m)) ? $s : $m;
        });

        foreach ($sesiones->groupBy('sport') as $sport => $lista) {
            $d = $deportes[$sport] ?? null;
            if (! $d) {
                continue;
            }
            $nombre = $d['nombre'];

            $conTiempo = $lista->filter(fn ($s) => $s->duration_seconds > 0);
            if ($s = $mejor($conTiempo, fn ($s) => $s->duration_seconds)) {
                $poner("{$sport}-duracion", $s, "{$nombre}: sesión más larga", self::duracion($s->duration_seconds));
            }

            if ($d['tipo'] === 'distancia') {
                $conDist = $lista->filter(fn ($s) => $s->distance_m > 0);
                if ($s = $mejor($conDist, fn ($s) => $s->distance_m)) {
                    $poner("{$sport}-distancia", $s, "{$nombre}: más distancia", self::distancia($s->distance_m, $d['medida']));
                }
                $minimo = $d['medida'] === 'ritmo100' ? 400 : ($d['medida'] === 'velocidad' ? 5000 : 1000);
                $validas = $conDist->filter(fn ($s) => $s->duration_seconds > 0 && $s->distance_m >= $minimo);
                if ($s = $mejor($validas, fn ($s) => $s->duration_seconds / $s->distance_m, true)) {
                    $poner("{$sport}-ritmo", $s, $d['medida'] === 'velocidad' ? "{$nombre}: más rápido" : "{$nombre}: mejor ritmo", self::ritmo($s->duration_seconds, $s->distance_m, $d['medida']));
                }
                if ($sport === 'correr') {
                    foreach (self::DISTANCIAS as $m => $n) {
                        // Cuenta una carrera de esa distancia (hasta un 10 % más larga)
                        $en = $validas->filter(fn ($s) => $s->distance_m >= $m && $s->distance_m <= $m * 1.1);
                        if ($s = $mejor($en, fn ($s) => $s->duration_seconds, true)) {
                            $poner("correr-{$m}", $s, "Mejor {$n}", self::duracion($s->duration_seconds));
                        }
                    }
                }
            }

            if ($d['tipo'] === 'equipo') {
                if (($s = $mejor($lista->filter(fn ($s) => $s->goals > 0), fn ($s) => $s->goals))) {
                    $poner("{$sport}-goles", $s, "{$nombre}: más goles en un día", $s->goals.' '.($s->goals === 1 ? 'gol' : 'goles'));
                }
                if (($s = $mejor($lista->filter(fn ($s) => $s->assists > 0), fn ($s) => $s->assists))) {
                    $poner("{$sport}-asistencias", $s, "{$nombre}: más asistencias", $s->assists.' '.($s->assists === 1 ? 'asistencia' : 'asistencias'));
                }
                $ganados = $lista->filter(fn ($s) => $s->resultado() === 'ganado');
                if (($s = $mejor($ganados, fn ($s) => $s->score_for - $s->score_against))) {
                    $poner("{$sport}-goleada", $s, "{$nombre}: mayor victoria", "{$s->score_for} – {$s->score_against}");
                }
            }
        }

        return array_values($marcas);
    }

    /**
     * Las marcas que esta sesión acaba de romper (para celebrarlas).
     *
     * @param  list<array>  $antes
     * @return list<array>
     */
    public static function nuevas(array $antes, array $despues, int $sesionId): array
    {
        $previas = collect($antes)->keyBy('clave');

        return collect($despues)
            ->filter(fn ($m) => $m['sesion'] === $sesionId && ($previas[$m['clave']]['sesion'] ?? null) !== $sesionId)
            ->values()->all();
    }

    /**
     * Números de las últimas semanas (de lunes a domingo, en la zona del usuario), de la más vieja a la actual.
     *
     * @return list<array{inicio: string, sesiones: int, segundos: int, metros: int}>
     */
    public static function semanas(User $user, int $cuantas = 8): array
    {
        $lunes = Zona::ahora()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $desde = $lunes->copy()->subWeeks($cuantas - 1);
        $sesiones = $user->sportSessions()->where('planned', false)->where('date', '>=', $desde->toDateString())->get();
        $semanas = [];
        for ($i = 0; $i < $cuantas; $i++) {
            $ini = $desde->copy()->addWeeks($i);
            $fin = $ini->copy()->addDays(6)->toDateString();
            $en = $sesiones->filter(fn ($s) => $s->date->toDateString() >= $ini->toDateString() && $s->date->toDateString() <= $fin);
            $semanas[] = [
                'inicio' => $ini->toDateString(),
                'sesiones' => $en->count(),
                'segundos' => (int) $en->sum('duration_seconds'),
                'metros' => (int) $en->sum('distance_m'),
                'por_deporte' => $en->groupBy('sport')->map(fn ($l) => ['sesiones' => $l->count(), 'segundos' => (int) $l->sum('duration_seconds'), 'metros' => (int) $l->sum('distance_m')])->all(),
            ];
        }

        return $semanas;
    }

    /** Metas con lo que lleva esta semana. */
    public static function metas(User $user, array $semanas): array
    {
        $actual = end($semanas) ?: ['sesiones' => 0, 'segundos' => 0, 'metros' => 0, 'por_deporte' => []];

        return $user->sportGoals()->orderBy('id')->get()->map(function ($g) use ($actual) {
            $base = $g->sport ? ($actual['por_deporte'][$g->sport] ?? ['sesiones' => 0, 'segundos' => 0, 'metros' => 0]) : $actual;
            $lleva = match ($g->metric) {
                'sesiones' => $base['sesiones'],
                'minutos' => intdiv($base['segundos'], 60),
                'km' => round($base['metros'] / 1000, 1),
            };

            return ['id' => $g->id, 'metrica' => $g->metric, 'sport' => $g->sport, 'meta' => $g->target, 'lleva' => $lleva];
        })->all();
    }

    // ---------- Textos ----------

    public static function duracion(int $s): string
    {
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        $seg = $s % 60;

        return $h ? sprintf('%d:%02d:%02d', $h, $m, $seg) : sprintf('%d:%02d', $m, $seg);
    }

    public static function distancia(int $m, ?string $medida = null): string
    {
        if ($medida === 'ritmo100' || $m < 1000) {
            return number_format($m, 0, ',', '.').' m';
        }

        return rtrim(rtrim(number_format($m / 1000, 2, ',', ''), '0'), ',').' km';
    }

    public static function ritmo(int $s, int $m, ?string $medida): string
    {
        return match ($medida) {
            'velocidad' => number_format($m / 1000 / ($s / 3600), 1, ',', '').' km/h',
            'ritmo100' => self::duracion((int) round($s / ($m / 100))).' /100 m',
            default => self::duracion((int) round($s / ($m / 1000))).' /km',
        };
    }
}
