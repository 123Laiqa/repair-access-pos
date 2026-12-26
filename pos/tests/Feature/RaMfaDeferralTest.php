<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaMfaDeferral;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner-approved 9 Dec 2026: seven-day authenticator setup window for new shop accounts. Synthetic data only. */
class RaMfaDeferralTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB;
    private User $admin; private User $admin2; private User $owner; private User $ownerB; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => true]);
        $this->travelTo('2027-03-01 09:00:00');
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        foreach ([$this->shopA, $this->shopB] as $s) DB::table('ra_branches')->insert(['ra_shop_id' => $s, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role) . ' ' . $e, 'email' => "$e@example.test", 'password' => bcrypt('Correct-horse-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->admin = $mk(null, 'super_admin', 'sa1');
        $this->admin2 = $mk(null, 'super_admin', 'sa2');
        $this->owner = $mk($this->shopA, 'owner', 'new-owner');
        $this->ownerB = $mk($this->shopB, 'owner', 'owner-b');
        $this->cashier = $mk($this->shopA, 'cashier', 'cashier-a');
    }

    private function asAdmin(?User $a = null)
    {
        $a ??= $this->admin;
        return $this->actingAs($a)->withSession(['ra_mfa_passed' => $a->id]);
    }

    private function grant(?User $target = null, array $extra = [])
    {
        return $this->asAdmin()->post(route('ra.admin.mfa_windows.grant'), ['user_id' => ($target ?? $this->owner)->id, 'reason' => 'Synthetic onboarding'] + $extra);
    }

    private function login(string $email): void
    {
        $this->post('/login', ['email' => $email, 'password' => 'Correct-horse-1'])->assertRedirect();
    }

    public function test_without_a_window_a_new_owner_must_set_up_first(): void
    {
        $this->login('new-owner@example.test');
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Set up later');
        $this->post(route('ra.mfa.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
    }

    public function test_granted_owner_can_choose_later_and_deadline_is_from_account_creation(): void
    {
        $this->travel(2)->days();
        $this->grant()->assertSessionHasNoErrors();
        $w = DB::table('ra_mfa_deferrals')->first();
        $this->assertSame('2027-03-08 09:00:00', (string) $w->expires_at);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'auth.mfa_deferral_granted')->where('actor_id', $this->admin->id)->count());
        $this->assertStringNotContainsString('secret', DB::table('ra_audit_logs')->where('action', 'auth.mfa_deferral_granted')->value('details'));

        auth()->logout(); $this->flushSession();
        $this->login('new-owner@example.test');
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertOk()->assertSee('Set up later')->assertSee('Set up now')->assertSee('Monday 8 March, 09:00');
        $this->post(route('ra.mfa.later'))->assertRedirect();
        $this->followingRedirects()->get('/pos')->assertOk()->assertSee('Set up two-step sign-in by Monday 8 March, 09:00');
        // signing in again keeps the same deadline
        auth()->logout(); $this->flushSession();
        $this->travel(1)->days();
        $this->login('new-owner@example.test');
        $this->get(route('ra.mfa.setup'))->assertSee('Monday 8 March, 09:00');
        $this->assertSame('2027-03-08 09:00:00', (string) DB::table('ra_mfa_deferrals')->value('expires_at'));
    }

    public function test_sensitive_actions_need_setup_during_the_window_web_and_api(): void
    {
        $this->grant();
        $this->actingAs($this->owner)->withSession(['ra_mfa_later' => $this->owner->id]);
        $this->get(route('ra.account.emails'))->assertOk()->assertSee('Set it up'); // the "not set up yet" line is a way in
        $this->post(route('ra.staff.create'), ['name' => 'New staff', 'email' => 'staff@example.test', 'role' => 'cashier'])
            ->assertRedirect(route('ra.mfa.setup'));
        $this->assertSame(0, DB::table('users')->where('email', 'staff@example.test')->count());
        $this->post(route('ra.account.emails.add'), ['email' => 'other@example.test'])->assertRedirect(route('ra.mfa.setup'));
        $this->postJson(route('ra.staff.create'), ['name' => 'x'])->assertForbidden()->assertJson(['message' => 'Set up two-step sign-in before doing this.']);
        // ordinary JSON calls work during the window
        $r = $this->getJson(route('ra.storefront.order-alerts'));
        $this->assertStringNotContainsString('Two-step', $r->getContent());
        $this->assertStringNotContainsString('Set up two-step', $r->getContent());
    }

    public function test_deadline_requires_setup_even_in_an_open_session(): void
    {
        $this->grant();
        $this->actingAs($this->owner)->withSession(['ra_mfa_later' => $this->owner->id]);
        $this->followingRedirects()->get('/pos')->assertOk();
        $this->travelTo('2027-03-08 08:59:00');
        $this->followingRedirects()->get('/pos')->assertOk()->assertSee('Set up two-step sign-in by');
        $this->travelTo('2027-03-08 09:00:00');
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->getJson(route('ra.storefront.order-alerts'))->assertForbidden()->assertJson(['message' => 'Two-step verification required.']);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Set up later');
        $this->assertSame('expired', DB::table('ra_mfa_deferrals')->value('end_reason'));
    }

    public function test_revocation_applies_to_an_open_session(): void
    {
        $this->grant();
        $id = DB::table('ra_mfa_deferrals')->value('id');
        $this->actingAs($this->owner)->withSession(['ra_mfa_later' => $this->owner->id])->followingRedirects()->get('/pos')->assertOk();
        $this->asAdmin($this->admin2)->post(route('ra.admin.mfa_windows.revoke', $id))->assertRedirect();
        $this->actingAs($this->owner)->withSession(['ra_mfa_later' => $this->owner->id])->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $row = DB::table('ra_mfa_deferrals')->first();
        $this->assertSame('revoked', $row->end_reason);
        $this->assertSame($this->admin2->id, (int) $row->ended_by);
    }

    public function test_enrolling_early_ends_the_window(): void
    {
        $this->grant();
        $this->actingAs($this->owner)->withSession(['ra_mfa_later' => $this->owner->id]);
        $this->get(route('ra.mfa.setup'))->assertOk();
        $secret = session('ra_mfa_setup_secret');
        $code = RaTotp::code($secret, intdiv(now()->getTimestamp(), 30));
        $this->post(route('ra.mfa.setup.save'), ['code' => $code, 'password' => 'Correct-horse-1'])->assertRedirect(route('ra.mfa.codes'));
        $this->assertSame('enrolled', DB::table('ra_mfa_deferrals')->value('end_reason'));
        // a later reset does not bring the window back
        $this->asAdmin()->post(route('ra.mfa.reset', $this->owner->id))->assertRedirect();
        $this->grant()->assertSessionHasErrors('user_id');
    }

    public function test_who_qualifies(): void
    {
        // Super Admin, enrolled, reset, old and non-MFA accounts are refused
        $this->grant($this->admin2)->assertSessionHasErrors('user_id');
        $this->grant($this->cashier)->assertSessionHasErrors('user_id');
        $enrolled = User::query()->forceCreate(['name' => 'Enrolled', 'email' => 'enrolled@example.test', 'password' => bcrypt('x-123456789'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shopA]);
        $enrolled->forceFill(['mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()])->save();
        $this->grant($enrolled)->assertSessionHasErrors('user_id');
        $reset = User::query()->forceCreate(['name' => 'Reset', 'email' => 'reset@example.test', 'password' => bcrypt('x-123456789'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shopA]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $this->admin->id, 'ra_shop_id' => $this->shopA, 'action' => 'auth.mfa_reset', 'details' => json_encode(['user_id' => $reset->id]), 'created_at' => now(), 'updated_at' => now()]);
        $this->grant($reset)->assertSessionHasErrors('user_id');
        $this->travel(7)->days();
        $this->grant()->assertSessionHasErrors('user_id');
        $this->assertSame(0, DB::table('ra_mfa_deferrals')->count());
    }

    public function test_only_verified_super_admin_can_grant_and_shops_cannot_change_each_other(): void
    {
        $this->ownerB->forceFill(['mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()])->save();
        $this->actingAs($this->ownerB)->withSession(['ra_mfa_passed' => $this->ownerB->id])
            ->post(route('ra.admin.mfa_windows.grant'), ['user_id' => $this->owner->id])->assertForbidden();
        $this->actingAs($this->ownerB)->withSession(['ra_mfa_passed' => $this->ownerB->id])->get(route('ra.admin.mfa_windows'))->assertForbidden();
        // a Super Admin who has not passed their own check cannot grant
        $this->admin->forceFill(['mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()])->save();
        $this->actingAs($this->admin)->post(route('ra.admin.mfa_windows.grant'), ['user_id' => $this->owner->id])->assertRedirect(route('ra.mfa.challenge'));
        $this->assertSame(0, DB::table('ra_mfa_deferrals')->count());
        // a window is tied to its shop: moving the account to another shop ends its effect
        $this->grant();
        $this->owner->forceFill(['ra_shop_id' => $this->shopB])->save();
        $this->assertNull(app(RaMfaDeferral::class)->active($this->owner->fresh()));
    }

    public function test_admin_page_lists_new_accounts_and_windows(): void
    {
        $this->asAdmin()->get(route('ra.admin.mfa_windows'))->assertOk()->assertSee('new-owner@example.test')->assertSee('Allow setup later');
        $this->grant();
        $this->asAdmin()->get(route('ra.admin.mfa_windows'))->assertOk()->assertSee('Window already given.')->assertSee('Synthetic onboarding')->assertSee('End now');
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        $m = require database_path('migrations/2026_12_10_080000_create_ra_mfa_deferrals.php');
        $m->down();
        $this->assertFalse(RaMfaDeferral::installed());
        $this->actingAs($this->owner)->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $m->up();
        $this->assertTrue(RaMfaDeferral::installed());
    }
}
