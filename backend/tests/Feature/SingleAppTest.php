<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Push\FcmClient;
use App\Services\Push\PushService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** One mobile app for customers, home cooks and drivers: one sign-in opens every mode. */
class SingleAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        $this->travelTo(now()->setTime(13, 0));
    }

    protected function signIn(string $phone, string $app): string
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertOk();
        OtpCode::where('phone', $phone)->latest('id')->first()->update(['code_hash' => bcrypt('654321')]);

        return $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $phone, 'code' => '654321', 'app' => $app, 'device_id' => "dev-{$app}", 'platform' => 'android',
        ])->assertOk()->assertJsonPath('user.default_mode', 'customer')->json('access_token');
    }

    public function test_mobile_token_opens_customer_kitchen_and_driver_endpoints(): void
    {
        // Kitchen owner of the demo data
        $token = $this->signIn('+96170000101', 'mobile');
        $auth = ['Authorization' => "Bearer {$token}"];

        $this->getJson('/api/v1/orders', $auth)->assertOk();          // customer
        $this->getJson('/api/v1/kitchen', $auth)->assertOk();         // kitchen
        $this->getJson('/api/v1/driver/onboarding', $auth)->assertOk(); // driver (onboarding status)
    }

    public function test_single_role_tokens_stay_limited(): void
    {
        $token = $this->signIn('+96170000101', 'customer');

        $this->getJson('/api/v1/kitchen', ['Authorization' => "Bearer {$token}"])->assertForbidden();
    }

    public function test_default_mode_is_saved_on_the_profile(): void
    {
        $token = $this->signIn('+96170000201', 'mobile');
        $auth = ['Authorization' => "Bearer {$token}"];

        $this->postJson('/api/v1/me', ['default_mode' => 'driver'], $auth)->assertOk()->assertJsonPath('data.default_mode', 'driver');
        $this->postJson('/api/v1/me', ['default_mode' => 'admin'], $auth)->assertUnprocessable();
        $this->getJson('/api/v1/me', $auth)->assertJsonPath('data.default_mode', 'driver');
    }

    public function test_kitchen_and_driver_pushes_reach_the_mobile_app(): void
    {
        $user = User::where('phone', '+96170000101')->firstOrFail();
        Device::create(['user_id' => $user->id, 'app' => 'mobile', 'device_id' => 'phone-1', 'platform' => 'android', 'push_token' => 'tok-1']);
        Device::create(['user_id' => $user->id, 'app' => 'web', 'device_id' => 'browser-1', 'platform' => 'web', 'push_token' => 'tok-web']);

        $fcm = Mockery::mock(FcmClient::class);
        $fcm->shouldReceive('send')->withArgs(fn (Device $d) => $d->app === 'mobile')->times(3)->andReturnTrue();
        $push = new PushService($fcm);

        $message = ['title' => 't', 'body' => 'b'];
        $this->assertSame(1, $push->toUser($user, 'kitchen', $message));
        $this->assertSame(1, $push->toUser($user, 'driver', $message));
        $this->assertSame(1, $push->toUser($user, 'customer', $message));
    }
}
