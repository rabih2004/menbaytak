<?php

namespace App\Services\Kyc;

use App\Enums\KycStatus;
use App\Models\Driver;
use App\Models\KycCheck;
use Illuminate\Http\Request;

/** No automated face match: every case goes to the KYC reviewer queue in the admin. */
class ManualKycProvider implements KycProvider
{
    public function name(): string
    {
        return 'manual';
    }

    public function start(Driver $driver, string $type = 'onboarding'): KycCheck
    {
        $check = $driver->kycChecks()->create([
            'provider' => $this->name(),
            'type' => $type,
            'status' => KycStatus::ManualReview,
        ]);

        $driver->update(['kyc_status' => KycStatus::ManualReview]);

        return $check;
    }

    public function sdkConfig(Driver $driver): array
    {
        return ['provider' => $this->name()];
    }

    public function handleWebhook(Request $request): ?KycCheck
    {
        return null;
    }
}
