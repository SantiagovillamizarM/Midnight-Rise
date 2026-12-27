<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un movimiento de dinero (ver la migración para el significado de sign). */
class MoneyTransaction extends Model
{
    protected $fillable = ['type', 'amount', 'sign', 'account_id', 'to_account_id', 'category_id', 'goal_id', 'debt_id', 'recurring_id', 'date', 'note'];

    protected $casts = ['amount' => 'float', 'sign' => 'integer', 'date' => 'date:Y-m-d'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'tipo' => $this->type, 'monto' => $this->amount, 'signo' => $this->sign,
            'cuenta' => $this->account_id, 'destino' => $this->to_account_id, 'categoria' => $this->category_id,
            'meta' => $this->goal_id, 'deuda' => $this->debt_id, 'fijo' => $this->recurring_id,
            'fecha' => $this->date->toDateString(), 'nota' => $this->note,
        ];
    }
}
