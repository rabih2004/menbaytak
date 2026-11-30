<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\DriverStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\Subscription;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Daily trust jobs: driver standards, KYC retention and subscription reminders. */
class AccountStandardsTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        $this->driver = Driver::where('status', DriverStatus::Approved)->firstOrFail();
    }

    public function test_expired_licence_takes_the_driver_offline(): void
    {
        $this->driver->update(['is_online' => true, 'licence_expires_at' => today()->subDay()]);

        $this->artisan('drivers:enforce-standards')->assertSuccessful();

        $this->assertFalse($this->driver->fresh()->is_online);
        $this->assertFalse($this->driver->fresh()->canGoOnline());
    }

    public function test_low_rating_is_warned_first_then_suspended(): void
    {
        $this->driver->update(['rating_avg' => 3.5, 'rating_count' => 40, 'completion_rate' => 95]);

        $this->artisan('drivers:enforce-standards');
        $this->assertSame(DriverStatus::Approved, $this->driver->fresh()->status);
        $this->assertSame(1, $this->driver->fresh()->warnings_count);

        // Same day again: no second warning
        $this->artisan('drivers:enforce-standards');
        $this->assertSame(1, $this->driver->fresh()->warnings_count);

        // Still below after the improvement period
        $this->travel(8)->days();
        $this->artisan('drivers:enforce-standards');
        $this->assertSame(DriverStatus::Suspended, $this->driver->fresh()->status);
    }

    public function test_good_drivers_and_new_drivers_are_left_alone(): void
    {
        $this->driver->update(['rating_avg' => 2.0, 'rating_count' => 5]); // too few ratings to judge

        $this->artisan('drivers:enforce-standards');

        $this->assertSame(0, $this->driver->fresh()->warnings_count);
    }

    public function test_rejected_kyc_files_are_deleted_after_retention(): void
    {
        Storage::fake('kyc');
        Storage::disk('kyc')->put('drivers/old.jpg', 'x');
        Storage::disk('kyc')->put('drivers/new.jpg', 'x');

        $old = DriverDocument::create(['driver_id' => $this->driver->id, 'type' => 'selfie', 'disk' => 'kyc', 'path' => 'drivers/old.jpg', 'status' => DocumentStatus::Rejected, 'reviewed_at' => now()->subDays(120)]);
        $new = DriverDocument::create(['driver_id' => $this->driver->id, 'type' => 'selfie', 'disk' => 'kyc', 'path' => 'drivers/new.jpg', 'status' => DocumentStatus::Rejected, 'reviewed_at' => now()->subDays(10)]);

        $this->artisan('kyc:purge-rejected')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($new);
        Storage::disk('kyc')->assertMissing('drivers/old.jpg');
        Storage::disk('kyc')->assertExists('drivers/new.jpg');
    }

    public function test_renewal_reminder_is_sent_once_per_threshold(): void
    {
        $subscription = Subscription::whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Trialing])->firstOrFail();
        $subscription->update(['current_period_end' => now()->addDays(2), 'last_reminder_at' => null]);

        $this->artisan('subscriptions:process');
        $first = $subscription->fresh()->last_reminder_at;
        $this->assertNotNull($first);

        $this->travel(2)->hours();
        $this->artisan('subscriptions:process');
        $this->assertEquals($first, $subscription->fresh()->last_reminder_at);

        // One day left: the 1-day reminder goes out
        $this->travel(1)->days();
        $this->artisan('subscriptions:process');
        $this->assertTrue($subscription->fresh()->last_reminder_at->gt($first));
    }
}
