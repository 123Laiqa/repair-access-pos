<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prices page, 27 Dec 2026: suggested accessory prices, the accessories a shop ticked, and a shop's own price search. Adds tables only. */
return new class extends Migration
{
    public function up(): void
    {
        // Shared by every shop. Empty until a price sheet is loaded. model_key is '' for an accessory that fits any phone.
        if (!Schema::hasTable('ra_market_accessory_prices')) Schema::create('ra_market_accessory_prices', function (Blueprint $t) {
            $t->id();
            $t->string('item_key', 120);
            $t->string('brand_key', 60)->default('');
            $t->string('model_key', 120)->default('');
            $t->unsignedInteger('low_pence')->nullable();
            $t->unsignedInteger('medium_pence')->nullable();
            $t->unsignedInteger('high_pence')->nullable();
            $t->timestamps();
            $t->unique(['item_key', 'brand_key', 'model_key'], 'ra_map_item_unique');
            $t->index(['brand_key', 'model_key'], 'ra_map_model_index');
        });
        // Ticked or not in Find accessories. row_key is a model id, a plug, an item's name in small letters, or '*' for the whole column.
        if (!Schema::hasTable('ra_accessory_picks')) Schema::create('ra_accessory_picks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('category_id');
            $t->string('row_key', 120);
            $t->string('name', 120)->nullable();
            $t->boolean('is_on')->default(true);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'category_id', 'row_key'], 'ra_apk_row_unique');
        });
        if (!Schema::hasTable('ra_price_searches')) Schema::create('ra_price_searches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('tab', 20);
            $t->string('every', 10)->default('month');
            $t->boolean('fill_average')->default(false);
            $t->boolean('active')->default(false);
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamp('next_check_at')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'tab'], 'ra_ps_tab_unique');
        });
        if (!Schema::hasTable('ra_price_search_sites')) Schema::create('ra_price_search_sites', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('tab', 20);
            $t->string('host', 190);
            $t->timestamp('rules_read_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'tab', 'host'], 'ra_pss_host_unique');
        });
        if (!Schema::hasTable('ra_shop_market_prices')) Schema::create('ra_shop_market_prices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('tab', 20);
            $t->char('cell_key', 64);
            $t->unsignedInteger('low_pence');
            $t->unsignedInteger('medium_pence');
            $t->unsignedInteger('high_pence');
            $t->unsignedTinyInteger('sites')->default(1);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'tab', 'cell_key'], 'ra_smp_cell_unique');
        });
    }

    public function down(): void
    {
        foreach (['ra_shop_market_prices', 'ra_price_search_sites', 'ra_price_searches', 'ra_accessory_picks', 'ra_market_accessory_prices'] as $t) Schema::dropIfExists($t);
    }
};
