<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/** Una canción subida por el usuario (archivo privado en storage/app/private/musica/{user}). */
class Song extends Model
{
    /** Formatos aceptados: extensión => tipo MIME con el que se sirve. */
    public const FORMATOS = [
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg',
        'opus' => 'audio/ogg', 'wav' => 'audio/wav', 'flac' => 'audio/flac', 'webm' => 'audio/webm',
    ];

    public const MAX_MB_ARCHIVO = 60;

    public const MAX_MB_TOTAL = 1024;

    public const MAX_CANCIONES = 1000;

    protected $fillable = ['title', 'artist', 'album', 'duration', 'file', 'mime', 'size', 'cover', 'favorite', 'plays', 'last_played_at'];

    protected $casts = ['favorite' => 'boolean', 'duration' => 'integer', 'size' => 'integer', 'plays' => 'integer', 'last_played_at' => 'datetime'];

    public static function carpeta(int $userId): string
    {
        return "musica/{$userId}";
    }

    protected static function booted(): void
    {
        static::deleting(function (Song $s) {
            Storage::delete(array_filter([self::carpeta($s->user_id).'/'.$s->file, $s->cover ? self::carpeta($s->user_id).'/'.$s->cover : null]));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function playlists(): BelongsToMany
    {
        return $this->belongsToMany(Playlist::class)->withPivot('position');
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'titulo' => $this->title, 'artista' => $this->artist, 'album' => $this->album,
            'duracion' => $this->duration, 'tamano' => $this->size, 'favorita' => $this->favorite, 'escuchas' => $this->plays,
            'audio' => "/api/musica/canciones/{$this->id}/audio",
            'portada' => $this->cover ? "/api/musica/canciones/{$this->id}/portada" : null,
            'creada' => $this->created_at?->toIso8601String(),
        ];
    }
}
