<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TwilioSmsOtpSender implements OtpSender
{
    public function channel(): string
    {
        return 'sms';
    }

    public function send(string $phone, string $code): void
    {
        $sid = config('services.twilio.sid');
        $token = config('services.twilio.token');

        if (! $sid || ! $token) {
            throw new RuntimeException('Twilio credentials are missing. Set TWILIO_SID and TWILIO_AUTH_TOKEN in .env.');
        }

        Http::asForm()
            ->withBasicAuth($sid, $token)
            ->timeout(10)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $phone,
                'From' => config('services.twilio.from'),
                'Body' => __('api/otp.sms', ['code' => $code, 'app' => config('app.name')]),
            ])
            ->throw();
    }
}
