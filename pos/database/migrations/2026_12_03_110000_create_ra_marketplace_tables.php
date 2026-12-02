<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_marketplace_connections')) {
            Schema::create('ra_marketplace_connections', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->string('platform', 20);
                $table->text('encrypted_credentials');
                $table->string('region', 10)->default('uk');
                $table->unsignedBigInteger('stock_branch_id')->nullable();
                $table->boolean('enabled')->default(true);
                $table->boolean('sync_stock')->default(true);
                $table->boolean('sync_prices')->default(false);
                $table->boolean('sync_orders')->default(true);
                $table->boolean('sync_messages')->default(true);
                $table->string('price_source', 10)->default('web');
                $table->timestamp('last_sync_at')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->timestamps();
                $table->unique(['ra_shop_id', 'platform']);
            });
        }
        if (!Schema::hasTable('ra_marketplace_listings')) {
            Schema::create('ra_marketplace_listings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->string('platform', 20);
                $table->string('external_listing_id', 64);
                $table->string('external_sku', 120);
                $table->string('title', 255)->nullable();
                $table->unsignedBigInteger('ra_product_id')->nullable();
                $table->integer('remote_quantity')->nullable();
                $table->unsignedBigInteger('remote_price_pence')->nullable();
                $table->integer('pushed_quantity')->nullable();
                $table->unsignedBigInteger('pushed_price_pence')->nullable();
                $table->timestamp('pushed_at')->nullable();
                $table->timestamps();
                $table->unique(['ra_shop_id', 'platform', 'external_listing_id'], 'ra_mkt_listing_unique');
                $table->index(['ra_shop_id', 'ra_product_id']);
            });
        }
        if (!Schema::hasTable('ra_marketplace_orders')) {
            Schema::create('ra_marketplace_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->string('platform', 20);
                $table->string('external_order_id', 64);
                $table->string('remote_state', 20)->nullable();
                $table->string('status', 20)->default('new');
                $table->string('customer_name', 200)->nullable();
                $table->string('customer_email', 200)->nullable();
                $table->unsignedBigInteger('total_pence')->default(0);
                $table->string('currency', 3)->default('GBP');
                $table->longText('payload');
                $table->boolean('stock_deducted')->default(false);
                $table->string('tracking_number', 64)->nullable();
                $table->string('carrier', 60)->nullable();
                $table->timestamp('ordered_at')->nullable();
                $table->unsignedBigInteger('handled_by')->nullable();
                $table->timestamps();
                $table->unique(['ra_shop_id', 'platform', 'external_order_id'], 'ra_mkt_order_unique');
            });
        }
        if (!Schema::hasTable('ra_marketplace_messages')) {
            Schema::create('ra_marketplace_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->string('platform', 20);
                $table->string('external_thread_id', 64);
                $table->string('external_message_id', 64)->nullable();
                $table->string('external_order_id', 64)->nullable();
                $table->string('direction', 3);
                $table->string('author', 120)->nullable();
                $table->text('body');
                $table->timestamp('sent_at')->nullable();
                $table->unsignedBigInteger('sent_by')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->unique(['ra_shop_id', 'platform', 'external_message_id'], 'ra_mkt_msg_unique');
                $table->index(['ra_shop_id', 'platform', 'external_thread_id'], 'ra_mkt_msg_thread_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['ra_marketplace_messages', 'ra_marketplace_orders', 'ra_marketplace_listings', 'ra_marketplace_connections'] as $t) Schema::dropIfExists($t);
    }
};
