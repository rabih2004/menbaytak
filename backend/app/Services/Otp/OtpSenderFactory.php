<?php

namespace App\Services\Otp;

use InvalidArgumentException;

final class OtpSenderFactory
{
    public static function make(string $driver): OtpSender
    {
        return match ($driver) {
            'log' => new LogOtpSender,
            'sms' => new TwilioSmsOtpSender,
            'whatsapp' => new WhatsAppOtpSender,
            default => throw new InvalidArgumentException("Unknown OTP driver [{$driver}]"),
        };
    }
}
