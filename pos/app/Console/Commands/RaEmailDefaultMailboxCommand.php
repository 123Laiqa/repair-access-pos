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
    protected $signature = 'ra:email:default-mailbox {--shop= : Only this shop id} {--apply : Save the requests (otherwise only lists them)} {--hosting : In the list, also say whether the domain and address are on our hosting} {--reset-existing : With --apply --hosting: where pos@ already exists on our hosting, reset its password and connect it (owner-approved; signs out devices using it). The new password is saved encrypted and never printed.}';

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
            $note = $this->option('hosting') ? self::hostingNote($address) : null;
            $last = DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->where('address', $address)->orderByDesc('id')->first();
            if ($last && $note !== null) $note .= ' [last request: '.$last->status.($last->last_error ? ' - '.$last->last_error : '').']';
            if (!$this->option('apply')) { $this->line("Shop $shop: would ask for $address.".($note ? ' '.$note : '')); continue; }
            // With --hosting, apply only where the address can really be created now; everything else is left alone.
            $reset = $note !== null && $this->option('reset-existing') && str_contains($note, 'already exists on hosting');
            if ($note !== null && !$reset && !str_contains($note, 'would be created')) { $this->line("Shop $shop: $address left alone $note."); continue; }
            try {
                $req = RaPosMailbox::requestDefault((int) $shop, $reset);
                $this->line("Shop $shop: $address ".($req ? $req->status.($req->last_error ? ' ('.$req->last_error.')' : '') : 'skipped (no active owner)').'.');
            } catch (\Throwable $e) {
                $this->warn("Shop $shop: $address not saved: ".mb_substr($e->getMessage(), 0, 160));
            }
        }
        return self::SUCCESS;
    }

    /** Read-only WHM lookup for the preview: will creating this address work? */
    private static function hostingNote(string $address): string
    {
        [, $domain] = explode('@', $address, 2);
        try {
            $whm = app(\App\Services\Hosting\WhmHostingDriver::class);
            $acc = array_values(array_filter($whm->findDomain($domain), fn ($a) => empty($a['suspended'])));
            if (count($acc) !== 1) return '[domain not on our hosting: would fail, nothing created]';
            return in_array($address, $whm->mailboxes((string) $acc[0]['user'], $domain), true)
                ? '[already exists on hosting: needs its password or a reset]' : '[on our hosting: would be created and connected]';
        } catch (\Throwable $e) {
            return '[hosting not checked: '.class_basename($e).']';
        }
    }
}
