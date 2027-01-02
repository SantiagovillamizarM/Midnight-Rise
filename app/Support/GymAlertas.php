<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Detecta malos hábitos del gym con los datos del usuario.
 *
 * La lista (textos, niveles y números de cada regla) vive en resources/data/gym-malos-habitos.json.
 * Aquí solo están los "detectores": cada uno revisa una situación y, si aplica, devuelve los
 * datos para llenar el mensaje ({ejercicio}, {peso}…). Para ajustar una regla se edita el JSON.
 *
 * Momentos: "serie" (al marcar una serie), "inicio" (al empezar) y "final" (al terminar).
 * Cada alerta sale una sola vez por entreno y el usuario puede silenciarla para siempre.
 */
class GymAlertas
{
    public const ARCHIVO = 'data/gym-malos-habitos.json';

    private static ?array $lista = null;

    /** Todo el JSON (alertas, consejos, niveles). */
    public static function lista(): array
    {
        return self::$lista ??= json_decode(file_get_contents(resource_path(self::ARCHIVO)), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Consejo del día (cambia cada día, igual para todo el día). Con el perfil del gym lleno,
     * día por medio sale uno pensado para esa persona (su edad, objetivo, nivel o limitaciones).
     */
    public static function consejoDelDia(?User $user = null): array
    {
        $todos = self::lista()['consejos'];
        $generales = array_values(array_filter($todos, fn ($c) => empty($c['para'])));
        $dia = Zona::ahora()->dayOfYear;

        if ($user && GymPerfil::completo($user)) {
            $suyos = array_values(array_filter($todos, fn ($c) => ! empty($c['para']) && GymPerfil::aplica($c['para'], $user)));
            if ($suyos && $dia % 2 === 0) {
                return $suyos[intdiv($dia, 2) % count($suyos)];
            }
        }

        return $generales[$dia % count($generales)];
    }

    public static function alMarcarSerie(WorkoutSet $set): array
    {
        if ($set->warmup) {
            return []; // un calentamiento no dice nada de cómo entrenas
        }

        return self::revisar('serie', $set->workout, ['serie' => $set]);
    }

    public static function alEmpezar(Workout $workout): array
    {
        return self::revisar('inicio', $workout);
    }

    public static function alTerminar(Workout $workout): array
    {
        return self::revisar('final', $workout);
    }

    /** Corre los detectores del momento y devuelve las alertas nuevas (ya con el texto listo). */
    private static function revisar(string $momento, Workout $workout, array $contexto = []): array
    {
        $user = $workout->user;
        $vistas = $workout->alerts ?? [];
        $silenciadas = $user->muted_alerts ?? [];
        $nuevas = [];

        foreach (self::lista()['alertas'] as $regla) {
            if ($regla['momento'] !== $momento || in_array($regla['id'], $vistas, true) || in_array($regla['id'], $silenciadas, true)) {
                continue;
            }

            $metodo = Str::camel($regla['detector']);
            if (! method_exists(self::class, $metodo)) {
                Log::warning("Alerta del gym con detector desconocido: {$regla['detector']}");

                continue;
            }

            $datos = self::$metodo($user, $workout, $regla['parametros'] ?? [], $contexto);
            if ($datos === null) {
                continue;
            }

            $nuevas[] = self::armar($regla, $datos);
            $vistas[] = $regla['id'];
        }

        if ($nuevas) {
            $workout->forceFill(['alerts' => $vistas])->saveQuietly();
        }

        return $nuevas;
    }

    /** Reemplaza {variables} en los textos. */
    private static function armar(array $regla, array $datos): array
    {
        $reemplazos = collect($datos)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => is_float($v) ? Gym::kg($v) : (string) $v])->all();
        $texto = fn (?string $t) => $t === null ? null : strtr($t, $reemplazos);

        return [
            'id' => $regla['id'],
            'nivel' => $regla['nivel'],
            'titulo' => $texto($regla['titulo']),
            'mensaje' => $texto($regla['mensaje']),
            'consejo' => $texto($regla['consejo'] ?? null),
        ];
    }

    // =====================================================================
    // Ayudas: historial del usuario
    // =====================================================================

