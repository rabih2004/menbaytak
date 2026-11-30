<?php

namespace Tests\Feature;

use App\Enums\DriverStatus;
use App\Enums\KitchenStatus;
use App\Enums\KycStatus;
use App\Filament\Resources\Drivers\Pages\CreateDriver;
use App\Filament\Resources\Kitchens\Pages\CreateKitchen;
use App\Filament\Support\MapPin;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Staff add kitchens and drivers on their behalf before launch. */
class AdminOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        $this->admin = User::role('super_admin')->firstOrFail();
        $this->admin->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret());
        $this->actingAs($this->admin);
    }

    public function test_list_pages_show_the_add_buttons(): void
    {
        $this->get('/admin/kitchens')->assertOk()->assertSee('Add kitchen');
        $this->get('/admin/drivers')->assertOk()->assertSee('Add driver');
        $this->get('/admin/kitchens/create')->assertOk();
        $this->get('/admin/drivers/create')->assertOk();
    }

    public function test_staff_add_a_kitchen_that_goes_to_the_approval_queue(): void
    {
        Livewire::test(CreateKitchen::class)
            ->fillForm([
                'owner_phone' => '+96171555001',
                'owner_name' => 'Hala',
                'name' => ['ar' => 'مطبخ هالة', 'en' => "Hala's Kitchen"],
                'area' => 'Achrafieh',
                'lat' => 33.888,
                'lng' => 35.52,
                'delivery_radius_km' => 4,
                'default_prep_minutes' => 40,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $kitchen = Kitchen::where('slug', 'halas-kitchen')->firstOrFail();
        $this->assertSame(KitchenStatus::Pending, $kitchen->status);
        $this->assertSame('+96171555001', $kitchen->owner->phone);
        $this->assertTrue($kitchen->owner->hasRole('kitchen_owner'));
        $this->assertSame(7, $kitchen->hours()->count());
        $this->assertNotNull($kitchen->subscription);
    }

    public function test_approve_now_puts_the_kitchen_live_and_links_an_existing_customer(): void
    {
        $customer = User::where('phone', '+96170000301')->firstOrFail();

        Livewire::test(CreateKitchen::class)
            ->fillForm([
                'owner_phone' => $customer->phone,
                'owner_name' => 'Ignored',
                'name' => ['ar' => 'مطبخ تجربة'],
                'area' => 'Hamra',
                'lat' => 33.896,
                'lng' => 35.482,
                'delivery_radius_km' => 4,
                'default_prep_minutes' => 30,
                'approve_now' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $kitchen = $customer->fresh()->ownedKitchen;
        $this->assertSame(KitchenStatus::Approved, $kitchen->status);
        $this->assertTrue($kitchen->hasBadge('verified'));
        $this->assertSame(1, User::where('phone', $customer->phone)->count());
    }

    public function test_staff_add_a_driver_verified_in_person(): void
    {
        Storage::fake(config('menbaytak.kyc.disk'));
        Livewire::test(CreateDriver::class)
            ->fillForm([
                'phone' => '+96171555002',
                'name' => 'Karim',
                'date_of_birth' => '1995-05-05',
                'vehicle' => ['type' => 'bicycle'],
                'documents' => ['national_id_front' => UploadedFile::fake()->image('id.jpg'), 'selfie' => UploadedFile::fake()->image('selfie.jpg')],
                'id_expires_at' => now()->addYears(3)->toDateString(),
                'verified_in_person' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $driver = Driver::whereHas('user', fn ($q) => $q->where('phone', '+96171555002'))->firstOrFail();
        $this->assertSame(DriverStatus::Approved, $driver->status);
        $this->assertSame(KycStatus::Passed, $driver->kyc_status);
        $this->assertSame('bicycle', $driver->vehicle->type->value);
        $this->assertSame(2, $driver->documents()->count());
        Storage::disk(config('menbaytak.kyc.disk'))->assertExists($driver->documents()->where('type', 'selfie')->value('path'));
    }

    public function test_a_phone_can_only_have_one_kitchen(): void
    {
        $owner = Kitchen::firstOrFail()->owner;

        Livewire::test(CreateKitchen::class)
            ->fillForm([
                'owner_phone' => $owner->phone,
                'owner_name' => 'Dup',
                'name' => ['ar' => 'مكرر'],
                'area' => 'Hamra',
                'lat' => 33.896,
                'lng' => 35.482,
                'delivery_radius_km' => 4,
                'default_prep_minutes' => 30,
            ])
            ->call('create')
            ->assertHasErrors();
    }

    public function test_map_links_are_parsed(): void
    {
        $this->assertSame([33.8938, 35.5018], MapPin::parse('https://maps.google.com/?q=33.8938,35.5018'));
        $this->assertSame([33.8938, 35.5018], MapPin::parse('https://www.google.com/maps/place/X/@33.8938,35.5018,17z'));
        $this->assertSame([33.8938, 35.5018], MapPin::parse('33.8938, 35.5018'));
        $this->assertNull(MapPin::parse('Hamra street'));
    }
}
