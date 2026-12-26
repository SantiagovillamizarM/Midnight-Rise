<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Imágenes de los recordatorios: se guardan en privado (storage/app/private) y solo las ve su dueño.
 * La pantalla las achica antes de subirlas; aquí se limita igual el tamaño y el tipo.
 */
class TaskImagenController extends Controller
{
    public function store(Request $request, Task $task): JsonResponse
    {
        $this->dueno($request, $task);
        $imagenes = $task->images ?? [];
        abort_if(count($imagenes) >= Task::MAX_IMAGENES, 422, 'Máximo '.Task::MAX_IMAGENES.' imágenes por recordatorio.');
        $request->validate([
            'imagen' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.(Task::MAX_KB_IMAGEN)],
        ], [
            'imagen.required' => 'Elige una imagen.',
            'imagen.image' => 'El archivo no es una imagen.',
            'imagen.mimes' => 'La imagen debe ser JPG, PNG, WEBP o GIF.',
            'imagen.max' => 'La imagen es muy pesada (máximo '.(Task::MAX_KB_IMAGEN / 1024).' MB).',
        ]);

        $archivo = $request->file('imagen');
        $nombre = Str::uuid()->toString().'.'.strtolower($archivo->extension() ?: 'jpg');
        $archivo->storeAs(Task::carpetaImagenes($task->user_id), $nombre);
        $task->images = [...$imagenes, $nombre];
        $task->save();

        return response()->json($task->json(), 201);
    }

    public function destroy(Request $request, Task $task, string $nombre): JsonResponse
    {
        $this->dueno($request, $task);
        $imagenes = $task->images ?? [];
        abort_unless(in_array($nombre, $imagenes, true), 404);
        Storage::delete(Task::carpetaImagenes($task->user_id).'/'.$nombre);
        $task->images = array_values(array_diff($imagenes, [$nombre])) ?: null;
        $task->save();

        return response()->json($task->json());
    }

    public function show(Request $request, Task $task, string $nombre): BinaryFileResponse
    {
        $this->dueno($request, $task);
        abort_unless(in_array($nombre, $task->images ?? [], true), 404);
        $ruta = Task::carpetaImagenes($task->user_id).'/'.$nombre;
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), ['Cache-Control' => 'private, max-age=604800, immutable']);
    }

    private function dueno(Request $request, Task $task): void
    {
        abort_unless($task->user_id === $request->user()->id, 404);
    }
}
