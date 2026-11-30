<?php

namespace App\Services\Push;

use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging HTTP v1, one service for Android and iOS.
 * Credentials: FIREBASE_PROJECT_ID + FIREBASE_CREDENTIALS (service-account JSON path) in .env.
 * Without credentials, messages are written to the log so development works offline.
 */
class FcmClient
{
    public function isConfigured(): bool
    {
        return (bool) config('services.firebase.project_id') && is_file($this->credentialsPath());
    }

    /**
     * @param  array{title: string, body: string, data?: array<string, scalar>, sound?: string, channel?: string, priority?: 'high'|'normal'}  $message
     */
    public function send(Device $device, array $message): bool
    {
        if (! $device->push_token) {
            return false;
        }

        if (! $this->isConfigured()) {
            Log::info('[push] '.$device->app.'#'.$device->user_id.': '.$message['title'].' — '.$message['body'], $message['data'] ?? []);

            return true;
        }

        $high = ($message['priority'] ?? 'high') === 'high';

        $response = Http::withToken($this->accessToken())
            ->timeout(10)
            ->post('https://fcm.googleapis.com/v1/projects/'.config('services.firebase.project_id').'/messages:send', [
                'message' => [
                    'token' => $device->push_token,
                    'notification' => ['title' => $message['title'], 'body' => $message['body']],
                    'data' => array_map('strval', $message['data'] ?? []),
                    'android' => [
                        'priority' => $high ? 'HIGH' : 'NORMAL',
                        'notification' => array_filter([
                            'channel_id' => $message['channel'] ?? 'orders',
                            'sound' => $message['sound'] ?? 'default',
                        ]),
                    ],
                    'apns' => [
                        'headers' => ['apns-priority' => $high ? '10' : '5'],
                        'payload' => ['aps' => ['sound' => $message['sound'] ?? 'default']],
                    ],
                ],
            ]);

        // Token no longer valid: forget it so we stop sending
        if (in_array($response->status(), [404, 400], true) && str_contains((string) $response->body(), 'UNREGISTERED')) {
            $device->update(['push_token' => null]);

            return false;
        }

        if ($response->failed()) {
            Log::warning('FCM send failed', ['status' => $response->status(), 'body' => $response->json()]);
        }

        return $response->successful();
    }

    /** OAuth2 access token from the service account, cached for 50 minutes. */
    protected function accessToken(): string
    {
        return Cache::remember('fcm:access_token', now()->addMinutes(50), function () {
            $sa = json_decode(file_get_contents($this->credentialsPath()), true, flags: JSON_THROW_ON_ERROR);
            $now = time();

            $segments = [
                $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->b64(json_encode([
                    'iss' => $sa['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => 'https://oauth2.googleapis.com/token',
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];

            openssl_sign(implode('.', $segments), $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);
            $jwt = implode('.', $segments).'.'.$this->b64($signature);

            return Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])->throw()->json('access_token');
        });
    }

    protected function credentialsPath(): string
    {
        $path = (string) config('services.firebase.credentials');

        return str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Z]:\\\\/i', $path) ? $path : base_path($path);
    }

    protected function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
