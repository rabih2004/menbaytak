<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Contract prices for one or more business accounts. An item may have quantity tiers;
 * products not on the list get the default discount (if any) off the catalogue price.
 */
class PriceList extends Model
{
    use Audited;

    protected $guarded = ['id'];

    protected $attributes = [
        'currency' => 'USD',
        'default_discount_percent' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'default_discount_percent' => 'decimal:2',
            'is_active' => 'boolean',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function isCurrentlyValid(?Carbon $at = null): bool
    {
        $day = ($at ?? now())->copy()->startOfDay();

        return $this->is_active
            && (! $this->valid_from || $this->valid_from->lte($day))
            && (! $this->valid_to || $this->valid_to->gte($day));
    }

    /** @var array<int, Collection<int, PriceListItem>> */
    protected array $tierCache = [];

    /** Contract unit price for this quantity, or null when the list says nothing about the product. */
    public function priceFor(Dish $dish, int $quantity): ?float
    {
        $tiers = $this->tierCache[$dish->id] ??= $this->items()->where('dish_id', $dish->id)->orderByDesc('min_quantity')->get();
        $tier = $tiers->first(fn (PriceListItem $i) => $i->min_quantity <= $quantity);

        if ($tier) {
            return round((float) $tier->price, 2);
        }

        if ((float) $this->default_discount_percent > 0) {
            return round((float) $dish->price * (1 - (float) $this->default_discount_percent / 100), 2);
        }

        return null;
    }
}
