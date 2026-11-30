<?php

namespace App\Jobs;

use App\Enums\ActorType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Unpaid online orders are cancelled after the payment window (capacity is released). */
class ExpirePendingPayment implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId) {}

    public function handle(PaymentService $payments, OrderService $orders): void
    {
        $order = Order::find($this->orderId);

        if ($order?->status !== OrderStatus::PendingPayment) {
            return;
        }

        $pending = $order->payments()->where('status', 'pending')->latest('id')->first();

        if ($pending && $payments->confirm($pending) === 'succeeded') {
            return;
        }

        if ($order->fresh()->status === OrderStatus::PendingPayment) {
            $orders->cancel($order, ActorType::System, __('api/orders.payment_expired'));
        }
    }
}
