<?php

namespace App\Console\Commands;

use App\Services\RaDriveStockInbox;
use Illuminate\Console\Command;

/** 0753: one pass over the Drive stock inbox. Saves drafts only; never applies or changes stock. */
class RaStockDraftsDrivePickup extends Command
{
    protected $signature = 'ra:stock-drafts:drive-pickup {--dry-run : Read and check files without saving drafts}';
    protected $description = 'Save new stock CSVs from the approved Drive folder as Stock drafts (drafts only)';

    public function handle(RaDriveStockInbox $inbox): int
    {
        if (!RaDriveStockInbox::active()) { $this->line('Drive pickup is off or not connected.'); return self::SUCCESS; }
        $r = $inbox->run((bool) $this->option('dry-run'));
        $this->line($r['result']);
        return $r['error'] ? self::FAILURE : self::SUCCESS;
    }
}
