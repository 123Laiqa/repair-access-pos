<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Admin authenticator MFA and shop-approved support access, across two synthetic shops. */
class RaIdentityAccessTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private int $a1; private int $a2; private int $b1;
    private User $owner; private User $manager; private User $cashier; private User $ownerB;
    private string $secret = 'crm-shared-secret-for-tests-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => true, 'services.crm.secret' => $this->secret, 'services.crm.installation' => 'soft-access-crm-test']);
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $br = fn ($s, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->a1 = $br($this->shopA, 'Alpha One'); $this->a2 = $br($this->shopA, 'Alpha Two'); $this->b1 = $br($this->shopB, 'Beta One');
        $u = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role) . ' ' . $s, 'email' => $e, 'password' => bcrypt('Correct-horse-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->owner = $u($this->shopA, 'owner', 'owner@example.test');
        $this->manager = $u($this->shopA, 'manager', 'manager@example.test');
        $this->cashier = $u($this->shopA, 'cashier', 'cashier@example.test');
        $this->ownerB = $u($this->shopB, 'owner', 'ownerb@example.test');
        foreach ([$this->manager, $this->cashier] as $x) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a1, 'user_id' => $x->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function login(string $email): void
    {
        $this->post('/login', ['email' => $email, 'password' => 'Correct-horse-1'])->assertRedirect();
    }

    private function enrol(User $u): array
    {
        $this->actingAs($u)->get('/account/two-step/setup')->assertOk()->assertSee('Set up two-step sign-in');
        $secret = session('ra_mfa_setup_secret');
        $this->post('/account/two-step/setup', ['code' => RaTotp::code($secret, intdiv(time(), 30)), 'password' => 'Correct-horse-1'])->assertRedirect(route('ra.mfa.codes'));
        $codes = session('ra_mfa_new_codes');
        return [$secret, $codes];
    }

    // ---------- MFA ----------

    public function test_staff_portal_allows_identity_pages_without_allowing_operator_or_unknown_account_paths(): void
    {
        config([
            'ra_portals.enabled' => true,
            'ra_portals.staff_host' => 'staff.example.test',
            'ra_portals.operator_host' => 'operator.example.test',
        ]);

        $this->actingAs($this->owner);
        $this->get('https://staff.example.test/account/two-step/setup')->assertOk()->assertSee('Set up two-step sign-in');
        $this->get('https://staff.example.test/account/unknown')->assertNotFound();
        $this->get('https://staff.example.test/admin/growth')->assertNotFound();
        $this->get('https://unknown.example.test/account/two-step/setup')->assertNotFound();
    }

    public function test_first_login_must_enrol_and_only_setup_and_sign_out_are_open(): void
    {
        $this->login('owner@example.test');
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->getJson('/pos/lookup?q=abc')->assertForbidden();
        $this->get('/account/two-step/setup')->assertOk()->assertSee('QR code', false);
        // Wrong code and wrong password are refused.
        $secret = session('ra_mfa_setup_secret');
        $this->post('/account/two-step/setup', ['code' => '000000', 'password' => 'Correct-horse-1'])->assertSessionHasErrors('code');
        $this->post('/account/two-step/setup', ['code' => RaTotp::code($secret, intdiv(time(), 30)), 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/account/two-step/setup', ['code' => RaTotp::code($secret, intdiv(time(), 30)), 'password' => 'Correct-horse-1'])->assertRedirect(route('ra.mfa.codes'));
        $this->get('/account/two-step/codes')->assertOk()->assertSee('recovery codes');
        $this->get('/account/two-step/codes')->assertRedirect(); // shown once
        $this->get('/pos')->assertOk();
        $fresh = $this->owner->fresh();
        $this->assertTrue($fresh->hasMfa());
        $this->assertStringNotContainsString($secret, $fresh->getRawOriginal('mfa_secret')); // encrypted at rest
        $this->assertCount(8, $fresh->mfa_recovery_codes);
        $this->assertDatabaseHas('ra_audit_logs', ['action' => 'auth.mfa_enrolled', 'actor_id' => $this->owner->id]);
        // Cashiers are not admins: no MFA requirement.
        $this->actingAs($this->cashier)->withSession([])->get('/pos')->assertOk();
    }

    public function test_a_set_up_that_is_already_on_makes_no_second_key_and_a_wrong_code_says_why(): void
    {
        $try = fn (string $code) => $this->post('/account/two-step/setup', ['code' => $code, 'password' => 'Correct-horse-1']);
        $said = fn () => session('errors')->first('code');
        $this->actingAs($this->owner)->get('/account/two-step/setup')->assertOk()->assertSee('Open my authenticator app')->assertSee('otpauth://', false); $key = session('ra_mfa_setup_secret');
        $try(RaTotp::code($key, intdiv(time() - 300, 30))); $this->assertStringContainsString('behind', $said()); $this->assertFalse($this->owner->fresh()->hasMfa());
        $try(RaTotp::code(RaTotp::newSecret(), intdiv(time(), 30))); $this->assertStringContainsString('newest one', $said());
        $good = RaTotp::code($key, intdiv(time(), 30));
        $try($good)->assertRedirect(route('ra.mfa.codes')); $try($good)->assertRedirect(route('ra.mfa.codes')); // pressed twice
        $this->get('/account/two-step/codes')->assertOk();
        // Opening the page again: it is on, the working entry is left alone, and an old open form changes nothing.
        $this->get('/account/two-step/setup')->assertOk()->assertSee('Two-step sign-in is on')->assertDontSee('otpauth://', false); $this->assertNull(session('ra_mfa_setup_secret'));
        $try('123456')->assertRedirect(route('ra.mfa.setup')); $this->assertSame($key, $this->owner->fresh()->mfa_secret);
        // Changing it on purpose still works, and the first entry's code is explained.
        $this->get('/account/two-step/setup?change=1')->assertOk()->assertSee('Change your authenticator'); $new = session('ra_mfa_setup_secret'); $this->assertNotSame($key, $new);
        $try(RaTotp::code($key, intdiv(time(), 30))); $this->assertStringContainsString('already on', $said()); $this->assertSame($key, $this->owner->fresh()->mfa_secret);
        $try(RaTotp::code($new, intdiv(time(), 30)))->assertRedirect(route('ra.mfa.codes')); $this->assertSame($new, $this->owner->fresh()->mfa_secret);
        $why = DB::table('ra_audit_logs')->where('action', 'auth.mfa_setup_failed')->orderBy('id')->pluck('details')->map(fn ($x) => json_decode($x, true)['why'])->all();
        $this->assertSame(['clock', 'other_entry', 'current_entry'], $why);
    }

    public function test_every_sign_in_needs_a_fresh_code_and_codes_cannot_be_replayed(): void
    {
        [$secret, $codes] = $this->enrol($this->owner);
        $this->post('/logout');
        $this->login('owner@example.test');
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->get('/account/two-step/setup')->assertRedirect(route('ra.mfa.challenge')); // no QR on ordinary sign-in
        $step = intdiv(time(), 30);
        // The code used at enrolment cannot be used again (replay).
        $this->post('/account/two-step', ['code' => RaTotp::code($secret, $step)])->assertSessionHasErrors('code');
        $this->post('/account/two-step', ['code' => RaTotp::code($secret, $step + 1)])->assertRedirect();
        $this->get('/pos')->assertOk();
        // Recovery codes work once.
        $this->post('/logout');
        $this->login('owner@example.test');
        $this->post('/account/two-step', ['code' => strtolower($codes[0])])->assertRedirect();
        $this->get('/pos')->assertOk();
        $this->post('/logout');
        $this->login('owner@example.test');
        $this->post('/account/two-step', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertCount(7, $this->owner->fresh()->mfa_recovery_codes);
    }

    public function test_lost_device_reset_rules(): void
    {
        $this->enrol($this->manager);
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post('/pos/staff/' . $this->manager->id . '/reset-two-step')->assertRedirect();
        $this->assertFalse($this->manager->fresh()->hasMfa());
        $this->assertDatabaseHas('ra_audit_logs', ['action' => 'auth.mfa_reset']);
        // An owner cannot reset another shop's staff, or another owner; a manager cannot reset anyone.
        $this->actingAs($this->ownerB)->withSession(['ra_mfa_passed' => $this->ownerB->id])->post('/pos/staff/' . $this->manager->id . '/reset-two-step')->assertForbidden();
        $this->actingAs($this->manager)->withSession(['ra_mfa_passed' => $this->manager->id])->post('/pos/staff/' . $this->cashier->id . '/reset-two-step')->assertForbidden();
    }

    public function test_extra_sign_in_address_and_password_reset_keep_mfa(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        [$secret] = $this->enrol($this->owner);
        // Adding an address needs the password; duplicates of any account's address are refused.
        $this->post('/account/sign-in-emails', ['email' => 'me@personal.test', 'password' => 'nope'])->assertSessionHasErrors('password');
        $this->post('/account/sign-in-emails', ['email' => 'manager@example.test', 'password' => 'Correct-horse-1'])->assertSessionHasErrors('email');
        $this->post('/account/sign-in-emails', ['email' => 'Me@Personal.test', 'password' => 'Correct-horse-1'])->assertSessionHasNoErrors();
        $row = DB::table('ra_login_emails')->first();
        $this->assertNull($row->verified_at);
        $this->assertDatabaseHas('ra_audit_logs', ['action' => 'account.login_email_added']);
        $this->post('/logout');
        // Unconfirmed address cannot sign in.
        $this->post('/login', ['email' => 'me@personal.test', 'password' => 'Correct-horse-1'])->assertSessionHasErrors('email');
        $token = Str::random(48);
        DB::table('ra_login_emails')->where('id', $row->id)->update(['verify_token_hash' => hash('sha256', $token)]);
        $this->get('/account/sign-in-emails/verify/' . $token)->assertRedirect(route('ra.login'));
        // The personal address signs in to the same account and still needs the authenticator.
        $this->login('me@personal.test');
        $this->assertSame($this->owner->id, auth()->id());
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->post('/logout');
        // Reset: same answer for unknown addresses; link is single use; MFA still required afterwards.
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('message', 'If that address belongs to an account, we have sent a reset link.');
        $this->assertSame(0, DB::table('ra_password_resets')->count());
        $this->post('/forgot-password', ['email' => 'me@personal.test'])->assertSessionHas('message', 'If that address belongs to an account, we have sent a reset link.');
        $reset = DB::table('ra_password_resets')->first();
        $this->assertSame('me@personal.test', $reset->sent_to);
        $tok = Str::random(48);
        DB::table('ra_password_resets')->where('id', $reset->id)->update(['token_hash' => hash('sha256', $tok)]);
        $this->post('/reset-password', ['token' => $tok, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/reset-password', ['token' => $tok, 'password' => 'New-password-2026', 'password_confirmation' => 'New-password-2026'])->assertRedirect(route('ra.login'));
        $this->post('/reset-password', ['token' => $tok, 'password' => 'Another-pass-2026', 'password_confirmation' => 'Another-pass-2026'])->assertNotFound();
        $this->assertTrue($this->owner->fresh()->hasMfa());
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'New-password-2026'])->assertRedirect();
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
    }

    // ---------- support access ----------

    private function signed(string $method, string $path, array $body = [])
    {
        $json = $body ? json_encode($body) : '';
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts . "\n" . $method . "\n" . $path . "\n" . hash('sha256', $json), $this->secret);
        $h = ['X-RA-Installation' => 'soft-access-crm-test', 'X-RA-Timestamp' => $ts, 'X-RA-Signature' => $sig, 'Content-Type' => 'application/json', 'Accept' => 'application/json'];
        return $this->call($method, $path, [], [], [], $this->transformHeadersToServerVars($h), $json);
    }

    private function handoff(string $key, int $staff, array $over = []): string
    {
        $p = array_merge(['iss' => 'soft-access-crm-test', 'aud' => 'repair-access-support', 'grant' => $key, 'staff_id' => $staff, 'iat' => time(), 'exp' => time() + 60, 'jti' => (string) Str::uuid()], $over);
        $body = rtrim(strtr(base64_encode(json_encode($p)), '+/', '-_'), '=');
        return $body . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $this->secret, true)), '+/', '-_'), '=');
    }

    private function request(array $over = [])
    {
        return $this->signed('POST', '/api/v1/support-access/requests', array_merge(['request_key' => 'crm-T-000123-7-1', 'shop_id' => $this->shopA, 'case_ref' => 'T-000123',
            'staff' => ['id' => 7, 'name' => 'Ben Backend', 'email' => 'ben@softaccess.test'], 'branch_ids' => [$this->a1, $this->a2], 'access_level' => 'support',
            'reason' => 'Checkout printer not printing receipts', 'requested_days' => 3], $over));
    }

    public function test_support_request_approval_scope_expiry_and_revocation(): void
    {
        // Signature, freshness and shop/branch checks.
        $this->withHeaders(['X-RA-Installation' => 'soft-access-crm-test', 'X-RA-Timestamp' => (string) time(), 'X-RA-Signature' => 'bad'])->postJson('/api/v1/support-access/requests', [])->assertUnauthorized();
        $this->request(['branch_ids' => [$this->b1]])->assertStatus(422);              // another shop's branch
        $this->request(['requested_days' => 8])->assertStatus(422);                    // above the 7-day limit
        $this->request()->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->request()->assertOk();                                                  // same key: same request, no duplicate
        $this->assertSame(1, DB::table('ra_support_access_grants')->count());
        $g = DB::table('ra_support_access_grants')->first();
        // Pending: the handoff is refused.
        $this->get('/support-access/enter?token=' . $this->handoff($g->request_key, 7))->assertForbidden();

        // The shop sees who, why and scope; another shop does not; cashiers cannot decide.
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->get('/pos/support-access')->assertOk()->assertSee('Ben Backend')->assertSee('Checkout printer');
        $this->actingAs($this->ownerB)->withSession(['ra_mfa_passed' => $this->ownerB->id])->get('/pos/support-access')->assertDontSee('Ben Backend');
        $this->actingAs($this->ownerB)->withSession(['ra_mfa_passed' => $this->ownerB->id])->post("/pos/support-access/{$g->id}/decide", ['decision' => 'approve', 'days' => 1])->assertNotFound();
        $this->actingAs($this->cashier)->post("/pos/support-access/{$g->id}/decide", ['decision' => 'approve', 'days' => 1])->assertForbidden();
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post("/pos/support-access/{$g->id}/decide", ['decision' => 'approve', 'days' => 8])->assertSessionHasErrors('days');
        // Approve 7 days for one branch only (narrowed).
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00', 'Europe/London'));
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post("/pos/support-access/{$g->id}/decide", ['decision' => 'approve', 'days' => 7, 'branch_ids' => [$this->a1]])->assertSessionHasNoErrors();
        $g = DB::table('ra_support_access_grants')->find($g->id);
        $this->assertSame('2026-12-14 10:00', Carbon::parse($g->expires_at, 'UTC')->setTimezone('Europe/London')->format('Y-m-d H:i'));
        $this->signed('GET', '/api/v1/support-access/requests/' . $g->request_key)->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.branch_ids', [$this->a1]);

        auth()->logout();
        // Account substitution and tampering are refused; a token is single use.
        $this->get('/support-access/enter?token=' . $this->handoff($g->request_key, 8))->assertForbidden();
        $tok = $this->handoff($g->request_key, 7);
        $this->get('/support-access/enter?token=' . $tok . 'x')->assertUnauthorized();
        $this->get('/support-access/enter?token=' . $tok)->assertRedirect(route('ra.pos'));
        $support = User::where('ra_support_grant_id', $g->id)->firstOrFail();
        $this->assertSame('manager', $support->ra_role);
        $this->assertSame([$this->a1], DB::table('ra_branch_user')->where('user_id', $support->id)->pluck('ra_branch_id')->map(fn ($v) => (int) $v)->all());
        $this->get('/pos')->assertOk();                                                  // works now, under their own identity
        $this->get('/pos/support-access')->assertForbidden();                            // cannot manage support access themselves
        auth()->logout();
        $this->get('/support-access/enter?token=' . $tok)->assertUnauthorized();          // replay

        // Expiry with a tab open: the next request is refused even without any scheduled job.
        $this->get('/support-access/enter?token=' . $this->handoff($g->request_key, 7))->assertRedirect();
        $this->get('/pos')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:01', 'Europe/London'));
        $this->get('/pos')->assertForbidden();
        $this->assertDatabaseHas('ra_audit_logs', ['action' => 'support_access.blocked']);
        $this->signed('GET', '/api/v1/support-access/requests/' . $g->request_key)->assertJsonPath('data.status', 'expired');
    }

    public function test_immediate_revocation_blocks_an_active_session(): void
    {
        $this->request()->assertCreated();
        $g = DB::table('ra_support_access_grants')->first();
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post("/pos/support-access/{$g->id}/decide", ['decision' => 'approve', 'days' => 2]);
        auth()->logout();
        $this->get('/support-access/enter?token=' . $this->handoff($g->request_key, 7))->assertRedirect();
        $this->get('/pos')->assertOk();
        DB::table('ra_support_access_grants')->where('id', $g->id)->update(['status' => 'revoked', 'revoked_at' => now()]); // owner pressed "End access now"
        $this->get('/pos')->assertForbidden();
        // Declined requests never open.
        $this->request(['request_key' => 'crm-T-000124-7-1', 'case_ref' => 'T-000124'])->assertCreated();
        $g2 = DB::table('ra_support_access_grants')->where('request_key', 'crm-T-000124-7-1')->first();
        $this->actingAs($this->owner)->withSession(['ra_mfa_passed' => $this->owner->id])->post("/pos/support-access/{$g2->id}/decide", ['decision' => 'decline'])->assertRedirect();
        auth()->logout();
        $this->get('/support-access/enter?token=' . $this->handoff($g2->request_key, 7))->assertForbidden();
    }
}
