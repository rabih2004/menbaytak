<?php

namespace App\Http\Resources;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Http\Resources\Concerns\FormatsValues;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One order, shaped for whoever is looking: the customer sees the PIN and pickup code,
 * the kitchen sees the pickup code, the driver sees the exact address only after pickup.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    use FormatsValues;

    /** customer | kitchen | driver */
    protected string $viewer = 'customer';

    public function as(string $viewer): static
    {
        $this->viewer = $viewer;

        return $this;
    }

    public static function collectionFor(mixed $resource, string $viewer): AnonymousResourceCollection
    {
        return tap(static::collection($resource), fn ($c) => $c->collection->each->as($viewer));
    }

    public function toArray(Request $request): array
    {
        $delivery = $this->relationLoaded('delivery') ? $this->delivery : null;
        $driver = $delivery?->relationLoaded('driver') ? $delivery->driver : null;
        $afterPickup = in_array($this->status, [OrderStatus::PickedUp, OrderStatus::OnTheWay, OrderStatus::Delivered, OrderStatus::Failed], true);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'fulfilment' => $this->fulfilment->value,
            'delivery_by' => $this->delivery_by,
            'scheduled_for' => $this->scheduled_for?->toIso8601String(),
            'leave_at_door' => $this->leave_at_door,
            'notes' => $this->notes,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,

            'subtotal' => $this->price($this->subtotal),
            'discount' => $this->price($this->discount),
            'delivery_fee' => $this->price($this->delivery_fee),
            'tip' => $this->price($this->tip),
            'tax_rate' => (float) $this->tax_rate,
            'tax' => $this->price($this->tax),
            'total' => $this->price($this->total),
            'total_lbp' => $this->totalInLbp(),
            'exchange_rate' => $this->exchange_rate,

            // Codes: customer gives the PIN to the driver; the pickup code is shown in the kitchen app
            'delivery_pin' => $this->when($this->viewer === 'customer', $this->delivery_pin),
            'pickup_code' => $this->when(
                $this->viewer === 'kitchen' || ($this->viewer === 'customer' && $this->fulfilment->value === 'pickup'),
                $this->pickup_code,
            ),
            'cash_to_collect' => $this->when($this->viewer === 'driver', fn () => $this->cashToCollect()),

            'address' => $this->when(
                $this->viewer !== 'driver' || $afterPickup,
                $this->address_snapshot,
                fn () => ['area' => $this->address_snapshot['area'] ?? null],
            ),

            'kitchen' => $this->whenLoaded('kitchen', fn () => [
                'id' => $this->kitchen->id,
                'slug' => $this->kitchen->slug,
                'name' => $this->kitchen->name,
                'logo' => $this->url($this->kitchen->logo),
                'area' => $this->kitchen->area,
                'lat' => $this->kitchen->lat,
                'lng' => $this->kitchen->lng,
            ]),
            // Business orders: which account and branch, the buyer's PO and the invoice
            'business' => $this->when($this->company_id !== null, fn () => [
                'company_id' => $this->company_id,
                'company' => $this->company?->name,
                'branch_id' => $this->branch_id,
                'branch' => $this->branch?->name,
                'po_number' => $this->po_number,
                'invoice' => $this->viewer === 'customer' && $this->invoice ? [
                    'id' => $this->invoice->id,
                    'number' => $this->invoice->number,
                    'status' => $this->invoice->status,
                    'balance_due' => $this->invoice->balanceDue(),
                    'due_at' => $this->invoice->due_at?->toDateString(),
                ] : null,
            ]),
            'customer' => $this->when($this->viewer !== 'customer' && $this->relationLoaded('customer'), fn () => [
                'name' => strtok($this->customer->name ?: '—', ' '),
            ]),

            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'dish_id' => $item->dish_id,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => $this->price($item->unit_price),
                'line_total' => $this->price($item->line_total),
                'notes' => $item->notes,
                'options' => $item->relationLoaded('options') ? $item->options->map(fn ($o) => [
                    'option' => $o->option_name,
                    'value' => $o->value_name,
                    'price' => $this->price($o->price),
                ]) : [],
            ])),

            // Who is delivering: first name, photo, vehicle, plate, verified badge
            'driver' => $this->when($driver !== null && $delivery?->status !== DeliveryStatus::Pending, fn () => [
                'id' => $driver->id,
                'first_name' => $driver->publicName(),
                'photo' => $this->url($driver->user->avatar),
                'vehicle' => $driver->vehicle ? [
                    'type' => $driver->vehicle->type->value,
                    'color' => $driver->vehicle->color,
                    'plate' => $driver->vehicle->plate_number,
                ] : null,
                'rating' => $driver->rating_count >= 5 ? round($driver->rating_avg, 1) : null,
                'is_verified' => true,
                'background_checked' => $driver->background_checked,
                'lat' => $this->status === OrderStatus::OnTheWay || $this->viewer !== 'customer' ? $driver->lat : null,
                'lng' => $this->status === OrderStatus::OnTheWay || $this->viewer !== 'customer' ? $driver->lng : null,
            ]),
            'delivery' => $this->when($delivery !== null, fn () => [
                'id' => $delivery->id,
                'status' => $delivery->status->value,
                'fee' => $this->price($delivery->fee),
                'distance_km' => $delivery->distance_km,
                'assigned_at' => $delivery->assigned_at?->toIso8601String(),
                'picked_up_at' => $delivery->picked_up_at?->toIso8601String(),
            ]),

            'timeline' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($h) => [
                'status' => $h->to_status,
                'event' => $h->event,
                'at' => $h->created_at?->toIso8601String(),
            ])),

            'can_cancel' => $this->viewer === 'customer' && $this->status->customerCanCancel(),
            'can_review' => $this->viewer === 'customer' && $this->isReviewable(),
            'prep_minutes' => $this->prep_minutes,
            'accept_deadline_at' => $this->accept_deadline_at?->toIso8601String(),
            'estimated_ready_at' => $this->estimated_ready_at?->toIso8601String(),
            'estimated_delivery_at' => $this->estimated_delivery_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
        ];
    }
}
