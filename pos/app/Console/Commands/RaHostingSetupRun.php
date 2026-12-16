<?php

namespace App\Console\Commands;

use App\Services\RaHostingAutoSetup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Works through queued signup auto-setups. Does nothing while RA_HOSTING_AUTOSETUP_ENABLED is off. */
class RaHostingSetupRun extends Command
{
    protected $signature = 'ra:hosting-setup {--sync : Also read the domain list from the reseller account first}';
    protected $description = 'Run queued POS auto-setups through the hosting connection';

    public function handle(RaHostingAutoSetup $setup): int
    {
        if (!RaHostingAutoSetup::enabled()) {
            $this->info('Signup auto-setup is off.');
            return self::SUCCESS;
        }
        if ($this->option('sync')) $this->info($setup->syncDomains().' new domain(s) from the reseller account.');
        $ids = DB::table('ra_hosting_setups')->where('status', 'queued')->orderBy('id')->limit(50)->pluck('id');
        foreach ($ids as $id) {
            $s = $setup->run((int) $id);
            $this->line($s->pos_host.': '.$s->status);
        }
        $this->info($ids->count().' setup(s) run.');
        return self::SUCCESS;
    }
}
