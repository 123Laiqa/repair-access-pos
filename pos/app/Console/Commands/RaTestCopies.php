<?php

namespace App\Console\Commands;

use App\Services\Phones\OldRecords;
use App\Models\{RaBranch, RaShop, User};
use App\Services\Hosting\{PublicNetProbe, RaCpanelProvisioner, RaNetProbe};
use App\Services\RaHostingAutoSetup;
use App\Support\{RaFrontendSites, TestCopy};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Crypt, DB, Hash, Http};
use Illuminate\Support\Str;

/**
 * Test copies of one shop's POS on the shop's own domain (owner, 29 Dec 2026): testpos2 to try everything on, testpos3 for the customer, and
 * pos with the same records, so a pass on one shows the others work. All are marked as test copies (App\Support\TestCopy), so they never message anyone or take a card payment.
 * The logins go once to a private file on the hosting and are never printed. The shop's real POS and website are not touched.
 */
class RaTestCopies extends Command
{
    protected $signature = 'ra:test-copies {step : show, look, make, addresses, loadcheck, load, renew or off} {--from= : The real shop\'s number} {--data= : Private file with the old POS records} {--file= : Where to write the logins (must not exist)}';

    protected $description = 'Test copies of a shop\'s POS on its own domain';

    public const LABELS = ['testpos2', 'testpos3', 'pos'];

    public function handle(): int
    {
        $real = RaShop::find((int) $this->option('from'));
        if (!$real || $real->test_copy) { $this->error('Give --from: the number of the real shop.'); return self::FAILURE; }
        $pos = DB::table(RaFrontendSites::TABLE)->where('ra_shop_id', $real->id)->where('storefront_enabled', false)->where('status', 'active')->value('host');
        $root = $pos ? Str::after($pos, '.') : '';
        if (!RaFrontendSites::validHost($root)) { $this->error('The shop has no POS address of its own to take the domain from.'); return self::FAILURE; }

        return match ($this->argument('step')) {
            'show' => $this->show($real, $root),
            'look' => $this->look($root),
            'loadcheck', 'load' => $this->load($real, $this->argument('step') === 'load'),
            'make' => $this->make($real, $root),
            'renew' => $this->renew($real, $root),
            'addresses' => $this->addresses($real, $root),
            'off' => $this->off($real, $root),
            default => self::FAILURE,
        };
    }

    private static function called(string $label): string
    {
        return $label === 'pos' ? 'POS copy' : 'test POS '.substr($label, -1);
    }

    private static function slug(RaShop $real, string $label): string
    {
        return "$label-copy-of-{$real->id}";
    }

    private function show(RaShop $real, string $root): int
    {
        foreach (self::LABELS as $label) {
            $s = RaShop::where('slug', self::slug($real, $label))->first();
            $site = DB::table(RaFrontendSites::TABLE)->where('host', "$label.$root")->first();
            $this->line("$label: ".($s ? "shop {$s->id}, test copy ".($s->test_copy ? 'yes' : 'NO').', '.collect(['ra_customers', 'ra_products', 'ra_sales', 'ra_repairs'])->map(fn ($t) => substr($t, 3).' '.DB::table($t)->where('ra_shop_id', $s->id)->count())->implode(', ') : 'not made')
                .', address '.($site ? $site->status : 'not made'));
        }
        return self::SUCCESS;
    }

