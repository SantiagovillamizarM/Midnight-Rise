<?php

namespace App\Support;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Ayudas del módulo de música: listas iniciales, espacio usado, enlaces y el temporizador de enfoque. */
class Musica
{
    /** Temporizador de enfoque por defecto (minutos). */
    public const ENFOQUE = ['trabajo' => 25, 'descanso' => 5, 'largo' => 15, 'cada' => 4];

    public const COLORES = ['#ff8fa3', '#9aa6ff', '#7cc8ff', '#7fe0a8', '#f5c46b', '#c79bff', '#ff9b6b', '#5ce0d0'];

    /** La primera vez: las tres listas por momento. */
    public static function preparar(User $user): void
    {
        if ($user->playlists()->exists()) {
            return;
        }
        $i = 0;
        foreach (['entrenar', 'enfocar', 'dormir'] as $m) {
            [$nombre, , $color] = Playlist::MOMENTOS[$m];
            $user->playlists()->create(['name' => $nombre, 'moment' => $m, 'color' => $color, 'position' => $i++]);
        }
    }

    /** Bytes usados y el máximo de la cuenta. */
    public static function uso(User $user): array
    {
        return ['bytes' => (int) $user->songs()->sum('size'), 'max' => \App\Models\Song::MAX_MB_TOTAL * 1024 * 1024, 'canciones' => $user->songs()->count()];
    }

    public static function configEnfoque(User $user): array
    {
        return array_merge(self::ENFOQUE, array_intersect_key($user->music_focus ?? [], self::ENFOQUE));
    }

    /** Minutos de hoy, racha de días seguidos con enfoque y los últimos 7 días. */
    public static function enfoque(User $user, string $hoy): array
    {
        $h = Carbon::parse($hoy);
        $desde = $h->copy()->subDays(120)->toDateString();
        $porDia = $user->focusSessions()->where('date', '>=', $desde)->get()
            ->groupBy(fn ($s) => $s->date->toDateString())
            ->map(fn ($l) => ['minutos' => (int) $l->sum('minutes'), 'sesiones' => $l->count()]);

        $racha = 0;
        $d = $h->copy();
        if (! isset($porDia[$d->toDateString()])) {
            $d->subDay(); // hoy todavía no cuenta en contra
        }
        while (isset($porDia[$d->toDateString()])) {
            $racha++;
            $d->subDay();
        }
        $semana = [];
        for ($i = 6; $i >= 0; $i--) {
            $f = $h->copy()->subDays($i)->toDateString();
            $semana[] = ['fecha' => $f, 'minutos' => $porDia[$f]['minutos'] ?? 0];
        }

        return [
            'config' => self::configEnfoque($user),
            'hoy' => $porDia[$hoy] ?? ['minutos' => 0, 'sesiones' => 0],
            'racha' => $racha,
            'semana' => $semana,
        ];
    }

    /**
     * Reconoce un enlace de Spotify o YouTube.
     *
     * @return array{kind: string, ref: string}|null
     */
    public static function enlace(string $url): ?array
    {
        $url = trim($url);
        if (preg_match('#^spotify:(track|album|playlist|artist|episode|show):([A-Za-z0-9]{10,40})$#', $url, $m)) {
            return ['kind' => 'spotify', 'ref' => "{$m[1]}/{$m[2]}"];
        }
        $p = parse_url($url);
        if (! $p || ! isset($p['host']) || ! in_array($p['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $p['host']));
        $ruta = $p['path'] ?? '/';
        parse_str($p['query'] ?? '', $q);

        if ($host === 'open.spotify.com' && preg_match('#^/(?:intl-[a-z-]+/)?(?:embed/)?(track|album|playlist|artist|episode|show)/([A-Za-z0-9]{10,40})#', $ruta, $m)) {
            return ['kind' => 'spotify', 'ref' => "{$m[1]}/{$m[2]}"];
        }

        $id = fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $v) ? $v : null;
        $lista = fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9_-]{10,60}$/', $v) ? $v : null;
        $v = null;
        if ($host === 'youtu.be') {
            $v = $id(trim($ruta, '/'));
        } elseif (in_array($host, ['youtube.com', 'music.youtube.com', 'youtube-nocookie.com'], true)) {
            if (preg_match('#^/(?:shorts|live|embed)/([A-Za-z0-9_-]{6,20})#', $ruta, $m)) {
                $v = $id($m[1]);
            } elseif ($ruta === '/watch') {
                $v = $id($q['v'] ?? null);
            } elseif ($ruta !== '/playlist') {
                return null;
            }
        } else {
            return null;
        }
        $l = $lista($q['list'] ?? null);
        if (! $v && ! $l) {
            return null;
        }

        return ['kind' => 'youtube', 'ref' => http_build_query(array_filter(['v' => $v, 'list' => $l]))];
    }
}
