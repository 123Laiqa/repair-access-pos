<?php

namespace Tests\Feature;

use App\Http\Middleware\RaPortalBoundary;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * Shop images and the Theme Store's own pages under the portal split
 * (RA_PORTAL_SEPARATION + RA_WEBSITE_MEDIA_ON_PORTAL_HOSTS / RA_THEME_PAGES_ON_PORTAL_HOSTS).
 *
 * Three paths sit outside pos/ and admin/ and so match no portal's allow-list once the portals are
 * split, although the pages that link to them are portal pages:
 *
 *  - /website-media/{shop}/{file} - the logo, favicon and banner a shop uploads. The Website settings
 *    page and the Theme gallery show them, and the website API hands their URLs to a shop's own
 *    storefront, built on whichever host answered that API call.
 *  - /theme-demo/* - the public sample-data demos behind "Live demo" in the gallery and "Open demo" in
 *    the Super Admin theme catalogue.
 *  - /storefront-preview/{token}/* - a shop's private staging preview of its own storefront, linked
 *    from Website Management.
 *
 * Behind the flags: the images follow the storage/* rule (either portal, or a service origin), the
 * demos are served on both portals and on a host under a configured RA_THEME_DEMO_DOMAIN, and the
 * private preview on the staff address only.
 *
 * Most checks run the real middleware directly rather than issuing a request. These pages are public,
 * and each one answers 404 of its own accord when its feature gate is off, its token does not verify or
 * the file does not exist, so a status code cannot tell a boundary refusal from the page's own answer.
 * The question here is only which host the boundary admits a path on. One end-to-end test covers the
 * whole chain for a real uploaded image. Synthetic hosts only; no live hosts and no DNS.
 */
class RaPortalThemeAndMediaPathsTest extends TestCase
{
    private const STAFF = 'staff.example.test';
    private const OPERATOR = 'operator.example.test';
    private const SERVICE = 'origin.example.test';
    private const UNKNOWN = 'elsewhere.example.test';
    private const DEMO_DOMAIN = 'demo.example.test';
    private const DEMO_HOST = 'brightline.demo.example.test';

    private const MEDIA = '/website-media/7/logo-0123456789abcdef.png';

    private const DEMO_PATHS = [
        ['GET', '/theme-demo/brightline/1.0.0'],
        ['GET', '/theme-demo/api/shop-catalogue.php'],
        ['GET', '/theme-demo/api/retail-account.js'],
        ['GET', '/theme-demo/api/blocked'],
        ['POST', '/theme-demo/api/blocked'],
    ];

