<?php

namespace App\Models;

use App\Enums\OfferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'is_broadcast' => 'boolean',
            'score' => 'float',
            'distance_to_kitchen_km' => 'float',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function isOpen(): bool
    {
        return $this->status === OfferStatus::Pending && $this->expires_at->isFuture();
    }
}
