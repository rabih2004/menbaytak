<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Distance helpers over lat/lng columns using MySQL ST_Distance_Sphere (metres).
 */
trait HasLocation
{
    public function scopeWithDistanceFrom(Builder $query, float $lat, float $lng): Builder
    {
        $table = $this->getTable();

        if (is_null($query->getQuery()->columns)) {
            $query->select("{$table}.*");
        }

        return $query->selectRaw(
            "ROUND(ST_Distance_Sphere(POINT({$table}.lng, {$table}.lat), POINT(?, ?)) / 1000, 2) AS distance_km",
            [$lng, $lat]
        );
    }

    public function scopeWithinKm(Builder $query, float $lat, float $lng, float $km): Builder
    {
        $table = $this->getTable();

        return $query->whereNotNull("{$table}.lat")
            ->whereRaw("ST_Distance_Sphere(POINT({$table}.lng, {$table}.lat), POINT(?, ?)) <= ?", [$lng, $lat, $km * 1000]);
    }

    public function distanceTo(float $lat, float $lng): ?float
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }

        return round(DB::selectOne(
            'SELECT ST_Distance_Sphere(POINT(?, ?), POINT(?, ?)) / 1000 AS km',
            [$this->lng, $this->lat, $lng, $lat]
        )->km, 2);
    }
}
