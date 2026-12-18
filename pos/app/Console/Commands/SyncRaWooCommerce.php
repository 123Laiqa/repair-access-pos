<?php

namespace App\Console\Commands;

use App\Services\Connections\RaWooCommerce;
use Illuminate\Console\Command;

class SyncRaWooCommerce extends Command
{
    protected $signature = 'ra:woocommerce-sync';
    protected $description = 'Push changed stock levels (and prices, where the owner chose) to connected WooCommerce stores. Does nothing while RA_WOOCOMMERCE is off.';

    public function handle(): int
    {
        $c = RaWooCommerce::sync();
        $this->info("Updated {$c['updated']}, unchanged {$c['unchanged']}, not found {$c['not_found']}, failed {$c['failed']}");
        if (RaWooCommerce::ordersOn()) $this->info('New web orders: '.RaWooCommerce::importOrders());
        return self::SUCCESS;
    }
}
