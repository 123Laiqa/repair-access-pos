<?php

namespace App\Services;

use App\Services\Hosting\PublicNetProbe;
use App\Services\Hosting\RaCpanelProvisioner;
use App\Services\Hosting\RaNetProbe;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * "Go live to main domain": a separate action the shop owner approves after testweb.<domain> looks right.
 * Backup first (copy of the main site's folder, checked file by file), then the website forwarder goes into the
 * main folder, then the main domain and mail are checked from outside. Any failure puts the backed-up files back
 * and switches the main-domain address off again. Behind RA_HOSTING_PUBLISH_ENABLED (off).
 */
final class RaHostingPublish
{
    public function __construct(private RaHostingAutoSetup $hosting) {}

    public static function enabled(): bool
    {
        return config('ra_hosting_setup.publish_enabled') === true && RaExistingDomainSetup::installed() && Schema::hasTable('ra_hosting_publishes')
            && app(RaHostingAutoSetup::class)->driver() instanceof RaCpanelProvisioner;
    }

    private function cp(): RaCpanelProvisioner
    {
        $d = $this->hosting->driver();
        if (!$d instanceof RaCpanelProvisioner) throw new RuntimeException('This hosting connection cannot publish.');
        return $d;
    }

    private function probe(): RaNetProbe
    {
        return app()->bound(RaNetProbe::class) ? app(RaNetProbe::class) : new PublicNetProbe();
    }

    /** The finished setup for the shop that can be published, or null. */
    public static function setupFor(int $shopId): ?object
    {
        if (!RaExistingDomainSetup::installed()) return null;
        return DB::table('ra_hosting_setups')->where('ra_shop_id', $shopId)->where('status', 'done')->whereNotNull('testweb_host')
            ->whereNotNull('cpanel_user')->orderByDesc('id')->first();
    }

    public static function latest(int $setupId): ?object
    {
        return Schema::hasTable('ra_hosting_publishes') ? DB::table('ra_hosting_publishes')->where('ra_hosting_setup_id', $setupId)->orderByDesc('id')->first() : null;
    }

    /** Owner-approved request. One publish at a time per setup. */
    public function request(int $shopId, int $ownerId): object
    {
        abort_unless(self::enabled(), 404);
        $setup = self::setupFor($shopId);
        abort_unless($setup, 409, 'Your test website must be set up before it can go live on your main domain.');
        $last = self::latest((int) $setup->id);
        abort_if($last && in_array($last->status, ['requested', 'backed_up'], true), 409, 'Going live is already in progress.');
        abort_if($last && $last->status === 'published', 409, 'Your website is already live on your main domain.');
        $id = DB::table('ra_hosting_publishes')->insertGetId(['ra_hosting_setup_id' => $setup->id, 'ra_shop_id' => $shopId, 'status' => 'requested',
            'requested_by' => $ownerId, 'steps' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
        RaHostingAutoSetup::audit($ownerId, $shopId, 'hosting_publish.requested', ['setup' => $setup->id, 'publish' => $id]);
        return $this->run($id);
    }

    private function note(int $id, string $key, string $message, array $extra = []): void
    {
        $steps = json_decode((string) DB::table('ra_hosting_publishes')->where('id', $id)->value('steps'), true) ?: [];
        $steps[$key] = ['message' => mb_substr($message, 0, 300), 'at' => now()->toIso8601String()];
        DB::table('ra_hosting_publishes')->where('id', $id)->update($extra + ['steps' => json_encode($steps), 'last_message' => mb_substr($message, 0, 500), 'updated_at' => now()]);
    }

    public function run(int $id): object
    {
        $lock = Cache::lock('ra-hosting-publish-'.$id, 900);
        if (!$lock->get()) return DB::table('ra_hosting_publishes')->find($id);
        try {
            $pub = DB::table('ra_hosting_publishes')->find($id);
            if (!in_array($pub->status, ['requested', 'backed_up'], true)) return $pub;
            $setup = DB::table('ra_hosting_setups')->find($pub->ra_hosting_setup_id);
            $this->publish($pub, $setup);
            return DB::table('ra_hosting_publishes')->find($id);
        } finally {
            $lock->release();
        }
    }

    private function publish(object $pub, object $setup): void
    {
        $cp = $this->cp();
        $p = $this->probe();
        $user = (string) $setup->cpanel_user;
        $match = array_values(array_filter($cp->findDomain($setup->domain), fn ($m) => $m['user'] === $user));
        if (count($match) !== 1) {
            $this->note($pub->id, 'account', 'The hosting account no longer matches the domain. Nothing was changed.', ['status' => 'failed']);
            return;
        }
        $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$user.'/';
        $docroot = rtrim((string) $match[0]['docroot'], '/');
        if (!str_starts_with($docroot.'/', $home)) {
            $this->note($pub->id, 'account', 'The main site folder is outside the account home. Nothing was changed.', ['status' => 'failed']);
            return;
        }
        $rel = substr($docroot, strlen($home));
        $before = ['mx' => $p->mx($setup->domain), 'a' => $p->a($setup->domain)];

        // 1. Backup, checked: every name in the main folder must be in the copy.
        $original = $cp->listFiles($user, $rel) ?? [];
        $backupDir = trim((string) config('ra_hosting_setup.backups_dir', 'ra-backups'), '/').'/'.$setup->domain.'-'.now()->format('YmdHis');
        if ($pub->status === 'requested') {
            $cp->ensureDir($user, $backupDir);
            $cp->copy($user, $rel, $backupDir);
            $copy = $cp->listFiles($user, $backupDir.'/'.basename($rel)) ?? [];
            if (array_diff($original, $copy) !== []) {
                $this->note($pub->id, 'backup', 'The backup copy is incomplete. Nothing on the main site was changed.', ['status' => 'failed', 'backup_path' => $backupDir]);
                return;
            }
            $this->note($pub->id, 'backup', count($original).' item(s) backed up to '.$backupDir.'.', ['status' => 'backed_up', 'backup_path' => $backupDir]);
            $pub = DB::table('ra_hosting_publishes')->find($pub->id);
        }

        // 2. Main-domain address (switched off) and the forwarder in the main folder.
        $site = DB::table(RaFrontendSites::TABLE)->where('host', $setup->domain)->first();
        if ($site && (int) $site->ra_shop_id !== (int) $setup->ra_shop_id) {
            $this->note($pub->id, 'site', 'The main domain address belongs to another shop. Nothing was changed.', ['status' => 'failed']);
            return;
        }
        $siteId = $site->id ?? DB::table(RaFrontendSites::TABLE)->insertGetId(['host' => $setup->domain, 'slug' => RaFrontendSites::slug($setup->domain),
            'ra_shop_id' => $setup->ra_shop_id, 'default_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $setup->ra_shop_id)->orderBy('id')->value('id'),
            'secret' => Crypt::encryptString(RaFrontendSites::newSecret()), 'status' => 'disabled', 'storefront_enabled' => true,
            'notes' => 'Go live to main domain', 'created_at' => now(), 'updated_at' => now()]);
        RaFrontendSites::forgetInstalled();
        DB::table('ra_hosting_publishes')->where('id', $pub->id)->update(['frontend_site_id' => $siteId]);
        $site = DB::table(RaFrontendSites::TABLE)->find($siteId);
        $files = RaFrontendSites::packageFiles($site);
        $written = [];
        try {
            foreach ($files as $name => $body) {
                $sub = str_contains($name, '/') ? $rel.'/'.dirname($name) : $rel;
                if ($sub !== $rel) $cp->ensureDir($user, $sub);
                $cp->writeFile($user, $sub, basename($name), $body);
                $written[] = $name;
            }
            DB::table(RaFrontendSites::TABLE)->where('id', $siteId)->update(['status' => 'active', 'updated_at' => now()]);
            $r = $p->https('https://'.$setup->domain.'/');
            $after = ['mx' => $p->mx($setup->domain), 'a' => $p->a($setup->domain)];
            if (!$r['ok'] || $r['status'] !== 200 || $after !== $before) {
                throw new RuntimeException(!$r['ok'] || $r['status'] !== 200 ? 'The main domain did not answer as expected (HTTP '.$r['status'].').' : 'Mail or web address records changed.');
            }
        } catch (Throwable $e) {
            $this->rollback($pub->id, $user, $rel, $pub->backup_path ?? $backupDir, $original, $written, $siteId, $e->getMessage());
            return;
        }
        if (Schema::hasColumn(RaFrontendSites::TABLE, 'preview_only')) {
            DB::table(RaFrontendSites::TABLE)->where('id', $siteId)->update(['preview_only' => false]);
        }
        $this->note($pub->id, 'published', 'Live on '.$setup->domain.'. Mail and web address records unchanged. Backup kept at '.$pub->backup_path.'.', ['status' => 'published']);
        RaHostingAutoSetup::audit(null, (int) $setup->ra_shop_id, 'hosting_publish.published', ['publish' => $pub->id]);
    }

    /** Puts each file this publish replaced back from the backup, removes the ones it added, and switches the address off. */
    private function rollback(int $id, string $user, string $rel, string $backupDir, array $original, array $written, int $siteId, string $why): void
    {
        DB::table(RaFrontendSites::TABLE)->where('id', $siteId)->update(['status' => 'disabled', 'updated_at' => now()]);
        $cp = $this->cp();
        $problems = [];
        foreach ($written as $name) {
            $top = explode('/', $name)[0];
            try {
                $dir = str_contains($name, '/') ? $rel.'/'.dirname($name) : $rel;
                $backedUp = in_array($top, $original, true) && ($top === $name
                    || in_array(basename($name), $cp->listFiles($user, $backupDir.'/'.basename($rel).'/'.dirname($name)) ?? [], true));
                if ($backedUp) {
                    $cp->copy($user, $backupDir.'/'.basename($rel).'/'.$name, $dir);
                } else {
                    $cp->removeOwnFile($user, $dir, basename($name));
                }
            } catch (Throwable $e) {
                $problems[] = $name;
            }
        }
        $msg = 'Rolled back: '.$why.($problems ? ' Could not restore '.implode(', ', $problems).' automatically; the backup is at '.$backupDir.'.' : ' The main site files were put back.');
        $this->note($id, 'rollback', $msg, ['status' => $problems ? 'failed' : 'rolled_back']);
        RaHostingAutoSetup::audit(null, (int) DB::table('ra_hosting_publishes')->where('id', $id)->value('ra_shop_id'), 'hosting_publish.rolled_back', ['publish' => $id]);
    }
}
