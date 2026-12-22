<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Workout;
use App\Support\Zona;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descargar los datos del gym en CSV, listos para Excel o Google Sheets en español:
 * separador ";", decimales con coma y BOM para que se vean bien las tildes.
 */
class ExportController extends Controller
{
    /** Una fila por serie hecha de cada entreno terminado. */
    public function series(Request $request): StreamedResponse
    {
        $user = $request->user();

        return $this->csv('series', [
            'Fecha', 'Hora', 'Entreno', 'Rutina', 'Duración (min)', 'Ejercicio', 'Músculo', 'Orden', 'Superserie',
            'Serie', 'Tipo', 'Peso (kg)', 'Reps', 'RIR', 'Volumen (kg)', 'Nota del ejercicio', 'Nota del entreno',
        ], function ($escribir) use ($user) {
            $user->workouts()->whereNotNull('finished_at')->orderBy('started_at')
                ->with(['sets' => fn ($q) => $q->where('done', true), 'sets.exercise', 'routine'])
                ->chunk(100, function ($entrenos) use ($escribir) {
                    foreach ($entrenos as $w) {
                        $this->entreno($w, $escribir);
                    }
                });
        });
    }

    /** Peso corporal: un registro por día. */
    public function peso(Request $request): StreamedResponse
    {
        $user = $request->user();

        return $this->csv('peso', ['Fecha', 'Peso (kg)'], function ($escribir) use ($user) {
            foreach ($user->bodyWeights()->orderBy('date')->cursor() as $r) {
                $escribir([substr($r->date, 0, 10), $this->num($r->weight)]);
            }
        });
    }

    private function entreno(Workout $w, callable $escribir): void
    {
        $inicio = Zona::local($w->started_at);
        $etiquetas = $w->etiquetasSuperserie();
        $orden = array_flip(array_keys($etiquetas)); // posición → 1, 2, 3… en el orden del entreno

        foreach ($w->sets->groupBy('position') as $pos => $series) {
            $n = 0;
            $c = 0;
            foreach ($series as $s) {
                $escribir([
                    $inicio->format('Y-m-d'),
                    $inicio->format('H:i'),
                    $w->name,
                    $w->routine?->name ?? '',
                    $w->minutos(),
                    $s->exercise->name,
                    Exercise::MUSCULOS[$s->exercise->muscle] ?? 'Otro',
                    ($orden[(int) $pos] ?? 0) + 1,
                    $etiquetas[(int) $pos] ?? '',
                    $s->warmup ? 'C'.(++$c) : ++$n,
                    $s->warmup ? 'Calentamiento' : 'Trabajo',
                    $s->weight === null ? '' : $this->num($s->weight),
                    $s->reps ?? '',
                    $s->rir === null ? '' : ($s->rir >= 5 ? '5+' : $s->rir),
                    $s->warmup ? '' : $this->num((float) $s->weight * (int) $s->reps),
                    $w->notaDe((int) $pos) ?? '',
                    $w->note ?? '',
                ]);
            }
        }
    }

    private function csv(string $que, array $titulos, callable $filas): StreamedResponse
    {
        $nombre = "midnight-rise-{$que}-".Zona::ahora()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($titulos, $filas) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}"); // BOM: Excel lee bien las tildes
            $escribir = fn (array $fila) => fputcsv($f, array_map($this->celda(...), $fila), ';', '"', '');
            $escribir($titulos);
            $filas($escribir);
            fclose($f);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Texto que empieza como fórmula (=, +, -, @) se marca como texto para que Excel no lo ejecute. */
    private function celda($v): string
    {
        $v = str_replace(["\r\n", "\r"], "\n", (string) $v);

        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t"], true) && ! is_numeric(str_replace(',', '.', $v))
            ? "'".$v
            : $v;
    }

    private function num(float $n): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
    }
}
