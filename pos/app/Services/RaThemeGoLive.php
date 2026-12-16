<?php

namespace App\Services;

use App\Services\ThemeStore\{DomainChecker, RealDomainChecker};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Owner-only "Go live on my main domain". Shows the exact target, proves the shop controls the domain (TXT record),
 * checks it points at this server with a valid certificate, and checks that both the new design and the design it
 * would roll back to load. Only when every check passes does the main domain switch; otherwise nothing changes.
 * Page addresses are unchanged because only the home page design is swapped; every other route stays the same.
 */
final class RaThemeGoLive
{
    public static ?DomainChecker $checker = null;

    public static function enabled(): bool
    {
        return RaThemeStore::enabled() && (bool) config('ra_storefront_themes.golive_enabled');
    }

    private static function checker(): DomainChecker
    {
        return self::$checker ?? new RealDomainChecker;
    }

    /** The shop's own main-domain addresses (set up by the operator in Website domains). */
    public static function domains(int $shop): array
    {
        return DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->orderBy('id')->pluck('domain')->map(fn ($d) => strtolower($d))->all();
    }

    public static function site(int $shop): ?object
    {
        return DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->first();
    }

    /** The TXT value the owner adds at _repairaccess.<domain>. Created once per site. */
    public static function token(int $shop): ?string
    {
        $site = self::site($shop);
        if (!$site) return null;
        if (!$site->verify_token) {
            DB::table('ra_theme_sites')->where('id', $site->id)->whereNull('verify_token')->update(['verify_token' => 'ra-verify='.Str::lower(Str::random(32))]);
            $site = self::site($shop);
        }
        return $site->verify_token;
    }

    /** What the main domain would roll back to: the design live now, or the standard design. */
    public static function rollbackTarget(int $shop): array
    {
        $c = RaStorefrontThemes::choice($shop);
        if ($c && $c->published_theme && RaStorefrontThemes::publishEnabled()) {
            $t = RaStorefrontThemes::find((string) $c->published_theme, (string) $c->published_version);
            return ['key' => $c->published_theme.'@'.$c->published_version, 'label' => $t['name'] ?? $c->published_theme, 'loads' => $t && RaStorefrontThemes::template($t) !== null];
        }
        return ['key' => 'standard', 'label' => 'Standard design', 'loads' => is_file(resource_path('views/ra/website/dedicated-shop.html'))];
    }

    /** @return array<int,array{key:string,label:string,ok:bool,detail:string}> */
    public static function checks(int $shop, string $domain): array
    {
        $domain = strtolower(trim($domain));
        $out = [];
        $add = function (string $key, string $label, bool $ok, string $detail) use (&$out) { $out[] = compact('key', 'label', 'ok', 'detail'); };
        $site = self::site($shop);
        $t = $site ? RaStorefrontThemes::find((string) $site->theme_slug, (string) $site->version) : null;
        $add('installed', 'Your design is installed on your theme site', (bool) ($site && $site->status === 'installed'),
            $site && $site->status === 'installed' ? $site->subdomain : 'Buy or choose a design first.');
        $add('owner', 'This domain is one of your shop\'s addresses', in_array($domain, self::domains($shop), true),
            in_array($domain, self::domains($shop), true) ? $domain : 'Ask support to add '.$domain.' to your shop first.');
        $add('publishing', 'Theme publishing is switched on for this server', RaStorefrontThemes::publishEnabled(),
            RaStorefrontThemes::publishEnabled() ? 'On' : 'Off on this server.');
        $c = self::checker();
        $token = self::token($shop);
        $txt = $c->txt('_repairaccess.'.$domain);
        $add('txt', 'You control the domain (TXT record)', $token !== null && in_array($token, $txt, true),
            'Add a TXT record at _repairaccess.'.$domain.' with the value '.($token ?? '—').'.');
        $ips = array_filter(array_map('trim', explode(',', (string) config('ra_storefront_themes.server_ips'))));
        $host = strtolower(trim((string) config('ra_storefront_themes.server_host')));
        $a = $c->a($domain);
        $cname = $c->cname($domain);
        $points = ($ips && array_intersect($a, $ips)) || ($host !== '' && $cname === $host);
        $add('dns', 'The domain points to this server', (bool) $points,
            $points ? 'OK' : (!$ips && $host === '' ? 'The server address is not configured yet.' : 'Point '.$domain.' to '.($ips ? implode(' or ', $ips) : $host).'. Found: '.(implode(', ', $a) ?: ($cname ?? 'nothing')).'.'));
        $ssl = $c->ssl($domain);
        $add('ssl', 'Secure certificate (HTTPS) is valid', $ssl['ok'], $ssl['detail']);
        $loads = $t && RaStorefrontThemes::template($t) !== null;
        $add('design', 'The new design loads', $loads, $loads ? $t['name'].' '.$t['version'] : 'The design files are missing.');
        $rb = self::rollbackTarget($shop);
        $add('rollback', 'The current design can be restored', $rb['loads'], $rb['label']);
        return $out;
    }

