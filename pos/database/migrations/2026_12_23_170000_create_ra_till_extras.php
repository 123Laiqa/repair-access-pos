<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Quick items, bill payments, unlocking, special orders and repair payments as till lines that hold no stock. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_till_quick_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('name', 80);
            $t->unsignedInteger('price_pence')->nullable(); // empty = ask at the till
            $t->unsignedInteger('cost_pence')->default(0);
            $t->unsignedSmallInteger('vat_bps')->default(2000);
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('ra_till_extras', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('user_id');
            $t->string('kind', 10);
            $t->string('name', 160);
            $t->unsignedInteger('price_pence');
            $t->unsignedInteger('cost_pence')->default(0);
            $t->unsignedSmallInteger('vat_bps')->default(2000);
            $t->unsignedBigInteger('ra_repair_id')->nullable()->index();
            $t->json('details')->nullable();
            $t->string('status', 12)->default('open'); // open = in a basket, not sold yet
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('ra_sale_id')->nullable()->index();
            $t->unsignedBigInteger('ra_sale_line_id')->nullable();
            $t->unsignedBigInteger('status_by')->nullable();
            $t->dateTime('status_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status', 'kind']);
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'till-extras']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'till-extras')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'till-extras')->delete();
        }
        Schema::dropIfExists('ra_till_extras');
        Schema::dropIfExists('ra_till_quick_items');
    }
};
