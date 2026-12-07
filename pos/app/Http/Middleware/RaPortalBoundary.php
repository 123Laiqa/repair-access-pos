<?php

namespace App\Http\Middleware;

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
        if (RaStaffPortalOrigin::matches($request)) {
            return RaStaffPortalOrigin::serve($request, function (Request $canonical) use ($next) {
                if (RaDedicatedStorefront::published() && RaDedicatedStorefront::isCustomerPath($canonical)) {
                    return RaDedicatedStorefront::customer($canonical, $next);
                }
                if (RaDedicatedStorefront::bound()) {
                    // A shop-branded address belongs to one shop: no new-shop sign-ups through it.
                    RaDedicatedStorefront::shopId($canonical);
                    abort_if($canonical->is('register', 'trade/workshop/apply'), 404);
                }
                return $this->portal($canonical, $next, RaPortalHosts::STAFF, false);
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

    private function portal(Request $request, Closure $next, ?string $portal, bool $serviceOrigin): Response
    {
        // This web middleware validates a registered shop and branch on every account request.
        if ($portal === null && $request->is('storefront/account/*')) {
            return $next($request);
        }
        if ($request->is('api/v1/*', 'payments/*')) {
            abort_unless($serviceOrigin, 404);
            return $next($request);
        }
        if ($request->is('storage/*', 'up')) {
            abort_unless($portal !== null || $serviceOrigin, 404);
            return $next($request);
        }
        if ($serviceOrigin && $portal === null && $request->is('trade/workshop/apply')) {
            return $next($request);
        }
        abort_unless($portal !== null, 404);
        $common = $request->is('/', 'login', 'auth/login', 'logout', 'support', 'support/*');
        $allowed = $portal === RaPortalHosts::OPERATOR
            ? $request->is('admin', 'admin/*')
            : $request->is('pos', 'pos/*', 'pending', 'register', 'trade/workshop/apply', 'wholesale/verified-image/*');
        abort_unless($common || $allowed, 404);
        $request->attributes->set(RaPortalHosts::REQUEST_KEY, $portal);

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
}
