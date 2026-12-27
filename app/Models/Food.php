<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alimento propio: valores por base (100 g, 100 ml o 1 unidad) y una porción opcional. */
class Food extends Model
{
    public const MAXIMO = 200;

    protected $table = 'foods';

    protected $fillable = ['name', 'unit', 'base_qty', 'kcal', 'protein', 'carbs', 'fat', 'portion_name', 'portion_qty'];

    protected $casts = ['base_qty' => 'float', 'kcal' => 'float', 'protein' => 'float', 'carbs' => 'float', 'fat' => 'float', 'portion_qty' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
