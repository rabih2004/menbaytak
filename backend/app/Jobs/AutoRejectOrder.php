<?php

namespace App\Jobs;

use App\Enums\ActorType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The kitchen did not answer in time, so the customer is never left waiting. */
class AutoRejectOrder implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId) {}

    public function handle(OrderService $orders): void
    {
        $order = Order::find($this->orderId);

        if ($order?->status === OrderStatus::Placed && $order->accept_deadline_at?->isPast()) {
            $orders->reject($order, __('api/orders.auto_rejected'), ActorType::System);
        }
    }
}
