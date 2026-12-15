<?php

namespace App\Console\Commands;

use App\Services\RaSms;
use Illuminate\Console\Command;

class SendRaRepairStatusSms extends Command
{
    protected $signature = 'ra:repair-status-sms {--limit=50} {--scan-only}';
    protected $description = 'Queue and send SMS repair updates to customers who opted in (needs RA_SMS_ENABLED)';

    public function handle(): int
    {
        if (!RaSms::available()) {
            $this->warn('SMS is switched off (RA_SMS_ENABLED). Nothing queued or sent.');
            return self::SUCCESS;
        }
        $limit = max(1, min(200, (int) $this->option('limit')));
        $this->info('SMS queued: '.RaSms::scan($limit));
        if ($this->option('scan-only')) return self::SUCCESS;
        $c = RaSms::deliver($limit);
        $this->info("Sent={$c['sent']} Failed={$c['failed']} NoCredit={$c['no_credit']} Cancelled={$c['cancelled']} Provider=".RaSms::provider()->name());
        return $c['failed'] ? 1 : self::SUCCESS;
    }
}
