<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una lista por momento: entrenar, enfocarse, dormir u otra que el usuario cree. */
class Playlist extends Model
{
    /** momento => [nombre por defecto, ícono, color] */
    public const MOMENTOS = [
        'entrenar' => ['Entrenar', 'pesa', '#ff8fa3'],
        'enfocar' => ['Enfocarme', 'foco', '#9aa6ff'],
        'dormir' => ['Dormir', 'luna', '#7cc8ff'],
        'otra' => ['Lista', 'nota', '#f5c46b'],
    ];

    public const MAXIMO = 30;

    protected $fillable = ['name', 'moment', 'color', 'position'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class)->withPivot('position')->orderByPivot('position');
    }

    public function links(): HasMany
    {
        return $this->hasMany(MusicLink::class)->where('kind', 'spotify')->orderBy('position')->orderBy('id');
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'nombre' => $this->name, 'momento' => $this->moment, 'color' => $this->color,
            'icono' => self::MOMENTOS[$this->moment][1] ?? 'nota',
            'canciones' => $this->songs->pluck('id')->all(),
            'enlaces' => $this->links->map->json()->all(),
        ];
    }
}
