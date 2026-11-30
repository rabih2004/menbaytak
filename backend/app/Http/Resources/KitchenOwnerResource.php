<?php

namespace App\Http\Resources;

use App\Models\Kitchen;
use Illuminate\Http\Request;

/**
 * The kitchen as its own team sees it: public page plus status, settings,
 * verification documents and subscription.
 *
 * @mixin Kitchen
 */
class KitchenOwnerResource extends KitchenResource
{
    public function toArray(Request $request): array
    {
        $subscription = $this->subscription;

        return array_merge(parent::toArray($request), [
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'status_reason' => $this->status_reason,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
            'address' => $this->address,
            'zone_id' => $this->zone_id,
            'default_prep_minutes' => $this->default_prep_minutes,
            'own_delivery_fee' => $this->own_delivery_fee !== null ? (float) $this->own_delivery_fee : null,
            'min_order_amount' => (float) $this->min_order,
            'pause_reason' => $this->pause_reason,
            'paused_until' => $this->paused_until?->toIso8601String(),
            'vacation_from' => $this->vacation_from?->toDateString(),
            'vacation_to' => $this->vacation_to?->toDateString(),
            'food_safety_pledge_at' => $this->food_safety_pledge_at?->toIso8601String(),
            'hygiene_checklist' => $this->hygiene_checklist,
            'is_owner' => $request->user()?->id === $this->owner_id,
            'cuisine_ids' => $this->whenLoaded('cuisines', fn () => $this->cuisines->pluck('id')),
            'documents' => $this->documents()->latest()->get()->map(fn ($d) => [
                'id' => $d->id,
                'type' => $d->type,
                'status' => $d->status->value,
                'review_note' => $d->review_note,
                'uploaded_at' => $d->created_at->toIso8601String(),
            ]),
            'subscription' => $subscription ? [
                'status' => $subscription->status->value,
                'status_label' => $subscription->status->getLabel(),
                'plan' => $subscription->plan?->slug,
                'plan_name' => $subscription->plan?->name,
                'features' => $subscription->plan?->features,
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'current_period_end' => $subscription->current_period_end?->toIso8601String(),
            ] : null,
        ]);
    }
}
