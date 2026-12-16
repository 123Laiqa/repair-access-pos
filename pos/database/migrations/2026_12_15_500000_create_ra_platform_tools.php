<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Competitor gaps batch 5. Additive only; every feature stays behind a switch in config/ra_platform_tools.php.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_customers', function (Blueprint $t) {
            $t->unsignedBigInteger('merged_into_id')->nullable()->index();
            $t->timestamp('merged_at')->nullable();
        });
        Schema::create('ra_customer_merges', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('keeper_id'); $t->unsignedBigInteger('merged_id')->unique();
            $t->unsignedBigInteger('actor_id')->nullable(); $t->json('moved'); $t->timestamp('created_at')->nullable();
            $t->index(['ra_shop_id', 'id']);
        });
        Schema::create('ra_webhook_endpoints', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('url', 500); $t->string('description', 120)->nullable();
            $t->json('events'); $t->text('secret_encrypted'); $t->boolean('include_customer_details')->default(false);
            $t->boolean('active')->default(true); $t->unsignedInteger('failure_streak')->default(0); $t->string('disabled_reason', 160)->nullable();
            $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
            $t->index(['ra_shop_id', 'active']);
        });
        Schema::create('ra_webhook_cursors', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('source', 30); $t->unsignedBigInteger('last_id')->default(0); $t->timestamps();
            $t->unique(['ra_shop_id', 'source']);
        });
        Schema::create('ra_webhook_deliveries', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('endpoint_id'); $t->string('event', 40); $t->string('event_key', 80);
            $t->json('payload'); $t->string('status', 12)->default('pending'); $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable(); $t->unsignedSmallInteger('last_status_code')->nullable(); $t->string('last_error', 255)->nullable();
            $t->timestamp('delivered_at')->nullable(); $t->timestamps();
            $t->unique(['endpoint_id', 'event_key']);
            $t->index(['status', 'next_attempt_at']);
            $t->index(['ra_shop_id', 'id']);
        });
        Schema::create('ra_email_report_subscriptions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('user_id'); $t->string('frequency', 10);
            $t->boolean('active')->default(true); $t->timestamps();
            $t->unique(['ra_shop_id', 'user_id', 'frequency'], 'ra_email_rep_subs_shop_user_freq_uq');
        });
        Schema::create('ra_email_report_runs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('subscription_id'); $t->string('period_key', 20); $t->string('status', 12);
            $t->string('error', 255)->nullable(); $t->timestamp('sent_at')->nullable(); $t->timestamps();
            $t->unique(['subscription_id', 'period_key']);
        });
    }

    public function down(): void
    {
        foreach (['ra_email_report_runs', 'ra_email_report_subscriptions', 'ra_webhook_deliveries', 'ra_webhook_cursors', 'ra_webhook_endpoints', 'ra_customer_merges'] as $t) Schema::dropIfExists($t);
        Schema::table('ra_customers', function (Blueprint $t) { $t->dropIndex(['merged_into_id']); $t->dropColumn(['merged_into_id', 'merged_at']); });
    }
};
