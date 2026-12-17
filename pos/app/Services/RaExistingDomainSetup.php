<?php

namespace App\Services;

use App\Services\Hosting\PublicNetProbe;
use App\Services\Hosting\RaCpanelProvisioner;
use App\Services\Hosting\RaNetProbe;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signup for a shop whose domain is already in our WHM reseller account (17 Dec 2026).
 *
 * 1. Ownership: nothing on the hosting changes until the signed-in shop is shown to be entitled to the domain.
 *    A WHM match alone is not proof. Proof is one of: the cPanel account's contact email is the shop owner's
 *    confirmed signup email; a DNS TXT record _repair-access.<domain> = ra-verify=<token>; or a Super Admin approval.
 *    Missing, ambiguous, suspended, parked, our own or already-linked accounts go to review with a neutral message.
 * 2. Setup, in the shop's existing cPanel: pos.<domain> and testweb.<domain>, each with its own folder under
 *    ra-sites/, the POS forwarder, DNS pointing at the account, HTTPS, then a check of each address.
 *    Matching subdomains and files are reused, so a retry resumes safely. The main site's folder, its DNS and its
 *    mail are read before and after, never written; any difference stops the setup for an operator.
 */
final class RaExistingDomainSetup
{
    public const STEPS = ['account', 'snapshot', 'pos_subdomain', 'testweb_subdomain', 'pos_files', 'testweb_files', 'dns', 'https', 'pos_check', 'testweb_check', 'main_unchanged'];

    public const STEP_LABELS = [
        'account' => 'Find the shop\'s cPanel account', 'snapshot' => 'Record the main site and mail before any change',
        'pos_subdomain' => 'Add pos. with its own folder', 'testweb_subdomain' => 'Add testweb. with its own folder',
        'pos_files' => 'Install the POS forwarder on pos.', 'testweb_files' => 'Install the website forwarder on testweb.',
        'dns' => 'DNS for pos. and testweb.', 'https' => 'HTTPS certificates', 'pos_check' => 'POS answers on pos.',
        'testweb_check' => 'Website preview answers on testweb.', 'main_unchanged' => 'Main site and mail unchanged',
    ];

    public function __construct(private RaHostingAutoSetup $hosting) {}

    public static function installed(): bool
    {
        return RaHostingAutoSetup::installed() && Schema::hasColumn('ra_hosting_setups', 'verification_status');
    }

    public function applies(): bool
    {
        return RaHostingAutoSetup::enabled() && self::installed() && $this->hosting->driver() instanceof RaCpanelProvisioner;
    }

    private function cp(): RaCpanelProvisioner
    {
        $d = $this->hosting->driver();
        abort_unless($d instanceof RaCpanelProvisioner, 500, 'This hosting connection cannot set up existing domains.');
        return $d;
    }

    private function probe(): RaNetProbe
    {
        return app()->bound(RaNetProbe::class) ? app(RaNetProbe::class) : new PublicNetProbe();
    }

    public static function testwebHost(string $domain): string
    {
        return config('ra_hosting_setup.testweb_prefix', 'testweb').'.'.$domain;
    }

    public static function txtName(string $domain): string
    {
        return config('ra_hosting_setup.txt_label', '_repair-access').'.'.$domain;
    }

    public static function txtValue(object $setup): string
    {
        return 'ra-verify='.$setup->verification_token;
    }

    private static function siteDir(string $host): string
    {
        // cPanel's own default (/home/<user>/<host>) unless a parent folder is configured.
        $base = trim((string) config('ra_hosting_setup.sites_dir', ''), '/');
        return $base === '' ? $host : $base.'/'.$host;
    }

