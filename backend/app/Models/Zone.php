<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * Delivery zone drawn by admin as a GeoJSON polygon, with its own fee rules.
 */
class Zone extends Model
{
    use Audited, HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['name'];

    protected function casts(): array
    {
        return [
            'polygon' => 'array',
            'is_active' => 'boolean',
            'weather_surcharge_active' => 'boolean',
            'base_fee' => 'decimal:2',
            'per_km_fee' => 'decimal:2',
            'min_fee' => 'decimal:2',
            'max_fee' => 'decimal:2',
            'zone_surcharge' => 'decimal:2',
            'night_surcharge' => 'decimal:2',
            'weather_surcharge' => 'decimal:2',
            'driver_cash_limit' => 'decimal:2',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Zones whose polygon contains the point. */
    public function scopeContaining(Builder $query, float $lat, float $lng): Builder
    {
        return $query->whereRaw(
            'ST_Contains(ST_GeomFromGeoJSON(polygon, 1, 0), POINT(?, ?))',
            [$lng, $lat]
        );
    }

    public static function forPoint(float $lat, float $lng): ?self
    {
        return static::active()->containing($lat, $lng)->first();
    }

    public function kitchens(): HasMany
    {
        return $this->hasMany(Kitchen::class);
    }

    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
