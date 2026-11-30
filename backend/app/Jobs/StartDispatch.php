<?php

namespace App\Jobs;

use App\Models\Delivery;
use App\Services\Dispatch\DispatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fires when it is time to find a driver (timed to the kitchen's preparation). */
class StartDispatch implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue('dispatch');
    }

    public function handle(DispatchService $dispatch): void
    {
        $delivery = Delivery::with('order.kitchen')->find($this->deliveryId);

        // The kitchen may have changed prep time; a newer job will run at the new time
        if (! $delivery || ($delivery->dispatch_at && $delivery->dispatch_at->isFuture())) {
            return;
        }

        $dispatch->start($delivery);
    }
}
