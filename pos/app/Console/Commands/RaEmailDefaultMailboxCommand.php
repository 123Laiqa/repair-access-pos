<?php

namespace App\Console\Commands;

use App\Services\RaPosMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ask for pos@<main domain> for shops that signed up before the switch was on. Lists what it would do unless --apply
 * is given. Creating the address on the hosting still needs RA_EMAIL_PROVISIONING_ENABLED.
 */
final class RaEmailDefaultMailboxCommand extends Command
{
    protected $signature = 'ra:email:default-mailbox {--shop= : Only this shop id} {--apply : Save the requests (otherwise only lists them)}';

    protected $description = 'Ask for the default pos@<main domain> mailbox for approved shops that do not have one yet.';

    public function handle(): int
    {
        if (!RaPosMailbox::defaultOn()) {
            $this->info('The default pos@ mailbox is switched off (RA_EMAIL_DEFAULT_POS_MAILBOX); nothing to do.');
            return self::SUCCESS;
        }
        $shops = DB::table('ra_shops')->where('status', 'approved')
            ->when($this->option('shop'), fn ($q) => $q->where('id', (int) $this->option('shop')))->orderBy('id')->pluck('id');
        foreach ($shops as $shop) {
            $address = RaPosMailbox::address((int) $shop);
            if (!$address) { $this->line("Shop $shop: no domain yet, skipped."); continue; }
            if (DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $address)->exists()) {
                $this->line("Shop $shop: $address is already connected."); continue;
            }
            if (!$this->option('apply')) { $this->line("Shop $shop: would ask for $address."); continue; }
            try {
                $req = RaPosMailbox::requestDefault((int) $shop);
                $this->line("Shop $shop: $address ".($req ? $req->status : 'skipped (no active owner)').'.');
            } catch (\Throwable $e) {
                $this->warn("Shop $shop: $address not saved: ".mb_substr($e->getMessage(), 0, 160));
            }
        }
        return self::SUCCESS;
    }
}