    /** One frontend site (address) for the shop, created switched off. Never takes over another shop's row. */
    private function ensureSite(string $host, int $shopId, ?int $actorId, bool $storefront): ?int
    {
        $site = DB::table(RaFrontendSites::TABLE)->where('host', $host)->first();
        if ($site) return (int) $site->ra_shop_id === $shopId ? (int) $site->id : null;
        $extra = $storefront && Schema::hasColumn(RaFrontendSites::TABLE, 'preview_only') ? ['preview_only' => true] : [];
        $id = DB::table(RaFrontendSites::TABLE)->insertGetId($extra + [
            'host' => $host, 'slug' => RaFrontendSites::slug($host), 'ra_shop_id' => $shopId,
            'default_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $shopId)->orderBy('id')->value('id'),
            'secret' => Crypt::encryptString(RaFrontendSites::newSecret()),
            'status' => 'disabled', 'storefront_enabled' => $storefront,
            'notes' => $storefront ? 'Signup auto-setup: shop test website' : 'Signup auto-setup: waiting for hosting',
            'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        RaFrontendSites::forgetInstalled();
        return $id;
    }

    /**
     * Records the setup for the shop's domain and runs it once. Returns null when the domain is not usable at all
     * (not a domain, ours, or another shop's). A domain that is not in WHM is recorded for review, not refused.
     */
    public function start(int $shopId, string $domain, ?int $signupId = null, ?int $actorId = null): ?object
    {
        $domain = RaHostingAutoSetup::normaliseDomain($domain);
        if (RaHostingAutoSetup::problem($domain, $shopId, false) !== null) return null;
        $pos = RaHostingAutoSetup::posHost($domain);
        $test = self::testwebHost($domain);
        $id = DB::transaction(function () use ($shopId, $domain, $pos, $test, $signupId, $actorId) {
            $existing = DB::table('ra_hosting_setups')->where('pos_host', $pos)
                ->orWhere(fn ($q) => $q->whereNotNull('ra_trial_signup_id')->where('ra_trial_signup_id', $signupId))->lockForUpdate()->first();
            if ($existing) return (int) $existing->ra_shop_id === $shopId ? $existing->id : null;
            $posSite = $this->ensureSite($pos, $shopId, $actorId, false);
            $testSite = $this->ensureSite($test, $shopId, $actorId, true);
            if ($posSite === null || $testSite === null) return null;
            $id = DB::table('ra_hosting_setups')->insertGetId(['ra_shop_id' => $shopId, 'ra_trial_signup_id' => $signupId,
                'ra_frontend_site_id' => $posSite, 'testweb_site_id' => $testSite, 'testweb_host' => $test,
                'domain' => $domain, 'pos_host' => $pos, 'status' => 'queued', 'driver' => $this->hosting->driver()->name(),
                'verification_status' => 'pending', 'verification_token' => Str::lower(Str::random(32)),
                'steps' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
            RaHostingAutoSetup::audit($actorId, $shopId, 'hosting_setup.queued', ['host' => $pos, 'testweb' => $test, 'setup' => $id]);
            return $id;
        });
        return $id ? $this->advance($id) : null;
    }

    /** Moves one setup on as far as it can go now. Safe to call any number of times, also at the same time. */
    public function advance(int $id): object
    {
        $lock = Cache::lock('ra-hosting-setup-'.$id, 600);
        if (!$lock->get()) return DB::table('ra_hosting_setups')->find($id);
        try {
            $s = DB::table('ra_hosting_setups')->find($id);
            if (in_array($s->status, ['done', 'cancelled'], true) || $s->verification_status === 'rejected') return $s;
            DB::table('ra_hosting_setups')->where('id', $id)->update(['attempts' => $s->attempts + 1, 'updated_at' => now()]);
            try {
                if ($s->verification_status !== 'verified') {
                    $this->verify($s);
                    $s = DB::table('ra_hosting_setups')->find($id);
                    if ($s->verification_status !== 'verified') return $s;
                }
                $this->runSteps($s);
            } catch (Throwable $e) {
                Log::warning('Existing-domain setup failed', ['setup' => $id, 'error' => $e->getMessage()]);
                DB::table('ra_hosting_setups')->where('id', $id)->update(['status' => 'failed',
                    'last_message' => mb_substr('Setup stopped: '.$e->getMessage(), 0, 500), 'updated_at' => now()]);
                RaHostingAutoSetup::audit(null, (int) $s->ra_shop_id, 'hosting_setup.failed', ['setup' => $id]);
            }
            return DB::table('ra_hosting_setups')->find($id);
        } finally {
            $lock->release();
        }
    }

    // ---------- Ownership ----------

    private function review(object $s, string $note, ?string $user = null): void
    {
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['verification_status' => 'review', 'status' => 'needs_review',
            'verification_note' => mb_substr($note, 0, 300), 'cpanel_user' => $user ?? $s->cpanel_user,
            'last_message' => mb_substr('Ownership check: '.$note, 0, 500), 'updated_at' => now()]);
    }

    private function ownerEmail(object $s): ?string
    {
        $email = null;
        if ($s->ra_trial_signup_id) {
            $email = DB::table('ra_trial_signups')->where('id', $s->ra_trial_signup_id)->whereNotNull('email_verified_at')->value('email');
        }
        $email ??= DB::table('users')->where('ra_shop_id', $s->ra_shop_id)->where('ra_role', 'owner')->orderBy('id')->value('email');
        return $email ? strtolower(trim($email)) : null;
    }

    /** Decides whether the shop is entitled to the domain. Reads only. */
    public function verify(object $s): void
    {
        $matches = $this->cp()->findDomain($s->domain);
        $users = array_values(array_unique(array_column($matches, 'user')));
        if ($matches === []) {
            $this->review($s, 'The domain was not found in our hosting account.');
            return;
        }
        if (count($users) > 1) {
            $this->review($s, 'The domain matches more than one hosting account.');
            return;
        }
        $m = $matches[0];
        $user = (string) $m['user'];
        if (in_array($user, (array) config('ra_hosting_setup.own_cpanel_users', []), true)) {
            $this->review($s, 'The domain is in one of our own hosting accounts, not a shop account.', $user);
            return;
        }
        if (!in_array($m['type'], ['main', 'addon'], true)) {
            $this->review($s, 'The domain is a '.$m['type'].' domain, so its own subdomains cannot be added automatically.', $user);
            return;
        }
        if ($m['suspended'] ?? false) {
            $this->review($s, 'The hosting account for this domain is suspended.', $user);
            return;
        }
        $linked = DB::table('ra_hosting_setups')->where('cpanel_user', $user)->where('ra_shop_id', '!=', $s->ra_shop_id)
            ->whereNotIn('status', ['cancelled'])->where('verification_status', '!=', 'rejected')->exists();
        if ($linked) {
            $this->review($s, 'This hosting account is already linked to another shop.', $user);
            return;
        }

        $method = null;
        $owner = $this->ownerEmail($s);
        if ($owner && ($m['contact_email'] ?? null) && hash_equals(strtolower(trim((string) $m['contact_email'])), $owner)) $method = 'contact_email';
        if (!$method) {
            $want = self::txtValue($s);
            foreach ($this->probe()->txt(self::txtName($s->domain)) as $txt) {
                if (hash_equals($want, trim($txt, " \"\t"))) $method = 'dns_txt';
            }
        }
        if (!$method) {
            $this->review($s, 'Waiting for proof that the shop owns the domain (matching account email, DNS record or approval).', $user);
            return;
        }
        $this->markVerified($s, $method, null, $user);
    }

    private function markVerified(object $s, string $method, ?int $actorId, ?string $user): void
    {
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['verification_status' => 'verified', 'verification_method' => $method,
            'verified_at' => now(), 'verified_by' => $actorId, 'cpanel_user' => $user ?? $s->cpanel_user, 'status' => 'queued',
            'verification_note' => null, 'last_message' => 'Ownership confirmed ('.str_replace('_', ' ', $method).').', 'updated_at' => now()]);
        RaHostingAutoSetup::audit($actorId, (int) $s->ra_shop_id, 'hosting_setup.verified', ['setup' => $s->id, 'method' => $method]);
    }

    /** Super Admin confirmed the shop owns the domain. The account checks (single account, not ours, not linked) still apply. */
    public function approve(int $id, int $actorId): object
    {
        $s = DB::table('ra_hosting_setups')->find($id);
        abort_if(in_array($s->status, ['done', 'cancelled'], true) || $s->verification_status === 'verified', 409, 'Nothing to approve.');
        $matches = $this->cp()->findDomain($s->domain);
        $users = array_values(array_unique(array_column($matches, 'user')));
        abort_unless(count($users) === 1, 409, 'The domain must be in exactly one hosting account before it can be approved.');
        abort_if(in_array($users[0], (array) config('ra_hosting_setup.own_cpanel_users', []), true), 409, 'That is one of our own hosting accounts.');
        abort_if(DB::table('ra_hosting_setups')->where('cpanel_user', $users[0])->where('ra_shop_id', '!=', $s->ra_shop_id)
            ->whereNotIn('status', ['cancelled'])->where('verification_status', '!=', 'rejected')->exists(), 409, 'That hosting account is linked to another shop.');
        $this->markVerified($s, 'operator', $actorId, $users[0]);
        return $this->advance($id);
    }

    public function reject(int $id, int $actorId): void
    {
        $s = DB::table('ra_hosting_setups')->find($id);
        abort_if($s->status === 'done', 409, 'This setup is finished.');
        DB::table('ra_hosting_setups')->where('id', $id)->update(['verification_status' => 'rejected', 'status' => 'cancelled',
            'completed_by' => $actorId, 'last_message' => 'Ownership not accepted. Nothing was changed on the hosting.', 'updated_at' => now()]);
        RaHostingAutoSetup::audit($actorId, (int) $s->ra_shop_id, 'hosting_setup.rejected', ['setup' => $id]);
    }

    // ---------- Setup steps ----------

    private function step(object $s, string $key, string $status, string $message): void
    {
        $steps = json_decode((string) DB::table('ra_hosting_setups')->where('id', $s->id)->value('steps'), true) ?: [];
        $steps[$key] = ['status' => $status, 'message' => mb_substr($message, 0, 300), 'at' => now()->toIso8601String()];
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['steps' => json_encode($steps), 'updated_at' => now()]);
    }

    public static function steps(object $s): array
    {
        return json_decode((string) ($s->steps ?? ''), true) ?: [];
    }

    private function wait(object $s, string $key, string $message): void
    {
        $this->step($s, $key, 'waiting', $message);
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['status' => 'waiting_for_operator', 'last_message' => mb_substr($message, 0, 500), 'updated_at' => now()]);
    }

