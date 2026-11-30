<?php

namespace App\Services\Kyc;

use App\Enums\KycStatus;
use App\Models\Driver;
use App\Models\KycCheck;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sumsub: ID OCR + liveness + face match. The driver app opens the Sumsub SDK with a short-lived
 * access token; Sumsub reports the result to our webhook. A GREEN result does not approve the
 * driver by itself — the KYC reviewer still approves the case in the admin.
 *
 * Keys in .env: SUMSUB_APP_TOKEN, SUMSUB_SECRET_KEY, SUMSUB_WEBHOOK_SECRET, SUMSUB_LEVEL_NAME.
 */
class SumsubKycProvider implements KycProvider
{
    protected string $base = 'https://api.sumsub.com';

    public function name(): string
    {
        return 'sumsub';
    }

    public function start(Driver $driver, string $type = 'onboarding'): KycCheck
    {
        $externalId = $this->externalId($driver);
        $path = '/resources/applicants?levelName='.urlencode(config('services.sumsub.level_name'));
        $res = $this->signed('POST', $path, ['externalUserId' => $externalId]);

        // 409: the applicant already exists (e.g. a resubmission) — look it up
        if ($res->status() === 409) {
            $res = $this->signed('GET', '/resources/applicants/-;externalUserId='.urlencode($externalId).'/one');
        }

        if (! $res->successful()) {
            throw new RuntimeException('Sumsub applicant could not be created: '.$res->body());
        }

        $check = $driver->kycChecks()->create([
            'provider' => $this->name(),
            'type' => $type,
            'external_id' => $res->json('id'),
            'status' => KycStatus::Pending,
        ]);

        $driver->update(['kyc_status' => KycStatus::Pending]);

        return $check;
    }

    public function sdkConfig(Driver $driver): array
    {
        $res = $this->signed('POST', '/resources/accessTokens/sdk', [
            'userId' => $this->externalId($driver),
            'levelName' => config('services.sumsub.level_name'),
            'ttlInSecs' => 1200,
        ]);

        if (! $res->successful()) {
            throw new RuntimeException('Sumsub access token failed: '.$res->body());
        }

        return ['provider' => $this->name(), 'access_token' => $res->json('token')];
    }

    public function handleWebhook(Request $request): ?KycCheck
    {
        $secret = (string) config('services.sumsub.webhook_secret');
        $algo = match (strtoupper((string) $request->header('X-Payload-Digest-Alg', 'HMAC_SHA256_HEX'))) {
            'HMAC_SHA512_HEX' => 'sha512',
            'HMAC_SHA1_HEX' => 'sha1',
            default => 'sha256',
        };

        $expected = hash_hmac($algo, $request->getContent(), $secret);

        abort_unless($secret && hash_equals($expected, (string) $request->header('X-Payload-Digest')), 401);

        if ($request->input('type') !== 'applicantReviewed') {
            return null;
        }

        $check = KycCheck::where('provider', $this->name())->where('external_id', $request->input('applicantId'))->latest('id')->first();

        if (! $check) {
            return null;
        }

        $green = $request->input('reviewResult.reviewAnswer') === 'GREEN';

        $check->update([
            'status' => $green ? KycStatus::Passed : KycStatus::Failed,
            'liveness_passed' => $green,
            'face_match_score' => $green ? 100 : null,
            'payload' => $request->all(),
            'completed_at' => now(),
        ]);

        // Still goes to the admin reviewer; a red result is flagged for them
        $check->subject?->update(['kyc_status' => $green ? KycStatus::ManualReview : KycStatus::Failed]);

        return $check;
    }

    protected function externalId(Driver $driver): string
    {
        return "driver-{$driver->id}";
    }

    /** Sumsub request signing: HMAC-SHA256 over ts + METHOD + path + body. */
    protected function signed(string $method, string $path, ?array $body = null)
    {
        $token = config('services.sumsub.app_token');
        $secret = config('services.sumsub.secret_key');

        if (! $token || ! $secret) {
            throw new RuntimeException('Sumsub is not configured. Set SUMSUB_APP_TOKEN and SUMSUB_SECRET_KEY in .env.');
        }

        $ts = (string) time();
        $payload = $body !== null ? json_encode($body) : '';
        $signature = hash_hmac('sha256', $ts.strtoupper($method).$path.$payload, $secret);

        /** @var PendingRequest $client */
        $client = Http::baseUrl($this->base)->acceptJson()->timeout(15)->withHeaders([
            'X-App-Token' => $token,
            'X-App-Access-Ts' => $ts,
            'X-App-Access-Sig' => $signature,
        ]);

        return $body !== null
            ? $client->withBody($payload, 'application/json')->send($method, $path)
            : $client->send($method, $path);
    }
}
