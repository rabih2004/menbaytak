<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\ActorType;
use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Kitchen;
use App\Models\Order;
use App\Services\Business\BuyerContext;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Pricing\OrderPricer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(protected OrderService $orders) {}

    /** Price the cart before checkout (fees, discounts, LBP total) without creating anything. */
    public function quote(Request $request, OrderPricer $pricer): JsonResponse
    {
        $data = $this->validateCart($request);
        $buyer = BuyerContext::resolve($request->user(), $data['branch_id'] ?? null);
        $address = ! $buyer && isset($data['address_id']) ? $request->user()->addresses()->findOrFail($data['address_id']) : null;

        $quote = $pricer->quote(
            kitchen: Kitchen::findOrFail($data['kitchen_id']),
            items: $data['items'],
            fulfilment: Fulfilment::from($data['fulfilment']),
            lat: $buyer?->branch->lat ?? $address?->lat,
            lng: $buyer?->branch->lng ?? $address?->lng,
            couponCode: $data['coupon'] ?? null,
            tip: (float) ($data['tip'] ?? 0),
            customer: $request->user(),
            scheduledFor: isset($data['scheduled_for']) ? Carbon::parse($data['scheduled_for']) : null,
            company: $buyer?->company,
        );

        $extra = $buyer ? ['credit_available' => $buyer->company->availableCredit()] : [];

        return response()->json(['data' => $quote->toArray() + $extra]);
    }

    public function store(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $this->validateCart($request) + $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'whish', 'card', 'wallet', 'credit'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'po_number' => ['nullable', 'string', 'max:50'],
            'leave_at_door' => ['sometimes', 'boolean'],
        ]);

        $request->validate(['return_url' => ['nullable', 'string', 'max:500']]);

        $order = $this->orders->place($request->user(), $data + ['source' => $request->header('X-App', 'app')]);
        $paymentUrl = null;

        if ($order->status === OrderStatus::PendingPayment) {
            try {
                $paymentUrl = $payments->start($order, $this->safeReturnUrl($request->input('return_url'), $order));
            } catch (\Throwable $e) {
                report($e);
                $this->orders->cancel($order, ActorType::System, __('api/orders.payment_unavailable'));

                return response()->json(['message' => __('api/orders.payment_unavailable')], 422);
            }
        }

        return (new OrderResource($order->load(['items.options', 'kitchen', 'statusHistory'])))
            ->additional(['payment_url' => $paymentUrl])
            ->response()
            ->setStatusCode(201);
    }

    /** "I've paid": re-checks the online payment with the provider. */
    public function checkPayment(Request $request, Order $order, PaymentService $payments): OrderResource
    {
        $this->authorizeOwner($request, $order);

        if ($pending = $order->payments()->where('status', 'pending')->latest('id')->first()) {
            $payments->confirm($pending);
        }

        return (new OrderResource($order->fresh()->load(['items.options', 'kitchen', 'statusHistory'])))->as('customer');
    }

    /** Only our own website or app deep links may receive the customer after paying. */
    protected function safeReturnUrl(?string $url, Order $order): string
    {
        $site = rtrim(config('menbaytak.urls.frontend'), '/');
        $allowed = [$site.'/', 'menbaytak://'];

        if ($url && collect($allowed)->contains(fn ($prefix) => str_starts_with($url, $prefix))) {
            // Clients don't know the order id yet, so they send __ID__ as a placeholder
            return str_replace('__ID__', (string) $order->id, $url);
        }

        return "{$site}/ar/orders/{$order->id}";
    }

    public function index(Request $request)
    {
        $orders = $request->user()->orders()
            ->with(['kitchen', 'items'])
            ->when($request->query('state') === 'active', fn ($q) => $q->active())
            ->when($request->query('state') === 'past', fn ($q) => $q->whereNotIn('status', OrderStatus::active()))
            ->latest()
            ->paginate(20);

        return OrderResource::collection($orders);
    }

    /** Full order with live tracking data (driver, ETA, timeline). */
    public function show(Request $request, Order $order): OrderResource
    {
        $this->authorizeOwner($request, $order, act: false);

        return (new OrderResource($order->load(['items.options', 'kitchen', 'statusHistory', 'delivery.driver.user', 'delivery.driver.vehicle', 'company', 'branch', 'invoice'])))->as('customer');
    }

    public function cancel(Request $request, Order $order): OrderResource
    {
        $this->authorizeOwner($request, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $order = $this->orders->cancel($order, ActorType::Customer, $data['reason'], $request->user());

        return new OrderResource($order->load(['items', 'kitchen']));
    }

    /** One-tap reorder: returns the items to drop into a new cart (prices are re-quoted). */
    public function reorder(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOwner($request, $order);

        return response()->json(['data' => [
            'kitchen_id' => $order->kitchen_id,
            'items' => $order->items()->with('options')->get()->filter(fn ($i) => $i->dish_id)->map(fn ($i) => [
                'dish_id' => $i->dish_id,
                'quantity' => $i->quantity,
                'option_value_ids' => $i->options->pluck('option_value_id')->filter()->values(),
                'notes' => $i->notes,
            ])->values(),
        ]]);
    }

    protected function validateCart(Request $request): array
    {
        return $request->validate([
            'kitchen_id' => ['required', 'integer', 'exists:kitchens,id'],
            'fulfilment' => ['required', Rule::enum(Fulfilment::class)],
            // Consumers deliver to a saved address; business buyers to one of their branches
            'branch_id' => ['nullable', 'integer'],
            'address_id' => [Rule::requiredIf(fn () => $request->input('fulfilment') === 'delivery' && ! $request->filled('branch_id')), 'nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.dish_id' => ['required', 'integer'],
            // Wholesale quantities for business buyers
            'items.*.quantity' => ['required', 'integer', 'min:1', $request->filled('branch_id') ? 'max:10000' : 'max:50'],
            'items.*.option_value_ids' => ['sometimes', 'array'],
            'items.*.option_value_ids.*' => ['integer'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'tip' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'scheduled_for' => ['nullable', 'date'],
        ]);
    }

    /**
     * The person who placed the order, or a colleague in the same business account
     * (limited to their branch; viewers may look but not act).
     */
    protected function authorizeOwner(Request $request, Order $order, bool $act = true): void
    {
        if ($order->customer_id === $request->user()->id) {
            return;
        }

        $member = $order->company_id ? $request->user()->membershipOf($order->company_id) : null;

        abort_unless(
            $member && ($member->branch_id === null || $member->branch_id === $order->branch_id) && (! $act || $member->role->canOrder()),
            404,
        );
    }
}
