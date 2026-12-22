<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un ejercicio del usuario (Sentadilla, Press banca…). */
class Exercise extends Model
{
    /** Grupos musculares para clasificar los ejercicios. */
    public const MUSCULOS = [
        'pierna' => 'Pierna',
        'gluteo' => 'Glúteo',
        'pecho' => 'Pecho',
        'espalda' => 'Espalda',
        'hombro' => 'Hombro',
        'brazo' => 'Brazo',
        'core' => 'Core',
        'cardio' => 'Cardio',
        'otro' => 'Otro',
    ];

    protected $fillable = ['name', 'muscle', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class);
    }

    public function routines(): BelongsToMany
    {
        return $this->belongsToMany(Routine::class, 'routine_exercise');
    }

    public function musculo(): string
    {
        return self::MUSCULOS[$this->muscle] ?? 'Otro';
    }
}
