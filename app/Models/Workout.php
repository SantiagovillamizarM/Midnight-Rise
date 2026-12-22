<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un entreno: empieza al tocar "Empezar" y termina al tocar "Terminar". */
class Workout extends Model
{
    protected $fillable = ['name', 'routine_id', 'started_at', 'finished_at', 'alerts', 'note', 'exercise_notes'];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'alerts' => 'array',
        'exercise_notes' => 'array',
    ];

    /** Identificador para sincronizar desde el celular (si el entreno se creó en el servidor, se pone aquí). */
    protected static function booted(): void
    {
        static::creating(function (Workout $w) {
            $w->uuid ??= (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class);
    }

    public function sets(): HasMany
    {
        // Dentro de cada ejercicio, los calentamientos primero
        return $this->hasMany(WorkoutSet::class)->orderBy('position')->orderByDesc('warmup')->orderBy('id');
    }

    /** Nota de un ejercicio en este entreno (por su posición). */
    public function notaDe(int $posicion): ?string
    {
        return $this->exercise_notes[(string) $posicion] ?? null;
    }

    /**
     * Grupo de superserie de cada posición ("A", "B"…), o null si ese ejercicio va solo.
     *
     * @return array<int, ?string>
     */
    public function superseries(): array
    {
        return array_map(fn ($e) => $e === null ? null : rtrim($e, '0123456789'), $this->etiquetasSuperserie());
    }

    /** Etiqueta de superserie de cada posición ("A1", "A2"…) o null. */
    public function etiquetasSuperserie(): array
    {
        $posiciones = $this->sets->groupBy('position')->map(fn ($s) => (bool) $s->first()->superset)->sortKeys();

        return array_combine(
            $posiciones->keys()->map(fn ($p) => (int) $p)->all(),
            \App\Support\GymSuperseries::etiquetas($posiciones->values()->all()),
        ) ?: [];
    }

    public function enCurso(): bool
    {
        return $this->finished_at === null;
    }

    /** Minutos que duró (o que lleva, si sigue en curso). */
    public function minutos(): int
    {
        return (int) $this->started_at->diffInMinutes($this->finished_at ?? now(), true);
    }

    /** Kilos totales levantados: suma de peso × repeticiones de las series hechas. */
    public function volumen(): float
    {
        return (float) $this->sets->where('done', true)->where('warmup', false)->sum(fn ($s) => (float) $s->weight * (int) $s->reps);
    }
}
