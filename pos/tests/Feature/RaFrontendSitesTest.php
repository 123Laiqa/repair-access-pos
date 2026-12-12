<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaFrontendSitesTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    private int $shop;
    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Halifax Repairs', 'slug' => 'halifax-repairs', 'contact_email' => 'h@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Halifax', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_frontend_sites')->insert(['host' => 'pos.halifaxrepairs.example', 'slug' => 'pos-halifaxrepairs-example', 'ra_shop_id' => $this->shop,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => false, 'assets_version' => 3, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function signed(string $method, string $uri, array $override = []): array
    {
        $ts = (string) ($override['ts'] ?? time());
        $host = $override['host'] ?? 'pos.halifaxrepairs.example';
        $ip = $override['ip'] ?? '203.0.113.9';
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $method, $uri, $ip), $override['secret'] ?? $this->secret);
        return ['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => $ip];
    }

    public function test_signed_request_serves_the_shop_login_on_its_own_address(): void
    {
        $res = $this->withHeaders($this->signed('GET', '/login'))->get(self::ORIGIN.'/login');
        $res->assertOk();
        $res->assertHeader('X-Repair-Access-Portal', 'staff');
        $res->assertSee('https://pos.halifaxrepairs.example/login', false);
        $res->assertSee('/site-assets/custom.css?v=3', false);
        $this->assertNotNull(DB::table('ra_frontend_sites')->value('last_seen_at'));
    }

    public function test_signed_staff_hostname_serves_identity_pages_and_keeps_route_boundaries(): void
    {
        $this->withHeaders($this->signed('GET', '/forgot-password'))->get(self::ORIGIN.'/forgot-password')
            ->assertOk()->assertHeader('X-Repair-Access-Portal', 'staff');
        $this->withHeaders($this->signed('GET', '/support-access/enter'))->get(self::ORIGIN.'/support-access/enter')
            ->assertUnauthorized();

        $owner = User::forceCreate([
            'name' => 'Synthetic staff owner', 'email' => 'staff-identity@example.test',
            'password' => bcrypt('test-only-password-1'), 'ra_role' => 'owner',
            'ra_status' => 'active', 'ra_shop_id' => $this->shop,
        ]);
        $this->actingAs($owner)->withHeaders($this->signed('GET', '/account/two-step/setup'))
            ->get(self::ORIGIN.'/account/two-step/setup')->assertOk()->assertHeader('X-Repair-Access-Portal', 'staff');
        $this->withHeaders($this->signed('GET', '/admin/growth'))->get(self::ORIGIN.'/admin/growth')->assertNotFound();
        $this->withHeaders($this->signed('GET', '/account/elsewhere'))->get(self::ORIGIN.'/account/elsewhere')->assertNotFound();
    }

    public function test_signed_staff_hostname_routes_password_reset_submissions_to_validation(): void
    {
        $this->withHeaders($this->signed('POST', '/reset-password'))->post(self::ORIGIN.'/reset-password')
            ->assertSessionHasErrors(['token', 'password']);

        $this->withHeaders($this->signed('GET', '/reset-password'))->get(self::ORIGIN.'/reset-password')
            ->assertNotFound();
    }

    public function test_bad_expired_or_unknown_signatures_are_refused(): void
    {
        $this->withHeaders($this->signed('GET', '/login', ['secret' => 'wrong-secret']))->get(self::ORIGIN.'/login')->assertForbidden();
        $this->withHeaders($this->signed('GET', '/login', ['ts' => time() - 3600]))->get(self::ORIGIN.'/login')->assertForbidden();
        $this->withHeaders($this->signed('GET', '/other', []))->get(self::ORIGIN.'/login')->assertForbidden(); // signed a different path
        $this->withHeaders($this->signed('GET', '/login', ['host' => 'pos.unknown.example']))->get(self::ORIGIN.'/login')->assertNotFound();
        DB::table('ra_frontend_sites')->update(['status' => 'disabled']);
        $this->withHeaders($this->signed('GET', '/login'))->get(self::ORIGIN.'/login')->assertNotFound();
    }

    public function test_shop_address_blocks_new_shop_registration_and_storefront_when_off(): void
    {
        $this->withHeaders($this->signed('GET', '/register'))->get(self::ORIGIN.'/register')->assertNotFound();
        $res = $this->withHeaders($this->signed('GET', '/'))->get(self::ORIGIN.'/');
        $this->assertNotSame('storefront', $res->headers->get('X-Repair-Access-Portal'));
    }

    public function test_registered_address_is_reserved(): void
    {
        $this->assertTrue(RaFrontendSites::reserved('POS.HalifaxRepairs.example'));
        $this->assertTrue(RaFrontendSites::reserved('pos-origin.phonelabsburnley.co.uk'));
        $this->assertFalse(RaFrontendSites::reserved('www.somewhere-else.example'));
    }

    public function test_package_contains_forwarder_config_and_look(): void
    {
        $site = DB::table('ra_frontend_sites')->first();
        $path = RaFrontendSites::package($site);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) $names[] = $zip->getNameIndex($i);
        sort($names);
        $this->assertSame(['.htaccess', 'README.txt', 'index.php', 'ra-config.php', 'site-assets/README.txt', 'site-assets/custom.css'], $names);
        $cfg = $zip->getFromName('ra-config.php');
        $this->assertStringContainsString($this->secret, $cfg);
        $this->assertStringContainsString("'pos.halifaxrepairs.example'", $cfg);
        $this->assertStringContainsString('Require all denied', $zip->getFromName('.htaccess'));
        $zip->close();
        @unlink($path);
    }

    public function test_only_super_admin_manages_addresses(): void
    {
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'o@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'a@example.test', 'password' => bcrypt('x-long-password-2'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($owner)->get('/admin/frontend-sites')->assertForbidden();
        $this->actingAs($admin)->get('/admin/frontend-sites')->assertOk()->assertSee('pos.halifaxrepairs.example');
        $this->actingAs($admin)->post('/admin/frontend-sites', ['host' => 'https://POS.NewShop.example/', 'ra_shop_id' => $this->shop])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('ra_frontend_sites')->where('host', 'pos.newshop.example')->exists());
        $this->actingAs($admin)->post('/admin/frontend-sites', ['host' => 'pos.newshop.example', 'ra_shop_id' => $this->shop])->assertSessionHasErrors('host');
        $this->actingAs($admin)->post('/admin/frontend-sites', ['host' => 'not a host', 'ra_shop_id' => $this->shop])->assertSessionHasErrors('host');
        $id = DB::table('ra_frontend_sites')->where('host', 'pos.newshop.example')->value('id');
        $old = DB::table('ra_frontend_sites')->where('id', $id)->value('secret');
        $this->actingAs($admin)->post("/admin/frontend-sites/{$id}", ['action' => 'rotate'])->assertRedirect();
        $this->assertNotSame($old, DB::table('ra_frontend_sites')->where('id', $id)->value('secret'));
        $this->actingAs($admin)->get("/admin/frontend-sites/{$id}/package")->assertOk()->assertHeader('Content-Type', 'application/zip');
    }

    /** A shop-owned frontend address (e.g. testweb.<shop>) reaches only its own shop's published catalogue through the signed bridge. */
    public function test_split_host_storefront_reads_only_its_own_shop_and_checks_origin(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $other, 'name' => 'Other', 'is_active' => 1] + $now);
        foreach ([[$this->shop, 'Own Screen', true], [$this->shop, 'Own Hidden', false], [$other, 'Other Screen', true]] as [$s, $repair, $published]) {
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $s, 'name' => 'Phones '.$repair] + $now);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $s, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
            $dev = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $s, 'brand' => 'Sample', 'model' => 'Sample Phone', 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $s, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone', 'repair_name' => $repair,
                'model_key' => 'sample phone', 'repair_key' => strtolower($repair), 'price_pence' => 5000, 'is_active' => 1, 'publish_website' => $published, 'device_id' => $dev] + $now);
        }
        $host = 'testweb.halifaxrepairs.example';
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => 'testweb-halifaxrepairs-example', 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1] + $now);

        $res = $this->withHeaders($this->signed('GET', '/shop-catalogue.php', ['host' => $host]))->get(self::ORIGIN.'/shop-catalogue.php');
        $res->assertOk()->assertHeader('X-Repair-Access-Portal', 'storefront')->assertHeaderMissing('Access-Control-Allow-Origin');
        $body = $res->getContent();
        $this->assertSame('Halifax Repairs', $res->json('shop.name'));
        $this->assertSame($this->branch, (int) $res->json('shop.mainBranchId'));
        $this->assertStringContainsString('Own Screen', $body);
        $this->assertStringNotContainsString('Own Hidden', $body);
        $this->assertStringNotContainsString('Other Screen', $body);
        $this->assertDoesNotMatchRegularExpression('/cost_pence|supplier/i', $body);

        // Unsigned or wrongly signed calls to the origin never reach the storefront.
        $this->withHeaders($this->signed('GET', '/shop-catalogue.php', ['host' => $host, 'secret' => 'wrong']))->get(self::ORIGIN.'/shop-catalogue.php')->assertForbidden();
        // Requests are same-origin only: a call carrying another Origin is refused before anything is saved.
        $this->json('POST', self::ORIGIN.'/shop-request.php', [], $this->signed('POST', '/shop-request.php', ['host' => $host]) + ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->json('POST', self::ORIGIN.'/shop-request.php', [], $this->signed('POST', '/shop-request.php', ['host' => $host]) + ['Origin' => 'https://'.$host])->assertStatus(422);
        // A forged signature is refused even with the right Origin, so the CSRF exemption below never stands alone.
        $this->json('POST', self::ORIGIN.'/shop-request.php', [], $this->signed('POST', '/shop-request.php', ['host' => $host, 'secret' => 'wrong']) + ['Origin' => 'https://'.$host])->assertForbidden();
        // CSRF is lifted for the guest request route only; signed-in account writes keep it.
        $excluded = fn (string $uri, string $method) => app('router')->getRoutes()->match(\Illuminate\Http\Request::create($uri, $method))->excludedMiddleware();
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $excluded('/shop-request.php', 'POST'));
        foreach (app('router')->getRoutes() as $route) {
            if (in_array('POST', $route->methods(), true) && str_starts_with($route->uri(), 'storefront/account')) {
                $this->assertNotContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $route->excludedMiddleware(), $route->uri());
            }
        }
        // Retail account routes also need the address in the shop's Website Domains (POS > Website Domains).
        $this->withHeaders($this->signed('GET', '/storefront/account/session', ['host' => $host]))->get(self::ORIGIN.'/storefront/account/session')->assertNotFound();
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop, 'domain' => $host, 'default_branch_id' => $this->branch, 'display_name' => 'Halifax Repairs'] + $now);
        $this->withHeaders($this->signed('GET', '/storefront/account/session', ['host' => $host]))->get(self::ORIGIN.'/storefront/account/session')->assertOk()->assertJsonStructure(['csrf', 'signed_in']);
    }
}
