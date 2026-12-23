<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// All pages list and a shop's own "how did they find us" list. Additive; the switch stays off.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_customer_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('source_key', 20); // a built-in key (renamed or hidden here) or own_1, own_2…
            $t->string('name', 60);
            $t->boolean('is_hidden')->default(false);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'source_key'], 'ra_customer_sources_uq');
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'all-pages']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'all-pages')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'all-pages')->delete();
        }
        // A customer keeps the source key; without its name it reads as Unknown.
        Schema::dropIfExists('ra_customer_sources');
    }
};
