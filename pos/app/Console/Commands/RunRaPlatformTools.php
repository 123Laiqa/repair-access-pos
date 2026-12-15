<?php

namespace App\Console\Commands;

use App\Services\Platform\{RaEmailReports, RaWebhooks};
use Illuminate\Console\Command;

class RunRaPlatformTools extends Command
{
    protected $signature = 'ra:platform-run {--limit=100}';
    protected $description = 'Queue and send shop webhooks, then send due email reports (each only when switched on).';

    public function handle(): int
    {
        if (RaWebhooks::available()) {
            $q = RaWebhooks::collect();
            [$ok, $bad] = RaWebhooks::deliverDue((int) $this->option('limit'));
            $this->info("Webhooks queued: {$q}, delivered: {$ok}, failed attempts: {$bad}");
        } else {
            $this->warn('Webhooks are switched off (RA_WEBHOOKS).');
        }
        if (RaEmailReports::available()) $this->info('Email reports sent: '.RaEmailReports::sendDue());
        else $this->warn('Email reports are switched off (RA_EMAIL_REPORTS).');
        return self::SUCCESS;
    }
}
