<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Perfil de la cuenta: @usuario, portada, foto, sesiones abiertas, exportar y borrar. */
class Perfil
{
    /** Portadas: colores (degradado suave) [nombre, color claro, color oscuro]. También "#rrggbb" (a tu gusto) o "propia" (la que subió). */
    public const PORTADAS = [
        'noche' => ['Medianoche', '#2b3480', '#0b0f2e'],
        'lavanda' => ['Lavanda', '#a9b1ff', '#5a52c9'],
        'galaxia' => ['Galaxia', '#7b3fe4', '#250d52'],
        'aurora' => ['Aurora', '#3ee0a8', '#14607a'],
        'oceano' => ['Océano', '#3a8dde', '#0d2a63'],
        'atardecer' => ['Atardecer', '#ff9a6b', '#b83f74'],
        'sakura' => ['Sakura', '#ffb3cf', '#c95a88'],
        'fuego' => ['Fuego', '#ff6a3d', '#851a1a'],
        'oro' => ['Oro', '#f6cf72', '#a8691a'],
        'bosque' => ['Bosque', '#4f9a6e', '#123526'],
        'grafito' => ['Grafito', '#5b6070', '#1f222a'],
        'eclipse' => ['Eclipse', '#2a2a35', '#050507'],
    ];

    /** Efectos que se mueven sobre toda la tarjeta (partials/perfil/efecto.blade.php). */
    public const EFECTOS = [
        'ninguno' => 'Ninguno',
        'fugaces' => 'Estrellas fugaces',
        'nieve' => 'Nieve',
        'luciernagas' => 'Luciérnagas',
        'petalos' => 'Pétalos',
        'burbujas' => 'Burbujas',
        'chispas' => 'Chispas',
        'corazones' => 'Corazones',
    ];

    public const FUENTES = ['normal' => 'Normal', 'elegante' => 'Elegante', 'redonda' => 'Redonda', 'codigo' => 'Código', 'ancha' => 'Ancha', 'manuscrita' => 'Manuscrita'];

    public const NOMBRES = ['solido' => 'Sólido', 'color' => 'Color', 'degradado' => 'Degradado', 'neon' => 'Neón', 'brillo' => 'Brillo'];

    /** Temas de la tarjeta: [nombre, tono principal, tono de fondo, intensidad 0-100]. */
    public const TEMAS = [
        'medianoche' => ['Medianoche', 232, 240, 70],
        'galaxia' => ['Galaxia', 275, 255, 70],
        'aurora' => ['Aurora', 160, 200, 65],
        'atardecer' => ['Atardecer', 18, 320, 80],
        'sakura' => ['Sakura', 335, 300, 62],
        'oceano' => ['Océano', 205, 222, 75],
        'fuego' => ['Fuego', 12, 0, 85],
        'oro' => ['Oro', 42, 28, 72],
        'menta' => ['Menta', 150, 172, 55],
        'grafito' => ['Grafito', 230, 230, 8],
    ];

    public const ESTILO = ['tema' => null, 'efecto' => 'ninguno', 'fuente' => 'normal', 'nombre' => 'solido'];

    /** El estilo guardado, siempre completo y válido. */
    public static function estilo(User $user): array
    {
        $e = array_merge(self::ESTILO, array_intersect_key((array) $user->profile_style, self::ESTILO));
        $e['efecto'] = isset(self::EFECTOS[$e['efecto']]) ? $e['efecto'] : 'ninguno';
        $e['fuente'] = isset(self::FUENTES[$e['fuente']]) ? $e['fuente'] : 'normal';
        $e['nombre'] = isset(self::NOMBRES[$e['nombre']]) ? $e['nombre'] : 'solido';
        $t = $e['tema'];
        $e['tema'] = is_array($t) && count($t) === 3 ? [(int) $t[0] % 360, (int) $t[1] % 360, max(0, min(100, (int) $t[2]))] : null;

        return $e;
    }

    /** Un color de la lista o uno a tu gusto (#rrggbb). */
    public static function esPortada(string $p): bool
    {
        return isset(self::PORTADAS[$p]) || (bool) preg_match('/^#[0-9a-f]{6}$/i', $p);
    }

    /** Los dos tonos del degradado de la portada (perfil.js hace la misma cuenta para "a tu gusto"). */
    public static function colores(string $p): array
    {
        if (preg_match('/^#[0-9a-f]{6}$/i', $p)) {
            return [self::mezclar($p, '#ffffff', .22), self::mezclar($p, '#000000', .38)];
        }
        [, $a, $b] = self::PORTADAS[$p] ?? self::PORTADAS['noche'];

        return [$a, $b];
    }

