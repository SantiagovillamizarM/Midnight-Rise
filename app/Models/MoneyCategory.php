<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Categoría de gasto o ingreso; las de gasto pueden tener un tope mensual. */
class MoneyCategory extends Model
{
    public const MAXIMO = 40;

    protected $fillable = ['name', 'kind', 'icon', 'color', 'budget', 'position'];

    protected $casts = ['budget' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function json(): array
    {
        return ['id' => $this->id, 'nombre' => $this->name, 'tipo' => $this->kind, 'icono' => $this->icon, 'color' => $this->color, 'presupuesto' => $this->budget];
    }
}
