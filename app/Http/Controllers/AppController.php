<?php

namespace App\Http\Controllers;

use App\Support\Modulos;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Páginas de la app por dentro (con sesión iniciada). */
class AppController extends Controller
{
    public function inicio(Request $request): View
    {
        $tareas = $request->user()->tasks();
        $pendientes = (clone $tareas)->where('done', false)
            ->orderByRaw('due_at is null')->orderBy('due_at')->orderByDesc('important')->latest()->get();

        return view('app.inicio', [
            'actual' => 'inicio',
            'pendientes' => $pendientes->count(),
            'vencidos' => $pendientes->filter->vencido()->count(),
            // Primero lo vencido (el más importante antes), luego lo que sigue por fecha
            'proximas' => $pendientes->sortBy(fn ($t) => $t->vencido() ? ($t->important ? 0 : 1) : 2)->take(3),
            'hechas' => (clone $tareas)->where('done', true)->count(),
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
