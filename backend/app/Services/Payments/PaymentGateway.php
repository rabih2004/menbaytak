<?php

namespace App\Services\Payments;

use App\Models\Payment;

/**
 * An online payment provider with a hosted checkout page (card data never touches our servers).
 */
interface PaymentGateway
{
    public function name(): string;

    /** Creates the hosted checkout and returns the URL the customer opens. */
    public function checkout(Payment $payment, string $description, string $returnUrl): string;

    /** Asks the provider for the real status: succeeded | failed | pending. */
    public function status(Payment $payment): string;
}
