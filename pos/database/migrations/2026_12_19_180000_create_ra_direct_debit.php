<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Direct Debit mandates (Stripe Bacs), collections with card backup, and the 1% trade commission ledger. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_dd_mandates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->string('stripe_customer_id', 80)->nullable();
            $t->string('setup_session_id', 120)->nullable();
            $t->string('payment_method_id', 80)->nullable();
            $t->string('mandate_id', 80)->nullable()->index();
            $t->string('status', 16)->default('setting_up'); // setting_up, pending, active, inactive
            $t->string('bank_last4', 4)->nullable();
            $t->string('sort_code', 8)->nullable();
            $t->boolean('needs_check')->default(false);
            $t->string('check_reason', 200)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('activated_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_billing_preferences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->string('method', 16)->default('direct_debit'); // direct_debit, card
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_dd_collections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('kind', 16); // statement, commission
            $t->string('ref', 40); // statement id or commission batch
            $t->unsignedBigInteger('amount_pence');
            $t->string('method', 16); // bacs_debit, card
            $t->string('payment_intent_id', 80)->nullable()->index();
            $t->string('status', 16)->default('pending'); // pending, processing, succeeded, failed
            $t->string('failure_reason', 200)->nullable();
            $t->boolean('first_for_mandate')->default(false);
            $t->unsignedBigInteger('fallback_of')->nullable();
            $t->timestamps();
            $t->unique(['kind', 'ref', 'method']);
        });
        if (Schema::hasTable('ra_trial_signups') && !Schema::hasColumn('ra_trial_signups', 'billing_method')) {
            Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->string('billing_method', 16)->nullable());
        }
        Schema::create('ra_trade_order_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id')->index();
            $t->unsignedBigInteger('trade_order_id')->unique();
            $t->unsignedBigInteger('base_pence');
            $t->unsignedInteger('rate_bps');
            $t->unsignedBigInteger('amount_pence');
            $t->string('status', 16)->default('accrued'); // accrued, collecting, collected, waived
            $t->unsignedBigInteger('ra_dd_collection_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_trial_signups', 'billing_method')) Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->dropColumn('billing_method'));
        foreach (['ra_trade_order_commissions', 'ra_dd_collections', 'ra_billing_preferences', 'ra_dd_mandates'] as $t) Schema::dropIfExists($t);
    }
};
