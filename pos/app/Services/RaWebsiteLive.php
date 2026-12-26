<?php

namespace App\Services;

use App\Services\Hosting\PublicNetProbe;
use App\Services\Hosting\RaCpanelProvisioner;
use App\Services\Hosting\RaNetProbe;
use App\Services\Hosting\WhmHostingDriver;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * "Go live" by the shop itself (owner, 23 Dec 2026): choose a theme, look at it on testweb.<domain>, then put it on the
 * main website. The first time, the main domain is connected to the POS: the few files the website forwarder replaces are
 * copied to a backup folder first, everything else of the old website stays where it is, and the new site is checked from
 * outside. Anything that fails puts the old files back. After that, changing theme is one click.
 *
 * Only a domain whose testweb.<domain> Repair Access has already connected to the shop can be used, only inside the same
 * hosting account, and no DNS, mail or certificate setting is ever changed. Switch: RA_THEME_SELF_GOLIVE (off).
 */
final class RaWebsiteLive
{
    public const TABLE = 'ra_website_lives';
    private const OWN = ['ra-config.php', 'site-assets/custom.css', 'index.php', '.htaccess']; // .htaccess last: it switches the site over

    public static function enabled(): bool
    {
        return RaThemeStore::enabled() && (bool) config('ra_storefront_themes.self_golive_enabled') && Schema::hasTable(self::TABLE);
    }

    // ---------- Addresses ----------

    private static function prefix(): string
    {
        return config('ra_hosting_setup.testweb_prefix', 'testweb').'.';
    }

    /** The theme the shop has chosen but not installed yet, or null. It shows on the preview address straight away (26 Dec 2026). */
    public static function chosen(int $shop): ?array
    {
        $c = RaStorefrontThemes::choice($shop);
        $t = $c && $c->draft_theme ? RaStorefrontThemes::find((string) $c->draft_theme, (string) $c->draft_version) : null;
        if (!$t || $t['status'] !== 'ready' || !RaStorefrontThemes::allowed($t, $shop)) return null;
        $owner = RaThemeShop::ownerOf($t['slug']);
        return $owner && (int) $owner !== $shop ? null : $t;
    }

    /** Nothing to pay for this theme now. */
    public static function free(array $quote): bool
    {
        return $quote['kind'] !== 'unavailable' && ($quote['total'] === 0 || RaKeepFree::on());
    }

    /** Does the preview address really show the theme? Asks the address itself; remembered for a minute. */
    public static function previewShows(int $shop): bool
    {
        [$host, $t] = [self::previewHost($shop), self::state($shop)['theme']];
        return $host && $t && Cache::remember('ra-preview-shows-'.$shop.'-'.$t['slug'], 60, fn () => self::shows($host, $t['slug']) ? 1 : 0) === 1;
    }

    private static function shows(string $host, string $slug): bool
    {
        $r = self::probe()->https('https://'.$host.'/');
        return $r['ok'] && $r['status'] === 200 && str_contains($r['body'], self::mark($slug));
    }

    /** Printed in the page head, so a check from outside can tell which theme an address shows. */
    public static function mark(string $slug): string
    {
        return '<meta name="ra-theme" content="'.$slug.'">';
    }

    private static function sites(int $shop)
    {
        return RaFrontendSites::installed()
            ? DB::table(RaFrontendSites::TABLE)->where('ra_shop_id', $shop)->where('status', 'active')->where('storefront_enabled', true)->orderBy('id')->get() : collect();
    }

    private static function preview(object $site): bool
    {
        return (bool) ($site->preview_only ?? false) || str_starts_with((string) $site->host, config('ra_hosting_setup.testweb_prefix', 'testweb').'.');
    }

    public static function isPreview(int $shop, string $host): bool
    {
        return self::sites($shop)->contains(fn ($s) => strtolower((string) $s->host) === strtolower($host) && self::preview($s));
    }

    /** The address where the shop sees its theme before going live, or null. */
    public static function previewHost(int $shop): ?string
    {
        $saved = (string) DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->value('subdomain');
        $all = self::sites($shop)->filter(fn ($s) => self::preview($s))->pluck('host');
        return $all->first(fn ($h) => $h === $saved) ?? $all->first();
    }

