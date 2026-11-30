<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Translatable\HasTranslations;

class Dish extends Model
{
    use Audited, HasTranslations, SoftDeletes;

    protected $guarded = ['id'];

    public array $translatable = ['name', 'description'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'is_main' => 'boolean',
            'is_available' => 'boolean',
            'is_sold_out' => 'boolean',
            'available_days' => 'array',
            'rating_avg' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Dish $dish) {
            if (! $dish->slug) {
                $base = Str::slug($dish->getTranslation('name', 'en', false) ?: $dish->getTranslation('name', 'ar')) ?: 'dish';
                $slug = $base;
                $i = 1;
                while (static::withTrashed()->where('kitchen_id', $dish->kitchen_id)->where('slug', $slug)->exists()) {
                    $slug = $base.'-'.++$i;
                }
                $dish->slug = $slug;
            }
        });
    }

    public function scopeOrderable(Builder $query): Builder
    {
        return $query->where('is_available', true)->where('status', 'active');
    }

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    public function menuSection(): BelongsTo
    {
        return $this->belongsTo(MenuSection::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function cuisine(): BelongsTo
    {
        return $this->belongsTo(Cuisine::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DishPhoto::class)->orderBy('sort');
    }

    public function coverPhoto(): HasOne
    {
        return $this->hasOne(DishPhoto::class)->oldestOfMany('sort');
    }

    public function options(): HasMany
    {
        return $this->hasMany(DishOption::class)->orderBy('sort');
    }

    public function dietaryTags(): BelongsToMany
    {
        return $this->belongsToMany(DietaryTag::class);
    }

    public function allergens(): BelongsToMany
    {
        return $this->belongsToMany(Allergen::class);
    }

    public function availability(): HasMany
    {
        return $this->hasMany(DishAvailability::class);
    }

    // ---- Capacity -------------------------------------------------------

    public function availableOn(Carbon $date): bool
    {
        return $this->available_days === null || in_array($date->dayOfWeek, $this->available_days, true);
    }

    /** Portions still orderable on that date; null means unlimited. */
    public function portionsLeft(?Carbon $date = null): ?int
    {
        if ($this->is_sold_out) {
            return 0;
        }

        $date ??= now();
        $row = $this->relationLoaded('availability')
            ? $this->availability->first(fn (DishAvailability $a) => $a->date->isSameDay($date))
            : $this->availability()->whereDate('date', $date)->first();

        $capacity = $row?->capacity ?? $this->daily_capacity;

        if ($capacity === null) {
            return null;
        }

        return max(0, $capacity - ($row?->reserved ?? 0));
    }

    /** Earliest time this dish can be delivered given its minimum notice. */
    public function earliestAt(): Carbon
    {
        return now()->addHours($this->min_notice_hours);
    }
}
