<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\FoodEntry;
use App\Models\SavedMeal;
use App\Support\Comidas;
use App\Support\GymPerfil;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Alimentación: comidas del día con calorías y macros, agua, meta y lo quemado en Deporte y Gym. */
class AlimentacionController extends Controller
{
    public function index(): View
    {
        return view('app.alimentacion', ['actual' => 'alimentacion']);
    }

    /** Todo lo de un día (por defecto hoy) + la semana, la meta y los alimentos de la persona. */
    public function datos(Request $request): JsonResponse
    {
        $user = $request->user();
        $hoy = Zona::ahora()->toDateString();
        $fecha = $this->fecha($request->query('fecha')) ?? $hoy;
        // Los avisos de agua necesitan saber la zona de la persona
        if ($user->nut_timezone !== Zona::actual()) {
            $user->forceFill(['nut_timezone' => Zona::actual()])->saveQuietly();
        }

        return response()->json([
            'hoy' => $hoy,
            'dia' => Comidas::dia($user, $fecha),
            'semana' => Comidas::semana($user, $fecha),
            'racha' => Comidas::racha($user, $hoy),
            'meta' => Comidas::meta($user),
            'perfil' => Comidas::perfil($user),
            'ajustes' => $this->ajustesJson($user),
            'propios' => $user->foods()->orderBy('name')->get()->map(fn ($f) => Comidas::propioJson($f)),
            'favoritos' => $user->foodFavorites()->pluck('food'),
            'frecuentes' => Comidas::frecuentes($user, $hoy),
            'guardadas' => $user->savedMeals()->orderBy('name')->get()->map->json(),
        ]);
    }

