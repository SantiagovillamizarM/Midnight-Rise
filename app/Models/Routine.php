<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una rutina: sus ejercicios (con series y repeticiones objetivo) y los días que toca. */
class Routine extends Model
{
    /** 1 = lunes … 7 = domingo (como Carbon::dayOfWeekIso). */
    public const DIAS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    protected $fillable = ['name', 'days'];

    protected $casts = ['days' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'routine_exercise')
            ->withPivot(['id', 'position', 'sets', 'reps', 'superset'])
            ->orderByPivot('position');
    }

    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }

    /** ¿Toca este día? (1 = lunes … 7 = domingo) */
    public function tocaEl(int $dia): bool
    {
        return in_array($dia, $this->days ?? [], true);
    }

    /** "Lun · Jue" o vacío si no tiene días. */
    public function diasTexto(): string
    {
        return collect($this->days ?? [])->sort()->map(fn ($d) => self::DIAS[$d] ?? null)->filter()->implode(' · ');
    }
}
