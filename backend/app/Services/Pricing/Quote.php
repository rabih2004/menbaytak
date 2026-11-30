<?php

namespace App\Services\Pricing;

use App\Models\Coupon;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\OptionValue;
use App\Models\PriceList;
use App\Models\Zone;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;

/** Priced, validated cart ready to become an order. */
final class Quote implements Arrayable
{
    /**
     * @param  list<array{dish: Dish, quantity: int, unit_price: float, options: list<OptionValue>, options_price: float, line_total: float, notes: ?string}>  $lines
     */
    public function __construct(
        public readonly Kitchen $kitchen,
        public readonly array $lines,
        public readonly float $subtotal,
        public readonly float $discount,
        public readonly ?string $discountFundedBy,
        public readonly float $deliveryFee,
        public readonly array $feeBreakdown,
        public readonly float $tip,
        public readonly float $total,
        public readonly ?float $distanceKm,
        public readonly ?int $travelMinutes,
        public readonly ?Zone $zone,
        public readonly ?Coupon $coupon,
        public readonly ?Carbon $scheduledFor,
        public readonly ?float $exchangeRate,
        public readonly float $taxRate = 0,
        public readonly float $tax = 0,
        public readonly ?PriceList $priceList = null,
    ) {}

    public function toArray(): array
    {
        return [
            'kitchen_id' => $this->kitchen->id,
            'items' => array_map(fn ($l) => [
                'dish_id' => $l['dish']->id,
                'name' => $l['dish']->name,
                'quantity' => $l['quantity'],
                'unit_price' => $l['unit_price'],
                'options_price' => $l['options_price'],
                'line_total' => $l['line_total'],
            ], $this->lines),
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'delivery_fee' => $this->deliveryFee,
            'fee_breakdown' => $this->feeBreakdown,
            'tip' => $this->tip,
            'tax_rate' => $this->taxRate,
            'tax' => $this->tax,
            'total' => $this->total,
            'total_lbp' => $this->exchangeRate ? (int) round($this->total * $this->exchangeRate) : null,
            'exchange_rate' => $this->exchangeRate,
            'distance_km' => $this->distanceKm,
            'estimated_minutes' => $this->travelMinutes !== null ? $this->travelMinutes + $this->kitchen->default_prep_minutes : null,
            'coupon' => $this->coupon?->code,
            'scheduled_for' => $this->scheduledFor?->toIso8601String(),
            'price_list' => $this->priceList?->name,
            'currency' => 'USD',
        ];
    }
}
