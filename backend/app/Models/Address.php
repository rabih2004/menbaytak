<?php

namespace App\Models;

use App\Models\Concerns\HasLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Address extends Model
{
    use HasLocation, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Frozen copy stored on the order so later edits never change history. */
    public function snapshot(): array
    {
        return $this->only([
            'label', 'lat', 'lng', 'area', 'street', 'building', 'floor',
            'apartment', 'landmark', 'voice_note', 'contact_phone',
        ]);
    }
}
