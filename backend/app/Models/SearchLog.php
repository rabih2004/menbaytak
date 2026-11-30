<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Feeds the demand map: searches with no kitchen nearby show where to recruit cooks. */
class SearchLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
        ];
    }
}
