<?php

namespace App\Services\Orders;

use App\Enums\ActorType;
use App\Enums\DeliveryStatus;
use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\OrderStatusChanged;
use App\Jobs\AutoRejectOrder;
use App\Jobs\StartDispatch;
use App\Models\Address;
use App\Models\Block;
use App\Models\Company;
use App\Models\Dish;
use App\Models\DishAvailability;
use App\Models\FeatureFlag;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use App\Services\Business\BusinessBilling;
use App\Services\Business\BuyerContext;
use App\Services\Ledger\OrderAccounting;
use App\Services\Pricing\OrderPricer;
use App\Services\Pricing\Quote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The order lifecycle: placed → accepted → preparing → ready → picked up → on the way → delivered,
 * with rejected / cancelled / failed side paths. Every change is time-stamped, logged and broadcast.
 */
class OrderService
{
    public function __construct(
        protected OrderPricer $pricer,
        protected OrderAccounting $accounting,
    ) {}

    // ---- Placing --------------------------------------------------------

    /**
     * A business buyer passes branch_id: the order is delivered to that branch, priced at the
     * company's price list and may be paid on credit.
     *
     * @param  array{kitchen_id: int, items: array, fulfilment: string, address_id?: ?int, branch_id?: ?int, payment_method: string,
     *               coupon?: ?string, tip?: float, notes?: ?string, po_number?: ?string, scheduled_for?: ?string, leave_at_door?: bool, source?: string}  $data
     */
    public function place(User $customer, array $data): Order
    {
        $kitchen = Kitchen::findOrFail($data['kitchen_id']);
        $fulfilment = Fulfilment::from($data['fulfilment']);
        $method = PaymentMethod::from($data['payment_method']);
        $scheduledFor = ! empty($data['scheduled_for']) ? Carbon::parse($data['scheduled_for']) : null;
        $buyer = BuyerContext::resolve($customer, $data['branch_id'] ?? null);
        $address = null;

        if ($fulfilment === Fulfilment::Delivery && ! $buyer) {
            $address = $customer->addresses()->findOrFail($data['address_id'] ?? 0);
        }

        $this->assertCustomerMayUse($customer, $method, $kitchen, $buyer);

        $quote = $this->pricer->quote(
            kitchen: $kitchen,
            items: $data['items'],
            fulfilment: $fulfilment,
            lat: $buyer?->branch->lat ?? $address?->lat,
            lng: $buyer?->branch->lng ?? $address?->lng,
            couponCode: $data['coupon'] ?? null,
            tip: (float) ($data['tip'] ?? 0),
            customer: $customer,
            scheduledFor: $scheduledFor,
            company: $buyer?->company,
        );

        if ($method === PaymentMethod::Cash && $this->isNewCashRisk($customer, $quote->total)) {
            throw ValidationException::withMessages(['payment_method' => __('api/orders.cash_limit_new_account')]);
        }

        if ($method === PaymentMethod::Wallet && (float) ($customer->wallet?->balance ?? 0) < $quote->total) {
            throw ValidationException::withMessages(['payment_method' => __('api/orders.wallet_insufficient')]);
        }

        $order = DB::transaction(function () use ($customer, $kitchen, $quote, $fulfilment, $method, $address, $data, $buyer) {
            if ($method === PaymentMethod::Credit) {
                $this->assertCreditAvailable($buyer->company, $quote->total);
            }

            return $this->createOrder($customer, $kitchen, $quote, $fulfilment, $method, $address, $data, $buyer);
        });

        if ($order->status === OrderStatus::Placed) {
            $this->notifyPlaced($order);
        }

        return $order;
    }

