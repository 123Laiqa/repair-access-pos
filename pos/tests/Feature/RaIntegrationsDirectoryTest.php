<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 18 Dec: the "All integrations" list shows each agreed integration with its real state (RA_INTEGRATIONS_DIRECTORY). */
class RaIntegrationsDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $shop = RaShop::firstOrCreate(['slug' => 'int-shop'], ['name' => 'Int Shop', 'contact_email' => 'int@example.test', 'status' => 'approved']);
        return User::create(['name' => $role, 'email' => $role.'@int.example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    public function test_off_by_default_and_owner_only(): void
    {
        $owner = $this->user('owner');
        $this->actingAs($owner)->get('/pos/integrations')->assertForbidden();
        config(['ra_platform_tools.integrations_directory' => true]);
        $this->actingAs($this->user('manager'))->get('/pos/integrations')->assertForbidden();
        $this->actingAs($owner)->get('/pos/integrations')->assertOk()->assertSee('All integrations');
    }

    public function test_states_follow_the_switches(): void
    {
        config(['ra_platform_tools.integrations_directory' => true, 'ra_stripe_terminal.enabled' => false, 'ra_xero.enabled' => true]);
        $owner = $this->user('owner');
        $groups = \App\Support\RaIntegrationsDirectory::groups((int) $owner->ra_shop_id);
        $find = fn (string $name) => collect($groups)->flatten(1)->firstWhere('name', $name);
        $this->assertSame(['soon', true], [$find('Stripe Terminal')['state'], $find('Stripe Terminal')['built']]);
        $this->assertSame('ready', $find('Xero')['state']);
        $this->assertSame('ready', $find('SumUp')['state']);
        $this->assertSame('hold', $find('eBay')['state']);
        $this->assertSame(['soon', true], [$find('Mailchimp')['state'], $find('Mailchimp')['built']]);
        $this->assertSame(['soon', true], [$find('Klaviyo')['state'], $find('Klaviyo')['built']]);
        $this->assertSame(['soon', true], [$find('Trustpilot')['state'], $find('Trustpilot')['built']]);
        $this->assertSame(['soon', false], [$find('Deputy')['state'], $find('Deputy')['built']]);
        $this->assertNull($find('Stripe Terminal')['url'], 'no set-up link while switched off');
        $this->actingAs($owner)->get('/pos/integrations')->assertOk()->assertSee('Stripe Terminal')->assertDontSee('Built, switched off')->assertSee('Coming soon')->assertSee('On hold');
    }

    public function test_shopify_is_held_until_switched_on_then_links_to_its_set_up_page(): void
    {
        config(['ra_platform_tools.integrations_directory' => true, 'ra_marketplaces.shopify.enabled' => false]);
        $shop = (int) $this->user('owner')->ra_shop_id;
        $find = fn (string $name) => collect(\App\Support\RaIntegrationsDirectory::groups($shop))->flatten(1)->firstWhere('name', $name);
        $this->assertSame(['hold', null], [$find('Shopify')['state'], $find('Shopify')['url']]);
        config(['ra_marketplaces.shopify.enabled' => true]);
        $this->assertSame('ready', $find('Shopify')['state']);
        $this->assertStringEndsWith('/pos/marketplaces/shopify', $find('Shopify')['url']);
        $this->assertSame('hold', $find('eBay')['state'], 'eBay stays on hold');
    }
}
