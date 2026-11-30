<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlanAudience;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Billing\SubscriptionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Plans, current subscription and invoices for kitchens and drivers.
 * Payment happens on the web dashboard or offline — never via in-app purchase.
 */
class BillingController extends Controller
{
    public function plans(Request $request, string $audience): JsonResponse
    {
        $plans = Plan::active()->where('is_public', true)->for(PlanAudience::from($audience))->orderBy('sort')->get();

        return response()->json(['data' => $plans->map(fn (Plan $p) => [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'description' => $p->description,
            'price' => (float) $p->price,
            'currency' => $p->currency,
            'interval' => $p->interval,
            'trial_days' => $p->trial_days,
            'features' => $p->features,
        ])]);
    }

    public function show(Request $request, string $audience): JsonResponse
    {
        $subscriber = $this->subscriber($request, $audience);
        $subscription = $subscriber->subscription()->with('plan')->first();

        return response()->json(['data' => [
            'subscription' => $subscription ? [
                'status' => $subscription->status->toArray(),
                'plan' => ['id' => $subscription->plan->id, 'slug' => $subscription->plan->slug, 'name' => $subscription->plan->name],
                'price' => (float) $subscription->price,
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                'scheduled_plan_id' => $subscription->scheduled_plan_id,
            ] : null,
            'invoices' => $subscriber->invoices()->latest()->limit(24)->get()->map(fn ($i) => [
                'id' => $i->id,
                'number' => $i->number,
                'status' => $i->status,
                'total' => (float) $i->total,
                'period_start' => $i->period_start?->toDateString(),
                'period_end' => $i->period_end?->toDateString(),
                'paid_at' => $i->paid_at?->toIso8601String(),
            ]),
            'pay_url' => config('menbaytak.urls.kitchen_dashboard').'/billing',
        ]]);
    }

    public function changePlan(Request $request, string $audience, SubscriptionService $subscriptions): JsonResponse
    {
        $subscriber = $this->subscriber($request, $audience, ownerOnly: true);
        $data = $request->validate(['plan_id' => ['required', 'integer']]);

        $plan = Plan::active()->for(PlanAudience::from($audience))->findOrFail($data['plan_id']);
        $subscription = $subscriber->subscription;

        $subscription
            ? $subscriptions->changePlan($subscription, $plan)
            : $subscriptions->start($subscriber, $plan);

        return response()->json(['message' => __('api/billing.plan_changed')]);
    }

    protected function subscriber(Request $request, string $audience, bool $ownerOnly = false): Model
    {
        $user = $request->user();

        $subscriber = match ($audience) {
            'kitchen' => $ownerOnly ? $user->ownedKitchen : $user->currentKitchen(),
            'driver' => $user->driver,
            default => null,
        };

        abort_unless($subscriber, 404);

        return $subscriber;
    }
}
