<?php

namespace App\Console\Commands;

use App\Services\BusinessEmail\MailboxProvisioner;
use App\Services\Hosting\WhmHostingDriver;
use App\Services\RaEmailManagement;
use App\Services\RaPosMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Read-only: why a shop's pos@ mailbox is or is not working. Prints no password, token or message content. */
class RaMailboxCheck extends Command
{
    protected $signature = 'ra:mailbox-check {shop : POS shop id} {--hosting : Also ask WHM whether the domain and the pos@ address exist}
        {--send-test : Send one test message from pos@ to pos@ itself through its connected mailbox and show the public SPF/DKIM/DMARC records}';

    protected $description = 'Read-only check of a shop\'s pos@ mailbox setup';

    public function handle(MailboxProvisioner $provisioner): int
    {
        $shop = (int) $this->argument('shop');
        $yn = fn ($b) => $b ? 'yes' : 'no';
        $this->line('switches: business_email='.$yn(config('ra_business_email.enabled')).' email_management='.$yn(RaEmailManagement::enabled())
            .' default_pos_mailbox='.$yn(config('ra_business_email.default_pos_mailbox')).' provisioning='.$yn(config('ra_business_email.provisioning_enabled'))
            .' hosting_driver='.config('ra_hosting_setup.driver').' provisioner_configured='.$yn($provisioner->configured()));
        $this->line('domains: signup='.(RaPosMailbox::signupDomain($shop) ?? '-').' website='.(implode(',', RaEmailManagement::verifiedDomains($shop)) ?: '-').' pos address='.(RaPosMailbox::address($shop) ?? '-'));
        $owner = DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->count();
        $this->line("active owners: $owner");
        foreach (DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->get() as $b) $this->line("mailbox: $b->email status=$b->status");
        foreach (RaEmailManagement::requests($shop) as $r) $this->line("request: $r->address status=$r->status attempts=".($r->attempts ?? 0).' error='.($r->last_error ?: '-'));
        if ($this->option('hosting') && ($addr = RaPosMailbox::address($shop))) {
            [, $domain] = explode('@', $addr, 2);
            // Public DNS only: where the domain's mail goes, and where mail.<domain> points.
            $mx = array_map(fn ($r) => $r['target'] ?? '?', @dns_get_record($domain, DNS_MX) ?: []);
            $this->line('dns: MX '.($mx ? implode(', ', $mx) : 'none').'; mail.'.$domain.' -> '.(gethostbyname('mail.'.$domain) ?: '?').'; pos.'.$domain.' -> '.(gethostbyname('pos.'.$domain) ?: '?'));
            try {
                $whm = app(WhmHostingDriver::class);
                $acc = $whm->findDomain($domain);
                $this->line('hosting: cPanel accounts with '.$domain.': '.count($acc).(count($acc) ? ' (suspended: '.count(array_filter($acc, fn ($a) => !empty($a['suspended']))).')' : ''));
                if (count($acc) === 1) {
                    $exists = in_array($addr, $whm->mailboxes((string) $acc[0]['user'], $domain), true);
                    $this->line('hosting: '.$addr.' already exists on the hosting: '.$yn($exists));
                    // The real settings cPanel gives mail apps, to compare with the POS defaults (no password involved).
                    if ($exists) {
                        $c = $whm->mailClientSettings((string) $acc[0]['user'], $addr);
                        $this->line('cpanel mail settings: incoming '.($c['inbox_host'] ?? '?').':'.($c['inbox_port'] ?? '?').' ('.($c['inbox_service'] ?? '?').')'
                            .'; outgoing '.($c['smtp_host'] ?? '?').':'.($c['smtp_port'] ?? '?'));
                        $this->line('pos defaults: '.json_encode(array_intersect_key((array) RaEmailManagement::hostedServer($shop, $addr), array_flip(['imap_host', 'imap_port', 'imap_encryption', 'smtp_host', 'smtp_port', 'smtp_encryption']))));
                    }
                }
            } catch (\Throwable $e) {
                $this->line('hosting: could not ask WHM ('.class_basename($e).')');
            }
        }
        if ($this->option('send-test') && ($addr = RaPosMailbox::address($shop))) $this->sendTest($shop, $addr);
        $this->line($this->option('send-test') ? 'Nothing was changed apart from the one test message.' : 'Read-only: nothing was changed.');
        return self::SUCCESS;
    }

    /** One message from pos@ to itself (never to anyone else), then the public records receivers use to trust it. */
    private function sendTest(int $shop, string $addr): void
    {
        [, $domain] = explode('@', $addr, 2);
        $mb = DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $addr)->where('status', 'connected')->first();
        if (!$mb) { $this->line('send test: skipped, '.$addr.' is not connected in the POS.'); }
        else {
            try {
                $cfg = app(\App\Services\RaBusinessEmail::class)->cfg($mb);
                $email = (new \Symfony\Component\Mime\Email())->from($addr)->to($addr)
                    ->subject('POS test message '.now()->format('Y-m-d H:i').' UTC')
                    ->text("Test from the POS: checking that $addr can send through ".$cfg['smtp_host'].'. No action needed.');
                [$id] = app(\App\Services\BusinessEmail\MailConnector::class)->send($cfg, $email);
                $this->line('send test: sent from '.$addr.' to itself through '.$cfg['smtp_host'].':'.$cfg['smtp_port'].' ('.$cfg['smtp_encryption'].'), message id '.($id ?: '?'));
            } catch (\Throwable $e) {
                $this->line('send test: FAILED - '.$e->getMessage());
            }
        }
        $txt = fn (string $n) => array_values(array_filter(array_map(fn ($r) => $r['txt'] ?? implode('', $r['entries'] ?? []), @dns_get_record($n, DNS_TXT) ?: [])));
        $spf = array_values(array_filter($txt($domain), fn ($t) => str_starts_with(strtolower($t), 'v=spf1')));
        $this->line('dns: SPF '.($spf ? implode(' | ', $spf) : 'none'));
        $dkim = array_values(array_filter($txt('default._domainkey.'.$domain), fn ($t) => str_contains(strtolower($t), 'p=')));
        $this->line('dns: DKIM default._domainkey '.($dkim ? 'published' : 'none'));
        $dmarc = array_values(array_filter($txt('_dmarc.'.$domain), fn ($t) => str_starts_with(strtolower($t), 'v=dmarc1')));
        $this->line('dns: DMARC '.($dmarc ? implode(' | ', $dmarc) : 'none'));
        $this->line('dns: mail.'.$domain.' -> '.(gethostbyname('mail.'.$domain) ?: '?').'; backend.'.$domain.' -> '.(gethostbyname('backend.'.$domain) ?: '?'));
    }
}