    /** Series hechas de entrenos ya terminados (sin contar el actual). */
    private static function historial(User $user, ?Workout $excepto = null)
    {
        return WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->whereNotNull('workouts.finished_at')
            ->when($excepto, fn ($q) => $q->where('workouts.id', '!=', $excepto->id))
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false);
    }

    private static function entrenosTerminados(User $user, Workout $actual): int
    {
        return $user->workouts()->whereNotNull('finished_at')->where('id', '!=', $actual->id)->count();
    }

    private static function mejorPeso(User $user, int $ejercicio, Workout $actual): float
    {
        return (float) self::historial($user, $actual)->where('workout_sets.exercise_id', $ejercicio)->max('workout_sets.weight');
    }

    /** Días desde el último entreno terminado (null si nunca ha entrenado). */
    private static function diasSinEntrenar(User $user, Workout $actual): ?int
    {
        $ultimo = $user->workouts()->whereNotNull('finished_at')->where('id', '!=', $actual->id)->max('finished_at');

        return $ultimo ? (int) floor(\Illuminate\Support\Carbon::parse($ultimo)->diffInDays($actual->started_at, true)) : null;
    }

    /** Series hechas por grupo muscular desde una fecha (incluye el entreno actual si ya tiene series hechas). */
    private static function seriesPorMusculo(User $user, \DateTimeInterface $desde): Collection
    {
        return WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->join('exercises', 'exercises.id', '=', 'workout_sets.exercise_id')
            ->where('workouts.user_id', $user->id)
            ->where('workouts.started_at', '>=', $desde)
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
            ->groupBy('exercises.muscle')
            ->selectRaw('exercises.muscle, count(*) as series')
            ->pluck('series', 'muscle')
            ->map(fn ($n) => (int) $n);
    }

    /** Límite de peso para principiantes según el nombre del ejercicio. */
    private static function limite(string $nombre, array $p): float
    {
        $nombre = Str::lower(Str::ascii($nombre));
        foreach ($p['limites'] ?? [] as $l) {
            foreach ($l['nombres'] as $clave) {
                if (str_contains($nombre, Str::lower(Str::ascii($clave)))) {
                    return (float) $l['kg'];
                }
            }
        }

        return (float) ($p['kg_por_defecto'] ?? 50);
    }

    /** ¿El nombre del ejercicio contiene alguna de las palabras clave? (sin tildes ni mayúsculas) */
    private static function coincide(string $nombre, array $claves): bool
    {
        $nombre = Str::lower(Str::ascii($nombre));
        foreach ($claves as $clave) {
            if (str_contains($nombre, Str::lower(Str::ascii($clave)))) {
                return true;
            }
        }

        return false;
    }

    /** Series hechas (con su ejercicio y fecha) de los entrenos de los últimos días. */
    private static function seriesRecientes(User $user, int $dias): Collection
    {
        return WorkoutSet::query()
            ->join('workouts', 'workouts.id', '=', 'workout_sets.workout_id')
            ->where('workouts.user_id', $user->id)
            ->where('workouts.started_at', '>=', now()->subDays($dias))
            ->where('workout_sets.done', true)->where('workout_sets.warmup', false)
            ->with('exercise')
            ->get(['workout_sets.*', 'workouts.started_at as fecha']);
    }

    /** 'aislado', 'compuesto' o null (no se sabe) según el nombre del ejercicio. */
    public static function tipo(string $nombre): ?string
    {
        $tipos = self::lista()['tipos_de_ejercicio'];

        return match (true) {
            self::coincide($nombre, $tipos['aislados']) => 'aislado',
            self::coincide($nombre, $tipos['compuestos']) => 'compuesto',
            default => null,
        };
    }

    public static function unilateral(string $nombre): bool
    {
        return self::coincide($nombre, self::lista()['tipos_de_ejercicio']['unilaterales']);
    }

    private static function entrenosDesde(User $user, int $dias): int
    {
        return $user->workouts()->whereNotNull('finished_at')->where('started_at', '>=', now()->subDays($dias))->count();
    }

    /** Semanas hacia atrás de una serie de seriesRecientes(): 0 = los últimos 7 días, 1 = los 7 anteriores… */
    private static function semana($serie): int
    {
        return (int) floor(\Illuminate\Support\Carbon::parse($serie->fecha, 'UTC')->diffInDays(now(), true) / 7);
    }

    /** Lista bonita: "A, B y C". */
    private static function enumerar(Collection $cosas): string
    {
        return $cosas->count() > 1 ? $cosas->slice(0, -1)->implode(', ').' y '.$cosas->last() : (string) $cosas->first();
    }

    private static function plural(int $n, string $uno, string $varios): string
    {
        return $n === 1 ? $uno : $varios;
    }

    // =====================================================================
    // Detectores. Cada uno recibe (usuario, entreno, parámetros del JSON, contexto)
    // y devuelve null (todo bien) o los datos para el mensaje.
    // =====================================================================

    // ---------- Con el perfil del gym (edad, limitaciones, objetivo) ----------

    /** Menor de edad con más peso del recomendable (fracción de su peso corporal). */
    private static function menorPesoAlto(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $tope = $s->weight ? GymPerfil::topeMenor($user, $s->exercise->name) : null;
        if (! $tope || $s->weight <= $tope) {
            return null;
        }

        return ['edad' => GymPerfil::edad($user), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name, 'tope' => $tope];
    }

    /** Menor de edad haciendo series de 1 a 3 reps con peso considerable (intentos de máximo). */
    private static function menorMaximos(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        if (! GymPerfil::esMenor($user) || ! $s->reps || $s->reps > $p['max_reps'] || ! $s->weight) {
            return null;
        }
        $tope = GymPerfil::topeMenor($user, $s->exercise->name);
        if ($tope && $s->weight < $tope * $p['porcentaje_tope'] / 100) {
            return null;
        }

        return ['reps' => $s->reps, 'reps_texto' => self::plural($s->reps, 'repetición', 'repeticiones'), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name, 'edad' => GymPerfil::edad($user)];
    }

    /** 60 años o más con series de 1 a 3 reps en un compuesto. */
    private static function mayorMaximos(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $edad = GymPerfil::edad($user);
        if ($edad === null || $edad < $p['edad_min'] || ! $s->reps || $s->reps > $p['max_reps'] || ! $s->weight || self::tipo($s->exercise->name) !== 'compuesto') {
            return null;
        }

        return ['reps' => $s->reps, 'reps_texto' => self::plural($s->reps, 'repetición', 'repeticiones'), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name];
    }

    /** Ejercicio que carga una zona que la persona marcó como sensible. */
    private static function limitacionEjercicio(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        foreach (GymPerfil::limitaciones($user) as $limitacion) {
            $z = $p['zonas'][$limitacion] ?? null;
            if ($z && self::coincide($s->exercise->name, $z['nombres'])) {
                return ['ejercicio' => $s->exercise->name, 'zona' => $z['zona'], 'cuidado' => $z['cuidado'], 'alternativa' => $z['alternativa']];
            }
        }

        return null;
    }

    /** Recordatorio por una condición de salud: en el primer entreno y luego cada N. */
    private static function condicionSalud(User $user, Workout $w, array $p, array $c): ?array
    {
        if (! GymPerfil::tiene($user, $p['limitacion'])) {
            return null;
        }

        return self::entrenosTerminados($user, $w) % $p['cada_entrenos'] === 0 ? [] : null;
    }

    /** Al terminar: la mayoría de las series no va con el objetivo (fuerza con reps altas, músculo con reps muy bajas). */
    private static function objetivoReps(User $user, Workout $w, array $p, array $c): ?array
    {
        if ($user->gym_objective !== $p['objetivo']) {
            return null;
        }
        $reps = $w->sets()->where('done', true)->where('warmup', false)->where('reps', '>', 0)
            ->whereHas('exercise', fn ($q) => $q->whereNotIn('muscle', ['cardio', 'core', 'otro']))
            ->pluck('reps');
        if ($reps->count() < $p['min_series']) {
            return null;
        }
        $fuera = isset($p['reps_desde'])
            ? $reps->filter(fn ($r) => $r >= $p['reps_desde'])
            : $reps->filter(fn ($r) => $r <= $p['reps_hasta']);
        $porcentaje = (int) round($fuera->count() / $reps->count() * 100);

        return $porcentaje >= $p['porcentaje']
            ? ['porcentaje' => $porcentaje, 'reps_desde' => $p['reps_desde'] ?? '', 'reps_hasta' => $p['reps_hasta'] ?? '']
            : null;
    }

    // ---------- Al marcar una serie ----------

    private static function principiantePesoAlto(User $user, Workout $w, array $p, array $c): ?array
    {
        // Con experiencia no es principiante; a un menor lo cuida "menor-mucho-peso" (más preciso)
        if (GymPerfil::conExperiencia($user) || GymPerfil::esMenor($user)) {
            return null;
        }
        $s = $c['serie'];
        $entrenos = self::entrenosTerminados($user, $w) + 1; // contando el de hoy
        if ($entrenos > $p['max_entrenos'] || ! $s->weight || $s->weight <= self::limite($s->exercise->name, $p)) {
            return null;
        }

        return ['entrenos' => $entrenos, 'entrenos_texto' => self::plural($entrenos, 'entreno', 'entrenos'), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name];
    }

    private static function saltoDePeso(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $mejor = self::mejorPeso($user, $s->exercise_id, $w);
        if (! $mejor || ! $s->weight || $s->weight - $mejor < $p['min_kg'] || $s->weight <= $mejor * (1 + $p['porcentaje'] / 100)) {
            return null;
        }

        return ['ejercicio' => $s->exercise->name, 'anterior' => $mejor, 'peso' => (float) $s->weight, 'porcentaje' => (int) round(($s->weight / $mejor - 1) * 100)];
    }

    private static function maximosPrincipiante(User $user, Workout $w, array $p, array $c): ?array
    {
        if (GymPerfil::conExperiencia($user) || GymPerfil::esMenor($user)) {
            return null;
        }
        $s = $c['serie'];
        $entrenos = self::entrenosTerminados($user, $w) + 1;
        if ($entrenos > $p['max_entrenos'] || ! $s->reps || $s->reps > $p['max_reps'] || (float) $s->weight < $p['min_kg']) {
            return null;
        }

        return ['reps' => $s->reps, 'reps_texto' => self::plural($s->reps, 'repetición', 'repeticiones'), 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name, 'entrenos' => $entrenos];
    }

    private static function pausaPesoCompleto(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $dias = self::diasSinEntrenar($user, $w);
        if ($dias === null || $dias < $p['dias_pausa'] || ! $s->weight) {
            return null;
        }
        $mejor = self::mejorPeso($user, $s->exercise_id, $w);
        if (! $mejor || $s->weight < $mejor * $p['porcentaje_seguro'] / 100) {
            return null;
        }

        return ['dias' => $dias, 'peso' => (float) $s->weight, 'ejercicio' => $s->exercise->name, 'anterior' => $mejor];
    }

    private static function sinCalentar(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $otrasHechas = $w->sets()->where('done', true)->where('id', '!=', $s->id)->exists();
        if ($otrasHechas || ! $s->weight) {
            return null;
        }
        $mejor = self::mejorPeso($user, $s->exercise_id, $w);
        if ($mejor < $p['min_kg'] || $s->weight < $mejor * $p['porcentaje'] / 100) {
            return null;
        }

        return ['ejercicio' => $s->exercise->name, 'peso' => (float) $s->weight];
    }

    private static function repsMuyAltas(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        if (! $s->reps || $s->reps < $p['min_reps'] || in_array($s->exercise->muscle, $p['excluir_musculos'] ?? [], true)) {
            return null;
        }

        return ['reps' => $s->reps, 'ejercicio' => $s->exercise->name];
    }

    private static function descansoMuyCorto(User $user, Workout $w, array $p, array $c): ?array
    {
        $series = $w->sets()->where('done', true)->where('warmup', false)->whereNotNull('done_at')->reorder('done_at')->get(['position', 'done_at', 'superset']);
        $grupos = $w->load('sets')->superseries();
        $cortos = 0;
        for ($i = 1; $i < $series->count(); $i++) {
            [$antes, $ahora] = [$series[$i - 1], $series[$i]];
            // En una superserie se pasa de un ejercicio al otro sin descanso: eso no cuenta
            $grupo = $grupos[$antes->position] ?? null;
            if ($grupo !== null && $antes->position !== $ahora->position && ($grupos[$ahora->position] ?? null) === $grupo) {
                continue;
            }
            if ($antes->done_at->diffInSeconds($ahora->done_at, true) < $p['segundos']) {
                $cortos++;
            }
        }

        return $cortos >= $p['veces'] ? ['segundos' => $p['segundos']] : null;
    }

    private static function demasiadasSeries(User $user, Workout $w, array $p, array $c): ?array
    {
        $n = $w->sets()->where('done', true)->where('warmup', false)->count();

        return $n >= $p['series'] ? ['series' => $n] : null;
    }

    /**
     * Series de trabajo con RIR anotado de los últimos días. Solo si este entreno también
     * tiene RIR (si dejó de anotarlo, no se le habla de algo que ya no registra).
     */
    private static function conRir(User $user, Workout $w, array $p): ?Collection
    {
        if ($w->sets()->where('done', true)->where('warmup', false)->whereNotNull('rir')->count() < 3) {
            return null;
        }
        $series = self::seriesRecientes($user, $p['dias'])->whereNotNull('rir');

        return $series->count() >= $p['min_series'] ? $series : null;
    }

    private static function lejosDelFallo(User $user, Workout $w, array $p, array $c): ?array
    {
        if (! $series = self::conRir($user, $w, $p)) {
            return null;
        }
        $lejos = $series->where('rir', '>=', $p['rir'])->count();
        $porcentaje = (int) round($lejos / $series->count() * 100);

        return $porcentaje >= $p['porcentaje'] ? ['porcentaje' => $porcentaje, 'series' => $lejos, 'total' => $series->count()] : null;
    }

    private static function siempreAlFallo(User $user, Workout $w, array $p, array $c): ?array
    {
        if (! $series = self::conRir($user, $w, $p)) {
            return null;
        }
        $fallo = $series->where('rir', 0);
        $porcentaje = (int) round($fallo->count() / $series->count() * 100);
        if ($porcentaje < $p['porcentaje']) {
            return null;
        }
        $compuestos = $fallo->filter(fn ($s) => self::tipo($s->exercise->name) === 'compuesto')->count();

        return [
            'porcentaje' => $porcentaje,
            'compuestos' => $compuestos ? ', '.($compuestos === 1 ? 'incluida 1' : "incluidas {$compuestos}").' de ejercicios compuestos' : '',
        ];
    }

    private static function entrenoEterno(User $user, Workout $w, array $p, array $c): ?array
    {
        if ($w->minutos() < $p['minutos']) {
            return null;
        }
        $horas = intdiv($p['minutos'], 60);

        return ['minutos' => $p['minutos'], 'horas' => $horas.' '.self::plural($horas, 'hora', 'horas')];
    }

    // ---------- Al empezar ----------

    private static function sinDiasDeDescanso(User $user, Workout $w, array $p, array $c): ?array
    {
        $tz = Zona::actual();
        $dias = $user->workouts()
            ->whereNotNull('finished_at')
            ->where('started_at', '>=', now()->subDays($p['dias'] - 1)->startOfDay())
            ->pluck('started_at')
            ->map(fn ($f) => $f->copy()->setTimezone($tz)->toDateString())
            ->push(Zona::ahora()->toDateString())
            ->unique()
            ->count();

        return $dias >= $p['entrenos'] ? ['entrenos' => $dias, 'dias' => $p['dias']] : null;
    }

    private static function mismoMusculoSeguido(User $user, Workout $w, array $p, array $c): ?array
    {
        $hoy = $w->sets()->with('exercise')->get()->pluck('exercise.muscle')->unique();
        if ($hoy->isEmpty()) {
            return null;
        }

        $recientes = self::historial($user, $w)
            ->join('exercises', 'exercises.id', '=', 'workout_sets.exercise_id')
            ->where('workouts.finished_at', '>=', now()->subHours($p['horas']))
            ->whereIn('exercises.muscle', $p['musculos'])
            ->groupBy('exercises.muscle')
            ->selectRaw('exercises.muscle, count(*) as series')
            ->pluck('series', 'muscle');

        foreach ($recientes as $musculo => $series) {
            if ($series >= $p['min_series'] && $hoy->contains($musculo)) {
                return ['horas' => $p['horas'], 'series' => (int) $series, 'musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo)];
            }
        }

        return null;
    }

    private static function vueltaTrasPausa(User $user, Workout $w, array $p, array $c): ?array
    {
        $dias = self::diasSinEntrenar($user, $w);

        return $dias !== null && $dias >= $p['dias'] ? ['dias' => $dias] : null;
    }

    // ---------- Al terminar ----------

    private static function saltarsePierna(User $user, Workout $w, array $p, array $c): ?array
    {
        $desde = now()->subDays($p['dias']);
        if ($user->workouts()->whereNotNull('finished_at')->where('started_at', '>=', $desde)->count() < $p['min_entrenos']) {
            return null;
        }
        $m = self::seriesPorMusculo($user, $desde);
        $pierna = ($m['pierna'] ?? 0) + ($m['gluteo'] ?? 0);
        $torso = ($m['pecho'] ?? 0) + ($m['espalda'] ?? 0) + ($m['hombro'] ?? 0) + ($m['brazo'] ?? 0);

        return $pierna === 0 && $torso >= $p['min_series_torso'] ? ['dias' => $p['dias'], 'series_torso' => $torso] : null;
    }

    private static function empujeSinJalon(User $user, Workout $w, array $p, array $c): ?array
    {
        $m = self::seriesPorMusculo($user, now()->subDays($p['dias']));
        $empuje = ($m['pecho'] ?? 0) + ($m['hombro'] ?? 0);
        $jalon = $m['espalda'] ?? 0;

        return $empuje >= $p['min_series_empuje'] && $empuje > $jalon * $p['proporcion'] ? ['empuje' => $empuje, 'jalon' => $jalon] : null;
    }

    private static function estancado(User $user, Workout $w, array $p, array $c): ?array
    {
        foreach ($w->sets()->where('done', true)->where('warmup', false)->with('exercise')->get()->groupBy('exercise_id') as $ejercicio => $series) {
            // Los últimos N entrenos con este ejercicio (incluye el de hoy, ya terminado)
            $ids = self::historial($user)
                ->where('workout_sets.exercise_id', $ejercicio)
                ->groupBy('workouts.id')
                ->orderByDesc(\Illuminate\Support\Facades\DB::raw('max(workouts.started_at)'))
                ->limit($p['sesiones'])
                ->pluck('workouts.id');
            if ($ids->count() < $p['sesiones']) {
                continue;
            }

            // De cada uno: mejor peso y la serie con más repeticiones a ese peso
            $sesiones = WorkoutSet::whereIn('workout_id', $ids)->where('exercise_id', $ejercicio)->where('done', true)->where('warmup', false)->get()
                ->groupBy('workout_id')
                ->map(function ($s) {
                    $mejor = (float) $s->max('weight');

                    return ['peso' => $mejor, 'reps' => (int) $s->filter(fn ($x) => (float) $x->weight === $mejor)->max('reps')];
                });

            // Estancado = mismo peso en todos y las repeticiones no subieron (subir reps también es progresar)
            $pesos = $sesiones->pluck('peso')->unique();
            $reps = $ids->map(fn ($id) => $sesiones[$id]['reps']); // de la más reciente a la más vieja
            if ($pesos->count() === 1 && $pesos->first() > 0 && $reps->first() <= $reps->last()) {
                return ['ejercicio' => $series->first()->exercise->name, 'sesiones' => $p['sesiones'], 'peso' => $pesos->first()];
            }
        }

        return null;
    }

    private static function volumenSemanalExcesivo(User $user, Workout $w, array $p, array $c): ?array
    {
        $m = self::seriesPorMusculo($user, now()->subDays($p['dias']))->except(['cardio', 'otro'])->sortDesc();
        $musculo = $m->keys()->first();

        return $musculo && $m[$musculo] > $p['series']
            ? ['musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo), 'series' => $m[$musculo]]
            : null;
    }

    // ---------- Agregados de la segunda lista ----------

    /** Serie: 3 o más básicos pesados (pocas reps) el mismo día. */
    private static function basicosPesadosMismoDia(User $user, Workout $w, array $p, array $c): ?array
    {
        $nombres = $w->sets()->where('done', true)->where('warmup', false)->where('weight', '>', 0)->whereBetween('reps', [1, $p['max_reps']])
            ->with('exercise')->get()
            ->pluck('exercise.name')->unique()
            ->filter(fn ($n) => self::coincide($n, $p['basicos']))
            ->values();

        return $nombres->count() >= $p['cantidad'] ? ['ejercicios' => self::enumerar($nombres)] : null;
    }

    /** Serie: más de la mitad de los descansos (entre series del mismo ejercicio) pasan de X minutos. */
    private static function descansosEternos(User $user, Workout $w, array $p, array $c): ?array
    {
        $pausas = $w->sets()->where('done', true)->whereNotNull('done_at')->reorder('done_at')->get()
            ->groupBy('exercise_id')
            ->flatMap(function ($series) {
                $t = $series->pluck('done_at')->values();

                return $t->slice(1)->values()->map(fn ($x, $i) => $t[$i]->diffInSeconds($x, true));
            })
            // Pausas de más de media hora no cuentan: seguramente anotó después
            ->filter(fn ($s) => $s <= $p['max_minutos'] * 60);

        if ($pausas->count() < $p['min_pausas']) {
            return null;
        }
        $largas = $pausas->filter(fn ($s) => $s > $p['minutos'] * 60)->count();

        return $largas > $pausas->count() / 2 ? ['minutos' => $p['minutos']] : null;
    }

    /** Final: mucha espalda pero ningún jalón vertical. */
    private static function sinJalonVertical(User $user, Workout $w, array $p, array $c): ?array
    {
        $espalda = self::seriesRecientes($user, $p['dias'])->filter(fn ($s) => $s->exercise->muscle === 'espalda');
        if ($espalda->count() < $p['min_series_espalda']) {
            return null;
        }

        return $espalda->contains(fn ($s) => self::coincide($s->exercise->name, $p['verticales']))
            ? null
            : ['dias' => $p['dias'], 'series' => $espalda->count()];
    }

    /** Final: casi todas las series del mes en sábado o domingo. */
    private static function soloFinesDeSemana(User $user, Workout $w, array $p, array $c): ?array
    {
        if ($user->workouts()->whereNotNull('finished_at')->where('started_at', '>=', now()->subDays($p['dias']))->count() < $p['min_entrenos']) {
            return null;
        }
        $series = self::seriesRecientes($user, $p['dias']);
        $tz = Zona::actual();
        $finde = $series->filter(fn ($s) => \Illuminate\Support\Carbon::parse($s->fecha, 'UTC')->setTimezone($tz)->isWeekend())->count();
        $porcentaje = $series->count() ? (int) round($finde / $series->count() * 100) : 0;

        return $porcentaje >= $p['porcentaje'] ? ['porcentaje' => $porcentaje] : null;
    }

    /** Final: varias semanas sin una sola serie de brazo. */
    private static function saltarseBrazo(User $user, Workout $w, array $p, array $c): ?array
    {
        $desde = now()->subDays($p['dias']);
        if ($user->workouts()->whereNotNull('finished_at')->where('started_at', '>=', $desde)->count() < $p['min_entrenos']) {
            return null;
        }
        $m = self::seriesPorMusculo($user, $desde);
        $torso = ($m['pecho'] ?? 0) + ($m['espalda'] ?? 0) + ($m['hombro'] ?? 0);

        return ($m['brazo'] ?? 0) === 0 && $torso >= $p['min_series_torso'] ? ['dias' => $p['dias']] : null;
    }

    /** Final: bajó mucho el peso respecto al entreno anterior del mismo ejercicio. */
    private static function bajonDePeso(User $user, Workout $w, array $p, array $c): ?array
    {
        foreach ($w->sets()->where('done', true)->where('warmup', false)->with('exercise')->get()->groupBy('exercise_id') as $ejercicio => $series) {
            $hoy = (float) $series->max('weight');
            $anterior = self::historial($user, $w)
                ->where('workout_sets.exercise_id', $ejercicio)
                ->where('workouts.started_at', '<', $w->started_at)
                ->where('workouts.started_at', '>=', $w->started_at->copy()->subDays($p['dias']))
                ->groupBy('workouts.id')
                ->orderByDesc(\Illuminate\Support\Facades\DB::raw('max(workouts.started_at)'))
                ->selectRaw('max(workout_sets.weight) as mejor')
                ->value('mejor');

            if ($anterior && $anterior >= $p['min_kg'] && $hoy > 0 && $hoy < $anterior * (1 - $p['porcentaje'] / 100)) {
                return ['ejercicio' => $series->first()->exercise->name, 'antes' => (float) $anterior, 'ahora' => $hoy];
            }
        }

        return null;
    }

    /** Final: semanas con todas las series en el mismo rango estrecho de repeticiones. */
    private static function mismoRangoReps(User $user, Workout $w, array $p, array $c): ?array
    {
        if ($user->workouts()->whereNotNull('finished_at')->where('started_at', '>=', now()->subDays($p['dias']))->count() < $p['min_entrenos']) {
            return null;
        }
        $reps = self::seriesRecientes($user, $p['dias'])
            ->filter(fn ($s) => $s->weight > 0 && $s->reps > 0 && ! in_array($s->exercise->muscle, $p['excluir_musculos'] ?? [], true))
            ->pluck('reps');

        return $reps->isNotEmpty() && $reps->max() - $reps->min() <= $p['ancho'] ? ['min' => $reps->min(), 'max' => $reps->max()] : null;
    }

    /** Final: las últimas veces que hizo esta rutina quedaron series sin hacer. */
    private static function seriesIncompletas(User $user, Workout $w, array $p, array $c): ?array
    {
        $rutina = $w->routine()->with('exercises')->first();
        if (! $rutina || $rutina->exercises->isEmpty()) {
            return null;
        }
        $ultimos = $user->workouts()->where('routine_id', $rutina->id)->whereNotNull('finished_at')
            ->latest('started_at')->limit($p['veces'])->with('sets')->get();
        if ($ultimos->count() < $p['veces']) {
            return null;
        }

        // Los ejercicios que se saltó todas las veces los avisa "ejercicio-abandonado", no esta
        $plan = $rutina->exercises->mapWithKeys(fn ($e) => [$e->id => $e->pivot->sets])
            ->filter(fn ($series, $ejercicio) => $ultimos->contains(fn ($x) => $x->sets->where('exercise_id', $ejercicio)->where('done', true)->where('warmup', false)->isNotEmpty()));

        $incompleto = fn ($entreno) => $plan->contains(fn ($series, $ejercicio) => $entreno->sets->where('exercise_id', $ejercicio)->where('done', true)->where('warmup', false)->count() < $series);

        return $ultimos->every($incompleto) ? ['veces' => $p['veces'], 'rutina' => $rutina->name] : null;
    }

    /** Final: mucho cuádriceps y nada de femoral o glúteo. */
    private static function sinTrenPosterior(User $user, Workout $w, array $p, array $c): ?array
    {
        $series = self::seriesRecientes($user, $p['dias']);
        $posterior = $series->contains(fn ($s) => $s->exercise->muscle === 'gluteo' || self::coincide($s->exercise->name, $p['posterior']));
        $cuadriceps = $series->filter(fn ($s) => self::coincide($s->exercise->name, $p['cuadriceps']))->count();

        return ! $posterior && $cuadriceps >= $p['min_series_cuadriceps'] ? ['dias' => $p['dias'], 'series' => $cuadriceps] : null;
    }

    // ---------- Agregados de la tercera lista ----------

    /** Serie: primera serie de un compuesto después de varias series de aislados que lo cansan. */
    private static function aisladoAntesDeCompuesto(User $user, Workout $w, array $p, array $c): ?array
    {
        $s = $c['serie'];
        $cansan = $p['cansan'][$s->exercise->muscle] ?? [];
        if (! $cansan || self::tipo($s->exercise->name) !== 'compuesto') {
            return null;
        }
        $antes = $w->sets()->where('done', true)->where('warmup', false)->where('id', '!=', $s->id)->with('exercise')->get();
        if ($antes->contains('exercise_id', $s->exercise_id)) {
            return null; // solo en la primera serie del compuesto
        }

        $aislados = $antes->filter(fn ($x) => self::tipo($x->exercise->name) === 'aislado' && self::coincide($x->exercise->name, $cansan));

        return $aislados->count() >= $p['min_series']
            ? ['ejercicio' => $s->exercise->name, 'series' => $aislados->count(), 'aislados' => self::enumerar($aislados->pluck('exercise.name')->unique()->values())]
            : null;
    }

    /** Final: un mes de puros aislados, ningún compuesto. */
    private static function sinCompuestos(User $user, Workout $w, array $p, array $c): ?array
    {
        if (self::entrenosDesde($user, $p['dias']) < $p['min_entrenos']) {
            return null;
        }
        $tipos = self::seriesRecientes($user, $p['dias'])
            ->reject(fn ($s) => in_array($s->exercise->muscle, $p['excluir_musculos'] ?? [], true))
            ->map(fn ($s) => self::tipo($s->exercise->name));
        $aislados = $tipos->filter(fn ($t) => $t === 'aislado')->count();

        return ! $tipos->contains('compuesto') && $aislados >= $p['min_series'] ? ['dias' => $p['dias'], 'series' => $aislados] : null;
    }

    /** Final: muchos entrenos y ningún ejercicio a una pierna o un brazo. */
    private static function sinUnilaterales(User $user, Workout $w, array $p, array $c): ?array
    {
        $entrenos = self::entrenosDesde($user, $p['dias']);
        if ($entrenos < $p['min_entrenos']) {
            return null;
        }

        return self::seriesRecientes($user, $p['dias'])->contains(fn ($s) => self::unilateral($s->exercise->name))
            ? null
            : ['entrenos' => $entrenos];
    }

    /** Final: un ejercicio de la rutina que antes hacía y se saltó las últimas N veces. */
    private static function ejercicioAbandonado(User $user, Workout $w, array $p, array $c): ?array
    {
        $rutina = $w->routine()->with('exercises')->first();
        if (! $rutina) {
            return null;
        }
        $entrenos = $user->workouts()->where('routine_id', $rutina->id)->whereNotNull('finished_at')
            ->latest('started_at')->with('sets')->get();
        $ultimos = $entrenos->take($p['veces']);
        $antes = $entrenos->slice($p['veces']);
        if ($ultimos->count() < $p['veces'] || $antes->isEmpty()) {
            return null;
        }

        $hecho = fn ($entreno, $id) => $entreno->sets->where('exercise_id', $id)->where('done', true)->where('warmup', false)->isNotEmpty();
        foreach ($rutina->exercises as $e) {
            if (! $ultimos->contains(fn ($x) => $hecho($x, $e->id)) && $antes->contains(fn ($x) => $hecho($x, $e->id))) {
                return ['ejercicio' => $e->name, 'rutina' => $rutina->name, 'veces' => $p['veces']];
            }
        }

        return null;
    }

    /** Final: las últimas N veces de la rutina, la mayoría de ejercicios en otro orden. */
    private static function ordenCambiado(User $user, Workout $w, array $p, array $c): ?array
    {
        $rutina = $w->routine()->with('exercises')->first();
        if (! $rutina) {
            return null;
        }
        $plan = $rutina->exercises->pluck('id');
        $ultimos = $user->workouts()->where('routine_id', $rutina->id)->whereNotNull('finished_at')
            ->latest('started_at')->limit($p['veces'])->with('sets')->get();
        if ($ultimos->count() < $p['veces']) {
            return null;
        }

        $desordenado = function ($entreno) use ($plan, $p) {
            $hechas = $entreno->sets->where('done', true);
            if ($hechas->contains(fn ($s) => $s->done_at === null)) {
                return false; // sin horas no se sabe el orden
            }
            // Orden real: por la hora de la primera serie de cada ejercicio. Plan: el de la rutina con esos mismos ejercicios.
            $real = $hechas->groupBy('exercise_id')->map(fn ($s) => $s->min(fn ($x) => $x->done_at->getTimestamp()))->sort()->keys()->intersect($plan)->values();
            $esperado = $plan->intersect($real)->values();
            if ($real->count() < $p['min_ejercicios']) {
                return false;
            }
            $movidos = $real->filter(fn ($id, $i) => $esperado[$i] !== $id)->count();

            return $movidos / $real->count() * 100 > $p['porcentaje'];
        };

        return $ultimos->every($desordenado) ? ['veces' => $p['veces'], 'rutina' => $rutina->name] : null;
    }

    /** Serie: 4 o más variantes del mismo movimiento hoy. */
    private static function variantesRepetidas(User $user, Workout $w, array $p, array $c): ?array
    {
        $nombres = $w->sets()->where('done', true)->where('warmup', false)->with('exercise')->get()->pluck('exercise.name')->unique();
        $actual = $c['serie']->exercise->name;

        foreach ($p['patrones'] as $patron) {
            $es = fn ($n) => self::coincide($n, $patron['claves']) && ! self::coincide($n, $patron['excluir'] ?? []);
            if (! $es($actual)) {
                continue;
            }
            $variantes = $nombres->filter($es)->values();
            if ($variantes->count() >= $p['cantidad']) {
                return ['cantidad' => $variantes->count(), 'patron' => $patron['nombre'], 'ejercicios' => self::enumerar($variantes)];
            }
        }

        return null;
    }

    /** Serie: saltos repetidos entre dos compuestos distintos casi sin pausa. */
    private static function superseriesPesadas(User $user, Workout $w, array $p, array $c): ?array
    {
        $hechas = $w->sets()->where('done', true)->where('warmup', false)->whereNotNull('done_at')->reorder('done_at')->with('exercise')->get()->values();
        $saltos = $hechas->slice(1)->filter(function ($s, $i) use ($hechas, $p) {
            $antes = $hechas[$i - 1];

            return $antes->exercise_id !== $s->exercise_id
                && $antes->done_at->diffInSeconds($s->done_at, true) < $p['segundos']
                && self::tipo($antes->exercise->name) === 'compuesto'
                && self::tipo($s->exercise->name) === 'compuesto';
        });
        if ($saltos->count() < $p['veces']) {
            return null;
        }
        $ultimo = $saltos->keys()->last();

        return ['a' => $hechas[$ultimo - 1]->exercise->name, 'b' => $hechas[$ultimo]->exercise->name, 'segundos' => $p['segundos']];
    }

    // ---------- Agregados de la cuarta lista ----------

    /** Final: un músculo con algo de trabajo pero muy poco, varias semanas seguidas (con cero lo avisan otras). */
    private static function volumenInsuficiente(User $user, Workout $w, array $p, array $c): ?array
    {
        $series = self::seriesRecientes($user, 7 * $p['semanas'])->groupBy(fn ($s) => self::semana($s));
        foreach (range(0, $p['semanas'] - 1) as $sem) {
            if (($series[$sem] ?? collect())->pluck('workout_id')->unique()->count() < $p['min_entrenos_semana']) {
                return null; // no entrenó con regularidad: no hay cómo juzgar
            }
        }

        foreach ($p['musculos'] as $musculo) {
            $porSemana = collect(range(0, $p['semanas'] - 1))->map(fn ($sem) => $series[$sem]->filter(fn ($s) => $s->exercise->muscle === $musculo)->count());
            if ($porSemana->sum() > 0 && $porSemana->max() < $p['min_series']) {
                return ['musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo), 'semanas' => $p['semanas'], 'min' => $p['min_series'], 'series' => $porSemana->sum()];
            }
        }

        return null;
    }

    /** Final: 8 semanas con un único ejercicio para un músculo. */
    private static function unSoloEjercicio(User $user, Workout $w, array $p, array $c): ?array
    {
        $desde = now()->subDays($p['dias']);
        if (! $user->workouts()->whereNotNull('finished_at')->where('started_at', '<=', $desde->copy()->addDays(7))->exists()) {
            return null; // todavía no lleva 8 semanas entrenando
        }

        $porMusculo = self::seriesRecientes($user, $p['dias'])
            ->reject(fn ($s) => in_array($s->exercise->muscle, $p['excluir_musculos'] ?? [], true))
            ->groupBy(fn ($s) => $s->exercise->muscle);
        foreach ($porMusculo as $musculo => $series) {
            $sesiones = $series->pluck('workout_id')->unique()->count();
            if ($series->pluck('exercise_id')->unique()->count() === 1 && $sesiones >= $p['min_sesiones']) {
                return ['musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo), 'ejercicio' => $series->first()->exercise->name, 'sesiones' => $sesiones];
            }
        }

        return null;
    }

    /** Final: la fuerza estimada (1RM) bajó en cada una de las últimas sesiones del ejercicio. */
    private static function rendimientoEnBajada(User $user, Workout $w, array $p, array $c): ?array
    {
        foreach ($w->sets()->where('done', true)->where('warmup', false)->with('exercise')->get()->groupBy('exercise_id') as $ejercicio => $series) {
            $ids = self::historial($user)
                ->where('workout_sets.exercise_id', $ejercicio)
                ->groupBy('workouts.id')
                ->orderByDesc(\Illuminate\Support\Facades\DB::raw('max(workouts.started_at)'))
                ->limit($p['sesiones'])
                ->pluck('workouts.id');
            if ($ids->count() < $p['sesiones']) {
                continue;
            }

            $rm = WorkoutSet::whereIn('workout_id', $ids)->where('exercise_id', $ejercicio)->where('done', true)->where('warmup', false)->get()
                ->groupBy('workout_id')
                ->map(fn ($s) => $s->max(fn ($x) => Gym::unaRep($x->weight, $x->reps)));
            $linea = $ids->reverse()->map(fn ($id) => $rm[$id])->values(); // de la más vieja a la de hoy

            $siempreBaja = $linea->slice(1)->every(fn ($v, $i) => $v < $linea[$i - 1]);
            if ($linea->first() > 0 && $siempreBaja && $linea->last() <= $linea->first() * (1 - $p['porcentaje'] / 100)) {
                return [
                    'ejercicio' => $series->first()->exercise->name,
                    'sesiones' => $p['sesiones'],
                    'antes' => round($linea->first(), 1),
                    'ahora' => round($linea->last(), 1),
                    'porcentaje' => (int) round((1 - $linea->last() / $linea->first()) * 100),
                ];
            }
        }

        return null;
    }

    /** Final: en 4 semanas hizo mucho menos de los entrenos que sus rutinas tienen planeados. */
    private static function entrenosSaltados(User $user, Workout $w, array $p, array $c): ?array
    {
        // Solo cuentan rutinas que ya existían al principio del periodo
        $planeados = $user->rutinasActivas()->where('created_at', '<=', now()->subDays($p['dias']))->get()
            ->sum(fn ($r) => count($r->days ?? [])) * intdiv($p['dias'], 7);
        if ($planeados < $p['min_planeados']) {
            return null;
        }
        $hechos = self::entrenosDesde($user, $p['dias']);

        return $hechos < $planeados * $p['porcentaje'] / 100 ? ['hechos' => $hechos, 'planeados' => $planeados] : null;
    }

    /** Final: varias semanas seguidas con casi todo el volumen de un músculo en un solo entreno. */
    private static function volumenConcentrado(User $user, Workout $w, array $p, array $c): ?array
    {
        $semanas = self::seriesRecientes($user, 7 * $p['semanas'])
            ->reject(fn ($s) => in_array($s->exercise->muscle, $p['excluir_musculos'] ?? [], true))
            ->groupBy(fn ($s) => self::semana($s));

        // Por semana: músculo => series del entreno donde más hizo (solo si se pasa del porcentaje)
        $concentrados = collect(range(0, $p['semanas'] - 1))->map(fn ($sem) => ($semanas[$sem] ?? collect())
            ->groupBy(fn ($s) => $s->exercise->muscle)
            ->map(function ($series) use ($p) {
                $max = $series->countBy('workout_id')->max();

                return $series->count() >= $p['min_series'] && $max / $series->count() * 100 >= $p['porcentaje'] ? $max : null;
            })
            ->filter());

        $musculo = $concentrados->map->keys()->reduce(fn ($comun, $k) => $comun === null ? $k : $comun->intersect($k))?->first();

        return $musculo
            ? ['musculo' => Str::lower(Exercise::MUSCULOS[$musculo] ?? $musculo), 'semanas' => $p['semanas'], 'series' => $concentrados[0][$musculo]]
            : null;
    }
}
