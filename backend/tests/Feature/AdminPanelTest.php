<?php

namespace Tests\Feature;

use App\Filament\Pages\LiveOperations;
use App\Filament\Widgets\ApprovalQueues;
use App\Filament\Widgets\LiveStats;
use App\Filament\Widgets\OrdersTrendChart;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Every admin screen renders for a super admin, and role limits are respected. */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);

        // Staff have completed two-step setup (tested separately below)
        User::where('is_staff', true)->get()->each(fn (User $user) => $user->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret()));
    }

    public function test_staff_must_set_up_two_step_sign_in(): void
    {
        $admin = User::role('super_admin')->firstOrFail();
        $admin->saveAppAuthenticationSecret(null);

        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/multi-factor-authentication/set-up');
        $this->get('/admin/multi-factor-authentication/set-up')->assertOk();
    }

    public function test_every_resource_index_and_record_page_renders(): void
    {
        $admin = User::role('super_admin')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/admin')->assertOk();
        $this->get('/admin/live-operations')->assertOk();

        // Dashboard widgets are lazy-loaded, so render them directly
        Livewire::test(LiveStats::class)->assertSee('Orders in progress')->assertSee('Drivers online');
        Livewire::test(OrdersTrendChart::class)->assertOk();
        Livewire::test(ApprovalQueues::class)->assertSee('Kitchens to approve');
        Livewire::test(LiveOperations::class)->call('refreshMap')->assertDispatched('map-data');

        $failures = [];
        $check = function (string $url, string $what) use (&$failures) {
            $response = $this->get($url);

            if ($response->status() !== 200) {
                $failures[] = "{$what} [{$response->status()}]: ".($response->exception?->getMessage() ?? '');
            }
        };

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $name = class_basename($resource);
            $check($resource::getUrl('index'), "{$name} index");

            $record = $resource::getEloquentQuery()->first();

            if (! $record) {
                continue;
            }

            foreach (['view', 'edit'] as $page) {
                if ($resource::hasPage($page) && ($page !== 'edit' || $resource::canEdit($record))) {
                    $check($resource::getUrl($page, ['record' => $record]), "{$name} {$page}");
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_dashboard_renders_in_arabic(): void
    {
        $admin = User::role('super_admin')->firstOrFail();
        $admin->forceFill(['locale' => 'ar'])->save();

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_staff_only_see_their_modules(): void
    {
        $content = User::where('email', 'content@menbaytak.test')->firstOrFail();
        $this->actingAs($content);

        $this->get('/admin/categories')->assertOk();
        $this->get('/admin/payouts')->assertForbidden();
    }

    public function test_app_users_cannot_open_the_admin(): void
    {
        $this->actingAs(User::where('phone', '+96170000301')->firstOrFail())
            ->get('/admin')
            ->assertForbidden();
    }
}
