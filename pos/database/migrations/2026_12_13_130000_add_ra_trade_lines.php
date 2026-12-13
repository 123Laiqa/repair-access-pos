<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Trade POS: separate owner switches for Parts, Accessories and Device sales.
// Additive. product_line stays empty for existing products; an empty line is worked out at run time
// (tracked device -> device, accessories channel -> accessory, "parts" category -> part) and never changes stored data.
// The new switches are on by default and are included wherever counter sales already are, so nothing changes until an owner switches one off.
return new class extends Migration
{
    private const FEATURES = ['sell-parts', 'sell-accessories', 'sell-devices'];

    public function up(): void
    {
        if (!Schema::hasColumn('ra_products', 'product_line')) {
            Schema::table('ra_products', fn (Blueprint $t) => $t->string('product_line', 12)->nullable());
        }
        Schema::create('ra_shop_trade_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->string('preset', 32)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) {
            $plans = DB::table('ra_feature_entitlements')->where('feature', 'retail-checkout')->pluck('plan_id')->push(1)->unique();
            foreach ($plans as $plan) foreach (self::FEATURES as $f) {
                DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => $plan, 'feature' => $f]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        Schema::dropIfExists('ra_shop_trade_settings');
        if (Schema::hasColumn('ra_products', 'product_line')) {
            Schema::table('ra_products', fn (Blueprint $t) => $t->dropColumn('product_line'));
        }
    }
};
