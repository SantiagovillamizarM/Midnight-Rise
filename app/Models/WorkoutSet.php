<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una serie dentro de un entreno: peso × repeticiones. */
class WorkoutSet extends Model
{
    protected $fillable = ['exercise_id', 'position', 'weight', 'reps', 'rir', 'target', 'done', 'warmup', 'superset', 'rest', 'done_at'];

    protected $casts = [
        'weight' => 'float',
        'reps' => 'integer',
        'rir' => 'integer',
        'done' => 'boolean',
        'warmup' => 'boolean',
        'superset' => 'boolean',
        'done_at' => 'datetime',
    ];

    /** Cada cambio en una serie actualiza la "revisión" (updated_at) de su entreno. */
    protected $touches = ['workout'];

    protected static function booted(): void
    {
        static::creating(function (WorkoutSet $s) {
            $s->uid ??= (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
