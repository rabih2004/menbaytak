<?php

namespace App\Models;

use App\Enums\StaffRole;
use App\Enums\UserStatus;
use App\Enums\WalletType;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * One users table for every app. A person can be a customer, a kitchen owner/helper,
 * a driver and (if is_staff) an admin at the same time.
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'phone', 'email', 'password', 'avatar', 'locale', 'default_mode',
        'google_id', 'apple_id', 'referred_by_id',
    ];

    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'google_id', 'apple_id',
    ];

    /** Mirror the column defaults so a freshly created user is usable without a reload. */
    protected $attributes = [
        'status' => 'active',
        'locale' => 'ar',
        'default_mode' => 'customer',
        'is_staff' => false,
    ];

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'status' => UserStatus::class,
            'is_staff' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->referral_code ??= strtoupper(Str::random(8));
        });
    }

    // ---- Filament -------------------------------------------------------

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_staff
            && $this->status === UserStatus::Active
            && $this->hasAnyRole(StaffRole::values());
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    // Authenticator-app two-step sign-in for staff (Filament MFA)

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->two_factor_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => $secret ? now() : null,
        ])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email ?? $this->phone ?? $this->name;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->two_factor_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['two_factor_recovery_codes' => $codes])->save();
    }

    // ---- Relations ------------------------------------------------------

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function ownedKitchen(): HasOne
    {
        return $this->hasOne(Kitchen::class, 'owner_id');
    }

    public function staffKitchens(): BelongsToMany
    {
        return $this->belongsToMany(Kitchen::class, 'kitchen_staff')
            ->using(KitchenStaff::class)
            ->withPivot(['id', 'role', 'permissions', 'is_active'])
            ->withTimestamps();
    }

    public function driver(): HasOne
    {
        return $this->hasOne(Driver::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    /** Business accounts this person buys for (B2B). */
    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function membershipOf(int $companyId): ?CompanyMember
    {
        return $this->companyMemberships()->where('company_id', $companyId)->first();
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class, 'owner_id')
            ->where('owner_type', $this->getMorphClass())
            ->where('type', WalletType::CustomerCredit->value);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'opened_by_id');
    }

    // ---- Helpers --------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** The kitchen this user may act for (owner first, then active helper). */
    public function currentKitchen(): ?Kitchen
    {
        return $this->ownedKitchen
            ?? $this->staffKitchens()->wherePivot('is_active', true)->first();
    }
}
