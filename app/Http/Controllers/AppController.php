<?php

namespace App\Http\Controllers;

use App\Support\Inicio;
use App\Support\Modulos;
use App\Support\Musica;
use App\Support\Recordatorios;
use App\Support\Zona;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Páginas de la app por dentro (con sesión iniciada). */
class AppController extends Controller
{
    public function inicio(Request $request): View
    {
        $user = $request->user();
        $agenda = Inicio::agenda($user);

        return view('app.inicio', [
            'actual' => 'inicio',
            'agenda' => $agenda,
            'puntos' => Inicio::puntos($agenda['con_hora']),
            'hechosHoy' => collect(Recordatorios::resumen($user)['semana'])->last()['n'],
            'gym' => Inicio::gym($user),
            'comida' => Inicio::comida($user),
            'dinero' => Inicio::dinero($user),
            'deporte' => Inicio::deporte($user),
            'enfoque' => Musica::enfoque($user, Zona::ahora()->toDateString()),
        ]);
    }

    public function recordatorios(): View
    {
        // Para el grupo de avisos "Gym": qué rutinas tienen hora de entrenar
        $rutinas = request()->user()->routines()->whereNotNull('hora')->orderBy('hora')->get()
            ->filter(fn ($r) => $r->days)
            ->map(fn ($r) => ['nombre' => $r->name, 'dias' => $r->diasTexto(), 'hora' => $r->horaTexto()])
            ->values();

        return view('app.recordatorios', ['actual' => 'recordatorios', 'rutinasConHora' => $rutinas]);
    }

    /** Módulos que aún no existen: "En construcción" con lo que traerán. */
    public function modulo(string $slug): View
    {
        $modulo = Modulos::buscar($slug);
        abort_if($modulo === null || $modulo['listo'], 404);

        return view('app.modulo', ['actual' => $slug, 'modulo' => $modulo]);
    }
}
