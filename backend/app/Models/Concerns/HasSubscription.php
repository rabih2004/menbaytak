<?php

namespace App\Models\Concerns;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** For kitchens and drivers: both pay a monthly subscription. */
trait HasSubscription
{
    public function subscriptions(): MorphMany
    {
        return $this->morphMany(Subscription::class, 'subscriber');
    }

    public function subscription(): MorphOne
    {
        return $this->morphOne(Subscription::class, 'subscriber')->latestOfMany();
    }

    /** Trial, active and grace all keep the account live; data is never deleted on lapse. */
    public function hasLiveSubscription(): bool
    {
        return in_array($this->subscription?->status, [
            SubscriptionStatus::Trialing,
            SubscriptionStatus::Active,
            SubscriptionStatus::Grace,
            SubscriptionStatus::PastDue,
        ], true);
    }
}
