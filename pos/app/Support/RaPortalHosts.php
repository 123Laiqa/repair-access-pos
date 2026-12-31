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
        return $request->is('newsletter/unsubscribe/*', 'trade-invite/*', 'giveaway/*', 'marketing/stop/*');
    }

    /**
     * Where an assistant (Claude, ChatGPT) learns how to sign in, gets its keys and calls its tools. The staff address only, never a
     * shop-branded one: there is one connector address, and who signs in says which shop it is. The controller answers 404 until a shop is named.
     */
    public static function connectorPath(Request $request): bool
    {
        return $request->is('mcp', 'mcp/register', 'mcp/token', 'mcp/revoke', '.well-known/oauth-protected-resource', '.well-known/oauth-protected-resource/mcp', '.well-known/oauth-authorization-server');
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

    public static function websiteMediaOnPortalHosts(): bool
    {
        return self::enabled() && config('ra_portals.website_media_on_portal_hosts') === true;
    }

    /**
     * The public shop images: the logo, favicon and banner a shop uploads in Website Management, served
     * from /website-media/{shop}/{file}. No session, no portal of their own, but both portals display
     * them and the website API hands their URLs to a shop's storefront, so with the portals split every
     * one of those images 404s. The controller keeps the strict filename and existence checks; the
     * boundary only needs to recognise the shape of the path.
     */
    public static function websiteMediaPath(Request $request): bool
    {
        return in_array($request->method(), ['GET', 'HEAD'], true)
            && preg_match('~^website-media/[0-9]+/[A-Za-z0-9._-]{1,64}$~D', $request->path()) === 1;
    }

    public static function themePagesOnPortalHosts(): bool
    {
        return self::enabled() && config('ra_portals.theme_pages_on_portal_hosts') === true;
    }

    /**
     * The public Theme Store demos, sample data only: "Live demo" in the shop gallery and "Open demo"
     * in the Super Admin theme catalogue both open them, so both portals serve them.
     */
    public static function themeDemoPath(Request $request): bool
    {
        return $request->is('theme-demo/*');
    }

    /**
     * A shop's own private storefront preview, linked from Website Management in the POS: a staff-side
     * page, so the staff address only. The route constrains the token and the controller checks its
     * signature, so the boundary names the prefix and leaves the secret to them.
     */
    public static function storefrontPreviewPath(Request $request): bool
    {
        return in_array($request->method(), ['GET', 'HEAD', 'POST'], true) && $request->is('storefront-preview/*');
    }

    /**
     * True when this host is "<something>.<RA_THEME_DEMO_DOMAIN>", the per-theme demo address that
     * RaThemeShop::demoUrl() builds when that domain is configured. Nothing matches while it is unset,
     * which is the current state: the wildcard DNS and HTTPS for it is still hosting work.
     */
    public static function themeDemoHost(Request $request): bool
    {
        $domain = strtolower(trim((string) config('ra_storefront_themes.demo_domain'), " \t\n\r\0\x0B."));
        if ($domain === '' || !str_contains($domain, '.')
            || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return false;
        }
        $host = strtolower($request->getHost());

        return $host !== $domain && str_ends_with($host, '.'.$domain);
    }

    public static function verifiedImagesOnPortalHosts(): bool
    {
        return self::enabled() && config('ra_portals.verified_images_on_portal_hosts') === true;
    }

    /**
     * The authenticated supplier product photo at /wholesale/verified-image/{id}. It is reached from a
     * staff page and from the Super Admin image-review page, so with the portals split the reviewer's
     * own page shows broken images. Behind the flag both portals serve it. The controller keeps its
     * role check and its strict storage-name check; the boundary only recognises the shape of the path.
     */
    public static function verifiedImagePath(Request $request): bool
    {
        return in_array($request->method(), ['GET', 'HEAD'], true)
            && preg_match('~^wholesale/verified-image/[0-9]+$~D', $request->path()) === 1;
    }

    public static function providerWebhookUrlsOnServiceHost(): bool
    {
        return self::enabled() && config('ra_portals.provider_webhook_urls_on_service_host') === true;
    }

    /** The first configured service origin, or '' when none is set or the first one is malformed. */
    private static function validServiceHost(): string
    {
        $hosts = (array) config('ra_portals.service_hosts', []);
        $host = strtolower(trim((string) ($hosts[0] ?? '')));

        return $host !== '' && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ? $host : '';
    }

    /**
     * An address for a path that only a service origin serves, for printing on a portal page so an
     * operator can paste it into a provider's dashboard. Falls back to the given in-app URL when the
     * portals are not split or no service host is configured, so a single-host install is unchanged.
     */
    public static function serviceUrl(string $path, string $fallback): string
    {
        if (!self::providerWebhookUrlsOnServiceHost() || ($host = self::validServiceHost()) === '') {
            return $fallback;
        }

        return 'https://'.$host.'/'.ltrim($path, '/');
    }

    public static function machineEndpointsOnServiceHosts(): bool
    {
        return self::enabled() && config('ra_portals.machine_endpoints_on_service_hosts') === true;
    }

    /**
     * Machine endpoints that sit outside api/v1 and belong to no portal: the Zapier app's API and Meta's
     * WhatsApp webhook, and the live chat AI worker. All are called by another system, carry no session, and keep their own feature
     * gate and token or signature check, so the only question the split raises is which host answers them.
     */
    public static function machineEndpointPath(Request $request): bool
    {
        return $request->is('api/zapier/v1/*', 'hooks/whatsapp', 'api/live-chat/ai/*');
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
     * Null when neither RA_PUBLIC_SITE_HOST nor the Super Admin sales website address is set, when it is
     * malformed, or when it is the host being served.
     */
    public static function salesSiteBase(?Request $request = null): ?string
    {
        $host = strtolower(trim((string) config('ra_portals.public_site_host')));
        if ($host === '') {
            // Super Admin → Company & legal details → Sales website address, so the sign-up pages' links
            // can be fixed without a server setting. The environment value still wins when it is set.
            $host = \App\Services\RaCompanyDetails::salesSiteHost();
        }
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
