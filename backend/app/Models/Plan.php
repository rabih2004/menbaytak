<?php

namespace App\Models;

use App\Enums\PlanAudience;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * Subscription plan for kitchens (Starter / Pro / Premium) or drivers.
 * Feature limits live in the `features` JSON so new tiers need no migration.
 */
class Plan extends Model
{
    use Audited, HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['name', 'description'];

    protected function casts(): array
    {
        return [
            'audience' => PlanAudience::class,
            'price' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFor(Builder $query, PlanAudience $audience): Builder
    {
        return $query->where('audience', $audience);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function feature(string $key, mixed $default = null): mixed
    {
        return data_get($this->features, $key, $default);
    }

    public function allows(string $feature): bool
    {
        return (bool) $this->feature($feature, false);
    }
}
