<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Log;

/** Development only: writes the code to storage/logs/laravel.log. */
class LogOtpSender implements OtpSender
{
    public function channel(): string
    {
        return 'log';
    }

    public function send(string $phone, string $code): void
    {
        Log::info("[OTP] {$phone}: {$code}");
    }
}
