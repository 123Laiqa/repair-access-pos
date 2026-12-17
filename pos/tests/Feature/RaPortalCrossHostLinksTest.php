<?php

namespace Tests\Feature;

use App\Http\Middleware\RaPortalBoundary;
use App\Support\RaPortalHosts;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * Two cross-host link defects the portal split leaves behind, each behind its own flag.
 *
 * 1. RA_VERIFIED_IMAGES_ON_PORTAL_HOSTS. /wholesale/verified-image/{id} is a staff path, but the
 *    Super Admin image-review page shows the same photos, so with the portals split a reviewer sees
 *    broken images on the only page the review is done from. On, both portals serve the path.
 *
 * 2. RA_PROVIDER_WEBHOOK_URLS_ON_SERVICE_HOST. The POS prints two webhook addresses for an operator
 *    to paste into Stripe's and Dojo's dashboards. Both are payments/* paths, served only on a
 *    service origin, but route() builds them on the portal address being read, so the provider would
 *    call an address that 404s. On, they are printed on the first configured service host.
 *
 * Both default to off, so with neither set nothing changes. No database, synthetic host names only.
 */
class RaPortalCrossHostLinksTest extends TestCase
{
    private const STAFF = 'staff.example.test';
    private const OPERATOR = 'operator.example.test';
    private const SERVICE = 'origin.example.test';
    private const UNKNOWN = 'elsewhere.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => self::STAFF,
            'ra_portals.operator_host' => self::OPERATOR,
            'ra_portals.service_hosts' => [self::SERVICE],
            'ra_portals.verified_images_on_portal_hosts' => false,
            'ra_portals.provider_webhook_urls_on_service_host' => false,
        ]);
    }

    // ---------------------------------------------------------------- verified images

    public function test_the_verified_image_is_staff_only_while_the_flag_is_off(): void
    {
        $this->assertTrue($this->served(self::STAFF, '/wholesale/verified-image/7'));
        $this->assertFalse($this->served(self::OPERATOR, '/wholesale/verified-image/7'));
        $this->assertFalse($this->served(self::SERVICE, '/wholesale/verified-image/7'));
        $this->assertFalse($this->served(self::UNKNOWN, '/wholesale/verified-image/7'));
    }

    public function test_both_portals_serve_the_verified_image_with_the_flag_on(): void
    {
        config(['ra_portals.verified_images_on_portal_hosts' => true]);

        $this->assertTrue($this->served(self::STAFF, '/wholesale/verified-image/7'));
        $this->assertTrue($this->served(self::OPERATOR, '/wholesale/verified-image/7'));
    }

    public function test_the_flag_does_not_open_the_image_to_a_host_outside_the_portals(): void
    {
        config(['ra_portals.verified_images_on_portal_hosts' => true]);

        $this->assertFalse($this->served(self::SERVICE, '/wholesale/verified-image/7'));
        $this->assertFalse($this->served(self::UNKNOWN, '/wholesale/verified-image/7'));
    }

    public function test_the_flag_only_opens_this_exact_path_shape(): void
    {
        config(['ra_portals.verified_images_on_portal_hosts' => true]);

        // Not a write, not another id shape, not a deeper path, not the bare prefix.
        $this->assertFalse($this->served(self::OPERATOR, '/wholesale/verified-image/7', 'POST'));
        $this->assertFalse($this->served(self::OPERATOR, '/wholesale/verified-image/abc'));
        $this->assertFalse($this->served(self::OPERATOR, '/wholesale/verified-image/7/raw'));
        $this->assertFalse($this->served(self::OPERATOR, '/wholesale/verified-image'));
        $this->assertFalse($this->served(self::OPERATOR, '/wholesale/other/7'));
    }

    public function test_a_single_host_install_is_unchanged(): void
    {
        config(['ra_portals.enabled' => false, 'ra_portals.verified_images_on_portal_hosts' => true]);

        $this->assertFalse(RaPortalHosts::verifiedImagesOnPortalHosts());
        $this->assertTrue($this->served(self::UNKNOWN, '/wholesale/verified-image/7'));
    }

    // ---------------------------------------------------------------- webhook addresses

    public function test_the_webhook_address_is_printed_on_the_service_host_with_the_flag_on(): void
    {
        config(['ra_portals.provider_webhook_urls_on_service_host' => true]);

        $this->assertSame(
            'https://'.self::SERVICE.'/payments/platform/stripe/webhook',
            RaPortalHosts::serviceUrl('payments/platform/stripe/webhook', 'https://'.self::OPERATOR.'/payments/platform/stripe/webhook')
        );
        // A leading slash on the path is accepted and not doubled.
        $this->assertSame(
            'https://'.self::SERVICE.'/payments/terminals/dojo/abc',
            RaPortalHosts::serviceUrl('/payments/terminals/dojo/abc', 'fallback')
        );
    }

    public function test_the_in_app_address_is_kept_while_the_flag_is_off(): void
    {
        $fallback = 'https://'.self::OPERATOR.'/payments/platform/stripe/webhook';

        $this->assertSame($fallback, RaPortalHosts::serviceUrl('payments/platform/stripe/webhook', $fallback));
    }

    public function test_the_in_app_address_is_kept_when_no_service_host_is_configured(): void
    {
        config(['ra_portals.provider_webhook_urls_on_service_host' => true, 'ra_portals.service_hosts' => []]);

        $this->assertSame('fallback', RaPortalHosts::serviceUrl('payments/platform/stripe/webhook', 'fallback'));
    }

    /** A half-written RA_SERVICE_HOSTS must not produce a plausible-looking but wrong address. */
    public function test_a_malformed_service_host_is_ignored(): void
    {
        config(['ra_portals.provider_webhook_urls_on_service_host' => true]);

        foreach ([['nodot'], [''], ['   '], ['http://origin.example.test'], ['origin.example.test/path']] as $hosts) {
            config(['ra_portals.service_hosts' => $hosts]);
            $this->assertSame('fallback', RaPortalHosts::serviceUrl('payments/x', 'fallback'), json_encode($hosts));
        }
    }

    public function test_the_first_configured_service_host_is_used(): void
    {
        config(['ra_portals.provider_webhook_urls_on_service_host' => true,
            'ra_portals.service_hosts' => ['First.Example.Test', 'second.example.test']]);

        $this->assertSame('https://first.example.test/payments/x', RaPortalHosts::serviceUrl('payments/x', 'fallback'));
    }

    public function test_a_single_host_install_keeps_its_own_webhook_address(): void
    {
        config(['ra_portals.enabled' => false, 'ra_portals.provider_webhook_urls_on_service_host' => true]);

        $this->assertSame('fallback', RaPortalHosts::serviceUrl('payments/x', 'fallback'));
    }

    /** The flag prints an address; it must not move the endpoint or open it anywhere new. */
    public function test_printing_the_address_does_not_change_which_host_serves_the_endpoint(): void
    {
        config(['ra_portals.provider_webhook_urls_on_service_host' => true]);

        $this->assertTrue($this->served(self::SERVICE, '/payments/platform/stripe/webhook', 'POST'));
        $this->assertFalse($this->served(self::OPERATOR, '/payments/platform/stripe/webhook', 'POST'));
        $this->assertFalse($this->served(self::STAFF, '/payments/platform/stripe/webhook', 'POST'));
        $this->assertFalse($this->served(self::UNKNOWN, '/payments/platform/stripe/webhook', 'POST'));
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
}