    private static function mezclar(string $c, string $con, float $f): string
    {
        [$a, $b] = [sscanf(strtolower($c), '#%02x%02x%02x'), sscanf($con, '#%02x%02x%02x')];

        return '#'.implode('', array_map(fn ($x, $y) => sprintf('%02x', (int) round($x + ($y - $x) * $f)), $a, $b));
    }

    /** Lo que muestra la tarjeta de perfil (la misma forma la usa perfil.js). */
    public static function tarjeta(User $user): array
    {
        $portada = $user->cover === 'propia' && $user->banner ? 'propia' : (self::esPortada((string) $user->cover) ? strtolower($user->cover) : 'noche');

        return [
            'nombre' => $user->name,
            'usuario' => $user->username,
            'pronombres' => $user->pronouns,
            'bio' => $user->bio,
            'estado' => ['emoji' => $user->status_emoji, 'texto' => $user->status_text],
            'portada' => $portada,
            'colores' => self::colores($portada),
            'banner' => $user->bannerUrl(),
            'foto' => $user->fotoUrl(),
            'inicial' => mb_strtoupper(mb_substr($user->name, 0, 1)),
            'desde' => $user->created_at?->toIso8601String(),
            'estilo' => self::estilo($user),
        ];
    }

    /** Lo que se ve debajo del nombre en la barra: el estado, si no el @usuario, si no el correo. */
    public static function subtitulo(User $user): string
    {
        if ($user->status_text || $user->status_emoji) {
            return trim($user->status_emoji.' '.$user->status_text);
        }

        return $user->username ? '@'.$user->username : $user->email;
    }

    /** Números al azar que siempre salen iguales para la misma semilla (estrellas, árboles, partículas). */
    public static function azar(int $semilla): \Closure
    {
        $s = $semilla * 7919 + 13;

        return function (float $min = 0, float $max = 1) use (&$s): float {
            $s = ($s * 1103515245 + 12345) & 0x7FFFFFFF;

            return round($min + ($s / 0x7FFFFFFF) * ($max - $min), 2);
        };
    }

    /** Nombres de usuario que no se pueden tomar. */
    public const RESERVADOS = ['admin', 'administrador', 'root', 'soporte', 'support', 'api', 'app', 'ayuda', 'help', 'nox', 'midnight', 'midnightrise', 'sistema', 'system', 'perfil', 'usuario', 'null', 'undefined', 'moderador', 'staff'];

    /** Normaliza "@Santi.Mantilla " → "santi.mantilla". */
    public static function limpiarUsuario(?string $u): string
    {
        return strtolower(ltrim(trim((string) $u), '@'));
    }

    /** null si sirve; si no, el motivo. */
    public static function problemaUsuario(string $u, ?User $yo = null): ?string
    {
        if (strlen($u) < 3) {
            return 'Usa al menos 3 caracteres.';
        }
        if (strlen($u) > 20) {
            return 'Máximo 20 caracteres.';
        }
        if (! preg_match('/^[a-z0-9._]+$/', $u)) {
            return 'Solo letras sin tilde, números, punto y guion bajo.';
        }
        if (preg_match('/^[._]|[._]$|\.\./', $u)) {
            return 'No puede empezar ni terminar con punto o guion bajo.';
        }
        if (in_array(str_replace(['.', '_'], '', $u), self::RESERVADOS, true)) {
            return 'Ese nombre está reservado.';
        }
        $ocupado = User::where('username', $u)->when($yo, fn ($q) => $q->whereKeyNot($yo->id))->exists();

        return $ocupado ? 'Ya alguien lo tiene. Prueba con otro.' : null;
    }

    /** Ideas de @usuario a partir del nombre (las que estén libres). */
    public static function sugerencias(User $user): array
    {
        $base = preg_replace('/[^a-z0-9]+/', '', strtolower(\Illuminate\Support\Str::ascii($user->name))) ?: 'luna';
        $base = substr($base, 0, 14);
        $partes = array_values(array_filter(preg_split('/\s+/', strtolower(\Illuminate\Support\Str::ascii($user->name)))));
        $ideas = [$base, isset($partes[1]) ? substr(preg_replace('/[^a-z0-9]/', '', $partes[0]).'.'.preg_replace('/[^a-z0-9]/', '', $partes[1]), 0, 20) : null, $base.'.rise', $base.'_'.random_int(10, 99), $base.random_int(100, 999)];

        return array_values(array_slice(array_filter(array_unique(array_filter($ideas)), fn ($u) => self::problemaUsuario($u, $user) === null), 0, 3));
    }

    public static function carpeta(int $userId): string
    {
        return "perfil/{$userId}";
    }

