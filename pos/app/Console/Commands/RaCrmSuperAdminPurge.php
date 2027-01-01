<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RaCrmSuperAdminPurge extends Command
{
    protected $signature = 'ra:crm-super-admin-purge';
    protected $description = 'Purge expired CRM Super Admin navigation code hashes and nonces after 24 hours';

    public function handle(): int
    {
        if (!Schema::hasTable('ra_crm_super_admin_handoffs')) return self::SUCCESS;
        $count = DB::table('ra_crm_super_admin_handoffs')->where('expires_at', '<', now()->timestamp - 86400)->delete();
        $this->info('Expired handovers removed: '.$count);
        return self::SUCCESS;
    }
}
