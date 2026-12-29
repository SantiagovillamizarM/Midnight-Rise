<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cambios que manda public/js/sin-red.js (la app sin internet). Cada uno trae su propio código:
 *  - X-MR-Op: si el mismo cambio llega dos veces (se fue la señal antes de recibir la respuesta),
 *    no se repite: se contesta lo mismo que la primera vez.
 *  - X-MR-Cuando: cuándo lo hizo la persona. Un gasto anotado ayer sin señal queda con fecha de ayer.
 * Sin esos encabezados, la petición pasa tal cual.
 */
class CambioUnico
{
    private const DIAS_ATRAS = 90;

    public function handle(Request $request, Closure $next): Response
    {
        $uuid = $request->header('X-MR-Op');
        if (! is_string($uuid) || ! Str::isUuid($uuid) || $request->isMethodSafe()) {
            return $next($request);
        }

        $llave = ['user_id' => $request->user()->id, 'uuid' => strtolower($uuid)];

        DB::beginTransaction();
        try {
            // Lo primero es apartar el código: si dos envíos iguales llegan a la vez, solo uno sigue
            if (! DB::table('cambios_subidos')->insertOrIgnore($llave + ['estado' => 0, 'created_at' => now()])) {
                $antes = DB::table('cambios_subidos')->where($llave)->first();
                DB::rollBack();

                return new JsonResponse($antes->respuesta ?? '{}', $antes->estado ?: 200, ['X-MR-Repetido' => '1'], 0, true);
            }

            $respuesta = $this->enSuMomento($request, fn () => $this->comoJson($request, $next($request)));

            if (! $respuesta->isSuccessful()) {
                DB::rollBack(); // no se guardó nada: se puede volver a intentar

                return $respuesta;
            }
            DB::table('cambios_subidos')->where($llave)->update([
                'estado' => $respuesta->getStatusCode(),
                'respuesta' => $respuesta->getContent() ?: '{}',
            ]);
            DB::commit();

            return $respuesta;
        } catch (\Throwable $e) {
            DB::rollBack();
            // Recién actualizada y sin correr "migrate": se guarda como siempre, sin la protección contra repetidos
            if ($e instanceof QueryException && ! Schema::hasTable('cambios_subidos')) {
                return $this->enSuMomento($request, fn () => $this->comoJson($request, $next($request)));
            }
            throw $e;
        }
    }

    /** Corre el cambio con el reloj puesto en el momento en que se hizo. */
    private function enSuMomento(Request $request, Closure $hacer): Response
    {
        $ms = $request->header('X-MR-Cuando');
        if (! is_string($ms) || ! ctype_digit($ms) || strlen($ms) > 14) {
            return $hacer();
        }
        $cuando = Carbon::createFromTimestampMs((int) $ms, 'UTC');
        // Reciente: la hora del servidor es mejor. Del futuro o muy viejo: ese reloj está mal
        if ($cuando->gt(now()->subMinute()) || $cuando->lt(now()->subDays(self::DIAS_ATRAS))) {
            return $hacer();
        }
        $reloj = Carbon::getTestNow();
        Carbon::setTestNow($cuando);
        try {
            return $hacer();
        } finally {
            Carbon::setTestNow($reloj);
        }
    }

    /** Los formularios del gym contestan con "ve a tal página"; aquí solo importa si se guardó o no. */
    private function comoJson(Request $request, Response $respuesta): Response
    {
        if (! $respuesta instanceof RedirectResponse) {
            return $respuesta;
        }
        $sesion = $request->session();
        $errores = $sesion->get('errors')?->getBag('default');
        $sesion->forget($sesion->get('_flash.new', [])); // el aviso no debe salir después en otra página
        if ($errores?->isNotEmpty()) {
            return new JsonResponse(['message' => $errores->first(), 'errors' => $errores->toArray()], 422);
        }

        return new JsonResponse(['ok' => true, 'url' => $respuesta->getTargetUrl()]);
    }
}
