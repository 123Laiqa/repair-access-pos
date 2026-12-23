<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Delivery and payment details the shop keeps beside a purchase order. Additive; the switch stays off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_purchase_order_extras', function (Blueprint $t) {
            $t->foreignId('ra_purchase_order_id')->primary()->constrained('ra_purchase_orders')->cascadeOnDelete();
            $t->string('courier', 80)->nullable();
            $t->string('tracking', 120)->nullable();
            $t->unsignedBigInteger('shipping_pence')->default(0); // both including VAT
            $t->unsignedBigInteger('discount_pence')->default(0);
            $t->unsignedBigInteger('paid_pence')->default(0);
            $t->date('pay_by')->nullable();
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'buying-tools']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'buying-tools')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'buying-tools')->delete();
        }
        Schema::dropIfExists('ra_purchase_order_extras');
    }
};
