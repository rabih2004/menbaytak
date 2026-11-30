<?php

namespace App\Services\Billing;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasSubscription;
use App\Models\Coupon;
use App\Models\Driver;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Push\PushService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kitchen and driver subscriptions. Paid on the web dashboard or offline (never in-app purchase).
 * A lapsed account is hidden / cannot go online, but its data is always kept.
 */
class SubscriptionService
{
    public function __construct(protected PushService $push) {}

    /** @param  Model&HasSubscription  $subscriber */
    public function start(Model $subscriber, Plan $plan, ?Coupon $coupon = null): Subscription
    {
        if ($plan->audience->value !== $subscriber->getMorphClass()) {
            throw ValidationException::withMessages(['plan_id' => __('api/billing.plan_wrong_audience')]);
        }

        $now = now();
        $trialEnds = $plan->trial_days > 0 ? $now->copy()->addDays($plan->trial_days) : null;

        $subscription = $subscriber->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => $trialEnds ? SubscriptionStatus::Trialing : SubscriptionStatus::PastDue,
            'price' => $this->priceAfterCoupon($plan, $coupon),
            'currency' => $plan->currency,
            'coupon_id' => $coupon?->id,
            'trial_ends_at' => $trialEnds,
            'current_period_start' => $now,
            'current_period_end' => $trialEnds ?? $now,
            // No trial: the first invoice is due now, with the plan's grace window to pay it
            'grace_ends_at' => $trialEnds ? null : $now->copy()->addDays($plan->grace_days),
        ]);

        if (! $trialEnds) {
            $this->issueInvoice($subscription);
        }

        return $subscription;
    }

    public function issueInvoice(Subscription $subscription): Invoice
    {
        $plan = $subscription->plan;
        [$start, $end] = $this->nextPeriod($subscription);

        return $subscription->invoices()->create([
            'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) (Invoice::count() + 1), 5, '0', STR_PAD_LEFT),
            'billable_type' => $subscription->subscriber_type,
            'billable_id' => $subscription->subscriber_id,
            'status' => 'open',
            'currency' => $subscription->currency,
            'exchange_rate' => ExchangeRate::current(),
            'subtotal' => $plan->price,
            'discount' => round((float) $plan->price - (float) $subscription->price, 2),
            'total' => $subscription->price,
            'lines' => [[
                'description' => $plan->getTranslations('name'),
                'period' => [$start->toDateString(), $end->toDateString()],
                'amount' => (float) $subscription->price,
            ]],
            'period_start' => $start,
            'period_end' => $end,
            'due_at' => $start,
        ]);
    }

    /** Admin logs a cash / OMT / bank / Whish payment and the receipt is issued. */
    public function recordPayment(Invoice $invoice, PaymentMethod $method, ?string $reference, ?User $recordedBy): Payment
    {
        if ($invoice->status === 'paid') {
            throw ValidationException::withMessages(['invoice' => __('api/billing.invoice_already_paid')]);
        }

        return DB::transaction(function () use ($invoice, $method, $reference, $recordedBy) {
            $payment = $invoice->payments()->create([
                'method' => $method,
                'provider' => $method->value,
                'provider_reference' => $reference,
                'status' => 'succeeded',
                'amount' => $invoice->total,
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->exchange_rate,
                'recorded_by_id' => $recordedBy?->id,
                'receipt_number' => 'RCPT-'.now()->format('ymdHis').random_int(10, 99),
                'paid_at' => now(),
            ]);

            $invoice->update(['status' => 'paid', 'paid_at' => now()]);

            if ($subscription = $invoice->subscription) {
                $this->activate($subscription, $invoice->period_start, $invoice->period_end);
            }

            return $payment;
        });
    }

    public function activate(Subscription $subscription, Carbon $start, Carbon $end): void
    {
        $plan = $subscription->scheduledPlan ?? $subscription->plan;

        $subscription->update([
            'plan_id' => $plan->id,
            'scheduled_plan_id' => null,
            'status' => SubscriptionStatus::Active,
            'current_period_start' => $start,
            'current_period_end' => $end,
            'grace_ends_at' => null,
        ]);
    }

    /** Upgrade now with proration credit; downgrade takes effect at renewal. */
    public function changePlan(Subscription $subscription, Plan $newPlan): Subscription
    {
        if ((float) $newPlan->price < (float) $subscription->plan->price) {
            $subscription->update(['scheduled_plan_id' => $newPlan->id]);

            return $subscription;
        }

        $end = $subscription->current_period_end;
        $start = $subscription->current_period_start;
        $remaining = ($end && $start && $end->isFuture())
            ? now()->diffInSeconds($end) / max(1, $start->diffInSeconds($end))
            : 0;

        $credit = round((float) $subscription->price * $remaining, 2);
        $charge = max(0, round((float) $newPlan->price * $remaining - $credit, 2));

        $subscription->update(['plan_id' => $newPlan->id, 'price' => $newPlan->price]);

        if ($charge > 0 && $subscription->status !== SubscriptionStatus::Trialing) {
            $subscription->invoices()->create([
                'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) (Invoice::count() + 1), 5, '0', STR_PAD_LEFT),
                'billable_type' => $subscription->subscriber_type,
                'billable_id' => $subscription->subscriber_id,
                'status' => 'open',
                'subtotal' => $charge,
                'total' => $charge,
                'lines' => [['description' => ['en' => 'Plan upgrade (prorated)', 'ar' => 'ترقية الباقة (نسبي)'], 'amount' => $charge]],
                'due_at' => now(),
            ]);
        }

        return $subscription;
    }

    /**
     * Daily lifecycle: renewal invoices, reminders, grace period, suspension.
     */
    public function process(): array
    {
        $stats = ['reminded' => 0, 'invoiced' => 0, 'grace' => 0, 'suspended' => 0];

        $stats['reminded'] = $this->sendReminders();

        Subscription::whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active])
            ->where('current_period_end', '<=', now())
            ->with('plan')
            ->each(function (Subscription $s) use (&$stats) {
                if ($s->cancel_at_period_end) {
                    $s->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

                    return;
                }

                if (! $s->invoices()->where('status', 'open')->exists()) {
                    $this->issueInvoice($s);
                    $stats['invoiced']++;
                }

                $s->update([
                    'status' => SubscriptionStatus::Grace,
                    'grace_ends_at' => now()->addDays($s->plan->grace_days),
                ]);
                $stats['grace']++;
            });

        Subscription::whereIn('status', [SubscriptionStatus::Grace, SubscriptionStatus::PastDue])
            ->where('grace_ends_at', '<=', now())
            ->each(function (Subscription $s) use (&$stats) {
                $s->update(['status' => SubscriptionStatus::Suspended]);
                $stats['suspended']++;
            });

        return $stats;
    }

    /**
     * Pushes a reminder at each threshold before renewal or trial end (e.g. 3 days and 1 day before),
     * once per threshold: last_reminder_at tells which ones were already sent this period.
     */
    protected function sendReminders(): int
    {
        $days = collect((array) platform('subscriptions.reminder_days_before'))->map(fn ($d) => (int) $d)->sort()->values();

        if ($days->isEmpty()) {
            return 0;
        }

        $sent = 0;

        Subscription::whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active])
            ->where('cancel_at_period_end', false)
            ->whereBetween('current_period_end', [now(), now()->addDays($days->last())])
            ->with(['plan', 'subscriber'])
            ->each(function (Subscription $s) use ($days, &$sent) {
                // The closest threshold already reached, e.g. 1 when 20 hours are left
                $threshold = $days->first(fn (int $d) => $s->current_period_end->lte(now()->addDays($d)));
                $dueSince = $s->current_period_end->copy()->subDays($threshold);

                if ($s->last_reminder_at && $s->last_reminder_at->gte($dueSince)) {
                    return;
                }

                [$user, $app] = $s->subscriber instanceof Driver
                    ? [$s->subscriber->user, 'driver']
                    : [$s->subscriber?->owner, 'kitchen'];

                if ($user) {
                    $locale = $user->locale ?? 'ar';
                    $key = $s->status === SubscriptionStatus::Trialing ? 'trial_ending' : 'renewal';
                    $replace = [
                        'plan' => $s->plan->getTranslation('name', $locale),
                        'date' => $s->current_period_end->toDateString(),
                        'amount' => money($s->price, $s->currency),
                    ];

                    $this->push->toUser($user, $app, [
                        'title' => __("api/billing.{$key}_title", [], $locale),
                        'body' => __("api/billing.{$key}_body", $replace, $locale),
                        'data' => ['type' => 'billing'],
                    ]);
                }

                $s->update(['last_reminder_at' => now()]);
                $sent++;
            });

        return $sent;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function nextPeriod(Subscription $subscription): array
    {
        $plan = $subscription->plan;
        $start = ($subscription->current_period_end && $subscription->current_period_end->isFuture())
            ? $subscription->current_period_end->copy()
            : now();

        $end = match ($plan->interval) {
            'week' => $start->copy()->addWeeks($plan->interval_count),
            'year' => $start->copy()->addYears($plan->interval_count),
            default => $start->copy()->addMonthsNoOverflow($plan->interval_count),
        };

        return [$start, $end];
    }

    protected function priceAfterCoupon(Plan $plan, ?Coupon $coupon): float
    {
        return $coupon ? round((float) $plan->price - $coupon->discountFor((float) $plan->price), 2) : (float) $plan->price;
    }
}
