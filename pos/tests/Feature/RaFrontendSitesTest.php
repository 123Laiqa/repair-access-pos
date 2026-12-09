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
}
