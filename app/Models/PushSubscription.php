<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un navegador o celular donde el usuario activó las notificaciones. */
class PushSubscription extends Model
{
    protected $fillable = ['endpoint', 'p256dh', 'auth', 'agent'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
