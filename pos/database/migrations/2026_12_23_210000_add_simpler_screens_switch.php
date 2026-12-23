<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lets shops switch on "Simpler screens", and remembers who pressed Skip on the setup list. Nothing changes until a shop switches it on. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_setup_skips')) Schema::create('ra_setup_skips', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'user_id']);
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'simpler-screens']);
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_setup_skips');
        if (!Schema::hasTable('ra_feature_entitlements')) return;
        DB::table('ra_feature_preferences')->where('feature', 'simpler-screens')->delete();
        DB::table('ra_feature_entitlements')->where('feature', 'simpler-screens')->delete();
    }
};
