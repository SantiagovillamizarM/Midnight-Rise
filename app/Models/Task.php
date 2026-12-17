<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $fillable = ['title', 'done'];

    protected $casts = [
        'done' => 'boolean',
    ];

    /** Dueño de la tarea. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
