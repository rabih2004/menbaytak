<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsValues;
use App\Models\Dish;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Dish */
class DishCardResource extends JsonResource
{
    use FormatsValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'kitchen_id' => $this->kitchen_id,
            'name' => $this->name,
            'photo' => $this->url($this->coverPhoto?->path ?? $this->photos->first()?->path),
            'price' => $this->price($this->price),
            'compare_at_price' => $this->price($this->compare_at_price),
            'serves' => $this->serves,
            'portion_size' => $this->portion_size,
            'prep_minutes' => $this->prep_minutes,
            'is_main' => $this->is_main,
            'is_sold_out' => $this->is_sold_out || $this->portionsLeft() === 0,
            'portions_left' => $this->portionsLeft(),
            'min_notice_hours' => $this->min_notice_hours,
            'rating' => $this->rating_count >= 3 ? round($this->rating_avg, 1) : null,
            'dietary_tags' => $this->whenLoaded('dietaryTags', fn () => $this->dietaryTags->map(fn ($t) => ['slug' => $t->slug, 'name' => $t->name])),
            'kitchen' => $this->whenLoaded('kitchen', fn () => [
                'id' => $this->kitchen->id,
                'slug' => $this->kitchen->slug,
                'name' => $this->kitchen->name,
            ]),
        ];
    }
}
