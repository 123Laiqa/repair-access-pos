<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('ra_feature_entitlements') || !Schema::hasTable('ra_feature_plans')) return;
        $keys = ['retail-repairs','retail-buyback','retail-checkout','retail-accessories','retail-returns','retail-till','retail-stock','retail-procurement','retail-catalogue','retail-customers','retail-support','retail-trade','retail-corporate','retail-wholesale','retail-website','retail-hardware'];
        foreach (DB::table('ra_feature_plans')->pluck('id') as $id) {
            foreach ($keys as $key) {
                DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id'=>$id,'feature'=>$key]);
            }
        }
    }
    public function down(): void {
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->whereIn('feature', ['retail-repairs','retail-buyback','retail-checkout','retail-accessories','retail-returns','retail-till','retail-stock','retail-procurement','retail-catalogue','retail-customers','retail-support','retail-trade','retail-corporate','retail-wholesale','retail-website','retail-hardware'])->delete();
    }
};
