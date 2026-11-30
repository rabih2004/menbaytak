<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'fee' => 'decimal:2',
            'fee_breakdown' => 'array',
            'distance_km' => 'float',
            'cash_to_collect' => 'decimal:2',
            'pay_kitchen_at_pickup' => 'boolean',
            'dispatch_at' => 'datetime',
            'assigned_at' => 'datetime',
            'arrived_kitchen_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'arrived_customer_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DeliveryOffer::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(DriverLocation::class);
    }

    public function isUnassigned(): bool
    {
        return in_array($this->status, [
            DeliveryStatus::Pending, DeliveryStatus::Offering,
            DeliveryStatus::Broadcast, DeliveryStatus::NeedsAdmin,
        ], true);
    }
}
