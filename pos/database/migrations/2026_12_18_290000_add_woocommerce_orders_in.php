<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// WooCommerce web orders into the POS (behind RA_WOOCOMMERCE_ORDERS, off). Orders are kept in ra_marketplace_orders
// with platform "woocommerce". Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_woocommerce_connections') && !Schema::hasColumn('ra_woocommerce_connections', 'import_orders')) {
            Schema::table('ra_woocommerce_connections', function (Blueprint $t) {
                $t->boolean('import_orders')->default(false);
                $t->timestamp('orders_after')->nullable();
                $t->timestamp('orders_run_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_woocommerce_connections', 'import_orders')) {
            Schema::table('ra_woocommerce_connections', fn (Blueprint $t) => $t->dropColumn(['import_orders', 'orders_after', 'orders_run_at']));
        }
    }
};
