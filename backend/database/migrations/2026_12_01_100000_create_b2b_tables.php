<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B2B buying: business accounts (supermarkets, restaurants, cloud kitchens) with branches and
 * members, customer price lists, credit terms, tax on orders and per-order invoices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('currency', 3)->default('USD');
            // Applied to items that have no explicit price on the list (0 = list price only)
            $table->decimal('default_discount_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Contract prices, optionally tiered by quantity (best tier with min_quantity <= qty wins)
        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dish_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_quantity')->default(1);
            $table->decimal('price', 10, 2);
            $table->timestamps();

            $table->unique(['price_list_id', 'dish_id', 'min_quantity']);
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('type', 20)->default('restaurant'); // supermarket | restaurant | cloud_kitchen | other
            $table->string('tax_number', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | active | suspended
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('credit_limit', 12, 2)->default(0); // 0 = no credit, pay per order
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->boolean('tax_exempt')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('company_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('area')->nullable();
            $table->string('street')->nullable();
            $table->string('building')->nullable();
            $table->string('floor', 20)->nullable();
            $table->text('directions')->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('buyer'); // owner | buyer | viewer
            // Restrict the member to one branch (null = every branch)
            $table->foreignId('branch_id')->nullable()->constrained('company_branches')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('company_id')->constrained('company_branches')->nullOnDelete();
            $table->foreignId('price_list_id')->nullable()->after('coupon_id')->constrained()->nullOnDelete();
            $table->decimal('tax_rate', 5, 2)->default(0)->after('tip');
            $table->decimal('tax', 10, 2)->default(0)->after('tax_rate');
            $table->string('po_number', 50)->nullable()->after('notes'); // buyer's purchase-order reference

            $table->index(['company_id', 'created_at']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('type', 20)->default('subscription')->after('number'); // subscription | order
            $table->foreignId('order_id')->nullable()->after('subscription_id')->constrained()->nullOnDelete();
            $table->decimal('amount_paid', 10, 2)->default(0)->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn(['type', 'amount_paid']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'created_at']);
            $table->dropConstrainedForeignId('company_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('price_list_id');
            $table->dropColumn(['tax_rate', 'tax', 'po_number']);
        });

        foreach (['company_members', 'company_branches', 'companies', 'price_list_items', 'price_lists'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
