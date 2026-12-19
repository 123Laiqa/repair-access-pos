<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who may see trade prices on the shop's websites: approved (default), signed_in or open. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_trade_settings') || Schema::hasColumn('ra_shop_trade_settings', 'website_price_access')) return;
        Schema::table('ra_shop_trade_settings', function (Blueprint $t) {
            $t->string('website_price_access', 12)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shop_trade_settings', 'website_price_access')) {
            Schema::table('ra_shop_trade_settings', fn (Blueprint $t) => $t->dropColumn('website_price_access'));
        }
    }
};
