<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lets shops switch on "Simpler screens". Nothing changes until they do. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'simpler-screens']);
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_feature_entitlements')) return;
        DB::table('ra_feature_preferences')->where('feature', 'simpler-screens')->delete();
        DB::table('ra_feature_entitlements')->where('feature', 'simpler-screens')->delete();
    }
};
