<?php

namespace App\Models;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Order extends Model
{
    use Audited;

    protected $guarded = ['id'];

    protected $hidden = ['delivery_pin', 'pickup_code'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'fulfilment' => Fulfilment::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'address_snapshot' => 'array',
            'leave_at_door' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'exchange_rate' => 'float',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'tip' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax' => 'decimal:2',
            'platform_commission' => 'decimal:2',
            'total' => 'decimal:2',
            'scheduled_for' => 'datetime',
            'accept_deadline_at' => 'datetime',
            'accepted_at' => 'datetime',
            'estimated_ready_at' => 'datetime',
            'ready_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'estimated_delivery_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', OrderStatus::active());
    }

    /** Active and past its expected delivery time. */
    public function scopeLate(Builder $query): Builder
    {
        return $query->active()->whereNotNull('estimated_delivery_at')->where('estimated_delivery_at', '<', now());
    }

    // ---- Relations ------------------------------------------------------

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(CompanyBranch::class);
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** Invoice issued on delivery (business orders). */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('type', 'order');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    // ---- Helpers --------------------------------------------------------

    public function isDelivery(): bool
    {
        return $this->fulfilment === Fulfilment::Delivery;
    }

    public function usesPlatformDriver(): bool
    {
        return $this->isDelivery() && $this->delivery_by === 'platform';
    }

    public function isCash(): bool
    {
        return $this->payment_method === PaymentMethod::Cash;
    }

    public function isOnCredit(): bool
    {
        return $this->payment_method === PaymentMethod::Credit;
    }

    public function isBusiness(): bool
    {
        return $this->company_id !== null;
    }

    /** Amount the driver must collect at the door. */
    public function cashToCollect(): float
    {
        return $this->isCash() ? (float) $this->total : 0.0;
    }

    public function totalInLbp(): ?int
    {
        return $this->exchange_rate ? (int) round((float) $this->total * $this->exchange_rate) : null;
    }

    /** Ratings are allowed once, only on delivered orders, within 7 days. */
    public function isReviewable(): bool
    {
        return $this->status === OrderStatus::Delivered
            && $this->delivered_at
            && $this->delivered_at->gt(now()->subDays((int) config('menbaytak.reviews.window_days', 7)));
    }
}
