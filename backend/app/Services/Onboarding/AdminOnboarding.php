<?php

namespace App\Services\Onboarding;

use App\Enums\DocumentStatus;
use App\Enums\DriverStatus;
use App\Enums\KitchenStatus;
use App\Enums\KycStatus;
use App\Models\Badge;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Plan;
use App\Models\User;
use App\Models\Zone;
use App\Services\Billing\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff sign up kitchens and drivers on their behalf (pilot onboarding drive). The result is
 * the same as self sign-up in the apps: the person signs in later with the same phone number and
 * finds their store or driver profile ready. Staff with approval rights can approve at once
 * after checking the documents in person; otherwise the record waits in the normal review queue.
 */
class AdminOnboarding
{
    public function __construct(protected SubscriptionService $subscriptions) {}

    /** The person's account, matched by phone, or a new one. Staff accounts are never reused. */
    public function account(string $phone, string $name, ?string $locale = null): User
    {
        $user = User::where('phone', $phone)->first();

        if ($user?->is_staff) {
            throw ValidationException::withMessages(['phone' => __('This number belongs to a staff account.')]);
        }

        $user ??= User::create(['phone' => $phone, 'name' => $name, 'locale' => $locale ?? 'ar']);

        if (! $user->name) {
            $user->update(['name' => $name]);
        }

        return $user;
    }

    /**
     * @param  array{owner_phone: string, owner_name: string, lat: float, lng: float, documents?: array<string, string|array>, cuisines?: array}  $data
     */
    public function createKitchen(array $data, User $staff, bool $approve): Kitchen
    {
        return DB::transaction(function () use ($data, $staff, $approve) {
            $owner = $this->account($data['owner_phone'], $data['owner_name']);

            if ($owner->ownedKitchen()->exists()) {
                throw ValidationException::withMessages(['owner_phone' => __('This person already has a kitchen.')]);
            }

            $documents = $data['documents'] ?? [];
            $cuisines = $data['cuisines'] ?? [];

            $kitchen = Kitchen::create(collect($data)->except(['owner_phone', 'owner_name', 'documents', 'cuisines'])->all() + [
                'owner_id' => $owner->id,
                'status' => KitchenStatus::Pending,
                'submitted_at' => now(),
                'zone_id' => $data['zone_id'] ?? Zone::forPoint((float) $data['lat'], (float) $data['lng'])?->id,
                'phone' => $data['phone'] ?? $owner->phone,
            ]);

            $kitchen->cuisines()->sync($cuisines);

            foreach (range(0, 6) as $day) {
                $kitchen->hours()->create(['day_of_week' => $day, 'opens_at' => '11:00', 'closes_at' => '21:00', 'is_closed' => $day === 0]);
            }

            foreach ($documents as $type => $paths) {
                foreach ((array) $paths as $path) {
                    $kitchen->documents()->create(['type' => $type, 'disk' => config('menbaytak.kyc.disk'), 'path' => $path]);
                }
            }

            if ($plan = Plan::active()->where('slug', 'kitchen-starter')->first()) {
                $this->subscriptions->start($kitchen, $plan);
            }

            $owner->assignRole('kitchen_owner');

            if ($approve) {
                $kitchen->update(['status' => KitchenStatus::Approved, 'approved_at' => now(), 'approved_by_id' => $staff->id]);
                $kitchen->documents()->update(['status' => DocumentStatus::Approved, 'reviewed_by_id' => $staff->id, 'reviewed_at' => now()]);
                $kitchen->grantBadge(Badge::VERIFIED, $staff->id);
            }

            activity('AdminOnboarding')->causedBy($staff)->performedOn($kitchen)->withProperties(['approved' => $approve])->log('kitchen created by staff');

            return $kitchen;
        });
    }

    /**
     * @param  array{phone: string, name: string, date_of_birth?: string, zone_id?: int, vehicle: array, documents?: array<string, string|null>}  $data
     */
    public function createDriver(array $data, User $staff, bool $verified): Driver
    {
        return DB::transaction(function () use ($data, $staff, $verified) {
            $user = $this->account($data['phone'], $data['name']);

            if ($user->driver()->exists()) {
                throw ValidationException::withMessages(['phone' => __('This person is already registered as a driver.')]);
            }

            $driver = Driver::create([
                'user_id' => $user->id,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'zone_id' => $data['zone_id'] ?? null,
                'national_id_number' => $data['national_id_number'] ?? null,
                'id_expires_at' => $data['id_expires_at'] ?? null,
                'licence_expires_at' => $data['licence_expires_at'] ?? null,
                'status' => DriverStatus::PendingReview,
                'kyc_status' => KycStatus::ManualReview,
            ]);

            $driver->vehicles()->create(array_filter($data['vehicle'], fn ($v) => $v !== null) + ['is_active' => true]);

            foreach (array_filter($data['documents'] ?? []) as $type => $path) {
                $driver->documents()->create([
                    'type' => $type,
                    'disk' => config('menbaytak.kyc.disk'),
                    'path' => $path,
                    'expires_at' => match ($type) {
                        'national_id_front', 'passport' => $data['id_expires_at'] ?? null,
                        'driving_licence' => $data['licence_expires_at'] ?? null,
                        default => null,
                    },
                ]);
            }

            if ($plan = Plan::active()->where('slug', 'driver-monthly')->first()) {
                $this->subscriptions->start($driver, $plan);
            }

            $user->assignRole('driver');

            if ($verified) {
                $driver->documents()->update(['status' => DocumentStatus::Approved, 'reviewed_by_id' => $staff->id, 'reviewed_at' => now()]);
                $driver->update([
                    'status' => DriverStatus::Approved,
                    'kyc_status' => KycStatus::Passed,
                    'approved_at' => now(),
                    'approved_by_id' => $staff->id,
                ]);

                if (isset($data['documents']['criminal_record'])) {
                    $driver->update(['background_checked' => true]);
                    $driver->grantBadge(Badge::BACKGROUND_CHECKED, $staff->id);
                }
            }

            activity('AdminOnboarding')->causedBy($staff)->performedOn($driver)->withProperties(['verified_in_person' => $verified])->log('driver created by staff');

            return $driver;
        });
    }
}
