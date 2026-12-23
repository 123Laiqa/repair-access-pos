<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Stock tools: product change history, checked stock adjustments, places, refurbishment batches and chosen columns. Additive; the switch stays off.
return new class extends Migration
{
    private const FEATURE = 'stock-tools';

    public function up(): void
    {
        Schema::create('ra_product_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_product_id')->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('changes'); // field => [before, after]
            $t->dateTime('created_at');
        });
        Schema::create('ra_stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('reason', 20);
            $t->string('note', 300)->nullable();
            $t->mediumText('lines');
            $t->dateTime('created_at');
        });
        Schema::create('ra_stock_places', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id')->index();
            $t->string('box_number', 40)->default('');
            $t->string('row_number', 40)->default('');
            $t->string('note', 120)->nullable();
            $t->timestamps();
            $t->unique(['ra_branch_id', 'box_number', 'row_number'], 'ra_stock_place_uq');
        });
        Schema::create('ra_refurb_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id')->index();
            $t->string('name', 80);
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
        });
        Schema::create('ra_refurb_batch_jobs', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_refurb_job_id')->primary();
            $t->unsignedBigInteger('ra_refurb_batch_id')->index();
        });
        Schema::create('ra_screen_columns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('screen', 30);
            $t->text('columns');
            $t->timestamps();
            $t->unique(['user_id', 'screen'], 'ra_screen_columns_uq');
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => self::FEATURE]);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', self::FEATURE)->delete();
            DB::table('ra_feature_entitlements')->where('feature', self::FEATURE)->delete();
        }
        foreach (['ra_screen_columns', 'ra_refurb_batch_jobs', 'ra_refurb_batches', 'ra_stock_places', 'ra_stock_adjustments', 'ra_product_changes'] as $t) Schema::dropIfExists($t);
    }
};
