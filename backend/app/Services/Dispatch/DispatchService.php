<?php

namespace App\Services\Dispatch;

use App\Enums\ActorType;
use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Events\DeliveryOffered;
use App\Events\OrderStatusChanged;
use App\Jobs\ExpireDeliveryOffer;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Timed dispatch: each job goes to the best nearby driver (distance, rating, acceptance, load).
 * An offer expires after a short timer and moves to the next driver; after a few tries it is
 * broadcast to all nearby drivers, and if still unclaimed it is flagged for an admin.
 */
class DispatchService
{
    public function start(Delivery $delivery): void
    {
        // Only a delivery that has not started dispatching yet; prevents two parallel offer chains
        if ($delivery->status !== DeliveryStatus::Pending) {
            return;
        }

        if (in_array($delivery->order->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            return;
        }

        $this->offerNext($delivery);
    }

    public function offerNext(Delivery $delivery): void
    {
        $delivery->refresh();

        if (! $delivery->isUnassigned()) {
            return;
        }

        if ($delivery->dispatch_round >= (int) platform('dispatch.max_sequential_offers')) {
            $this->broadcast($delivery);

            return;
        }

        $best = $this->candidates($delivery)->first();

        if (! $best) {
            $this->broadcast($delivery);

            return;
        }

        $delivery->update(['status' => DeliveryStatus::Offering, 'dispatch_round' => $delivery->dispatch_round + 1]);
        $this->makeOffer($delivery, $best['driver'], $best['score'], $best['km'], false, (int) platform('dispatch.offer_timeout_seconds'));
    }

    public function broadcast(Delivery $delivery): void
    {
        $candidates = $this->candidates($delivery, includeOffered: true);

        if ($candidates->isEmpty() || $delivery->status === DeliveryStatus::Broadcast) {
            $this->flagForAdmin($delivery);

            return;
        }

        $delivery->update(['status' => DeliveryStatus::Broadcast]);
        $timeout = (int) platform('dispatch.broadcast_timeout_seconds');

        foreach ($candidates as $c) {
            $this->makeOffer($delivery, $c['driver'], $c['score'], $c['km'], true, $timeout);
        }
    }

    public function flagForAdmin(Delivery $delivery): void
    {
        $delivery->update(['status' => DeliveryStatus::NeedsAdmin]);
        OrderStatusChanged::dispatch($delivery->order, $delivery->order->status->value, 'dispatch_needs_admin');
    }

    public function accept(DeliveryOffer $offer, Driver $driver): Delivery
    {
        if ($offer->driver_id !== $driver->id) {
            abort(403);
        }

        $delivery = DB::transaction(function () use ($offer, $driver) {
            $delivery = Delivery::whereKey($offer->delivery_id)->lockForUpdate()->firstOrFail();
            $offer->refresh();

            if (! $delivery->isUnassigned() || ! $offer->isOpen()) {
                throw ValidationException::withMessages(['offer' => __('api/dispatch.offer_gone')]);
            }

            if ($delivery->cash_to_collect > 0 && ! $driver->canTakeCashOrders()) {
                throw ValidationException::withMessages(['offer' => __('api/dispatch.cash_limit_reached')]);
            }

            $offer->update(['status' => OfferStatus::Accepted, 'responded_at' => now()]);
            $delivery->offers()->whereKeyNot($offer->id)->where('status', OfferStatus::Pending)
                ->update(['status' => OfferStatus::Withdrawn]);

            $delivery->update([
                'driver_id' => $driver->id,
                'status' => DeliveryStatus::Assigned,
                'assigned_at' => now(),
                'pay_kitchen_at_pickup' => $driver->can_pay_kitchen_at_pickup && $delivery->cash_to_collect > 0,
            ]);

            $driver->increment('active_jobs');

            return $delivery;
        });

        $this->refreshAcceptanceRate($driver);
        $this->logEvent($delivery, 'driver_assigned', $driver->user);

        return $delivery;
    }

    public function decline(DeliveryOffer $offer, Driver $driver): void
    {
        if ($offer->driver_id !== $driver->id || $offer->status !== OfferStatus::Pending) {
            return;
        }

        $offer->update(['status' => OfferStatus::Declined, 'responded_at' => now()]);
        $this->refreshAcceptanceRate($driver);

        if (! $offer->is_broadcast) {
            $this->offerNext($offer->delivery);
        }
    }

    public function expire(DeliveryOffer $offer): void
    {
        $offer->refresh();

        if ($offer->status !== OfferStatus::Pending) {
            return;
        }

        $offer->update(['status' => OfferStatus::Expired]);
        $this->refreshAcceptanceRate($offer->driver);

        $delivery = $offer->delivery->refresh();

        if (! $delivery->isUnassigned()) {
            return;
        }

        if (! $offer->is_broadcast) {
            $this->offerNext($delivery);
        } elseif (! $delivery->offers()->where('status', OfferStatus::Pending)->exists()) {
            $this->flagForAdmin($delivery);
        }
    }

    /** Admin assigns or reassigns by hand from the live map. */
    public function assignManually(Delivery $delivery, Driver $driver, User $admin): Delivery
    {
        DB::transaction(function () use ($delivery, $driver) {
            $delivery->offers()->where('status', OfferStatus::Pending)->update(['status' => OfferStatus::Withdrawn]);

            if ($delivery->driver_id && $delivery->driver_id !== $driver->id && ! $delivery->isUnassigned()) {
                $delivery->driver->decrement('active_jobs');
            }

            $delivery->update([
                'driver_id' => $driver->id,
                'status' => DeliveryStatus::Assigned,
                'assigned_at' => now(),
                'assigned_by_id' => auth()->id(),
            ]);

            $driver->increment('active_jobs');
        });

        $this->logEvent($delivery, 'driver_assigned_by_admin', $admin, ActorType::Admin);

        return $delivery;
    }

    /**
     * Ranked eligible drivers near the kitchen.
     *
     * @return Collection<int, array{driver: Driver, km: float, score: float}>
     */
    public function candidates(Delivery $delivery, bool $includeOffered = false): Collection
    {
        $kitchen = $delivery->order->kitchen;
        $radius = (float) platform('dispatch.search_radius_km');
        $maxJobs = (int) platform('dispatch.max_active_jobs');
        $weights = platform('dispatch.weights');

        $alreadyOffered = $includeOffered ? [] : $delivery->offers()->pluck('driver_id')->all();

        return Driver::online()
            ->with(['subscription', 'zone'])
            ->withDistanceFrom($kitchen->lat, $kitchen->lng)
            ->withinKm($kitchen->lat, $kitchen->lng, $radius)
            ->where('active_jobs', '<', $maxJobs)
            ->whereNotIn('drivers.id', $alreadyOffered)
            ->where('location_updated_at', '>=', now()->subMinutes(3))
            ->get()
            ->filter(fn (Driver $d) => $d->hasLiveSubscription() && ! $d->documentsExpired())
            ->filter(fn (Driver $d) => (float) $delivery->cash_to_collect <= 0 || $d->canTakeCashOrders())
            ->map(function (Driver $d) use ($radius, $maxJobs, $weights) {
                $km = (float) $d->distance_km;
                $score = $weights['distance'] * (1 - min($km / $radius, 1))
                    + $weights['rating'] * (($d->rating_count ? $d->rating_avg : 4.5) / 5)
                    + $weights['acceptance'] * ($d->acceptance_rate / 100)
                    + $weights['load'] * (1 - $d->active_jobs / max($maxJobs, 1));

                return ['driver' => $d, 'km' => $km, 'score' => round($score, 4)];
            })
            ->sortByDesc('score')
            ->values();
    }

    protected function makeOffer(Delivery $delivery, Driver $driver, float $score, float $km, bool $broadcast, int $timeout): DeliveryOffer
    {
        $offer = $delivery->offers()->create([
            'driver_id' => $driver->id,
            'status' => OfferStatus::Pending,
            'is_broadcast' => $broadcast,
            'score' => $score,
            'distance_to_kitchen_km' => $km,
            'expires_at' => now()->addSeconds($timeout),
        ]);

        DeliveryOffered::dispatch($offer);
        ExpireDeliveryOffer::dispatch($offer->id)->delay($offer->expires_at);

        return $offer;
    }

    protected function refreshAcceptanceRate(Driver $driver): void
    {
        $recent = $driver->offers()->whereIn('status', ['accepted', 'declined', 'expired'])->latest()->limit(50)->pluck('status');

        if ($recent->isEmpty()) {
            return;
        }

        $accepted = $recent->filter(fn ($s) => $s === OfferStatus::Accepted)->count();
        $driver->update(['acceptance_rate' => round($accepted / $recent->count() * 100, 2)]);
    }

    protected function logEvent(Delivery $delivery, string $event, ?User $actor, ActorType $by = ActorType::Driver): void
    {
        $order = $delivery->order;

        $order->statusHistory()->create([
            'from_status' => $order->status->value,
            'to_status' => $order->status->value,
            'event' => $event,
            'actor_type' => $by,
            'actor_id' => $actor?->id,
            'meta' => ['driver_id' => $delivery->driver_id],
        ]);

        OrderStatusChanged::dispatch($order->fresh('delivery'), $order->status->value, $event);
    }
}
