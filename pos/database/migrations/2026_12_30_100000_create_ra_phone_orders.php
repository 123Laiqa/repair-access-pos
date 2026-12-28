<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Orders from customers, taken before the phones are picked, and other currencies with the rate used. The books stay in pounds. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_phone_orders')) Schema::create('ra_phone_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_customer_id')->nullable()->index();
            $t->unsignedBigInteger('user_id');
            $t->string('status', 12)->default('open'); // open, done, cancelled
            $t->date('ordered_on');
            $t->string('sale_type', 40)->nullable();
            $t->string('note', 1000)->nullable();
            $t->string('discount', 20)->nullable();
            $t->string('discount_type', 10)->default('pounds');
            $t->char('currency', 3)->nullable();
            $t->unsignedBigInteger('rate_micro')->nullable();
            $t->unsignedInteger('quantity')->default(0);
            $t->unsignedBigInteger('goods_pence')->default(0);
            $t->unsignedBigInteger('off_pence')->default(0);
            $t->uuid('request_key');
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key'], 'ra_phone_orders_key');
            $t->index(['ra_shop_id', 'status'], 'ra_phone_orders_status');
        });
        if (!Schema::hasTable('ra_phone_order_lines')) Schema::create('ra_phone_order_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_phone_order_id')->index();
            $t->unsignedBigInteger('ra_product_id')->index();
            $t->string('name', 180);
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('picked')->default(0);
            $t->unsignedBigInteger('price_minor'); // in the order's currency
            $t->string('tax', 12)->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_phone_order_sales')) Schema::create('ra_phone_order_sales', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_sale_id')->primary();
            $t->unsignedBigInteger('ra_phone_order_id')->index();
            $t->timestamp('created_at')->nullable();
        });
        // The last rate each shop typed for a currency, offered next time.
        if (!Schema::hasTable('ra_trade_rates')) Schema::create('ra_trade_rates', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id');
            $t->char('code', 3);
            $t->unsignedBigInteger('rate_micro');
            $t->timestamp('updated_at')->nullable();
            $t->primary(['ra_shop_id', 'code']);
        });
        foreach (['ra_sale_extras', 'ra_phone_batches'] as $n) if (!Schema::hasColumn($n, 'currency')) Schema::table($n, function (Blueprint $t) {
            $t->char('currency', 3)->nullable();
            $t->unsignedBigInteger('rate_micro')->nullable();
            $t->unsignedBigInteger('currency_minor')->nullable();
        });
        if (!Schema::hasColumn('ra_trade_accounts', 'currency')) Schema::table('ra_trade_accounts', fn (Blueprint $t) => $t->char('currency', 3)->nullable());
    }

    public function down(): void
    {
        foreach (['ra_phone_order_sales', 'ra_phone_order_lines', 'ra_phone_orders', 'ra_trade_rates'] as $t) Schema::dropIfExists($t);
        foreach (['ra_sale_extras', 'ra_phone_batches'] as $n) if (Schema::hasColumn($n, 'currency')) Schema::table($n, fn (Blueprint $t) => $t->dropColumn(['currency', 'rate_micro', 'currency_minor']));
        if (Schema::hasColumn('ra_trade_accounts', 'currency')) Schema::table('ra_trade_accounts', fn (Blueprint $t) => $t->dropColumn('currency'));
    }
};
