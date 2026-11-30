<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->morphs('subscriber'); // kitchen | driver
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 20)->default('trialing')->index(); // trialing|active|past_due|grace|suspended|cancelled|expired
            $table->decimal('price', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable()->index();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->foreignId('scheduled_plan_id')->nullable()->constrained('plans')->nullOnDelete(); // downgrade at renewal
            $table->timestamp('last_reminder_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->morphs('billable'); // kitchen | driver
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('open'); // draft | open | paid | void
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('tax', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->json('lines')->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->morphs('payable'); // order | invoice
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 20); // cash | whish | card | wallet | omt | bank_transfer | manual
            $table->string('provider', 30)->nullable();
            $table->string('provider_reference')->nullable()->index();
            $table->string('status', 20)->default('pending'); // pending | succeeded | failed | cancelled | refunded
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->json('provider_payload')->nullable();
            $table->string('failure_reason')->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete(); // manual records
            $table->string('receipt_number', 30)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // One wallet per (owner, type). Platform system accounts have no owner.
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('owner'); // user | kitchen | driver | null (platform)
            $table->string('type', 40); // customer_credit|kitchen_earnings|driver_earnings|driver_cash|platform_revenue|platform_clearing|platform_promotions|gateway_whish|gateway_card|tips
            $table->string('currency', 3)->default('USD');
            $table->decimal('balance', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'type', 'currency']);
        });

        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 40); // order_paid|order_delivered|refund|payout|subscription|cash_settlement|adjustment|tip
            $table->nullableMorphs('reference');
            $table->string('description')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // Balanced lines: SUM(amount) per transaction = 0. Positive = credit to wallet.
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ledger_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->decimal('balance_after', 12, 2);
            $table->string('memo')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['wallet_id', 'created_at']);
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->morphs('payee'); // kitchen | driver
            $table->foreignId('wallet_id')->constrained();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->string('method', 20); // whish | bank_transfer | cash | omt
            $table->string('status', 20)->default('pending'); // pending | processing | paid | failed | cancelled
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('reference')->nullable();
            $table->json('destination')->nullable();
            $table->foreignId('processed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ticket_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('destination', 20)->default('wallet'); // wallet | original
            $table->string('funded_by', 20)->default('platform'); // platform | kitchen | driver
            $table->string('reason');
            $table->string('status', 20)->default('pending'); // pending | approved | processed | rejected
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['refunds', 'payouts', 'ledger_entries', 'ledger_transactions', 'wallets', 'payments', 'invoices', 'subscriptions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
