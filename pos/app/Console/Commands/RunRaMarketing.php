<?php

namespace App\Console\Commands;

use App\Services\RaMarketing;
use Illuminate\Console\Command;

class RunRaMarketing extends Command
{
    protected $signature = 'ra:marketing-run {--ads : Also pull Google Ads figures} {--limit=20}';
    protected $description = 'Marketing Studio: finish AI designs, publish owner-approved posts and (with --ads) pull Google Ads figures.';

    public function handle(): int
    {
        if (!RaMarketing::enabled()) {
            $this->warn('Marketing Studio is switched off (RA_MARKETING_ENABLED). Nothing done.');
            return self::SUCCESS;
        }
        $limit = max(1, min(100, (int) $this->option('limit')));
        $d = RaMarketing::runDesigns($limit);
        $this->info("Designs done={$d['done']} running={$d['running']} failed={$d['failed']}");
        $p = RaMarketing::publishDue($limit);
        $this->info("Posts published={$p['published']} failed={$p['failed']} sent_to_gbp={$p['gbp']}");
        if ($this->option('ads')) {
            [$ok, $bad] = RaMarketing::syncAds();
            $this->info("Google Ads synced={$ok} failed={$bad}");
        }
        return self::SUCCESS;
    }
}
