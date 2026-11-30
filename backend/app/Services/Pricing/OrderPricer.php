<?php

namespace App\Services\Pricing;

use App\Enums\CouponType;
use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\Dish;
use App\Models\ExchangeRate;
use App\Models\Kitchen;
use App\Models\OptionValue;
use App\Models\PriceList;
use App\Models\Promotion;
use App\Models\User;
use App\Models\Zone;
use App\Services\Maps\MapsProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Validates a cart against every kitchen rule and prices it.
 * Prices always come from the database, never from the client.
 */
class OrderPricer
{
    public function __construct(
        protected MapsProvider $maps,
        protected DeliveryFeeCalculator $fees,
    ) {}

    /**
     * @param  list<array{dish_id: int, quantity: int, option_value_ids?: list<int>, notes?: ?string}>  $items
     */
    public function quote(
        Kitchen $kitchen,
        array $items,
        Fulfilment $fulfilment,
        ?float $lat = null,
        ?float $lng = null,
        ?string $couponCode = null,
        float $tip = 0,
        ?User $customer = null,
        ?Carbon $scheduledFor = null,
        ?Company $company = null,
    ): Quote {
        $kitchen->loadMissing(['hours', 'zone']);
        $at = $scheduledFor ?? now();

        $this->assertKitchenCanTakeOrder($kitchen, $at, $scheduledFor);

        // Business buyers pay their contract prices
        $priceList = $company?->priceList;
        $priceList = $priceList?->isCurrentlyValid($at) ? $priceList : null;

        $lines = $this->priceLines($kitchen, $items, $at, $priceList);
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);

        if ($subtotal < (float) $kitchen->min_order) {
            $this->fail('items', __('api/orders.below_minimum', ['amount' => money($kitchen->min_order)]));
        }

        // Delivery fee and distance
        [$deliveryFee, $breakdown, $km, $minutes, $zone] = [0.0, [], null, null, null];

        if ($fulfilment === Fulfilment::Delivery) {
            if ($lat === null || $lng === null) {
                $this->fail('address_id', __('api/orders.address_required'));
            }

            [$deliveryFee, $breakdown, $km, $minutes, $zone] = $this->delivery($kitchen, $lat, $lng, $at);
        } elseif (! $kitchen->offers_pickup) {
            $this->fail('fulfilment', __('api/orders.pickup_not_offered'));
        }

        // Kitchen free-delivery promotion
        if ($deliveryFee > 0 && $this->runningPromotions($kitchen)->contains(fn (Promotion $p) => $p->type === 'free_delivery')) {
            $breakdown['promotion'] = -$deliveryFee;
            $deliveryFee = 0.0;
        }

        // Coupon
        [$discount, $fundedBy, $coupon] = [0.0, null, null];

        if ($couponCode) {
            $coupon = $this->resolveCoupon($couponCode, $kitchen, $subtotal, $customer);
            $discount = $coupon->discountFor($subtotal);
            $fundedBy = $coupon->funded_by->value;

            if ($coupon->type === CouponType::FreeDelivery && $deliveryFee > 0) {
                $discount = $deliveryFee;
            }
        }

        $tip = round(max(0, $tip), 2);

        // Tax on goods and delivery after discounts (tips are not taxed)
        $taxRate = $company?->tax_exempt ? 0.0 : (float) platform('tax.rate', 0);
        $tax = round(max(0, $subtotal - $discount + $deliveryFee) * $taxRate / 100, 2);

        $total = round($subtotal - $discount + $deliveryFee + $tip + $tax, 2);