    /** Switches the main domain to the installed design only when every check passes. */
    public static function goLive(int $shop, int $actor, string $domain): array
    {
        abort_unless(self::enabled(), 404);
        $checks = self::checks($shop, $domain);
        $site = self::site($shop);
        if ($site) DB::table('ra_theme_sites')->where('id', $site->id)->update(['last_checks' => json_encode($checks), 'updated_at' => now()]);
        $failed = array_values(array_filter($checks, fn ($c) => !$c['ok']));
        if ($failed) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'themes.golive_blocked',
                'details' => json_encode(['domain' => $domain, 'failed' => array_column($failed, 'key')]), 'created_at' => now(), 'updated_at' => now()]);
            throw ValidationException::withMessages(['golive' => 'Not switched: '.$failed[0]['label'].' — '.$failed[0]['detail'].' Your current website is unchanged.']);
        }
        DB::transaction(function () use ($shop, $actor, $domain, $site) {
            $rb = self::rollbackTarget($shop);
            DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $shop], ['published_theme' => $site->theme_slug, 'published_version' => $site->version,
                'published_at' => now(), 'published_by' => $actor, 'updated_by' => $actor, 'updated_at' => now()]);
            DB::table('ra_theme_sites')->where('id', $site->id)->update(['previous_theme' => $rb['key'], 'live_domain' => strtolower($domain), 'live_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'themes.golive',
                'details' => json_encode(['domain' => $domain, 'theme' => $site->theme_slug.'@'.$site->version, 'previous' => $rb['key']]), 'created_at' => now(), 'updated_at' => now()]);
        });
        return $checks;
    }

    /** Puts the main domain back on the design it had before going live. */
    public static function rollback(int $shop, int $actor): string
    {
        abort_unless(self::enabled(), 404);
        $site = self::site($shop);
        if (!$site || !$site->live_at || !$site->previous_theme) throw ValidationException::withMessages(['golive' => 'There is nothing to roll back.']);
        DB::transaction(function () use ($shop, $actor, $site) {
            [$slug, $version] = $site->previous_theme === 'standard' ? [null, null] : explode('@', $site->previous_theme, 2) + [1 => null];
            DB::table('ra_shop_themes')->where('ra_shop_id', $shop)->update(['published_theme' => $slug, 'published_version' => $version,
                'published_at' => $slug ? now() : null, 'published_by' => $actor, 'updated_by' => $actor, 'updated_at' => now()]);
            DB::table('ra_theme_sites')->where('id', $site->id)->update(['live_at' => null, 'live_domain' => null, 'previous_theme' => null, 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'themes.golive_rolled_back',
                'details' => json_encode(['domain' => $site->live_domain, 'restored' => $site->previous_theme]), 'created_at' => now(), 'updated_at' => now()]);
        });
        return $site->previous_theme === 'standard' ? 'Standard design' : $site->previous_theme;
    }
}
