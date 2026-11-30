<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\WalletType;
use App\Jobs\ExpireDeliveryOffer;
use App\Jobs\StartDispatch;
use App\Models\Delivery;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OtpCode;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Dispatch\DispatchService;
use App\Services\Otp\OtpService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The full happy path from the plan: placed â†’ accepted/preparing â†’ driver offered and assigned â†’
 * ready â†’ picked up with the order code â†’ delivered with the PIN, with a balanced ledger.
 */
class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        Queue::fake();
        $this->travelTo(now()->setTime(13, 0));
    }

    public function test_cash_order_is_delivered_end_to_end(): void
    {
        $customer = User::where('phone', '+96170000301')->first();
        $kitchen = Kitchen::where('slug', 'um-alis-kitchen')->firstOrFail();
        $driver = Driver::firstOrFail();
        $dish = $kitchen->dishes()->has('options')->with('options.values')->firstOrFail();
        $regular = $dish->options->firstWhere('type', 'single')->values->first();

        // ---- Customer places a cash delivery order --------------------------
        Sanctum::actingAs($customer, ['app:customer']);

        $cart = [
            'kitchen_id' => $kitchen->id,
            'fulfilment' => 'delivery',
            'address_id' => $customer->addresses()->first()->id,
            'items' => [['dish_id' => $dish->id, 'quantity' => 2, 'option_value_ids' => [$regular->id]]],
            'tip' => 1,
        ];

        $quote = $this->postJson('/api/v1/orders/quote', $cart)->assertOk()->json('data');
        $this->assertEquals(round((float) $dish->price * 2, 2), $quote['subtotal']);
        $this->assertGreaterThan(0, $quote['delivery_fee']);

        $placed = $this->postJson('/api/v1/orders', $cart + ['payment_method' => 'cash'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'placed')
            ->json('data');

        $order = Order::findOrFail($placed['id']);
        $this->assertSame(4, strlen($placed['delivery_pin']), 'customer sees the delivery PIN');

        // ---- Kitchen accepts with a prep time -------------------------------
        Sanctum::actingAs($kitchen->owner, ['app:kitchen']);

        $this->postJson("/api/v1/kitchen/orders/{$order->id}/accept", ['prep_minutes' => 20])
            ->assertOk()
            ->assertJsonPath('data.status', 'preparing');

        Queue::assertPushed(StartDispatch::class);
        $delivery = Delivery::where('order_id', $order->id)->firstOrFail();
        $this->assertTrue($delivery->dispatch_at->isFuture(), 'dispatch is timed to the prep time');

        // ---- Dispatch offers the job to the best nearby driver --------------
        $this->travelTo($delivery->dispatch_at->copy()->addSecond());
        $driver->update(['location_updated_at' => now()]);
        app(DispatchService::class)->start($delivery->fresh());

        $this->assertSame(DeliveryStatus::Offering, $delivery->fresh()->status);
        Queue::assertPushed(ExpireDeliveryOffer::class);
        $offer = $delivery->offers()->firstOrFail();
        $this->assertSame($driver->id, $offer->driver_id);

        Sanctum::actingAs($driver->user, ['app:driver']);
        $this->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertOk();
        $this->assertSame(DeliveryStatus::Assigned, $delivery->fresh()->status);

        // ---- Kitchen marks ready; driver picks up with the order code -------
        Sanctum::actingAs($kitchen->owner, ['app:kitchen']);
        $this->postJson("/api/v1/kitchen/orders/{$order->id}/ready")->assertOk()->assertJsonPath('data.status', 'ready');

        Sanctum::actingAs($driver->user, ['app:driver']);
        $this->postJson("/api/v1/driver/jobs/{$delivery->id}/arrived-kitchen")->assertOk();
        $this->postJson("/api/v1/driver/jobs/{$delivery->id}/pickup", ['code' => '000000'])->assertUnprocessable();
        $this->postJson("/api/v1/driver/jobs/{$delivery->id}/pickup", ['code' => $order->pickup_code])
            ->assertOk()
            ->assertJsonPath('data.status', 'on_the_way');

        // ---- Delivered with the customer's PIN -------------------------------
        $this->postJson("/api/v1/driver/jobs/{$delivery->id}/deliver", ['pin' => $order->delivery_pin])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(0, $driver->fresh()->active_jobs);

        // ---- Ledger: balanced, kitchen earns the food, driver owes the rest --
        $this->assertEquals(0.0, round((float) LedgerEntry::sum('amount'), 2), 'ledger must balance');

        $kitchenWallet = Wallet::where('owner_type', 'kitchen')->where('owner_id', $kitchen->id)->where('type', WalletType::KitchenEarnings)->first();
        $this->assertEquals((float) $order->subtotal, (float) $kitchenWallet->balance);

        $owed = (float) $order->total - (float) $order->delivery_fee - (float) $order->tip;
        $this->assertEquals($owed, (float) $driver->fresh()->cash_in_hand);

        // Every step is in the status history
        $this->assertEquals(
            ['placed', 'accepted', 'preparing', 'ready', 'picked_up', 'on_the_way', 'delivered'],
            $order->statusHistory()->whereNull('event')->pluck('to_status')->all(),
        );

        // ---- Customer rates kitchen and driver -------------------------------
        Sanctum::actingAs($customer, ['app:customer']);
        $this->postJson("/api/v1/orders/{$order->id}/reviews", [
            'kitchen' => ['rating' => 5, 'taste' => 5],
            'driver' => ['rating' => 4],
        ])->assertCreated();

        $this->postJson("/api/v1/orders/{$order->id}/reviews", ['kitchen' => ['rating' => 1]])->assertUnprocessable();
        $this->assertSame(1, $kitchen->fresh()->rating_count);
    }

    public function test_driver_sees_orders_being_prepared_at_nearby_kitchens(): void
    {
        $customer = User::where('phone', '+96170000301')->first();
        $kitchen = Kitchen::where('slug', 'um-alis-kitchen')->firstOrFail();
        $driver = Driver::firstOrFail();
        $dish = $kitchen->dishes()->has('options')->with('options.values')->firstOrFail();

        Sanctum::actingAs($customer, ['app:customer']);
        $order = Order::findOrFail($this->postJson('/api/v1/orders', [
            'kitchen_id' => $kitchen->id,
            'fulfilment' => 'delivery',
            'address_id' => $customer->addresses()->first()->id,
            'items' => [['dish_id' => $dish->id, 'quantity' => 2, 'option_value_ids' => [$dish->options->firstWhere('type', 'single')->values->first()->id]]],
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id'));

        // Not listed until the kitchen accepts
        $driver->update(['lat' => $kitchen->lat, 'lng' => $kitchen->lng]);
        Sanctum::actingAs($driver->user, ['app:driver']);
        $this->getJson('/api/v1/driver/upcoming')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($kitchen->owner, ['app:kitchen']);
        $this->postJson("/api/v1/kitchen/orders/{$order->id}/accept", ['prep_minutes' => 20])->assertOk();

        // Nearby driver sees it, with the kitchen location but not the customer's address
        Sanctum::actingAs($driver->user, ['app:driver']);
        $row = $this->getJson('/api/v1/driver/upcoming')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_id', $order->id)
            ->assertJsonPath('data.0.status', 'preparing')
            ->assertJsonPath('data.0.items_count', 2)
            ->json('data.0');
        $this->assertSame((float) $kitchen->lat, (float) $row['kitchen']['lat']);
        $this->assertArrayNotHasKey('address', $row);
        $this->assertLessThan(0.1, $row['distance_km']);

        // A driver far away (Tripoli) does not
        $driver->update(['lat' => 34.4367, 'lng' => 35.8497]);
        Sanctum::actingAs($driver->user->fresh(), ['app:driver']);
        $this->getJson('/api/v1/driver/upcoming')->assertOk()->assertJsonCount(0, 'data');

        // Once a driver is assigned it leaves the list
        $driver->update(['lat' => $kitchen->lat, 'lng' => $kitchen->lng]);
        $order->delivery->update(['driver_id' => $driver->id, 'status' => DeliveryStatus::Assigned]);
        Sanctum::actingAs($driver->user->fresh(), ['app:driver']);
        $this->getJson('/api/v1/driver/upcoming')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_customer_can_cancel_only_before_the_kitchen_accepts(): void
    {
        $customer = User::where('phone', '+96170000301')->first();
        $kitchen = Kitchen::where('slug', 'um-alis-kitchen')->firstOrFail();
        $dish = $kitchen->dishes()->where('is_main', false)->first();

        Sanctum::actingAs($customer, ['app:customer']);

        $id = $this->postJson('/api/v1/orders', [
            'kitchen_id' => $kitchen->id,
            'fulfilment' => 'pickup',
            'items' => [['dish_id' => $dish->id, 'quantity' => 2]],
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/orders/{$id}/cancel", ['reason' => 'Changed my mind'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Capacity is released
        $this->assertSame(0, (int) $dish->availability()->sum('reserved'));
    }

    public function test_order_rules_are_enforced(): void
    {
        $customer = User::where('phone', '+96170000301')->first();
        $um = Kitchen::where('slug', 'um-alis-kitchen')->firstOrFail();
        $other = Kitchen::where('id', '!=', $um->id)->firstOrFail();

        Sanctum::actingAs($customer, ['app:customer']);

        // Items from two kitchens
        $this->postJson('/api/v1/orders/quote', [
            'kitchen_id' => $um->id,
            'fulfilment' => 'pickup',
            'items' => [
                ['dish_id' => $um->dishes()->first()->id, 'quantity' => 1],
                ['dish_id' => $other->dishes()->first()->id, 'quantity' => 1],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.1.dish_id');

        // More portions than today's capacity
        $dish = $um->dishes()->where('is_main', false)->first();
        $this->postJson('/api/v1/orders/quote', [
            'kitchen_id' => $um->id,
            'fulfilment' => 'pickup',
            'items' => [['dish_id' => $dish->id, 'quantity' => 16]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');

        // A kitchen token cannot reach customer endpoints
        Sanctum::actingAs($um->owner, ['app:kitchen']);
        $this->getJson('/api/v1/orders')->assertForbidden();
    }

    public function test_otp_login_issues_tokens_and_refresh_rotates_them(): void
    {
        config(['menbaytak.otp.dev_fixed_code' => null]);
        app()->forgetInstance(OtpService::class);

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '+96171111111'])->assertOk()->assertJsonPath('is_new_user', true);

        // Replace the stored hash with a known code
        OtpCode::latest('id')->first()->update(['code_hash' => bcrypt('654321')]);

        $device = ['app' => 'customer', 'device_id' => 'test-device', 'platform' => 'android', 'phone' => '+96171111111'];

        $this->postJson('/api/v1/auth/otp/verify', $device + ['code' => '111111'])->assertUnprocessable();

        $login = $this->postJson('/api/v1/auth/otp/verify', $device + ['code' => '654321', 'name' => 'Lina'])
            ->assertOk()
            ->assertJsonStructure(['access_token', 'refresh_token', 'expires_in', 'user' => ['id', 'name']])
            ->json();

        $refreshed = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $login['refresh_token'], 'device_id' => 'test-device'])
            ->assertOk()->json();

        $this->assertNotSame($login['refresh_token'], $refreshed['refresh_token']);

        // The old refresh token is single-use
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $login['refresh_token'], 'device_id' => 'test-device'])->assertUnauthorized();
    }
}
