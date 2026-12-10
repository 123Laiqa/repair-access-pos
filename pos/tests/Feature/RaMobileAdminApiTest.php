<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Super Admin mobile app pilot: read-only shop overview. Synthetic data only. */
class RaMobileAdminApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private User $admin; private RaShop $a; private RaShop $b;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_mobile_admin.enabled' => true]);
        $this->a = RaShop::create(['name' => 'Alpha Phones', 'slug' => 'alpha', 'contact_email' => 'a@example.test', 'status' => 'approved']);
        $this->b = RaShop::create(['name' => 'Bravo Fix', 'slug' => 'bravo', 'contact_email' => 'b@example.test', 'status' => 'pending']);
        RaBranch::create(['ra_shop_id' => $this->a->id, 'name' => 'High Street', 'is_active' => true]);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->a->id, 'feature' => 'retail-repairs', 'enabled' => false]);
        $this->admin = $this->user('admin@example.test', 'super_admin', null);
    }

    private function user(string $email, string $role, ?int $shop, bool $mfa = true): User
    {
        $u = User::create(['name' => strtok($email, '@'), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($mfa) $u->forceFill(['mfa_secret' => self::SECRET, 'mfa_enabled_at' => now()])->save();
        return $u;
    }

    private function code(): string
    {
        $this->travel(31)->seconds();
        $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split(self::SECRET) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), str_split($bits, 8)));
        $h = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $key, true);
        $o = ord($h[19]) & 15;
        return str_pad((string) (((ord($h[$o]) & 0x7f) << 24 | ord($h[$o + 1]) << 16 | ord($h[$o + 2]) << 8 | ord($h[$o + 3])) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function login(User $u)
    {
        return $this->postJson('/api/v1/admin-app/auth/login', ['email' => $u->email, 'password' => 'test-password-123456', 'platform' => 'android', 'device_name' => 'Test phone']);
    }

    private function signIn(User $u): string
    {
        $c = $this->login($u)->assertOk()->json('challenge_token');
        return $this->postJson('/api/v1/admin-app/auth/mfa', ['challenge_token' => $c, 'code' => $this->code()])->assertOk()->json('token');
    }

    private function api(string $token)
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withToken($token);
    }

    public function test_only_active_super_admins_with_two_step_can_sign_in(): void
    {
        $owner = $this->user('owner@example.test', 'owner', $this->a->id);
        $this->login($owner)->assertUnauthorized()->assertJsonPath('error', 'invalid_credentials');
        $this->login($this->user('cash@example.test', 'cashier', $this->a->id))->assertUnauthorized();
        $this->login($this->user('admin2@example.test', 'super_admin', null, false))->assertForbidden()->assertJsonPath('error', 'mfa_setup_required');

        // A POS staff token does not open the admin API either.
        config(['ra_mobile_staff.enabled' => true]);
        $c = $this->postJson('/api/v1/staff/auth/login', ['email' => $owner->email, 'password' => 'test-password-123456', 'platform' => 'ios', 'device_name' => 'x'])->json('challenge_token');
        $staffToken = $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $c, 'code' => $this->code()])->assertOk()->json('token');
        $this->api($staffToken)->getJson('/api/v1/admin-app/shops')->assertUnauthorized();

        $c = $this->login($this->admin)->json('challenge_token');
        $this->postJson('/api/v1/admin-app/auth/mfa', ['challenge_token' => $c, 'code' => '000000'])->assertStatus(422);
        $token = $this->signIn($this->admin);
        $this->assertSame(1, DB::table('ra_admin_mobile_tokens')->where('kind', 'session')->whereNull('revoked_at')->count());
        $this->api($token)->getJson('/api/v1/admin-app/me')->assertOk()->assertJsonPath('read_only', true)->assertJsonPath('overview.shops', 2);
        $this->api($staffToken)->getJson('/api/v1/admin-app/me')->assertUnauthorized();
    }

    public function test_shop_list_status_and_modules(): void
    {
        $token = $this->signIn($this->admin);
        $this->api($token)->getJson('/api/v1/admin-app/shops')->assertOk()->assertJsonCount(2, 'shops')->assertJsonPath('shops.0.name', 'Alpha Phones')->assertJsonPath('shops.0.branches', 1);
        $this->api($token)->getJson('/api/v1/admin-app/shops?status=pending')->assertJsonCount(1, 'shops')->assertJsonPath('shops.0.name', 'Bravo Fix');
        $this->api($token)->getJson('/api/v1/admin-app/shops?q=brav')->assertJsonCount(1, 'shops');
        $mods = collect($this->api($token)->getJson("/api/v1/admin-app/shops/{$this->a->id}")->assertOk()->assertJsonPath('shop.status', 'approved')->json('shop.modules'))->keyBy('key');
        $this->assertFalse($mods['retail-repairs']['enabled']);
        $this->api($token)->getJson('/api/v1/admin-app/shops/999999')->assertNotFound();
        $this->assertDatabaseHas('ra_audit_logs', ['action' => 'admin_mobile.shop_viewed']);
    }

    public function test_sessions_end_on_role_change_suspension_and_sign_out_and_api_is_off_by_default(): void
    {
        $token = $this->signIn($this->admin);
        $this->admin->forceFill(['ra_role' => 'owner'])->save();
        $this->api($token)->getJson('/api/v1/admin-app/me')->assertUnauthorized();
        $this->admin->forceFill(['ra_role' => 'super_admin'])->save();
        $this->api($token)->getJson('/api/v1/admin-app/me')->assertUnauthorized(); // revoked for good, sign in again

        $token = $this->signIn($this->admin);
        $this->admin->forceFill(['ra_status' => 'suspended'])->save();
        $this->api($token)->getJson('/api/v1/admin-app/shops')->assertUnauthorized();
        $this->admin->forceFill(['ra_status' => 'active'])->save();

        $token = $this->signIn($this->admin);
        $this->api($token)->postJson('/api/v1/admin-app/auth/logout')->assertOk();
        $this->api($token)->getJson('/api/v1/admin-app/me')->assertUnauthorized();

        $this->travel(13)->hours();
        config(['ra_mobile_admin.enabled' => false]);
        $this->login($this->admin)->assertNotFound();
    }

    public function test_read_only_no_write_routes_after_sign_in(): void
    {
        $routes = collect(app('router')->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/admin-app'));
        $writes = $routes->filter(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD']))->map(fn ($r) => $r->uri())->values()->all();
        $this->assertSame(['api/v1/admin-app/auth/login', 'api/v1/admin-app/auth/mfa', 'api/v1/admin-app/auth/logout'], $writes);
        $token = $this->signIn($this->admin);
        $this->api($token)->postJson("/api/v1/admin-app/shops/{$this->a->id}", ['status' => 'suspended'])->assertStatus(405);
        $this->assertSame('approved', $this->a->fresh()->status);
    }
}
