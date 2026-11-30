<?php

namespace App\Events;

use App\Models\DeliveryOffer;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Job offer to one driver: pickup and drop-off distance, fee, and cash to collect. */
class DeliveryOffered implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public DeliveryOffer $offer) {}

    public function broadcastAs(): string
    {
        return 'delivery.offer';
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("driver.{$this->offer->driver_id}")];
    }

    public function broadcastWith(): array
    {
        $delivery = $this->offer->delivery->loadMissing('order.kitchen');
        $order = $delivery->order;

        return [
            'offer_id' => $this->offer->id,
            'expires_at' => $this->offer->expires_at->toIso8601String(),
            'is_broadcast' => $this->offer->is_broadcast,
            'kitchen' => [
                'name' => $order->kitchen->name,
                'area' => $order->kitchen->area,
                'lat' => $order->kitchen->lat,
                'lng' => $order->kitchen->lng,
            ],
            // Exact address is revealed only after pickup
            'dropoff_area' => $order->address_snapshot['area'] ?? null,
            'pickup_distance_km' => $this->offer->distance_to_kitchen_km,
            'dropoff_distance_km' => $delivery->distance_km,
            'fee' => (float) $delivery->fee,
            'tip' => (float) $order->tip,
            'cash_to_collect' => (float) $delivery->cash_to_collect,
            'ready_at' => $order->estimated_ready_at?->toIso8601String(),
        ];
    }
}
