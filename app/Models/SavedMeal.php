<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una comida guardada ("Desayuno de siempre"): varios alimentos que se registran de un toque. */
class SavedMeal extends Model
{
    public const MAXIMO = 30;

    protected $fillable = ['name', 'items'];

    protected $casts = ['items' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function json(): array
    {
        $items = collect($this->items);

        return [
            'id' => $this->id, 'nombre' => $this->name,
            'items' => $items->map(fn ($i) => ['nombre' => $i['name'], 'cantidad' => $i['qty'], 'unidad' => $i['unit'], 'kcal' => (int) round($i['kcal'])])->all(),
            'kcal' => (int) round($items->sum('kcal')), 'proteina' => round($items->sum('protein'), 1),
        ];
    }
}
