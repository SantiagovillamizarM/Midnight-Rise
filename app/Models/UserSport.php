<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Deporte creado por la persona (además de los que trae la app). */
class UserSport extends Model
{
    public const MAXIMO = 30;

    protected $fillable = ['name', 'kind'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
