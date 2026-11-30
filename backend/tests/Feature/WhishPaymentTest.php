<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\Kitchen;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Online orders reach the kitchen only after Whish confirms the payment. */
class WhishPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        Queue::fake();
        $this->travelTo(now()->setTime(13, 0));

        FeatureFlag::where('key', 'whish_payments')->update(['enabled' => true]);
        cache()->forget('feature_flags');

        config([
            'services.whish.base_url' => 'https://whish.test/api',
            'services.whish.channel' => '10',
            'services.whish.secret' => 'test-secret',
            'services.whish.website_url' => 'menbaytak.test',
        ]);
    }

    protected function placeWhishOrder(): Order
    {
        $customer = User::where('phone', '+96170000301')->first();
        $kitchen = Kitchen::where('slug', 'um-alis-kitchen')->first();
        $dish = $kitchen->dishes()->doesntHave('options')->first();

        Sanctum::actingAs($customer, ['app:customer']);

        $res = $this->postJson('/api/v1/orders', [
            'kitchen_id' => $kitchen->id,
            'fulfilment' => 'pickup',
            'items' => [['dish_id' => $dish->id, 'quantity' => 2]],
            'payment_method' => 'whish',
            'return_url' => 'https://evil.example/steal',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('payment_url', 'https://whish.test/pay/abc');

        // Open redirects are refused: the return URL falls back to our own site
        Http::assertSent(fn ($r) => str_contains($r->url(), '/payment/whish')
            && ! str_contains($r['successRedirectUrl'], 'evil.example')
            && $r->header('secret')[0] === 'test-secret');

        return Order::findOrFail($res->json('data.id'));
    }

    public function test_paid_order_is_released_to_the_kitchen(): void
    {
        Http::fake([
            '*/payment/whish' => Http::response(['status' => true, 'data' => ['collectUrl' => 'https://whish.test/pay/abc']]),
            '*/payment/collect/status' => Http::response(['status' => true, 'data' => ['collectStatus' => 'success']]),
        ]);

        $order = $this->placeWhishOrder();
        $payment = $order->payments()->firstOrFail();

        // Kitchen does not see unpaid orders
        Sanctum::actingAs($order->kitchen->owner, ['app:kitchen']);
        $this->getJson('/api/v1/kitchen/orders/board')->assertJsonCount(0, 'data.new');

        // Whish calls back (the query string is not trusted; the status API is)
        $this->getJson("/api/v1/payments/whish/{$payment->uuid}/callback?result=failure")
            ->assertOk()
            ->assertJsonPath('status', 'succeeded');

        $order->refresh();
        $this->assertSame('placed', $order->status->value);
        $this->assertSame('paid', $order->payment_status->value);
        $this->getJson('/api/v1/kitchen/orders/board')->assertJsonCount(1, 'data.new');

        // Money sits in clearing until delivery; the ledger balances
        $this->assertEquals(0.0, round((float) LedgerEntry::sum('amount'), 2));

        // Calling back again is harmless
        $this->getJson("/api/v1/payments/whish/{$payment->uuid}/callback")->assertJsonPath('status', 'succeeded');
        $this->assertSame(2, LedgerEntry::count());
    }

    public function test_failed_payment_cancels_the_order(): void
    {
        Http::fake([
            '*/payment/whish' => Http::response(['status' => true, 'data' => ['collectUrl' => 'https://whish.test/pay/abc']]),
            '*/payment/collect/status' => Http::response(['status' => true, 'data' => ['collectStatus' => 'failed']]),
        ]);

        $order = $this->placeWhishOrder();

        $this->postJson("/api/v1/orders/{$order->id}/payment/check")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, (int) $order->items()->first()->dish->availability()->sum('reserved'));
    }

    public function test_whish_is_refused_while_switched_off(): void
    {
        FeatureFlag::where('key', 'whish_payments')->update(['enabled' => false]);
        cache()->forget('feature_flags');

        $customer = User::where('phone', '+96170000301')->first();
        $kitchen = Kitchen::where('slug', 'um-alis-kitchen')->first();
        Sanctum::actingAs($customer, ['app:customer']);

        $this->postJson('/api/v1/orders', [
            'kitchen_id' => $kitchen->id,
            'fulfilment' => 'pickup',
            'items' => [['dish_id' => $kitchen->dishes()->doesntHave('options')->value('id'), 'quantity' => 2]],
            'payment_method' => 'whish',
        ])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    }
}
