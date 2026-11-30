<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** WhatsApp Business Cloud API, using an approved authentication template. */
class WhatsAppOtpSender implements OtpSender
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function send(string $phone, string $code): void
    {
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $token = config('services.whatsapp.access_token');

        if (! $phoneNumberId || ! $token) {
            throw new RuntimeException('WhatsApp credentials are missing. Set WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_ACCESS_TOKEN in .env.');
        }

        Http::withToken($token)
            ->timeout(10)
            ->post("https://graph.facebook.com/v21.0/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => ltrim($phone, '+'),
                'type' => 'template',
                'template' => [
                    'name' => config('services.whatsapp.otp_template'),
                    'language' => ['code' => app()->getLocale() === 'ar' ? 'ar' : 'en'],
                    'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ],
                ],
            ])
            ->throw();
    }
}
