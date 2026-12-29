<?php

namespace App\Services;

use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Host-bound rollout for the reusable collection journey. The pre-existing single
 * pilot remains supported, while further testweb pairs must be explicitly listed.
 * Neither a public request parameter nor a theme can enable new payment behavior.
 */
final class RaCollectionRollout
{
    public static function isTestweb(string $host): bool
    {
        // Exact testweb prefix, lower-case DNS name; no aliases, userinfo, ports or path.
        return strlen($host) <= 190 && preg_match(
            '/^testweb\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',
            $host
        ) === 1;
    }

    /** @return array<string,int> Exact host => shop ID, never an implicit all-shop switch. */
    public static function pairs(): array
    {
        $pairs = [];
        $conflicts = [];
        $add = static function (string $host, string $id) use (&$pairs, &$conflicts): void {
            if (!self::isTestweb($host) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)) return;
            $id = (int) $id;
            if (isset($pairs[$host]) && $pairs[$host] !== $id) $conflicts[$host] = true;
            $pairs[$host] = $id;
        };
        // Preserve the existing pilot configuration for its original testweb, and
        // never interpret defaults as consent for another shop.
        $add((string) config('ra_postcode.collection_payment_host', ''),
            (string) config('ra_postcode.collection_payment_shop', 0));
        foreach (explode(',', (string) config('ra_postcode.collection_rollout_pairs', '')) as $entry) {
            $bits = explode('=', trim($entry));
            if (count($bits) === 2) $add($bits[0], $bits[1]);
        }
        return array_diff_key($pairs, $conflicts);
    }

    /** For a customer request only, after the signed forwarder and tenant binding. */
    public static function eligible(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        $site = RaStaffPortalOrigin::site();
        if (!StorefrontTenant::bound() || StorefrontTenant::shop() !== $shop
            || (self::pairs()[$host] ?? null) !== $shop || !$site
            || (string) $site->host !== $host || (int) $site->ra_shop_id !== $shop
            || !request()->isSecure() || request()->getHost() !== $host
            || request()->attributes->get(RaDedicatedStorefront::ORIGIN) !== true
            || request()->attributes->get(RaDedicatedStorefront::CUSTOMER) !== true) {
            return false;
        }
        if (!Schema::hasTable('ra_frontend_sites') || !Schema::hasColumn('ra_frontend_sites', 'preview_only')) return false;

        // Re-read the authoritative row, not preview flags passed by a browser.
        return DB::table('ra_frontend_sites')->where('id', $site->id)->where('host', $host)
            ->where('ra_shop_id', $shop)->where('status', 'active')
            ->where('storefront_enabled', true)->where('preview_only', false)->exists();
    }

    /**
     * Reconciliation is intentionally independent of today's allowlist: removing a
     * rollout pair cannot abandon its previously persisted payment/capacity hold.
     * A request must still be a collection payment on a testweb host belonging to
     * the recorded tenant. Disabled site rows may be reconciled; no new sessions here.
     */
    public static function recordedHost(int $shop, string $host): bool
    {
        return self::isTestweb($host) && Schema::hasTable('ra_frontend_sites')
            && DB::table('ra_frontend_sites')->where('host', $host)->where('ra_shop_id', $shop)->exists();
    }
}
