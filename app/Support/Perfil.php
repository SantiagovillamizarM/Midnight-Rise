<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Perfil de la cuenta: @usuario, portada, foto, sesiones abiertas, exportar y borrar. */
class Perfil
{
    /** Portadas: clave => [nombre, degradado CSS]. */
    public const PORTADAS = [
        'noche' => ['Medianoche', 'linear-gradient(135deg, #1b1f4b 0%, #3b3f9e 55%, #9aa6ff 100%)'],
        'galaxia' => ['Galaxia', 'linear-gradient(135deg, #1a0f33 0%, #5b2a86 50%, #c79bff 100%)'],
        'aurora' => ['Aurora', 'linear-gradient(135deg, #062a2a 0%, #127a6a 50%, #7fe0a8 100%)'],
        'oceano' => ['Océano', 'linear-gradient(135deg, #04182e 0%, #0d5a8c 55%, #7cc8ff 100%)'],
        'atardecer' => ['Atardecer', 'linear-gradient(135deg, #2b0f24 0%, #a3365a 50%, #ffb38a 100%)'],
        'fuego' => ['Fuego', 'linear-gradient(135deg, #2a0a05 0%, #a8321a 50%, #ffc86b 100%)'],
        'bosque' => ['Bosque', 'linear-gradient(135deg, #0a1a0d 0%, #2f6b3a 55%, #c8e6a0 100%)'],
        'eclipse' => ['Eclipse', 'radial-gradient(120% 140% at 80% 0%, #3a3d52 0%, #0d0e15 55%, #000 100%)'],
    ];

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
            'cuenta' => collect($user->toArray())->only(['name', 'username', 'email', 'bio', 'cover', 'created_at', 'money_currency'])->all(),
            'cuerpo' => collect($user->toArray())->filter(fn ($v, $k) => str_starts_with($k, 'gym_') || str_starts_with($k, 'nut_'))->all(),
            'recordatorios' => ['grupos' => $lista('taskLists'), 'tareas' => $lista('tasks')],
            'calendario' => $lista('events'),
            'gym' => ['ejercicios' => $lista('exercises'), 'rutinas' => $lista('routines', ['exercises:id,name']), 'entrenos' => $lista('workouts', ['sets']), 'peso' => $lista('bodyWeights')],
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
