<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peso corporal de un día. */
class BodyWeight extends Model
{
    protected $fillable = ['date', 'weight'];

    // La fecha queda como texto Y-m-d (sin hora), así se compara directo en las consultas
    protected $casts = [
        'weight' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
