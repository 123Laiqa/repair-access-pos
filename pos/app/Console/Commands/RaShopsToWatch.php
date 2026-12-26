<?php

namespace App\Console\Commands;

use App\Services\Marketing\Social\{BuyerMessages, WatchShops};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Schema};

/** Reads Instagram's numbers for the shops being watched, looks for new names on a Monday when a search company is switched on, and clears old messages. */
class RaShopsToWatch extends Command
{
    protected $signature = 'ra:shops-to-watch {--find : Look for new names now}';
    protected $description = 'Read the shops to watch and tidy the social screens';

    public function handle(): int
    {
        if (!Schema::hasTable('ra_buyer_messages')) return 0;
        $r = WatchShops::readDue(); $old = BuyerMessages::forget();
        // Once a week, and only with the switch on and a key saved.
        $monday = now('Europe/London'); $new = config('ra_social_screens.watch_admin') && ($this->option('find') || ($monday->isMonday() && $monday->hour === 6)) ? WatchShops::find() : 0;
        $this->info("Read $r[read], missed $r[missed], cleared $r[wiped]; $new new names; $old old conversations cleared.");

        return 0;
    }
}
