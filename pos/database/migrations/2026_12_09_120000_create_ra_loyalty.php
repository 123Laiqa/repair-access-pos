<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Customer loyalty points. Additive; the loyalty-points switch stays off until a shop turns it on.
return new class extends Migration
{
    private const FEATURES = ['loyalty-points'];

    public function up(): void
    {
        Schema::create('ra_loyalty_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->unsignedInteger('points_per_pound')->default(1);   // earned per whole £1 paid
            $t->unsignedInteger('point_value_pence')->default(1);  // value of one point when used
            $t->unsignedInteger('min_redeem_points')->default(100);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_loyalty_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_customer_id');
            $t->bigInteger('points')->default(0); // can go below zero after a refund of spent points
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_customer_id']);
        });
        Schema::create('ra_loyalty_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_customer_id');
            $t->string('type', 16); // earn, redeem, reverse, restore, adjust
            $t->bigInteger('points');
            $t->unsignedBigInteger('value_pence')->default(0); // money value for redeem/restore
            $t->unsignedInteger('point_value_pence')->nullable(); // rate in force for redeem
            $t->unsignedBigInteger('ra_sale_id')->nullable();
            $t->unsignedBigInteger('ra_sale_refund_id')->nullable();
            $t->string('idempotency_key', 80);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'idempotency_key']);
            $t->index(['ra_shop_id', 'ra_customer_id', 'id']);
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
        Schema::dropIfExists('ra_loyalty_entries');
        Schema::dropIfExists('ra_loyalty_balances');
        Schema::dropIfExists('ra_loyalty_settings');
    }
};
