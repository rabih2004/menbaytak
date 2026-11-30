<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Google/Apple ID tokens are checked against the provider's keys; a phone is still required to order. */
class SocialSignInTest extends TestCase
{
    use RefreshDatabase;

    protected string $privateKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlatformSeeder::class);
        cache()->forget('jwks:google');
        config(['services.google.client_id' => 'web-client,android-client']);

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $this->privateKey);
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

        Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [
            ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])],
        ]])]);
    }

    protected function idToken(array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://accounts.google.com',
            'aud' => 'android-client',
            'sub' => 'google-123',
            'email' => 'rana@example.com',
            'email_verified' => true,
            'name' => 'Rana',
            'iat' => time(),
            'exp' => time() + 600,
        ], $this->privateKey, 'RS256', 'test');
    }

    protected function signIn(string $token)
    {
        return $this->postJson('/api/v1/auth/social', [
            'provider' => 'google',
            'id_token' => $token,
            'app' => 'customer',
            'device_id' => 'device-1',
            'platform' => 'android',
        ]);
    }

    public function test_new_google_user_is_created_and_must_add_a_phone(): void
    {
        $this->signIn($this->idToken())
            ->assertOk()
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('needs_phone', true)
            ->assertJsonStructure(['access_token', 'refresh_token']);

        $user = User::where('google_id', 'google-123')->firstOrFail();
        $this->assertSame('rana@example.com', $user->email);

        // Second sign-in finds the same account
        $this->signIn($this->idToken())->assertOk()->assertJsonPath('is_new_user', false);
        $this->assertSame(1, User::where('google_id', 'google-123')->count());
    }

    public function test_verified_email_links_to_an_existing_customer(): void
    {
        $existing = User::factory()->create(['email' => 'rana@example.com', 'phone' => '+96170000111', 'phone_verified_at' => now()]);

        $this->signIn($this->idToken())->assertOk()->assertJsonPath('needs_phone', false);

        $this->assertSame('google-123', $existing->fresh()->google_id);
    }

    public function test_tokens_with_wrong_audience_issuer_or_signature_are_rejected(): void
    {
        $this->signIn($this->idToken(['aud' => 'someone-else']))->assertStatus(422);
        $this->signIn($this->idToken(['iss' => 'https://evil.example']))->assertStatus(422);
        $this->signIn($this->idToken(['exp' => time() - 60]))->assertStatus(422);
        $this->signIn('not-a-jwt')->assertStatus(422);

        $this->assertSame(0, User::whereNotNull('google_id')->count());
    }

    public function test_phone_is_added_with_a_code(): void
    {
        $user = User::factory()->create(['phone' => null, 'phone_verified_at' => null]);
        Sanctum::actingAs($user, ['app:customer']);

        $this->postJson('/api/v1/me/phone', ['phone' => '+96171234567'])->assertOk();
        OtpCode::where('phone', '+96171234567')->update(['code_hash' => Hash::make('123456')]);
        $this->postJson('/api/v1/me/phone/verify', ['phone' => '+96171234567', 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/me/phone/verify', ['phone' => '+96171234567', 'code' => '123456'])->assertOk();

        $this->assertSame('+96171234567', $user->fresh()->phone);
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }
}
