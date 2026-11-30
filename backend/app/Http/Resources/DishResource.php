<?php

namespace App\Http\Resources;

use App\Models\Dish;
use Illuminate\Http\Request;

/**
 * Full dish page: photos, description, options and add-ons, allergens, portions left today.
 *
 * @mixin Dish
 */
class DishResource extends DishCardResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'description' => $this->description,
            'photos' => $this->photos->map(fn ($p) => ['id' => $p->id, 'url' => $this->url($p->path)]),
            'available_days' => $this->available_days,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null),
            'allergens' => $this->whenLoaded('allergens', fn () => $this->allergens->map(fn ($a) => ['slug' => $a->slug, 'name' => $a->name])),
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'name_translations' => $this->when($this->wantsTranslations($request), fn () => $o->getTranslations('name')),
                'type' => $o->type,
                'is_required' => $o->is_required,
                'min_select' => $o->min_select,
                'max_select' => $o->max_select,
                'values' => $o->values->where('is_available', true)->values()->map(fn ($v) => [
                    'id' => $v->id,
                    'name' => $v->name,
                    'name_translations' => $this->when($this->wantsTranslations($request), fn () => $v->getTranslations('name')),
                    'price' => $this->price($v->price),
                ]),
            ])),
            // Edit screens in the kitchen dashboard need both languages and lookup ids
            'translations' => $this->when($this->wantsTranslations($request), fn () => [
                'name' => $this->translations('name'),
                'description' => $this->translations('description'),
            ]),
            'edit' => $this->when($this->wantsTranslations($request), fn () => [
                'menu_section_id' => $this->menu_section_id,
                'category_id' => $this->category_id,
                'cuisine_id' => $this->cuisine_id,
                'daily_capacity' => $this->daily_capacity,
                'is_available' => $this->is_available,
                'is_sold_out' => $this->is_sold_out,
                'status' => $this->status,
                'sort' => $this->sort,
                'allergen_ids' => $this->relationLoaded('allergens') ? $this->allergens->pluck('id') : [],
                'dietary_tag_ids' => $this->relationLoaded('dietaryTags') ? $this->dietaryTags->pluck('id') : [],
            ]),
        ]);
    }
}
