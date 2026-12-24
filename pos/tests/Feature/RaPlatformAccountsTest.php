<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPlatformAccounts;
use App\Services\RaResell;
use App\Support\RaIntegrationOwners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Super Admin accounts (encrypted keys), resold services with caps, and who connects what. Synthetic data only. */
class RaPlatformAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $owner; private User $manager; private RaShop $shop;

    protected function setUp(): void
    {
        putenv('RA_PLATFORM_ACCOUNTS=true');
        putenv('RA_RESELL=true');
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->admin = User::create(['name' => 'SA', 'email' => 'sa@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->shop = RaShop::create(['name' => 'PA Shop', 'slug' => 'pa-shop', 'contact_email' => 'pa@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'PA Owner', 'email' => 'pa-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'PA Manager', 'email' => 'pa-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
    }

    protected function tearDown(): void
    {
        putenv('RA_PLATFORM_ACCOUNTS');
        putenv('RA_RESELL');
        parent::tearDown();
    }

    private function fakeSecret(): string
    {
        // Built at runtime so no realistic-looking key is committed.
        return implode('-', ['sk', 'test', str_repeat('x', 12)]);
    }

    public function test_switched_off_pages_are_hidden(): void
    {
        config(['ra_platform_accounts.enabled' => false, 'ra_platform_accounts.resell_enabled' => false]);
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/services')->assertNotFound();
    }

    public function test_only_super_admin_can_open_and_save(): void
    {
        $this->actingAs($this->owner)->get('/admin/platform-accounts')->assertForbidden();
        $this->actingAs($this->owner)->post('/admin/platform-accounts/openai', ['api_key' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertOk()
            ->assertSee('Windows code-signing certificate')->assertSee('Who connects what')->assertSee('Resell to shops');
    }

    public function test_secrets_are_encrypted_never_shown_and_blank_keeps_them(): void
    {
        $secret = $this->fakeSecret();
        $this->actingAs($this->admin)->post('/admin/platform-accounts/openai', ['organization_id' => 'org-sample', 'api_key' => $secret])->assertRedirect();
        $row = DB::table('ra_platform_accounts')->where('slot', 'openai')->first();
        $this->assertStringNotContainsString($secret, json_encode($row));
        $this->assertSame($secret, RaPlatformAccounts::get('openai', 'api_key'));
        $this->assertSame('org-sample', RaPlatformAccounts::get('openai', 'organization_id'));
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertOk()->assertDontSee($secret)->assertSee('org-sample');
        // Saving again with the secret left blank keeps it.
        $this->actingAs($this->admin)->post('/admin/platform-accounts/openai', ['organization_id' => 'org-2', 'api_key' => ''])->assertRedirect();
        $this->assertSame($secret, RaPlatformAccounts::get('openai', 'api_key'));
        $this->assertTrue(RaPlatformAccounts::overview()['openai']['configured']);
        $this->assertStringNotContainsString($secret, (string) DB::table('ra_audit_logs')->where('action', 'platform_accounts.saved')->value('details'));
        $this->actingAs($this->admin)->post('/admin/platform-accounts/openai/remove')->assertRedirect();
        $this->assertNull(RaPlatformAccounts::get('openai', 'api_key'));
        $this->actingAs($this->admin)->post('/admin/platform-accounts/nonsense', ['x' => 'y'])->assertNotFound();
    }

    public function test_24_dec_google_gemini_key_has_its_own_slot_and_is_never_shown(): void
    {
        $secret = $this->fakeSecret();
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertOk()->assertSee('Google Gemini API');
        $this->actingAs($this->owner)->post('/admin/platform-accounts/gemini', ['api_key' => $secret])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/platform-accounts/gemini', ['api_key' => $secret])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($secret, RaPlatformAccounts::get('gemini', 'api_key'));
        $this->assertStringNotContainsString($secret, json_encode(DB::table('ra_platform_accounts')->where('slot', 'gemini')->first()));
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertOk()->assertDontSee($secret);
        // The Google sign-in keys are a different slot and stay as they were.
        $this->assertNull(RaPlatformAccounts::get('google_signin', 'client_secret'));
    }

    private function offerSms(int $cap = 10): void
    {
        $this->actingAs($this->admin)->post('/admin/platform-accounts/twilio', ['account_sid' => 'AC-sample', 'from' => 'RepairShop', 'auth_token' => $this->fakeSecret()]);
        $this->actingAs($this->admin)->post('/admin/platform-accounts/services/sms', ['price' => '0.05', 'default_cap' => $cap, 'enabled' => 1])->assertRedirect();
    }

    public function test_shop_sees_only_offered_services_with_keys_and_caps_pause_use(): void
    {
        $this->actingAs($this->owner)->get('/pos/services')->assertOk()->assertSee('No services are offered yet');
        // Offered but keys missing: still hidden.
        $this->actingAs($this->admin)->post('/admin/platform-accounts/services/chatgpt', ['price' => '0.10', 'default_cap' => 5, 'enabled' => 1])->assertRedirect();
        $this->assertArrayNotHasKey('chatgpt', RaResell::forShop($this->shop->id));
        $this->offerSms(10);
        $this->actingAs($this->owner)->get('/pos/services')->assertOk()->assertSee('Text messages (SMS)')->assertSee('£0.05');
        // Off for the shop until it switches on.
        $this->assertFalse(RaResell::consume($this->shop->id, 'sms')['ok']);
        $this->actingAs($this->manager)->post('/pos/services/sms', ['enabled' => 1])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/services/sms', ['enabled' => 1, 'cap' => 50])->assertRedirect();
        $this->assertSame(10, (int) DB::table('ra_resell_shop_services')->value('cap')); // never above the Super Admin cap
        $r = RaResell::consume($this->shop->id, 'sms', 7);
        $this->assertTrue($r['ok']); $this->assertFalse($r['warn']);
        $r = RaResell::consume($this->shop->id, 'sms', 1);
        $this->assertTrue($r['ok']); $this->assertTrue($r['warn']); $this->assertTrue($r['first_warning']);
        $this->assertFalse(RaResell::consume($this->shop->id, 'sms', 1)['first_warning']);
        $r = RaResell::consume($this->shop->id, 'sms', 2);
        $this->assertFalse($r['ok']); $this->assertSame('cap', $r['reason']);
        $this->assertSame(9, (int) DB::table('ra_resell_usage')->value('units'));
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertOk()->assertSee('PA Shop');
    }

    public function test_video_needs_written_ok_before_it_can_be_offered(): void
    {
        $this->actingAs($this->admin)->post('/admin/platform-accounts/services/video', ['price' => '1.00', 'default_cap' => 5, 'enabled' => 1])
            ->assertSessionHasErrors('enabled');
        $this->assertFalse((bool) DB::table('ra_resell_services')->where('service', 'video')->value('enabled'));
        $this->actingAs($this->admin)->post('/admin/platform-accounts/services/video', ['price' => '1.00', 'default_cap' => 5, 'enabled' => 1, 'terms_confirmed' => 1])
            ->assertSessionHasNoErrors();
    }

    public function test_three_video_makers_have_their_own_key_and_price_and_the_new_ones_stay_off(): void
    {
        $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertOk()->assertSeeInOrder(['Video makers', 'Google Gemini Omni Flash (video)', 'xAI Grok (video)', 'Higgsfield (best quality video)', 'Other accounts'])->assertSee('shop screen not built yet');
        foreach (['video_google' => 'gemini_video', 'video_grok' => 'xai'] as $service => $slot) {
            $secret = 'test-secret-'.$slot;
            $this->actingAs($this->admin)->post("/admin/platform-accounts/$slot", ['api_key' => $secret])->assertSessionHasNoErrors();
            $this->assertSame($secret, RaPlatformAccounts::get($slot, 'api_key'));
            $this->assertStringNotContainsString($secret, json_encode(DB::table('ra_platform_accounts')->get()));
            $this->actingAs($this->admin)->get('/admin/platform-accounts')->assertDontSee($secret);
            $this->actingAs($this->admin)->post("/admin/platform-accounts/services/$service", ['price' => '2.50', 'default_cap' => 5])->assertSessionHasNoErrors();
            $this->actingAs($this->admin)->post("/admin/platform-accounts/services/$service", ['price' => '2.50', 'default_cap' => 5, 'enabled' => 1, 'terms_confirmed' => 1])->assertSessionHasErrors('enabled');
            $this->assertSame([250, 0], [(int) DB::table('ra_resell_services')->where('service', $service)->value('price_pence'), (int) DB::table('ra_resell_services')->where('service', $service)->value('enabled')]);
            $this->assertArrayNotHasKey($service, RaResell::forShop($this->shop->id));
        }
        $this->assertNull(RaPlatformAccounts::get('gemini', 'api_key')); // Eva's key is a different one
    }

    public function test_other_shops_usage_is_separate(): void
    {
        $this->offerSms(3);
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-pa', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $this->actingAs($this->owner)->post('/pos/services/sms', ['enabled' => 1])->assertRedirect();
        $this->assertTrue(RaResell::consume($this->shop->id, 'sms', 3)['ok']);
        $this->assertSame('off', RaResell::consume($other->id, 'sms', 1)['reason']);
        $this->assertSame(1, DB::table('ra_resell_usage')->count());
    }

    public function test_who_connects_what_defaults_and_can_be_moved(): void
    {
        $this->assertSame('shop', RaIntegrationOwners::owner('Xero'));
        $this->assertSame('platform', RaIntegrationOwners::owner('Twilio SMS'));
        $this->actingAs($this->admin)->post('/admin/platform-accounts/owners', ['name' => 'Twilio SMS', 'owner' => 'shop'])->assertRedirect();
        $this->assertSame('shop', RaIntegrationOwners::owner('Twilio SMS'));
        // Back to the default removes the override.
        $this->actingAs($this->admin)->post('/admin/platform-accounts/owners', ['name' => 'Twilio SMS', 'owner' => 'platform'])->assertRedirect();
        $this->assertSame(0, DB::table('ra_integration_owners')->count());
        $this->actingAs($this->admin)->post('/admin/platform-accounts/owners', ['name' => 'Not a thing', 'owner' => 'shop'])->assertNotFound();
        $groups = \App\Support\RaIntegrationsDirectory::groups($this->shop->id);
        $twilio = collect($groups['Messages and phone'])->firstWhere('name', 'Twilio SMS');
        $this->assertSame('platform', $twilio['owner']);
    }

    public function test_19_dec_call_find_a_page_lists_pages_that_are_not_in_the_menu(): void
    {
        // 22 Dec call: the list is fetched when the search is used, instead of sitting in every page.
        $this->actingAs($this->admin)->get(route('ra.admin.platform-accounts'))->assertOk()->assertSee('id="ra-find-page"', false)->assertSee(route('ra.find_pages'), false);
        $items = collect($this->actingAs($this->admin)->getJson(route('ra.find_pages'))->assertOk()->json('items'));
        $this->assertStringContainsString('google sign-in client id secret', $items->firstWhere('url', route('ra.admin.platform-accounts'))['words']);
        $owner = collect($this->actingAs($this->owner)->getJson(route('ra.find_pages'))->assertOk()->json('items'))->pluck('label');
        $this->assertTrue($owner->contains('Plugins') || $owner->contains('Manage features'));
        $this->assertFalse($owner->contains('Accounts and resell') || $owner->contains('Website designs (SPT)'));
    }
}
