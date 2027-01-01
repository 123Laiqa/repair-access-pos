<?php

namespace Tests\Feature;

use App\Http\Middleware\RaPortalBoundary;
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * Every registered route must be reachable on at least one kind of host when the portals are split.
 *
 * RaPortalBoundary is prepended to the global middleware stack, so it judges every request the app
 * can receive. With RA_PORTAL_SEPARATION on it serves a path only when that path matches one of its
 * allow-lists: the operator portal (admin/*), the staff portal (pos/* and the paths beside it), a
 * service origin (api/v1/*, payments/* and the named machine endpoints), or one of the narrow public
 * exceptions. A path in none of those lists reaches no host at all and 404s everywhere.
 *
 * That has already happened four times, each found by reading routes by hand: the free-trial pages,
 * two public customer links, the Zapier app API and the WhatsApp webhook. With well over a thousand
 * routes across ~150 route files, hand-reading is not a check that holds. This test asks the real
 * middleware the same question for every route at once, so the next stranded path fails the suite
 * instead of waiting to be noticed after an integration is switched on.
 *
 * It calls the middleware directly rather than issuing requests: the question is only which host the
 * boundary admits a path on, not what the controller behind it does. Every flag that opens a path is
 * ON here, so a failure means a route no host can serve even in the intended end state. No database,
 * no live hosts, synthetic host names only.
 */
class RaPortalRouteCoverageTest extends TestCase
{
    private const STAFF = 'staff.example.test';
    private const OPERATOR = 'operator.example.test';
    private const SERVICE = 'origin.example.test';
    private const UNKNOWN = 'elsewhere.example.test';

    /**
     * Paths known to reach no host, kept here on purpose so the guard stays green on what is already
     * understood and red on anything new. Each entry needs a reason and an owner for the decision.
     *
     * - s/{slug}: the customer-app short link a shop copies out of the POS to send to a customer. It
     *   is generated on the staff address and 404s there. Which address should serve it (the sales
     *   site, a shop storefront, or the staff portal behind a flag like the other customer links) is
     *   a product decision for the product owner, not a code fix. Reported 17 Dec 2026.
     */
    private const KNOWN_STRANDED = [
        's/{slug}',
        // The sales site's own pages. The static Repair Access sales site answers these on the apex;
        // this app's copies of them are deliberately not served on a portal address, which is what
        // RA_PUBLIC_SITE_HOST exists to point the marketing links at. Nothing to fix.
        'features',
        'pricing',
        'demo',
    ];

    /** Values tried for a route parameter; one of them satisfies the usual `where` constraints. */
    private const PARAM_VALUES = [
        '1',
        'abc-def',
        'repair', // the storefront journey segments are repair|buy|sell|accessories
        'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', // 48 chars, for the identity tokens
        'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', // 32 letters a-f, for the search engines' key file on a shop's website
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => self::STAFF,
            'ra_portals.operator_host' => self::OPERATOR,
            'ra_portals.service_hosts' => [self::SERVICE],
            // Every path-opening flag on: ask whether a route is reachable in the intended end state.
            'ra_sales_intake.enabled' => '1',
            'ra_sales_intake.host' => self::STAFF,
            'ra_portals.trial_on_staff_host' => true,
            'ra_portals.customer_links_on_staff_host' => true,
            'ra_portals.machine_endpoints_on_service_hosts' => true,
            'ra_portals.account_pages_on_portal_hosts' => true,
            'ra_portals.website_media_on_portal_hosts' => true,
            'ra_portals.theme_pages_on_portal_hosts' => true,
        ]);
    }

    public function test_sales_intake_only_on_explicit_central_staff_host(): void
    {
        foreach ([['/sales-enquiry', 'GET'], ['/sales-enquiry', 'POST'], ['/sales-enquiry/received', 'GET']] as [$path, $method]) {
            config(['ra_sales_intake.enabled' => true, 'ra_sales_intake.host' => self::STAFF]);
            $this->assertTrue($this->served(self::STAFF, $path, $method));
            foreach ([self::OPERATOR, self::SERVICE, self::UNKNOWN, 'shop.example.test', self::STAFF.':8443'] as $other) {
                $this->assertFalse($this->served($other, $path, $method));
                config(['ra_sales_intake.host' => $other]);
                $this->assertFalse($this->served($other, $path, $method));
                $this->assertFalse($this->served(self::STAFF, $path, $method));
                config(['ra_sales_intake.host' => self::STAFF]);
            }
            config(['ra_sales_intake.enabled' => false]);
            $this->assertFalse($this->served(self::STAFF, $path, $method));
        }
    }

    public function test_the_sweep_sees_the_whole_route_table(): void
    {
        // A guard that silently enumerates nothing would pass for ever. The app had well over a
        // thousand routes when this was written; the floor only asserts the sweep is not empty.
        $this->assertGreaterThan(500, count($this->candidateRoutes()), 'Route sweep found almost no routes; the guard below would be vacuous.');
    }

    public function test_every_route_is_reachable_on_some_host_when_the_portals_are_split(): void
    {
        $stranded = [];
        foreach ($this->candidateRoutes() as $uri => $methods) {
            if (in_array($uri, self::KNOWN_STRANDED, true)) {
                continue;
            }
            if (!$this->reachableOnSomeHost($uri, $methods)) {
                $stranded[] = $uri;
            }
        }

        sort($stranded);
        $this->assertSame([], $stranded, implode("\n", array_merge(
            ['These routes reach no host with the portals split, so they 404 everywhere:'],
            array_map(static fn (string $uri): string => '  - '.$uri, $stranded),
            ['Give each one a host in RaPortalBoundary (behind a flag, as the earlier fixes did), or,'],
            ['if the address is a product decision, add it to KNOWN_STRANDED with the reason.'],
        )));
    }

    public function test_the_known_stranded_list_still_describes_real_unreachable_routes(): void
    {
        // If one of these is fixed or deleted, the entry must go too, or the list quietly rots and
        // starts excusing a route that no longer matches what the comment says.
        $all = $this->candidateRoutes();
        foreach (self::KNOWN_STRANDED as $uri) {
            $this->assertArrayHasKey($uri, $all, "KNOWN_STRANDED lists {$uri}, which is no longer a registered route: remove the entry.");
            $this->assertFalse(
                $this->reachableOnSomeHost($uri, $all[$uri]),
                "KNOWN_STRANDED lists {$uri}, but it is now reachable: remove the entry."
            );
        }
    }

    /** @return array<string, list<string>> route URI => the HTTP methods it answers */
    private function candidateRoutes(): array
    {
        $routes = [];
        foreach (RouteFacade::getRoutes() as $route) {
            $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
            if ($methods === []) {
                continue;
            }
            $uri = ltrim($route->uri(), '/');
            $routes[$uri] = array_values(array_unique(array_merge($routes[$uri] ?? [], $methods)));
        }

        return $routes;
    }

    /**
     * True when the boundary serves this path on at least one host. Parameters are tried with each
     * candidate value, because some paths are admitted only when the parameter matches a pattern
     * (the identity tokens are 48 characters, the short link is lowercase and hyphenated).
     *
     * @param list<string> $methods
     */
    private function reachableOnSomeHost(string $uri, array $methods): bool
    {
        foreach (self::PARAM_VALUES as $value) {
            $path = $this->concretePath($uri, $value);
            // A shop-branded storefront address is the fifth kind of host. Its requests arrive through
            // the origin, which serves a storefront page before the portal check ever runs, so ask the
            // production helper rather than rebuilding that branch: if it claims the path, a shop's own
            // address serves it and the portal split does not strand it.
            if (RaDedicatedStorefront::isCustomerPath(Request::create('https://shop.example.test'.$path, 'GET'))) {
                return true;
            }
            foreach ([self::STAFF, self::OPERATOR, self::SERVICE, self::UNKNOWN] as $host) {
                foreach ($methods as $method) {
                    if ($this->served($host, $path, $method)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** Fill the route parameters in and drop the optional ones, giving a path the middleware can judge. */
    private function concretePath(string $uri, string $value): string
    {
        $uri = preg_replace('~/?\{[^}]+\?\}~', '', $uri) ?? $uri;
        $uri = preg_replace('~\{[^}]+\}~', $value, $uri) ?? $uri;

        return '/'.ltrim($uri, '/');
    }

    /** Run the real middleware and report whether the request got past it on this host. */
    private function served(string $host, string $path, string $method): bool
    {
        $request = Request::create('https://'.$host.$path, $method);
        $served = false;
        try {
            app(RaPortalBoundary::class)->handle($request, function () use (&$served) {
                $served = true;

                return response('ok');
            });
        } catch (HttpExceptionInterface) {
            return false;
        }

        return $served;
    }
}
