<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Meta semanal de deporte: sesiones, minutos, km o calorías (de un deporte o de todos). */
class SportGoal extends Model
{
    public const METRICAS = ['sesiones' => 'sesiones', 'minutos' => 'minutos', 'km' => 'km', 'kcal' => 'kcal'];

    public const MAXIMO = 6;

    protected $fillable = ['metric', 'sport', 'target'];

    protected $casts = ['target' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
