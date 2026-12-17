<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;

/**
 * Tareas del usuario que inició sesión. Nadie puede ver ni modificar
 * tareas ajenas: si la tarea no es suya, se responde 404 (como si no existiera).
 */
class TaskController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->tasks()->orderBy('done')->latest()->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $task = $request->user()->tasks()->create($data);

        return response()->json($task->fresh(), 201);
    }

    public function update(Request $request, Task $task)
    {
        $this->asegurarDueno($request, $task);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'done'  => ['sometimes', 'boolean'],
        ]);

        $task->update($data);

        return $task;
    }

    public function destroy(Request $request, Task $task)
    {
        $this->asegurarDueno($request, $task);

        $task->delete();

        return response()->noContent();
    }

    private function asegurarDueno(Request $request, Task $task): void
    {
        abort_unless($task->user_id === $request->user()->id, 404);
    }
}
