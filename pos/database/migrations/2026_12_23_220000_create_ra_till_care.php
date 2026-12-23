<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Till care: named tills, note-and-coin counts, screen lock, add-on suggestions and restocking fees. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_till_care', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->unsignedSmallInteger('lock_minutes')->default(0); // 0 = never lock by itself
            $t->unsignedSmallInteger('restock_bps')->default(0);
            $t->boolean('suggest')->default(false);
            $t->timestamps();
        });
        Schema::create('ra_till_names', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('name', 60);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_branch_id', 'name']);
        });
        // What was in the drawer, and which till it was. One row per session and moment.
        Schema::create('ra_cash_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_cash_session_id');
            $t->string('moment', 5); // open, close
            $t->unsignedBigInteger('ra_till_name_id')->nullable();
            $t->string('till_name', 60)->nullable();
            $t->json('counts')->nullable();
            $t->unsignedBigInteger('total_pence');
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
            $t->unique(['ra_cash_session_id', 'moment']);
        });
        Schema::create('ra_till_suggestions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('when_kind', 10); // product, category, repair
            $t->unsignedBigInteger('when_product_id')->nullable();
            $t->string('when_category', 160)->nullable();
            $t->unsignedBigInteger('offer_product_id');
            $t->string('message', 160)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['ra_shop_id', 'active']);
        });
        Schema::create('ra_restocking_fees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_sale_return_id')->unique();
            $t->unsignedInteger('fee_pence');
            $t->string('reason', 200);
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
            $t->index(['ra_shop_id', 'created_at']);
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'till-care']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'till-care')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'till-care')->delete();
        }
        foreach (['ra_restocking_fees', 'ra_till_suggestions', 'ra_cash_counts', 'ra_till_names', 'ra_till_care'] as $x) Schema::dropIfExists($x);
    }
};