    /** The shop's main domain: the one its testweb. address belongs to. */
    public static function domain(int $shop): ?string
    {
        $prefix = config('ra_hosting_setup.testweb_prefix', 'testweb').'.';
        $host = self::sites($shop)->pluck('host')->first(fn ($h) => str_starts_with((string) $h, $prefix));
        $d = $host ? substr((string) $host, strlen($prefix)) : null;
        return $d && RaFrontendSites::validHost($d) && !RaHostingAutoSetup::ours($d) ? $d : null;
    }

    /** The connected main website (not a preview), or null. */
    public static function mainHost(int $shop): ?string
    {
        return self::sites($shop)->first(fn ($s) => !self::preview($s))?->host;
    }

    public static function record(int $shop): ?object
    {
        return Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('host', 'not like', self::prefix().'%')->orderByDesc('id')->first() : null;
    }

    /** Everything the page shows. Makes no network call. */
    public static function state(int $shop): array
    {
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->where('status', 'installed')->first();
        $t = $site ? RaStorefrontThemes::find((string) $site->theme_slug, (string) $site->version) : self::chosen($shop);
        $c = RaStorefrontThemes::choice($shop);
        $live = $c && $c->published_theme ? RaStorefrontThemes::find((string) $c->published_theme, (string) $c->published_version) : null;
        $main = self::mainHost($shop);
        $rec = self::record($shop);
        return ['theme' => $t, 'preview' => self::previewHost($shop), 'domain' => $main ?? self::domain($shop), 'connected' => $main !== null,
            'live' => $main ? ($live['name'] ?? 'Standard design') : null, 'same' => $main && $t && $live && $t['slug'] === $live['slug'] && $t['version'] === $live['version'],
            'previous' => $main && $site && $site->previous_theme ? self::label((string) $site->previous_theme) : null,
            'record' => $rec, 'restorable' => $main && $rec && in_array($rec->status, ['live', 'saved', 'needs_help'], true) && $rec->host === $main, 'hosting' => self::hosting() !== null];
    }

    private static function label(string $key): string
    {
        if ($key === 'standard') return 'Standard design';
        [$slug, $version] = explode('@', $key, 2) + [1 => ''];
        return RaStorefrontThemes::find($slug, $version)['name'] ?? $slug;
    }

    // ---------- Hosting ----------

    /** The hosting connection. The automatic signup set-up may stay off ("manual"): this uses the same saved connection directly. */
    private static function hosting(): ?RaCpanelProvisioner
    {
        $d = app(RaHostingAutoSetup::class)->driver();
        if ($d instanceof RaCpanelProvisioner) return $d;
        return config('ra_hosting_setup.whm.host') && config('ra_hosting_setup.whm.user') && config('ra_hosting_setup.whm.token') ? app(WhmHostingDriver::class) : null;
    }

    private static function probe(): RaNetProbe
    {
        return app()->bound(RaNetProbe::class) ? app(RaNetProbe::class) : new PublicNetProbe();
    }

