<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 20); // kitchen | driver
            $table->string('slug')->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->string('interval', 10)->default('month'); // week | month | year
            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('grace_days')->default(5);
            // Feature limits: max_dishes, helper_accounts, promotions, coupons, scheduled_orders,
            // catering, featured_placement, advanced_analytics, full_reports
            $table->json('features')->nullable();
            $table->decimal('commission_rate', 5, 2)->default(0); // % per order, off at launch
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // verified, kitchen_inspected, background_checked, top_rated, fast_preparer
            $table->string('audience', 20)->default('kitchen');
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('color', 9)->default('#15803D');
            $table->boolean('is_automatic')->default(false);
            $table->timestamps();
        });

        Schema::create('badgeables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->morphs('badgeable');
            $table->foreignId('granted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['badge_id', 'badgeable_type', 'badgeable_id']);
        });

        Schema::create('kitchens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');
            $table->string('slug')->unique();
            $table->json('story')->nullable();
            $table->string('logo')->nullable();
            $table->string('cover')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('area')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->json('social_links')->nullable();

            $table->string('status', 20)->default('draft')->index(); // draft|pending|approved|rejected|suspended
            $table->string('status_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();

            // Operations
            $table->boolean('is_paused')->default(false);
            $table->timestamp('paused_until')->nullable();
            $table->string('pause_reason')->nullable();
            $table->date('vacation_from')->nullable();
            $table->date('vacation_to')->nullable();
            $table->time('order_cutoff_time')->nullable();
            $table->unsignedSmallInteger('default_prep_minutes')->default(45);
            $table->unsignedSmallInteger('accept_timeout_seconds')->nullable();

            // Delivery options
            $table->boolean('offers_platform_delivery')->default(true);
            $table->boolean('offers_own_delivery')->default(false);
            $table->boolean('offers_pickup')->default(true);
            $table->decimal('own_delivery_fee', 8, 2)->nullable();
            $table->decimal('delivery_radius_km', 5, 2)->default(5);
            $table->decimal('min_order', 8, 2)->default(0);

            // Trust & food safety
            $table->timestamp('food_safety_pledge_at')->nullable();
            $table->json('hygiene_checklist')->nullable();
            $table->timestamp('inspected_at')->nullable();

            // Cached aggregates
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedSmallInteger('avg_prep_minutes')->nullable();

            $table->boolean('is_featured')->default(false)->index();
            $table->timestamp('featured_until')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['lat', 'lng']);
        });

        Schema::create('kitchen_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitchen_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 = Sunday
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestamps();

            $table->unique(['kitchen_id', 'day_of_week']);
        });

        Schema::create('kitchen_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitchen_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40); // national_id_front, national_id_back, passport, selfie, kitchen_photo, health_certificate, pledge
            $table->string('disk', 20)->default('kyc');
            $table->string('path');
            $table->string('status', 20)->default('pending');
            $table->string('review_note')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('kitchen_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitchen_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('helper'); // owner | helper
            $table->json('permissions')->nullable(); // orders, menu, gallery, promotions, reports
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['kitchen_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_staff');
        Schema::dropIfExists('kitchen_documents');
        Schema::dropIfExists('kitchen_hours');
        Schema::dropIfExists('kitchens');
        Schema::dropIfExists('badgeables');
        Schema::dropIfExists('badges');
        Schema::dropIfExists('plans');
    }
};
