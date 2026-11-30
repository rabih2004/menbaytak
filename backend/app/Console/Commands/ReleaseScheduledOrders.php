<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Illuminate\Console\Command;

/** Scheduled orders wait in "Scheduled" and enter the live flow ahead of their time. */
class ReleaseScheduledOrders extends Command
{
    protected $signature = 'orders:release-scheduled';

    protected $description = 'Move scheduled orders into the live flow when it is time to cook them';

    public function handle(OrderService $orders): int
    {
        $lead = (int) platform('orders.scheduled_release_minutes_before');

        Order::where('status', OrderStatus::Scheduled)
            ->where('scheduled_for', '<=', now()->addMinutes($lead))
            ->with('kitchen')
            ->each(function (Order $order) use ($orders) {
                $orders->release($order);
                $this->line("Released {$order->number}");
            });

        return self::SUCCESS;
    }
}
