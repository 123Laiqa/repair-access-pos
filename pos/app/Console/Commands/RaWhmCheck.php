<?php

namespace App\Console\Commands;

use App\Services\Hosting\WhmHostingDriver;
use Illuminate\Console\Command;

/**
 * Read-only WHM check for the release tool: says which RA_WHM_* settings are present (never their values), then lists
 * accounts and prints only how many there are. It creates, changes and deletes nothing.
 */
class RaWhmCheck extends Command
{
    protected $signature = 'ra:whm-check';
    protected $description = 'Read-only: check the WHM connection (settings present, account count)';

    public function handle(): int
    {
        foreach (['host', 'user', 'token'] as $k) {
            $this->line('RA_WHM_'.strtoupper($k).': '.((string) config('ra_hosting_setup.whm.'.$k, '') !== '' ? 'set' : 'MISSING'));
        }
        $this->line('RA_WHM_PORT: '.(int) config('ra_hosting_setup.whm.port', 2087));
        try {
            $n = app(WhmHostingDriver::class)->accountCount();
        } catch (\Throwable $e) {
            $this->line('WHM=failed ('.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token', ''), '***', $e->getMessage()), 0, 200).')');
            return self::FAILURE;
        }
        $this->line('WHM=connected, accounts visible: '.$n);
        return self::SUCCESS;
    }
}
