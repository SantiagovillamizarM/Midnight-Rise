<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Vasos de agua de un día. */
class WaterDay extends Model
{
    protected $fillable = ['date', 'glasses'];

    protected $casts = ['date' => 'date:Y-m-d', 'glasses' => 'integer'];
}
