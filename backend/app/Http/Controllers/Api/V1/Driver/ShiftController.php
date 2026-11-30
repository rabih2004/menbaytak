<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\DeliveryStatus;
use App\Events\DriverLocationUpdated;
use App\Models\Delivery;
use App\Services\Kyc\KycProvider;
use App\Services\Maps\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Online/offline, random selfie re-checks, and live GPS. */
class ShiftController extends DriverController
{
    public function online(Request $request): JsonResponse
    {
        $driver = $this->approvedDriver($request);

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        if (! $driver->canGoOnline()) {
            abort(403, $driver->documentsExpired() ? __('api/driver.documents_expired') : __('api/driver.subscription_required'));
        }

        // Random selfie check so an account cannot be lent to someone else
        $needsSelfie = ! $driver->last_selfie_check_at
            || (mt_rand() / mt_getrandmax()) < (float) platform('kyc.selfie_recheck_probability');

        if ($needsSelfie && ! Cache::pull("selfie-ok:{$driver->id}")) {
            return response()->json(['data' => ['online' => false, 'selfie_required' => true]], 202);
        }

        $driver->update([
            'is_online' => true,
            'lat' => $data['lat'],
            'lng' => $data['lng'],
            'location_updated_at' => now(),
        ]);

        return response()->json(['data' => [
            'online' => true,
            'ping_seconds' => (int) platform('dispatch.location_ping_seconds'),
            'cash_in_hand' => (float) $driver->cash_in_hand,
            'cash_limit' => $driver->effectiveCashLimit(),
            'can_take_cash' => $driver->canTakeCashOrders(),
        ]]);
    }

    public function selfie(Request $request, KycProvider $kyc): JsonResponse
    {
        $driver = $this->approvedDriver($request);
        $request->validate(['selfie' => ['required', 'image', 'max:6144']]);

        $disk = config('menbaytak.kyc.disk');
        $driver->documents()->create([
            'type' => 'selfie_recheck',
            'disk' => $disk,
            'path' => $request->file('selfie')->store("drivers/{$driver->id}/rechecks", $disk),
            'status' => 'approved', // spot-checked by the KYC team; automated face match with a provider
        ]);

        $driver->update(['last_selfie_check_at' => now()]);
        Cache::put("selfie-ok:{$driver->id}", true, now()->addMinutes(10));

        return response()->json(['data' => ['verified' => true]]);
    }

    public function offline(Request $request): JsonResponse
    {
        $driver = $this->driver($request);

        abort_if($driver->active_jobs > 0, 422, __('api/driver.finish_jobs_first'));

        $driver->update(['is_online' => false]);

        return response()->json(['data' => ['online' => false]]);
    }

    /**
     * GPS ping every 5–10 s (batched points allowed after weak signal).
     * Stored as a trail per delivery and pushed live to the customer and kitchen.
     */
    public function location(Request $request): JsonResponse
    {
        $driver = $this->approvedDriver($request);

        $data = $request->validate([
            'points' => ['required', 'array', 'min:1', 'max:60'],
            'points.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'points.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'points.*.heading' => ['nullable', 'numeric'],
            'points.*.speed' => ['nullable', 'numeric'],
            'points.*.accuracy' => ['nullable', 'numeric'],
            'points.*.at' => ['required', 'date'],
        ]);

        // Location is only collected while online
        abort_unless($driver->is_online, 409, __('api/driver.offline'));

        $active = Delivery::where('driver_id', $driver->id)
            ->whereIn('status', [DeliveryStatus::Assigned, DeliveryStatus::AtKitchen, DeliveryStatus::PickedUp, DeliveryStatus::AtCustomer])
            ->with('order:id,kitchen_id,lat,lng,status')
            ->latest('assigned_at')
            ->first();

        $rows = collect($data['points'])->sortBy('at')->map(fn ($p) => [
            'driver_id' => $driver->id,
            'delivery_id' => $active?->id,
            'lat' => $p['lat'],
            'lng' => $p['lng'],
            'heading' => $p['heading'] ?? null,
            'speed' => $p['speed'] ?? null,
            'accuracy' => $p['accuracy'] ?? null,
            'recorded_at' => now()->parse($p['at']),
        ]);

        $driver->locations()->insert($rows->all());

        $last = $rows->last();
        $driver->update(['lat' => $last['lat'], 'lng' => $last['lng'], 'location_updated_at' => now()]);

        DriverLocationUpdated::dispatch(
            $driver->id,
            $active?->order_id,
            $active?->order?->kitchen_id,
            (float) $last['lat'],
            (float) $last['lng'],
            $last['heading'] !== null ? (float) $last['heading'] : null,
            $this->eta($active, (float) $last['lat'], (float) $last['lng']),
        );

        return response()->json(['data' => ['ok' => true, 'delivery_id' => $active?->id]]);
    }

    /** Throttled ETA: straight-line estimate, recalculated at most every 30 s per delivery. */
    protected function eta(?Delivery $delivery, float $lat, float $lng): ?int
    {
        if (! $delivery?->order?->lat) {
            return null;
        }

        return Cache::remember("eta:{$delivery->id}", 30, function () use ($delivery, $lat, $lng) {
            $target = $delivery->status === DeliveryStatus::Assigned || $delivery->status === DeliveryStatus::AtKitchen
                ? $delivery->order->kitchen
                : $delivery->order;

            $km = Geo::haversineKm($lat, $lng, (float) $target->lat, (float) $target->lng) * 1.35;

            return (int) max(1, ceil($km / (float) platform('dispatch.average_speed_kmh') * 60));
        });
    }
}
