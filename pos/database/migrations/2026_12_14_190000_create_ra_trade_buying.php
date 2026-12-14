<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trade POS batch 2 (14 Dec 2026, staging): invited shops order from the trader who invited them.
// Additive. What a shop may buy is off until the trader ticks it. Orders are requests only:
// no stock, sale, invoice or payment is created.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_trade_shop_links') && !Schema::hasColumn('ra_trade_shop_links', 'offer_parts')) {
            Schema::table('ra_trade_shop_links', function (Blueprint $t) {
                $t->boolean('offer_parts')->default(false);
                $t->boolean('offer_accessories')->default(false);
                $t->boolean('offer_devices')->default(false);
                $t->unsignedBigInteger('price_list_id')->nullable();   // one of the trader's own named price lists
                $t->timestamp('offer_changed_at')->nullable();
                $t->unsignedBigInteger('offer_changed_by')->nullable();
            });
        }
        if (!Schema::hasTable('ra_trade_orders')) Schema::create('ra_trade_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id');
            $t->unsignedBigInteger('buyer_shop_id');
            $t->unsignedBigInteger('placed_by');
            $t->string('request_key', 64);
            $t->string('status', 16)->default('requested');      // requested, accepted, rejected, cancelled
            $t->string('price_list_name', 80)->nullable();
            $t->unsignedInteger('lines_count');
            $t->unsignedBigInteger('total_pence');
            $t->text('buyer_note')->nullable();
            $t->text('trader_note')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->unique(['buyer_shop_id', 'request_key']);
            $t->index(['trader_shop_id', 'status']);
            $t->index(['buyer_shop_id', 'created_at']);
        });
        if (!Schema::hasTable('ra_trade_order_lines')) Schema::create('ra_trade_order_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trade_order_id');
            $t->unsignedBigInteger('ra_product_id');               // the trader's product
            $t->string('line', 12);                                // part, accessory, device
            $t->string('sku', 100);
            $t->string('name', 180);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price_pence');            // price agreed when the order was placed
            $t->unsignedBigInteger('line_total_pence');
            $t->timestamps();
            $t->index('trade_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_trade_order_lines');
        Schema::dropIfExists('ra_trade_orders');
        if (Schema::hasTable('ra_trade_shop_links') && Schema::hasColumn('ra_trade_shop_links', 'offer_parts')) {
            Schema::table('ra_trade_shop_links', fn (Blueprint $t) => $t->dropColumn(['offer_parts', 'offer_accessories', 'offer_devices', 'price_list_id', 'offer_changed_at', 'offer_changed_by']));
        }
    }
};
