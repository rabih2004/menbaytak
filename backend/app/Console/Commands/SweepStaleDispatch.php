<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Jobs\AutoRejectOrder;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Services\Dispatch\DispatchService;
use Illuminate\Console\Command;

/**
 * Safety net for queue hiccups: expires overdue offers, starts due dispatches
 * and auto-rejects orders whose accept window passed.
 */
class SweepStaleDispatch extends Command
{
    protected $signature = 'dispatch:sweep';

    protected $description = 'Expire stale offers, start due dispatches, auto-reject unanswered orders';

    public function handle(DispatchService $dispatch): int
    {
        DeliveryOffer::where('status', OfferStatus::Pending)->where('expires_at', '<', now()->subSeconds(10))
            ->with('delivery.order.kitchen', 'driver')
            ->each(fn (DeliveryOffer $offer) => $dispatch->expire($offer));

        Delivery::where('status', DeliveryStatus::Pending)->whereNotNull('dispatch_at')->where('dispatch_at', '<=', now())
            ->with('order.kitchen')
            ->each(fn (Delivery $delivery) => $dispatch->start($delivery));

        Order::where('status', OrderStatus::Placed)->where('accept_deadline_at', '<', now())
            ->pluck('id')
            ->each(fn (int $id) => AutoRejectOrder::dispatchSync($id));

        return self::SUCCESS;
    }
}
