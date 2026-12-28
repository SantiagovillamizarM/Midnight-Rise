<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un enlace de Spotify guardado en una lista o suelto (suena embebido). */
class MusicLink extends Model
{
    protected $fillable = ['playlist_id', 'kind', 'ref', 'url', 'title', 'thumb', 'position'];

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    /** Dirección del reproductor embebido. */
    public function embed(): string
    {
        return 'https://open.spotify.com/embed/'.$this->ref.'?utm_source=generator&theme=0';
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'tipo' => $this->kind, 'titulo' => $this->title, 'url' => $this->url,
            'embed' => $this->embed(), 'miniatura' => $this->thumb, 'lista' => $this->playlist_id,
            'alto' => str_starts_with($this->ref, 'track/') ? 152 : 352,
        ];
    }
}
