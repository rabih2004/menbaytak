<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenHour extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_closed' => 'boolean'];
    }

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }
}