    protected function createOrder(User $customer, Kitchen $kitchen, Quote $quote, Fulfilment $fulfilment, PaymentMethod $method, ?Address $address, array $data, ?BuyerContext $buyer = null): Order
    {
        $branch = $fulfilment === Fulfilment::Delivery ? $buyer?->branch : null;

        $this->reserveCapacity($quote);

        // Paid online: the kitchen sees the order only after the provider confirms payment
        $status = match (true) {
            in_array($method, [PaymentMethod::Whish, PaymentMethod::Card], true) => OrderStatus::PendingPayment,
            (bool) $quote->scheduledFor => OrderStatus::Scheduled,
            default => OrderStatus::Placed,
        };
        $deliveryBy = $fulfilment === Fulfilment::Delivery ? ($kitchen->offers_platform_delivery ? 'platform' : 'kitchen') : null;

        $order = Order::create([
            'number' => $this->nextNumber(),
            'customer_id' => $customer->id,
            'company_id' => $buyer?->company->id,
            'branch_id' => $buyer?->branch->id,
            'kitchen_id' => $kitchen->id,
            'zone_id' => $quote->zone?->id,
            'status' => $status,
            'fulfilment' => $fulfilment,
            'delivery_by' => $deliveryBy,
            'scheduled_for' => $quote->scheduledFor,
            'leave_at_door' => (bool) ($data['leave_at_door'] ?? false),
            'address_id' => $address?->id,
            'address_snapshot' => $branch?->snapshot() ?? $address?->snapshot(),
            'lat' => $branch?->lat ?? $address?->lat,
            'lng' => $branch?->lng ?? $address?->lng,
            'distance_km' => $quote->distanceKm,
            'currency' => 'USD',
            'exchange_rate' => $quote->exchangeRate,
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'discount_funded_by' => $quote->discountFundedBy,
            'delivery_fee' => $quote->deliveryFee,
            'tip' => $quote->tip,
            'tax_rate' => $quote->taxRate,
            'tax' => $quote->tax,
            'price_list_id' => $quote->priceList?->id,
            'platform_commission' => $this->commission($kitchen, $quote->subtotal),
            'total' => $quote->total,
            'coupon_id' => $quote->coupon?->id,
            'payment_method' => $method,
            'payment_status' => PaymentStatus::Pending,
            'notes' => $data['notes'] ?? null,
            'po_number' => $buyer ? ($data['po_number'] ?? null) : null,
            'pickup_code' => (string) random_int(100000, 999999),
            'delivery_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'source' => $data['source'] ?? 'app',
            'accept_deadline_at' => $status === OrderStatus::Placed ? $this->acceptDeadline($kitchen) : null,
        ]);

        foreach ($quote->lines as $line) {
            $item = $order->items()->create([
                'dish_id' => $line['dish']->id,
                'name' => $line['dish']->getTranslations('name'),
                'unit_price' => $line['unit_price'],
                'options_price' => $line['options_price'],
                'quantity' => $line['quantity'],
                'line_total' => $line['line_total'],
                'notes' => $line['notes'],
            ]);

            foreach ($line['options'] as $value) {
                $item->options()->create([
                    'option_value_id' => $value->id,
                    'option_name' => $value->option->getTranslations('name'),
                    'value_name' => $value->getTranslations('name'),
                    'price' => $value->price,
                ]);
            }
        }

        if ($quote->coupon) {
            $quote->coupon->redemptions()->create([
                'user_id' => $customer->id,
                'order_id' => $order->id,
                'amount' => $quote->discount,
            ]);
            $quote->coupon->increment('used_count');
        }

        if ($deliveryBy === 'platform') {
            $order->delivery()->create([
                'status' => DeliveryStatus::Pending,
                'fee' => $quote->deliveryFee,
                'fee_breakdown' => $quote->feeBreakdown,
                'distance_km' => $quote->distanceKm,
                'cash_to_collect' => $method === PaymentMethod::Cash ? $quote->total : 0,
            ]);
        }

        if ($method === PaymentMethod::Wallet) {
            $order->payments()->create([
                'user_id' => $customer->id, 'method' => $method, 'status' => 'succeeded',
                'amount' => $quote->total, 'exchange_rate' => $quote->exchangeRate, 'paid_at' => now(),
            ]);
            $order->update(['payment_status' => PaymentStatus::Paid]);
            $this->accounting->recordPrepaid($order);
        }

        if ($method === PaymentMethod::Cash) {
            $customer->increment('cash_orders_count');
        }

        $this->log($order, null, $status, ActorType::Customer, $customer->id);

        return $order;
    }

    // ---- Kitchen actions ------------------------------------------------

    public function accept(Order $order, int $prepMinutes, ?User $actor = null): Order
    {
        $order = $this->transition($order, OrderStatus::Accepted, ActorType::Kitchen, $actor, extra: [
            'accepted_at' => now(),
            'prep_minutes' => $prepMinutes,
            'estimated_ready_at' => now()->addMinutes($prepMinutes),
            'estimated_delivery_at' => now()->addMinutes($prepMinutes + $this->travelMinutes($order)),
        ]);

        // One tap for the cook: accepting starts preparation
        $order = $this->transition($order, OrderStatus::Preparing, ActorType::Kitchen, $actor);

        if ($order->usesPlatformDriver()) {
            $this->scheduleDispatch($order);
        }

        return $order;
    }

