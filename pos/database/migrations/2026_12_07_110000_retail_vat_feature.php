<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** POS-01/02: VAT controls become their own switch. Every existing plan keeps access, so tenants' effective settings do not change. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_feature_entitlements') || !Schema::hasTable('ra_feature_plans')) return;
        foreach (DB::table('ra_feature_plans')->pluck('id') as $plan) {
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => $plan, 'feature' => 'retail-vat']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->where('feature', 'retail-vat')->delete();
        if (Schema::hasTable('ra_feature_preferences')) DB::table('ra_feature_preferences')->where('feature', 'retail-vat')->delete();
    }
};
