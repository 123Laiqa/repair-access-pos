<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trade POS: named customer price lists used at the counter.
// Additive. With no list on a customer and no counter default, the counter keeps charging the retail price as today.
// Optionally a shop shows app prices only to approved, signed-in trade accounts (off by default).
// external_ref keeps the ID a list had in another system, so an approved import can keep IDs and names.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_price_lists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('name', 80);
            $t->string('basis', 12)->default('retail'); // retail | trade | web | app
            $t->integer('adjust_bps')->default(0);       // -9000..50000, e.g. -1000 = 10% off the basis
            $t->string('rounding', 8)->default('none');  // none | pound | 99
            $t->string('external_ref', 80)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name']);
            $t->unique(['ra_shop_id', 'external_ref']);
        });
        Schema::create('ra_price_list_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_list_id')->constrained('ra_price_lists')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->unsignedBigInteger('price_pence');
            $t->timestamps();
            $t->unique(['price_list_id', 'ra_product_id']);
            $t->index(['ra_shop_id', 'ra_product_id']);
        });
        Schema::table('ra_customers', fn (Blueprint $t) => $t->unsignedBigInteger('price_list_id')->nullable());
        Schema::table('ra_shop_trade_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('counter_price_list_id')->nullable();
            $t->boolean('app_prices_trade_only')->default(false); // app prices only for approved, signed-in trade accounts
        });
        Schema::create('ra_trade_buyer_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('storefront_account_id');
            $t->string('status', 12)->default('approved'); // approved | revoked
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'storefront_account_id']);
        });
        Schema::table('ra_sales', function (Blueprint $t) {
            $t->unsignedBigInteger('price_list_id')->nullable();
            $t->string('price_list_name', 80)->nullable();
            $t->string('price_list_source', 16)->nullable(); // customer | override | counter_default
        });
    }

    public function down(): void
    {
        Schema::table('ra_sales', fn (Blueprint $t) => $t->dropColumn(['price_list_id', 'price_list_name', 'price_list_source']));
        Schema::dropIfExists('ra_trade_buyer_accounts');
        Schema::table('ra_shop_trade_settings', fn (Blueprint $t) => $t->dropColumn(['counter_price_list_id', 'app_prices_trade_only']));
        Schema::table('ra_customers', fn (Blueprint $t) => $t->dropColumn('price_list_id'));
        Schema::dropIfExists('ra_price_list_items');
        Schema::dropIfExists('ra_price_lists');
    }
};
