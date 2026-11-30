<?php

namespace App\Models;

use App\Enums\DriverStatus;
use App\Enums\KycStatus;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasBadges;
use App\Models\Concerns\HasLocation;
use App\Models\Concerns\HasSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Driver extends Model
{
    use Audited, HasBadges, HasLocation, HasSubscription, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['national_id_number'];

    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
            'kyc_status' => KycStatus::class,
            'date_of_birth' => 'date',
            'id_expires_at' => 'date',
            'licence_expires_at' => 'date',
            'approved_at' => 'datetime',
            'code_of_conduct_accepted_at' => 'datetime',
            'location_updated_at' => 'datetime',
            'last_selfie_check_at' => 'datetime',
            'last_warning_at' => 'datetime',
            'background_checked' => 'boolean',
            'is_online' => 'boolean',
            'can_pay_kitchen_at_pickup' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'cash_in_hand' => 'decimal:2',
            'cash_limit' => 'decimal:2',
            'rating_avg' => 'float',
            'acceptance_rate' => 'float',
            'completion_rate' => 'float',
        ];
    }

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('is_online', true)->where('status', DriverStatus::Approved);
    }

    // ---- Relations ------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function vehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class)->where('is_active', true)->latestOfMany();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DriverDocument::class);
    }

    public function kycChecks(): MorphMany
    {
        return $this->morphMany(KycCheck::class, 'subject');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DeliveryOffer::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(DriverLocation::class);
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function wallets(): MorphMany
    {
        return $this->morphMany(Wallet::class, 'owner');
    }

    public function payouts(): MorphMany
    {
        return $this->morphMany(Payout::class, 'payee');
    }

    public function invoices(): MorphMany
    {
        return $this->morphMany(Invoice::class, 'billable');
    }

    // ---- Business rules -------------------------------------------------

    public function isApproved(): bool
    {
        return $this->status === DriverStatus::Approved;
    }

    /** Verified, subscription live, documents valid. Required to go online. */
    public function canGoOnline(): bool
    {
        return $this->isApproved()
            && $this->kyc_status === KycStatus::Passed
            && $this->hasLiveSubscription()
            && ! $this->documentsExpired();
    }

    public function documentsExpired(): bool
    {
        return ($this->id_expires_at && $this->id_expires_at->isPast())
            || ($this->licence_expires_at && $this->licence_expires_at->isPast());
    }

    public function effectiveCashLimit(): float
    {
        return (float) ($this->cash_limit ?? $this->zone?->driver_cash_limit ?? config('menbaytak.dispatch.default_cash_limit'));
    }

    /** Above the limit, new cash orders stop until the driver settles. */
    public function canTakeCashOrders(): bool
    {
        return (float) $this->cash_in_hand < $this->effectiveCashLimit();
    }

    /** First name only is shown to customers. */
    public function publicName(): string
    {
        return strtok($this->user->name, ' ');
    }
}
