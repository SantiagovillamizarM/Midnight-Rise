<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Algo que se comió, con sus números copiados del alimento. */
class FoodEntry extends Model
{
    protected $fillable = ['date', 'meal', 'food', 'name', 'qty', 'unit', 'kcal', 'protein', 'carbs', 'fat'];

    protected $casts = ['date' => 'date:Y-m-d', 'qty' => 'float', 'kcal' => 'float', 'protein' => 'float', 'carbs' => 'float', 'fat' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'comida' => $this->meal, 'food' => $this->food, 'nombre' => $this->name,
            'cantidad' => $this->qty, 'unidad' => $this->unit,
            'kcal' => (int) round($this->kcal), 'proteina' => round($this->protein, 1), 'carbos' => round($this->carbs, 1), 'grasa' => round($this->fat, 1),
        ];
    }

    /** Lo necesario para copiarla (a una comida guardada o a otro día). */
    public function copia(): array
    {
        return $this->only(['food', 'name', 'qty', 'unit', 'kcal', 'protein', 'carbs', 'fat']);
    }
}
