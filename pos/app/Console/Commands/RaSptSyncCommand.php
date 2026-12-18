<?php

namespace App\Console\Commands;

use App\Services\Spt\RaSptSync;
use Illuminate\Console\Command;

/** Runs the POS <-> SPT two-way sync for the allowlisted shops (counts only in the output). */
class RaSptSyncCommand extends Command
{
    protected $signature = 'ra:spt-sync {--dry-run : Work out the changes, write nothing}';

    protected $description = 'Two-way sync of linked SPT products (stock, name, SKU, shown, prices); off unless RA_SPT_SYNC_ENABLED';

    public function handle(RaSptSync $sync): int
    {
        foreach (array_map('intval', (array) config('ra_spt.shop_ids', [])) as $shop) {
            $c = $sync->run($shop, null, (bool) $this->option('dry-run'));
            $this->line("shop $shop: ".implode(', ', array_map(fn ($k, $v) => "$k=$v", array_keys($c), $c)));
        }
        return self::SUCCESS;
    }
}
