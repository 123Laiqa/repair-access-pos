<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaCrmSuperAdmin as H;
use App\Services\RaSignInMemory;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RaCrmSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $other;
    private string $secret = '1234567890abcdef1234567890abcdef1234567890abcdef1234567890abcdef';
    private string $origin = 'https://operator.example.test';
    private string $crm = 'https://crm.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::forceCreate(['name' => 'Synthetic Owner', 'email' => 'owner@example.test', 'password' => bcrypt('Synthetic-Password-Only-1'),
            'ra_role' => 'super_admin', 'ra_status' => 'active', 'mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()]);
        $this->other = User::forceCreate(['name' => 'Synthetic Other', 'email' => 'other@example.test', 'password' => bcrypt('Synthetic-Password-Only-1'),
            'ra_role' => 'super_admin', 'ra_status' => 'active', 'mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()]);
        config(['ra_crm_super_admin.enabled' => true, 'ra_crm_super_admin.operator_origin' => $this->origin,
            'ra_crm_super_admin.crm_origin' => $this->crm, 'ra_crm_super_admin.crm_owner_id' => 311,
            'ra_crm_super_admin.pos_owner_id' => $this->owner->id, 'ra_crm_super_admin.secret' => $this->secret, 'ra_crm_super_admin.pos_owner_email_sha256' => hash('sha256', $this->owner->email),
            'ra_identity.mfa_enforce' => true, 'ra_portals.enabled' => true, 'ra_portals.operator_host' => 'operator.example.test',
            'ra_portals.staff_host' => 'staff.example.test']);
    }

    private function payload(array $change = []): array
    {
        return array_replace(['purpose' => H::PURPOSE, 'issuer' => $this->crm, 'audience' => $this->origin,
            'crm_owner_id' => '311', 'pos_owner_id' => (string) $this->owner->id, 'role' => 'owner', 'tenant' => null,
            'destination' => 'dashboard', 'timestamp' => now()->timestamp, 'nonce' => bin2hex(random_bytes(32))], $change);
    }

    private function issue(array $payload, ?array $signed = null, ?string $origin = null)
    {
        $json = json_encode($payload);
        $sig = hash_hmac('sha256', H::PURPOSE."\nPOST\n".H::ISSUE_PATH."\n".hash('sha256', json_encode($signed ?? $payload)), $this->secret);
        return $this->call('POST', ($origin ?? $this->origin).H::ISSUE_PATH, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_OWNER_HANDOFF_SIGNATURE' => $sig,
        ], $json);
    }

    private function code(array $change = []): string
    {
        return $this->issue($this->payload($change))->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('code');
    }

    public function test_valid_code_redirects_only_after_native_login_and_authenticator(): void
    {
        $code = $this->code(['destination' => 'catalogue']);
        $this->assertGuest();
        $this->assertDatabaseMissing('ra_crm_super_admin_handoffs', ['token_hash' => $code]);
        $this->assertDatabaseHas('ra_crm_super_admin_handoffs', ['token_hash' => hash('sha256', $code), 'consumed_at' => null]);
        $this->get($this->origin.H::ENTER_PATH)->assertRedirect();
        $this->post($this->origin.'/login', ['email' => $this->owner->email, 'password' => 'Synthetic-Password-Only-1'])->assertRedirect();
        $this->get($this->origin.H::ENTER_PATH)->assertRedirect();
        $this->postJson($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
        $this->post($this->origin.'/account/two-step', ['code' => RaTotp::code('JBSWY3DPEHPK3PXP', intdiv(time(), 30))])->assertRedirect();
        $this->assertSame($this->owner->id, session('ra_mfa_passed'));
        $this->get($this->origin.H::ENTER_PATH)->assertOk();
        $this->post($this->origin.H::ENTER_PATH, ['code' => $code])->assertStatus(303)->assertRedirect($this->origin.'/admin/master-catalogue');
        $this->assertDatabaseHas('ra_audit_logs', ['actor_id' => $this->owner->id, 'action' => 'auth.crm_super_admin_handoff']);
        $this->post($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
    }

    public function test_wrong_signature_replay_audience_purpose_owner_tenant_role_and_arbitrary_targets_fail(): void
    {
        // Keep rate-limit small in production; reset it between each isolated negative case.
        $checks = [
            ['purpose' => 'support'], ['audience' => 'https://different.example.test'], ['issuer' => 'https://different.example.test'],
            ['crm_owner_id' => '312'], ['pos_owner_id' => (string) $this->other->id], ['role' => 'admin'], ['tenant' => 4],
            ['destination' => 'https://different.example.test'], ['destination' => '/admin'], ['timestamp' => now()->timestamp - 60],
        ];
        foreach ($checks as $change) {
            app('cache')->flush();
            $this->issue($this->payload($change))->assertForbidden();
        }
        app('cache')->flush();
        $good = $this->payload();
        $this->issue(array_replace($good, ['destination' => 'catalogue']), $good)->assertUnauthorized();
        $this->issue($good)->assertCreated();
        $this->issue($good)->assertConflict();
        $this->issue($this->payload(), null, 'https://staff.example.test')->assertNotFound();
        $this->assertDatabaseCount('ra_crm_super_admin_handoffs', 1);
    }

    public function test_disabled_or_wrong_owner_role_status_tenant_or_wrong_origin_is_rejected(): void
    {
        config(['ra_crm_super_admin.enabled' => false]);
        $this->issue($this->payload())->assertNotFound();
        config(['ra_crm_super_admin.enabled' => true, 'ra_crm_super_admin.secret' => '']);
        $this->issue($this->payload())->assertNotFound();
        config(['ra_crm_super_admin.secret' => $this->secret, 'services.crm.secret' => $this->secret]);
        $this->issue($this->payload())->assertNotFound();
        config(['services.crm.secret' => 'unrelated-synthetic-support-secret']);
        $this->owner->forceFill(['email' => 'changed@example.test'])->save();
        $this->issue($this->payload())->assertForbidden();
        $this->owner->forceFill(['email' => 'owner@example.test'])->save();
        $this->owner->forceFill(['ra_role' => 'owner'])->save();
        $this->issue($this->payload())->assertForbidden();
        $this->owner->forceFill(['ra_role' => 'super_admin', 'ra_status' => 'suspended'])->save();
        $this->issue($this->payload())->assertForbidden();
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Synthetic Shop', 'slug' => 'synthetic-shop', 'contact_email' => 'shop@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->owner->forceFill(['ra_status' => 'active', 'ra_shop_id' => $shop])->save();
        $this->issue($this->payload())->assertForbidden();
        $this->owner->forceFill(['ra_shop_id' => null, 'ra_support_grant_id' => 1234])->save();
        $this->issue($this->payload())->assertForbidden();
        $this->assertDatabaseCount('ra_crm_super_admin_handoffs', 0);
    }

    public function test_wrong_signed_in_actor_expiry_config_change_target_change_and_trusted_marker_do_not_consume(): void
    {
        $code = $this->code();
        $this->actingAs($this->other)->withSession(['ra_mfa_passed' => $this->other->id])
            ->post($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id, RaSignInMemory::SESSION_TRUSTED => $this->owner->id])
            ->postJson($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
        $this->withSession(['ra_mfa_passed' => $this->owner->id, RaSignInMemory::SESSION_TRUSTED => null]);
        config(['ra_crm_super_admin.crm_owner_id' => 312]);
        $this->post($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
        config(['ra_crm_super_admin.crm_owner_id' => 311]);
        DB::table('ra_crm_super_admin_handoffs')->update(['target_path' => '/admin/frontend-sites']);
        $this->post($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
        DB::table('ra_crm_super_admin_handoffs')->update(['target_path' => '/admin', 'expires_at' => now()->timestamp - 1]);
        $this->post($this->origin.H::ENTER_PATH, ['code' => $code])->assertForbidden();
        $this->assertDatabaseHas('ra_crm_super_admin_handoffs', ['consumed_at' => null]);
    }

    public function test_purge_removes_only_codes_expired_over_one_day(): void
    {
        $old = $this->code();
        $new = $this->code();
        DB::table('ra_crm_super_admin_handoffs')->where('token_hash', hash('sha256', $old))->update(['expires_at' => now()->timestamp - 86401]);
        $this->artisan('ra:crm-super-admin-purge')->expectsOutput('Expired handovers removed: 1')->assertSuccessful();
        $this->assertDatabaseMissing('ra_crm_super_admin_handoffs', ['token_hash' => hash('sha256', $old)]);
        $this->assertDatabaseHas('ra_crm_super_admin_handoffs', ['token_hash' => hash('sha256', $new)]);
    }

    public function test_only_machine_issue_route_excludes_csrf_and_native_mfa_is_unchanged(): void
    {
        app(\Illuminate\Contracts\Http\Kernel::class);
        $router = app('router');
        $csrf = \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class;
        $mfa = \App\Http\Middleware\RaRequireMfa::class;
        $issue = $router->gatherRouteMiddleware($router->getRoutes()->getByName('ra.crm-super-admin.issue'));
        $redemption = $router->gatherRouteMiddleware($router->getRoutes()->getByName('ra.crm-super-admin.consume'));
        $this->assertNotContains($csrf, $issue);
        $this->assertContains($csrf, $redemption);
        $this->assertContains($mfa, $redemption);
        $this->assertContains(\Illuminate\Auth\Middleware\Authenticate::class, $redemption);
    }

    public function test_all_destinations_resolve_to_exact_static_native_get_paths(): void
    {
        foreach (H::DESTINATIONS as $key => $target) $this->assertSame($target[1], H::destination($key));
        $this->assertNull(H::destination('ra.admin'));
        $this->assertNull(H::destination('https://external.example.test'));
    }

    public function test_expired_grant_after_real_native_challenge_is_not_consumed(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Mail::fake();
        $code = $this->code();
        $this->post($this->origin.'/login', ['email'=>$this->owner->email, 'password'=>'Synthetic-Password-Only-1'])->assertRedirect();
        $this->post($this->origin.'/account/two-step', ['code'=>RaTotp::code('JBSWY3DPEHPK3PXP', intdiv(time(), 30))])->assertRedirect();
        $this->assertSame($this->owner->id, session('ra_mfa_passed'));
        $expires = DB::table('ra_crm_super_admin_handoffs')->sole()->expires_at;
        $this->travelTo(now()->setTimestamp($expires));
        $this->post($this->origin.H::ENTER_PATH, ['code'=>$code])->assertForbidden();
        $this->assertDatabaseHas('ra_crm_super_admin_handoffs', ['consumed_at'=>null]);
        $this->assertDatabaseMissing('ra_audit_logs', ['action'=>'auth.crm_super_admin_handoff']);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingOutgoing();
    }
}
