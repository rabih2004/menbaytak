<?php

namespace App\Http\Resources;

use App\Models\Kitchen;
use Illuminate\Http\Request;

/**
 * Full kitchen page: story, gallery, hours, menu sections, trust badges.
 *
 * @mixin Kitchen
 */
class KitchenResource extends KitchenCardResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'story' => $this->story,
            'phone' => null, // never exposed; calls go through masking
            'social_links' => $this->social_links,
            'delivery_radius_km' => $this->delivery_radius_km,
            'offers_platform_delivery' => $this->offers_platform_delivery,
            'offers_own_delivery' => $this->offers_own_delivery,
            'order_cutoff_time' => $this->order_cutoff_time,
            'is_paused' => $this->isPausedAt(),
            'on_vacation' => $this->isOnVacation(),
            'hours' => $this->whenLoaded('hours', fn () => $this->hours->map(fn ($h) => [
                'day' => $h->day_of_week,
                'opens_at' => $h->opens_at ? substr($h->opens_at, 0, 5) : null,
                'closes_at' => $h->closes_at ? substr($h->closes_at, 0, 5) : null,
                'is_closed' => $h->is_closed,
            ])),
            'albums' => $this->whenLoaded('albums', fn () => $this->albums->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'media' => $a->media->map(fn ($m) => [
                    'type' => $m->type,
                    'url' => $this->url($m->path),
                    'thumbnail' => $this->url($m->thumbnail ?? $m->path),
                    'caption' => $m->caption,
                ]),
            ])),
            'menu' => $this->whenLoaded('menuSections', fn () => $this->menuSections->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'dishes' => DishCardResource::collection($s->dishes),
            ])),
            'translations' => $this->when($this->wantsTranslations($request), fn () => [
                'name' => $this->translations('name'),
                'story' => $this->translations('story'),
            ]),
        ]);
    }
}
