<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsValues;
use App\Models\Kitchen;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compact kitchen for feeds, search results and map pins.
 *
 * @mixin Kitchen
 */
class KitchenCardResource extends JsonResource
{
    use FormatsValues;

    public function toArray(Request $request): array
    {
        $minRatings = (int) platform('reviews.min_count_to_show_score');

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'logo' => $this->url($this->logo),
            'cover' => $this->url($this->cover),
            'area' => $this->area,
            'lat' => $this->lat,
            'lng' => $this->lng,
            // New kitchens show "New" until they have enough ratings, so one bad night can't sink them
            'rating' => $this->rating_count >= $minRatings ? round($this->rating_avg, 1) : null,
            'rating_count' => $this->rating_count,
            'is_new' => $this->rating_count < $minRatings,
            'is_open' => $this->isOpenAt(),
            'is_featured' => $this->is_featured,
            'prep_minutes' => $this->avg_prep_minutes ?? $this->default_prep_minutes,
            'distance_km' => isset($this->distance_km) ? (float) $this->distance_km : null,
            'min_order' => $this->price($this->min_order),
            'offers_pickup' => $this->offers_pickup,
            'badges' => $this->whenLoaded('badges', fn () => $this->badges->map(fn ($b) => [
                'slug' => $b->slug, 'name' => $b->name, 'color' => $b->color,
            ])),
            'cuisines' => $this->whenLoaded('cuisines', fn () => $this->cuisines->pluck('name')),
        ];
    }
}
