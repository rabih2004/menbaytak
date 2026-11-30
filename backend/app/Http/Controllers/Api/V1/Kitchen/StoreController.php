<?php

namespace App\Http\Controllers\Api\V1\Kitchen;

use App\Enums\KitchenStatus;
use App\Http\Resources\KitchenOwnerResource;
use App\Models\Kitchen;
use App\Models\Plan;
use App\Models\Zone;
use App\Services\Billing\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Kitchen profile, onboarding, verification documents, hours, pause and vacation. */
class StoreController extends KitchenController
{
    public function show(Request $request): KitchenOwnerResource
    {
        $request->merge(['translations' => true]);

        return new KitchenOwnerResource($this->kitchen($request)->load(['hours', 'badges', 'cuisines', 'subscription.plan']));
    }

    public function store(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        abort_if($request->user()->ownedKitchen()->exists(), 422, __('api/kitchen.already_exists'));

        $data = $request->validate($this->rules() + [
            'name.ar' => ['required', 'string', 'max:100'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $kitchen = DB::transaction(function () use ($request, $data, $subscriptions) {
            $kitchen = Kitchen::create($this->fill($request, $data) + [
                'owner_id' => $request->user()->id,
                'status' => KitchenStatus::Draft,
                'zone_id' => Zone::forPoint($data['lat'], $data['lng'])?->id,
            ]);

            foreach (range(0, 6) as $day) {
                $kitchen->hours()->create(['day_of_week' => $day, 'opens_at' => '11:00', 'closes_at' => '21:00', 'is_closed' => $day === 0]);
            }

            // Every kitchen starts on the Starter plan's free trial
            if ($plan = Plan::active()->where('slug', 'kitchen-starter')->first()) {
                $subscriptions->start($kitchen, $plan);
            }

            $request->user()->assignRole('kitchen_owner');

            return $kitchen;
        });

        return (new KitchenOwnerResource($kitchen->load(['hours', 'subscription.plan'])))->response()->setStatusCode(201);
    }

    public function update(Request $request): KitchenOwnerResource
    {
        $kitchen = $this->ownerOnly($request);
        $data = $request->validate($this->rules(partial: true));
        $fill = $this->fill($request, $data, $kitchen);

        if (isset($data['lat'], $data['lng'])) {
            $fill['zone_id'] = Zone::forPoint($data['lat'], $data['lng'])?->id;
        }

        $kitchen->update($fill);

        return new KitchenOwnerResource($kitchen->fresh(['hours', 'badges', 'cuisines', 'subscription.plan']));
    }

    public function updateHours(Request $request): JsonResponse
    {
        $kitchen = $this->ownerOnly($request);

        $data = $request->validate([
            'hours' => ['required', 'array', 'size:7'],
            'hours.*.day' => ['required', 'integer', 'between:0,6', 'distinct'],
            'hours.*.is_closed' => ['required', 'boolean'],
            'hours.*.opens_at' => ['exclude_if:hours.*.is_closed,true', 'required', 'date_format:H:i'],
            'hours.*.closes_at' => ['exclude_if:hours.*.is_closed,true', 'required', 'date_format:H:i', 'after:hours.*.opens_at'],
            'order_cutoff_time' => ['nullable', 'date_format:H:i'],
        ]);

        foreach ($data['hours'] as $h) {
            $kitchen->hours()->updateOrCreate(['day_of_week' => $h['day']], [
                'is_closed' => $h['is_closed'],
                'opens_at' => $h['opens_at'] ?? null,
                'closes_at' => $h['closes_at'] ?? null,
            ]);
        }

        if (array_key_exists('order_cutoff_time', $data)) {
            $kitchen->update(['order_cutoff_time' => $data['order_cutoff_time']]);
        }

        return response()->json(['message' => __('api/kitchen.hours_saved')]);
    }

    /** Owner verification: ID, selfie, kitchen photos, pledge, optional health certificate. */
    public function uploadDocument(Request $request): JsonResponse
    {
        $kitchen = $this->ownerOnly($request);

        $data = $request->validate([
            'type' => ['required', Rule::in(['national_id_front', 'national_id_back', 'passport', 'selfie', 'kitchen_photo', 'health_certificate'])],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $path = $request->file('file')->store("kitchens/{$kitchen->id}", config('menbaytak.kyc.disk'));

        $doc = $kitchen->documents()->create([
            'type' => $data['type'],
            'disk' => config('menbaytak.kyc.disk'),
            'path' => $path,
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        return response()->json(['data' => ['id' => $doc->id, 'type' => $doc->type, 'status' => $doc->status->value]], 201);
    }

    /** Signs the food-safety pledge + hygiene checklist and sends the kitchen for admin review. */
    public function submit(Request $request): JsonResponse
    {
        $kitchen = $this->ownerOnly($request);

        $data = $request->validate([
            'food_safety_pledge' => ['accepted'],
            'hygiene_checklist' => ['required', 'array'],
            'hygiene_checklist.*' => ['boolean'],
        ]);

        $missing = collect(['selfie'])
            ->merge($kitchen->documents()->where('type', 'passport')->exists() ? [] : ['national_id_front', 'national_id_back'])
            ->reject(fn ($type) => $kitchen->documents()->where('type', $type)->exists());

        if ($missing->isNotEmpty() || ! $kitchen->documents()->where('type', 'kitchen_photo')->exists()) {
            abort(422, __('api/kitchen.documents_missing'));
        }

        abort_unless(in_array($kitchen->status, [KitchenStatus::Draft, KitchenStatus::Rejected], true), 422, __('api/kitchen.already_submitted'));

        $kitchen->update([
            'status' => KitchenStatus::Pending,
            'submitted_at' => now(),
            'food_safety_pledge_at' => now(),
            'hygiene_checklist' => $data['hygiene_checklist'],
        ]);

        return response()->json(['message' => __('api/kitchen.submitted')]);
    }

    /** One-tap pause for a power cut, a sick child or a sold-out day. */
    public function pause(Request $request): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'orders');

        $data = $request->validate([
            'paused' => ['required', 'boolean'],
            'minutes' => ['nullable', 'integer', 'min:15', 'max:10080'],
            'reason' => ['nullable', 'string', 'max:100'],
        ]);

        abort_if(! $data['paused'] && $kitchen->pause_reason === 'food_safety_review', 403, __('api/kitchen.paused_by_admin'));

        $kitchen->update([
            'is_paused' => $data['paused'],
            'paused_until' => $data['paused'] && isset($data['minutes']) ? now()->addMinutes($data['minutes']) : null,
            'pause_reason' => $data['paused'] ? ($data['reason'] ?? null) : null,
        ]);

        return response()->json(['data' => ['is_paused' => $kitchen->isPausedAt(), 'paused_until' => $kitchen->paused_until?->toIso8601String()]]);
    }

    public function vacation(Request $request): JsonResponse
    {
        $kitchen = $this->ownerOnly($request);

        $data = $request->validate([
            'from' => ['nullable', 'date', 'after_or_equal:today'],
            'to' => ['nullable', 'required_with:from', 'date', 'after_or_equal:from'],
        ]);

        $kitchen->update(['vacation_from' => $data['from'] ?? null, 'vacation_to' => $data['to'] ?? null]);

        return response()->json(['message' => 'ok']);
    }

    protected function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$req, 'array'],
            'name.ar' => ['sometimes', 'string', 'max:100'],
            'name.en' => ['nullable', 'string', 'max:100'],
            'story' => ['sometimes', 'array'],
            'story.ar' => ['nullable', 'string', 'max:2000'],
            'story.en' => ['nullable', 'string', 'max:2000'],
            'logo' => ['sometimes', 'image', 'max:4096'],
            'cover' => ['sometimes', 'image', 'max:8192'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'area' => ['sometimes', 'nullable', 'string', 'max:120'],
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'numeric', 'between:-180,180'],
            'social_links' => ['sometimes', 'nullable', 'array'],
            'social_links.*' => ['nullable', 'url'],
            'cuisine_ids' => ['sometimes', 'array'],
            'cuisine_ids.*' => ['integer', 'exists:cuisines,id'],
            'default_prep_minutes' => ['sometimes', 'integer', 'between:5,600'],
            'offers_platform_delivery' => ['sometimes', 'boolean'],
            'offers_own_delivery' => ['sometimes', 'boolean'],
            'offers_pickup' => ['sometimes', 'boolean'],
            'own_delivery_fee' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:50'],
            'delivery_radius_km' => ['sometimes', 'numeric', 'between:0.5,30'],
            'min_order' => ['sometimes', 'numeric', 'min:0', 'max:500'],
        ];
    }

    protected function fill(Request $request, array $data, ?Kitchen $kitchen = null): array
    {
        $fill = collect($data)->except(['logo', 'cover', 'cuisine_ids'])->all();
        $folder = 'kitchens/'.($kitchen?->id ?? 'new-'.$request->user()->id);

        foreach (['logo', 'cover'] as $image) {
            if ($request->hasFile($image)) {
                $fill[$image] = $request->file($image)->store($folder, 'public');
            }
        }

        if ($kitchen && isset($data['cuisine_ids'])) {
            $kitchen->cuisines()->sync($data['cuisine_ids']);
        }

        return $fill;
    }
}
