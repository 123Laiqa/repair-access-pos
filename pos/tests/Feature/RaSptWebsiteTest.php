<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SPT website designs: section switches, the two-step "Use this design" request and the public settings. Synthetic data only. */
class RaSptWebsiteTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $manager; private User $otherOwner; private int $spt;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->spt = DB::table('ra_shops')->insertGetId(['name' => 'Sample SPT', 'slug' => 'sample-spt', 'contact_email' => 'spt@example.test', 'status' => 'approved'] + $now);
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Sample other', 'slug' => 'sample-other', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $user = fn ($n, $role, $shop) => User::query()->forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $user('sptowner', 'owner', $this->spt);
        $this->manager = $user('sptmanager', 'manager', $this->spt);
        $this->otherOwner = $user('otherowner', 'owner', $other);
        config(['ra_spt.enabled' => true, 'ra_spt.shop_ids' => [$this->spt], 'ra_spt.site_switch_enabled' => false, 'ra_identity.mfa_enforce' => false,
            'ra_spt.site_url' => 'https://site.example.test', 'ra_spt.site_applier_url' => 'https://apply.example.test/spt-apply.php']);
        Http::fake(['site.example.test/*' => Http::response('', 404), 'apply.example.test/*' => Http::response(['ok' => true, 'nothing' => true])]);
    }

    public function test_page_is_for_the_spt_shop_and_sections_publish_to_the_site(): void
    {
        $this->actingAs($this->otherOwner)->get(route('ra.spt.website'))->assertNotFound();
        $this->actingAs($this->manager)->get(route('ra.spt.website'))->assertOk()->assertSee('Website designs')->assertSee('Gadget Hub')->assertSee('testweb6.sptmanchester.co.uk');
        $this->getJson('/pos/spt-site/settings.json')->assertOk()->assertExactJson(['sections' => [], 'request' => null, 'shopName' => 'Sample SPT', 'logo' => null, 'priceAccess' => 'approved']);

        $this->actingAs($this->manager)->post(route('ra.spt.website.step', 'sections'), ['on' => ['parts', 'phones']])->assertRedirect(route('ra.spt.website'));
        $this->getJson('/pos/spt-site/settings.json')->assertOk()->assertExactJson(['sections' => ['parts' => true, 'accessories' => false, 'phones' => true], 'request' => null, 'shopName' => 'Sample SPT', 'logo' => null, 'priceAccess' => 'approved']);
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $this->spt, 'action' => 'spt.website-sections']);
    }

    public function test_price_access_is_set_per_shop_by_owner_or_manager_and_published_for_the_designs(): void
    {
        $this->actingAs($this->manager)->get(route('ra.price-lists.index'))->assertOk()->assertSee('Who can see trade prices on your websites')
            ->assertSee('Anyone, no sign-in needed');
        $this->actingAs($this->manager)->post(route('ra.price-lists.website-prices'), ['website_price_access' => 'everyone'])->assertSessionHasErrors('website_price_access');
        $this->actingAs($this->manager)->post(route('ra.price-lists.website-prices'), ['website_price_access' => 'signed_in'])->assertRedirect(route('ra.price-lists.index'));
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('priceAccess', 'signed_in');
        $this->actingAs($this->otherOwner)->post(route('ra.price-lists.website-prices'), ['website_price_access' => 'open'])->assertRedirect();
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('priceAccess', 'signed_in');   // the other shop's choice is its own
        $this->assertSame('open', \App\Services\RaTradeBuyers::websitePriceAccess((int) $this->otherOwner->ra_shop_id));
        $cashier = User::query()->forceCreate(['name' => 'c', 'email' => 'c@example.test', 'password' => bcrypt('x'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->spt]);
        $this->actingAs($cashier)->post(route('ra.price-lists.website-prices'), ['website_price_access' => 'open'])->assertForbidden();
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $this->spt, 'action' => 'price_list.website_price_access']);
    }

    public function test_21_dec_prices_for_everyone_set_from_console_and_switched_back_in_website_settings(): void
    {
        $this->artisan('ra:website-price-access', ['shop' => $this->spt, 'mode' => 'everyone'])->assertFailed();
        $this->artisan('ra:website-price-access', ['shop' => $this->spt, 'mode' => 'open'])
            ->expectsOutputToContain('Anyone, no sign-in needed')->assertSuccessful();
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('priceAccess', 'open');
        $this->actingAs($this->owner)->get(route('ra.spt.website'))->assertOk()->assertSee('data-spt-price-access', false)
            ->assertSee('Who can see prices on the website');
        $this->actingAs($this->owner)->post(route('ra.price-lists.website-prices'), ['website_price_access' => 'approved', 'back' => 'spt-website'])
            ->assertRedirect(route('ra.spt.website'))->assertSessionHas('spt_ok');
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('priceAccess', 'approved');
    }

    public function test_go_live_warns_that_the_website_is_live_and_only_the_owner_can_confirm(): void
    {
        foreach (array_keys(\App\Services\Spt\RaSptWebsite::DESIGNS) as $slug) $this->actingAs($this->owner)->get(route('ra.spt.website', ['use' => $slug]))->assertOk()
            ->assertSee('is a live website. The existing website there will be replaced with this one.');
        // Switching is off: the page says so and offers no button.
        $this->get(route('ra.spt.website', ['use' => 'sentrix']))->assertSee('turned off for now')->assertDontSee('Yes, replace the live website now');
        $this->actingAs($this->owner)->post(route('ra.spt.website.step', 'switch'), ['design' => 'sentrix', 'confirm' => '1'])
            ->assertSessionHas('spt_error');
        $this->assertNull(DB::table('ra_spt_website')->value('request_ticket'));

        config(['ra_spt.site_switch_enabled' => true]);
        $this->actingAs($this->manager)->get(route('ra.spt.website', ['use' => 'sentrix']))->assertDontSee('Yes, replace the live website now');
        $this->actingAs($this->owner)->get(route('ra.spt.website', ['use' => 'partscounter']))->assertSee('Yes, replace the live website now');
        $this->actingAs($this->manager)->post(route('ra.spt.website.step', 'switch'), ['design' => 'sentrix', 'confirm' => '1'])->assertForbidden();
        $this->actingAs($this->owner)->post(route('ra.spt.website.step', 'switch'), ['design' => 'sentrix'])->assertSessionHas('spt_error');
        $this->assertNull(DB::table('ra_spt_website')->value('request_ticket'));

        $this->actingAs($this->owner)->post(route('ra.spt.website.step', 'switch'), ['design' => 'sentrix', 'confirm' => '1'])
            ->assertSessionHas('spt_ok');
        $ticket = DB::table('ra_spt_website')->value('request_ticket');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $ticket);
        Http::assertSent(fn ($r) => $r->url() === 'https://apply.example.test/spt-apply.php');
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('request', ['action' => 'switch', 'design' => 'sentrix', 'ticket' => $ticket]);

        // Switching off again withdraws the waiting request from the site.
        config(['ra_spt.site_switch_enabled' => false]);
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('request', null);
        config(['ra_spt.site_switch_enabled' => true]);
        // A request the site has not picked up lapses after 30 minutes.
        $this->travel(31)->minutes();
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('request', null);
    }

    public function test_signing_in_from_a_test_website_carries_on_to_the_confirm_page(): void
    {
        $page = route('ra.spt.website', ['use' => 'promise']);
        $this->get($page)->assertRedirect(route('login'));
        $this->post(route('ra.login.submit'), ['email' => $this->owner->email, 'password' => 'x'])->assertRedirect($page);
        auth()->logout();
        // Any other page still leads home, as before.
        $this->get(route('ra.spt'))->assertRedirect(route('login'));
        $this->post(route('ra.login.submit'), ['email' => $this->owner->email, 'password' => 'x'])->assertRedirect(route('ra.home'));
    }

    public function test_the_site_confirms_the_switch_and_undo_is_offered(): void
    {
        config(['ra_spt.site_switch_enabled' => true]);
        $this->actingAs($this->owner)->post(route('ra.spt.website.step', 'switch'), ['design' => 'surgery', 'confirm' => '1']);
        $ticket = DB::table('ra_spt_website')->value('request_ticket');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['site.example.test/spt-design.json' => Http::response(['design' => 'surgery', 'ticket' => $ticket])]);
        $this->actingAs($this->owner)->get(route('ra.spt.website'))->assertOk()->assertSee('Undo the last switch');
        $row = DB::table('ra_spt_website')->first();
        $this->assertNull($row->request_ticket);
        $this->assertSame('surgery', $row->live_design);
        $this->getJson('/pos/spt-site/settings.json')->assertJsonPath('request', null);
        // Another shop's owner can't reach it; a wrong ticket on the site doesn't clear a request.
        $this->actingAs($this->otherOwner)->post(route('ra.spt.website.step', 'undo'), ['confirm' => '1'])->assertNotFound();
    }
}
