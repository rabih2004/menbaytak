<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('app', 20); // customer | kitchen | driver | web
            $table->string('platform', 20); // android | ios | web
            $table->string('device_id', 191);
            $table->string('name')->nullable();
            $table->string('push_token', 512)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->string('fingerprint', 191)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'app', 'device_id']);
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->index();
            $table->string('code_hash');
            $table->string('channel', 20)->default('sms'); // sms | whatsapp | log
            $table->string('purpose', 30)->default('login');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->string('slug')->unique();
            $table->string('city')->default('Beirut');
            $table->json('polygon'); // GeoJSON Polygon, [lng, lat] pairs
            $table->boolean('is_active')->default(true);
            $table->decimal('base_fee', 8, 2)->default(1.00);
            $table->decimal('per_km_fee', 8, 2)->default(0.50);
            $table->decimal('min_fee', 8, 2)->default(1.50);
            $table->decimal('max_fee', 8, 2)->nullable();
            $table->decimal('zone_surcharge', 8, 2)->default(0);
            $table->decimal('night_surcharge', 8, 2)->default(0);
            $table->time('night_starts_at')->nullable();
            $table->time('night_ends_at')->nullable();
            $table->decimal('weather_surcharge', 8, 2)->default(0);
            $table->boolean('weather_surcharge_active')->default(false);
            $table->decimal('driver_cash_limit', 10, 2)->default(100);
            $table->string('color', 9)->default('#C2410C');
            $table->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base', 3)->default('USD');
            $table->string('quote', 3)->default('LBP');
            $table->decimal('rate', 14, 4);
            $table->foreignId('set_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('effective_at');
            $table->timestamps();

            $table->index(['base', 'quote', 'effective_at']);
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50)->default('home');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('area')->nullable();
            $table->string('street')->nullable();
            $table->string('building')->nullable();
            $table->string('floor', 20)->nullable();
            $table->string('apartment', 20)->nullable();
            $table->string('landmark')->nullable();
            $table->string('voice_note')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 50)->default('general');
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->string('type', 20)->default('string');
            $table->timestamps();

            $table->unique(['group', 'key']);
        });

        Schema::create('feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('description')->nullable();
            $table->boolean('enabled')->default(false);
            $table->json('rules')->nullable();
            $table->timestamps();
        });

        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('group', 50)->default('app');
            $table->string('key', 191);
            $table->json('text'); // {"ar": "...", "en": "..."}
            $table->timestamps();

            $table->unique(['group', 'key']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // terms-customer, privacy, faq...
            $table->json('title');
            $table->json('body');
            $table->string('audience', 20)->default('all');
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 20)->default('customer');
            $table->json('question');
            $table->json('answer');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('translations');
        Schema::dropIfExists('feature_flags');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('zones');
        Schema::dropIfExists('refresh_tokens');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('devices');
    }
};
