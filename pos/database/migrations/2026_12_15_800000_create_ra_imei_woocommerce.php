<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_device_checks')) Schema::create('ra_device_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->nullable()->constrained('ra_branches')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('imei', 15);
            $t->string('reason', 20);
            $t->unsignedBigInteger('ra_repair_id')->nullable();
            $t->unsignedBigInteger('ra_catalog_buy_intake_id')->nullable();
            $t->string('provider', 30);
            $t->string('result', 20);
            $t->string('provider_reference', 80)->nullable();
            $t->json('details')->nullable();
            $t->unsignedInteger('price_pence')->default(0);
            $t->timestamps();
            $t->index(['ra_shop_id', 'imei']);
            $t->index(['ra_shop_id', 'created_at']);
        });
        if (!Schema::hasTable('ra_woocommerce_connections')) Schema::create('ra_woocommerce_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->string('store_url', 255);
            $t->text('consumer_key_encrypted');
            $t->text('consumer_secret_encrypted');
            $t->foreignId('ra_branch_id')->nullable()->constrained('ra_branches')->nullOnDelete();
            $t->boolean('push_prices')->default(false);
            $t->boolean('active')->default(false);
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_woocommerce_product_links')) Schema::create('ra_woocommerce_product_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_product_id')->constrained('ra_products');
            $t->unsignedBigInteger('woo_product_id')->nullable();
            $t->string('state', 12)->default('pending');
            $t->integer('pushed_quantity')->nullable();
            $t->unsignedBigInteger('pushed_price_pence')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_product_id']);
        });
    }

    public function down(): void
    {
        foreach (['ra_woocommerce_product_links', 'ra_woocommerce_connections', 'ra_device_checks'] as $t) Schema::dropIfExists($t);
    }
};
