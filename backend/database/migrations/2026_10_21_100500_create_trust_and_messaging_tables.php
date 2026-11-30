<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_tags', function (Blueprint $table) {
            $table->id();
            $table->string('target', 20); // kitchen | driver | customer
            $table->string('sentiment', 10)->default('positive');
            $table->json('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // One review per (order, reviewer, target). Only on delivered orders, within 7 days.
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->string('reviewer_role', 20); // customer | driver | kitchen
            $table->morphs('reviewable'); // kitchen | driver | user (customer)
            $table->unsignedTinyInteger('rating');
            $table->json('sub_ratings')->nullable(); // taste, portion, packaging | on_time, politeness | wait_time
            $table->text('comment')->nullable();
            $table->json('photos')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->string('hidden_reason')->nullable();
            $table->foreignId('hidden_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_flagged')->default(false);
            $table->timestamps();

            $table->unique(['order_id', 'reviewer_id', 'reviewable_type', 'reviewable_id'], 'reviews_unique_per_party');
        });

        Schema::create('review_review_tag', function (Blueprint $table) {
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['review_id', 'review_tag_id']);
        });

        Schema::create('review_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opened_by_id')->constrained('users')->cascadeOnDelete();
            $table->string('opened_by_role', 20)->default('customer');
            $table->string('category', 30); // missing_item | wrong_order | late | food_safety | driver_behaviour | payment | other
            $table->string('priority', 10)->default('normal'); // low | normal | high | urgent
            $table->string('status', 20)->default('open'); // open | pending | resolved | closed
            $table->string('subject');
            $table->json('attachments')->nullable();
            $table->json('context')->nullable(); // auto-attached status log, GPS trail ref
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 30)->nullable(); // refund | credit | penalty | no_action
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->json('attachments')->nullable();
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
        });

        // Abuse / safety reports (e.g. "food safety issue" pauses the kitchen)
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('reportable'); // kitchen | driver | review | dish | user
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30); // food_safety | fake_review | harassment | fraud | other
            $table->text('details')->nullable();
            $table->json('photos')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('handled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('outcome')->nullable();
            $table->timestamps();
        });

        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('blockable'); // kitchen flags a customer, admin blocks a user
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30); // customer_driver | customer_kitchen | kitchen_driver | support
            $table->json('participant_ids');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->string('attachment')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->json('title');
            $table->json('body');
            $table->string('audience', 20); // customers | kitchens | drivers | all
            $table->json('filters')->nullable(); // zone ids, inactive since...
            $table->json('channels'); // push, sms, whatsapp, email
            $table->string('deep_link')->nullable();
            $table->string('status', 20)->default('draft'); // draft | scheduled | sending | sent | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Search terms that returned no kitchen nearby — feeds the demand map
        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('term')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('results_count')->default(0);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['search_logs', 'notifications', 'campaigns', 'chat_messages', 'chat_threads', 'blocks', 'reports',
            'ticket_messages', 'tickets', 'review_replies', 'review_review_tag', 'reviews', 'review_tags'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
