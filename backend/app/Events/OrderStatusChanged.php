<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Every status change is pushed live to the customer, the kitchen and the admin live map.
 */
class OrderStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Order $order,
        public ?string $from = null,
        public ?string $event = null,
    ) {}

    public function broadcastAs(): string
    {
        return 'order.status';
    }

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel("order.{$this->order->id}"),
            new PrivateChannel("kitchen.{$this->order->kitchen_id}"),
            new PrivateChannel('ops'),
        ];

        if ($driverId = $this->order->delivery?->driver_id) {
            $channels[] = new PrivateChannel("driver.{$driverId}");
        }

        return $channels;
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->id,
            'number' => $this->order->number,
            'status' => $this->order->status->value,
            'status_label' => $this->order->status->getLabel(),
            'from' => $this->from,
            'event' => $this->event,
            'estimated_ready_at' => $this->order->estimated_ready_at?->toIso8601String(),
            'estimated_delivery_at' => $this->order->estimated_delivery_at?->toIso8601String(),
            'at' => now()->toIso8601String(),
        ];
    }
}
