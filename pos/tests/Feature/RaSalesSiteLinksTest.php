<?php

namespace Tests\Feature;

use App\Support\RaPortalHosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The free-trial pages are served by the staff portal address, which returns 404 for /features,
 * /pricing and /demo: those live on the static sales site. RA_PUBLIC_SITE_HOST points the marketing
 * links on those pages at the sales site. Unset (the default) every link stays on the current host.
 */
class RaSalesSiteLinksTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF = 'https://staff.example.test';
    private const SALES = 'https://sales.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array',
            'ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test',
            'ra_portals.operator_host' => 'operator.example.test', 'ra_portals.service_hosts' => [],
            'ra_portals.trial_on_staff_host' => true, 'ra_portals.public_site_host' => '']);
    }

    public function test_trial_page_marketing_links_point_at_the_sales_site_when_one_is_configured(): void
    {
        config(['ra_portals.public_site_host' => 'sales.example.test']);

        $html = $this->get(self::STAFF.'/start-trial')->assertOk()->getContent();

        foreach (['features', 'pricing', 'demo'] as $page) {
            $this->assertStringContainsString('href="'.self::SALES.'/'.$page.'"', $html);
            $this->assertStringNotContainsString('href="'.self::STAFF.'/'.$page.'"', $html);
        }
        // The brand link leaves the staff portal too.
        $this->assertStringContainsString('href="'.self::SALES.'/"', $html);
    }

    public function test_links_stay_on_the_current_host_when_no_sales_site_is_configured(): void
    {
        $html = $this->get(self::STAFF.'/start-trial')->assertOk()->getContent();

        foreach (['features', 'pricing', 'demo'] as $page) {
            $this->assertStringContainsString('href="'.self::STAFF.'/'.$page.'"', $html);
        }
        $this->assertStringNotContainsString('sales.example.test', $html);
    }

    public function test_the_sales_host_itself_keeps_its_own_links(): void
    {
        config(['ra_portals.enabled' => false, 'ra_portals.public_site_host' => 'sales.example.test']);

        $html = $this->get(self::SALES.'/start-trial')->assertOk()->getContent();

        // Same-host links, not rewritten to an absolute cross-host URL by a different route.
        foreach (['features', 'pricing', 'demo'] as $page) {
            $this->assertStringContainsString('href="'.self::SALES.'/'.$page.'"', $html);
        }
    }

    public function test_a_malformed_or_empty_sales_host_is_ignored(): void
    {
        foreach (['', '   ', 'not-a-host', 'https://sales.example.test', 'sales .example.test'] as $value) {
            config(['ra_portals.public_site_host' => $value]);
            $this->assertNull(RaPortalHosts::salesSiteBase(), 'rejected: '.var_export($value, true));
            $this->assertSame('/local', RaPortalHosts::salesUrl('features', '/local'));
        }
    }

    public function test_a_configured_sales_host_is_used_case_insensitively(): void
    {
        config(['ra_portals.public_site_host' => 'Sales.Example.Test']);

        $this->assertSame(self::SALES, RaPortalHosts::salesSiteBase());
        $this->assertSame(self::SALES.'/pricing', RaPortalHosts::salesUrl('/pricing', '/local'));
    }
}
