<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleMapsProvider implements MapsProvider
{
    protected ?string $key;

    protected int $cacheDays;

    public function __construct()
    {
        $this->key = config('services.google_maps.server_key');
        $this->cacheDays = config('services.google_maps.geocode_cache_days', 90);
    }

    public function geocode(string $address): ?array
    {
        if (! $this->key) {
            return null;
        }

        return Cache::remember('geo:'.md5($address), now()->addDays($this->cacheDays), function () use ($address) {
            $result = Http::timeout(5)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $address,
                'region' => 'lb',
                'key' => $this->key,
            ])->json('results.0');

            return $result ? [
                'lat' => $result['geometry']['location']['lat'],
                'lng' => $result['geometry']['location']['lng'],
                'formatted' => $result['formatted_address'],
            ] : null;
        });
    }

    public function reverseGeocode(float $lat, float $lng): ?array
    {
        if (! $this->key) {
            return null;
        }

        $cacheKey = sprintf('rgeo:%.4f,%.4f', $lat, $lng); // ~11 m grid

        return Cache::remember($cacheKey, now()->addDays($this->cacheDays), function () use ($lat, $lng) {
            $result = Http::timeout(5)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'latlng' => "{$lat},{$lng}",
                'language' => app()->getLocale(),
                'key' => $this->key,
            ])->json('results.0');

            if (! $result) {
                return null;
            }

            $area = collect($result['address_components'])
                ->first(fn ($c) => array_intersect(['sublocality', 'neighborhood', 'locality'], $c['types']));

            return ['formatted' => $result['formatted_address'], 'area' => $area['long_name'] ?? null];
        });
    }

    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $fallback = $this->estimate($fromLat, $fromLng, $toLat, $toLng);

        if (! $this->key) {
            return $fallback;
        }

        $cacheKey = sprintf('route:%.4f,%.4f:%.4f,%.4f', $fromLat, $fromLng, $toLat, $toLng);

        return Cache::remember($cacheKey, now()->addHours(6), function () use ($fromLat, $fromLng, $toLat, $toLng, $fallback) {
            try {
                $response = Http::timeout(5)
                    ->withHeaders([
                        'X-Goog-Api-Key' => $this->key,
                        'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration',
                    ])
                    ->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                        'origin' => ['location' => ['latLng' => ['latitude' => $fromLat, 'longitude' => $fromLng]]],
                        'destination' => ['location' => ['latLng' => ['latitude' => $toLat, 'longitude' => $toLng]]],
                        'travelMode' => 'TWO_WHEELER',
                    ]);

                $route = $response->json('routes.0');

                if (! $route) {
                    return $fallback;
                }

                return [
                    'km' => round($route['distanceMeters'] / 1000, 2),
                    'minutes' => (int) ceil(((int) rtrim($route['duration'], 's')) / 60),
                ];
            } catch (\Throwable $e) {
                Log::warning('Google Routes failed, using estimate', ['error' => $e->getMessage()]);

                return $fallback;
            }
        });
    }

    /** Straight-line distance × road factor; used on listing pages and when the API is down. */
    public function estimate(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $km = Geo::haversineKm($fromLat, $fromLng, $toLat, $toLng) * 1.35;
        $speed = (float) config('menbaytak.dispatch.average_speed_kmh', 22);

        return ['km' => round($km, 2), 'minutes' => (int) max(3, ceil($km / $speed * 60))];
    }
}
