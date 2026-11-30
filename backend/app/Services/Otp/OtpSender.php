<?php

namespace App\Services\Otp;

interface OtpSender
{
    /** Channel name stored on the otp_codes row (log | sms | whatsapp). */
    public function channel(): string;

    public function send(string $phone, string $code): void;
}
