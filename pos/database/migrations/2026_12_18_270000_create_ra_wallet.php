<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 18 Dec build list item 8: referral codes and referrals, shop wallet ledger, Stripe Connect accounts and
// trade order payments. Additive only; everything stays behind RA_INVITE_BUTTONS / RA_WALLET_ENABLED.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_referral_codes')) Schema::create('ra_referral_codes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('code', 16)->unique();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_shop_referrals')) Schema::create('ra_shop_referrals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('referrer_shop_id')->index();
            $t->unsignedBigInteger('referred_shop_id')->unique();
            $t->string('status', 12)->default('joined');        // joined, credited, void
            $t->unsignedBigInteger('credit_pence')->nullable();
            $t->timestamp('credited_at')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_wallet_settings')) Schema::create('ra_wallet_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('referral_credit_pence')->nullable(); // null = amount not decided yet
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_wallet_accounts')) Schema::create('ra_wallet_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('provider', 8)->default('fake');
            $t->string('stripe_account_id', 64)->nullable()->unique();
            $t->string('status', 10)->default('none');           // none, pending, active
            $t->boolean('use_for_subscriptions')->default(true);
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_wallet_entries')) Schema::create('ra_wallet_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 24);                              // referral_credit, trade_sale, commission, subscription, adjustment
            $t->bigInteger('amount_pence');                      // + money in, - money out
            $t->string('source_type', 24);
            $t->unsignedBigInteger('source_id');
            $t->string('description', 255);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'kind', 'source_type', 'source_id'], 'ra_wallet_entry_source_uq');
            $t->index(['ra_shop_id', 'created_at']);
        });
        if (!Schema::hasTable('ra_trade_payments')) Schema::create('ra_trade_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trade_order_id')->unique();
            $t->unsignedBigInteger('buyer_shop_id');
            $t->unsignedBigInteger('trader_shop_id')->index();
            $t->unsignedBigInteger('total_pence');
            $t->unsignedInteger('commission_bps');
            $t->unsignedBigInteger('commission_pence');
            $t->unsignedBigInteger('net_pence');
            $t->string('provider', 8);
            $t->string('status', 10)->default('pending');        // pending, paid
            $t->string('stripe_session_id', 255)->nullable()->unique();
            $t->unsignedBigInteger('started_by');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_trade_payments', 'ra_wallet_entries', 'ra_wallet_accounts', 'ra_wallet_settings', 'ra_shop_referrals', 'ra_referral_codes'] as $t) Schema::dropIfExists($t);
    }
};
