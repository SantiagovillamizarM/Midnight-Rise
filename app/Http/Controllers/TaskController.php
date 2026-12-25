<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Support\Recordatorios;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Recordatorios del usuario que inició sesión (los usa public/js/tasks.js). Nadie puede ver
 * ni modificar los ajenos: si no es suyo, se responde 404 (como si no existiera).
 */
class TaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tareas = $request->user()->tasks();
        $pendientes = (clone $tareas)->where('done', false)->get();
        $hechas = (clone $tareas)->where('done', true)->orderByDesc('done_at')->orderByDesc('updated_at')->limit(30)->get();

        return response()->json($pendientes->concat($hechas)->map->json()->values());
    }

    public function store(Request $request): JsonResponse
    {
        $d = $this->validar($request, true);
        $task = $request->user()->tasks()->make(['title' => $d['title']]);
        $this->llenar($task, $d);
        $task->save();

        return response()->json($task->fresh()->json(), 201);
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $this->asegurarDueno($request, $task);
        $d = $this->validar($request, false);
        $this->llenar($task, $d);

        // Completar uno que se repite: no queda hecho, pasa a la próxima fecha
        // "Deshacer" justo después de completar: no cuenta en el resumen
        if ($request->boolean('deshacer')) {
            Recordatorios::desanotar($task);
        }

        $repetido = false;
        if (($d['done'] ?? false) && ! $task->getOriginal('done')) {
            $repetido = $task->completar();
        } elseif (array_key_exists('done', $d)) {
            $task->done_at = $d['done'] ? now() : null;
        }
        $task->save();

        return response()->json($task->json() + ['repetido' => $repetido]);
    }

    /** Posponer solo esta vez: 10m, 1h, 3h o mañana. */
    public function posponer(Request $request, Task $task): JsonResponse
    {
        $this->asegurarDueno($request, $task);
        $d = $request->validate(['cuanto' => ['required', Rule::in(array_keys(Task::POSPONER))]]);
        $task->posponer($d['cuanto']);
        $task->save();

        return response()->json($task->json());
    }

    public function destroy(Request $request, Task $task)
    {
        $this->asegurarDueno($request, $task);
        $task->delete();

        return response()->noContent();
    }

    private function validar(Request $request, bool $crear): array
    {
        return $request->validate([
            'title' => [$crear ? 'required' : 'sometimes', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'done' => ['sometimes', 'boolean'],
            'important' => ['sometimes', 'boolean'],
            'fecha' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'hora' => ['sometimes', 'nullable', 'date_format:H:i'],
            'repeat' => ['sometimes', 'nullable', Rule::in(array_keys(Task::REPETIR))],
            'lista' => ['sometimes', 'nullable', 'integer', Rule::exists('task_lists', 'id')->where('user_id', $request->user()->id)],
            'pasos' => ['sometimes', 'array', 'max:'.Task::MAX_PASOS],
            'pasos.*.t' => ['nullable', 'string', 'max:200'],
            'pasos.*.d' => ['sometimes', 'boolean'],
            'alarma' => ['sometimes', 'nullable', 'boolean'],
        ], [
            'lista.*' => 'Esa lista no existe.',
            'pasos.max' => 'Máximo '.Task::MAX_PASOS.' pasos por recordatorio.',
            'pasos.*.t.*' => 'Revisa los pasos (máximo 200 letras cada uno).',
            'title.required' => 'Escribe qué tienes que hacer.',
            'fecha.*' => 'Revisa la fecha.',
            'hora.*' => 'Revisa la hora.',
        ]);
    }

    private function llenar(Task $task, array $d): void
    {
        foreach (['title' => 'title', 'notes' => 'notes', 'important' => 'important', 'done' => 'done'] as $de => $a) {
            if (array_key_exists($de, $d)) {
                $task->{$a} = is_string($d[$de]) ? trim($d[$de]) : $d[$de];
            }
        }
        if (array_key_exists('notes', $d)) {
            $task->notes = $task->notes === '' ? null : $task->notes;
        }
        if (array_key_exists('alarma', $d)) {
            $task->alarm = $d['alarma'];
        }
        if (array_key_exists('lista', $d)) {
            $task->task_list_id = $d['lista'];
        }
        if (array_key_exists('pasos', $d)) {
            $pasos = collect($d['pasos'])
                ->map(fn ($p) => ['t' => trim((string) ($p['t'] ?? '')), 'd' => (bool) ($p['d'] ?? false)])
                ->filter(fn ($p) => $p['t'] !== '')
                ->values()->all();
            $task->steps = $pasos ?: null;
        }

        if (array_key_exists('fecha', $d) || array_key_exists('hora', $d)) {
            $actual = $task->vence();
            $fecha = array_key_exists('fecha', $d) ? $d['fecha'] : $actual?->format('Y-m-d');
            $hora = array_key_exists('hora', $d) ? $d['hora'] : ($actual && ! $task->all_day ? $actual->format('H:i') : null);
            // Una hora sin fecha es para hoy
            if (! $fecha && $hora) {
                $fecha = Zona::ahora()->format('Y-m-d');
            }
            $task->ponerFecha($fecha, $hora, Zona::actual());
        }

        if (array_key_exists('repeat', $d)) {
            $task->repeat = $d['repeat'];
            // Repetir sin fecha: desde hoy
            if ($task->repeat && ! $task->due_at) {
                $task->ponerFecha(Zona::ahora()->format('Y-m-d'), null, Zona::actual());
            }
        }
        if (! $task->due_at) {
            $task->repeat = null;
        }
    }

    private function asegurarDueno(Request $request, Task $task): void
    {
        abort_unless($task->user_id === $request->user()->id, 404);
    }
}
