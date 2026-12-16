<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Competitor gaps batch 1: customer links, SMS updates and credits, pay-by-link, customer erasure.
// Additive only. Rollback drops the new tables and the one new customer column.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_repair_customer_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id'); $t->unsignedBigInteger('ra_repair_id');
            $t->string('purpose', 10); // track | quote
            $t->unsignedBigInteger('ra_repair_quote_version_id')->nullable();
            $t->char('token_hash', 64)->unique();
            $t->text('token_encrypted');
            $t->timestamp('expires_at'); $t->timestamp('revoked_at')->nullable(); $t->timestamp('last_viewed_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_repair_id', 'purpose'], 'ra_cust_links_repair_idx');
        });

        Schema::create('ra_sms_settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->boolean('enabled')->default(false); $t->boolean('repair_updates')->default(true);
            $t->boolean('include_tracking_link')->default(true);
            $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('ra_sms_bundles', function (Blueprint $t) {
            $t->id(); $t->string('name', 80); $t->unsignedInteger('credits'); $t->unsignedBigInteger('price_pence');
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('ra_sms_credit_ledger', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id');
            $t->integer('change'); $t->integer('balance_after');
            $t->string('reason', 30); // bundle | send | refund | adjustment
            $t->unsignedBigInteger('ra_sms_bundle_id')->nullable(); $t->unsignedBigInteger('ra_sms_outbox_id')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable(); $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'id'], 'ra_sms_ledger_shop_idx');
        });
        Schema::create('ra_sms_preferences', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id')->unique(); $t->unsignedBigInteger('ra_customer_id');
            $t->string('phone_e164', 20)->nullable(); $t->boolean('enabled')->default(true);
            $t->unsignedBigInteger('last_event_id')->default(0); $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_sms_outbox', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->unsignedBigInteger('ra_repair_id')->nullable(); $t->unsignedBigInteger('ra_repair_event_id')->nullable();
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->string('to_e164', 20)->nullable(); $t->text('body')->nullable(); $t->unsignedSmallInteger('segments')->default(1);
            $t->string('status', 20)->default('pending'); // pending | sending | sent | failed | cancelled | no_credit
            $t->string('provider', 20)->nullable(); $t->string('provider_message_id', 120)->nullable();
            $t->string('last_error', 500)->nullable(); $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_repair_event_id', 'ra_repair_id'], 'ra_sms_outbox_event_unique');
            $t->index(['status', 'id'], 'ra_sms_outbox_status_idx');
        });

        Schema::create('ra_repair_pay_links', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_customer_id');
            $t->string('purpose', 10); // deposit | balance
            $t->unsignedBigInteger('amount_pence'); $t->char('currency', 3)->default('GBP');
            $t->string('description', 200);
            $t->char('token_hash', 64)->unique(); $t->text('token_encrypted');
            $t->string('status', 20)->default('open'); // open | paying | paid | cancelled
            $t->timestamp('expires_at');
            $t->string('gateway', 20)->nullable(); $t->string('gateway_session_id', 255)->nullable();
            $t->unsignedBigInteger('paid_amount_pence')->nullable(); $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable(); $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_repair_id'], 'ra_pay_links_repair_idx');
            $t->unique(['gateway', 'gateway_session_id'], 'ra_pay_links_session_unique');
        });

        Schema::create('ra_customer_erasures', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_customer_id');
            $t->unsignedBigInteger('requested_by'); $t->string('request_reference', 120); $t->date('request_received_on');
            $t->json('summary'); $t->timestamp('completed_at'); $t->timestamps();
            $t->unique('ra_customer_id');
        });
        Schema::table('ra_customers', function (Blueprint $t) { $t->timestamp('erased_at')->nullable(); });
    }

    public function down(): void
    {
        Schema::table('ra_customers', function (Blueprint $t) { $t->dropColumn('erased_at'); });
        foreach (['ra_customer_erasures', 'ra_repair_pay_links', 'ra_sms_outbox', 'ra_sms_preferences', 'ra_sms_credit_ledger',
            'ra_sms_bundles', 'ra_sms_settings', 'ra_repair_customer_links'] as $table) Schema::dropIfExists($table);
    }
};
