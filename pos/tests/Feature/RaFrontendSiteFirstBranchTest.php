<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Follow-up to the 14 Dec POS address 404 (an approved shop with an active POS address but no branch).
 * Synthetic shops only.
 */
class RaFrontendSiteFirstBranchTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    private int $shop; private int $other; private int $site; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample New Repairs', 'slug' => 'sample-new', 'contact_email' => 'n@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Sample Other Repairs', 'slug' => 'sample-other', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Other Branch', 'is_active' => 1] + $now);
        $this->site = DB::table('ra_frontend_sites')->insertGetId(['host' => 'pos.samplenew.example', 'slug' => 'pos-samplenew-example', 'ra_shop_id' => $this->shop,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => false, 'assets_version' => 1] + $now);
        $this->admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'sa@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    private function login()
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, 'pos.samplenew.example', 'GET', '/login', '203.0.113.9'), $this->secret);
        $r = $this->withHeaders(['X-RA-Site' => 'pos.samplenew.example', 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->get(self::ORIGIN.'/login');
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        return $r;
    }

    public function test_address_without_a_branch_says_not_ready_and_super_admin_adds_the_first_branch(): void
    {
        $this->login()->assertStatus(503);   // was a plain 404
        $this->actingAs($this->admin)->get('/admin/frontend-sites')->assertOk()->assertSee('Not ready: no active branch')->assertSee('Add first branch');
        $this->actingAs($this->admin)->post('/admin/frontend-sites/'.$this->site.'/first-branch', ['name' => 'Sample Main Branch', 'address' => '1 Sample Street',
            'city' => 'Sampletown', 'postcode' => 'sa1 1aa', 'phone' => '01000 000000'])->assertSessionHasNoErrors();
        $b = DB::table('ra_branches')->where('ra_shop_id', $this->shop)->sole();
        $this->assertSame(['Sample Main Branch', 'SA1 1AA', 1], [$b->name, $b->postcode, (int) $b->is_active]);
        $this->assertSame((int) $b->id, (int) DB::table('ra_frontend_sites')->where('id', $this->site)->value('default_branch_id'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'frontend_site.first_branch')->count());
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login()->assertOk()->assertSee('name="password"', false);
        $this->actingAs($this->admin)->get('/admin/frontend-sites')->assertDontSee('Not ready: no active branch');
        // Only ever the first branch, and only for that address's shop.
        $this->actingAs($this->admin)->post('/admin/frontend-sites/'.$this->site.'/first-branch', ['name' => 'Second'])->assertSessionHasErrors('name');
        $this->assertSame(1, DB::table('ra_branches')->where('ra_shop_id', $this->shop)->count());
        $this->assertSame(1, DB::table('ra_branches')->where('ra_shop_id', $this->other)->count());
    }

    public function test_only_super_admin_can_add_a_first_branch(): void
    {
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'o2@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner',
            'ra_status' => 'active', 'ra_shop_id' => $this->other]);
        $this->actingAs($owner)->post('/admin/frontend-sites/'.$this->site.'/first-branch', ['name' => 'Sneaky'])->assertForbidden();
        $this->assertSame(0, DB::table('ra_branches')->where('ra_shop_id', $this->shop)->count());
    }

    public function test_adding_an_address_for_a_shop_without_a_branch_warns(): void
    {
        $this->actingAs($this->admin)->post('/admin/frontend-sites', ['host' => 'pos2.samplenew.example', 'ra_shop_id' => $this->shop])
            ->assertSessionHas('message', fn ($m) => str_contains($m, 'Not ready yet: this shop has no active branch.'));
        $this->actingAs($this->admin)->post('/admin/frontend-sites', ['host' => 'pos.sampleother.example', 'ra_shop_id' => $this->other])
            ->assertSessionHas('message', fn ($m) => !str_contains($m, 'Not ready'));
    }

    public function test_website_domain_clash_names_the_pos_address_and_other_hosts_are_accepted(): void
    {
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'o3@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner',
            'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        // A website address registered by mistake as a POS address (switched off) is still reserved: say so.
        DB::table('ra_frontend_sites')->insert(['host' => 'testweb.samplenew.example', 'slug' => 'testweb-samplenew-example', 'ra_shop_id' => $this->shop,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'disabled', 'storefront_enabled' => false, 'assets_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->post('/pos/settings/website-domains', ['domain' => 'https://testweb.samplenew.example/'])
            ->assertSessionHasErrors(['domain' => 'This address is registered as a shop POS address (switched off). Ask Repair Access to remove it from POS addresses before using it for your website.']);
        $this->actingAs($owner)->post('/pos/settings/website-domains', ['domain' => 'pos.samplenew.example'])
            ->assertSessionHasErrors(['domain' => 'This address is registered as a shop POS address. Ask Repair Access to remove it from POS addresses before using it for your website.']);
        // A sibling host of the POS address is fine.
        $this->actingAs($owner)->post('/pos/settings/website-domains', ['domain' => 'shop.samplenew.example'])->assertSessionHasNoErrors();
        $this->assertSame((int) $this->shop, (int) DB::table('ra_storefront_domains')->where('domain', 'shop.samplenew.example')->value('ra_shop_id'));
    }
}
