<?php

namespace App\Support;

use Illuminate\Http\Request;

final class RaPortalHosts
{
    public const REQUEST_KEY = 'ra_portal';
    public const STAFF = 'staff';
    public const OPERATOR = 'operator';
    /** Set on a staff portal request that may use the free-trial signup (RA_TRIAL_ON_STAFF_HOST). */
    public const TRIAL_KEY = 'ra_portal_trial';

    public static function enabled(): bool
    {
        return config('ra_portals.enabled') === true;
    }

    public static function host(string $portal): string
    {
        return strtolower(trim((string) config('ra_portals.'.$portal.'_host')));
    }

    public static function purpose(Request $request): ?string
    {
        $staff = self::host(self::STAFF);
        $operator = self::host(self::OPERATOR);
        foreach ([$staff, $operator] as $domain) {
            abort_unless(str_contains($domain, '.') && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME), 503);
        }
        abort_if($staff === $operator, 503);

        return match (strtolower($request->getHost())) {
            $staff => self::STAFF,
            $operator => self::OPERATOR,
            default => null,
        };
    }

    public static function trialOnStaffHost(): bool
    {
        return self::enabled() && config('ra_portals.trial_on_staff_host') === true;
    }

    /**
     * With the portals split, /features, /pricing and /demo are not served on the staff address, so the trial
     * pages link to the static sales site instead (RA_SALES_SITE_URL, e.g. https://example.com). Null means
     * "use the app's own page", which is what happens while the split is off or no sales site is set.
     */
    public static function salesPage(string $page): ?string
    {
        $base = rtrim((string) config('ra_portals.sales_site_url'), '/');
        if (!self::enabled() || $base === '' || !preg_match('#^https://[a-z0-9.-]+$#i', $base)) return null;
        return $page === 'home' ? $base.'/' : $base.'/'.$page.'.html';
    }

    public static function trialPath(Request $request): bool
    {
        return $request->is('start-trial', 'start-trial/*', 'welcome');
    }

    public static function allowsActor(?string $portal, object $user): bool
    {
        if ($portal === null) {
            return true;
        }
        if ($user->ra_status !== 'active' || $user->trashed()) {
            return false;
        }
        return $portal === self::OPERATOR
            ? $user->ra_role === 'super_admin'
            : (bool) $user->ra_shop_id && in_array($user->ra_role, ['owner', 'manager', 'cashier', 'technician'], true);
    }

    public static function reservedForPortal(string $domain): bool
    {
        // The origin, the original Phone Fix Zone address and every registered shop-branded POS address.
        if (RaFrontendSites::reserved($domain)) {
            return true;
        }
        if (!self::enabled()) {
            return false;
        }
        foreach ([self::STAFF, self::OPERATOR] as $portal) {
            if ($domain === StorefrontTenant::normalise(self::host($portal))) {
                return true;
            }
        }
        return false;
    }
}
