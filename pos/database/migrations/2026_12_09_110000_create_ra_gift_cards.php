<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Reloadable gift cards. Additive; the gift-cards switch stays off until a shop turns it on.
return new class extends Migration
{
    private const FEATURES = ['gift-cards'];

    public function up(): void
    {
        Schema::create('ra_gift_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('issued_branch_id')->constrained('ra_branches');
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->char('code_hash', 64);
            $t->string('code_last4', 4);
            $t->unsignedBigInteger('balance_pence')->default(0);
            $t->string('status', 16)->default('active'); // active, void
            $t->date('expires_on')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'code_hash']);
            $t->index(['ra_shop_id', 'ra_customer_id']);
        });
        Schema::create('ra_gift_card_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_gift_card_id')->constrained('ra_gift_cards');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('type', 16); // issue, reload, redeem, refund, void
            $t->bigInteger('amount_pence'); // signed change to the balance
            $t->unsignedBigInteger('balance_after_pence');
            $t->string('payment_method', 32)->nullable(); // how an issue/reload was paid
            $t->unsignedBigInteger('ra_sale_id')->nullable();
            $t->unsignedBigInteger('ra_sale_refund_id')->nullable();
            $t->string('idempotency_key', 80);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'idempotency_key']);
            $t->index(['ra_gift_card_id', 'id']);
            $t->index(['ra_shop_id', 'ra_sale_id']);
        });
        if (Schema::hasTable('ra_feature_entitlements')) {
            foreach (self::FEATURES as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $f]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        Schema::dropIfExists('ra_gift_card_entries');
        Schema::dropIfExists('ra_gift_cards');
    }
};
