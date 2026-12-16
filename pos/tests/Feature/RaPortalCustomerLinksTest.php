<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Services\RaNewsletter;
use App\Services\RaTradeInvites;
use App\Support\RaPortalHosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Public customer links under the portal split (RA_PORTAL_SEPARATION + RA_CUSTOMER_LINKS_ON_STAFF_HOST).
 *
 * Newsletter unsubscribe and trade-invite pages are token-gated and carry no session, so they belong to
 * no portal. With the portals split and the flag off they reach no host at all. With it on they are
 * served on the staff address and links built outside a request point there, not at APP_URL (which on a
 * split install is the static sales site). Synthetic data only.
 */
class RaPortalCustomerLinksTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF = 'https://staff.example.test';
    private const OPERATOR = 'https://operator.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => 'staff.example.test',
            'ra_portals.operator_host' => 'operator.example.test',
            'ra_portals.service_hosts' => ['origin.example.test'],
            'ra_portals.customer_links_on_staff_host' => true,
        ]);
    }

    private function subscriber(): object
    {
        $shop = RaShop::create(['name' => 'Synthetic Phone Fix', 'slug' => 'synthetic-phone-fix',
            'contact_email' => 'shop@example.test', 'status' => 'approved']);
        $id = DB::table('ra_newsletter_subscribers')->insertGetId([
            'ra_shop_id' => (int) $shop->id, 'email' => 'customer@example.test', 'status' => 'subscribed',
            'source' => 'website_footer', 'consent_at' => now(), 'consent_text' => 'Synthetic consent record.',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('ra_newsletter_subscribers')->where('id', $id)->first();
    }

    private function unsubscribePath(object $s): string
    {
        return '/newsletter/unsubscribe/'.$s->id.'/'.RaNewsletter::token($s);
    }

    // --- the boundary ---------------------------------------------------------------------------

    public function test_unsubscribe_page_is_served_on_the_staff_address(): void
    {
        $s = $this->subscriber();
        $this->get(self::STAFF.$this->unsubscribePath($s))->assertOk();
    }

    public function test_unsubscribe_page_is_not_served_on_the_operator_address(): void
    {
        $s = $this->subscriber();
        $this->get(self::OPERATOR.$this->unsubscribePath($s))->assertNotFound();
    }

    public function test_unsubscribe_page_stays_404_on_the_staff_address_while_the_flag_is_off(): void
    {
        config(['ra_portals.customer_links_on_staff_host' => false]);
        $s = $this->subscriber();
        $this->get(self::STAFF.$this->unsubscribePath($s))->assertNotFound();
    }

    public function test_a_bad_token_is_still_rejected_on_the_staff_address(): void
    {
        $s = $this->subscriber();
        $this->get(self::STAFF.'/newsletter/unsubscribe/'.$s->id.'/'.str_repeat('a', 64))->assertNotFound();
    }

    public function test_the_flag_opens_no_other_path_on_the_staff_address(): void
    {
        $this->get(self::STAFF.'/admin')->assertNotFound();
        $this->get(self::STAFF.'/newsletter')->assertNotFound();
    }

    // --- link building --------------------------------------------------------------------------

    public function test_unsubscribe_link_built_outside_a_request_points_at_the_staff_address(): void
    {
        $s = $this->subscriber();
        $this->assertSame('https://staff.example.test'.$this->unsubscribePath($s), RaNewsletter::unsubscribeUrl($s));
    }

    public function test_trade_invite_links_point_at_the_staff_address(): void
    {
        $token = str_repeat('t', 48);
        $this->assertSame('https://staff.example.test/trade-invite/'.$token,
            RaTradeInvites::url((object) ['kind' => 'new'], $token));
        $this->assertSame('https://staff.example.test/pos/supplier-invite/'.$token,
            RaTradeInvites::url((object) ['kind' => 'existing'], $token));
    }

    public function test_links_keep_the_current_host_when_the_request_is_already_on_a_portal_host(): void
    {
        $s = $this->subscriber();
        $this->app['request']->headers->set('host', 'staff.example.test');
        $this->app['request']->server->set('HTTPS', 'on');
        $this->assertStringContainsString('staff.example.test', RaNewsletter::unsubscribeUrl($s));
    }

    public function test_links_are_unchanged_while_the_flag_is_off(): void
    {
        config(['ra_portals.customer_links_on_staff_host' => false]);
        $s = $this->subscriber();
        $this->assertSame(url($this->unsubscribePath($s)), RaNewsletter::unsubscribeUrl($s));
    }

    public function test_links_are_unchanged_when_the_portals_are_not_split(): void
    {
        config(['ra_portals.enabled' => false]);
        $s = $this->subscriber();
        $this->assertSame(url($this->unsubscribePath($s)), RaNewsletter::unsubscribeUrl($s));
        $this->assertFalse(RaPortalHosts::customerLinksOnStaffHost());
    }

    public function test_a_malformed_staff_host_is_ignored(): void
    {
        config(['ra_portals.staff_host' => 'not a host']);
        $s = $this->subscriber();
        $this->assertSame(url($this->unsubscribePath($s)), RaNewsletter::unsubscribeUrl($s));
    }
}