    private function stop(object $s, string $key, string $message): void
    {
        $this->step($s, $key, 'failed', $message);
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['status' => 'failed', 'last_message' => mb_substr($message, 0, 500), 'updated_at' => now()]);
        RaHostingAutoSetup::audit(null, (int) $s->ra_shop_id, 'hosting_setup.stopped', ['setup' => $s->id, 'step' => $key]);
    }

    /** Main site and mail as they are now: folder, web address records, mail records, and whether the site answers. */
    private function mainState(object $s, array $m): array
    {
        $p = $this->probe();
        $web = $p->https('https://'.$s->domain.'/');
        return ['docroot' => (string) $m['docroot'], 'a' => $p->a($s->domain), 'mx' => $p->mx($s->domain),
            'web_ok' => (bool) $web['ok'], 'web_status' => (int) $web['status']];
    }

    private function account(object $s): ?array
    {
        $matches = array_values(array_filter($this->cp()->findDomain($s->domain), fn ($m) => $m['user'] === $s->cpanel_user));
        return count($matches) === 1 ? $matches[0] : null;
    }

    private function runSteps(object $s): void
    {
        $cp = $this->cp();
        $user = (string) $s->cpanel_user;

        // account: the same single account that was verified, still active.
        $m = $this->account($s);
        if (!$m || ($m['suspended'] ?? false)) {
            $this->stop($s, 'account', 'The verified hosting account no longer matches this domain. Nothing was changed.');
            return;
        }
        $this->step($s, 'account', 'ok', 'cPanel account '.$user.' ('.$m['type'].' domain).');

        // snapshot: recorded once, before the first change.
        $snap = json_decode((string) $s->main_snapshot, true);
        if (!is_array($snap)) {
            $snap = $this->mainState($s, $m);
            DB::table('ra_hosting_setups')->where('id', $s->id)->update(['main_snapshot' => json_encode($snap), 'updated_at' => now()]);
            $this->step($s, 'snapshot', 'ok', 'Main site folder, web and mail records recorded.');
        }

        $subs = $cp->subdomains($user);
        $mainRoot = rtrim((string) $m['docroot'], '/');
        foreach (['pos_subdomain' => $s->pos_host, 'testweb_subdomain' => $s->testweb_host] as $key => $host) {
            $dir = self::siteDir($host);
            $label = substr($host, 0, -strlen('.'.$s->domain));
            if (isset($subs[$host])) {
                // Reuse an existing subdomain only when its folder is empty (cPanel's own placeholders) or already holds our package.
                $root = rtrim($subs[$host], '/');
                $rel = $this->relativeToHome($user, $root);
                $files = $rel === null ? null : $cp->listFiles($user, $rel);
                $ours = $files !== null && in_array('ra-config.php', $files, true);
                $empty = $files !== null && array_diff($files, self::PLACEHOLDERS) === [] && $this->placeholdersEmpty($user, $rel, $files);
                if ($rel === null || $root === $mainRoot || (!$ours && !$empty)) {
                    $this->wait($s, $key, $host.' already exists in this account and its folder has other files. It was left unchanged; an operator must decide.');
                    return;
                }
                $this->step($s, $key, 'ok', $host.' already exists with '.($ours ? 'our files' : 'an empty folder').' (reused).');
            } else {
                $cp->addSubdomain($user, $label, $s->domain, $dir);
                $this->step($s, $key, 'ok', $host.' added with folder '.$dir.'.');
            }
        }
        // Separate folders: never the main site's folder or each other's.
        $subs = $cp->subdomains($user);
        $posRoot = rtrim((string) ($subs[$s->pos_host] ?? ''), '/');
        $testRoot = rtrim((string) ($subs[$s->testweb_host] ?? ''), '/');
        if ($posRoot === '' || $testRoot === '' || $posRoot === $testRoot || in_array($mainRoot, [$posRoot, $testRoot], true)) {
            $this->stop($s, 'testweb_subdomain', 'The new addresses do not have separate folders. Stopped before writing any file.');
            return;
        }

        $roots = [$s->pos_host => $this->relativeToHome($user, $posRoot), $s->testweb_host => $this->relativeToHome($user, $testRoot)];
        foreach (['pos_files' => [$s->ra_frontend_site_id, $s->pos_host], 'testweb_files' => [$s->testweb_site_id, $s->testweb_host]] as $key => [$siteId, $host]) {
            $site = DB::table(RaFrontendSites::TABLE)->where('id', $siteId)->where('ra_shop_id', $s->ra_shop_id)->first();
            if (!$site || $site->host !== $host) {
                $this->stop($s, $key, 'The address record for '.$host.' is missing or belongs to another shop.');
                return;
            }
            if ($roots[$host] === null) {
                $this->stop($s, $key, 'The folder for '.$host.' is outside the account home. Nothing was written.');
                return;
            }
            [$written, $kept] = $this->install($user, $roots[$host], RaFrontendSites::packageFiles($site));
            $this->step($s, $key, 'ok', $written.' file(s) written, '.$kept.' already in place.');
        }

        $ip = (string) ($m['ip'] ?? '');
        $p = $this->probe();
        foreach ([$s->pos_host, $s->testweb_host] as $host) {
            $a = $p->a($host);
            if ($ip === '' || !in_array($ip, $a, true)) {
                $this->wait($s, 'dns', $host.' does not point at the hosting server'.($ip ? ' ('.$ip.')' : '').' yet. If this domain\'s DNS is managed elsewhere, add an A record for it there.');
                return;
            }
        }
        $this->step($s, 'dns', 'ok', 'Both addresses point at the hosting server.');

        $bad = [];
        foreach ([$s->pos_host, $s->testweb_host] as $host) {
            if (!$p->https('https://'.$host.'/')['ok']) $bad[] = $host;
        }
        if ($bad) {
            $steps = self::steps(DB::table('ra_hosting_setups')->find($s->id));
            $asked = $steps['https']['requested_at'] ?? null;
            if (!$asked || now()->diffInMinutes($asked, true) > 60) {
                $cp->requestCertificates($user);
                $this->wait($s, 'https', 'Certificates requested for '.implode(' and ', $bad).'. Checking again on the next run.');
                $this->mergeStep($s, 'https', ['requested_at' => now()->toIso8601String()]);
            } else {
                $this->wait($s, 'https', 'Waiting for the certificate for '.implode(' and ', $bad).'.');
                $this->mergeStep($s, 'https', ['requested_at' => $asked]);
            }
            return;
        }
        $this->step($s, 'https', 'ok', 'Both addresses have a valid certificate.');

        // Switch each address on, check it from outside, and switch it off again if it does not answer.
        foreach (['pos_check' => [$s->ra_frontend_site_id, 'https://'.$s->pos_host.'/login'], 'testweb_check' => [$s->testweb_site_id, 'https://'.$s->testweb_host.'/']] as $key => [$siteId, $url]) {
            DB::table(RaFrontendSites::TABLE)->where('id', $siteId)->where('ra_shop_id', $s->ra_shop_id)->update(['status' => 'active', 'updated_at' => now()]);
            $r = $p->https($url);
            if (!$r['ok'] || $r['status'] !== 200 || str_contains($r['body'], 'POS not set up')) {
                DB::table(RaFrontendSites::TABLE)->where('id', $siteId)->update(['status' => 'disabled', 'updated_at' => now()]);
                $this->wait($s, $key, $url.' did not answer as expected (HTTP '.$r['status'].'). Switched off again.');
                return;
            }
            $this->step($s, $key, 'ok', $url.' answers.');
        }

        $now = $this->mainState($s, $m);
        $changed = [];
        if ($now['docroot'] !== $snap['docroot']) $changed[] = 'main site folder';
        if ($now['a'] !== $snap['a']) $changed[] = 'main web address records';
        if ($now['mx'] !== $snap['mx']) $changed[] = 'mail records';
        if ($snap['web_ok'] && (!$now['web_ok'] || intdiv($now['web_status'], 100) !== intdiv((int) $snap['web_status'], 100))) $changed[] = 'main site answer';
        if ($changed) {
            $this->stop($s, 'main_unchanged', 'Different from before setup: '.implode(', ', $changed).'. Check the main site and mail now.');
            return;
        }
        $this->step($s, 'main_unchanged', 'ok', 'Main site folder, web and mail records are as before.');
        $this->hosting->finish($s, null, 'pos. and testweb. are set up and checked.');
    }

    /** What cPanel puts in a new subdomain folder. Such a folder counts as empty when .htaccess is empty too. */
    private const PLACEHOLDERS = ['.well-known', 'cgi-bin', '.htaccess'];

    private function placeholdersEmpty(string $user, string $rel, array $files): bool
    {
        if (!in_array('.htaccess', $files, true)) return true;
        return trim((string) $this->cp()->readFile($user, $rel, '.htaccess')) === '';
    }

    /** Folder path relative to the account home, or null when it is not inside it. */
    private function relativeToHome(string $user, string $abs): ?string
    {
        $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$user.'/';
        $abs = rtrim($abs, '/');
        if (!str_starts_with($abs.'/', $home) || str_contains($abs, '..')) return null;
        $rel = substr($abs, strlen($home));
        return $rel === '' ? null : $rel;
    }

    private function mergeStep(object $s, string $key, array $extra): void
    {
        $steps = self::steps(DB::table('ra_hosting_setups')->find($s->id));
        $steps[$key] = ($steps[$key] ?? []) + $extra;
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['steps' => json_encode($steps)]);
    }

    /** Writes the package into a folder this application owns. Identical files are kept; site-assets/ the shop may have changed are kept. */
    private function install(string $user, string $dir, array $files): array
    {
        $cp = $this->cp();
        $written = $kept = 0;
        foreach ($files as $name => $body) {
            $sub = str_contains($name, '/') ? $dir.'/'.dirname($name) : $dir;
            $file = basename($name);
            $current = $cp->readFile($user, $sub, $file);
            if ($current === $body || ($current !== null && str_starts_with($name, 'site-assets/'))) {
                $kept++;
                continue;
            }
            if ($sub !== $dir) $cp->ensureDir($user, $sub);
            $cp->writeFile($user, $sub, $file, $body);
            $written++;
        }
        return [$written, $kept];
    }
}
