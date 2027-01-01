<?php

namespace Tests\Feature;

use App\Http\Middleware\RaPortalBoundary;
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * Every link a page prints must point at a host that serves it.
 *
 * RaPortalRouteCoverageTest asks whether each ROUTE reaches some host. That is not the same question
 * as whether each LINK works: a route can be reachable on the operator portal while the only page
 * that links to it is served on the staff portal, so the link 404s for everyone who clicks it. That
 * is how the free-trial pages' Features, Pricing and See-a-demo links broke, and hand-reading found
 * it only after it was live.
 *
 * Blade builds nearly all of its links with route(), which resolves against the host being served.
 * This test reads every view, collects the route names it names, and asks the real middleware which
 * hosts serve each one. A link whose target no browser-facing host serves is reported; so is a view
 * that links to both a staff-only and an operator-only path, which no single host can satisfy.
 *
 * Views that correctly build an absolute cross-host address - through RaPortalHosts::salesUrl(),
 * ::serviceUrl() or ::customerLinkUrl() - pass the route name to those helpers as the fallback, so
 * the name still appears here. Each is listed below with the helper that carries it.
 *
 * No database, no live hosts, synthetic host names only.
 */
class RaPortalViewLinkCoverageTest extends TestCase
{
    private const STAFF = 'staff.example.test';
    private const OPERATOR = 'operator.example.test';
    private const SERVICE = 'origin.example.test';

