<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\WalletType;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\Dish;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Kitchen;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Business\BusinessBilling;
use App\Services\Dispatch\DispatchService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * B2B buying: a restaurant group orders for a branch at contract prices, on credit, with tax;
 * the delivered order is invoiced and later paid, and the statement reflects every step.
 */
class BusinessOrderTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $buyer;

    protected Kitchen $kitchen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        Queue::fake();
        $this->travelTo(now()->setTime(13, 0));

        $this->company = Company::where('name', 'Beit Beirut Restaurants')->firstOrFail();
        $this->buyer = User::where('phone', '+96170000401')->firstOrFail();
        $this->kitchen = Kitchen::where('slug', 'um-alis-kitchen')->firstOrFail();
    }

    public function test_business_credit_order_is_priced_taxed_invoiced_and_paid(): void
    {
        config(['menbaytak.tax.rate' => 11]);

        $branch = $this->company->branches()->where('name', 'Hamra branch')->firstOrFail();
        $dish = $this->company->priceList->items()->with('dish.options.values')->firstOrFail()->dish;
        $dish->update(['daily_capacity' => null]); // wholesale quantities

        Sanctum::actingAs($this->buyer, ['app:customer']);

        // ---- The buyer sees the account, credit and contract prices ---------
        $this->getJson('/api/v1/business')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->company->id)
            ->assertJsonPath('data.0.my_role', 'owner')
            ->assertJsonPath('data.0.credit.available', 500)
            ->assertJsonCount(2, 'data.0.branches');

        $prices = $this->getJson("/api/v1/business/{$this->company->id}/prices?kitchen_id={$this->kitchen->id}")->assertOk()->json('data.prices');
        $this->assertEquals(round((float) $dish->price * 0.9, 2), $prices[$dish->id]['price']);
        $this->assertCount(2, $prices[$dish->id]['tiers']);

        // ---- Quote: contract price, quantity tier, tax ----------------------
        $cart = [
            'kitchen_id' => $this->kitchen->id,
            'fulfilment' => 'delivery',
            'branch_id' => $branch->id,
            'items' => [$this->line($dish, 2)],
        ];

        $quote = $this->postJson('/api/v1/orders/quote', $cart)->assertOk()->json('data');
        $options = $this->optionsPrice($dish);
        $unit = round((float) $dish->price * 0.9, 2);
        $this->assertEquals($unit, $quote['items'][0]['unit_price']);
        $this->assertEquals(round(($unit + $options) * 2, 2), $quote['subtotal']);
        $this->assertEquals(round(($quote['subtotal'] + $quote['delivery_fee']) * 0.11, 2), $quote['tax']);
        $this->assertEquals(round($quote['subtotal'] + $quote['delivery_fee'] + $quote['tax'], 2), $quote['total']);
        $this->assertSame('Restaurants — standard', $quote['price_list']);

        $bulk = $this->postJson('/api/v1/orders/quote', ['items' => [$this->line($dish, 20)]] + $cart)->assertOk()->json('data');
        $this->assertEquals(round((float) $dish->price * 0.8, 2), $bulk['items'][0]['unit_price'], '20+ tier applies');

        // ---- Place on credit ------------------------------------------------
        $placed = $this->postJson('/api/v1/orders', $cart + ['payment_method' => 'credit', 'po_number' => 'PO-7781'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'placed')
            ->assertJsonPath('data.payment_method', 'credit')
            ->assertJsonPath('data.business.branch', 'Hamra branch')
            ->assertJsonPath('data.business.po_number', 'PO-7781')
            ->json('data');

        $order = Order::findOrFail($placed['id']);
        $this->assertSame($this->company->id, $order->company_id);
        $this->assertSame('Hamra branch', $order->address_snapshot['label']);
        $this->assertEquals($quote['total'], (float) $order->total);
        $this->assertEquals(0.0, (float) $order->delivery->cash_to_collect, 'nothing to collect at the door');

        // Credit is reserved while the order is open
        $this->assertEquals(round(500 - (float) $order->total, 2), $this->company->fresh()->availableCredit());

        // ---- Deliver it -----------------------------------------------------
        $this->deliver($order);
        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status, 'unpaid until the invoice is settled');

        // ---- Ledger: balanced; the business owes the total; tax is payable ---
        $this->assertEquals(0.0, round((float) LedgerEntry::sum('amount'), 2), 'ledger must balance');
        $this->assertEquals((float) $order->total, $this->company->fresh()->balanceOwed());
        $this->assertEquals((float) $order->tax, (float) Wallet::where('type', WalletType::TaxPayable)->value('balance'));
        $kitchenWallet = Wallet::where('owner_type', 'kitchen')->where('owner_id', $this->kitchen->id)->where('type', WalletType::KitchenEarnings)->first();
        $this->assertEquals((float) $order->subtotal, (float) $kitchenWallet->balance);

        // ---- Invoice ----------------------------------------------------------
        $invoice = $order->invoice;
        $this->assertNotNull($invoice);
        $this->assertSame('open', $invoice->status);
        $this->assertEquals((float) $order->total, (float) $invoice->total);
        $this->assertEquals((float) $order->tax, (float) $invoice->tax);
        $this->assertTrue($invoice->due_at->isSameDay(now()->addDays(30)));

        Sanctum::actingAs($this->buyer, ['app:customer']);
        $this->getJson("/api/v1/business/{$this->company->id}/invoices")->assertOk()->assertJsonPath('data.0.number', $invoice->number);
        $this->getJson("/api/v1/business/{$this->company->id}/invoices/{$invoice->id}")->assertOk()->assertJsonPath('data.company.tax_number', '1234567-601');

        // ---- Payments: part, then the rest -----------------------------------
        $billing = app(BusinessBilling::class);
        $half = round((float) $invoice->total / 2, 2);
        $billing->recordPayment($this->company, $half, PaymentMethod::BankTransfer, 'TRX-1', null);

        $invoice->refresh();
        $this->assertSame('open', $invoice->status);
        $this->assertEquals($half, (float) $invoice->amount_paid);

        $billing->recordPayment($this->company, $invoice->balanceDue(), PaymentMethod::Cash, null, null);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertEquals(0.0, $this->company->fresh()->balanceOwed());
        $this->assertEquals(0.0, round((float) LedgerEntry::sum('amount'), 2), 'ledger still balances');

        // ---- Statement --------------------------------------------------------
        $statement = $this->getJson("/api/v1/business/{$this->company->id}/statement")->assertOk()->json('data');
        $this->assertEquals(0, $statement['opening_balance']);
        $this->assertEquals(0, $statement['closing_balance']);
        $this->assertCount(3, $statement['entries']); // invoiced, part payment, final payment
        $this->assertEquals((float) $order->total, $statement['entries'][0]['debit']);

        // ---- The business orders list shows it --------------------------------
        $this->getJson("/api/v1/business/{$this->company->id}/orders")->assertOk()->assertJsonPath('data.0.id', $order->id);

        // A colleague sees the order; a viewer can look but not reorder; an outsider cannot see it
        $colleague = User::create(['name' => 'Lina', 'phone' => '+96170000498', 'phone_verified_at' => now()]);
        $member = $this->company->memberships()->create(['user_id' => $colleague->id, 'role' => CompanyRole::Buyer]);
        Sanctum::actingAs($colleague, ['app:customer']);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.business.invoice.number', $invoice->number);
        $this->getJson("/api/v1/orders/{$order->id}/reorder")->assertOk();
        $member->update(['role' => CompanyRole::Viewer]);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk();
        $this->getJson("/api/v1/orders/{$order->id}/reorder")->assertNotFound();
        Sanctum::actingAs(User::where('phone', '+96170000301')->first(), ['app:customer']);
        $this->getJson("/api/v1/orders/{$order->id}")->assertNotFound();
    }

    public function test_credit_limit_and_overdue_invoices_block_credit_orders(): void
    {
        $branch = $this->company->branches()->firstOrFail();
        $dish = $this->company->priceList->items()->firstOrFail()->dish;
        $cart = [
            'kitchen_id' => $this->kitchen->id,
            'fulfilment' => 'delivery',
            'branch_id' => $branch->id,
            'items' => [$this->line($dish, 2)],
            'payment_method' => 'credit',
        ];

        Sanctum::actingAs($this->buyer, ['app:customer']);

        $this->company->update(['credit_limit' => 1]);
        $this->postJson('/api/v1/orders', $cart)->assertUnprocessable()->assertJsonValidationErrors('payment_method');

        // No credit at all: credit is not offered, cash still works
        $this->company->update(['credit_limit' => 0]);
        $this->postJson('/api/v1/orders', $cart)->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->postJson('/api/v1/orders', ['payment_method' => 'cash'] + $cart)->assertCreated();

        // Plenty of credit but an overdue invoice
        $this->company->update(['credit_limit' => 1000]);
        Invoice::create([
            'number' => 'INV-OLD-1', 'type' => 'order', 'billable_type' => 'company', 'billable_id' => $this->company->id,
            'status' => 'open', 'subtotal' => 10, 'total' => 10, 'due_at' => now()->subDay(),
        ]);
        $this->postJson('/api/v1/orders', $cart)->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    }

    public function test_only_members_with_ordering_rights_can_order_for_a_branch(): void
    {
        $branch = $this->company->branches()->where('name', 'Hamra branch')->firstOrFail();
        $other = $this->company->branches()->where('name', 'Verdun branch')->firstOrFail();
        $dish = $this->company->priceList->items()->firstOrFail()->dish;
        $cart = fn ($branchId) => [
            'kitchen_id' => $this->kitchen->id,
            'fulfilment' => 'delivery',
            'branch_id' => $branchId,
            'items' => [$this->line($dish, 1)],
        ];

        // An outsider (ordinary customer)
        Sanctum::actingAs(User::where('phone', '+96170000301')->first(), ['app:customer']);
        $this->postJson('/api/v1/orders/quote', $cart($branch->id))->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->getJson("/api/v1/business/{$this->company->id}")->assertNotFound();

        // A buyer limited to Verdun cannot order for Hamra
        $staff = User::create(['name' => 'Lina', 'phone' => '+96170000499', 'phone_verified_at' => now()]);
        $member = $this->company->memberships()->create(['user_id' => $staff->id, 'role' => CompanyRole::Buyer, 'branch_id' => $other->id]);
        Sanctum::actingAs($staff, ['app:customer']);
        $this->postJson('/api/v1/orders/quote', $cart($branch->id))->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->getJson('/api/v1/business')->assertOk()->assertJsonCount(1, 'data.0.branches');

        // A viewer cannot order at all
        $member->update(['role' => CompanyRole::Viewer, 'branch_id' => null]);
        $this->postJson('/api/v1/orders/quote', $cart($branch->id))->assertUnprocessable()->assertJsonValidationErrors('branch_id');

        // A suspended account cannot order
        $member->update(['role' => CompanyRole::Buyer]);
        $this->postJson('/api/v1/orders/quote', $cart($branch->id))->assertOk();
        $this->company->update(['status' => CompanyStatus::Suspended]);
        $this->postJson('/api/v1/orders/quote', $cart($branch->id))->assertUnprocessable();
    }

    public function test_a_business_registers_and_its_owner_manages_branches_and_people(): void
    {
        $owner = User::where('phone', '+96170000301')->first();
        Sanctum::actingAs($owner, ['app:customer']);

        $id = $this->postJson('/api/v1/business', [
            'name' => 'Fresh Mart',
            'type' => 'supermarket',
            'tax_number' => '998877',
            'branch' => ['name' => 'Main store', 'area' => 'Hamra', 'lat' => 33.8975, 'lng' => 35.4805],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.my_role', 'owner')
            ->assertJsonPath('data.can_order', false)
            ->json('data.id');

        $this->postJson("/api/v1/business/{$id}/branches", ['name' => 'Second store', 'lat' => 33.89, 'lng' => 35.49])->assertCreated();

        $this->postJson("/api/v1/business/{$id}/members", ['phone' => '+96179999999', 'role' => 'buyer'])->assertUnprocessable();
        $this->postJson("/api/v1/business/{$id}/members", ['phone' => '+96170000401', 'role' => 'buyer'])->assertCreated();

        $members = $this->getJson("/api/v1/business/{$id}/members")->assertOk()->json('data');
        $this->assertCount(2, $members);

        // The only owner cannot step down
        $self = collect($members)->firstWhere('phone', $owner->phone);
        $this->putJson("/api/v1/business/{$id}/members/{$self['id']}", ['role' => 'buyer'])->assertUnprocessable();

        // A buyer cannot manage the account
        Sanctum::actingAs($this->buyer, ['app:customer']);
        $this->postJson("/api/v1/business/{$id}/branches", ['name' => 'X', 'lat' => 33.89, 'lng' => 35.49])->assertForbidden();
    }

    // ---- Helpers ----------------------------------------------------------

    /** A cart line with the dish's required options filled in. */
    protected function line(Dish $dish, int $qty): array
    {
        return ['dish_id' => $dish->id, 'quantity' => $qty, 'option_value_ids' => $this->requiredOptions($dish)->pluck('id')->all()];
    }

    protected function requiredOptions(Dish $dish)
    {
        $dish->loadMissing('options.values');

        return $dish->options->filter->is_required
            ->flatMap(fn ($o) => $o->values->where('is_available', true)->take(max(1, $o->min_select)));
    }

    protected function optionsPrice(Dish $dish): float
    {
        return round($this->requiredOptions($dish)->sum(fn ($v) => (float) $v->price), 2);
    }

    /** Kitchen accepts → driver dispatched → ready → picked up → delivered with the PIN. */
    protected function deliver(Order $order): void
    {
        $driver = Driver::firstOrFail();

        Sanctum::actingAs($this->kitchen->owner, ['app:kitchen']);
        $this->postJson("/api/v1/kitchen/orders/{$order->id}/accept", ['prep_minutes' => 20])->assertOk();

        $delivery = Delivery::where('order_id', $order->id)->firstOrFail();
        $this->travelTo($delivery->dispatch_at->copy()->addSecond());
        $driver->update(['location_updated_at' => now()]);
        app(DispatchService::class)->start($delivery->fresh());

        Sanctum::actingAs($driver->user, ['app:driver']);
        $this->postJson("/api/v1/driver/offers/{$delivery->offers()->firstOrFail()->id}/accept")->assertOk();

        Sanctum::actingAs($this->kitchen->owner, ['app:kitchen']);
        $this->postJson("/api/v1/kitchen/orders/{$order->id}/ready")->assertOk();

        Sanctum::actingAs($driver->user, ['app:driver']);
        $this->postJson("/api/v1/driver/jobs/{$delivery->id}/pickup", ['code' => $order->pickup_code])->assertOk();
        $this->postJson("/api/v1/driver/jobs/{$delivery->id}/deliver", ['pin' => $order->delivery_pin])->assertOk();
    }
}
