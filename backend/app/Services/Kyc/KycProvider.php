<?php

namespace App\Services\Kyc;

use App\Models\Driver;
use App\Models\KycCheck;
use Illuminate\Http\Request;

/**
 * Identity verification: ID OCR + liveness selfie + face match.
 * Pilot can run on manual review only; Sumsub or Veriff plug in here.
 */
interface KycProvider
{
    public function name(): string;

    /** Start a check once the driver uploaded ID and selfie. */
    public function start(Driver $driver, string $type = 'onboarding'): KycCheck;

    /** Data the mobile SDK needs to launch the provider flow (access token, etc.). */
    public function sdkConfig(Driver $driver): array;

    /** Handle a provider webhook; returns the updated check. */
    public function handleWebhook(Request $request): ?KycCheck;
}
