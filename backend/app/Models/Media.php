<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

class Media extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['caption'];

    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }
}
