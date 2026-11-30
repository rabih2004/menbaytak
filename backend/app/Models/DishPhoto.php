<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DishPhoto extends Model
{
    protected $guarded = ['id'];

    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }
}
