<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una cuenta: efectivo, banco, billetera digital, tarjeta o ahorro. */
class MoneyAccount extends Model
{
    public const TIPOS = [
        'efectivo' => ['Efectivo', 'billetera'],
        'banco' => ['Banco', 'banco'],
        'digital' => ['Billetera digital', 'celular'],
        'tarjeta' => ['Tarjeta de crédito', 'tarjeta'],
        'ahorro' => ['Ahorros', 'alcancia'],
    ];

    public const MAXIMO = 20;

    protected $fillable = ['name', 'kind', 'color', 'initial_balance', 'archived', 'position'];

    protected $casts = ['initial_balance' => 'float', 'archived' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
