<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un grupo de rutinas: "Gym del conjunto", "Gym grande"… El activo se guarda en users.routine_group_id: solo cabe uno. */
class RoutineGroup extends Model
{
    public const MAXIMO = 12;

    protected $fillable = ['name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function routines(): HasMany
    {
        return $this->hasMany(Routine::class);
    }
}
