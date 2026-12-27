<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Meta de ahorro ("alcancía"): lo ahorrado son sus aportes menos sus retiros. */
class SavingsGoal extends Model
{
    public const MAXIMO = 20;

    protected $fillable = ['name', 'target', 'deadline', 'color', 'completed_at'];

    protected $casts = ['target' => 'float', 'deadline' => 'date:Y-m-d', 'completed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MoneyTransaction::class, 'goal_id');
    }
}
