<?php

namespace App\Jobs;

use App\Models\DeliveryOffer;
use App\Services\Dispatch\DispatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireDeliveryOffer implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $offerId)
    {
        $this->onQueue('dispatch');
    }

    public function handle(DispatchService $dispatch): void
    {
        if ($offer = DeliveryOffer::with('delivery.order.kitchen', 'driver')->find($this->offerId)) {
            $dispatch->expire($offer);
        }
    }
}
