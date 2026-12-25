<?php

namespace App\Http\Controllers;

use App\Models\Routine;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Ajustes de los avisos: qué grupos están prendidos (recordatorios, gym) y cómo suenan los recordatorios: elegir un tono de la app, subir uno propio (queda privado,
 * solo lo descarga su dueño) y decidir si por defecto suenan o solo llega la notificación.
 */
class TonoController extends Controller
{
    /** Tamaño máximo del tono propio, en KB (cabe en el límite de subida típico de PHP: 2 MB). */
    public const MAX_KB = 2048;

    public function ajustes(Request $request): JsonResponse
    {
        $u = $request->user();
        $d = $request->validate([
            'tono' => ['sometimes', Rule::in([...array_keys(User::TONOS), ...($u->rec_tono_archivo ? ['propio'] : [])])],
            'alarma' => ['sometimes', 'boolean'],
            'recordatorios' => ['sometimes', 'boolean'],
            'gym' => ['sometimes', 'boolean'],
            'gym_min' => ['sometimes', 'integer', Rule::in(Routine::AVISO_MINUTOS)],
        ], ['tono.*' => 'Ese tono no existe.', 'gym_min.*' => 'Elige cuánto antes avisar.']);

        if (array_key_exists('tono', $d)) {
            $u->rec_tono = $d['tono'];
        }
        foreach (['alarma' => 'rec_alarma', 'recordatorios' => 'aviso_recordatorios', 'gym' => 'aviso_gym', 'gym_min' => 'aviso_gym_min'] as $de => $a) {
            if (array_key_exists($de, $d)) {
                $u->{$a} = $d[$de];
            }
        }
        $u->save();

        return response()->json($u->tonoJson());
    }

    public function subir(Request $request): JsonResponse
    {
        $request->validate([
            'archivo' => ['required', 'file', 'max:'.self::MAX_KB, 'mimes:mp3,mpga,ogg,oga,opus,wav,m4a,mp4,aac,weba,webm'],
        ], [
            'archivo.required' => 'Elige un archivo de audio.',
            'archivo.uploaded' => 'El archivo pesa mucho (máximo 2 MB).',
            'archivo.max' => 'El archivo pesa mucho (máximo 2 MB).',
            'archivo.*' => 'Ese archivo no es de audio (sirven MP3, M4A, OGG, WAV, AAC u OPUS).',
        ]);

        $u = $request->user();
        $archivo = $request->file('archivo');
        $ruta = $archivo->storeAs('tonos', $u->id.'-'.Str::random(16).'.'.($archivo->guessExtension() ?: 'audio'));
        $this->borrarArchivo($u);

        $nombre = pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME);
        $u->forceFill([
            'rec_tono_archivo' => $ruta,
            'rec_tono_nombre' => Str::limit(trim($nombre) ?: 'Mi tono', 77),
            'rec_tono' => 'propio',
        ])->save();

        return response()->json($u->tonoJson(), 201);
    }

    public function archivo(Request $request): BinaryFileResponse
    {
        $ruta = $request->user()->rec_tono_archivo;
        abort_unless($ruta && Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), [
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function quitar(Request $request): JsonResponse
    {
        $u = $request->user();
        $this->borrarArchivo($u);
        $u->forceFill([
            'rec_tono_archivo' => null,
            'rec_tono_nombre' => null,
            'rec_tono' => $u->rec_tono === 'propio' ? 'campana' : $u->rec_tono,
        ])->save();

        return response()->json($u->tonoJson());
    }

    private function borrarArchivo(User $u): void
    {
        if ($u->rec_tono_archivo) {
            Storage::delete($u->rec_tono_archivo);
        }
    }
}
