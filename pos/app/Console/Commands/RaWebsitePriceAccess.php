<?php

namespace App\Console\Commands;

use App\Services\RaTradeBuyers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Owner's choice (21 Dec): set who sees prices on a shop's trade websites. The shop can change it back in Website settings or Price lists. */
class RaWebsitePriceAccess extends Command
{
    protected $signature = 'ra:website-price-access {shop : POS shop id} {mode : approved, signed_in or open}';

    protected $description = 'Set who can see prices on a shop\'s trade websites';

    public function handle(): int
    {
        $shop = (int) $this->argument('shop');
        $mode = (string) $this->argument('mode');
        if (!isset(RaTradeBuyers::PRICE_ACCESS[$mode]) || !Schema::hasColumn('ra_shop_trade_settings', 'website_price_access')) { $this->error('FAIL: unknown mode or setting not installed; nothing changed.'); return self::FAILURE; }
        if (!DB::table('ra_shops')->where('id', $shop)->exists()) { $this->error("FAIL: no shop $shop; nothing changed."); return self::FAILURE; }
        $before = RaTradeBuyers::websitePriceAccess($shop);
        DB::table('ra_shop_trade_settings')->upsert([['ra_shop_id' => $shop, 'website_price_access' => $mode, 'created_at' => now(), 'updated_at' => now()]], ['ra_shop_id'], ['website_price_access', 'updated_at']);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'action' => 'price_list.website_price_access', 'details' => json_encode(['mode' => $mode, 'before' => $before, 'via' => 'console']), 'created_at' => now(), 'updated_at' => now()]);
        $this->line("Shop $shop: website prices now shown to: ".RaTradeBuyers::PRICE_ACCESS[$mode]." (was: ".RaTradeBuyers::PRICE_ACCESS[$before].').');
        return self::SUCCESS;
    }
}
