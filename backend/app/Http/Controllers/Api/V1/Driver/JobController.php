<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Events\DeliveryOffered;
use App\Http\Resources\OrderResource;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Services\Dispatch\DispatchService;
use App\Services\Orders\OrderService;
use App\Services\Trust\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Job offers, the active job and proof at both ends (order code, delivery PIN or photo). */
class JobController extends DriverController
{
    public function __construct(
        protected DispatchService $dispatch,
        protected OrderService $orders,
    ) {}

    public function offers(Request $request): JsonResponse
    {
        $driver = $this->approvedDriver($request);

        $offers = $driver->offers()
            ->where('status', OfferStatus::Pending)
            ->where('expires_at', '>', now())
            ->with('delivery.order.kitchen')
            ->get();

        return response()->json(['data' => $offers->map(fn (DeliveryOffer $o) => (new DeliveryOffered($o))->broadcastWith())]);
    }

    public function accept(Request $request, DeliveryOffer $offer): OrderResource
    {
        $driver = $this->approvedDriver($request);
        $delivery = $this->dispatch->accept($offer, $driver);

        return $this->orderView($delivery);
    }

    public function decline(Request $request, DeliveryOffer $offer): JsonResponse
    {
        $this->dispatch->decline($offer, $this->approvedDriver($request));

        return response()->json(['message' => 'ok']);
    }

    /**
     * Orders still being prepared (or ready) at kitchens near the driver that have no driver yet,
     * so drivers can position themselves before the offer arrives. Read-only: claiming still goes
     * through dispatch offers. The exact drop-off stays hidden, as in offers.
     */
    public function upcoming(Request $request): JsonResponse
    {
        $driver = $this->approvedDriver($request);

        if ($driver->lat === null || $driver->lng === null) {
            return response()->json(['data' => []]);
        }

        $radius = (float) platform('dispatch.upcoming_radius_km');

        $kitchens = Kitchen::withDistanceFrom($driver->lat, $driver->lng)
            ->withinKm($driver->lat, $driver->lng, $radius)
            ->get()
            ->keyBy('id');

        if ($kitchens->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $deliveries = Delivery::query()
            ->whereNull('driver_id')
            ->whereIn('status', [DeliveryStatus::Pending, DeliveryStatus::Offering, DeliveryStatus::Broadcast])
            ->whereHas('order', fn ($q) => $q
                ->where('delivery_by', 'platform')
                ->whereIn('status', [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready])
                ->whereIn('kitchen_id', $kitchens->keys()))
            ->with('order.items')
            ->get();

        $rows = $deliveries->map(function (Delivery $d) use ($kitchens) {
            $order = $d->order;
            $kitchen = $kitchens[$order->kitchen_id];

            return [
                'order_id' => $order->id,
                'number' => $order->number,
                'status' => $order->status->value,
                'status_label' => $order->status->getLabel(),
                'ready_at' => $order->estimated_ready_at?->toIso8601String(),
                'items_count' => (int) $order->items->sum('quantity'),
                'kitchen' => [
                    'name' => $kitchen->name,
                    'area' => $kitchen->area,
                    'lat' => $kitchen->lat,
                    'lng' => $kitchen->lng,
                ],
                'distance_km' => (float) $kitchen->distance_km,
                'dropoff_area' => $order->address_snapshot['area'] ?? null,
                'dropoff_distance_km' => $d->distance_km !== null ? (float) $d->distance_km : null,
                'fee' => (float) $d->fee,
                'tip' => (float) $order->tip,
                'cash_to_collect' => (float) $d->cash_to_collect,
            ];
        })
            ->sortBy(fn (array $r) => $r['ready_at'] ?? '9999')
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function active(Request $request): JsonResponse
    {
        $driver = $this->approvedDriver($request);

        $deliveries = $driver->deliveries()
            ->whereIn('status', [DeliveryStatus::Assigned, DeliveryStatus::AtKitchen, DeliveryStatus::PickedUp, DeliveryStatus::AtCustomer])
            ->with(['order.items.options', 'order.kitchen', 'order.customer:id,name'])
            ->get();

        return response()->json(['data' => $deliveries->map(fn (Delivery $d) => $this->orderView($d)->resolve($request))]);
    }

    public function arrivedAtKitchen(Request $request, Delivery $delivery): OrderResource
    {
        $this->own($request, $delivery);
        $delivery->update(['status' => DeliveryStatus::AtKitchen, 'arrived_kitchen_at' => now()]);
        $this->orders->logDriverEvent($delivery->order, 'driver_arrived_kitchen', $request->user());

        return $this->orderView($delivery);
    }

    public function pickUp(Request $request, Delivery $delivery): OrderResource
    {
        $this->own($request, $delivery);
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);

        $this->orders->pickUp($delivery->order, $data['code'], $request->user());

        return $this->orderView($delivery->refresh());
    }

    public function arrivedAtCustomer(Request $request, Delivery $delivery): OrderResource
    {
        $this->own($request, $delivery);
        $delivery->update(['status' => DeliveryStatus::AtCustomer, 'arrived_customer_at' => now()]);
        $this->orders->logDriverEvent($delivery->order, 'driver_arrived_customer', $request->user());

        return $this->orderView($delivery);
    }

    public function deliver(Request $request, Delivery $delivery): OrderResource
    {
        $this->own($request, $delivery);

        $data = $request->validate([
            'pin' => ['required_without:photo', 'nullable', 'string', 'size:4'],
            'photo' => ['required_without:pin', 'nullable', 'image', 'max:8192'],
        ]);

        $photo = $request->hasFile('photo')
            ? $request->file('photo')->store("deliveries/{$delivery->id}", 'local')
            : null;

        $this->orders->deliverByDriver($delivery->order, $request->user(), $data['pin'] ?? null, $photo);

        return $this->orderView($delivery->refresh());
    }

    /** No answer at the door: opens a support case (retry, return or refund). */
    public function fail(Request $request, Delivery $delivery): OrderResource
    {
        $this->own($request, $delivery);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->orders->failDelivery($delivery->order, $data['reason'], $request->user());

        return $this->orderView($delivery->refresh());
    }

    public function rate(Request $request, Delivery $delivery, ReviewService $reviews): JsonResponse
    {
        $driver = $this->own($request, $delivery);

        $data = $request->validate([
            'kitchen' => ['nullable', 'array'],
            'kitchen.rating' => ['required_with:kitchen', 'integer', 'between:1,5'],
            'kitchen.wait_time' => ['nullable', 'integer', 'between:1,5'],
            'kitchen.packaging' => ['nullable', 'integer', 'between:1,5'],
            'kitchen.comment' => ['nullable', 'string', 'max:500'],
            'customer' => ['nullable', 'array'],
            'customer.rating' => ['required_with:customer', 'integer', 'between:1,5'],
            'customer.comment' => ['nullable', 'string', 'max:500'],
        ]);

        $reviews->reviewByDriver($delivery->order, $driver, $data);

        return response()->json(['message' => 'ok'], 201);
    }

    protected function own(Request $request, Delivery $delivery): Driver
    {
        $driver = $this->approvedDriver($request);

        abort_unless($delivery->driver_id === $driver->id, 404);

        return $driver;
    }

    protected function orderView(Delivery $delivery): OrderResource
    {
        $order = $delivery->order->load(['items.options', 'kitchen', 'customer:id,name', 'delivery']);

        return (new OrderResource($order))->as('driver');
    }
}
