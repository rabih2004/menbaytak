<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Kyc\KycProvider;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Payment and KYC provider callbacks. Each request is verified with the shared secret from .env
 * before anything is trusted.
 */
class WebhookController extends Controller
{
    /**
     * Whish calls this after a checkout. The query result is ignored: we ask Whish for the real status.
     */
    public function whishCallback(Payment $payment, PaymentService $payments): JsonResponse
    {
        abort_unless($payment->method === PaymentMethod::Whish, 404);

        return response()->json(['status' => $payments->confirm($payment)]);
    }

    public function kyc(Request $request, string $provider, KycProvider $kyc): JsonResponse
    {
        abort_unless($provider === $kyc->name(), 404);

        $check = $kyc->handleWebhook($request);

        return response()->json(['received' => true, 'check' => $check?->id]);
    }
}
