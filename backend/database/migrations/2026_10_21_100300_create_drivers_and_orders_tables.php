<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date_of_birth')->nullable();
            $table->string('national_id_number', 50)->nullable()->unique();
            $table->date('id_expires_at')->nullable();
            $table->date('licence_expires_at')->nullable();

            $table->string('status', 20)->default('onboarding')->index(); // onboarding|pending_review|approved|rejected|suspended
            $table->string('status_reason')->nullable();
            $table->string('kyc_status', 20)->default('not_started'); // not_started|pending|passed|failed|manual_review
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('code_of_conduct_accepted_at')->nullable();
            $table->boolean('background_checked')->default(false);

            // Live state
            $table->boolean('is_online')->default(false)->index();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->timestamp('location_updated_at')->nullable();
            $table->timestamp('last_selfie_check_at')->nullable();
            $table->unsignedTinyInteger('active_jobs')->default(0);

            // Money
            $table->decimal('cash_in_hand', 10, 2)->default(0);
            $table->decimal('cash_limit', 10, 2)->nullable(); // null = zone default
            $table->boolean('can_pay_kitchen_at_pickup')->default(false);

            // Performance (cached)
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->decimal('acceptance_rate', 5, 2)->default(100);
            $table->decimal('completion_rate', 5, 2)->default(100);
            $table->unsignedInteger('deliveries_count')->default(0);
            $table->unsignedTinyInteger('warnings_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_online', 'lat', 'lng']);
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // motorcycle | car | bicycle
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->string('color', 30)->nullable();
            $table->string('plate_number', 20)->nullable();
            $table->string('photo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('driver_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40); // national_id_front|national_id_back|passport|selfie|driving_licence|vehicle_photo|criminal_record
            $table->string('disk', 20)->default('kyc');
            $table->string('path');
            $table->json('extracted')->nullable(); // OCR data from KYC provider
            $table->string('status', 20)->default('pending');
            $table->string('review_note')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('kyc_checks', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject'); // driver | kitchen
            $table->string('provider', 20); // manual | sumsub | veriff
            $table->string('type', 30)->default('onboarding'); // onboarding | selfie_recheck
            $table->string('external_id')->nullable()->index();
            $table->string('status', 20)->default('pending'); // pending | passed | failed | manual_review
            $table->decimal('face_match_score', 5, 2)->nullable();
            $table->boolean('liveness_passed')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kitchen_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable(); // saved carts
            $table->boolean('is_saved')->default(false);
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dish_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->json('option_value_ids')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('audience', 20)->default('customer'); // customer | kitchen_plan | driver_plan
            $table->foreignId('kitchen_id')->nullable()->constrained()->cascadeOnDelete(); // kitchen-issued coupon
            $table->json('description')->nullable();
            $table->string('type', 20); // percent | fixed | free_delivery
            $table->decimal('value', 10, 2)->default(0);
            $table->decimal('max_discount', 10, 2)->nullable();
            $table->decimal('min_order', 10, 2)->default(0);
            $table->string('funded_by', 20)->default('platform'); // platform | kitchen | shared
            $table->decimal('kitchen_share_percent', 5, 2)->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedSmallInteger('per_user_limit')->default(1);
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('first_order_only')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitchen_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dish_id')->nullable()->constrained()->cascadeOnDelete(); // null = whole menu
            $table->json('title')->nullable();
            $table->string('type', 20); // percent | fixed | free_delivery | combo
            $table->decimal('value', 10, 2)->default(0);
            $table->json('combo_dish_ids')->nullable();
            $table->decimal('combo_price', 10, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('customer_id')->constrained('users');
            $table->foreignId('kitchen_id')->constrained();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();

            $table->string('status', 30)->default('placed')->index();
            $table->string('fulfilment', 20)->default('delivery'); // delivery | pickup
            $table->string('delivery_by', 20)->nullable(); // platform | kitchen
            $table->timestamp('scheduled_for')->nullable()->index();
            $table->boolean('leave_at_door')->default(false);

            // Address snapshot
            $table->foreignId('address_id')->nullable()->constrained()->nullOnDelete();
            $table->json('address_snapshot')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('distance_km', 6, 2)->nullable();

            // Money (in currency below; rate stored for LBP display)
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->string('discount_funded_by', 20)->nullable();
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('tip', 10, 2)->default(0);
            $table->decimal('platform_commission', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();

            $table->string('payment_method', 20)->default('cash'); // cash | whish | card | wallet
            $table->string('payment_status', 20)->default('pending'); // pending | paid | failed | refunded | partially_refunded

            $table->text('notes')->nullable();
            $table->string('pickup_code', 6);
            $table->string('delivery_pin', 4);

            // Timeline
            $table->unsignedSmallInteger('prep_minutes')->nullable();
            $table->timestamp('accept_deadline_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('estimated_ready_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable(); // customer | kitchen | system | admin
            $table->string('cancel_reason')->nullable();
            $table->timestamp('estimated_delivery_at')->nullable();

            $table->string('source', 20)->default('app'); // app | web | whatsapp | admin
            $table->timestamps();

            $table->index(['kitchen_id', 'status']);
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dish_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name'); // snapshot
            $table->decimal('unit_price', 10, 2);
            $table->decimal('options_price', 10, 2)->default(0);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('line_total', 10, 2);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_item_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_value_id')->nullable()->constrained()->nullOnDelete();
            $table->json('option_name');
            $table->json('value_name');
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('event', 40)->nullable(); // driver_assigned, driver_arrived_kitchen, ...
            $table->string('actor_type', 20)->nullable(); // customer | kitchen | driver | admin | system
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 30)->default('pending')->index(); // pending|offering|broadcast|needs_admin|assigned|at_kitchen|picked_up|at_customer|delivered|failed|cancelled
            $table->unsignedTinyInteger('dispatch_round')->default(0);
            $table->timestamp('dispatch_at')->nullable()->index(); // when to start offering (timed to prep)
            $table->decimal('fee', 10, 2)->default(0);
            $table->json('fee_breakdown')->nullable();
            $table->decimal('distance_km', 6, 2)->nullable();
            $table->decimal('cash_to_collect', 10, 2)->default(0);
            $table->boolean('pay_kitchen_at_pickup')->default(false);
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('arrived_kitchen_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('arrived_customer_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('proof_photo')->nullable();
            $table->string('failure_reason')->nullable();
            $table->foreignId('assigned_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('delivery_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending | accepted | declined | expired | withdrawn
            $table->boolean('is_broadcast')->default(false);
            $table->decimal('score', 8, 4)->nullable();
            $table->decimal('distance_to_kitchen_km', 6, 2)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'status']);
        });

        // High-write table; pruned after 90 days except for disputed orders
        Schema::create('driver_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->decimal('heading', 5, 2)->nullable();
            $table->decimal('speed', 6, 2)->nullable();
            $table->decimal('accuracy', 6, 2)->nullable();
            $table->timestamp('recorded_at')->index();

            $table->index(['delivery_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        foreach (['driver_locations', 'delivery_offers', 'deliveries', 'coupon_redemptions', 'order_status_history',
            'order_item_options', 'order_items', 'orders', 'promotions', 'coupons', 'cart_items', 'carts',
            'kyc_checks', 'driver_documents', 'vehicles', 'drivers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
