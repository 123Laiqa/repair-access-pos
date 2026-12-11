<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Creates a draft-only agent key for Stock drafts. Shows the key once; only its hash goes in .env. */
class RaStockDraftsAgentToken extends Command
{
    protected $signature = 'ra:stock-drafts-agent-token {--allow-production : Needed to make a key on a production install}';
    protected $description = 'Create a draft-only agent key for Super Admin stock drafts (prints the key once and the .env line with its hash)';

    public function handle(): int
    {
        if (app()->environment('production') && !$this->option('allow-production')) {
            $this->error('This is a production install. Agent hand-offs are for staging tests; pass --allow-production only with the owner\'s approval.');
            return self::FAILURE;
        }
        $token = 'rasd_'.bin2hex(random_bytes(24));
        $this->line('Agent key (shown once; put it in the agent\'s own secret store, never in Drive, chat or .env):');
        $this->line($token);
        $this->newLine();
        $this->line('Add this line to .env, then run php artisan config:clear:');
        $this->line('RA_STOCK_DRAFTS_AGENT_TOKEN_SHA256='.hash('sha256', $token));
        return self::SUCCESS;
    }
}
