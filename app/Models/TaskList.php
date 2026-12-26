<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un grupo de recordatorios (Personal, Trabajo, Compras…), que puede llevar su propia racha. */
class TaskList extends Model
{
    /** Colores que se pueden elegir: clave => color. */
    public const COLORES = [
        'indigo' => '#9aa6ff',
        'verde' => '#7fe0a8',
        'oro' => '#f5c46b',
        'rosa' => '#ff8fb1',
        'cian' => '#6fd6ff',
        'coral' => '#ff9b8a',
        'lila' => '#c9b6ff',
    ];

    public const MAXIMO = 20;

    protected $fillable = ['name', 'color', 'position', 'streak'];

    protected $casts = ['streak' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function json(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'color' => $this->color, 'racha' => (bool) $this->streak];
    }
}
