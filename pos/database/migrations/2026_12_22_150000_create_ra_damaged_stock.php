<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Damaged and expired stock, kept on record against the supplier it came from. Never counted as sellable stock.
 * Every plan may use it; it stays off until a shop owner switches it on. SPT Manchester asked for it, so it starts on there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_damaged_stock')) {
            Schema::create('ra_damaged_stock', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('ra_branch_id');
                $t->unsignedBigInteger('ra_product_id');
                $t->unsignedBigInteger('ra_po_supplier_id')->nullable();
                $t->unsignedBigInteger('ra_sale_id')->nullable();
                $t->unsignedBigInteger('ra_sale_return_line_id')->nullable()->unique();
                $t->string('product_name', 180);
                $t->string('sku', 100);
                $t->unsignedInteger('quantity');
                $t->string('serial', 120)->nullable();
                $t->string('kind', 12);
                $t->string('source', 12);
                $t->string('status', 16)->default('with_us');
                $t->unsignedBigInteger('unit_cost_pence')->default(0);
                $t->string('note', 1000)->nullable();
                $t->string('request_key', 80);
                $t->unsignedBigInteger('created_by');
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['ra_shop_id', 'request_key'], 'ra_damaged_request_unique');
                $t->index(['ra_shop_id', 'status', 'ra_po_supplier_id'], 'ra_damaged_shop_status_idx');
                $t->index(['ra_shop_id', 'ra_product_id'], 'ra_damaged_product_idx');
            });
        }
        if (Schema::hasTable('ra_feature_entitlements')) {
            $plans = DB::table('ra_feature_plans')->pluck('id');
            foreach ($plans as $plan) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => $plan, 'feature' => 'damaged-stock']);
            foreach (DB::table('ra_shops')->where('name', 'SPT Manchester')->pluck('id') as $shop) {
                DB::table('ra_feature_preferences')->insertOrIgnore(['ra_shop_id' => $shop, 'feature' => 'damaged-stock', 'enabled' => true]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'damaged-stock')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'damaged-stock')->delete();
        }
        Schema::dropIfExists('ra_damaged_stock');
    }
};