    /**
     * Read-only checks before the main domain is connected.
     * @return array{checks:list<array{label:string,ok:bool,detail:string}>, ok:bool, user:?string, rel:?string, host:?string}
     */
    public static function check(int $shop): array
    {
        $out = ['checks' => [], 'ok' => false, 'user' => null, 'rel' => null, 'host' => null];
        $add = function (string $label, bool $ok, string $bad) use (&$out): bool { $out['checks'][] = ['label' => $label, 'ok' => $ok, 'detail' => $ok ? '' : $bad]; return $ok; };
        $d = self::domain($shop);
        if (!$add('Your preview address is set up', $d !== null, 'Ask Repair Access support to set up a testweb address on your domain first.')) return $out;
        $test = config('ra_hosting_setup.testweb_prefix', 'testweb').'.'.$d;
        $taken = DB::table(RaFrontendSites::TABLE)->whereIn('host', [$d, 'www.'.$d])->where('ra_shop_id', '!=', $shop)->exists()
            || DB::table('ra_storefront_domains')->whereIn('domain', [$d, 'www.'.$d])->where('ra_shop_id', '!=', $shop)->exists();
        if (!$add($d.' belongs to your shop', !$taken, 'This address is recorded for another shop. Ask Repair Access support.')) return $out;
        $cp = self::hosting();
        if (!$add('Repair Access can reach your hosting', $cp !== null, 'The hosting connection is not set up. Ask Repair Access support.')) return $out;
        try {
            $m = $cp->findDomain($d);
            $user = count($m) === 1 && !$m[0]['suspended'] ? (string) $m[0]['user'] : null;
            $own = $user !== null && !in_array($user, (array) config('ra_hosting_setup.own_cpanel_users', []), true);
            $same = $own && array_key_exists($test, $cp->subdomains($user));
            if (!$add($d.' and '.$test.' are in the same hosting account', $same, 'We could not match your main website to your preview address in our hosting. Ask Repair Access support.')) return $out;
            $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$user.'/';
            $root = rtrim((string) $m[0]['docroot'], '/');
            $rel = str_starts_with($root.'/', $home) ? trim(substr($root, strlen($home)), '/') : '';
            if (!$add('Your website folder was found', $rel !== '' && $cp->listFiles($user, $rel) !== null, 'The folder of your current website could not be opened. Ask Repair Access support.')) return $out;
        } catch (Throwable $e) {
            report($e);
            $add('Your hosting answers', false, 'Your hosting did not answer. Please try again in a few minutes.');
            return $out;
        }
        $p = self::probe();
        $ips = $p->a($d);
        if (!$add($d.' points to our hosting', $ips !== [] && array_intersect($ips, $p->a($test)) !== [], $d.' points somewhere else at the moment, so the change would not be seen there. Ask Repair Access support.')) return $out;
        $r = $p->https('https://'.$d.'/');
        if (!$add('The secure certificate (https) works', $r['ok'], 'https://'.$d.' has no valid certificate yet. Ask Repair Access support.')) return $out;
        // Keep the address the shop's visitors already use: when shop.co.uk forwards to www.shop.co.uk, www stays the main one.
        $www = in_array($r['status'], [301, 302, 303, 307, 308], true) && ($w = $p->https('https://www.'.$d.'/'))['ok'] && $w['status'] === 200;
        return ['ok' => true, 'user' => $user, 'rel' => $rel, 'host' => $www ? 'www.'.$d : $d] + $out;
    }

    // ---------- Go live ----------

    /** Puts the shop's installed theme on its main website, connecting the main domain first when needed. Returns the message to show. */
    public static function go(int $shop, int $actor): string
    {
        abort_unless(self::enabled(), 404);
        $lock = Cache::lock('ra-website-live-'.$shop, 600);
        if (!$lock->get()) self::fail('Going live is already running. Please wait a minute and look again.');
        try {
            $s = self::state($shop);
            $t = $s['theme'];
            $owned = $t && in_array($t['slug'], RaThemeStore::ownedSlugs($shop), true);
            // Chosen but not installed yet: going live installs it, when there is nothing to pay.
            $take = $t && !$owned && RaThemeStore::active($shop) === null;
            if (!$owned && !$take) self::fail('Choose a theme first.');
            if ($take && !self::free(RaThemeStore::quote($shop, $t))) self::fail('Please pay for “'.$t['name'].'” first, from the last step in Website Management.');
            if (RaStorefrontThemes::template($t) === null) self::fail('This theme cannot be opened right now. Your website has not changed.');
            $install = fn () => $take ? RaThemeStore::checkout($shop, $actor, $t) : null;
            if ($s['connected']) {
                $install();
                self::publish($shop, $actor, $t, $s['same']);
                return '“'.$t['name'].'” is now on '.$s['domain'].'.';
            }
            @set_time_limit(300);
            $c = self::check($shop);
            if (!$c['ok']) self::fail('Not changed: '.collect($c['checks'])->firstWhere('ok', false)['detail']);
            $install();
            $before = RaStorefrontThemes::choice($shop);
            self::publish($shop, $actor, $t, false);
            try {
                self::connect($shop, $actor, $c + ['domain' => (string) self::domain($shop)]);
            } catch (Throwable $e) {
                DB::table('ra_shop_themes')->where('ra_shop_id', $shop)->update(['published_theme' => $before?->published_theme, 'published_version' => $before?->published_version,
                    'published_at' => $before?->published_at, 'published_by' => $before?->published_by, 'updated_at' => now()]);
                DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->update(['live_at' => null, 'live_domain' => null, 'previous_theme' => null, 'updated_at' => now()]);
                throw $e;
            }
            return '“'.$t['name'].'” is now live on '.$c['host'].'. Your old website is kept, and you can put it back here.';
        } finally {
            $lock->release();
        }
    }

