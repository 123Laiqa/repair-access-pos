<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaSignInMemory;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 0815: "Keep me signed in", trusted devices, sign out everywhere and the staging-only test exemption. Synthetic data only. */
class RaSignInMemoryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $ownerB; private User $admin; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => true, 'ra_identity.remember_enabled' => true, 'ra_identity.mfa_trust_enabled' => true]);
        $this->travelTo('2027-03-01 09:00:00');
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $a = $shop('a'); $b = $shop('b');
        foreach ([$a, $b] as $s) DB::table('ra_branches')->insert(['ra_shop_id' => $s, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role).' '.$e, 'email' => "$e@example.test", 'password' => bcrypt('Correct-horse-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s,
            'mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()->subDays(3), 'created_at' => now()->subDays(30)]);
        $this->owner = $mk($a, 'owner', 'owner-a');
        $this->ownerB = $mk($b, 'owner', 'owner-b');
        $this->admin = $mk(null, 'super_admin', 'sa');
        $this->cashier = $mk($a, 'cashier', 'cashier-a');
    }

    private function code(User $u, int $offset = 0): string
    {
        return RaTotp::code((string) $u->fresh()->mfa_secret, intdiv(now()->getTimestamp(), 30) + $offset);
    }

    /** Simulates closing the browser: the server session and in-memory login are gone, only cookies remain. */
    private function restartBrowser(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->app['cookie']->flushQueuedCookies();
    }

    private function signIn(User $u, bool $remember = false)
    {
        return $this->post('/login', ['email' => $u->email, 'password' => 'Correct-horse-1'] + ($remember ? ['remember' => '1'] : []));
    }

    private function trustCookie(User $u): string
    {
        $this->travel(31)->seconds(); // each authenticator code works once
        $this->signIn($u)->assertRedirect();
        $res = $this->post(route('ra.mfa.verify'), ['code' => $this->code($u), 'trust_device' => '1']);
        $res->assertRedirect()->assertSessionHasNoErrors();
        $c = $res->getCookie(RaSignInMemory::COOKIE);
        $this->assertNotNull($c, 'trusted-device cookie set');
        $this->assertTrue($c->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $c->getSameSite()));
        $this->assertLessThanOrEqual(now()->addDays(30)->getTimestamp() + 5, $c->getExpiresTime());
        return $c->getValue();
    }

    public function test_flags_off_by_default_change_nothing(): void
    {
        config(['ra_identity.remember_enabled' => false, 'ra_identity.mfa_trust_enabled' => false]);
        $this->get('/login')->assertOk()->assertDontSee('Keep me signed in');
        $res = $this->signIn($this->owner, true);
        $this->assertNull($res->getCookie(Auth::guard()->getRecallerName()));
        $this->get(route('ra.mfa.challenge'))->assertOk()->assertDontSee('Trust this device');
        $v = $this->post(route('ra.mfa.verify'), ['code' => $this->code($this->owner), 'trust_device' => '1']);
        $this->assertNull($v->getCookie(RaSignInMemory::COOKIE));
        $this->assertSame(0, DB::table('ra_mfa_trusted_devices')->count());
        $this->assertNull(config('ra_identity.staging_mfa_exempt_until'));
    }

    public function test_keep_me_signed_in_is_bounded_and_still_asks_for_the_code(): void
    {
        $this->get('/login')->assertOk()->assertSee('Keep me signed in for 30 days')->assertSee('autocomplete="current-password"', false)->assertSee('autocomplete="username"', false);
        $res = $this->signIn($this->owner, true);
        $c = $res->getCookie(Auth::guard()->getRecallerName());
        $this->assertNotNull($c);
        $this->assertLessThanOrEqual(now()->addDays(30)->getTimestamp() + 5, $c->getExpiresTime());
        $this->assertGreaterThan(now()->addDays(29)->getTimestamp(), $c->getExpiresTime());
        $recaller = $c->getValue();

        $this->restartBrowser();
        // Signed in from the cookie, but MFA is still asked (no trusted device).
        $this->withCookie(Auth::guard()->getRecallerName(), $recaller)->get(route('ra.account.emails'))->assertRedirect(route('ra.mfa.challenge'));
        $this->assertAuthenticatedAs($this->owner);

        // Signing out ends the cookie.
        $this->post(route('ra.logout'))->assertRedirect();
        $this->restartBrowser();
        $this->withCookie(Auth::guard()->getRecallerName(), $recaller)->get(route('ra.account.emails'))->assertRedirectContains('login');
        $this->assertGuest();
    }

    public function test_remember_cookie_never_revives_a_disabled_account(): void
    {
        $recaller = $this->signIn($this->owner, true)->getCookie(Auth::guard()->getRecallerName())->getValue();
        $this->restartBrowser();
        $this->owner->forceFill(['ra_status' => 'disabled'])->save();
        $this->withCookie(Auth::guard()->getRecallerName(), $recaller)->get(route('ra.account.emails'))->assertRedirectContains('login');
        $this->assertGuest();
    }

    public function test_trusted_device_skips_the_code_but_sensitive_actions_need_a_fresh_one(): void
    {
        $this->get('/login'); // page renders before sign-in
        $cookie = $this->trustCookie($this->owner);
        $this->assertSame(1, DB::table('ra_mfa_trusted_devices')->where('user_id', $this->owner->id)->count());
        $this->assertDatabaseHas('ra_audit_logs', ['actor_id' => $this->owner->id, 'action' => 'auth.mfa_device_trusted']);
        $row = DB::table('ra_mfa_trusted_devices')->first();
        $this->assertStringNotContainsString($row->token_hash, $cookie); // only the hash is stored
        $this->assertSame(hash('sha256', explode('|', $cookie)[1]), $row->token_hash);

        $this->withCookie(RaSignInMemory::COOKIE, $cookie)->post(route('ra.logout'));
        $this->assertNotNull(DB::table('ra_mfa_trusted_devices')->value('revoked_at'));
        $this->restartBrowser();
        $this->withCookie(RaSignInMemory::COOKIE, $cookie);
        $this->signIn($this->owner)->assertRedirect();
        // Signing out revoked this device: the code is asked again.
        $this->get(route('ra.account.emails'))->assertRedirect(route('ra.mfa.challenge'));

        // Trust again, then sign in in a new browser session without signing out.
        $this->restartBrowser();
        $cookie = $this->trustCookie($this->owner);
        $this->restartBrowser();
        $this->withCookie(RaSignInMemory::COOKIE, $cookie);
        $this->signIn($this->owner)->assertRedirect();
        $this->get(route('ra.account.emails'))->assertOk();
        $this->assertNotNull(DB::table('ra_mfa_trusted_devices')->whereNull('revoked_at')->value('last_used_at'));

        // Sensitive action: fresh code required, and the trusted pass is dropped.
        $this->post(route('ra.account.emails.add'), ['email' => 'personal@example.test', 'password' => 'Correct-horse-1'])->assertRedirect(route('ra.mfa.challenge'));
        $this->assertSame(0, DB::table('ra_login_emails')->count());
        $this->travel(31)->seconds();
        $this->post(route('ra.mfa.verify'), ['code' => $this->code($this->owner)])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('ra.account.emails.add'), ['email' => 'personal@example.test', 'password' => 'Correct-horse-1'])->assertSessionHasNoErrors();
    }

    public function test_trust_expires_and_does_not_cross_accounts_or_roles(): void
    {
        $cookie = $this->trustCookie($this->owner);
        // Another shop's owner cannot use owner A's cookie.
        $this->restartBrowser();
        $this->withCookie(RaSignInMemory::COOKIE, $cookie);
        $this->signIn($this->ownerB)->assertRedirect();
        $this->get(route('ra.account.emails'))->assertRedirect(route('ra.mfa.challenge'));
        // A forged cookie with owner A's id and a made-up secret is rejected.
        $this->restartBrowser();
        $this->withCookie(RaSignInMemory::COOKIE, $this->owner->id.'|'.str_repeat('x', 64));
        $this->signIn($this->owner)->assertRedirect();
        $this->get(route('ra.account.emails'))->assertRedirect(route('ra.mfa.challenge'));
        // Expiry.
        $this->travel(31)->days();
        $this->restartBrowser();
        $this->withCookie(RaSignInMemory::COOKIE, $cookie);
        $this->signIn($this->owner)->assertRedirect();
        $this->get(route('ra.account.emails'))->assertRedirect(route('ra.mfa.challenge'));
        // Roles outside the list never get trust.
        config(['ra_identity.mfa_trust_roles' => ['owner']]);
        $this->assertFalse(RaSignInMemory::trustEnabled($this->admin));
        $this->assertTrue(RaSignInMemory::trustEnabled($this->owner));
    }

    public function test_device_list_revoke_and_sign_out_everywhere(): void
    {
        $cookie = $this->trustCookie($this->owner);
        $id = (int) DB::table('ra_mfa_trusted_devices')->value('id');
        $this->get(route('ra.account.devices'))->assertOk()->assertSee('Stop trusting')->assertSee('Sign out everywhere');
        $this->get(route('ra.account.emails'))->assertSee('Devices and sign-out');

        // Another account cannot revoke it.
        $this->restartBrowser();
        $this->actingAs($this->ownerB)->withSession(['ra_mfa_passed' => $this->ownerB->id])->post(route('ra.account.devices.revoke', $id))->assertNotFound();
        $this->assertNull(DB::table('ra_mfa_trusted_devices')->where('id', $id)->value('revoked_at'));

        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post(route('ra.account.devices.revoke', $id))->assertRedirect();
        $this->assertNotNull(DB::table('ra_mfa_trusted_devices')->where('id', $id)->value('revoked_at'));

        // Sign out everywhere: wrong password changes nothing; right password ends sessions, remember and trust.
        $this->restartBrowser();
        $cookie = $this->trustCookie($this->owner);
        $token = $this->owner->fresh()->remember_token;
        $bad = $this->post(route('ra.account.signout_everywhere'), ['password' => 'wrong-password']);
        $bad->assertSessionHasErrors('password');
        $this->assertAuthenticatedAs($this->owner);
        $this->post(route('ra.account.signout_everywhere'), ['password' => 'Correct-horse-1'])->assertRedirect(route('ra.login'));
        $this->assertGuest();
        $this->assertNotSame($token, $this->owner->fresh()->remember_token);
        $this->assertSame(0, DB::table('ra_mfa_trusted_devices')->whereNull('revoked_at')->count());
        $this->assertDatabaseHas('ra_audit_logs', ['actor_id' => $this->owner->id, 'action' => 'auth.signed_out_everywhere']);
    }

    public function test_password_reset_mfa_reset_and_new_authenticator_end_trust_and_remember(): void
    {
        $svc = app(RaSignInMemory::class);
        // Password reset.
        $this->trustCookie($this->owner);
        $recaller = $this->owner->fresh()->remember_token;
        $token = 'synthetic-reset-token';
        DB::table('ra_password_resets')->insert(['user_id' => $this->owner->id, 'token_hash' => hash('sha256', $token), 'sent_to' => $this->owner->email, 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->restartBrowser();
        $this->post(route('ra.password.update'), ['token' => $token, 'password' => 'New-password-22', 'password_confirmation' => 'New-password-22'])->assertRedirect(route('ra.login'));
        $this->assertSame(0, DB::table('ra_mfa_trusted_devices')->whereNull('revoked_at')->count());
        $this->assertNotSame($recaller, $this->owner->fresh()->remember_token);

        // MFA reset of a manager by the owner.
        $mgr = User::query()->forceCreate(['name' => 'Manager', 'email' => 'mgr-a@example.test', 'password' => bcrypt('Correct-horse-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->owner->ra_shop_id, 'mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()->subDay()]);
        $this->restartBrowser();
        $this->trustCookie($mgr);
        $this->restartBrowser();
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post(route('ra.mfa.reset', $mgr->id))->assertRedirect();
        $this->assertSame(0, DB::table('ra_mfa_trusted_devices')->where('user_id', $mgr->id)->whereNull('revoked_at')->count());

        // A device trusted before a new authenticator was enrolled is not trusted.
        $this->restartBrowser();
        $this->owner->forceFill(['password' => bcrypt('Correct-horse-1')])->save();
        $cookie = $this->trustCookie($this->owner);
        $this->travel(1)->minutes();
        $this->owner->forceFill(['mfa_enabled_at' => now()])->save();
        $req = \Illuminate\Http\Request::create('/', 'GET', [], [RaSignInMemory::COOKIE => $cookie]);
        $this->assertFalse($svc->trusted($req, $this->owner->fresh()));
    }

    public function test_staging_exemption_is_limited_named_synthetic_and_audited(): void
    {
        $this->cashier; // shop accounts only
        $mgr = User::query()->forceCreate(['name' => 'QA manager', 'email' => 'qa-manager@example.test', 'password' => bcrypt('Correct-horse-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->owner->ra_shop_id, 'mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()->subDay()]);
        config(['ra_identity.staging_mfa_exempt_emails' => ['qa-manager@example.test', 'sa@example.test'], 'ra_identity.staging_mfa_exempt_until' => now()->addDays(5)->toDateTimeString()]);

        $this->assertTrue(RaSignInMemory::stagingExempt($mgr));
        $this->assertFalse(RaSignInMemory::stagingExempt($this->owner), 'not named');
        $this->assertFalse(RaSignInMemory::stagingExempt($this->admin), 'never Super Admin');
        config(['ra_identity.staging_mfa_exempt_until' => now()->addDays(8)->toDateTimeString()]);
        $this->assertFalse(RaSignInMemory::stagingExempt($mgr), 'more than 7 days away');
        config(['ra_identity.staging_mfa_exempt_until' => now()->subMinute()->toDateTimeString()]);
        $this->assertFalse(RaSignInMemory::stagingExempt($mgr), 'expired');
        config(['ra_identity.staging_mfa_exempt_until' => 'not a date']);
        $this->assertFalse(RaSignInMemory::stagingExempt($mgr));
        config(['ra_identity.staging_mfa_exempt_until' => now()->addDays(5)->toDateTimeString()]);
        $mgr->forceFill(['email' => 'qa-manager@example.com'])->save();
        config(['ra_identity.staging_mfa_exempt_emails' => ['qa-manager@example.com']]);
        $this->assertFalse(RaSignInMemory::stagingExempt($mgr->fresh()), 'only @example.test addresses');
        $mgr->forceFill(['email' => 'qa-manager@example.test'])->save();
        config(['ra_identity.staging_mfa_exempt_emails' => ['qa-manager@example.test']]);

        // Production: never, whatever the settings say.
        $this->app['env'] = 'production';
        $this->assertFalse(RaSignInMemory::stagingExempt($mgr->fresh()));
        $this->app['env'] = 'testing';

        $this->signIn($mgr->fresh())->assertRedirect();
        $this->get(route('ra.account.emails'))->assertOk();
        $this->get(route('ra.account.emails'))->assertOk();
        $this->assertSame(1, DB::table('ra_audit_logs')->where('actor_id', $mgr->id)->where('action', 'auth.mfa_staging_exemption_used')->count());
    }
}