    // ---------- Lo que se come ----------

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comida' => ['required', Rule::in(array_keys(Comidas::COMIDAS))],
        ] + $this->reglasEntrada(), $this->mensajes());
        $e = $request->user()->foodEntries()->create(['date' => $v['fecha'], 'meal' => $v['comida']] + $this->valores($request, $v));

        return response()->json(['entrada' => $e->json()], 201);
    }

    public function update(Request $request, FoodEntry $entrada): JsonResponse
    {
        abort_unless($entrada->user_id === $request->user()->id, 404);
        // Se puede solo mover de comida, o cambiar la cantidad / los números
        $v = $request->validate([
            'comida' => ['sometimes', Rule::in(array_keys(Comidas::COMIDAS))],
        ] + ($request->hasAny(['food', 'nombre', 'kcal', 'cantidad']) ? $this->reglasEntrada() : []), $this->mensajes());
        $entrada->fill($this->valores($request, $v) + (isset($v['comida']) ? ['meal' => $v['comida']] : []))->save();

        return response()->json(['entrada' => $entrada->json()]);
    }

    public function destroy(Request $request, FoodEntry $entrada): JsonResponse
    {
        abort_unless($entrada->user_id === $request->user()->id, 404);
        $entrada->delete();

        return response()->json(['ok' => true]);
    }

    /** Copia lo de una comida de otro día (por ejemplo, "lo mismo que ayer"). */
    public function repetir(Request $request): JsonResponse
    {
        $v = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'comida' => ['required', Rule::in(array_keys(Comidas::COMIDAS))],
        ]);
        $user = $request->user();
        $origen = $user->foodEntries()->whereDate('date', $v['desde'])->where('meal', $v['comida'])->orderBy('id')->get();
        abort_if($origen->isEmpty(), 422, 'Ese día no registraste esta comida.');
        $ids = $origen->map(fn ($e) => $user->foodEntries()->create(['date' => $v['fecha'], 'meal' => $v['comida']] + $e->copia())->id);

        return response()->json(['copiadas' => $origen->count(), 'ids' => $ids], 201);
    }

    // ---------- Comidas guardadas ----------

    /** Guarda lo que tiene una comida de un día como "comida guardada". */
    public function guardar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->savedMeals()->count() >= SavedMeal::MAXIMO, 422, 'Llegaste al máximo de comidas guardadas.');
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comida' => ['required', Rule::in(array_keys(Comidas::COMIDAS))],
        ], ['nombre.required' => 'Ponle un nombre.']);
        $items = $user->foodEntries()->whereDate('date', $v['fecha'])->where('meal', $v['comida'])->orderBy('id')->get()->map->copia();
        abort_if($items->isEmpty(), 422, 'Esta comida está vacía.');
        $g = $user->savedMeals()->create(['name' => trim($v['nombre']), 'items' => $items->values()->all()]);

        return response()->json($g->json(), 201);
    }

    public function usarGuardada(Request $request, SavedMeal $guardada): JsonResponse
    {
        abort_unless($guardada->user_id === $request->user()->id, 404);
        $v = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comida' => ['required', Rule::in(array_keys(Comidas::COMIDAS))],
        ]);
        $ids = array_map(fn ($i) => $request->user()->foodEntries()->create(['date' => $v['fecha'], 'meal' => $v['comida']] + $i)->id, $guardada->items);

        return response()->json(['copiadas' => count($ids), 'ids' => $ids], 201);
    }

    public function borrarGuardada(Request $request, SavedMeal $guardada): JsonResponse
    {
        abort_unless($guardada->user_id === $request->user()->id, 404);
        $guardada->delete();

        return response()->json(['ok' => true]);
    }

    // ---------- Alimentos propios y favoritos ----------

    public function crearAlimento(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->foods()->count() >= Food::MAXIMO, 422, 'Llegaste al máximo de alimentos propios.');
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'unidad' => ['required', Rule::in(array_keys(Comidas::UNIDADES))],
            'base' => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'kcal' => ['required', 'numeric', 'min:0', 'max:9000'],
            'proteina' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'carbos' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'grasa' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'porcion' => ['nullable', 'string', 'max:40'],
            'porcion_cantidad' => ['nullable', 'required_with:porcion', 'numeric', 'min:0.1', 'max:5000'],
        ], ['nombre.required' => 'Ponle un nombre.', 'kcal.required' => 'Escribe las calorías.', 'base.*' => 'Escribe la cantidad de la etiqueta.']);
        $f = $user->foods()->create([
            'name' => trim($v['nombre']), 'unit' => $v['unidad'], 'base_qty' => $v['base'], 'kcal' => $v['kcal'],
            'protein' => $v['proteina'] ?? 0, 'carbs' => $v['carbos'] ?? 0, 'fat' => $v['grasa'] ?? 0,
            'portion_name' => isset($v['porcion']) && trim($v['porcion']) !== '' ? trim($v['porcion']) : null,
            'portion_qty' => isset($v['porcion']) && trim($v['porcion']) !== '' ? $v['porcion_cantidad'] : null,
        ]);

        return response()->json(Comidas::propioJson($f), 201);
    }

    public function borrarAlimento(Request $request, Food $alimento): JsonResponse
    {
        abort_unless($alimento->user_id === $request->user()->id, 404);
        $request->user()->foodFavorites()->where('food', "u{$alimento->id}")->delete();
        $alimento->delete();

        return response()->json(['ok' => true]);
    }

    public function favorito(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate(['food' => ['required', 'string', 'max:30']]);
        abort_unless(Comidas::alimento($user, $v['food']), 422, 'Ese alimento no existe.');
        $f = $user->foodFavorites()->where('food', $v['food'])->first();
        $f ? $f->delete() : $user->foodFavorites()->create(['food' => $v['food']]);

        return response()->json(['favorito' => ! $f]);
    }

    // ---------- Agua ----------

    public function agua(Request $request): JsonResponse
    {
        $v = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'vasos' => ['required', 'integer', 'min:0', 'max:40'],
        ]);
        $request->user()->waterDays()->updateOrCreate(['date' => $v['fecha']], ['glasses' => $v['vasos']]);

        return response()->json(['vasos' => $v['vasos']]);
    }

    // ---------- Meta y ajustes ----------

    public function ajustes(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->merge(['peso' => $request->filled('peso') ? str_replace(',', '.', (string) $request->input('peso')) : null]);
        $hoy = Zona::ahora();
        $v = $request->validate([
            'sexo' => ['sometimes', Rule::in(array_keys(GymPerfil::SEXOS))],
            'nacimiento' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.$hoy->copy()->subYears(GymPerfil::EDAD_MIN)->toDateString(), 'after:'.$hoy->copy()->subYears(GymPerfil::EDAD_MAX)->toDateString()],
            'altura' => ['sometimes', 'integer', 'between:100,250'],
            'peso' => ['nullable', 'numeric', 'between:20,400'],
            'actividad' => ['sometimes', Rule::in(array_keys(Comidas::ACTIVIDAD))],
            'objetivo' => ['sometimes', Rule::in(array_keys(Comidas::OBJETIVOS))],
            'kcal' => ['sometimes', 'nullable', 'integer', 'between:800,6000'],
            'proteina' => ['sometimes', 'nullable', 'integer', 'between:10,500'],
            'carbos' => ['sometimes', 'nullable', 'integer', 'between:0,1000'],
            'grasa' => ['sometimes', 'nullable', 'integer', 'between:10,400'],
            'agua' => ['sometimes', 'nullable', 'integer', 'between:1,30'],
            'vaso_ml' => ['sometimes', 'integer', 'between:100,1000'],
            'ejercicio' => ['sometimes', 'boolean'],
            'aviso_agua' => ['sometimes', 'boolean'],
            'aviso_horas' => ['sometimes', 'integer', Rule::in([1, 2, 3, 4])],
            'aviso_desde' => ['sometimes', 'integer', 'between:0,23'],
            'aviso_hasta' => ['sometimes', 'integer', 'between:1,24', 'gt:aviso_desde'],
        ], [
            'nacimiento.*' => 'Revisa tu fecha de nacimiento.',
            'altura.*' => 'Escribe tu altura en cm (entre 100 y 250).',
            'peso.*' => 'Escribe tu peso en kg (entre 20 y 400).',
            'kcal.*' => 'La meta de calorías debe estar entre 800 y 6.000.',
            'aviso_hasta.gt' => 'La hora final tiene que ser después de la inicial.',
        ]);

        $mapa = [
            'sexo' => 'gym_sex', 'nacimiento' => 'gym_birthdate', 'altura' => 'gym_height', 'actividad' => 'nut_activity', 'objetivo' => 'nut_goal',
            'kcal' => 'nut_kcal', 'proteina' => 'nut_protein', 'carbos' => 'nut_carbs', 'grasa' => 'nut_fat', 'agua' => 'nut_water',
            'vaso_ml' => 'nut_glass_ml', 'ejercicio' => 'nut_exercise', 'aviso_agua' => 'aviso_agua',
            'aviso_horas' => 'aviso_agua_horas', 'aviso_desde' => 'aviso_agua_desde', 'aviso_hasta' => 'aviso_agua_hasta',
        ];
        foreach ($mapa as $de => $a) {
            if (array_key_exists($de, $v)) {
                $user->{$a} = in_array($de, ['ejercicio', 'aviso_agua'], true) ? (bool) $v[$de] : $v[$de];
            }
        }
        if (array_key_exists('aviso_agua', $v) && $v['aviso_agua']) {
            $user->aviso_agua_at = null;
        }
        if (isset($v['objetivo']) || isset($v['actividad'])) {
            $user->nut_setup_at ??= now();
        }
        $user->save();
        // El peso va al registro de peso del gym (uno por día)
        if (! empty($v['peso']) && round((float) $v['peso'], 2) !== GymPerfil::peso($user)) {
            $user->bodyWeights()->updateOrCreate(['date' => $hoy->toDateString()], ['weight' => round((float) $v['peso'], 2)]);
        }

        return response()->json(['meta' => Comidas::meta($user), 'perfil' => Comidas::perfil($user), 'ajustes' => $this->ajustesJson($user)]);
    }

    // ---------- Ayudas ----------

    public function ajustesJson($user): array
    {
        return [
            'ejercicio' => (bool) $user->nut_exercise,
            'aviso_agua' => (bool) $user->aviso_agua,
            'aviso_horas' => (int) $user->aviso_agua_horas,
            'aviso_desde' => (int) $user->aviso_agua_desde,
            'aviso_hasta' => (int) $user->aviso_agua_hasta,
            'push' => $user->pushSubscriptions()->exists(),
        ];
    }

    private function fecha(?string $f): ?string
    {
        return $f && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4)) ? $f : null;
    }

    private function reglasEntrada(): array
    {
        return [
            'food' => ['nullable', 'string', 'max:30'],
            'cantidad' => ['nullable', 'required_with:food', 'numeric', 'min:0.1', 'max:10000'],
            'nombre' => ['nullable', 'required_without:food', 'string', 'max:80'],
            'kcal' => ['nullable', 'required_without:food', 'numeric', 'min:0', 'max:20000'],
            'proteina' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'carbos' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'grasa' => ['nullable', 'numeric', 'min:0', 'max:2000'],
        ];
    }

    private function mensajes(): array
    {
        return [
            'cantidad.*' => 'Escribe cuánto comiste.',
            'nombre.required_without' => 'Escribe qué comiste.',
            'kcal.required_without' => 'Escribe las calorías.',
        ];
    }

    /** Con alimento: los números salen del catálogo (no del navegador). Sin alimento: registro rápido. */
    private function valores(Request $request, array $v): array
    {
        if (! empty($v['food'])) {
            $a = Comidas::alimento($request->user(), $v['food']);
            abort_unless($a, 422, 'Ese alimento no existe.');

            return ['food' => $v['food']] + Comidas::porcion($a, (float) $v['cantidad']);
        }
        if (! array_key_exists('nombre', $v) && ! array_key_exists('kcal', $v)) {
            return [];
        }

        // Registro rápido de varios ("2 empanadas"): los números ya vienen sumados y aquí queda cuántos fueron
        $cuantos = (float) ($v['cantidad'] ?? 1);

        return [
            'food' => null, 'qty' => $cuantos === 1.0 ? null : $cuantos, 'unit' => $cuantos === 1.0 ? null : 'u',
            'name' => trim($v['nombre']), 'kcal' => $v['kcal'],
            'protein' => $v['proteina'] ?? 0, 'carbs' => $v['carbos'] ?? 0, 'fat' => $v['grasa'] ?? 0,
        ];
    }
}