    public function reject(Order $order, string $reason, ActorType $by = ActorType::Kitchen, ?User $actor = null): Order
    {
        $order = $this->transition($order, OrderStatus::Rejected, $by, $actor, $reason, [
            'cancelled_at' => now(),
            'cancelled_by' => $by->value,
            'cancel_reason' => $reason,
        ]);

        $this->afterCancellation($order);

        return $order;
    }

    public function updatePrepTime(Order $order, int $prepMinutes, ?User $actor = null): Order
    {
        $order->update([
            'prep_minutes' => $prepMinutes,
            'estimated_ready_at' => $order->accepted_at->copy()->addMinutes($prepMinutes),
            'estimated_delivery_at' => $order->accepted_at->copy()->addMinutes($prepMinutes + $this->travelMinutes($order)),
        ]);

        $this->log($order, $order->status, $order->status, ActorType::Kitchen, $actor?->id, 'prep_time_updated', meta: ['prep_minutes' => $prepMinutes]);

        if ($order->usesPlatformDriver() && $order->delivery?->isUnassigned()) {
            $this->scheduleDispatch($order);
        }

        OrderStatusChanged::dispatch($order, $order->status->value, 'prep_time_updated');

        return $order;
    }

    public function markReady(Order $order, ?User $actor = null): Order
    {
        return $this->transition($order, OrderStatus::Ready, ActorType::Kitchen, $actor, extra: ['ready_at' => now()]);
    }

    /** Self-pickup or kitchen's own delivery: the kitchen confirms hand-over with the customer's code. */
    public function completeByKitchen(Order $order, string $code, ?User $actor = null): Order
    {
        if ($order->usesPlatformDriver()) {
            throw ValidationException::withMessages(['order' => __('api/orders.driver_must_complete')]);
        }

        if (! hash_equals($order->fulfilment === Fulfilment::Pickup ? $order->pickup_code : $order->delivery_pin, $code)) {
            throw ValidationException::withMessages(['code' => __('api/orders.wrong_code')]);
        }

        return $this->complete($order, ActorType::Kitchen, $actor);
    }

    // ---- Driver actions -------------------------------------------------

    /** Driver confirms pickup with the order code shown in the kitchen app. */
    public function pickUp(Order $order, string $pickupCode, User $actor): Order
    {
        if (! hash_equals($order->pickup_code, $pickupCode)) {
            throw ValidationException::withMessages(['code' => __('api/orders.wrong_code')]);
        }

        $order->delivery->update(['status' => DeliveryStatus::PickedUp, 'picked_up_at' => now()]);
        $order = $this->transition($order, OrderStatus::PickedUp, ActorType::Driver, $actor, extra: ['picked_up_at' => now()]);

        $eta = $this->travelMinutes($order);

        return $this->transition($order, OrderStatus::OnTheWay, ActorType::Driver, $actor, extra: [
            'estimated_delivery_at' => now()->addMinutes($eta),
        ]);
    }

    /** Delivery confirmed with the customer's 4-digit PIN, or a doorstep photo for "leave at door". */
    public function deliverByDriver(Order $order, User $actor, ?string $pin = null, ?string $photoPath = null): Order
    {
        if ($order->leave_at_door && $photoPath) {
            $order->delivery->update(['proof_photo' => $photoPath]);
        } elseif (! $pin || ! hash_equals($order->delivery_pin, $pin)) {
            throw ValidationException::withMessages(['pin' => __('api/orders.wrong_pin')]);
        }

        return $this->complete($order, ActorType::Driver, $actor);
    }

    public function failDelivery(Order $order, string $reason, User $actor): Order
    {
        $order->delivery?->update(['status' => DeliveryStatus::Failed, 'failure_reason' => $reason]);

        return $this->transition($order, OrderStatus::Failed, ActorType::Driver, $actor, $reason);
    }

    // ---- Customer / admin -----------------------------------------------

    public function cancel(Order $order, ActorType $by, string $reason, ?User $actor = null): Order
    {
        if ($by === ActorType::Customer && ! $order->status->customerCanCancel()) {
            throw ValidationException::withMessages(['order' => __('api/orders.cancel_contact_support')]);
        }

        $order = $this->transition($order, OrderStatus::Cancelled, $by, $actor, $reason, [
            'cancelled_at' => now(),
            'cancelled_by' => $by->value,
            'cancel_reason' => $reason,
        ]);

        $this->afterCancellation($order);

        return $order;
    }

