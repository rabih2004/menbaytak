<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\DishCardResource;
use App\Http\Resources\DishResource;
use App\Http\Resources\KitchenCardResource;
use App\Http\Resources\KitchenResource;
use App\Models\Allergen;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\DietaryTag;
use App\Models\Dish;
use App\Models\ExchangeRate;
use App\Models\Faq;
use App\Models\FeatureFlag;
use App\Models\Kitchen;
use App\Models\Page;
use App\Models\ReviewTag;
use App\Models\SearchLog;
use App\Models\Translation;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

/** Public browsing. Everything is filtered to kitchens that deliver to the pinned point. */
class CatalogueController extends Controller
{
    /** Bootstrap data for the apps: lookups, rates, app texts. */
    public function meta(): JsonResponse
    {
        $locale = app()->getLocale();

        $data = Cache::remember("meta:{$locale}", 300, fn () => [
            'locales' => config('menbaytak.locales'),
            'currency' => config('menbaytak.currency'),
            'exchange_rate' => ExchangeRate::current(),
            // Online methods appear only once their integration is switched on in the admin
            'payment_methods' => collect([PaymentMethod::Cash, PaymentMethod::Wallet])
                ->when(FeatureFlag::enabled('whish_payments'), fn ($c) => $c->push(PaymentMethod::Whish))
                ->when(FeatureFlag::enabled('card_payments'), fn ($c) => $c->push(PaymentMethod::Card))
                ->map->toArray()->values(),
            'categories' => Category::visible()->get()->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->name, 'icon' => $c->icon, 'is_seasonal' => $c->is_seasonal]),
            'cuisines' => Cuisine::where('is_active', true)->orderBy('sort')->get()->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->name]),
            'dietary_tags' => DietaryTag::where('is_active', true)->get()->map(fn ($t) => ['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name]),
            'allergens' => Allergen::all()->map(fn ($a) => ['id' => $a->id, 'slug' => $a->slug, 'name' => $a->name]),
            'review_tags' => ReviewTag::where('is_active', true)->get()->groupBy('target')->map(fn ($g) => $g->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'sentiment' => $t->sentiment])),
            'texts' => Translation::where('group', 'app')->get()->mapWithKeys(fn ($t) => [$t->key => $t->text]),
            'location_ping_seconds' => (int) platform('dispatch.location_ping_seconds'),
            'review_window_days' => (int) platform('reviews.window_days'),
            'pages' => Page::where('is_published', true)->pluck('slug'),
        ]);

        return response()->json(['data' => $data]);
    }

    /** Home feed for the pinned address. */
    public function home(Request $request): JsonResponse
    {
        ['lat' => $lat, 'lng' => $lng] = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $zone = Zone::forPoint($lat, $lng);
        $base = fn () => $this->kitchensFor((float) $lat, (float) $lng);

        $featured = $base()->where('is_featured', true)->limit(10)->get();
        $nearby = $base()->orderBy('distance_km')->limit(20)->get();
        $topRated = $base()->where('rating_count', '>=', (int) platform('reviews.min_count_to_show_score'))->orderByDesc('rating_avg')->limit(10)->get();

        $dishOfTheDay = Dish::orderable()
            ->whereIn('kitchen_id', $nearby->pluck('id'))
            ->where('is_main', true)
            ->with(['coverPhoto', 'photos', 'kitchen'])
            ->inRandomOrder(now()->format('Ymd')) // stable for the day
            ->first();

        if ($nearby->isEmpty()) {
            SearchLog::create(['user_id' => $request->user('sanctum')?->id, 'lat' => $lat, 'lng' => $lng, 'zone_id' => $zone?->id, 'results_count' => 0]);
        }

        return response()->json(['data' => [
            'is_serviceable' => (bool) $zone,
            'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
            'banners' => Banner::live($zone?->id)->get()->map(fn ($b) => [
                'id' => $b->id, 'title' => $b->title, 'subtitle' => $b->subtitle,
                'image' => asset('storage/'.$b->image), 'link_type' => $b->link_type, 'link_value' => $b->link_value,
            ]),
            'categories' => Category::visible()->get()->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->name, 'icon' => $c->icon]),
            'dish_of_the_day' => $dishOfTheDay ? new DishCardResource($dishOfTheDay) : null,
            'featured' => KitchenCardResource::collection($featured),
            'top_rated' => KitchenCardResource::collection($topRated),
            'nearby' => KitchenCardResource::collection($nearby),
        ]]);
    }

    /** Kitchen list / map view with filters. */
    public function kitchens(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric'],
            'lng' => ['required', 'numeric'],
            'category' => ['nullable', 'string'],
            'cuisine' => ['nullable', 'string'],
            'dietary' => ['nullable', 'array'],
            'open_now' => ['nullable', 'boolean'],
            'min_rating' => ['nullable', 'numeric', 'between:0,5'],
            'max_price' => ['nullable', 'numeric'],
            'sort' => ['nullable', 'in:distance,rating,prep_time'],
        ]);

        $query = $this->kitchensFor((float) $data['lat'], (float) $data['lng'])
            ->when($data['cuisine'] ?? null, fn (Builder $q, $slug) => $q->whereHas('cuisines', fn ($c) => $c->where('slug', $slug)))
            ->when($data['category'] ?? null, fn (Builder $q, $slug) => $q->whereHas('dishes', fn ($d) => $d->orderable()->whereHas('category', fn ($c) => $c->where('slug', $slug))))
            ->when($data['dietary'] ?? null, fn (Builder $q, $tags) => $q->whereHas('dishes', fn ($d) => $d->orderable()->whereHas('dietaryTags', fn ($t) => $t->whereIn('slug', $tags))))
            ->when($data['max_price'] ?? null, fn (Builder $q, $max) => $q->whereHas('dishes', fn ($d) => $d->orderable()->where('price', '<=', $max)))
            ->when($data['min_rating'] ?? null, fn (Builder $q, $r) => $q->where('rating_avg', '>=', $r));

        $query = match ($data['sort'] ?? 'distance') {
            'rating' => $query->orderByDesc('rating_avg'),
            'prep_time' => $query->orderBy('default_prep_minutes'),
            default => $query->orderBy('distance_km'),
        };

        $kitchens = $query->paginate(min(100, max(1, (int) $request->query('per_page', 20))));

        if ($request->boolean('open_now')) {
            $kitchens->setCollection($kitchens->getCollection()->filter->isOpenAt()->values());
        }

        return KitchenCardResource::collection($kitchens);
    }

    /** Search across dishes and kitchens near the pinned point. */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'lat' => ['required', 'numeric'],
            'lng' => ['required', 'numeric'],
        ]);

        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $data['q']).'%';
        $kitchenIds = $this->kitchensFor((float) $data['lat'], (float) $data['lng'])->pluck('kitchens.id');

        $kitchens = $this->kitchensFor((float) $data['lat'], (float) $data['lng'])
            ->where(fn (Builder $q) => $this->whereTextLike($q, ['name'], $term))
            ->limit(10)->get();

        $dishes = Dish::orderable()
            ->whereIn('kitchen_id', $kitchenIds)
            ->where(fn (Builder $q) => $this->whereTextLike($q, ['name', 'description'], $term))
            ->with(['coverPhoto', 'photos', 'kitchen'])
            ->limit(30)->get();

        SearchLog::create([
            'user_id' => $request->user('sanctum')?->id,
            'term' => $data['q'],
            'lat' => $data['lat'],
            'lng' => $data['lng'],
            'zone_id' => Zone::forPoint((float) $data['lat'], (float) $data['lng'])?->id,
            'results_count' => $kitchens->count() + $dishes->count(),
        ]);

        return response()->json(['data' => [
            'kitchens' => KitchenCardResource::collection($kitchens),
            'dishes' => DishCardResource::collection($dishes),
        ]]);
    }

    /**
     * Matches translatable JSON columns in every locale. Values extracted from JSON use a binary
     * collation in MySQL, so they are compared with the table collation to ignore letter case.
     */
    protected function whereTextLike(Builder $query, array $columns, string $term): void
    {
        foreach ($columns as $column) {
            $column = $query->getModel()->qualifyColumn($column);

            foreach (config('menbaytak.locales') as $locale) {
                $query->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.\"{$locale}\"')) COLLATE utf8mb4_unicode_ci LIKE ?", [$term]);
            }
        }
    }

    /** Public kitchen page (also the SEO page on the website). */
    public function kitchen(Request $request, string $slug): KitchenResource
    {
        $kitchen = Kitchen::listed()
            ->where('slug', $slug)
            ->with([
                'badges', 'cuisines', 'hours',
                'albums.media',
                'menuSections' => fn ($q) => $q->where('is_active', true),
                'menuSections.dishes' => fn ($q) => $q->orderable()->with(['coverPhoto', 'photos', 'dietaryTags']),
            ])
            ->firstOrFail();

        if ($request->filled(['lat', 'lng'])) {
            $kitchen->distance_km = $kitchen->distanceTo((float) $request->lat, (float) $request->lng);
        }

        return new KitchenResource($kitchen);
    }

    public function dish(int $id): DishResource
    {
        $dish = Dish::orderable()
            ->whereHas('kitchen', fn ($q) => $q->listed())
            ->with(['photos', 'coverPhoto', 'options.values', 'allergens', 'dietaryTags', 'category', 'kitchen'])
            ->findOrFail($id);

        return new DishResource($dish);
    }

    public function kitchenReviews(string $slug): JsonResponse
    {
        $kitchen = Kitchen::listed()->where('slug', $slug)->firstOrFail();

        $reviews = $kitchen->reviews()->visible()
            ->with(['reviewer:id,name,avatar', 'tags', 'reply'])
            ->latest()
            ->paginate(20);

        return response()->json($reviews->through(fn ($r) => [
            'id' => $r->id,
            'rating' => $r->rating,
            'sub_ratings' => $r->sub_ratings,
            'comment' => $r->comment,
            'photos' => collect($r->photos)->map(fn ($p) => asset('storage/'.$p)),
            'tags' => $r->tags->pluck('name'),
            'reviewer' => strtok($r->reviewer?->name ?: '—', ' '),
            'reply' => $r->reply && ! $r->reply->is_hidden ? $r->reply->body : null,
            'created_at' => $r->created_at->toIso8601String(),
        ]));
    }

    /** Every listed kitchen and orderable dish, for the website's sitemap. */
    public function sitemap(): JsonResponse
    {
        $data = Cache::remember('sitemap', 3600, fn () => Kitchen::listed()
            ->with(['dishes' => fn ($q) => $q->orderable()->select('id', 'kitchen_id', 'updated_at')])
            ->get(['id', 'slug', 'updated_at'])
            ->map(fn (Kitchen $k) => [
                'slug' => $k->slug,
                'updated_at' => $k->updated_at?->toIso8601String(),
                'dishes' => $k->dishes->map(fn ($d) => ['id' => $d->id, 'updated_at' => $d->updated_at?->toIso8601String()]),
            ]));

        return response()->json(['data' => $data]);
    }

    public function page(string $slug): JsonResponse
    {
        $page = Page::where('slug', $slug)->where('is_published', true)->firstOrFail();

        return response()->json(['data' => ['slug' => $page->slug, 'title' => $page->title, 'body' => $page->body]]);
    }

    public function faqs(Request $request): JsonResponse
    {
        $faqs = Faq::where('is_active', true)
            ->where('audience', $request->query('audience', 'customer'))
            ->orderBy('sort')->get();

        return response()->json(['data' => $faqs->map(fn ($f) => ['question' => $f->question, 'answer' => $f->answer])]);
    }

    /** Listed kitchens that deliver to (or are near, for pickup) the point. */
    protected function kitchensFor(float $lat, float $lng): Builder
    {
        return Kitchen::listed()
            ->withDistanceFrom($lat, $lng)
            ->where(fn (Builder $q) => $q->deliveringTo($lat, $lng)
                ->orWhere(fn (Builder $p) => $p->where('offers_pickup', true)->withinKm($lat, $lng, 10)))
            ->with(['badges', 'cuisines', 'hours']);
    }
}
