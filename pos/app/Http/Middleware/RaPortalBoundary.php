<?php

namespace App\Http\Middleware;

use App\Services\TradeSite\TradeSite;
use App\Support\RaPortalHosts;
use App\Support\RaStaffPortalOrigin;
use App\Support\RaDedicatedStorefront;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RaPortalBoundary
{
    public const STAFF_ORIGIN_REVISION = 1;

    public function handle(Request $request, Closure $next): Response
    {
        // The preview vhost has a single route and never enters storefront or staff routing.
        if (\App\Services\RaAppBuilder::pilot() && $request->getHost() === 'testmobileapp.'.config('ra_mobile_builder.verified_domain')) {
            abort_unless($request->is('app-preview') && $request->isSecure() && $request->getPort() === 443
                && $request->getHost() === \App\Services\RaAppBuilder::host(), 404);
            return $this->isolatedSession($request, $next, 'app_preview');
        }
        if (RaStaffPortalOrigin::matches($request)) {
            return RaStaffPortalOrigin::serve($request, function (Request $canonical) use ($next) {
                if ($file = $this->publicFile($canonical)) return $file;
                if ((RaDedicatedStorefront::published() && RaDedicatedStorefront::isCustomerPath($canonical)) || TradeSite::serves($canonical->path())) {
                    return RaDedicatedStorefront::customer($canonical, $next);
                }
                if (RaDedicatedStorefront::bound()) {
                    // A shop-branded address belongs to one shop: no new-shop sign-ups through it.
                    RaDedicatedStorefront::shopId($canonical);
                    abort_if($canonical->is('register', 'trade/workshop/apply') || RaPortalHosts::trialPath($canonical), 404);
                }
                return $this->portal($canonical, $next, RaPortalHosts::STAFF, false, true);
            });
        }
        if (!RaPortalHosts::enabled()) {
            return $next($request);
        }

        $portal = RaPortalHosts::purpose($request);
        $serviceHosts = array_map('strtolower', (array) config('ra_portals.service_hosts', []));
        $serviceOrigin = in_array(strtolower($request->getHost()), $serviceHosts, true);

        return $this->portal($request, $next, $portal, $serviceOrigin);
    }

    private function portal(Request $request, Closure $next, ?string $portal, bool $serviceOrigin, bool $viaOrigin = false): Response
    {
        // This web middleware validates a registered shop and branch on every account request.
        if ($portal === null && $request->is('storefront/account/*')) {
            return $next($request);
        }
        // api/zapier/v1/* and hooks/whatsapp are machine endpoints outside api/v1: with the portals split
        // they match no portal's paths and so reach no host. Behind the flag they follow the api/v1 rule.
        if ($request->is('api/v1/*', 'payments/*')
            || (RaPortalHosts::machineEndpointsOnServiceHosts() && RaPortalHosts::machineEndpointPath($request))) {
            abort_unless($serviceOrigin, 404);
            return $next($request);
        }
        if ($request->is('storage/*', 'up')) {
            abort_unless($portal !== null || $serviceOrigin, 404);
            return $next($request);
        }
        // The public shop images (logo, favicon, banner) belong to no portal, but both portals show them
        // and the website API hands their URLs to a shop's storefront built on the host that answered it.
        // Behind the flag they follow the storage/* rule above: either portal, or a service origin.
        if (RaPortalHosts::websiteMediaOnPortalHosts() && RaPortalHosts::websiteMediaPath($request)) {
            abort_unless($portal !== null || $serviceOrigin, 404);
            return $next($request);
        }
        // The Theme Store's public demos and a shop's private storefront preview sit outside pos/ and
        // admin/, so the split strands the pages the gallery's own links open. Behind the flag the demos
        // are served on both portals and on a host under the configured demo domain - the address
        // RaThemeShop::demoUrl() builds - and the private preview on the staff address only.
        if (RaPortalHosts::themePagesOnPortalHosts()) {
            if (RaPortalHosts::themeDemoPath($request)) {
                abort_unless($portal !== null || RaPortalHosts::themeDemoHost($request), 404);
                return $next($request);
            }
            if (RaPortalHosts::storefrontPreviewPath($request)) {
                abort_unless($portal === RaPortalHosts::STAFF, 404);
                return $next($request);
            }
        }
        if ($serviceOrigin && $portal === null && $request->is('trade/workshop/apply')) {
            return $next($request);
        }
        abort_unless($portal !== null, 404);
        // /account/* self-service (devices, phones, sign out everywhere, the two-step "later" button)
        // sits outside pos/ and admin/, so the split strands it although it belongs beside the two-step
        // pages below. Behind the flag it is common to both portals, exactly as those pages are.
        $account = RaPortalHosts::accountPagesOnPortalHosts();
        // The Terms and Privacy pages are public and linked from both portals' sign-in and sign-up pages.
        $common = $request->is('/', 'login', 'auth/login', 'logout', 'support', 'support/*', 'terms', 'privacy')
            || ($request->isMethod('GET') && $request->is('account/find-pages')) // the menu search, on both addresses
            || $this->identityPath($request)
            || ($account && RaPortalHosts::accountSessionPath($request));
        $allowed = $portal === RaPortalHosts::OPERATOR
            ? $request->is('admin', 'admin/*')
            : ($request->is('pos', 'pos/*', 'pending', 'reopen', 'close-or-reopen', 'register', 'trade/workshop/apply', 'wholesale/verified-image/*')
                || ($account && RaPortalHosts::accountStaffOnlyPath($request))
                // "Skip for now" on the authenticator setup page (RaMfaSkips), whichever way the switch above is set.
                || (config('ra_identity.mfa_skips_enabled') && $request->isMethod('POST') && $request->is('account/two-step/later'))
                || ($request->isMethod('GET') && $request->is('support-access/enter')));
        // The sales site sends sign-ups to the staff address; only that exact host, never a shop-branded one.
        $trial = $portal === RaPortalHosts::STAFF && !$viaOrigin && RaPortalHosts::trialOnStaffHost()
            && RaPortalHosts::trialPath($request) && strtolower($request->getHost()) === RaPortalHosts::host(RaPortalHosts::STAFF);
        // A public customer link (newsletter unsubscribe, trade invite) belongs to no portal: with the
        // portals split it reaches no host at all unless the staff address serves it. A shop-branded
        // address may serve its own shop's links, so this is allowed via the origin too.
        $customer = $portal === RaPortalHosts::STAFF && RaPortalHosts::customerLinksOnStaffHost()
            && RaPortalHosts::customerLinkPath($request);
        // The supplier product photo is a staff path, but the Super Admin image-review page shows the
        // same image, so the split leaves a reviewer looking at broken images. Behind the flag both
        // portals serve it; with the flag off the staff allow-list above still does, exactly as today.
        $verifiedImage = RaPortalHosts::verifiedImagesOnPortalHosts() && RaPortalHosts::verifiedImagePath($request);
        $connector = $portal === RaPortalHosts::STAFF && !$viaOrigin && RaPortalHosts::connectorPath($request);
        abort_unless($common || $allowed || $trial || $customer || $verifiedImage || $connector, 404);
        $request->attributes->set(RaPortalHosts::REQUEST_KEY, $portal);
        $request->attributes->set(RaPortalHosts::TRIAL_KEY, $trial);

        return $this->isolatedSession($request, $next, $portal);
    }

    private function isolatedSession(Request $request, Closure $next, string $portal): Response
    {
        // StartSession retains its driver in the container across requests in tests and some runtimes.
        $keys = ['session.cookie', 'session.domain', 'session.path', 'session.secure', 'session.http_only'];
        $previous = config()->getMany($keys);
        $session = app('session')->driver();
        $previousName = $session->getName();
        $cookie = '__Host-repair_access_'.$portal;
        config()->set([
            'session.cookie' => $cookie,
            'session.domain' => null,
            'session.path' => '/',
            'session.secure' => true,
            'session.http_only' => true,
        ]);
        $session->setName($cookie);
        try {
            return $next($request);
        } finally {
            $session->setName($previousName);
            config()->set($previous);
        }
    }

    /** A shop's own address has no copy of our scripts, styles and pictures, so the app hands them over itself. */
    private function publicFile(Request $request): ?Response
    {
        $types = ['js' => 'application/javascript', 'css' => 'text/css', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2', 'wasm' => 'application/wasm'];
        if (!$request->isMethodCacheable() || !preg_match('~^(?:js|css|images)/(?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)*[A-Za-z0-9_-][A-Za-z0-9._-]*\.([a-z0-9]+)$~D', $request->path(), $m) || !isset($types[$m[1]])) return null;
        $file = realpath(public_path($request->path()));
        if (!$file || !str_starts_with($file, realpath(public_path()).DIRECTORY_SEPARATOR) || !is_file($file)) return null;
        return response()->file($file, ['Content-Type' => $types[$m[1]], 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function identityPath(Request $request): bool
    {
        if ($request->isMethod('POST')) {
            return $request->is('account/two-step', 'account/two-step/setup', 'account/sign-in-emails', 'forgot-password', 'reset-password')
                || preg_match('~^(?:account/sign-in-emails/[0-9]+/remove|reset-password/[A-Za-z0-9]{48})$~D', $request->path()) === 1;
        }
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        return $request->is('account/two-step', 'account/two-step/setup', 'account/two-step/codes', 'account/sign-in-emails', 'forgot-password')
            || preg_match('~^(?:account/sign-in-emails/verify|reset-password)/[A-Za-z0-9]{48}$~D', $request->path()) === 1;
    }
}