    /** Read only: what each of these addresses, and the shop's own POS address, holds in the hosting account today. */
    private function look(string $root): int
    {
        $cp = app(RaHostingAutoSetup::class)->driver();
        $found = $cp instanceof RaCpanelProvisioner ? $cp->findDomain($root) : [];
        if (count($found) !== 1) { $this->error('One hosting account of ours must hold this domain; found '.count($found).'.'); return self::FAILURE; }
        $user = $found[0]['user']; $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/')."/$user/"; $subs = $cp->subdomains($user);
        $this->line('Account '.$found[0]['type'].' domain, suspended '.($found[0]['suspended'] ? 'yes' : 'no').', addresses: '.implode(', ', array_map(fn ($h) => Str::before($h, ".$root"), array_filter(array_keys($subs), fn ($h) => str_ends_with($h, ".$root")))));
        try { $ns = array_column(@dns_get_record($root, DNS_NS) ?: [], 'target'); } catch (\Throwable) { $ns = []; }
        $this->line('Names for this domain are kept at: '.(implode(', ', $ns) ?: 'not known'));
        foreach ([...self::LABELS, 'pos1'] as $label) {
            $dir = (string) ($subs["$label.$root"] ?? '');
            $files = $dir !== '' && str_starts_with($dir, $home) ? $cp->listFiles($user, substr($dir, strlen($home))) : null;
            $site = DB::table(RaFrontendSites::TABLE)->where('host', "$label.$root")->first();
            $this->line("$label: ".($dir === '' ? 'no such address' : "folder $dir, ".($files === null ? 'not readable' : count($files).' files: '.implode(' ', array_slice($files, 0, 25))))
                .'; in our POS: '.($site ? "shop {$site->ra_shop_id}, {$site->status}, last used ".($site->last_seen_at ?? 'never') : 'no').'; points at '.(implode(', ', $this->probe()->a("$label.$root")) ?: 'nothing'));
            foreach (array_slice($ns, 0, 4) as $n) $this->line("  $n says: ".self::nameAt("$label.$root", $n));
            if ($site || !$files) continue;
            // Something that isn't ours: say what a visitor sees there.
            try { $r = Http::timeout(15)->get("https://$label.$root/"); preg_match('/<title>(.*?)<\/title>/si', $r->body(), $m); $this->line("$label: a visitor gets ".$r->status().', titled "'.trim($m[1] ?? '').'", at '.($r->effectiveUri() ?? '')); }
            catch (\Throwable $e) { $this->line("$label: a visitor gets no answer."); }
        }
        return self::SUCCESS;
    }

    /** Asks one name server itself, so an old answer kept by our own server can't mislead. */
    private static function nameAt(string $host, string $server): string
    {
        if (app()->runningUnitTests()) return 'not asked';
        $s = @fsockopen('udp://'.$server, 53, $e, $m, 5);
        if (!$s) return 'no answer';
        stream_set_timeout($s, 5);
        $id = random_bytes(2);
        fwrite($s, $id."\x00\x00\x00\x01\x00\x00\x00\x00\x00\x00".implode('', array_map(fn ($p) => chr(strlen($p)).$p, explode('.', $host)))."\x00\x00\x01\x00\x01");
        $r = (string) fread($s, 1500); fclose($s);
        if (strlen($r) < 12 || !str_starts_with($r, $id)) return 'no answer';
        $code = ord($r[3]) & 15; $n = unpack('n', substr($r, 6, 2))[1];
        return $code ? ([2 => 'server error', 3 => 'no such name', 5 => 'refused'][$code] ?? "error $code") : ($n ? $n.' answer, address '.implode('.', unpack('C4', substr($r, -4))) : 'name known, no address');
    }

    private function probe(): RaNetProbe
    {
        return app()->bound(RaNetProbe::class) ? app(RaNetProbe::class) : new PublicNetProbe();
    }

