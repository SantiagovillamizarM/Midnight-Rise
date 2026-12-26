<?php

namespace App\Http\Controllers;

use App\Models\TaskList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Grupos de recordatorios del usuario (las usa public/js/tasks.js). En la API se siguen llamando "listas". */
class TaskListController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->taskLists()->orderBy('position')->orderBy('id')->get()->map->json());
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->taskLists()->count() >= TaskList::MAXIMO, 422, 'Llegaste al máximo de '.TaskList::MAXIMO.' grupos.');
        $d = $this->validar($request, true);
        $lista = $user->taskLists()->create($d + ['position' => (int) $user->taskLists()->max('position') + 1]);

        return response()->json($lista->json(), 201);
    }

    public function update(Request $request, TaskList $lista): JsonResponse
    {
        abort_unless($lista->user_id === $request->user()->id, 404);
        $lista->update($this->validar($request, false));

        return response()->json($lista->json());
    }

    /** Sus recordatorios no se borran: quedan sin grupo. */
    public function destroy(Request $request, TaskList $lista): Response
    {
        abort_unless($lista->user_id === $request->user()->id, 404);
        $lista->delete();

        return response()->noContent();
    }

    private function validar(Request $request, bool $crear): array
    {
        $request->merge(array_filter(['name' => is_string($request->input('name')) ? trim($request->input('name')) : null]));

        $d = $request->validate([
            'name' => [$crear ? 'required' : 'sometimes', 'string', 'max:40'],
            'color' => ['sometimes', Rule::in(array_keys(TaskList::COLORES))],
            'racha' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Ponle un nombre al grupo.',
            'name.max' => 'El nombre es muy largo (máximo 40 letras).',
        ]);
        if (array_key_exists('racha', $d)) {
            $d['streak'] = (bool) $d['racha'];
            unset($d['racha']);
        }

        return $d;
    }
}
