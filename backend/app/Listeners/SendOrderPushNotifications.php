<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\DeliveryOffered;
use App\Events\OrderStatusChanged;
use App\Services\Push\PushService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Push for each status change to the customer; a loud, repeating alert for new orders
 * to the kitchen team; job offers to drivers.
 */
class SendOrderPushNotifications implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(protected PushService $push) {}

    public function handleStatus(OrderStatusChanged $event): void
    {
        $order = $event->order->loadMissing(['customer', 'kitchen.owner', 'kitchen.staff']);
        $status = $order->status;

        if ($event->event === null || in_array($event->event, ['driver_assigned', 'driver_arrived_customer'], true)) {
            $locale = $order->customer->locale ?? 'ar';
            $body = $event->event
                ? __("api/orders.push_{$event->event}", locale: $locale)
                : $status->getLabel();

            $this->push->toUser($order->customer, 'customer', [
                'title' => $order->kitchen->getTranslation('name', $locale),
                'body' => $body,
                'data' => ['type' => 'order', 'order_id' => $order->id, 'status' => $status->value],
                'priority' => 'high',
            ]);
        }

        // New order (or a scheduled order entering the flow) — the kitchen must not miss it
        if ($status === OrderStatus::Placed && $event->event === null) {
            $team = collect([$order->kitchen->owner])->merge($order->kitchen->staff->where('pivot.is_active', true));

            foreach ($team as $member) {
                $this->push->toUser($member, 'kitchen', [
                    'title' => __('api/orders.push_new_order_title', ['number' => $order->number], $member->locale),
                    'body' => __('api/orders.push_new_order_body', ['total' => money($order->total)], $member->locale),
                    'data' => ['type' => 'new_order', 'order_id' => $order->id],
                    'sound' => 'new_order.wav',
                    'channel' => 'new_orders',
                    'priority' => 'high',
                ]);
            }
        }
    }

    public function handleOffer(DeliveryOffered $event): void
    {
        $offer = $event->offer->loadMissing('driver.user', 'delivery.order.kitchen');
        $locale = $offer->driver->user->locale ?? 'ar';

        $this->push->toUser($offer->driver->user, 'driver', [
            'title' => __('api/dispatch.push_offer_title', ['fee' => money($offer->delivery->fee)], $locale),
            'body' => $offer->delivery->order->kitchen->getTranslation('name', $locale).' · '.$offer->distance_to_kitchen_km.' km',
            'data' => ['type' => 'offer', 'offer_id' => $offer->id, 'expires_at' => $offer->expires_at->toIso8601String()],
            'sound' => 'job_offer.wav',
            'channel' => 'job_offers',
            'priority' => 'high',
        ]);
    }
}
