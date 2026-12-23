<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Monthly targets and each person's own dashboard arrangement. Additive; the switch stays off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_shop_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id')->default(0); // 0 = the whole shop
            $t->string('metric', 20);
            $t->date('month'); // first day; it applies until a later month sets a new one
            $t->unsignedBigInteger('amount'); // pence or a count; 0 = no target from this month on
            $t->unsignedBigInteger('set_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_branch_id', 'metric', 'month'], 'ra_shop_targets_unique');
        });
        Schema::create('ra_dashboard_views', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users');
            $t->json('layout');
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'shop-dashboard']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'shop-dashboard')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'shop-dashboard')->delete();
        }
        Schema::dropIfExists('ra_dashboard_views');
        Schema::dropIfExists('ra_shop_targets');
    }
};
