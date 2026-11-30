<?php

namespace App\Services\Payments;

use App\Enums\ActorType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Jobs\AutoRejectOrder;
use App\Jobs\ExpirePendingPayment;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Ledger\OrderAccounting;
use App\Services\Orders\OrderService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Online order payments. An order paid online waits in "pending_payment" and reaches
 * the kitchen only after the provider confirms the money.
 */
class PaymentService
{
    public function __construct(
        protected OrderAccounting $accounting,
        protected OrderService $orders,
    ) {}

    public function gateway(PaymentMethod $method): PaymentGateway
    {
        return match ($method) {
            PaymentMethod::Whish => app(WhishGateway::class),
            default => throw new InvalidArgumentException("No online gateway for [{$method->value}]."),
        };
    }

    /** Creates the pending payment and returns the provider's checkout URL. */
    public function start(Order $order, string $returnUrl): string
    {
        $payment = $order->payments()->create([
            'user_id' => $order->customer_id,
            'method' => $order->payment_method,
            'provider' => $order->payment_method->value,
            'status' => 'pending',
            'amount' => $order->total,
            'currency' => $order->currency,
            'exchange_rate' => $order->exchange_rate,
        ]);

        $url = $this->gateway($order->payment_method)->checkout($payment, "Men Baytak {$order->number}", $returnUrl);

        ExpirePendingPayment::dispatch($order->id)->delay(now()->addMinutes((int) config('menbaytak.payments.pending_minutes', 20)));

        return $url;
    }

    /** Re-checks with the provider and moves the order on. Safe to call repeatedly. */
    public function confirm(Payment $payment): string
    {
        if ($payment->status !== 'pending') {
            return $payment->status;
        }

        $status = $this->gateway($payment->method)->status($payment);

        if ($status === 'succeeded') {
            $this->markPaid($payment);
        } elseif ($status === 'failed') {
            $payment->update(['status' => 'failed']);
            $order = $payment->payable;

            if ($order instanceof Order && $order->status === OrderStatus::PendingPayment) {
                $this->orders->cancel($order, ActorType::System, __('api/orders.payment_failed'));
            }
        }

        return $status;
    }

    public function markPaid(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($payment->status === 'succeeded') {
                return;
            }

            $payment->update(['status' => 'succeeded', 'paid_at' => now()]);

            $order = $payment->payable;

            if (! $order instanceof Order || $order->status !== OrderStatus::PendingPayment) {
                return;
            }

            $order->update(['payment_status' => PaymentStatus::Paid]);
            $this->accounting->recordPrepaid($order);

            if ($order->scheduled_for) {
                $this->orders->transition($order, OrderStatus::Scheduled, ActorType::System);
            } else {
                $order = $this->orders->transition($order, OrderStatus::Placed, ActorType::System, extra: [
                    'accept_deadline_at' => now()->addSeconds($order->kitchen->accept_timeout_seconds ?? (int) platform('orders.kitchen_accept_timeout_seconds')),
                ]);
                AutoRejectOrder::dispatch($order->id)->delay($order->accept_deadline_at);
            }
        });
    }
}
