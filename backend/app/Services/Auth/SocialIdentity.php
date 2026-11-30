<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Verifies Google and Apple ID tokens against the providers' published signing keys (JWKS),
 * issuer and audience. Audiences are the client ids in .env (comma-separated: web, Android, iOS).
 */
class SocialIdentity
{
    protected const PROVIDERS = [
        'google' => ['jwks' => 'https://www.googleapis.com/oauth2/v3/certs', 'issuers' => ['https://accounts.google.com', 'accounts.google.com'], 'audience' => 'services.google.client_id'],
        'apple' => ['jwks' => 'https://appleid.apple.com/auth/keys', 'issuers' => ['https://appleid.apple.com'], 'audience' => 'services.apple.client_id'],
    ];

    /** @return array{id: string, email: ?string, email_verified: bool, name: ?string} */
    public function verify(string $provider, string $idToken): array
    {
        $cfg = self::PROVIDERS[$provider] ?? throw ValidationException::withMessages(['provider' => 'Unsupported provider.']);
        $audiences = array_filter(array_map('trim', explode(',', (string) config($cfg['audience']))));

        if (! $audiences) {
            throw ValidationException::withMessages(['provider' => ucfirst($provider).' sign-in is not configured.']);
        }

        try {
            $keys = Cache::remember("jwks:{$provider}", now()->addHours(6), fn () => Http::timeout(10)->get($cfg['jwks'])->throw()->json());
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($keys, 'RS256'));
        } catch (Throwable) {
            throw ValidationException::withMessages(['id_token' => __('auth.failed')]);
        }

        $aud = (array) ($claims['aud'] ?? []);

        if (! in_array($claims['iss'] ?? null, $cfg['issuers'], true) || ! array_intersect($aud, $audiences)) {
            throw ValidationException::withMessages(['id_token' => __('auth.failed')]);
        }

        return [
            'id' => (string) $claims['sub'],
            'email' => $claims['email'] ?? null,
            'email_verified' => filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'name' => $claims['name'] ?? null,
        ];
    }
}
