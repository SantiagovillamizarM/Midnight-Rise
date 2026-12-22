<?php

namespace App\Http\Controllers\Gym;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Workout;
use App\Models\WorkoutSet;
use App\Support\Zona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Corregir un entreno ya terminado: nombre, fecha y hora, duración, ejercicios y series.
 * Las alertas que salieron al entrenar no se vuelven a calcular.
 */
class WorkoutEditController extends Controller
{
    public function edit(Request $request, Workout $workout): View|RedirectResponse
    {
        $this->esSuyo($request, $workout);
        if ($workout->enCurso()) {
            return redirect('/app/gym/en-vivo');
        }

        $workout->load('sets.exercise');
        $inicio = Zona::local($workout->started_at);

        return view('app.gym.editar', [
            'actual' => 'gym',
            'entreno' => $workout,
            'fecha' => $inicio->format('Y-m-d'),
            'hora' => $inicio->format('H:i'),
            'duracion' => max(1, $workout->minutos()),
            'hoy' => Zona::ahora()->format('Y-m-d'),
            'bloques' => $workout->sets->where('done', true)->groupBy('position')->map(fn ($series, $posicion) => [
                'nombre' => $series->first()->exercise->name,
                'musculo' => $series->first()->exercise->muscle,
                'nota' => $workout->notaDe((int) $posicion),
                'superserie' => $series->first()->superset ? 1 : 0,
                'series' => $series->map(fn (WorkoutSet $s) => [
                    'id' => $s->id,
                    'peso' => $s->weight === null ? '' : rtrim(rtrim(number_format($s->weight, 2, ',', ''), '0'), ','),
                    'reps' => $s->reps,
                    'calentamiento' => $s->warmup ? 1 : 0,
                    'rir' => $s->rir,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function update(Request $request, Workout $workout): RedirectResponse
    {
        $this->esSuyo($request, $workout);
        abort_if($workout->enCurso(), 409);
        $user = $request->user();

        // En el celular el decimal puede venir con coma: 62,5
        $ejercicios = $request->input('ejercicios', []);
        if (is_array($ejercicios)) {
            foreach ($ejercicios as $k => $e) {
                foreach ((is_array($e['series'] ?? null) ? $e['series'] : []) as $j => $s) {
                    if (is_array($s) && is_string($s['peso'] ?? null)) {
                        $ejercicios[$k]['series'][$j]['peso'] = str_replace(',', '.', trim($s['peso']));
                    }
                }
            }
            $request->merge(['ejercicios' => $ejercicios]);
        }

        $d = $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'duracion' => ['required', 'integer', 'min:1', 'max:600'],
            'nota' => ['nullable', 'string', 'max:1000'],
            'ejercicios' => ['required', 'array', 'max:40'],
            'ejercicios.*.nombre' => ['required', 'string', 'max:80'],
            'ejercicios.*.musculo' => ['nullable', Rule::in(array_keys(Exercise::MUSCULOS))],
            'ejercicios.*.nota' => ['nullable', 'string', 'max:500'],
            'ejercicios.*.superserie' => ['nullable', 'boolean'],
            'ejercicios.*.series' => ['sometimes', 'array', 'max:40'],
            'ejercicios.*.series.*.id' => ['nullable', 'integer'],
            'ejercicios.*.series.*.calentamiento' => ['nullable', 'boolean'],
            'ejercicios.*.series.*.rir' => ['nullable', 'integer', 'min:0', 'max:5'],
            'ejercicios.*.series.*.peso' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'ejercicios.*.series.*.reps' => ['nullable', 'integer', 'min:1', 'max:500', 'required_with:ejercicios.*.series.*.peso'],
        ], [
            'nombre.required' => 'Ponle un nombre al entreno.',
            'fecha.*' => 'Revisa la fecha.',
            'hora.*' => 'Revisa la hora.',
            'duracion.*' => 'La duración va en minutos, entre 1 y 600.',
            'nota.max' => 'La nota del entreno es muy larga (máximo 1000 letras).',
            'ejercicios.*.nota.max' => 'La nota de un ejercicio es muy larga (máximo 500 letras).',
            'ejercicios.required' => 'Deja al menos un ejercicio, o elimina el entreno.',
            'ejercicios.*.nombre.required' => 'Hay un ejercicio sin nombre.',
            'ejercicios.*.series.*.peso.*' => 'El peso debe ser un número entre 0 y 1000 kg.',
            'ejercicios.*.series.*.reps.required_with' => 'A una serie con peso le faltan las repeticiones.',
            'ejercicios.*.series.*.reps.*' => 'Las repeticiones deben ser un número entre 1 y 500.',
            'ejercicios.*.series.*.rir.*' => 'El RIR (reps en reserva) va de 0 a 5.',
        ]);

        $inicio = Carbon::createFromFormat('Y-m-d H:i', "{$d['fecha']} {$d['hora']}", Zona::actual())->utc();
        if ($inicio->isFuture()) {
            throw ValidationException::withMessages(['fecha' => 'El entreno no puede empezar en el futuro.']);
        }
        $fin = $inicio->copy()->addMinutes((int) $d['duracion'])->min(now());

        // Series con algo escrito (las que quedaron en blanco se ignoran)
        $bloques = collect($d['ejercicios'])->values()->map(fn ($e) => [
            'nombre' => $e['nombre'],
            'musculo' => $e['musculo'] ?? null,
            'nota' => WorkoutController::texto($e['nota'] ?? null),
            'superserie' => ! empty($e['superserie']),
            'series' => collect($e['series'] ?? [])->filter(fn ($s) => ($s['reps'] ?? null) !== null)->values(),
        ])->filter(fn ($b) => $b['series']->isNotEmpty())->values();

        if ($bloques->every(fn ($b) => $b['series']->every(fn ($s) => ! empty($s['calentamiento'])))) {
            throw ValidationException::withMessages(['ejercicios' => 'Deja al menos una serie (que no sea de calentamiento) con repeticiones, o elimina el entreno.']);
        }

        DB::transaction(function () use ($workout, $user, $d, $inicio, $fin, $bloques) {
            // Si cambió la hora de inicio, las horas de cada serie se corren lo mismo
            $corrimiento = $workout->started_at->diffInSeconds($inicio, false);
            $existentes = $workout->sets()->get()->keyBy('id');
            $usadas = [];
            $notas = [];

            foreach ($bloques as $pos => $b) {
                $ejercicio = RoutineController::ejercicio($user, $b['nombre'], $b['musculo']);
                if ($b['nota'] !== null) {
                    $notas[(string) $pos] = $b['nota'];
                }

                foreach ($b['series'] as $s) {
                    $serie = (! empty($s['id']) ? $existentes->get((int) $s['id']) : null) ?? new WorkoutSet;
                    if ($serie->exists && in_array($serie->id, $usadas, true)) {
                        $serie = new WorkoutSet; // id repetido en el formulario
                    }

                    $hecha = $serie->done_at ? $serie->done_at->copy()->addSeconds($corrimiento) : $fin->copy();
                    $serie->fill([
                        'exercise_id' => $ejercicio->id,
                        'position' => $pos,
                        'weight' => $s['peso'] === null || $s['peso'] === '' ? null : round((float) $s['peso'], 2),
                        'reps' => (int) $s['reps'],
                        'done' => true,
                        'warmup' => (bool) ($s['calentamiento'] ?? false),
                        'superset' => $pos > 0 && $b['superserie'],
                        'rir' => empty($s['calentamiento']) && ($s['rir'] ?? null) !== null ? (int) $s['rir'] : null,
                        'done_at' => $hecha->max($inicio)->min($fin),
                    ]);
                    $workout->sets()->save($serie);
                    $usadas[] = $serie->id;
                }
            }

            $workout->sets()->whereNotIn('id', $usadas)->delete();
            $workout->update([
                'name' => $d['nombre'],
                'started_at' => $inicio,
                'finished_at' => $fin,
                'note' => WorkoutController::texto($d['nota'] ?? null),
                'exercise_notes' => $notas ?: null,
            ]);
        });

        return redirect("/app/gym/entrenos/{$workout->id}")->with('aviso', 'Entreno actualizado.');
    }

    private function esSuyo(Request $request, Workout $workout): void
    {
        abort_unless($workout->user_id === $request->user()->id, 404);
    }
}
