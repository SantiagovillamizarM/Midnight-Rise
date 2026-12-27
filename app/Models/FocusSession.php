<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un bloque de enfoque terminado (pomodoro). */
class FocusSession extends Model
{
    protected $fillable = ['date', 'minutes'];

    protected $casts = ['date' => 'date:Y-m-d', 'minutes' => 'integer'];
}
