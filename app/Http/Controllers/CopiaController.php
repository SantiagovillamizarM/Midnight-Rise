<?php

namespace App\Http\Controllers;

use App\Support\Copia;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** La copia para usar la app sin internet (ver App\Support\Copia). */
class CopiaController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $pedidas = array_intersect(Copia::PARTES, explode(',', (string) $request->query('partes')));

        return response()->json([
            'usuario' => $request->user()->id,
            'zona' => Zona::actual(),
            'partes' => (object) Copia::de($request, $pedidas ?: Copia::PARTES),
        ])->header('Cache-Control', 'no-store');
    }
}
