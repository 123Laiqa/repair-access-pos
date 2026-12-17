<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Machine endpoints under the portal split
 * (RA_PORTAL_SEPARATION + RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS).
 *
 * The Zapier app's API (api/zapier/v1/*) and Meta's WhatsApp webhook (hooks/whatsapp) are called by
 * another system, carry no session and belong to no portal. They are not under pos/ or admin/, and the
 * boundary's api/v1 rule does not match their paths, so with the portals split they reach no host at all.
 * With the flag on they follow the same rule as api/v1: a RA_SERVICE_HOSTS origin answers them and every
 * other host 404s. Each endpoint keeps its own feature gate and token or signature check either way.
 * Synthetic data and synthetic hosts only.
 */
class RaPortalServiceEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF = 'https://staff.example.test';
    private const OPERATOR = 'https://operator.example.test';
    private const SERVICE = 'https://origin.example.test';
    private const VERIFY_TOKEN = 'synthetic-verify-token-0001';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => 'staff.example.test',
            'ra_portals.operator_host' => 'operator.example.test',
            'ra_portals.service_hosts' => ['origin.example.test'],
            'ra_portals.machine_endpoints_on_service_hosts' => true,
        ]);
    }

    /** Switch the WhatsApp webhook's own gate on, so a 404 can only have come from the boundary. */
    private function enableWhatsApp(): void
    {
        config([
            'ra_customer_comms.sms_enabled' => true,
            'ra_whatsapp.enabled' => true,
            'ra_whatsapp.provider' => 'meta',
            'ra_whatsapp.meta.verify_token' => self::VERIFY_TOKEN,
        ]);
    }

    private function verifyQuery(string $token): string
    {
        return '/hooks/whatsapp?hub_mode=subscribe&hub_challenge=12345&hub_verify_token='.$token;
    }

    // --- the Zapier API -------------------------------------------------------------------------
    // The controller answers its own 404 as JSON when RA_ZAPIER is off, so a JSON body proves the
    // request got past the boundary, and a plain 404 proves it did not.

    public function test_zapier_api_reaches_the_app_on_a_service_host(): void
    {
        $this->getJson(self::SERVICE.'/api/zapier/v1/me')
            ->assertStatus(404)
            ->assertJson(['error' => 'Not found']);
    }

    public function test_zapier_api_is_refused_on_the_staff_address(): void
    {
        $this->getJson(self::STAFF.'/api/zapier/v1/me')
            ->assertStatus(404)
            ->assertJsonMissing(['error' => 'Not found']);
    }

    public function test_zapier_api_is_refused_on_the_operator_address(): void
    {
        $this->getJson(self::OPERATOR.'/api/zapier/v1/me')
            ->assertStatus(404)
            ->assertJsonMissing(['error' => 'Not found']);
    }

    public function test_zapier_api_is_refused_on_an_unknown_host(): void
    {
        $this->getJson('https://sales.example.test/api/zapier/v1/me')
            ->assertStatus(404)
            ->assertJsonMissing(['error' => 'Not found']);
    }

    public function test_zapier_api_stays_refused_on_a_service_host_with_the_flag_off(): void
    {
        config(['ra_portals.machine_endpoints_on_service_hosts' => false]);

        $this->getJson(self::SERVICE.'/api/zapier/v1/me')
            ->assertStatus(404)
            ->assertJsonMissing(['error' => 'Not found']);
    }

    public function test_zapier_api_is_unaffected_when_the_portals_are_not_split(): void
    {
        config(['ra_portals.enabled' => false, 'ra_portals.machine_endpoints_on_service_hosts' => false]);

        $this->getJson(self::SERVICE.'/api/zapier/v1/me')
            ->assertStatus(404)
            ->assertJson(['error' => 'Not found']);
    }

    // --- the WhatsApp webhook -------------------------------------------------------------------

    public function test_whatsapp_verification_succeeds_on_a_service_host(): void
    {
        $this->enableWhatsApp();

        $this->get(self::SERVICE.$this->verifyQuery(self::VERIFY_TOKEN))
            ->assertOk()
            ->assertSee('12345');
    }

    public function test_whatsapp_verification_is_refused_on_the_staff_address(): void
    {
        $this->enableWhatsApp();

        $this->get(self::STAFF.$this->verifyQuery(self::VERIFY_TOKEN))->assertNotFound();
    }

    public function test_whatsapp_verification_is_refused_on_the_operator_address(): void
    {
        $this->enableWhatsApp();

        $this->get(self::OPERATOR.$this->verifyQuery(self::VERIFY_TOKEN))->assertNotFound();
    }

    public function test_whatsapp_verification_stays_refused_on_a_service_host_with_the_flag_off(): void
    {
        $this->enableWhatsApp();
        config(['ra_portals.machine_endpoints_on_service_hosts' => false]);

        $this->get(self::SERVICE.$this->verifyQuery(self::VERIFY_TOKEN))->assertNotFound();
    }

    public function test_whatsapp_token_check_still_applies_on_a_service_host(): void
    {
        $this->enableWhatsApp();

        $this->get(self::SERVICE.$this->verifyQuery('wrong-token-wrong-token'))->assertForbidden();
    }

    public function test_whatsapp_webhook_signature_check_still_applies_on_a_service_host(): void
    {
        $this->enableWhatsApp();
        config(['ra_whatsapp.meta.app_secret' => str_repeat('s', 32)]);

        $this->postJson(self::SERVICE.'/hooks/whatsapp', ['object' => 'whatsapp_business_account'])
            ->assertForbidden();
    }

    // --- the flag opens nothing else --------------------------------------------------------------

    public function test_the_flag_does_not_open_other_paths_on_a_service_host(): void
    {
        foreach (['/admin', '/pos', '/api/zapier/v2/me', '/hooks/anything-else'] as $path) {
            $this->get(self::SERVICE.$path)->assertNotFound();
        }
    }

    public function test_the_flag_does_not_open_portal_paths_on_the_wrong_portal(): void
    {
        $this->get(self::OPERATOR.'/pos')->assertNotFound();
        $this->get(self::STAFF.'/admin')->assertNotFound();
    }

    public function test_api_v1_rule_is_unchanged(): void
    {
        $this->getJson(self::STAFF.'/api/v1/bookings/SYN-0001/status')->assertNotFound();
        $this->getJson(self::OPERATOR.'/api/v1/bookings/SYN-0001/status')->assertNotFound();
    }
}
