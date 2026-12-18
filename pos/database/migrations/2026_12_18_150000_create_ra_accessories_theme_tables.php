<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Accessories theme (18 Dec 2026). Additive only: two new tables and one new column (default false) on the
// existing till promo codes. down() removes exactly these. Nothing existing is changed or read differently.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_theme_pricing_modes')) Schema::create('ra_theme_pricing_modes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('theme_slug', 60);
            $t->string('mode', 20)->default('public'); // public | trade_only
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'theme_slug']);
        });
        if (!Schema::hasTable('ra_accessories_theme_settings')) Schema::create('ra_accessories_theme_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('top_message', 160)->nullable();          // announcement bar, e.g. dispatch cut-off
            $t->unsignedInteger('free_delivery_from_pence')->nullable(); // shown in the top bar only; charges come from delivery settings
            $t->string('promo_banner', 200)->nullable();         // promo banner text above the product grid
            $t->string('promo_banner_code', 30)->nullable();      // optional code named in the banner (must be a website code)
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_promo_codes') && !Schema::hasColumn('ra_promo_codes', 'website')) {
            Schema::table('ra_promo_codes', function (Blueprint $t) {
                $t->boolean('website')->default(false); // the code may also be used at the website basket
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_promo_codes') && Schema::hasColumn('ra_promo_codes', 'website')) {
            Schema::table('ra_promo_codes', fn (Blueprint $t) => $t->dropColumn('website'));
        }
        Schema::dropIfExists('ra_accessories_theme_settings');
        Schema::dropIfExists('ra_theme_pricing_modes');
    }
};
