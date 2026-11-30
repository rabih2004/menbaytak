<?php

namespace App\Services\Maps;

/**
 * Map layer kept behind an interface so Google can be swapped for Mapbox or HERE.
 */
interface MapsProvider
{
    /** @return array{lat: float, lng: float, formatted: string}|null */
    public function geocode(string $address): ?array;

    /** @return array{formatted: string, area: ?string}|null */
    public function reverseGeocode(float $lat, float $lng): ?array;

    /**
     * Road distance and driving time. Used only at checkout and dispatch (cost control).
     *
     * @return array{km: float, minutes: int}
     */
    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng): array;
}
