<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Live driver position. Sent only to the customer and kitchen of the active delivery
 * (location privacy) and to the admin live map.
 */
class DriverLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public int $driverId,
        public ?int $orderId,
        public ?int $kitchenId,
        public float $lat,
        public float $lng,
        public ?float $heading = null,
        public ?int $etaMinutes = null,
    ) {}

    public function broadcastAs(): string
    {
        return 'driver.location';
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('ops')];

        if ($this->orderId) {
            $channels[] = new PrivateChannel("order.{$this->orderId}");
            $channels[] = new PrivateChannel("kitchen.{$this->kitchenId}");
        }

        return $channels;
    }

    public function broadcastWith(): array
    {
        return [
            'driver_id' => $this->driverId,
            'order_id' => $this->orderId,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'heading' => $this->heading,
            'eta_minutes' => $this->etaMinutes,
            'at' => now()->toIso8601String(),
        ];
    }
}