    /** Move a scheduled order into the live flow (called by the scheduler). */
    public function release(Order $order): Order
    {
        $order = $this->transition($order, OrderStatus::Placed, ActorType::System, extra: [
            'accept_deadline_at' => $this->acceptDeadline($order->kitchen),
        ]);

        $this->notifyPlaced($order);

        return $order;
    }

    /** Driver sub-steps (arrived at kitchen / at customer) for delivery-time reports. */
    public function logDriverEvent(Order $order, string $event, User $actor, array $meta = []): void
    {
        $this->log($order, $order->status, $order->status, ActorType::Driver, $actor->id, $event, meta: $meta);
        OrderStatusChanged::dispatch($order, $order->status->value, $event);
    }

    // ---- Internals ------------------------------------------------------

    public function transition(Order $order, OrderStatus $to, ActorType $by, ?User $actor = null, ?string $note = null, array $extra = []): Order
    {
        return DB::transaction(function () use ($order, $to, $by, $actor, $note, $extra) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $order->status;

            if (! $from->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => __('api/orders.invalid_transition', ['from' => $from->getLabel(), 'to' => $to->getLabel()]),
                ]);
            }

            $order->fill($extra + ['status' => $to])->save();
            $this->log($order, $from, $to, $by, $actor?->id, note: $note);

            DB::afterCommit(fn () => OrderStatusChanged::dispatch($order->fresh('delivery'), $from->value));