    /** Values tried for a route parameter; one of them satisfies the usual `where` constraints. */
    private const PARAM_VALUES = ['1', 'abc-def', 'repair', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'];

    /**
     * Links whose target no browser-facing host serves, where the view already builds the right
     * absolute address and passes route() only as the single-host fallback. The route name is still
     * in the file, so it is named here with the helper that handles it.
     *
     * @var array<string, string>
     */
    private const HANDLED_BY_HELPER = [
        // RaPortalHosts::salesUrl() - the static sales site answers these on its own host.
        'ra.site.features' => 'salesUrl',
        'ra.site.pricing' => 'salesUrl',
        'ra.site.demo' => 'salesUrl',
        // RaPortalHosts::serviceUrl() - printed for an operator to paste into the provider's dashboard,
        // and only a service origin serves payments/*.
        'ra.store.webhook' => 'serviceUrl',
        'ra.terminals.dojo.webhook' => 'serviceUrl',
    ];

    /**
     * Views that link to both a staff-only and an operator-only path. Each needs a reason, because no
     * single host can serve both, so one of the two links 404s for whoever is reading the page.
     *
     * @var array<string, string>
     */
    private const KNOWN_CROSS_PORTAL = [
        // The shared application shell. It prints the staff navigation or the Super Admin navigation
        // according to the signed-in role, never both, so the links it emits on either host are that
        // host's own. Not a defect.
        'ra/layout.blade.php' => 'shared shell; role decides which navigation is printed',
        'ra/partials/full_nav.blade.php' => 'the shared shell navigation, moved out of the layout; role decides which half is printed',
        // These four print a genuine cross-portal link: a Super Admin page linking to a pos/ page, or a
        // staff page linking to an admin/ page. Clicking it 404s today. Which address should serve the
        // link - and whether a reader signed in to one portal should be sent to the other at all, given
        // the sessions are now separate - is a product decision for the product owner, not a code fix.
        // Reported 17 Dec 2026.
        'ra/trade/admin_jobs.blade.php' => 'Super Admin trade jobs links to pos/trade/operations-report',
        'ra/trade/ops_report.blade.php' => 'staff operations report links to admin/trade/jobs',
        'ra/trade/commission_settings.blade.php' => 'Super Admin commission settings links to pos/trade/jobs',
        'ra/wholesale/w68-admin-images.blade.php' => 'Super Admin image review links to pos-side wholesale pages',
    ];

    /** @var array<string, array{uri: string, methods: list<string>, hosts: list<string>}>|null */
    private ?array $routeHosts = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => self::STAFF,
            'ra_portals.operator_host' => self::OPERATOR,
            'ra_portals.service_hosts' => [self::SERVICE],
            // Every path-opening flag on: ask whether a link works in the intended end state.
            'ra_sales_intake.enabled' => true,
            'ra_sales_intake.host' => self::STAFF,
            'ra_portals.trial_on_staff_host' => true,
            'ra_portals.customer_links_on_staff_host' => true,
            'ra_portals.machine_endpoints_on_service_hosts' => true,
            'ra_portals.account_pages_on_portal_hosts' => true,
            'ra_portals.website_media_on_portal_hosts' => true,
            'ra_portals.theme_pages_on_portal_hosts' => true,
            'ra_portals.verified_images_on_portal_hosts' => true,
        ]);
    }

    public function test_the_sweep_reads_the_views_and_the_route_table(): void
    {
        // A sweep that silently finds nothing would pass for ever.
        $this->assertGreaterThan(300, count($this->views()), 'View sweep found almost no Blade files.');
        $this->assertGreaterThan(500, count($this->routeHosts()), 'Route sweep found almost no routes.');
        $named = array_filter($this->views(), static fn (array $names): bool => $names !== []);
        $this->assertGreaterThan(200, count($named), 'No view appears to link anywhere; the checks below would be vacuous.');
    }

    public function test_every_link_a_view_prints_points_at_a_host_that_serves_it(): void
    {
        $hosts = $this->routeHosts();
        $broken = [];
        foreach ($this->views() as $view => $names) {
            foreach ($names as $name) {
                if (!isset($hosts[$name]) || isset(self::HANDLED_BY_HELPER[$name])) {
                    continue;
                }
                if (array_intersect($hosts[$name]['hosts'], ['staff', 'operator', 'storefront']) === []) {
                    $broken[] = $view.' -> '.$name.' ('.$hosts[$name]['uri'].')';
                }
            }
        }

        sort($broken);
        $this->assertSame([], $broken, implode("\n", array_merge(
            ['These views print a link no browser-facing host serves, so it 404s when clicked:'],
            array_map(static fn (string $line): string => '  - '.$line, $broken),
            ['Build the address with RaPortalHosts::salesUrl()/::serviceUrl()/::customerLinkUrl() and list'],
            ['the route name in HANDLED_BY_HELPER, or give the path a host in RaPortalBoundary.'],
        )));
    }

    public function test_no_view_links_to_both_portals_at_once(): void
    {
        $hosts = $this->routeHosts();
        $mixed = [];
        foreach ($this->views() as $view => $names) {
            $staff = $operator = [];
            foreach ($names as $name) {
                $on = $hosts[$name]['hosts'] ?? [];
                if ($on === ['staff']) {
                    $staff[] = $name;
                } elseif ($on === ['operator']) {
                    $operator[] = $name;
                }
            }
            if ($staff !== [] && $operator !== [] && !isset(self::KNOWN_CROSS_PORTAL[$view])) {
                sort($staff);
                sort($operator);
                $mixed[] = $view.' -> staff: '.implode(', ', array_slice($staff, 0, 3))
                    .' | operator: '.implode(', ', array_slice($operator, 0, 3));
            }
        }

        sort($mixed);
        $this->assertSame([], $mixed, implode("\n", array_merge(
            ['These views link to a staff-only and an operator-only path at once, so one of the two 404s:'],
            array_map(static fn (string $line): string => '  - '.$line, $mixed),
            ['Point the cross-host link at the other portal, or, if the address is a product decision,'],
            ['add the view to KNOWN_CROSS_PORTAL with the reason.'],
        )));
    }

    public function test_every_view_printing_a_helper_handled_link_actually_calls_the_helper(): void
    {
        // HANDLED_BY_HELPER excuses a route name from the check above because the view wraps it in a
        // cross-host helper. If someone later drops the wrapper and leaves the bare route() call, the
        // name is still listed and the link silently goes back to 404ing. Check the wrapper is there.
        $missing = [];
        foreach ($this->views() as $view => $names) {
            foreach ($names as $name) {
                $helper = self::HANDLED_BY_HELPER[$name] ?? null;
                if ($helper === null) {
                    continue;
                }
                $body = (string) file_get_contents(resource_path('views').'/'.$view);
                if (!str_contains($body, $helper.'(')) {
                    $missing[] = $view.' prints '.$name.' without RaPortalHosts::'.$helper.'()';
                }
            }
        }

        sort($missing);
        $this->assertSame([], $missing, implode("\n", array_merge(
            ['These views print a link only another host serves, without building that host\'s address:'],
            array_map(static fn (string $line): string => '  - '.$line, array_unique($missing)),
        )));
    }

    public function test_the_known_lists_still_describe_real_cases(): void
    {
        // If a listed case is fixed or deleted, its entry must go too, or the list quietly rots.
        $hosts = $this->routeHosts();
        foreach (self::HANDLED_BY_HELPER as $name => $helper) {
            $this->assertArrayHasKey($name, $hosts, "HANDLED_BY_HELPER lists {$name}, which is no longer a route: remove the entry.");
            $this->assertSame(
                [],
                array_intersect($hosts[$name]['hosts'], ['staff', 'operator', 'storefront']),
                "HANDLED_BY_HELPER lists {$name}, but a browser-facing host now serves it: remove the entry."
            );
        }
        $views = $this->views();
        foreach (self::KNOWN_CROSS_PORTAL as $view => $reason) {
            $this->assertArrayHasKey($view, $views, "KNOWN_CROSS_PORTAL lists {$view}, which is no longer a view: remove the entry.");
            $this->assertNotSame('', $reason, "KNOWN_CROSS_PORTAL entry for {$view} needs a reason.");
        }
    }

    /**
     * Every Blade view, mapped to the route names it prints a link to.
     *
     * @return array<string, list<string>>
     */
    private function views(): array
    {
        static $views = null;
        if ($views !== null) {
            return $views;
        }
        $root = resource_path('views');
        $found = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $body = (string) file_get_contents($file->getPathname());
            preg_match_all("~route\(\s*'([a-zA-Z0-9_.\-]+)'~", $body, $matches);
            $found[$relative] = array_values(array_unique($matches[1]));
        }
        ksort($found);

        return $views = $found;
    }

    /**
     * Each named route, with the kinds of host the boundary serves it on.
     *
     * @return array<string, array{uri: string, methods: list<string>, hosts: list<string>}>
     */
    private function routeHosts(): array
    {
        if ($this->routeHosts !== null) {
            return $this->routeHosts;
        }
        $map = [];
        foreach (RouteFacade::getRoutes() as $route) {
            $name = $route->getName();
            $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
            if ($name === null || $name === '' || $methods === []) {
                continue;
            }
            $uri = ltrim($route->uri(), '/');
            $hosts = [];
            foreach (self::PARAM_VALUES as $value) {
                $path = $this->concretePath($uri, $value);
                // A shop-branded storefront address is the fifth kind of host; its requests are served
                // before the portal check runs, so ask the production helper rather than rebuild that.
                if (RaDedicatedStorefront::isCustomerPath(Request::create('https://shop.example.test'.$path, 'GET'))) {
                    $hosts['storefront'] = true;
                }
                foreach (['staff' => self::STAFF, 'operator' => self::OPERATOR, 'service' => self::SERVICE] as $label => $host) {
                    foreach ($methods as $method) {
                        if ($this->served($host, $path, $method)) {
                            $hosts[$label] = true;
                        }
                    }
                }
            }
            $map[$name] = ['uri' => $uri, 'methods' => $methods, 'hosts' => array_keys($hosts)];
        }

        return $this->routeHosts = $map;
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
