<?php

namespace App\Models;

use App\Enums\KitchenStatus;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasBadges;
use App\Models\Concerns\HasLocation;
use App\Models\Concerns\HasSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Translatable\HasTranslations;

/**
 * A home cook's (or small food business's) store.
 */
class Kitchen extends Model
{
    use Audited, HasBadges, HasLocation, HasSubscription, HasTranslations, SoftDeletes;

    protected $guarded = ['id'];

    public array $translatable = ['name', 'story'];

    protected function casts(): array
    {
        return [
            'status' => KitchenStatus::class,
            'lat' => 'float',
            'lng' => 'float',
            'social_links' => 'array',
            'hygiene_checklist' => 'array',
            'is_paused' => 'boolean',
            'is_featured' => 'boolean',
            'offers_platform_delivery' => 'boolean',
            'offers_own_delivery' => 'boolean',
            'offers_pickup' => 'boolean',
            'own_delivery_fee' => 'decimal:2',
            'delivery_radius_km' => 'float',
            'min_order' => 'decimal:2',
            'rating_avg' => 'float',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'paused_until' => 'datetime',
            'featured_until' => 'datetime',
            'food_safety_pledge_at' => 'datetime',
            'inspected_at' => 'datetime',
            'vacation_from' => 'date',
            'vacation_to' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Kitchen $kitchen) {
            $kitchen->slug ??= static::uniqueSlug($kitchen->getTranslation('name', 'en', false) ?: $kitchen->getTranslation('name', 'ar'));
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'kitchen';
        $slug = $base;
        $i = 1;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.++$i;
        }

        return $slug;
    }

    // ---- Scopes ---------------------------------------------------------

    /** Approved, not paused, with a live subscription: visible to customers. */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where('status', KitchenStatus::Approved)
            ->whereHas('subscriptions', fn (Builder $q) => $q->whereIn('status', ['trialing', 'active', 'grace', 'past_due']));
    }

    /** Kitchens whose own delivery radius covers the customer's pinned point. */
    public function scopeDeliveringTo(Builder $query, float $lat, float $lng): Builder
    {
        return $query->whereNotNull('kitchens.lat')
            ->whereRaw('ST_Distance_Sphere(POINT(kitchens.lng, kitchens.lat), POINT(?, ?)) <= kitchens.delivery_radius_km * 1000', [$lng, $lat]);
    }

    // ---- Relations ------------------------------------------------------

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function hours(): HasMany
    {
        return $this->hasMany(KitchenHour::class)->orderBy('day_of_week');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KitchenDocument::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kitchen_staff')
            ->using(KitchenStaff::class)
            ->withPivot(['id', 'role', 'permissions', 'is_active'])
            ->withTimestamps();
    }

    public function cuisines(): BelongsToMany
    {
        return $this->belongsToMany(Cuisine::class);
    }

    public function menuSections(): HasMany
    {
        return $this->hasMany(MenuSection::class)->orderBy('sort');
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    public function albums(): HasMany
    {
        return $this->hasMany(Album::class)->orderBy('sort');
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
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
        return $this->status === KitchenStatus::Approved;
    }

    public function isOnVacation(?Carbon $at = null): bool
    {
        $at ??= now();

        return $this->vacation_from && $this->vacation_to
            && $at->between($this->vacation_from->startOfDay(), $this->vacation_to->endOfDay());
    }

    public function isPausedAt(?Carbon $at = null): bool
    {
        $at ??= now();

        return $this->is_paused && ($this->paused_until === null || $this->paused_until->isAfter($at));
    }

    /** Open right now (or at a given time) per working hours, pause and vacation. */
    public function isOpenAt(?Carbon $at = null): bool
    {
        $at ??= now();

        if (! $this->isApproved() || $this->isPausedAt($at) || $this->isOnVacation($at)) {
            return false;
        }

        $hour = $this->hours->firstWhere('day_of_week', $at->dayOfWeek);

        if (! $hour || $hour->is_closed || ! $hour->opens_at || ! $hour->closes_at) {
            return false;
        }

        $time = $at->format('H:i:s');

        return $time >= $hour->opens_at && $time <= $hour->closes_at;
    }

    public function plan(): ?Plan
    {
        return $this->subscription?->plan;
    }

    /** Owner, or an active helper with the given permission. */
    public function userCan(User $user, string $permission): bool
    {
        if ($user->id === $this->owner_id) {
            return true;
        }

        $member = $this->staff()->where('users.id', $user->id)->wherePivot('is_active', true)->first();

        return $member && in_array($permission, $member->pivot->permissions ?? [], true);
    }
}
