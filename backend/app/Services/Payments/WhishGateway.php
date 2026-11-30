<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Whish Pay merchant checkout. The customer pays on Whish's page; Whish calls our callback URL,
 * and we confirm the result by asking Whish for the collect status (callbacks are never trusted alone).
 *
 * Credentials and endpoint paths come from .env (WHISH_*). Confirm the paths against the
 * merchant API document Whish issues with your account before going live.
 */
class WhishGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'whish';
    }

    public function checkout(Payment $payment, string $description, string $returnUrl): string
    {
        $callback = route('payments.whish.callback', ['payment' => $payment->uuid]);

        $res = $this->client()->post(config('services.whish.checkout_path'), [
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'invoice' => $description,
            'externalId' => $payment->id,
            'successCallbackUrl' => $callback.'?result=success',
            'failureCallbackUrl' => $callback.'?result=failure',
            'successRedirectUrl' => $returnUrl,
            'failureRedirectUrl' => $returnUrl,
        ]);

        $url = $res->json('data.collectUrl');

        if (! $res->successful() || ! $url) {
            Log::warning('Whish checkout failed', ['status' => $res->status(), 'body' => $res->json()]);

            throw new RuntimeException('Whish checkout could not be created.');
        }

        $payment->update(['provider_reference' => (string) $payment->id, 'provider_payload' => ['checkout' => $res->json('data')]]);

        return $url;
    }

    public function status(Payment $payment): string
    {
        $res = $this->client()->post(config('services.whish.status_path'), [
            'currency' => $payment->currency,
            'externalId' => $payment->id,
        ]);

        return match (strtolower((string) $res->json('data.collectStatus'))) {
            'success' => 'succeeded',
            'failed' => 'failed',
            default => 'pending',
        };
    }

    protected function client()
    {
        $base = config('services.whish.base_url');

        if (! $base || ! config('services.whish.secret')) {
            throw new RuntimeException('Whish is not configured. Set WHISH_BASE_URL, WHISH_CHANNEL, WHISH_SECRET and WHISH_WEBSITE_URL in .env.');
        }

        return Http::baseUrl(rtrim($base, '/'))
            ->acceptJson()
            ->timeout(15)
            ->withHeaders([
                'channel' => config('services.whish.channel'),
                'secret' => config('services.whish.secret'),
                'websiteurl' => config('services.whish.website_url'),
            ]);
    }
}
