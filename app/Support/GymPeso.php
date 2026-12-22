<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Peso corporal: tendencia (promedio de 7 días, porque el peso diario sube y baja con el
 * agua y la comida) y ritmo por semana (recta que mejor encaja en las últimas 4 semanas).
 */
class GymPeso
{
    /**
     * @return Collection<int, array{fecha: string, peso: float, tendencia: float}>
     */
    public static function registros(User $user, ?string $desde = null): Collection
    {
        $todos = $user->bodyWeights()->orderBy('date')->get(['id', 'date', 'weight'])
            ->map(fn ($r) => ['id' => $r->id, 'fecha' => substr($r->date, 0, 10), 'peso' => (float) $r->weight])
            ->values();

        // Tendencia: promedio de lo anotado en los 7 días que terminan en esa fecha
        $conTendencia = $todos->map(function ($r) use ($todos) {
            $desde7 = Carbon::parse($r['fecha'])->subDays(6)->format('Y-m-d');
            $r['tendencia'] = round($todos->filter(fn ($x) => $x['fecha'] >= $desde7 && $x['fecha'] <= $r['fecha'])->avg('peso'), 2);

            return $r;
        });

        return $desde ? $conTendencia->filter(fn ($r) => $r['fecha'] >= $desde)->values() : $conTendencia;
    }

    /**
     * Kg por semana en las últimas 4 semanas (null si hay muy pocos datos: 3 registros
     * repartidos en al menos 10 días).
     */
    public static function ritmo(Collection $registros, Carbon $hoy): ?float
    {
        $desde = $hoy->copy()->subDays(28)->format('Y-m-d');
        $ult = $registros->filter(fn ($r) => $r['fecha'] >= $desde)->values();
        if ($ult->count() < 3) {
            return null;
        }
        $x = $ult->map(fn ($r) => Carbon::parse($desde)->diffInDays(Carbon::parse($r['fecha'])));
        if ($x->max() - $x->min() < 10) {
            return null;
        }
        $y = $ult->pluck('peso');
        $mx = $x->avg();
        $my = $y->avg();
        $num = 0;
        $den = 0;
        foreach ($x as $i => $xi) {
            $num += ($xi - $mx) * ($y[$i] - $my);
            $den += ($xi - $mx) ** 2;
        }

        return $den ? round($num / $den * 7, 2) : null;
    }

    /** Qué significa ese ritmo (en % del peso por semana). */
    public static function consejo(?float $ritmo, ?float $peso): ?array
    {
        if ($ritmo === null || ! $peso) {
            return null;
        }
        $pct = $ritmo / $peso * 100;

        return match (true) {
            $pct < -1 => ['nivel' => 'alto', 'texto' => 'Estás bajando más de 1 % de tu peso por semana. A ese ritmo es fácil perder músculo y fuerza: para bajar grasa, lo ideal es entre 0,5 y 1 % por semana.'],
            $pct < -0.25 => ['nivel' => 'bien', 'texto' => 'Bajando a buen ritmo: entre 0,25 y 1 % por semana se pierde sobre todo grasa, sobre todo si sigues entrenando pesado.'],
            $pct <= 0.25 => ['nivel' => 'bien', 'texto' => 'Tu peso está estable.'],
            $pct <= 0.5 => ['nivel' => 'bien', 'texto' => 'Subiendo despacio: hasta 0,5 % por semana es buen ritmo para ganar músculo con poca grasa.'],
            default => ['nivel' => 'medio', 'texto' => 'Estás subiendo más de 0,5 % de tu peso por semana. A ese ritmo suele ser más grasa que músculo: si buscas ganar músculo, come un poco menos.'],
        };
    }

    /** Puntos para la gráfica (x según la fecha, no según el orden). */
    public static function grafica(Collection $registros): ?array
    {
        if ($registros->count() < 2) {
            return null;
        }
        $valores = $registros->pluck('peso')->merge($registros->pluck('tendencia'));
        $min = $valores->min();
        $max = $valores->max();
        $margen = max(($max - $min) * .15, 0.5);
        [$abajo, $arriba] = [$min - $margen, $max + $margen];
        $ancho = 600;
        $alto = 220;
        $t0 = Carbon::parse($registros->first()['fecha']);
        $dias = max(1, $t0->diffInDays(Carbon::parse($registros->last()['fecha'])));

        $xy = fn ($fecha, $v) => [
            round(16 + $t0->diffInDays(Carbon::parse($fecha)) / $dias * ($ancho - 32), 1),
            round($alto - 18 - (($v - $abajo) / ($arriba - $abajo)) * ($alto - 36), 1),
        ];

        $puntos = $registros->map(function ($r) use ($xy) {
            [$x, $y] = $xy($r['fecha'], $r['peso']);

            return ['x' => $x, 'y' => $y, 'peso' => $r['peso'], 'fecha' => Carbon::parse($r['fecha'])->locale('es')->translatedFormat('j M')];
        });
        $tendencia = $registros->map(fn ($r) => implode(',', $xy($r['fecha'], $r['tendencia'])))->implode(' ');

        return [
            'puntos' => $puntos,
            'tendencia' => $tendencia,
            'area' => "16,{$alto} {$tendencia} ".($ancho - 16).",{$alto}",
            'min' => $min,
            'max' => $max,
        ];
    }
}
