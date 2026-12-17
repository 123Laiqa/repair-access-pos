<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trade website batch 2 (16 Dec 2026). Additive and reversible; behind RA_TRADE_WEBSITE_ENABLED and
 * RA_TRADE_ACCOUNTS_ENABLED (both off).
 * - ra_trade_buyer_accounts gains the application details and trade terms (existing rows stay approved/revoked).
 * - ra_price_list_breaks: quantity breaks per price list.
 * - ra_trade_web_orders and lines: pay-on-account orders from approved trade accounts.
 */
return new class extends Migration
{
    private const BUYER_COLUMNS = ['company_name', 'company_number', 'vat_number', 'contact_name', 'phone', 'address', 'note',
        'price_list_id', 'pay_on_account', 'min_order_pence', 'reviewed_at', 'review_note'];

    public function up(): void
    {
        if (!Schema::hasColumn('ra_trade_buyer_accounts', 'company_name')) {
            Schema::table('ra_trade_buyer_accounts', function (Blueprint $t) {
                $t->string('company_name', 160)->nullable();
                $t->string('company_number', 20)->nullable();
                $t->string('vat_number', 32)->nullable();
                $t->string('contact_name', 100)->nullable();
                $t->string('phone', 40)->nullable();
                $t->string('address', 300)->nullable();
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('price_list_id')->nullable();
                $t->boolean('pay_on_account')->default(false);
                $t->unsignedInteger('min_order_pence')->default(0);
                $t->dateTime('reviewed_at')->nullable();
                $t->string('review_note', 300)->nullable();
            });
        }
        if (!Schema::hasTable('ra_price_list_breaks')) {
            Schema::create('ra_price_list_breaks', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('price_list_id');
                $t->unsignedInteger('min_qty');
                $t->unsignedSmallInteger('discount_bps');
                $t->timestamps();
                $t->unique(['price_list_id', 'min_qty'], 'ra_price_list_breaks_uq');
                $t->index('ra_shop_id', 'ra_price_list_breaks_shop_idx');
            });
        }
        if (!Schema::hasTable('ra_trade_web_orders')) {
            Schema::create('ra_trade_web_orders', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('ra_branch_id');
                $t->unsignedBigInteger('trade_buyer_id');
                $t->unsignedBigInteger('storefront_account_id');
                $t->string('reference', 24);
                $t->string('po_reference', 60)->nullable();
                $t->string('status', 20)->default('new'); // new | accepted | cancelled
                $t->string('payment', 20)->default('on_account');
                $t->unsignedBigInteger('price_list_id')->nullable();
                $t->string('price_list_name', 80)->nullable();
                $t->string('company_name', 160)->nullable();
                $t->string('vat_number', 32)->nullable();
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('subtotal_ex_vat_pence');
                $t->unsignedBigInteger('vat_pence');
                $t->unsignedBigInteger('total_pence');
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->dateTime('reviewed_at')->nullable();
                $t->timestamps();
                $t->unique('reference', 'ra_trade_web_orders_ref_uq');
                $t->index(['ra_shop_id', 'status'], 'ra_trade_web_orders_shop_idx');
            });
        }
        if (!Schema::hasTable('ra_trade_web_order_lines')) {
            Schema::create('ra_trade_web_order_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_trade_web_order_id');
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('ra_product_id');
                $t->string('name', 180);
                $t->unsignedInteger('quantity');
                $t->unsignedBigInteger('unit_ex_vat_pence');
                $t->unsignedBigInteger('line_ex_vat_pence');
                $t->unsignedSmallInteger('vat_bps');
                $t->unsignedBigInteger('line_vat_pence');
                $t->timestamps();
                $t->index('ra_trade_web_order_id', 'ra_trade_web_lines_order_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_trade_web_order_lines');
        Schema::dropIfExists('ra_trade_web_orders');
        Schema::dropIfExists('ra_price_list_breaks');
        if (Schema::hasColumn('ra_trade_buyer_accounts', 'company_name')) {
            Schema::table('ra_trade_buyer_accounts', function (Blueprint $t) {
                $t->dropColumn(self::BUYER_COLUMNS);
            });
        }
    }
};
