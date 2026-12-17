<?php

namespace App\Console\Commands;

use App\Services\RaEmailAutoReplies;
use App\Services\RaEmailManagement;
use Illuminate\Console\Command;

/** Checks shop inboxes for switched-on auto-reply rules. Does nothing unless Business Email and Email Management are both on. */
final class RaEmailAutoRepliesCommand extends Command
{
    protected $signature = 'ra:email-auto-replies {--rule= : Only this rule id}';

    protected $description = 'Process opt-in email auto-reply rules (dry runs log only; live rules send one reply per message).';

    public function handle(RaEmailAutoReplies $replies): int
    {
        if (!RaEmailManagement::enabled()) {
            $this->info('Email Management is switched off; nothing to do.');
            return self::SUCCESS;
        }
        $n = $replies->runAll($this->option('rule') ? (int) $this->option('rule') : null);
        $this->info("Would send {$n['would_send']}, sent {$n['sent']}, skipped {$n['skipped']}, failed {$n['failed']}.");
        return self::SUCCESS;
    }
}