            return $order;
        });
    }

    protected function complete(Order $order, ActorType $by, ?User $actor): Order
    {
        $order = $this->transition($order, OrderStatus::Delivered, $by, $actor, extra: ['delivered_at' => now()]);

        DB::transaction(function () use ($order) {
            if ($delivery = $order->delivery) {
                $delivery->update(['status' => DeliveryStatus::Delivered, 'delivered_at' => now()]);
                $delivery->driver?->decrement('active_jobs');
                $delivery->driver?->increment('deliveries_count');
            }

            if ($order->isCash()) {
                $order->update(['payment_status' => PaymentStatus::Paid]);
                $order->payments()->create([
                    'user_id' => $order->customer_id, 'method' => PaymentMethod::Cash, 'status' => 'succeeded',
                    'amount' => $order->total, 'exchange_rate' => $order->exchange_rate, 'paid_at' => now(),
                ]);
            }

            $order->kitchen()->increment('orders_count');

            foreach ($order->items as $item) {
                Dish::whereKey($item->dish_id)->increment('orders_count', $item->quantity);
            }

            $this->accounting->recordDelivered($order);

            if ($order->isBusiness()) {
                app(BusinessBilling::class)->invoiceOrder($order->fresh());
            }
        });

        return $order;
    }

    protected function afterCancellation(Order $order): void
    {
        $this->releaseCapacity($order);

        if ($order->delivery) {
            if ($order->delivery->driver_id && ! $order->delivery->isUnassigned()) {
                $order->delivery->driver?->decrement('active_jobs');
            }
            $order->delivery->offers()->where('status', 'pending')->update(['status' => 'withdrawn']);
            $order->delivery->update(['status' => DeliveryStatus::Cancelled]);
        }

        if ($order->coupon_id) {
            $order->coupon?->decrement('used_count');
            $order->coupon?->redemptions()->where('order_id', $order->id)->delete();
        }

        // Prepaid orders are refunded to the wallet instantly
        if ($order->payment_status === PaymentStatus::Paid && ! $order->isCash()) {
            app(RefundService::class)->refundFull($order, __('api/orders.refund_reason_cancelled'));
        }
    }

    protected function reserveCapacity(Quote $quote): void
    {
        $date = ($quote->scheduledFor ?? now())->toDateString();

        foreach ($quote->lines as $line) {
            $dish = $line['dish'];

            if ($dish->daily_capacity === null) {
                continue;
            }

            $row = DishAvailability::firstOrCreate(['dish_id' => $dish->id, 'date' => $date], ['capacity' => $dish->daily_capacity]);
            $row = DishAvailability::whereKey($row->id)->lockForUpdate()->first();

            if ($row->capacity !== null && $row->reserved + $line['quantity'] > $row->capacity) {
                throw ValidationException::withMessages([
                    'items' => __('api/orders.portions_left', ['dish' => $dish->name, 'count' => max(0, $row->capacity - $row->reserved)]),
                ]);
            }

            $row->increment('reserved', $line['quantity']);
        }
    }

    protected function releaseCapacity(Order $order): void
    {
        $date = ($order->scheduled_for ?? $order->created_at)->toDateString();

        foreach ($order->items as $item) {
            DishAvailability::where('dish_id', $item->dish_id)->whereDate('date', $date)
                ->where('reserved', '>=', $item->quantity)
                ->decrement('reserved', $item->quantity);
        }
    }

    protected function scheduleDispatch(Order $order): void
    {
        // Offer the job so the driver arrives as the food is ready, not before
        $pickupLead = 10 + (int) platform('dispatch.arrive_before_ready_minutes');
        $dispatchAt = $order->estimated_ready_at->copy()->subMinutes($pickupLead);
        $dispatchAt = $dispatchAt->isPast() ? now() : $dispatchAt;

        $order->delivery->update(['dispatch_at' => $dispatchAt]);

        StartDispatch::dispatch($order->delivery->id)->delay($dispatchAt);
    }

    protected function notifyPlaced(Order $order): void
    {
        AutoRejectOrder::dispatch($order->id)->delay($order->accept_deadline_at);
    }

    protected function acceptDeadline(Kitchen $kitchen): Carbon
    {
        return now()->addSeconds($kitchen->accept_timeout_seconds ?? (int) platform('orders.kitchen_accept_timeout_seconds'));
    }

    protected function travelMinutes(Order $order): int
    {
        if (! $order->isDelivery() || ! $order->distance_km) {
            return 0;
        }

        return (int) ceil($order->distance_km / (float) platform('dispatch.average_speed_kmh') * 60) + 5;
    }

    protected function commission(Kitchen $kitchen, float $subtotal): float
    {
        if (! FeatureFlag::enabled('commission')) {
            return 0.0;
        }

        return round($subtotal * ((float) ($kitchen->plan()?->commission_rate ?? 0)) / 100, 2);
    }

    protected function assertCustomerMayUse(User $customer, PaymentMethod $method, Kitchen $kitchen, ?BuyerContext $buyer = null): void
    {
        if (! $customer->isActive()) {
            throw ValidationException::withMessages(['account' => __('auth.account_suspended')]);
        }

        // Google/Apple accounts must add a phone first: kitchens and drivers need to reach the customer
        if (! $customer->phone || ! $customer->phone_verified_at) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_required')]);
        }

        if (Block::where('blockable_type', 'user')->where('blockable_id', $customer->id)
            ->whereIn('blocker_id', [$kitchen->owner_id])->exists()) {
            throw ValidationException::withMessages(['kitchen_id' => __('api/orders.kitchen_unavailable')]);
        }

        $enabled = [PaymentMethod::Cash, PaymentMethod::Wallet];
        if (FeatureFlag::enabled('whish_payments')) {
            $enabled[] = PaymentMethod::Whish;
        }
        if (FeatureFlag::enabled('card_payments')) {
            $enabled[] = PaymentMethod::Card;
        }
        if ($buyer?->company->allowsCredit()) {
            $enabled[] = PaymentMethod::Credit;
        }

        if (! in_array($method, $enabled, true)) {
            throw ValidationException::withMessages(['payment_method' => __('validation.in', ['attribute' => 'payment_method'])]);
        }
    }

    /** Runs inside the order transaction with the company row locked, so two buyers cannot overspend the limit together. */
    protected function assertCreditAvailable(Company $company, float $total): void
    {
        $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();

        if (platform('business.block_credit_when_overdue', true) && $company->hasOverdueInvoices()) {
            throw ValidationException::withMessages(['payment_method' => __('api/business.credit_overdue')]);
        }

        if ($company->availableCredit() < $total) {
            throw ValidationException::withMessages(['payment_method' => __('api/business.credit_insufficient', [
                'available' => money($company->availableCredit()),
            ])]);
        }
    }

    /** Fraud control: limit cash orders on brand-new accounts. */
    protected function isNewCashRisk(User $customer, float $total): bool
    {
        $hasDelivered = $customer->orders()->where('status', OrderStatus::Delivered)->exists();

        return ! $hasDelivered
            && ($customer->cash_orders_count >= (int) platform('orders.new_account_cash_order_limit')
                || $total > (float) platform('orders.new_account_cash_max_total'));
    }

    protected function nextNumber(): string
    {
        do {
            $number = 'MB'.now()->format('ymd').str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (Order::where('number', $number)->exists());

        return $number;
    }

    protected function log(Order $order, ?OrderStatus $from, OrderStatus $to, ActorType $by, ?int $actorId, ?string $event = null, ?string $note = null, array $meta = []): void
    {
        $order->statusHistory()->create([
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'event' => $event,
            'actor_type' => $by,
            'actor_id' => $actorId,
            'note' => $note,
            'meta' => $meta ?: null,
        ]);
    }
}
