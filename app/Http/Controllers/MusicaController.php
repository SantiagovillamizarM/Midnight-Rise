<?php

namespace App\Http\Controllers;

use App\Models\MusicLink;
use App\Models\Playlist;
use App\Models\Song;
use App\Models\User;
use App\Support\Musica;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Música: tus canciones (subidas por partes para no chocar con los límites del servidor),
 * listas por momento, enlaces de Spotify / YouTube y el temporizador de enfoque.
 */
class MusicaController extends Controller
{
    /** Tamaño máximo de cada parte de la subida. */
    public const PARTE = 1024 * 1024;

    public function index(): View
    {
        return view('app.musica', ['actual' => 'musica']);
    }

    public function datos(Request $request): JsonResponse
    {
        $user = $request->user();
        Musica::preparar($user);
        $hoy = Zona::ahora()->toDateString();

        return response()->json([
            'hoy' => $hoy,
            'canciones' => $user->songs()->latest('id')->get()->map->json(),
            'listas' => $user->playlists()->with(['songs:id', 'links'])->orderBy('position')->orderBy('id')->get()->map->json(),
            // Los sueltos: enlaces que no están en ninguna lista
            'enlaces' => $user->musicLinks()->whereNull('playlist_id')->latest('id')->get()->map->json(),
            'uso' => Musica::uso($user),
            'enfoque' => Musica::enfoque($user, $hoy),
        ]);
    }

    // ---------- Subir canciones (por partes) ----------