        return new Quote(
            kitchen: $kitchen,
            lines: $lines,
            subtotal: $subtotal,
            discount: $discount,
            discountFundedBy: $fundedBy,
            deliveryFee: $deliveryFee,
            feeBreakdown: $breakdown,
            tip: $tip,
            total: $total,
            distanceKm: $km,
            travelMinutes: $minutes,
            zone: $zone ?? $kitchen->zone,
            coupon: $coupon,
            scheduledFor: $scheduledFor,
            exchangeRate: ExchangeRate::current(),
            taxRate: $taxRate,
            tax: $tax,
            priceList: $priceList,
        );
    }

    protected function assertKitchenCanTakeOrder(Kitchen $kitchen, Carbon $at, ?Carbon $scheduledFor): void
    {
        if (! $kitchen->isApproved() || ! $kitchen->hasLiveSubscription()) {
            $this->fail('kitchen_id', __('api/orders.kitchen_unavailable'));
        }

        if ($scheduledFor) {
            $maxDays = (int) platform('orders.max_schedule_days_ahead');

            if ($scheduledFor->isPast() || $scheduledFor->gt(now()->addDays($maxDays))) {
                $this->fail('scheduled_for', __('api/orders.invalid_schedule', ['days' => $maxDays]));
            }
        }

        if (! $kitchen->isOpenAt($at)) {
            $this->fail('kitchen_id', $scheduledFor ? __('api/orders.kitchen_closed_at_time') : __('api/orders.kitchen_closed'));
        }

        if (! $scheduledFor && $kitchen->order_cutoff_time && now()->format('H:i:s') > $kitchen->order_cutoff_time) {
            $this->fail('kitchen_id', __('api/orders.past_cutoff'));
        }
    }

    /** @return list<array<string, mixed>> */
    protected function priceLines(Kitchen $kitchen, array $items, Carbon $at, ?PriceList $priceList = null): array
    {
        if ($items === []) {
            $this->fail('items', __('api/orders.empty_cart'));
        }

        $dishes = Dish::with(['options.values'])
            ->whereIn('id', array_column($items, 'dish_id'))
            ->get()
            ->keyBy('id');

        $promotions = $this->runningPromotions($kitchen);
        $lines = [];

        foreach ($items as $i => $item) {
            /** @var Dish|null $dish */
            $dish = $dishes[$item['dish_id']] ?? null;
            $qty = (int) $item['quantity'];

            if (! $dish || $dish->kitchen_id !== $kitchen->id) {
                $this->fail("items.{$i}.dish_id", __('api/orders.one_kitchen_per_order'));
            }

            if (! $dish->is_available || $dish->status !== 'active' || ! $dish->availableOn($at)) {
                $this->fail("items.{$i}.dish_id", __('api/orders.dish_unavailable', ['dish' => $dish->name]));
            }

            if ($dish->min_notice_hours > 0 && $at->lt(now()->addHours($dish->min_notice_hours))) {
                $this->fail("items.{$i}.dish_id", __('api/orders.needs_notice', ['dish' => $dish->name, 'hours' => $dish->min_notice_hours]));
            }

            $left = $dish->portionsLeft($at);

            if ($left !== null && $qty > $left) {
                $this->fail("items.{$i}.quantity", __('api/orders.portions_left', ['dish' => $dish->name, 'count' => $left]));
            }

            $values = $this->resolveOptions($dish, $item['option_value_ids'] ?? [], $i);
            $optionsPrice = round($values->sum(fn (OptionValue $v) => (float) $v->price), 2);
            $unitPrice = $this->promotedPrice($dish, $promotions);

            // Contract price, unless a running promotion is even cheaper
            $contract = $priceList?->priceFor($dish, $qty);
            if ($contract !== null) {
                $unitPrice = round(min($unitPrice, $contract), 2);
            }

            $lines[] = [
                'dish' => $dish,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'options' => $values->all(),
                'options_price' => $optionsPrice,
                'line_total' => round(($unitPrice + $optionsPrice) * $qty, 2),
                'notes' => $item['notes'] ?? null,
            ];
        }

        return $lines;
    }

    /** @return Collection<int, OptionValue> */
    protected function resolveOptions(Dish $dish, array $valueIds, int $index): Collection
    {
        $chosen = collect();

        foreach ($dish->options as $option) {
            $picked = $option->values->whereIn('id', $valueIds)->where('is_available', true);
            $count = $picked->count();

            if (($option->is_required && $count < max(1, $option->min_select)) || $count > $option->max_select) {
                $this->fail("items.{$index}.option_value_ids", __('api/orders.invalid_options', ['option' => $option->name]));
            }

            $chosen = $chosen->merge($picked);
        }

        if ($chosen->count() !== count(array_unique($valueIds))) {
            $this->fail("items.{$index}.option_value_ids", __('api/orders.invalid_options', ['option' => $dish->name]));
        }

        return $chosen;
    }

    /** Best running dish or whole-menu promotion; kitchen-funded by definition. */
    protected function promotedPrice(Dish $dish, Collection $promotions): float
    {
        $price = (float) $dish->price;

        $best = $promotions
            ->filter(fn (Promotion $p) => in_array($p->type, ['percent', 'fixed'], true) && ($p->dish_id === null || $p->dish_id === $dish->id))
            ->map(fn (Promotion $p) => $p->type === 'percent' ? $price * (1 - (float) $p->value / 100) : $price - (float) $p->value)
            ->min();

        return round(max(0, $best ?? $price), 2);
    }

    /** @var array<int, Collection> */
    protected array $promotionCache = [];

    protected function runningPromotions(Kitchen $kitchen): Collection
    {
        return $this->promotionCache[$kitchen->id] ??= $kitchen->promotions()->running()->get();
    }

    /** @return array{0: float, 1: array, 2: float, 3: int, 4: ?Zone} */
    protected function delivery(Kitchen $kitchen, float $lat, float $lng, Carbon $at): array
    {
        $zone = Zone::forPoint($lat, $lng);

        if (! $zone) {
            $this->fail('address_id', __('api/orders.outside_zones'));
        }

        // Cheap straight-line radius check first; paid road-distance call only if it passes
        if ($kitchen->distanceTo($lat, $lng) > $kitchen->delivery_radius_km) {
            $this->fail('address_id', __('api/orders.outside_radius'));
        }

        $route = $this->maps->route($kitchen->lat, $kitchen->lng, $lat, $lng);

        if ($kitchen->offers_platform_delivery) {
            $calc = $this->fees->calculate($zone, $route['km'], $at);

            return [$calc['fee'], $calc['breakdown'], $route['km'], $route['minutes'], $zone];
        }

        if ($kitchen->offers_own_delivery) {
            $fee = (float) ($kitchen->own_delivery_fee ?? 0);

            return [$fee, ['kitchen' => $fee], $route['km'], $route['minutes'], $zone];
        }

        $this->fail('fulfilment', __('api/orders.delivery_not_offered'));
    }

    protected function resolveCoupon(string $code, Kitchen $kitchen, float $subtotal, ?User $customer): Coupon
    {
        $coupon = Coupon::where('code', strtoupper(trim($code)))->where('audience', 'customer')->first();

        if (! $coupon || ! $coupon->isCurrentlyValid() || ($coupon->kitchen_id && $coupon->kitchen_id !== $kitchen->id)) {
            $this->fail('coupon', __('api/orders.coupon_invalid'));
        }

        if ($subtotal < (float) $coupon->min_order) {
            $this->fail('coupon', __('api/orders.coupon_min_order', ['amount' => money($coupon->min_order)]));
        }

        if ($customer) {
            $used = $coupon->redemptions()->where('user_id', $customer->id)->count();

            if ($used >= $coupon->per_user_limit) {
                $this->fail('coupon', __('api/orders.coupon_used'));
            }

            if ($coupon->first_order_only && $customer->orders()->where('status', OrderStatus::Delivered)->exists()) {
                $this->fail('coupon', __('api/orders.coupon_first_order'));
            }
        }

        return $coupon;
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
