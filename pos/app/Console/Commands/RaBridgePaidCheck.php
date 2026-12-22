<?php

namespace App\Console\Commands;

use App\Services\Hosting\WhmHostingDriver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stripe website checkout follow-up (21 Dec release): a shop website hosted on its own cPanel forwards storefront paths to
 * the POS through ra-bridge.php. Its .htaccess must forward shop-paid.php too, or customers land on a 404 after paying.
 *
 * Default: read-only. Lists every bridged site (Super Admin > Frontend sites) and says whether its .htaccess already
 * forwards shop-paid.php. With --apply and --hosts, and only for those hosts, it saves a dated copy of .htaccess next to
 * it and adds shop-paid.php to the one ra-bridge.php rule; nothing else in the file changes. --undo puts the copy back.
 * Never touches the PhoneLabs testweb site.
 */
class RaBridgePaidCheck extends Command
{
    protected $signature = 'ra:bridge-paid {--apply} {--undo} {--hosts=}';
    protected $description = 'Bridged shop websites: check (or, for named hosts, add) shop-paid.php in .htaccess';

    private const NEVER = ['testweb.phonelabsburnley.co.uk'];
    /** shop-request.php written as \.php, [.]php or .php in the rule. */
    private const REQ = '/shop-request(\\\\\.|\[\.\]|\.)php/';
    private const BACKUP = '.htaccess.before-shop-paid';

    public function handle(WhmHostingDriver $whm): int
    {
        if (!Schema::hasTable('ra_frontend_sites')) {
            $this->line('No frontend sites table; nothing to check.');
            return self::SUCCESS;
        }
        $write = $this->option('apply') || $this->option('undo');
        $named = array_values(array_filter(array_map(fn ($h) => strtolower(trim($h)), explode(',', (string) $this->option('hosts')))));
        if ($write && $named === []) {
            $this->line('FAIL: --apply/--undo need --hosts=host1,host2; nothing changed');
            return self::FAILURE;
        }
        $sites = DB::table('ra_frontend_sites')->orderBy('host')->get(['host', 'ra_shop_id', 'status', 'storefront_enabled', 'last_seen_at']);
        if ($sites->isEmpty()) $this->line('No bridged sites are registered.');
        foreach ($sites as $s) {
            $host = strtolower((string) $s->host);
            $label = $host.' (shop '.$s->ra_shop_id.', '.$s->status.($s->storefront_enabled ? ', storefront on' : ', storefront off').', last seen '.($s->last_seen_at ?? 'never').')';
            if (in_array($host, self::NEVER, true)) { $this->line($label.': skipped (never touched)'); continue; }
            if ($write && !in_array($host, $named, true)) { $this->line($label.': not named, left alone'); continue; }
            try {
                $acct = $whm->findDomain(preg_replace('/^www\./', '', $host))[0] ?? null;
            } catch (\Throwable $e) {
                $this->line($label.': WHM failed ('.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token', ''), '***', $e->getMessage()), 0, 120).')');
                continue;
            }
            if (!$acct) { $this->line($label.': not on an account our WHM login owns, check by hand'); continue; }
            $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$acct['user'].'/';
            $dir = str_starts_with($acct['docroot'], $home) ? substr($acct['docroot'], strlen($home)) : 'public_html';
            try {
                $this->one($whm, $acct['user'], $dir, $label);
            } catch (\Throwable $e) {
                $this->line($label.': failed ('.mb_substr($e->getMessage(), 0, 120).'), nothing changed');
            }
        }
        if (!$write) $this->line('Read-only check: nothing was changed.');
        return self::SUCCESS;
    }

    private function one(WhmHostingDriver $whm, string $user, string $dir, string $label): void
    {
        $c = $whm->readFile($user, $dir, '.htaccess');
        if ($this->option('undo')) {
            $b = $whm->readFile($user, $dir, self::BACKUP);
            if ($b === null || $b === '') { $this->line($label.': no saved copy, nothing changed'); return; }
            $whm->writeFile($user, $dir, '.htaccess', $b);
            $this->line($label.': .htaccess put back from '.self::BACKUP);
            return;
        }
        if ($c === null || !str_contains($c, 'ra-bridge.php')) { $this->line($label.': no ra-bridge.php rule in .htaccess'); return; }
        if (str_contains($c, 'shop-paid')) { $this->line($label.': OK, already forwards shop-paid.php'); return; }
        $lines = preg_split("/(\r\n|\n)/", $c);
        $at = array_keys(array_filter($lines, fn ($l) => preg_match('/^\s*Rewrite(Rule|Cond)\b/', $l) && preg_match(self::REQ, $l)));
        if (!$this->option('apply')) {
            $this->line($label.': MISSING shop-paid.php (would be added)');
            foreach (array_slice(array_values(array_filter($lines, fn ($l) => preg_match('/^\s*Rewrite(Rule|Cond)\b/', $l))), 0, 15) as $l) $this->line('  rule: '.mb_substr(trim($l), 0, 300));
            return;
        }
        $hits = count($at);
        if ($hits === 1) {
            $i = $at[0];
            $lines[$i] = preg_replace_callback(self::REQ, fn ($m) => 'shop-paid'.$m[1].'php|'.$m[0], $lines[$i], 1);
        }
        if ($hits !== 1) { $this->line($label.': rule not in the expected shape ('.$hits.' matches), nothing changed'); return; }
        $nl = str_contains($c, "\r\n") ? "\r\n" : "\n";
        $whm->writeFile($user, $dir, self::BACKUP, $c);
        $whm->writeFile($user, $dir, '.htaccess', implode($nl, $lines));
        $this->line($label.': added shop-paid.php (copy saved as '.self::BACKUP.')');
    }
}