    private const PREVIEW_PATHS = [
        ['GET', '/storefront-preview/7-0123456789abcdef0123456789abcdef'],
        ['GET', '/storefront-preview/7-0123456789abcdef0123456789abcdef/assets/hero.png'],
        ['GET', '/storefront-preview/7-0123456789abcdef0123456789abcdef/retail-account.js'],
        ['GET', '/storefront-preview/7-0123456789abcdef0123456789abcdef/shop-catalogue.php'],
        ['POST', '/storefront-preview/7-0123456789abcdef0123456789abcdef/shop-request.php'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => self::STAFF,
            'ra_portals.operator_host' => self::OPERATOR,
            'ra_portals.service_hosts' => [self::SERVICE],
            'ra_portals.website_media_on_portal_hosts' => true,
            'ra_portals.theme_pages_on_portal_hosts' => true,
        ]);
    }

    /** Run the real middleware and report whether the request got past it on this host. */
    private function served(string $host, string $path, string $method = 'GET'): bool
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

    private function assertServed(string $host, string $path, string $method = 'GET'): void
    {
        $this->assertTrue($this->served($host, $path, $method), "{$method} {$path} should be served on {$host}");
    }

    private function assertRefused(string $host, string $path, string $method = 'GET'): void
    {
        $this->assertFalse($this->served($host, $path, $method), "{$method} {$path} should be refused on {$host}");
    }

    // --- the shop's public images ------------------------------------------------------------------

    public function test_shop_images_are_served_on_both_portals_and_on_a_service_origin(): void
    {
        // Both portals show them, and the website API hands their URLs out from a service origin.
        $this->assertServed(self::STAFF, self::MEDIA);
        $this->assertServed(self::OPERATOR, self::MEDIA);
        $this->assertServed(self::SERVICE, self::MEDIA);
    }

    public function test_shop_images_are_refused_on_an_unknown_host(): void
    {
        $this->assertRefused(self::UNKNOWN, self::MEDIA);
    }

    public function test_shop_images_stay_stranded_with_the_flag_off(): void
    {
        config(['ra_portals.website_media_on_portal_hosts' => false]);
        foreach ([self::STAFF, self::OPERATOR, self::SERVICE, self::UNKNOWN] as $host) {
            $this->assertRefused($host, self::MEDIA);
        }
    }

    public function test_shop_images_only_match_a_numeric_shop_and_a_plain_filename(): void
    {
        // The boundary recognises the shape of the path and leaves the strict filename check to the
        // controller; it must not become a way past the boundary for anything else under that prefix.
        $this->assertRefused(self::STAFF, '/website-media/seven/logo-0123456789abcdef.png');
        $this->assertRefused(self::STAFF, '/website-media/7/../../.env');
        $this->assertRefused(self::STAFF, '/website-media/7/sub/path/logo.png');
        $this->assertRefused(self::STAFF, '/website-media/7');
        // A write to it is not a path the gallery or the API ever needs.
        $this->assertRefused(self::STAFF, self::MEDIA, 'POST');
    }

    public function test_shop_images_are_served_end_to_end_on_the_staff_address(): void
    {
        // The whole chain for a real uploaded image: boundary, route, controller, file.
        Storage::fake('local');
        Storage::disk('local')->putFileAs('website-media/7', UploadedFile::fake()->image('logo.png'), 'logo-0123456789abcdef.png');

        $this->get('https://'.self::STAFF.self::MEDIA)->assertOk();

        config(['ra_portals.website_media_on_portal_hosts' => false]);
        $this->get('https://'.self::STAFF.self::MEDIA)->assertNotFound();
    }

    // --- the public theme demos ---------------------------------------------------------------------

    public function test_theme_demos_are_served_on_both_portals(): void
    {
        foreach (self::DEMO_PATHS as [$method, $path]) {
            $this->assertServed(self::STAFF, $path, $method);
            $this->assertServed(self::OPERATOR, $path, $method);
        }
    }

    public function test_theme_demos_are_refused_on_a_service_origin_and_an_unknown_host(): void
    {
        foreach (self::DEMO_PATHS as [$method, $path]) {
            $this->assertRefused(self::SERVICE, $path, $method);
            $this->assertRefused(self::UNKNOWN, $path, $method);
        }
    }

    public function test_theme_demos_stay_stranded_with_the_flag_off(): void
    {
        config(['ra_portals.theme_pages_on_portal_hosts' => false]);
        foreach (self::DEMO_PATHS as [$method, $path]) {
            foreach ([self::STAFF, self::OPERATOR, self::SERVICE, self::UNKNOWN] as $host) {
                $this->assertRefused($host, $path, $method);
            }
        }
    }

    public function test_a_host_under_the_configured_demo_domain_serves_the_demos(): void
    {
        // The address RaThemeShop::demoUrl() builds once RA_THEME_DEMO_DOMAIN is set. Nothing matches
        // while it is unset, which is the current state.
        $this->assertRefused(self::DEMO_HOST, '/theme-demo/brightline/1.0.0');

        config(['ra_storefront_themes.demo_domain' => self::DEMO_DOMAIN]);
        $this->assertServed(self::DEMO_HOST, '/theme-demo/brightline/1.0.0');

        // The demo domain itself is not a theme's demo host, and nothing else on that host is opened.
        $this->assertRefused(self::DEMO_DOMAIN, '/theme-demo/brightline/1.0.0');
        $this->assertRefused(self::DEMO_HOST, '/pos/dashboard');
        $this->assertRefused(self::DEMO_HOST, '/admin');
        $this->assertRefused(self::DEMO_HOST, self::MEDIA);
        // A host that merely ends with the same letters is a different domain.
        $this->assertRefused('notdemo.example.test', '/theme-demo/brightline/1.0.0');
    }

    public function test_a_malformed_demo_domain_opens_nothing(): void
    {
        foreach (['', '   ', 'not a domain', 'localhost'] as $domain) {
            config(['ra_storefront_themes.demo_domain' => $domain]);
            $this->assertRefused(self::DEMO_HOST, '/theme-demo/brightline/1.0.0');
            $this->assertRefused(self::UNKNOWN, '/theme-demo/brightline/1.0.0');
        }
    }

    // --- a shop's private storefront preview ---------------------------------------------------------

    public function test_the_private_preview_is_served_on_the_staff_address_only(): void
    {
        foreach (self::PREVIEW_PATHS as [$method, $path]) {
            $this->assertServed(self::STAFF, $path, $method);
            $this->assertRefused(self::OPERATOR, $path, $method);
            $this->assertRefused(self::SERVICE, $path, $method);
            $this->assertRefused(self::UNKNOWN, $path, $method);
        }
    }

    public function test_the_private_preview_stays_stranded_with_the_flag_off(): void
    {
        config(['ra_portals.theme_pages_on_portal_hosts' => false]);
        foreach (self::PREVIEW_PATHS as [$method, $path]) {
            foreach ([self::STAFF, self::OPERATOR, self::SERVICE, self::UNKNOWN] as $host) {
                $this->assertRefused($host, $path, $method);
            }
        }
    }

    public function test_the_flags_change_nothing_when_the_portals_are_not_split(): void
    {
        // A single-host install: the boundary passes everything through, flags or no flags.
        config(['ra_portals.enabled' => false]);
        foreach ([self::MEDIA, '/theme-demo/brightline/1.0.0', self::PREVIEW_PATHS[0][1]] as $path) {
            $this->assertServed(self::UNKNOWN, $path);
        }
    }
}