    /** The old POS's records into every copy that is still empty. loadcheck does it all and keeps nothing. Prints counts only. */
    private function load(RaShop $real, bool $keep): int
    {
        $d = json_decode((string) @file_get_contents((string) $this->option('data')), true);
        if (!is_array($d)) { $this->error('Give --data: the private records file.'); return self::FAILURE; }
        $ok = true; $done = 0;
        foreach (self::LABELS as $label) {
            $s = RaShop::where('slug', self::slug($real, $label))->where('test_copy', true)->first();
            if (!$s) { $this->line("$label: not made."); continue; }
            if (DB::table('ra_audit_logs')->where('ra_shop_id', $s->id)->where('action', 'test_copy.old_records')->exists()) { $this->line("$label: already loaded."); continue; }
            try { $out = OldRecords::load($s->id, $d, $keep); }
            catch (\Illuminate\Validation\ValidationException $e) { $this->error("$label: ".preg_replace('/\b[\w-]*\d{5,}[\w-]*\b/', '(number)', $e->getMessage())); $ok = false; continue; }
            $this->line("$label:"); $done++;
            foreach ($out as $what => [$old, $ours]) if ($what !== 'Kept') { $this->line("  $what: old $old, ours $ours".((string) $old === (string) $ours ? '' : '  DIFFERENT')); $ok = $ok && (string) $old === (string) $ours; }
        }
        $this->line($keep ? ($ok ? "LOADED=ok ($done)" : 'LOADED=no, a copy with a difference kept nothing') : ($ok ? 'CHECK=ok, nothing kept' : 'CHECK=no'));
        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** Writes the logins first, privately, so a made shop always has a way in. */
    private function file(array $logins): bool
    {
        $file = (string) $this->option('file');
        if ($file === '' || file_exists($file) || !is_dir(dirname($file)) || str_contains($file, 'public')) { $this->error('Give --file: a new file in an existing private folder.'); return false; }
        $text = "Sign-in details for the test copies. Keep this private.\nAt the first sign-in the POS asks you to set up your own authenticator app.\n";
        foreach ($logins as [$host, $email, $password]) $text .= "\nhttps://$host/login\nEmail: $email\nPassword: $password\n";
        $old = umask(0077);
        $ok = @file_put_contents($file, $text);
        umask($old);
        if ($ok === false) $this->error('Could not write the file. Nothing made.');
        return $ok !== false;
    }

    private function make(RaShop $real, string $root): int
    {
        $labels = array_values(array_filter(self::LABELS, fn ($l) => !RaShop::where('slug', self::slug($real, $l))->exists()));
        if (!$labels) { $this->error('They are already made.'); return self::FAILURE; }
        $logins = array_map(fn ($l) => ["$l.$root", "owner@$l.$root", Str::password(18, symbols: false)], $labels);
        if (!$this->file($logins)) return self::FAILURE;
        try {
            DB::transaction(function () use ($real, $logins, $labels) {
                foreach ($labels as $i => $label) {
                    [, $email, $password] = $logins[$i];
                    $s = RaShop::create(['name' => $real->name.' '.self::called($label), 'slug' => self::slug($real, $label), 'contact_email' => $email, 'status' => 'approved', 'business_mode' => $real->business_mode]);
                    $s->forceFill(['test_copy' => true])->save();
                    TestCopy::flush();
                    $b = RaBranch::where('ra_shop_id', $real->id)->where('is_active', true)->orderBy('id')->first();
                    $branch = (new RaBranch)->forceFill(['ra_shop_id' => $s->id, 'name' => $b->name ?? 'Main shop', 'is_active' => true]
                        + array_filter(array_intersect_key($b?->getAttributes() ?? [], array_flip(['address', 'city', 'postcode', 'phone']))));
                    $branch->save();
                    $s->forceFill(['main_branch_id' => $branch->id])->save();
                    if ($tax = DB::table('ra_tax_settings')->where('ra_shop_id', $real->id)->first()) {
                        DB::table('ra_tax_settings')->updateOrInsert(['ra_shop_id' => $s->id], array_intersect_key((array) $tax, array_flip(['vat_registration_status', 'vat_number', 'default_vat_rate', 'margin_scheme_enabled'])) + ['created_at' => now(), 'updated_at' => now()]);
                    }
                    User::create(['name' => ucfirst(self::called($label)), 'email' => $email, 'password' => Hash::make($password), 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
                    DB::table('ra_audit_logs')->insert(['ra_shop_id' => $s->id, 'actor_id' => null, 'action' => 'test_copy.made', 'details' => json_encode(['from' => $real->id]), 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (\Throwable $e) { @unlink((string) $this->option('file')); TestCopy::flush(); throw $e; }
        $this->line('MADE. The logins are in the private file (not shown here).');
        return $this->show($real, $root);
    }

    /** Closes both addresses. The copies and their records stay. */
    private function off(RaShop $real, string $root): int
    {
        DB::table(RaFrontendSites::TABLE)->whereIn('host', array_map(fn ($l) => "$l.$root", self::LABELS))->whereIn('ra_shop_id', RaShop::where('test_copy', true)->pluck('id'))->update(['status' => 'disabled', 'updated_at' => now()]);
        return $this->show($real, $root);
    }

    /** New passwords, when the file is lost. A login's own authenticator stays as it is. */
    private function renew(RaShop $real, string $root): int
    {
        $users = [];
        foreach (self::LABELS as $l) {
            $s = RaShop::where('slug', self::slug($real, $l))->where('test_copy', true)->first();
            if (!$s) continue;
            if (!($u = User::where('ra_shop_id', $s->id)->where('email', "owner@$l.$root")->first())) { $this->error("$l: its login was changed by hand. Nothing was renewed."); return self::FAILURE; }
            $users[] = [$u, ["$l.$root", $u->email, Str::password(18, symbols: false)]];
        }
        if (!$users) { $this->error('The copies are not made.'); return self::FAILURE; }
        if (!$this->file(array_column($users, 1))) return self::FAILURE;
        foreach ($users as [$u, $login]) $u->forceFill(['password' => Hash::make($login[2])])->save();
        $this->line('RENEWED. The new logins are in the private file.');
        return self::SUCCESS;
    }

    /** Adds the two addresses in the shop's own hosting account. Safe to run again: it carries on from where it was. */
    private function addresses(RaShop $real, string $root): int
    {
        $cp = app(RaHostingAutoSetup::class)->driver();
        if (!$cp instanceof RaCpanelProvisioner) { $this->error('The hosting connection is not set up.'); return self::FAILURE; }
        $found = $cp->findDomain($root);
        if (count($found) !== 1 || $found[0]['suspended']) { $this->error('One active hosting account of ours must hold this domain; found '.count($found).'. Nothing was changed.'); return self::FAILURE; }
        $user = $found[0]['user']; $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/')."/$user/";
        $probe = $this->probe(); $ask = false; $ok = true;
        foreach (self::LABELS as $label) {
            $host = "$label.$root"; $s = RaShop::where('slug', self::slug($real, $label))->where('test_copy', true)->first();
            if (!$s) { $this->error("$label: make the copy first."); $ok = false; continue; }
            $site = DB::table(RaFrontendSites::TABLE)->where('host', $host)->first();
            if ($site && (int) $site->ra_shop_id !== $s->id) { $this->error("$label: this address belongs to shop {$site->ra_shop_id}. Nothing was changed there."); $ok = false; continue; }
            if (!isset($cp->subdomains($user)[$host])) { $cp->addSubdomain($user, $label, $root, $host); $this->line("$label: address added."); }
            $dir = rtrim((string) ($cp->subdomains($user)[$host] ?? ''), '/');
            if (!str_starts_with($dir, $home) || str_contains($dir, '..') || $dir === rtrim((string) $found[0]['docroot'], '/')) { $this->error("$label: its folder is not a separate one. Nothing was written."); return self::FAILURE; }
            $dir = substr($dir, strlen($home));
            $have = $cp->listFiles($user, $dir) ?? [];
            if (!in_array('ra-config.php', $have, true) && array_diff($have, ['.well-known', 'cgi-bin', '.htaccess'])) { $this->error("$label: its folder already has other files. Nothing was written there."); $ok = false; continue; }
            if (!$site) {
                DB::table(RaFrontendSites::TABLE)->insert(['host' => $host, 'slug' => RaFrontendSites::slug($host), 'ra_shop_id' => $s->id, 'default_branch_id' => $s->main_branch_id,
                    'secret' => Crypt::encryptString(RaFrontendSites::newSecret()), 'status' => 'disabled', 'storefront_enabled' => false, 'notes' => 'Test copy', 'created_at' => now(), 'updated_at' => now()]);
                RaFrontendSites::forgetInstalled();
                $site = DB::table(RaFrontendSites::TABLE)->where('host', $host)->first();
            }
            $n = 0;
            foreach (RaFrontendSites::packageFiles($site) as $name => $body) {
                $sub = str_contains($name, '/') ? $dir.'/'.dirname($name) : $dir;
                if ($cp->readFile($user, $sub, basename($name)) === $body) continue;
                if ($sub !== $dir) $cp->ensureDir($user, $sub);
                $cp->writeFile($user, $sub, basename($name), $body); $n++;
            }
            DB::table(RaFrontendSites::TABLE)->where('id', $site->id)->update(['status' => 'active', 'updated_at' => now()]);
            $r = $probe->https("https://$host/login");
            $good = $r['ok'] && $r['status'] === 200 && str_contains($r['body'], 'assword');
            if (!$good) { DB::table(RaFrontendSites::TABLE)->where('id', $site->id)->update(['status' => 'disabled', 'updated_at' => now()]); $ok = false; $ask = $ask || !$r['ok']; }
            $this->line("$label: $n files written, points at ".(implode(', ', $probe->a($host)) ?: 'nothing yet').', '.($good ? 'opens the sign-in page over https' : 'not ready yet (https '.($r['ok'] ? 'answers '.$r['status'] : 'has no certificate yet').'), kept off'));
        }
        if ($ask) {
            // Our hosting login may not be allowed to ask; the hosting then does it by itself on its next daily check.
            try { $cp->requestCertificates($user); $this->line('Certificates asked for. Run this again in a few minutes.'); }
            catch (\RuntimeException) { $this->line('We are not allowed to ask for certificates. The hosting adds them itself on its next check. Run this again later.'); }
        }
        $this->line($ok ? 'ADDRESSES=ok' : 'ADDRESSES=waiting');
        return self::SUCCESS;
    }
}