    public function iniciar(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'tamano' => ['required', 'integer', 'min:1000'],
        ]);
        $ext = strtolower(pathinfo($v['nombre'], PATHINFO_EXTENSION));
        abort_unless(isset(Song::FORMATOS[$ext]), 422, 'Ese formato no se puede subir. Usa MP3, M4A, OGG, WAV o FLAC.');
        abort_if($v['tamano'] > Song::MAX_MB_ARCHIVO * 1024 * 1024, 422, 'La canción es muy pesada (máximo '.Song::MAX_MB_ARCHIVO.' MB).');
        $uso = Musica::uso($user);
        abort_if($uso['canciones'] >= Song::MAX_CANCIONES, 422, 'Llegaste al máximo de canciones.');
        abort_if($uso['bytes'] + $v['tamano'] > $uso['max'], 422, 'No queda espacio: borra algunas canciones para subir más.');

        $this->limpiarViejas($user);
        $id = Str::uuid()->toString();
        Storage::put($this->tmp($user, $id).'/meta.json', json_encode(['ext' => $ext, 'tamano' => (int) $v['tamano'], 'recibido' => 0, 'parte' => 0]));
        Storage::put($this->tmp($user, $id).'/datos', '');

        return response()->json(['id' => $id, 'parte' => self::PARTE], 201);
    }

    /** Recibe una parte (cuerpo binario). Deben llegar en orden: ?n=0, 1, 2… */
    public function parte(Request $request, string $subida): JsonResponse
    {
        $user = $request->user();
        $meta = $this->meta($user, $subida);
        $n = (int) $request->query('n', -1);
        $datos = $request->getContent();
        $largo = strlen($datos);
        abort_if($largo === 0 || $largo > self::PARTE, 422, 'Parte inválida.');
        if ($n === $meta['parte'] - 1) {
            return response()->json(['recibido' => $meta['recibido']]); // ya la tenía (reintento)
        }
        abort_unless($n === $meta['parte'], 409, 'La subida se desordenó. Intenta de nuevo.');
        abort_if($meta['recibido'] + $largo > $meta['tamano'], 422, 'El archivo es más grande de lo anunciado.');

        $f = fopen(Storage::path($this->tmp($user, $subida).'/datos'), 'ab');
        fwrite($f, $datos);
        fclose($f);
        $meta['recibido'] += $largo;
        $meta['parte']++;
        Storage::put($this->tmp($user, $subida).'/meta.json', json_encode($meta));

        return response()->json(['recibido' => $meta['recibido']]);
    }

    public function terminar(Request $request, string $subida): JsonResponse
    {
        $user = $request->user();
        $meta = $this->meta($user, $subida);
        $v = $request->validate([
            'titulo' => ['required', 'string', 'max:150'],
            'artista' => ['nullable', 'string', 'max:120'],
            'album' => ['nullable', 'string', 'max:120'],
            'duracion' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'portada' => ['nullable', 'string', 'max:700000'],
            'lista' => ['nullable', Rule::exists('playlists', 'id')->where('user_id', $user->id)],
        ], ['titulo.required' => 'Ponle un nombre a la canción.']);
        $carpetaTmp = $this->tmp($user, $subida);
        abort_unless($meta['recibido'] === $meta['tamano'], 422, 'La canción no terminó de subir. Intenta de nuevo.');

        $ruta = Storage::path($carpetaTmp.'/datos');
        $cabeza = (string) file_get_contents($ruta, false, null, 0, 16);
        if (! $this->esAudio($cabeza)) {
            Storage::deleteDirectory($carpetaTmp);
            abort(422, 'Ese archivo no parece ser una canción.');
        }

        $carpeta = Song::carpeta($user->id);
        $nombre = Str::uuid()->toString().'.'.$meta['ext'];
        Storage::makeDirectory($carpeta);
        rename($ruta, Storage::path($carpeta.'/'.$nombre));
        Storage::deleteDirectory($carpetaTmp);

        $portada = $this->guardarPortada($user, $v['portada'] ?? null);
        $song = $user->songs()->create([
            'title' => trim($v['titulo']), 'artist' => $this->limpio($v['artista'] ?? null), 'album' => $this->limpio($v['album'] ?? null),
            'duration' => $v['duracion'] ?? null, 'file' => $nombre, 'mime' => Song::FORMATOS[$meta['ext']], 'size' => $meta['tamano'], 'cover' => $portada,
        ]);
        if (! empty($v['lista'])) {
            $lista = $user->playlists()->find($v['lista']);
            $lista->songs()->attach($song->id, ['position' => ($lista->songs()->max('playlist_song.position') ?? -1) + 1]);
        }

        return response()->json(['cancion' => $song->json(), 'uso' => Musica::uso($user)], 201);
    }

    public function cancelar(Request $request, string $subida): JsonResponse
    {
        abort_unless(Str::isUuid($subida), 404);
        Storage::deleteDirectory($this->tmp($request->user(), $subida));

        return response()->json(['ok' => true]);
    }

    // ---------- Canciones ----------

    public function audio(Request $request, Song $cancion): BinaryFileResponse
    {
        abort_unless($cancion->user_id === $request->user()->id, 404);
        $ruta = Song::carpeta($cancion->user_id).'/'.$cancion->file;
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), ['Content-Type' => $cancion->mime, 'Cache-Control' => 'private, max-age=604800, immutable']);
    }

    public function portada(Request $request, Song $cancion): BinaryFileResponse
    {
        abort_unless($cancion->user_id === $request->user()->id && $cancion->cover, 404);
        $ruta = Song::carpeta($cancion->user_id).'/'.$cancion->cover;
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), ['Cache-Control' => 'private, max-age=604800']);
    }

    public function editarCancion(Request $request, Song $cancion): JsonResponse
    {
        $user = $request->user();
        abort_unless($cancion->user_id === $user->id, 404);
        $v = $request->validate([
            'titulo' => ['sometimes', 'required', 'string', 'max:150'],
            'artista' => ['sometimes', 'nullable', 'string', 'max:120'],
            'album' => ['sometimes', 'nullable', 'string', 'max:120'],
            'favorita' => ['sometimes', 'boolean'],
            'portada' => ['sometimes', 'nullable', 'string', 'max:700000'],
        ], ['titulo.required' => 'Ponle un nombre a la canción.']);
        $cambios = [];
        if (array_key_exists('titulo', $v)) {
            $cambios['title'] = trim($v['titulo']);
        }
        foreach (['artista' => 'artist', 'album' => 'album'] as $de => $a) {
            if (array_key_exists($de, $v)) {
                $cambios[$a] = $this->limpio($v[$de]);
            }
        }
        if (array_key_exists('favorita', $v)) {
            $cambios['favorite'] = (bool) $v['favorita'];
        }
        if (array_key_exists('portada', $v) && $v['portada']) {
            if ($cancion->cover) {
                Storage::delete(Song::carpeta($user->id).'/'.$cancion->cover);
            }
            $cambios['cover'] = $this->guardarPortada($user, $v['portada']);
        }
        $cancion->update($cambios);

        return response()->json($cancion->json());
    }

    public function borrarCancion(Request $request, Song $cancion): JsonResponse
    {
        abort_unless($cancion->user_id === $request->user()->id, 404);
        $cancion->delete();

        return response()->json(['ok' => true, 'uso' => Musica::uso($request->user())]);
    }

    public function escuchada(Request $request, Song $cancion): JsonResponse
    {
        abort_unless($cancion->user_id === $request->user()->id, 404);
        $cancion->forceFill(['plays' => $cancion->plays + 1, 'last_played_at' => now()])->save();

        return response()->json(['escuchas' => $cancion->plays]);
    }

    // ---------- Listas ----------

    public function crearLista(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->playlists()->count() >= Playlist::MAXIMO, 422, 'Llegaste al máximo de listas.');
        $l = $user->playlists()->create($this->lista($request) + ['position' => ($user->playlists()->max('position') ?? -1) + 1]);

        return response()->json($l->load(['songs:id', 'links'])->json(), 201);
    }

    public function editarLista(Request $request, Playlist $lista): JsonResponse
    {
        abort_unless($lista->user_id === $request->user()->id, 404);
        $lista->update($this->lista($request));

        return response()->json($lista->load(['songs:id', 'links'])->json());
    }

    public function borrarLista(Request $request, Playlist $lista): JsonResponse
    {
        abort_unless($lista->user_id === $request->user()->id, 404);
        $lista->delete(); // las canciones se quedan en tu biblioteca

        return response()->json(['ok' => true]);
    }

    /** Fija qué canciones tiene la lista y en qué orden. */
    public function cancionesLista(Request $request, Playlist $lista): JsonResponse
    {
        $user = $request->user();
        abort_unless($lista->user_id === $user->id, 404);
        $v = $request->validate([
            'canciones' => ['present', 'array', 'max:'.Song::MAX_CANCIONES],
            'canciones.*' => ['integer', 'distinct', Rule::exists('songs', 'id')->where('user_id', $user->id)],
        ]);
        $lista->songs()->sync(collect($v['canciones'])->values()->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());

        return response()->json($lista->load(['songs:id', 'links'])->json());
    }

    private function lista(Request $request): array
    {
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:40'],
            'momento' => ['required', Rule::in(array_keys(Playlist::MOMENTOS))],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], ['nombre.required' => 'Ponle un nombre a la lista.']);

        return ['name' => trim($v['nombre']), 'moment' => $v['momento'], 'color' => $v['color']];
    }

    // ---------- Enlaces de Spotify / YouTube ----------

    public function crearEnlace(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'url' => ['required', 'string', 'max:500'],
            'lista' => ['nullable', Rule::exists('playlists', 'id')->where('user_id', $user->id)], // sin lista = suelto
            'titulo' => ['nullable', 'string', 'max:150'],
        ], ['url.required' => 'Pega el enlace.']);
        $e = Musica::enlace($v['url']);
        abort_unless($e, 422, 'Ese enlace no es de Spotify ni de YouTube.');
        abort_if($user->musicLinks()->count() >= 300, 422, 'Llegaste al máximo de enlaces.');

        [$titulo, $miniatura] = $this->oembed($e['kind'], trim($v['url']));
        $lista = isset($v['lista']) ? $user->playlists()->find($v['lista']) : null;
        $link = $user->musicLinks()->create([
            'playlist_id' => $lista?->id, 'kind' => $e['kind'], 'ref' => $e['ref'], 'url' => trim($v['url']),
            'title' => $this->limpio($v['titulo'] ?? null) ?? $titulo ?? ($e['kind'] === 'spotify' ? 'Spotify' : 'YouTube'),
            'thumb' => $miniatura, 'position' => $lista ? ($lista->links()->max('position') ?? -1) + 1 : 0,
        ]);

        return response()->json($link->json(), 201);
    }

    public function borrarEnlace(Request $request, MusicLink $enlace): JsonResponse
    {
        abort_unless($enlace->user_id === $request->user()->id, 404);
        $enlace->delete();

        return response()->json(['ok' => true]);
    }

    /** Título y miniatura públicos del enlace (no se envía nada de la cuenta). */
    private function oembed(string $kind, string $url): array
    {
        $api = $kind === 'spotify' ? 'https://open.spotify.com/oembed' : 'https://www.youtube.com/oembed';
        try {
            $r = Http::timeout(4)->acceptJson()->get($api, ['url' => str_starts_with($url, 'spotify:') ? 'https://open.spotify.com/'.str_replace(':', '/', substr($url, 8)) : $url, 'format' => 'json']);
            if ($r->ok()) {
                $thumb = $r->json('thumbnail_url');

                return [Str::limit((string) $r->json('title'), 147) ?: null, is_string($thumb) && str_starts_with($thumb, 'https://') ? Str::limit($thumb, 500, '') : null];
            }
        } catch (\Throwable) {
            // sin internet o el servicio no respondió: se guarda igual
        }

        return [null, null];
    }

    // ---------- Temporizador de enfoque ----------

    public function enfoque(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate(['minutos' => ['required', 'integer', 'min:1', 'max:180']]);
        $hoy = Zona::ahora()->toDateString();
        $user->focusSessions()->create(['date' => $hoy, 'minutes' => $v['minutos']]);

        return response()->json(Musica::enfoque($user, $hoy), 201);
    }

    public function ajustes(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'trabajo' => ['required', 'integer', 'min:5', 'max:120'],
            'descanso' => ['required', 'integer', 'min:1', 'max:30'],
            'largo' => ['required', 'integer', 'min:5', 'max:60'],
            'cada' => ['required', 'integer', 'min:2', 'max:8'],
        ]);
        $user->forceFill(['music_focus' => $v])->save();

        return response()->json(Musica::configEnfoque($user));
    }

    // ---------- Ayudas ----------

    private function tmp(User $user, string $id): string
    {
        return "musica-tmp/{$user->id}/{$id}";
    }

    private function meta(User $user, string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        $m = Storage::get($this->tmp($user, $id).'/meta.json');
        abort_unless($m, 404, 'La subida ya no existe. Intenta de nuevo.');

        return json_decode($m, true);
    }

    /** Borra subidas que quedaron a medias hace más de un día. */
    private function limpiarViejas(User $user): void
    {
        foreach (Storage::directories("musica-tmp/{$user->id}") as $dir) {
            $meta = $dir.'/meta.json';
            if (! Storage::exists($meta) || Storage::lastModified($meta) < now()->subDay()->getTimestamp()) {
                Storage::deleteDirectory($dir);
            }
        }
    }

    private function esAudio(string $b): bool
    {
        return str_starts_with($b, 'ID3')
            || (strlen($b) > 1 && ord($b[0]) === 0xFF && (ord($b[1]) & 0xE0) === 0xE0) // MP3 / AAC sin etiquetas
            || substr($b, 4, 4) === 'ftyp'                                           // M4A
            || str_starts_with($b, 'OggS')
            || (str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WAVE')
            || str_starts_with($b, 'fLaC')
            || str_starts_with($b, "\x1A\x45\xDF\xA3");                              // WebM
    }

    /** Guarda la portada (la pantalla la manda achicada como data URL). */
    private function guardarPortada(User $user, ?string $dataUrl): ?string
    {
        if (! $dataUrl || ! preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            return null;
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false || strlen($bin) > 500 * 1024) {
            return null;
        }
        $ok = str_starts_with($bin, "\xFF\xD8") || str_starts_with($bin, "\x89PNG") || (str_starts_with($bin, 'RIFF') && substr($bin, 8, 4) === 'WEBP');
        if (! $ok) {
            return null;
        }
        $nombre = Str::uuid()->toString().'.'.($m[1] === 'jpeg' ? 'jpg' : $m[1]);
        Storage::put(Song::carpeta($user->id).'/'.$nombre, $bin);

        return $nombre;
    }

    private function limpio(?string $s): ?string
    {
        $s = $s === null ? null : trim($s);

        return $s === '' ? null : $s;
    }
}
