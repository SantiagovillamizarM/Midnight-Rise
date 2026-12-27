<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lo que debo o lo que me deben, con sus abonos. */
class Debt extends Model
{
    public const MAXIMO = 50;

    protected $fillable = ['kind', 'person', 'amount', 'due_date', 'note', 'closed_at'];

    protected $casts = ['amount' => 'float', 'due_date' => 'date:Y-m-d', 'closed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function abonos(): HasMany
    {
        return $this->hasMany(MoneyTransaction::class, 'debt_id')->where('type', 'abono');
    }
}
