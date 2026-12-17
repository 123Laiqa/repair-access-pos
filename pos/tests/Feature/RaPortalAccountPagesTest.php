<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Signed-in /account/* self-service under the portal split
 * (RA_PORTAL_SEPARATION + RA_ACCOUNT_PAGES_ON_PORTAL_HOSTS).
 *
 * These pages sit at /account/* rather than under pos/ or admin/: the sign-in devices list, the phones
 * list, sign out everywhere, the "later" button on the two-step prompt, and the offline till PIN. The
 * boundary admits only a fixed list of identity paths, and these were not on it, so with the portals
 * split they 404 on every host - including the staff address a signed-in member of staff is looking at
 * the links from. Behind the flag the session and two-step paths are common to both portals, beside the
 * two-step pages they belong with, and the till PIN is served on the staff address only.
 *
 * Each path keeps its own auth middleware and feature gate. An unauthenticated request that gets past
 * the boundary is redirected to sign in, so a 302 proves the boundary served it and a 404 proves it did
 * not - the two outcomes this test tells apart. Synthetic hosts only.
 */
class RaPortalAccountPagesTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF = 'https://staff.example.test';
    private const OPERATOR = 'https://operator.example.test';
    private const SERVICE = 'https://origin.example.test';
    private const UNKNOWN = 'https://elsewhere.example.test';

    /** Served on both portals: account self-service for whoever is signed in. */
    private const COMMON = [
        ['get', '/account/devices'],
        ['get', '/account/phones'],
        ['post', '/account/devices/7/revoke'],
        ['post', '/account/phones/7/sign-out'],
        ['post', '/account/sign-out-everywhere'],
        ['post', '/account/two-step/later'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => 'staff.example.test',
            'ra_portals.operator_host' => 'operator.example.test',
            'ra_portals.service_hosts' => ['origin.example.test'],
            'ra_portals.account_pages_on_portal_hosts' => true,
        ]);
    }

    /** Past the boundary: auth sends an unauthenticated caller to sign in instead of answering 404. */
    private function assertServed(string $method, string $url): void
    {
        $this->assertNotSame(404, $this->call($method, $url)->getStatusCode(), "{$url} was refused by the boundary on this host");
    }

    private function assertRefused(string $method, string $url): void
    {
        $this->{$method}($url)->assertNotFound();
    }

    // --- the session and two-step paths, common to both portals -------------------------------------

    public function test_account_self_service_is_served_on_the_staff_address(): void
    {
        foreach (self::COMMON as [$method, $path]) {
            $this->assertServed($method, self::STAFF.$path);
        }
    }

    public function test_account_self_service_is_served_on_the_operator_address(): void
    {
        // Super Admin users sign in on the operator portal and manage their own two-step and devices
        // there, exactly as they already do on /account/two-step.
        foreach (self::COMMON as [$method, $path]) {
            $this->assertServed($method, self::OPERATOR.$path);
        }
    }

    public function test_account_self_service_is_refused_on_a_service_origin_and_an_unknown_host(): void
    {
        foreach (self::COMMON as [$method, $path]) {
            $this->assertRefused($method, self::SERVICE.$path);
            $this->assertRefused($method, self::UNKNOWN.$path);
        }
    }

    public function test_account_self_service_stays_refused_with_the_flag_off(): void
    {
        config(['ra_portals.account_pages_on_portal_hosts' => false]);
        foreach (self::COMMON as [$method, $path]) {
            $this->assertRefused($method, self::STAFF.$path);
            $this->assertRefused($method, self::OPERATOR.$path);
        }
    }

    public function test_account_self_service_is_unaffected_when_the_portals_are_not_split(): void
    {
        config(['ra_portals.enabled' => false, 'ra_portals.account_pages_on_portal_hosts' => false]);
        foreach (self::COMMON as [$method, $path]) {
            $this->assertServed($method, self::STAFF.$path);
        }
    }

    // --- the till PIN, staff portal only ------------------------------------------------------------

    public function test_till_pin_is_served_on_the_staff_address(): void
    {
        $this->assertServed('get', self::STAFF.'/account/till-pin');
        $this->assertServed('post', self::STAFF.'/account/till-pin');
    }

    public function test_till_pin_is_refused_on_the_operator_address(): void
    {
        // The operator portal has no till, so the till PIN is not common to both portals.
        $this->assertRefused('get', self::OPERATOR.'/account/till-pin');
        $this->assertRefused('post', self::OPERATOR.'/account/till-pin');
    }

    public function test_till_pin_is_refused_on_a_service_origin_and_an_unknown_host(): void
    {
        $this->assertRefused('get', self::SERVICE.'/account/till-pin');
        $this->assertRefused('get', self::UNKNOWN.'/account/till-pin');
    }

    public function test_till_pin_stays_refused_with_the_flag_off(): void
    {
        config(['ra_portals.account_pages_on_portal_hosts' => false]);
        $this->assertRefused('get', self::STAFF.'/account/till-pin');
    }

    // --- scope: the flag opens these paths and nothing else -----------------------------------------

    public function test_the_flag_opens_no_other_account_path(): void
    {
        // Only the named paths. A sibling under /account/ that is not on the list stays refused, so the
        // rule cannot be read as "anything under /account/".
        $this->assertRefused('get', self::STAFF.'/account/devices/7');
        $this->assertRefused('get', self::STAFF.'/account/anything-else');
        $this->assertRefused('post', self::STAFF.'/account/devices/revoke');
    }

    public function test_the_flag_opens_no_cross_portal_path(): void
    {
        $this->assertRefused('get', self::STAFF.'/admin/shops');
        $this->assertRefused('get', self::OPERATOR.'/pos/sales');
    }

    public function test_the_flag_does_not_widen_the_revoke_paths_to_any_identifier(): void
    {
        // The revoke and sign-out paths take a numeric id, as their routes do; nothing else matches.
        $this->assertRefused('post', self::STAFF.'/account/devices/abc/revoke');
        $this->assertRefused('post', self::STAFF.'/account/phones/abc/sign-out');
    }
}
