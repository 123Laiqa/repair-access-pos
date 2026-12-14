<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Brief 14 Dec (03:39): traders tell their linked shops about new products and price changes. Off by default. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_trade_notify_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id')->unique();
            $t->string('mode', 10)->default('off');               // off | manual | automatic
            $t->string('audience', 10)->default('all');           // all linked shops | tiers
            $t->string('tiers', 60)->nullable();                  // JSON: standard|gold|vip
            $t->string('channels', 60)->nullable();               // JSON: browser|mobile
            $t->string('roles', 60)->nullable();                  // JSON: owner (always) + manager|cashier
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::table('ra_trade_shop_links', function (Blueprint $t) {
            $t->string('tier', 10)->nullable();                   // standard|gold|vip, set by the trader
        });
        // Last prices a trader's shops were told about: the next scan compares against these.
        Schema::create('ra_trade_notify_prices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->unsignedInteger('price_pence');
            $t->unsignedInteger('trade_price_pence')->nullable();
            $t->timestamps();
            $t->unique(['trader_shop_id', 'ra_product_id'], 'ra_tnp_trader_product_uq');
        });
        Schema::create('ra_trade_notifications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id');
            $t->unsignedBigInteger('ra_shop_id');                 // the linked shop it is for
            $t->string('trigger', 10);                            // manual | automatic
            $t->string('title', 160);
            $t->text('items');                                    // JSON list of {product_id, sku, name, change, old, new}
            $t->string('batch_key', 64);                          // one send; a repeated run cannot send twice
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['batch_key', 'ra_shop_id'], 'ra_tn_batch_shop_uq');
            $t->index(['ra_shop_id', 'created_at']);
        });
        Schema::create('ra_trade_notification_deliveries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('notification_id');
            $t->unsignedBigInteger('user_id');
            $t->string('channel', 10);                            // browser | mobile
            $t->string('status', 20)->default('recorded');        // recorded (in POS) | sandbox (mobile, never pushed here)
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->unique(['notification_id', 'user_id', 'channel'], 'ra_tnd_once_uq');
            $t->index(['user_id', 'channel', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_trade_notification_deliveries');
        Schema::dropIfExists('ra_trade_notifications');
        Schema::dropIfExists('ra_trade_notify_prices');
        Schema::table('ra_trade_shop_links', fn (Blueprint $t) => $t->dropColumn('tier'));
        Schema::dropIfExists('ra_trade_notify_settings');
    }
};
