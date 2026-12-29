<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A shop's own trade website: the site and its settings, website prices, the shops that sign up, their orders and checkout holds. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_trade_sites')) Schema::create('ra_trade_sites', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('web_shop_id')->unique();
            $t->unsignedBigInteger('stock_shop_id')->unique();
            $t->unsignedBigInteger('ra_branch_id');
            $t->text('settings');
            $t->unsignedTinyInteger('live_design')->nullable();
            $t->string('live_host', 190)->nullable();
            $t->text('live_files')->nullable();
            $t->dateTime('live_at')->nullable();
            $t->unsignedBigInteger('live_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_trade_site_lines')) Schema::create('ra_trade_site_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_trade_site_id');
            $t->string('line_key', 40);
            $t->unsignedInteger('price_pence')->nullable();
            $t->boolean('hidden')->default(false);
            $t->timestamps();
            $t->unique(['ra_trade_site_id', 'line_key'], 'ra_trade_site_lines_unique');
        });
        if (!Schema::hasTable('ra_trade_site_buyers')) Schema::create('ra_trade_site_buyers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_trade_site_id');
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_customer_id')->nullable()->index();
            $t->string('email', 190);
            $t->string('password');
            $t->string('business', 160);
            $t->string('contact', 120);
            $t->string('phone', 60);
            $t->string('address', 500);
            $t->string('company_number', 20)->nullable();
            $t->string('vat_number', 20)->nullable();
            $t->string('note', 1000)->nullable();
            $t->string('status', 20)->default('waiting');
            $t->unsignedInteger('min_order_pence')->default(0);
            $t->boolean('on_account')->default(false);
            $t->unsignedInteger('credit_limit_pence')->default(0);
            $t->string('reset_hash', 64)->nullable();
            $t->dateTime('reset_until')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->dateTime('last_seen_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_trade_site_id', 'email'], 'ra_trade_site_buyers_email');
        });
        if (!Schema::hasTable('ra_trade_site_orders')) Schema::create('ra_trade_site_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_trade_site_id');
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_trade_site_buyer_id')->index();
            $t->unsignedBigInteger('ra_phone_order_id')->unique();
            $t->uuid('request_key')->unique();
            $t->string('ship', 20);
            $t->unsignedInteger('ship_pence')->default(0);
            $t->unsignedInteger('goods_pence');
            $t->string('pay', 20);
            $t->string('po', 60)->nullable();
            $t->string('stage', 20)->default('placed');
            $t->string('tracking', 120)->nullable();
            $t->text('lines');
            $t->dateTime('paid_at')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('received_at')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_trade_site_holds')) Schema::create('ra_trade_site_holds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_trade_site_id');
            $t->unsignedBigInteger('ra_trade_site_buyer_id');
            $t->string('line_key', 40);
            $t->unsignedInteger('quantity');
            $t->dateTime('until')->index();
            $t->unique(['ra_trade_site_buyer_id', 'line_key'], 'ra_trade_site_holds_unique');
        });
        if (!Schema::hasTable('ra_trade_site_tickets')) Schema::create('ra_trade_site_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_trade_site_id');
            $t->unsignedBigInteger('user_id');
            $t->string('hash', 64)->unique();
            $t->dateTime('until');
            $t->dateTime('used_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['tickets', 'holds', 'orders', 'buyers', 'lines'] as $n) Schema::dropIfExists("ra_trade_site_$n");
        Schema::dropIfExists('ra_trade_sites');
    }
};
