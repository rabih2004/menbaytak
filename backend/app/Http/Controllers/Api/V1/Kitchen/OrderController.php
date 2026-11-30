<?php

namespace App\Http\Controllers\Api\V1\Kitchen;

use App\Enums\OrderStatus;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Order board (New, Preparing, Ready, Out), scheduled calendar and order actions. */
class OrderController extends KitchenController
{
    public function __construct(protected OrderService $orders) {}

    public function board(Request $request): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'orders');

        $orders = $kitchen->orders()
            ->whereIn('status', OrderStatus::active())
            ->with(['items.options', 'customer:id,name', 'delivery.driver.user', 'delivery.driver.vehicle'])
            ->oldest()
            ->get();

        $columns = [
            'new' => [OrderStatus::Placed],
            'preparing' => [OrderStatus::Accepted, OrderStatus::Preparing],
            'ready' => [OrderStatus::Ready],
            'out' => [OrderStatus::PickedUp, OrderStatus::OnTheWay],
        ];

        return response()->json(['data' => collect($columns)->map(
            fn ($statuses) => $orders->filter(fn (Order $o) => in_array($o->status, $statuses, true))
                ->values()
                ->map(fn (Order $o) => (new OrderResource($o))->as('kitchen')->resolve($request))
        ), 'is_paused' => $kitchen->isPausedAt()]);
    }

    public function index(Request $request)
    {
        $kitchen = $this->kitchen($request, 'orders');

        $orders = $kitchen->orders()
            ->with(['items', 'customer:id,name'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest()
            ->paginate(30);

        return OrderResource::collectionFor($orders, 'kitchen');
    }

    /** Calendar of scheduled orders. */
    public function scheduled(Request $request): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'orders');

        $orders = $kitchen->orders()
            ->where('status', OrderStatus::Scheduled)
            ->whereBetween('scheduled_for', [now(), now()->addDays(14)])
            ->with('items')
            ->orderBy('scheduled_for')
            ->get();

        return response()->json(['data' => $orders->groupBy(fn ($o) => $o->scheduled_for->toDateString())
            ->map(fn ($day) => $day->map(fn ($o) => (new OrderResource($o))->as('kitchen')->resolve($request)))]);
    }

    public function show(Request $request, Order $order): OrderResource
    {
        $this->own($request, $order);

        return (new OrderResource($order->load(['items.options', 'customer:id,name', 'statusHistory', 'delivery.driver.user', 'delivery.driver.vehicle'])))->as('kitchen');
    }

    public function accept(Request $request, Order $order): OrderResource
    {
        $this->own($request, $order);
        $data = $request->validate(['prep_minutes' => ['required', 'integer', 'between:5,600']]);

        return $this->respond($this->orders->accept($order, $data['prep_minutes'], $request->user()));
    }

    public function reject(Request $request, Order $order): OrderResource
    {
        $this->own($request, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->respond($this->orders->reject($order, $data['reason'], actor: $request->user()));
    }

    public function prepTime(Request $request, Order $order): OrderResource
    {
        $this->own($request, $order);
        $data = $request->validate(['prep_minutes' => ['required', 'integer', 'between:5,600']]);

        abort_unless(in_array($order->status, [OrderStatus::Accepted, OrderStatus::Preparing], true), 422);

        return $this->respond($this->orders->updatePrepTime($order, $data['prep_minutes'], $request->user()));
    }

    public function ready(Request $request, Order $order): OrderResource
    {
        $this->own($request, $order);

        return $this->respond($this->orders->markReady($order, $request->user()));
    }

    /** Self-pickup / own delivery hand-over confirmed with the customer's code. */
    public function complete(Request $request, Order $order): OrderResource
    {
        $this->own($request, $order);
        $data = $request->validate(['code' => ['required', 'string', 'max:6']]);

        return $this->respond($this->orders->completeByKitchen($order, $data['code'], $request->user()));
    }

    protected function own(Request $request, Order $order): void
    {
        abort_unless($order->kitchen_id === $this->kitchen($request, 'orders')->id, 404);
    }

    protected function respond(Order $order): OrderResource
    {
        return (new OrderResource($order->load(['items.options', 'customer:id,name', 'delivery.driver.user'])))->as('kitchen');
    }
}
