<?php

namespace App\Services\Pricing;

use App\Models\Zone;
use Illuminate\Support\Carbon;

/**
 * Delivery fee = base + rate per road km, clamped to min/max,
 * plus zone, night and bad-weather surcharges. Every value is set per zone by admin.
 */
class DeliveryFeeCalculator
{
    /** @return array{fee: float, breakdown: array<string, float>} */
    public function calculate(Zone $zone, float $roadKm, ?Carbon $at = null): array
    {
        $at ??= now();

        $distanceFee = (float) $zone->base_fee + (float) $zone->per_km_fee * $roadKm;
        $distanceFee = max($distanceFee, (float) $zone->min_fee);

        if ($zone->max_fee !== null) {
            $distanceFee = min($distanceFee, (float) $zone->max_fee);
        }

        $breakdown = [
            'base' => (float) $zone->base_fee,
            'distance' => round($distanceFee - (float) $zone->base_fee, 2),
            'zone' => (float) $zone->zone_surcharge,
            'night' => $this->isNight($zone, $at) ? (float) $zone->night_surcharge : 0.0,
            'weather' => $zone->weather_surcharge_active ? (float) $zone->weather_surcharge : 0.0,
        ];

        return [
            'fee' => round(array_sum($breakdown), 2),
            'breakdown' => $breakdown,
        ];
    }

    protected function isNight(Zone $zone, Carbon $at): bool
    {
        if (! $zone->night_starts_at || ! $zone->night_ends_at || (float) $zone->night_surcharge <= 0) {
            return false;
        }

        $time = $at->format('H:i:s');

        // Window can wrap past midnight (e.g. 22:00 → 06:00)
        return $zone->night_starts_at <= $zone->night_ends_at
            ? $time >= $zone->night_starts_at && $time < $zone->night_ends_at
            : $time >= $zone->night_starts_at || $time < $zone->night_ends_at;
    }
}
