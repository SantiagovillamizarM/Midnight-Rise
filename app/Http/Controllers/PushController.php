<?php

namespace App\Http\Controllers;

use App\Console\Commands\AvisarRecordatorios;
use App\Models\PushSubscription;
use App\Models\Task;
use App\Support\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Notificaciones: activar/desactivar en este dispositivo, probar, y los botones de la
 * notificación ("Hecho", "En 10 min"). Los botones llegan desde el service worker con una
 * URL firmada (no hay token CSRF ahí), válida solo para ese recordatorio y por unos días.
 */
class PushController extends Controller
{
    public function suscribir(Request $request): JsonResponse
    {
        $d = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:60'],
        ]);

        // Un dispositivo es de una sola cuenta: si otra lo tenía (cambió de cuenta), pasa a esta
        $sub = PushSubscription::firstOrNew(['endpoint' => $d['endpoint']]);
        $sub->user_id = $request->user()->id;
        $sub->fill([
            'p256dh' => $d['keys']['p256dh'],
            'auth' => $d['keys']['auth'],
            'agent' => Str::limit((string) $request->userAgent(), 117),
        ])->save();

        return response()->json(['ok' => true], 201);
    }

    public function desuscribir(Request $request): Response
    {
        $d = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $request->user()->pushSubscriptions()->where('endpoint', $d['endpoint'])->delete();

        return response()->noContent();
    }

    public function probar(Request $request): JsonResponse
    {
        $n = Push::enviar($request->user(), [
            'title' => 'Así te llegarán los avisos',
            'body' => 'Cuando un recordatorio llegue a su hora, lo verás aquí aunque la app esté cerrada.',
            'tag' => 'prueba',
            'url' => '/app/recordatorios',
            'alarma' => (bool) $request->user()->rec_alarma,
        ]);

        return response()->json(['enviados' => $n], $n ? 200 : 422);
    }

    /** Botón "Hecho" de la notificación. */
    public function hecho(Task $task): JsonResponse
    {
        if (! $task->done) {
            $task->completar();
            $task->save();
        }

        return response()->json(['ok' => true]);
    }

    /** Botón "En 10 min" de la notificación. */
    public function posponer(Task $task, string $cuanto): JsonResponse
    {
        abort_unless(array_key_exists($cuanto, Task::POSPONER), 404);
        if (! $task->done) {
            $task->posponer($cuanto);
            $task->save();
        }

        return response()->json(['ok' => true, 'aviso' => $task->vence()?->format('g:i a')]);
    }

    /** Para que el JS no tenga que adivinar: la clave pública y si este usuario tiene dispositivos. */
    public static function datos(Request $request): array
    {
        return [
            'clave' => Push::clavePublica(),
            'dispositivos' => $request->user()->pushSubscriptions()->count(),
        ];
    }
}
