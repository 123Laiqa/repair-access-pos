<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_feature_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
        });
        Schema::create('ra_feature_entitlements', function (Blueprint $t) {
            $t->foreignId('plan_id')->constrained('ra_feature_plans');
            $t->string('feature', 60);
            $t->primary(['plan_id', 'feature']);
        });
        Schema::create('ra_feature_shop_plans', function (Blueprint $t) {
            $t->foreignId('ra_shop_id')->primary()->constrained('ra_shops');
            $t->foreignId('plan_id')->constrained('ra_feature_plans');
        });
        Schema::create('ra_feature_preferences', function (Blueprint $t) {
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('feature', 60);
            $t->boolean('enabled');
            $t->primary(['ra_shop_id', 'feature']);
        });
        // Unassigned shops start on plan 1 to preserve the two existing capabilities.
        DB::table('ra_feature_plans')->insert(['id' => 1, 'name' => 'Existing access']);
        foreach (['shared-catalogue', 'catalogue-api'] as $feature) {
            DB::table('ra_feature_entitlements')->insert(['plan_id' => 1, 'feature' => $feature]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_feature_preferences');
        Schema::dropIfExists('ra_feature_shop_plans');
        Schema::dropIfExists('ra_feature_entitlements');
        Schema::dropIfExists('ra_feature_plans');
    }
};
