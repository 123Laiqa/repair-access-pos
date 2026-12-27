<?php

namespace App\Console\Commands;

use App\Services\Prices\RaPriceSearch;
use Illuminate\Console\Command;

/** One shop's own price search that is due. Does nothing unless RA_OWN_PRICE_SEARCH_SHOPS names a shop. */
class RaOwnPriceSearch extends Command
{
    protected $signature = 'ra:own-price-search';
    protected $description = 'Read the websites a shop chose for its own price search, when one is due';

    public function handle(): int
    {
        if (!$s = RaPriceSearch::due()) return self::SUCCESS;
        $x = RaPriceSearch::run($s);
        $this->line("websites {$x['sites']}, prices {$x['found']}, filled {$x['filled']}");
        return self::SUCCESS;
    }
}
