<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\DriverStatus;
use App\Enums\VehicleType;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\Plan;
use App\Services\Billing\SubscriptionService;
use App\Services\Kyc\KycProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * In-app verification: phone (already done at login) → personal details and vehicle →
 * ID scan → live selfie → optional criminal record → admin review → code of conduct.
 */
class OnboardingController extends DriverController
{
    public function status(Request $request): JsonResponse
    {
        $driver = $request->user()->driver?->load(['vehicle', 'documents', 'subscription.plan']);

        if (! $driver) {
            return response()->json(['data' => ['registered' => false, 'steps' => $this->steps(null)]]);
        }

        return response()->json(['data' => [
            'registered' => true,
            'id' => $driver->id,
            'status' => $driver->status->toArray(),
            'status_reason' => $driver->status_reason,
            'kyc_status' => $driver->kyc_status->toArray(),
            'can_go_online' => $driver->canGoOnline(),
            'is_online' => $driver->is_online,
            'vehicle' => $driver->vehicle?->only(['type', 'make', 'model', 'color', 'plate_number']),
            'documents' => $driver->documents->map(fn (DriverDocument $d) => [
                'id' => $d->id, 'type' => $d->type, 'status' => $d->status->value, 'review_note' => $d->review_note,
                'expires_at' => $d->expires_at?->toDateString(),
            ]),
            'subscription' => $driver->subscription ? [
                'status' => $driver->subscription->status->toArray(),
                'plan' => $driver->subscription->plan->name,
                'current_period_end' => $driver->subscription->current_period_end?->toIso8601String(),
            ] : null,
            'steps' => $this->steps($driver),
        ]]);
    }

    public function register(Request $request): JsonResponse
    {
        abort_if($request->user()->driver()->exists(), 422, __('api/driver.already_registered'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:-18 years'],
            'zone_id' => ['nullable', 'exists:zones,id'],
        ]);

        $driver = DB::transaction(function () use ($request, $data) {
            $request->user()->update(['name' => $data['name']]);
            $request->user()->assignRole('driver');

            return Driver::create([
                'user_id' => $request->user()->id,
                'date_of_birth' => $data['date_of_birth'],
                'zone_id' => $data['zone_id'] ?? null,
                'status' => DriverStatus::Onboarding,
            ]);
        });

        return response()->json(['data' => ['id' => $driver->id]], 201);
    }

    public function vehicle(Request $request): JsonResponse
    {
        $driver = $this->driver($request);

        $data = $request->validate([
            'type' => ['required', Rule::enum(VehicleType::class)],
            'make' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'plate_number' => ['required_unless:type,bicycle', 'nullable', 'string', 'max:20'],
            'photo' => ['required', 'image', 'max:8192'],
        ]);

        $data['photo'] = $request->file('photo')->store("drivers/{$driver->id}", 'public');

        $driver->vehicles()->update(['is_active' => false]);
        $vehicle = $driver->vehicles()->create($data + ['is_active' => true]);

        return response()->json(['data' => ['id' => $vehicle->id]], 201);
    }

    public function document(Request $request): JsonResponse
    {
        $driver = $this->driver($request);

        $data = $request->validate([
            'type' => ['required', Rule::in(DriverDocument::TYPES)],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'expires_at' => ['nullable', 'date', 'after:today'],
            'document_number' => ['nullable', 'string', 'max:50'],
        ]);

        $disk = config('menbaytak.kyc.disk');

        $doc = $driver->documents()->create([
            'type' => $data['type'],
            'disk' => $disk,
            'path' => $request->file('file')->store("drivers/{$driver->id}", $disk),
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        // Keep the expiry dates on the driver for automatic pause
        if (in_array($data['type'], ['national_id_front', 'passport'], true)) {
            $driver->update(array_filter([
                'id_expires_at' => $data['expires_at'] ?? null,
                'national_id_number' => $data['document_number'] ?? null,
            ]));
        } elseif ($data['type'] === 'driving_licence' && isset($data['expires_at'])) {
            $driver->update(['licence_expires_at' => $data['expires_at']]);
        }

        return response()->json(['data' => ['id' => $doc->id, 'type' => $doc->type, 'status' => $doc->status->value]], 201);
    }

    /** Provider SDK settings for the liveness selfie (manual review in the pilot). */
    public function kycConfig(Request $request, KycProvider $kyc): JsonResponse
    {
        return response()->json(['data' => $kyc->sdkConfig($this->driver($request))]);
    }

    public function submit(Request $request, KycProvider $kyc, SubscriptionService $subscriptions): JsonResponse
    {
        $driver = $this->driver($request)->load(['vehicle', 'documents']);

        $request->validate(['code_of_conduct' => ['accepted']]);

        abort_unless(in_array($driver->status, [DriverStatus::Onboarding, DriverStatus::Rejected], true), 422, __('api/driver.already_submitted'));

        $missing = collect($this->steps($driver))->where('required', true)->where('done', false)->keys();
        abort_if($missing->isNotEmpty(), 422, __('api/driver.steps_missing', ['steps' => $missing->implode(', ')]));

        DB::transaction(function () use ($driver, $kyc, $subscriptions) {
            $driver->update([
                'status' => DriverStatus::PendingReview,
                'code_of_conduct_accepted_at' => now(),
                'status_reason' => null,
            ]);

            $kyc->start($driver);

            if (! $driver->subscription && ($plan = Plan::active()->where('slug', 'driver-monthly')->first())) {
                $subscriptions->start($driver, $plan);
            }
        });

        return response()->json(['message' => __('api/driver.submitted')]);
    }

    protected function steps(?Driver $driver): array
    {
        $docs = $driver?->documents->pluck('type')->all() ?? [];
        $hasId = in_array('passport', $docs, true) || (in_array('national_id_front', $docs, true) && in_array('national_id_back', $docs, true));
        $motor = $driver?->vehicle && $driver->vehicle->type !== VehicleType::Bicycle;

        return [
            'phone' => ['done' => true, 'required' => true],
            'details' => ['done' => (bool) $driver, 'required' => true],
            'vehicle' => ['done' => (bool) $driver?->vehicle, 'required' => true],
            'driving_licence' => ['done' => in_array('driving_licence', $docs, true), 'required' => (bool) $motor],
            'identity' => ['done' => $hasId, 'required' => true],
            'selfie' => ['done' => in_array('selfie', $docs, true), 'required' => true],
            'criminal_record' => ['done' => in_array('criminal_record', $docs, true), 'required' => false],
        ];
    }
}