    /** Sesiones abiertas de la cuenta (la base de datos guarda las sesiones). */
    public static function sesiones(User $user, string $actual, ?\Illuminate\Http\Request $request = null): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }
        $lista = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn ($s) => [
                'id' => self::llaveSesion($s->id),
                'actual' => hash_equals($s->id, $actual),
                'dispositivo' => self::dispositivo((string) $s->user_agent),
                'ip' => $s->ip_address,
                'ultima' => Carbon::createFromTimestamp($s->last_activity)->toIso8601String(),
            ])->sortByDesc('actual')->values()->all();

        // Recién renovada (cambió la contraseña o cerró otras), la de aquí aún no está guardada
        if ($request && ! collect($lista)->contains('actual', true)) {
            array_unshift($lista, [
                'id' => self::llaveSesion($actual), 'actual' => true,
                'dispositivo' => self::dispositivo((string) $request->userAgent()),
                'ip' => $request->ip(), 'ultima' => now()->toIso8601String(),
            ]);
        }

        return $lista;
    }

    /** El id real de la sesión nunca sale al navegador: se usa una huella. */
    public static function llaveSesion(string $id): string
    {
        return substr(hash_hmac('sha256', $id, (string) config('app.key')), 0, 24);
    }

    /** "Chrome en Windows", "Safari en iPhone"… */
    public static function dispositivo(string $ua): array
    {
        $so = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'CrOS') => 'Chromebook',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'otro dispositivo',
        };
        $nav = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navegador',
        };
        $tipo = in_array($so, ['iPhone', 'Android'], true) ? 'celular' : ($so === 'iPad' ? 'tablet' : 'pc');

        return ['nombre' => "{$nav} en {$so}", 'tipo' => $tipo];
    }

    /** Cierra sesiones de la cuenta (todas menos la actual, o una sola). */
    public static function cerrarSesiones(User $user, string $actual, ?string $llave = null): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }
        $tabla = DB::table(config('session.table', 'sessions'));
        $ids = (clone $tabla)->where('user_id', $user->id)->pluck('id')
            ->filter(fn ($id) => ! hash_equals($id, $actual) && ($llave === null || hash_equals(self::llaveSesion($id), $llave)));

        return $ids->isEmpty() ? 0 : (clone $tabla)->whereIn('id', $ids->all())->delete();
    }

    /** Todos tus datos, para descargarlos. */
    public static function exportar(User $user): array
    {
        $sin = ['user_id'];
        $lista = fn ($rel, $with = []) => $user->{$rel}()->with($with)->get()->map(fn ($m) => collect($m->toArray())->except($sin)->all())->all();

        return [
            'exportado' => now()->toIso8601String(),
            'app' => config('app.name'),
            'cuenta' => collect($user->toArray())->only(['name', 'username', 'email', 'bio', 'pronouns', 'status_emoji', 'status_text', 'cover', 'profile_style', 'created_at', 'money_currency', 'timezone'])->all(),
            'cuerpo' => collect($user->toArray())->filter(fn ($v, $k) => str_starts_with($k, 'gym_') || str_starts_with($k, 'nut_'))->all(),
            'recordatorios' => ['grupos' => $lista('taskLists'), 'tareas' => $lista('tasks')],
            'calendario' => $lista('events'),
            'gym' => ['ejercicios' => $lista('exercises'), 'grupos' => GymGrupos::listo() ? $lista('routineGroups') : [], 'rutinas' => $lista('routines', ['exercises:id,name']), 'entrenos' => $lista('workouts', ['sets']), 'peso' => $lista('bodyWeights')],
            'deporte' => ['sesiones' => $lista('sportSessions'), 'deportes' => $lista('userSports'), 'metas' => $lista('sportGoals')],
            'alimentacion' => ['comidas' => $lista('foodEntries'), 'alimentos' => $lista('foods'), 'guardadas' => $lista('savedMeals'), 'favoritos' => $lista('foodFavorites'), 'agua' => $lista('waterDays')],
            'dinero' => ['cuentas' => $lista('moneyAccounts'), 'categorias' => $lista('moneyCategories'), 'movimientos' => $lista('moneyTransactions'), 'metas' => $lista('savingsGoals'), 'deudas' => $lista('debts'), 'fijos' => $lista('recurringPayments')],
            'musica' => ['canciones' => $lista('songs'), 'listas' => $lista('playlists', ['songs:id']), 'enlaces' => $lista('musicLinks'), 'enfoque' => $lista('focusSessions')],
        ];
    }

    /** Borra la cuenta con todos sus archivos. */
    public static function borrarCuenta(User $user): void
    {
        $id = $user->id;
        foreach (["recordatorios/{$id}", "musica/{$id}", "musica-tmp/{$id}", self::carpeta($id)] as $dir) {
            Storage::deleteDirectory($dir);
        }
        if ($user->rec_tono_archivo) {
            Storage::delete($user->rec_tono_archivo);
        }
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $id)->delete();
        }
        $user->delete(); // lo demás se va en cascada
    }
}
