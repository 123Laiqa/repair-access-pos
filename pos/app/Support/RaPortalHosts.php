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

    public static function trialPath(Request $request): bool
    {
        return $request->is('start-trial', 'start-trial/*', 'welcome');
    }

    public static function customerLinksOnStaffHost(): bool
    {
        return self::enabled() && config('ra_portals.customer_links_on_staff_host') === true;
    }

    /**
     * Public, token-gated pages reached only from a link sent to a customer or a trade shop.
     * They carry no session and belong to no portal, so the split otherwise strands them.
     */
    public static function customerLinkPath(Request $request): bool
    {
        return $request->is('newsletter/unsubscribe/*', 'trade-invite/*');
    }

    public static function accountPagesOnPortalHosts(): bool
    {
        return self::enabled() && config('ra_portals.account_pages_on_portal_hosts') === true;
    }

    /**
     * Account self-service for whoever is signed in, living at /account/* instead of under pos/ or
     * admin/: the sign-in devices and phones lists, sign out everywhere, and the "later" button on the
     * two-step prompt. They belong beside the two-step and sign-in-email pages, which both portals
     * already serve, so they are common to both portals rather than staff-only. Each keeps its own auth
     * middleware and feature gate; this only decides which host answers.
     */
    public static function accountSessionPath(Request $request): bool
    {
        if ($request->isMethod('POST')) {
            return $request->is('account/two-step/later', 'account/sign-out-everywhere')
                || preg_match('~^account/devices/[0-9]+/revoke$~D', $request->path()) === 1
                || preg_match('~^account/phones/[0-9]+/sign-out$~D', $request->path()) === 1;
        }
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        return $request->is('account/devices', 'account/phones');
    }

    /** The offline till PIN a member of staff sets for themselves: a POS concept, so the staff portal only. */
    public static function accountStaffOnlyPath(Request $request): bool
    {
        return $request->is('account/till-pin');
    }

    public static function machineEndpointsOnServiceHosts(): bool
    {
        return self::enabled() && config('ra_portals.machine_endpoints_on_service_hosts') === true;
    }

    /**
     * Machine endpoints that sit outside api/v1 and belong to no portal: the Zapier app's API and Meta's
     * WhatsApp webhook. Both are called by another system, carry no session, and keep their own feature
     * gate and token or signature check, so the only question the split raises is which host answers them.
     */
    public static function machineEndpointPath(Request $request): bool
    {
        return $request->is('api/zapier/v1/*', 'hooks/whatsapp');
    }

    /** The staff portal host, or '' when it is unset or malformed. */
    private static function validStaffHost(): string
    {
        $host = self::host(self::STAFF);

        return $host !== '' && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ? $host : '';
    }

    /**
     * An absolute link to a public customer page. Built on the staff address when the current host
     * cannot serve app routes at all - no request (scheduled mail, a console command) or a host outside
     * the portals, such as the sales site that APP_URL now points at. A request already on the staff
     * address, the origin or a shop-branded POS address keeps its own host, so branded links stay branded.
     */
    public static function customerLinkUrl(string $path, string $fallback): string
    {
        if (!self::customerLinksOnStaffHost() || ($staff = self::validStaffHost()) === '') {
            return $fallback;
        }
        $request = request();
        if ($request instanceof Request && self::reservedForPortal(StorefrontTenant::normalise($request->getHost()))) {
            return $fallback;
        }

        return 'https://'.$staff.'/'.ltrim($path, '/');
    }

    /**
     * The https base of the static sales site, when this request is not already on it.
     * Null when RA_PUBLIC_SITE_HOST is unset, malformed, or is the host being served.
     */
    public static function salesSiteBase(?Request $request = null): ?string
    {
        $host = strtolower(trim((string) config('ra_portals.public_site_host')));
        if ($host === '' || !str_contains($host, '.')
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }
        $request ??= request();
        if ($request instanceof Request && strtolower($request->getHost()) === $host) {
            return null;
        }

        return 'https://'.$host;
    }

    /**
     * A link to a sales-site page. Falls back to the given in-app URL when no separate sales
     * site is configured, so nothing changes for a single-host install.
     */
    public static function salesUrl(string $path, string $fallback): string
    {
        $base = self::salesSiteBase();

        return $base === null ? $fallback : $base.'/'.ltrim($path, '/');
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