    private static function publish(int $shop, int $actor, array $t, bool $same): void
    {
        DB::transaction(function () use ($shop, $actor, $t, $same) {
            $c = RaStorefrontThemes::choice($shop);
            $previous = $c && $c->published_theme ? $c->published_theme.'@'.$c->published_version : 'standard';
            DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $shop], ['published_theme' => $t['slug'], 'published_version' => $t['version'],
                'published_at' => now(), 'published_by' => $actor, 'updated_by' => $actor, 'updated_at' => now()]);
            DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->update(($same ? [] : ['previous_theme' => $previous])
                + ['live_branding' => json_encode(RaThemeShop::branding($shop)), 'live_at' => now(), 'live_domain' => self::mainHost($shop) ?? self::domain($shop), 'updated_at' => now()]);
            RaHostingAutoSetup::audit($actor, $shop, 'themes.golive', ['theme' => $t['slug'].'@'.$t['version'], 'previous' => $previous]);
        });
    }

    /** The published design with the logo, colours and font it went live with; null keeps the shop's usual page. */
    public static function liveTemplate(int $shop): ?string
    {
        $html = RaStorefrontThemes::publishedTemplate($shop);
        if ($html === null || !self::enabled()) return $html;
        $c = RaStorefrontThemes::choice($shop);
        $t = RaStorefrontThemes::find((string) $c->published_theme, (string) $c->published_version);
        $b = json_decode((string) DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->value('live_branding'), true);
        return is_array($b) ? \App\Http\Controllers\RaStorefrontThemesController::withBranding($html, RaThemeShop::css($t, $b + ['logo_url' => null, 'primary' => null, 'font' => 'theme'])) : $html;
    }

    /** Back to the design the main website had before the last change. */
    public static function previousTheme(int $shop, int $actor): string
    {
        abort_unless(self::enabled(), 404);
        $s = self::state($shop);
        if (!$s['connected'] || !$s['previous']) self::fail('There is no earlier design to go back to.');
        DB::transaction(function () use ($shop, $actor) {
            $c = RaStorefrontThemes::choice($shop);
            $key = (string) DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->value('previous_theme');
            [$slug, $version] = $key === 'standard' ? [null, null] : explode('@', $key, 2) + [1 => null];
            DB::table('ra_shop_themes')->where('ra_shop_id', $shop)->update(['published_theme' => $slug, 'published_version' => $version,
                'published_at' => $slug ? now() : null, 'published_by' => $actor, 'updated_by' => $actor, 'updated_at' => now()]);
            DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->update(['previous_theme' => $c->published_theme ? $c->published_theme.'@'.$c->published_version : 'standard', 'updated_at' => now()]);
            RaHostingAutoSetup::audit($actor, $shop, 'themes.golive_rolled_back', ['restored' => $key]);
        });
        return $s['domain'].' is back on “'.$s['previous'].'”.';
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['golive' => $message]);
    }

    // ---------- Connecting the main domain ----------

    /** The forwarder files for the main domain. $old is the .htaccess that is there now. */
    public static function files(object $site, string $domain, string $old = ''): array
    {
        $f = array_intersect_key(RaFrontendSites::packageFiles($site), array_flip(self::OWN));
        $q = str_replace('.', '\.', $domain);
        $h = str_replace('.', '\.', (string) $site->host);
        $f['.htaccess'] = str_replace(["DirectoryIndex index.php\n", "RewriteEngine On\n"], ["DirectoryIndex index.php index.html index.htm\n", "RewriteEngine On\n
# Other websites kept in folders inside this one are left alone.
RewriteCond %{HTTP_HOST} !^(www\.)?{$q}(:\d+)?$ [NC]
RewriteRule ^ - [L]

# One address for visitors.
RewriteCond %{HTTP_HOST} !^{$h}(:\d+)?$ [NC]
RewriteCond %{REQUEST_URI} !^/\.well-known/
RewriteRule ^ https://{$site->host}%{REQUEST_URI} [L,R=302]
"], $f['.htaccess'], $n);
        if ($n !== 2) throw new RuntimeException('The website package has changed: the main domain rules could not be added.');
        return self::ordered($f, $old);
    }

    /** The forwarder files for a preview address, which has its own folder. */
    private static function previewFiles(object $site, string $old): array
    {
        return self::ordered(array_intersect_key(RaFrontendSites::packageFiles($site), array_flip(self::OWN)), $old);
    }

    private static function ordered(array $f, string $old): array
    {
        // The PHP version the shop's hosting chose for this folder stays.
        if (preg_match('/^# php -- BEGIN cPanel-generated handler.*?^# php -- END cPanel-generated handler[^\n]*$/ms', $old, $m)) $f['.htaccess'] .= "\n".$m[0]."\n";
        uksort($f, fn ($a, $b) => array_search($a, self::OWN, true) <=> array_search($b, self::OWN, true));
        return $f;
    }

    /**
     * Connects the shop's testweb address to the POS when an older website still sits in its folder, so the chosen theme shows
     * there (26 Dec 2026). Same safety as going live: the files it replaces are copied first, the rest stays, and a failed
     * check puts everything back. $host is only given by Repair Access for a testweb address that has no connection yet.
     */
    public static function connectPreview(int $shop, ?int $actor, ?string $host = null): string
    {
        abort_unless(self::enabled(), 404);
        $lock = Cache::lock('ra-website-live-'.$shop, 600);
        if (!$lock->get()) self::fail('This is already running. Please wait a minute and look again.');
        try {
            $t = self::state($shop)['theme'];
            if (!$t) self::fail('Choose a theme first.');
            $host = strtolower($host ?? (string) self::previewHost($shop));
            if (!str_starts_with($host, self::prefix()) || !RaFrontendSites::validHost($host)) self::fail('Your shop has no preview address yet. Ask Repair Access support to set one up.');
            $domain = substr($host, strlen(self::prefix()));
            foreach ([[RaFrontendSites::TABLE, 'host'], ['ra_storefront_domains', 'domain']] as [$table, $col]) {
                if (DB::table($table)->whereIn($col, [$host, $domain, 'www.'.$domain])->where('ra_shop_id', '!=', $shop)->exists()) self::fail('This address is recorded for another shop. Ask Repair Access support.');
            }
            $cp = self::hosting();
            if (!$cp) self::fail('The hosting connection is not set up. Ask Repair Access support.');
            @set_time_limit(300);
            $user = $rel = null;
            try {
                $m = $cp->findDomain($domain);
                $user = count($m) === 1 && !$m[0]['suspended'] ? (string) $m[0]['user'] : null;
                if ($user !== null && !in_array($user, (array) config('ra_hosting_setup.own_cpanel_users', []), true)) {
                    $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$user.'/';
                    $root = rtrim((string) ($cp->subdomains($user)[$host] ?? ''), '/');
                    $rel = str_starts_with($root.'/', $home) ? trim(substr($root, strlen($home)), '/') : '';
                    // Only a folder of its own: never the main website's folder.
                    if ($rel === '' || $root === rtrim((string) $m[0]['docroot'], '/') || $cp->listFiles($user, $rel) === null) $rel = null;
                }
            } catch (Throwable $e) {
                report($e);
                self::fail('Your hosting did not answer. Please try again in a few minutes.');
            }
            if (!$rel) self::fail('We could not find the folder of '.$host.' in our hosting. Ask Repair Access support.');
            self::connect($shop, $actor, ['user' => $user, 'rel' => $rel, 'host' => $host, 'domain' => $domain], $t['slug']);
            Cache::forget('ra-preview-shows-'.$shop.'-'.$t['slug']);
            return $host.' now shows “'.$t['name'].'”. The files that were there before are kept.';
        } finally {
            $lock->release();
        }
    }

    private static function split(string $rel, string $name): array
    {
        return str_contains($name, '/') ? [$rel.'/'.dirname($name), basename($name)] : [$rel, $name];
    }

    /** Puts back what was on the preview address before connectPreview. Used by Repair Access. */
    public static function restorePreview(int $shop): bool
    {
        $rec = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('host', 'like', self::prefix().'%')->where('status', 'live')->orderByDesc('id')->first();
        $cp = self::hosting();
        if (!$rec || !$cp) return false;
        $left = self::putBack($cp, $rec);
        // The old page used this connection for its own bookings, so it stays on.
        if (!$left) DB::table(RaFrontendSites::TABLE)->where('id', $rec->frontend_site_id)->update(['status' => 'active', 'updated_at' => now()]);
        DB::table(self::TABLE)->where('id', $rec->id)->update(['status' => $left ? 'needs_help' : 'restored', 'updated_at' => now()]);
        RaHostingAutoSetup::audit(null, $shop, 'website.restored', ['host' => $rec->host, 'not_restored' => $left]);
        return !$left;
    }

    /** $preview: the theme a preview address must show afterwards; null when connecting the main website. */
    private static function connect(int $shop, ?int $actor, array $c, ?string $preview = null): void
    {
        $cp = self::hosting();
        $p = self::probe();
        [$user, $rel, $host] = [$c['user'], $c['rel'], $c['host']];
        $domain = (string) $c['domain'];
        $mx = $p->mx($domain);
        $table = RaFrontendSites::TABLE;
        $row = DB::table($table)->where('host', $host)->first();
        $branch = DB::table($table)->where('host', config('ra_hosting_setup.testweb_prefix', 'testweb').'.'.$domain)->value('default_branch_id');
        $id = $row->id ?? DB::table($table)->insertGetId(['host' => $host, 'slug' => RaFrontendSites::slug($host), 'ra_shop_id' => $shop, 'default_branch_id' => $branch,
            'secret' => Crypt::encryptString(RaFrontendSites::newSecret()), 'status' => 'disabled', 'storefront_enabled' => true, 'notes' => $preview ? 'Preview address' : 'Main website (shop went live)',
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()] + ($preview && Schema::hasColumn($table, 'preview_only') ? ['preview_only' => true] : []));
        RaFrontendSites::forgetInstalled();
        $backup = trim((string) config('ra_hosting_setup.backups_dir', 'ra-backups'), '/').'/'.$domain.'-'.now()->format('YmdHis');
        $rec = DB::table(self::TABLE)->insertGetId(['ra_shop_id' => $shop, 'domain' => $domain, 'host' => $host, 'cpanel_user' => $user, 'folder' => $rel, 'backup_path' => $backup,
            'frontend_site_id' => $id, 'status' => 'started', 'saved' => '[]', 'added' => '[]', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        $note = fn (array $v) => DB::table(self::TABLE)->where('id', $rec)->update($v + ['updated_at' => now()]);
        try {
            // 1. Copy the files that will be replaced, and read each copy back before anything is touched.
            $saved = $added = [];
            foreach (self::OWN as $name) {
                [$dir, $file] = self::split($rel, $name);
                if (!in_array($file, $cp->listFiles($user, $dir) ?? [], true)) { $added[] = $name; continue; }
                [$to] = self::split($backup, $name);
                $cp->ensureDir($user, $to);
                $cp->copy($user, $dir.'/'.$file, $to);
                $body = $cp->readFile($user, $dir, $file);
                if ($body === null || $cp->readFile($user, $to, $file) !== $body) throw new RuntimeException('The backup copy could not be checked.');
                $saved[] = $name;
            }
            $note(['saved' => json_encode($saved), 'added' => json_encode($added), 'status' => 'saved']);
            // 2. Switch over.
            $site = DB::table($table)->where('id', $id)->first();
            $old = in_array('.htaccess', $saved, true) ? (string) $cp->readFile($user, $rel, '.htaccess') : '';
            DB::table($table)->where('id', $id)->update(['status' => 'active', 'storefront_enabled' => true, 'updated_at' => now()]
                + (!$preview && Schema::hasColumn($table, 'preview_only') ? ['preview_only' => false] : []));
            foreach ($preview ? self::previewFiles($site, $old) : self::files($site, $domain, $old) as $name => $body) {
                [$dir, $file] = self::split($rel, $name);
                if ($dir !== $rel) $cp->ensureDir($user, $dir);
                $cp->writeFile($user, $dir, $file, $body);
            }
            // 3. Look at it from outside: the page and the shop's own catalogue must answer. Hosting may need a moment.
            for ($i = 0; $i < 4; $i++) {
                if ($i && !app()->runningUnitTests()) sleep(3);
                $page = $p->https('https://'.$host.'/');
                $cat = $p->https('https://'.$host.'/shop-catalogue.php');
                if ($ok = $page['ok'] && $page['status'] === 200 && $cat['status'] === 200 && str_starts_with(ltrim($cat['body']), '{')
                    && (!$preview || str_contains($page['body'], self::mark($preview)))) break;
            }
            if (!$ok) throw new RuntimeException('The new website did not answer as expected (page '.$page['status'].', catalogue '.$cat['status'].').');
            if ($p->mx($domain) !== $mx) throw new RuntimeException('Mail records changed during the switch.');
            $note(['status' => 'live', 'live_at' => now(), 'message' => null]);
            RaHostingAutoSetup::audit($actor, $shop, 'website.connected', ['host' => $host, 'backup' => $backup]);
        } catch (Throwable $e) {
            report($e);
            $left = self::putBack($cp, DB::table(self::TABLE)->where('id', $rec)->first());
            // A preview address that was connected before stays as it was.
            if ($preview && $row) DB::table($table)->where('id', $id)->update(['status' => $row->status, 'storefront_enabled' => $row->storefront_enabled, 'updated_at' => now()]);
            $note(['status' => $left ? 'needs_help' : 'rolled_back', 'message' => mb_substr($e->getMessage(), 0, 300)]);
            RaHostingAutoSetup::audit($actor, $shop, 'website.connect_failed', ['host' => $host, 'reason' => mb_substr($e->getMessage(), 0, 200), 'not_restored' => $left]);
            if ($preview) self::fail($left ? 'Your preview address may need help. Please contact Repair Access support. The backup is safe.'
                : 'Your preview address did not pass its checks, so it was put back as it was. Please try again later or ask Repair Access support.');
            self::fail($left ? 'Going live stopped and your old website may need help. Please contact Repair Access support now. The backup is safe.'
                : 'Going live did not pass its checks, so your old website was put back. Please try again later or ask Repair Access support.');
        }
    }

    /** Puts every replaced file back and removes the added ones. Returns the names that could not be put back. */
    private static function putBack(RaCpanelProvisioner $cp, object $rec): array
    {
        $left = [];
        $names = array_reverse(self::OWN);
        // The website goes back to the shop's own files first; the address is switched off after that.
        if (in_array($rec->status, ['saved', 'live', 'needs_help'], true)) foreach ($names as $name) {
            [$dir, $file] = self::split($rec->folder, $name);
            [$from] = self::split($rec->backup_path, $name);
            try {
                if (in_array($name, json_decode($rec->saved, true) ?: [], true)) {
                    $body = $cp->readFile($rec->cpanel_user, $from, $file);
                    if ($body === null) throw new RuntimeException('Backup missing: '.$name);
                    $cp->copy($rec->cpanel_user, $from.'/'.$file, $dir);
                    if ($cp->readFile($rec->cpanel_user, $dir, $file) !== $body) $cp->writeFile($rec->cpanel_user, $dir, $file, $body);
                    if ($cp->readFile($rec->cpanel_user, $dir, $file) !== $body) throw new RuntimeException('Not restored: '.$name);
                } elseif (in_array($file, $cp->listFiles($rec->cpanel_user, $dir) ?? [], true)) {
                    $cp->removeOwnFile($rec->cpanel_user, $dir, $file);
                }
            } catch (Throwable $e) {
                report($e);
                $left[] = $name;
            }
        }
        if (!$left) DB::table(RaFrontendSites::TABLE)->where('id', $rec->frontend_site_id)->update(['status' => 'disabled', 'updated_at' => now()]);
        return $left;
    }

    /** The shop puts its old website back on the main domain. The theme stays chosen and stays on the preview address. */
    public static function restore(int $shop, int $actor): string
    {
        abort_unless(self::enabled(), 404);
        $lock = Cache::lock('ra-website-live-'.$shop, 600);
        if (!$lock->get()) self::fail('Going live is already running. Please wait a minute and look again.');
        try {
            $s = self::state($shop);
            $cp = self::hosting();
            if (!$s['restorable'] || !$cp) self::fail('There is no old website to put back.');
            @set_time_limit(300);
            $rec = $s['record'];
            $left = self::putBack($cp, $rec);
            DB::table(self::TABLE)->where('id', $rec->id)->update(['status' => $left ? 'needs_help' : 'restored', 'updated_at' => now()]);
            RaHostingAutoSetup::audit($actor, $shop, 'website.restored', ['host' => $rec->host, 'not_restored' => $left]);
            if ($left) self::fail('Your old website could not be put back completely. Please contact Repair Access support now. The backup is safe.');
            DB::table('ra_shop_themes')->where('ra_shop_id', $shop)->update(['published_theme' => null, 'published_version' => null, 'published_at' => null, 'published_by' => null, 'updated_at' => now()]);
            DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->update(['live_at' => null, 'live_domain' => null, 'previous_theme' => null, 'updated_at' => now()]);
            return 'Your old website is back on '.$rec->host.'.';
        } finally {
            $lock->release();
        }
    }
}
