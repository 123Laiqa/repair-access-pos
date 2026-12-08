<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin billing: the platform's own Stripe keys (encrypted), fee and
 * commission rules, the charges they produce for each shop, and monthly
 * statements shops pay by card. Additive; charging starts switched off.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_platform_stripe_settings', function (Blueprint $t) {
            $t->id();
            $t->string('mode', 8)->default('test');
            $t->string('publishable_key', 255)->nullable();
            $t->text('secret_key_encrypted')->nullable();
            $t->text('webhook_secret_encrypted')->nullable();
            $t->boolean('charging_enabled')->default(false);
            $t->string('last_check', 255)->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_platform_fee_rules', function (Blueprint $t) {
            $t->id();
            $t->string('fee_type', 32);
            $t->unsignedBigInteger('ra_shop_id')->nullable();
            $t->unsignedInteger('rate_bps')->default(0);
            $t->unsignedBigInteger('fixed_pence')->default(0);
            $t->timestamp('effective_from');
            $t->timestamp('effective_until')->nullable();
            $t->string('reason', 500);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['fee_type', 'ra_shop_id', 'effective_from'], 'ra_pfee_rule_lookup');
        });
        Schema::create('ra_platform_statements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('period', 7);
            $t->unsignedBigInteger('total_pence')->default(0);
            $t->string('status', 12)->default('open');
            $t->string('stripe_session_id', 255)->nullable()->unique();
            $t->string('stripe_payment_intent_id', 255)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'period'], 'ra_pstmt_shop_period_uq');
        });
        Schema::create('ra_platform_charges', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('fee_type', 32);
            $t->string('source_type', 32);
            $t->unsignedBigInteger('source_id');
            $t->string('period', 7);
            $t->unsignedBigInteger('base_pence')->default(0);
            $t->unsignedInteger('rate_bps')->default(0);
            $t->unsignedBigInteger('fixed_pence')->default(0);
            $t->unsignedBigInteger('amount_pence');
            $t->unsignedBigInteger('ra_platform_fee_rule_id')->nullable();
            $t->unsignedBigInteger('ra_platform_statement_id')->nullable()->index();
            $t->string('status', 12)->default('open');
            $t->string('description', 255);
            $t->string('waive_reason', 500)->nullable();
            $t->timestamps();
            $t->unique(['fee_type', 'source_type', 'source_id'], 'ra_pcharge_source_uq');
            $t->index(['ra_shop_id', 'period', 'status'], 'ra_pcharge_shop_idx');
        });
        Schema::create('ra_platform_billing_audit', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 64);
            $t->string('entity_type', 32)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('details')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['ra_platform_billing_audit', 'ra_platform_charges', 'ra_platform_statements', 'ra_platform_fee_rules', 'ra_platform_stripe_settings'] as $t) Schema::dropIfExists($t);
    }
};
