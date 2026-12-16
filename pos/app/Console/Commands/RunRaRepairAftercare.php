<?php

namespace App\Console\Commands;

use App\Services\RaRepairAftercare;
use Illuminate\Console\Command;

class RunRaRepairAftercare extends Command
{
    protected $signature = 'ra:repair-aftercare {--limit=50}';
    protected $description = 'Delete passcodes of closed repairs, then queue and send Google review requests (when switched on).';

    public function handle(): int
    {
        // Wiping runs whatever the switches say, so a passcode never outlives its repair.
        $this->info('Passcodes deleted: '.RaRepairAftercare::wipeClosed());
        if (!RaRepairAftercare::reviewsOn()) { $this->warn('Review requests are switched off (RA_REVIEW_REQUESTS).'); return self::SUCCESS; }
        $queued = RaRepairAftercare::queueReviews();
        $c = RaRepairAftercare::sendDue((int) $this->option('limit'));
        $this->info("Review requests queued: {$queued}, sent: {$c['sent']}, skipped: {$c['skipped']}, failed: {$c['failed']}");
        return $c['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
