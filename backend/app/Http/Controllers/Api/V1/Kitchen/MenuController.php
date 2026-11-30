<?php

namespace App\Http\Controllers\Api\V1\Kitchen;

use App\Http\Resources\DishResource;
use App\Models\Dish;
use App\Models\MenuSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Menu sections, dishes with options and add-ons, photos, capacity and sold-out. */
class MenuController extends KitchenController
{
    // ---- Sections -------------------------------------------------------

    public function sections(Request $request): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'menu');

        return response()->json(['data' => $kitchen->menuSections()->withCount('dishes')->get()->map(fn (MenuSection $s) => [
            'id' => $s->id,
            'name' => $s->getTranslations('name'),
            'sort' => $s->sort,
            'is_active' => $s->is_active,
            'dishes_count' => $s->dishes_count,
        ])]);
    }

    public function saveSection(Request $request, ?int $id = null): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'menu');

        $data = $request->validate([
            'name' => ['required', 'array'],
            'name.ar' => ['required', 'string', 'max:80'],
            'name.en' => ['nullable', 'string', 'max:80'],
            'sort' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $section = $id
            ? tap($kitchen->menuSections()->findOrFail($id))->update($data)
            : $kitchen->menuSections()->create($data + ['sort' => $kitchen->menuSections()->max('sort') + 1]);

        return response()->json(['data' => ['id' => $section->id]], $id ? 200 : 201);
    }

    public function deleteSection(Request $request, int $id): JsonResponse
    {
        $this->kitchen($request, 'menu')->menuSections()->findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    // ---- Dishes ---------------------------------------------------------

    public function dishes(Request $request): AnonymousResourceCollection
    {
        $kitchen = $this->kitchen($request, 'menu');
        $request->merge(['translations' => true]);

        return DishResource::collection(
            $kitchen->dishes()->with(['photos', 'coverPhoto', 'options.values', 'dietaryTags', 'allergens', 'category'])
                ->orderBy('menu_section_id')->orderBy('sort')->get()
        );
    }

    public function storeDish(Request $request): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'menu');

        $maxDishes = $kitchen->plan()?->feature('max_dishes');
        abort_if($maxDishes && $kitchen->dishes()->count() >= $maxDishes, 422, __('api/kitchen.plan_dish_limit', ['max' => $maxDishes]));

        $dish = DB::transaction(fn () => $this->saveDish($request, $kitchen->dishes()->make()));

        return (new DishResource($dish))->response()->setStatusCode(201);
    }

    public function updateDish(Request $request, int $id): DishResource
    {
        $kitchen = $this->kitchen($request, 'menu');
        $dish = $kitchen->dishes()->findOrFail($id);

        return new DishResource(DB::transaction(fn () => $this->saveDish($request, $dish, partial: true)));
    }

    public function deleteDish(Request $request, int $id): JsonResponse
    {
        $this->kitchen($request, 'menu')->dishes()->findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** Quick toggles from the kitchen app: sold out today, available, portions left. */
    public function quickUpdate(Request $request, int $id): JsonResponse
    {
        $dish = $this->kitchen($request, 'menu')->dishes()->findOrFail($id);

        $data = $request->validate([
            'is_sold_out' => ['sometimes', 'boolean'],
            'is_available' => ['sometimes', 'boolean'],
            'price' => ['sometimes', 'numeric', 'min:0.1', 'max:1000'],
            'portions_today' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        if (array_key_exists('portions_today', $data)) {
            $dish->availability()->updateOrCreate(['date' => today()->toDateString()], ['capacity' => $data['portions_today']]);
            unset($data['portions_today']);
        }

        $dish->update($data);

        return response()->json(['data' => [
            'id' => $dish->id,
            'is_sold_out' => $dish->is_sold_out,
            'is_available' => $dish->is_available,
            'portions_left' => $dish->portionsLeft(),
        ]]);
    }

    public function uploadPhoto(Request $request, int $id): JsonResponse
    {
        $dish = $this->kitchen($request, 'menu')->dishes()->findOrFail($id);
        $request->validate(['photo' => ['required', 'image', 'max:8192']]);

        $photo = $dish->photos()->create([
            'path' => $request->file('photo')->store("dishes/{$dish->kitchen_id}", 'public'),
            'sort' => $dish->photos()->max('sort') + 1,
        ]);

        return response()->json(['data' => ['id' => $photo->id, 'url' => Storage::disk('public')->url($photo->path)]], 201);
    }

    public function deletePhoto(Request $request, int $id, int $photoId): JsonResponse
    {
        $dish = $this->kitchen($request, 'menu')->dishes()->findOrFail($id);
        $photo = $dish->photos()->findOrFail($photoId);

        Storage::disk('public')->delete($photo->path);
        $photo->delete();

        return response()->json(null, 204);
    }

    protected function saveDish(Request $request, Dish $dish, bool $partial = false): Dish
    {
        $req = $partial ? 'sometimes' : 'required';
        $kitchenId = $dish->kitchen_id;

        $data = $request->validate([
            'name' => [$req, 'array'],
            'name.ar' => [$req, 'string', 'max:120'],
            'name.en' => ['nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'array'],
            'description.ar' => ['nullable', 'string', 'max:1000'],
            'description.en' => ['nullable', 'string', 'max:1000'],
            'price' => [$req, 'numeric', 'min:0.1', 'max:1000'],
            'compare_at_price' => ['nullable', 'numeric', 'gt:price'],
            'menu_section_id' => ['nullable', Rule::exists('menu_sections', 'id')->where('kitchen_id', $kitchenId)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'cuisine_id' => ['nullable', 'exists:cuisines,id'],
            'portion_size' => ['nullable', 'string', 'max:50'],
            'serves' => ['sometimes', 'integer', 'between:1,50'],
            'prep_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'is_main' => ['sometimes', 'boolean'],
            'is_available' => ['sometimes', 'boolean'],
            'daily_capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'min_notice_hours' => ['sometimes', 'integer', 'between:0,168'],
            'available_days' => ['nullable', 'array'],
            'available_days.*' => ['integer', 'between:0,6'],
            'sort' => ['sometimes', 'integer'],
            // Allergens are required so customers always know (food safety)
            'allergen_ids' => [$partial ? 'sometimes' : 'present', 'array'],
            'allergen_ids.*' => ['integer', 'exists:allergens,id'],
            'dietary_tag_ids' => ['sometimes', 'array'],
            'dietary_tag_ids.*' => ['integer', 'exists:dietary_tags,id'],
            'options' => ['sometimes', 'array', 'max:10'],
            'options.*.name' => ['required', 'array'],
            'options.*.name.ar' => ['required', 'string', 'max:60'],
            'options.*.name.en' => ['nullable', 'string', 'max:60'],
            'options.*.type' => ['required', Rule::in(['single', 'multiple'])],
            'options.*.is_required' => ['sometimes', 'boolean'],
            'options.*.min_select' => ['sometimes', 'integer', 'min:0'],
            'options.*.max_select' => ['sometimes', 'integer', 'min:1'],
            'options.*.values' => ['required', 'array', 'min:1', 'max:20'],
            'options.*.values.*.name' => ['required', 'array'],
            'options.*.values.*.name.ar' => ['required', 'string', 'max:60'],
            'options.*.values.*.name.en' => ['nullable', 'string', 'max:60'],
            'options.*.values.*.price' => ['sometimes', 'numeric', 'min:0', 'max:500'],
        ]);

        $dish->fill(collect($data)->except(['allergen_ids', 'dietary_tag_ids', 'options'])->all())->save();

        if (array_key_exists('allergen_ids', $data)) {
            $dish->allergens()->sync($data['allergen_ids']);
        }

        if (array_key_exists('dietary_tag_ids', $data)) {
            $dish->dietaryTags()->sync($data['dietary_tag_ids']);
        }

        if (array_key_exists('options', $data)) {
            // Options are replaced as a whole; past orders keep their own snapshot
            $dish->options()->delete();

            foreach ($data['options'] as $i => $opt) {
                $option = $dish->options()->create([
                    'name' => $opt['name'],
                    'type' => $opt['type'],
                    'is_required' => $opt['is_required'] ?? false,
                    'min_select' => $opt['min_select'] ?? ($opt['is_required'] ?? false ? 1 : 0),
                    'max_select' => $opt['type'] === 'single' ? 1 : ($opt['max_select'] ?? count($opt['values'])),
                    'sort' => $i,
                ]);

                foreach ($opt['values'] as $j => $value) {
                    $option->values()->create(['name' => $value['name'], 'price' => $value['price'] ?? 0, 'sort' => $j]);
                }
            }
        }

        return $dish->load(['photos', 'coverPhoto', 'options.values', 'allergens', 'dietaryTags', 'category']);
    }
}
