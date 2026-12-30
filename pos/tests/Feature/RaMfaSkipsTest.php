<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaAppWeb;
use App\Services\RaMfaDeferral;
use App\Services\RaMfaSkips;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 30 Dec 2026: a shop admin may skip the authenticator setup at three sign-ins; at the fourth it is required. Made-up data only. */
class RaMfaSkipsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Correct-horse-1';
    private int $shop; private User $owner; private User $manager; private User $cashier; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => true, 'ra_identity.mfa_skips_enabled' => true, 'ra_mobile_staff.enabled' => true]);
        $this->travelTo('2027-03-01 09:00:00');
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Synthetic', 'slug' => 'syn', 'contact_email' => 's@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($shop, $role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role@example.test", 'password' => bcrypt(self::PASS), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk($this->shop, 'owner'); $this->manager = $mk($this->shop, 'manager'); $this->cashier = $mk($this->shop, 'cashier');
        $this->admin = $mk(null, 'super_admin');
    }

    /** A new browser each time: nothing kept from before. */
    private function login(User $u): void
    {
        auth()->logout(); $this->flushSession();
        $this->post('/login', ['email' => $u->email, 'password' => self::PASS])->assertRedirect();
    }

    private function skipOnWeb(User $u): void
    {
        $this->login($u);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertSee('Skip for now');
        $this->post(route('ra.mfa.later'))->assertRedirect();
        $this->followingRedirects()->get('/pos')->assertOk();
    }

    /** The phone sends no cookies, so no web session comes with it. */
    private function appLogin(User $u)
    {
        auth()->logout(); $this->flushSession();
        return $this->postJson('/api/v1/staff/auth/login', ['email' => $u->email, 'password' => self::PASS, 'device_name' => 'Test phone', 'platform' => 'android']);
    }

    private function skipInApp(User $u)
    {
        return $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $this->appLogin($u)->assertStatus(403)->json('skip_token')]);
    }

    private function used(User $u): int
    {
        return DB::table('ra_mfa_skips')->where('user_id', $u->id)->count();
    }

    public function test_the_switch_is_off_by_default_and_then_nothing_changes(): void
    {
        $this->assertFalse((require config_path('ra_identity.php'))['mfa_skips_enabled']);
        config(['ra_identity.mfa_skips_enabled' => false]);
        $this->login($this->owner);
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Skip for now')->assertDontSee('skips');
        $this->post(route('ra.mfa.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->appLogin($this->owner)->assertStatus(403)->assertExactJson(['error' => 'mfa_setup_required', 'message' => 'Set up two-step sign-in in the POS on the web first, then sign in here.']);
        $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => 'ramfa_'.str_repeat('a', 48)])->assertNotFound();
        $this->assertSame(0, $this->used($this->owner));
    }

    public function test_three_sign_ins_can_skip_and_the_fourth_must_set_up(): void
    {
        foreach ([1 => ['You have 3 skips left', 'You have 2 skips left.'], 2 => ['You have 2 skips left', 'You have 1 skip left.'], 3 => ['You have 1 skip left', 'You will need to set it up next time you sign in.']] as $n => [$page, $banner]) {
            $this->login($this->owner);
            $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
            $this->getJson(route('ra.storefront.order-alerts'))->assertForbidden(); // not before the skip is pressed
            $this->get(route('ra.mfa.setup'))->assertOk()->assertSee($page)->assertSee('Skip for now');
            $this->post(route('ra.mfa.later'))->assertRedirect();
            $this->followingRedirects()->get('/pos')->assertOk()->assertSee('Two-step sign-in is not set up.')->assertSee($banner);
            $this->assertStringNotContainsString('Two-step', $this->getJson(route('ra.storefront.order-alerts'))->getContent());
            $this->assertSame($n, $this->used($this->owner));
        }
        $this->login($this->owner);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Skip for now')->assertDontSee(route('ra.mfa.later'))->assertSee('You have used all three skips.');
        $this->post(route('ra.mfa.later'))->assertRedirect(route('ra.mfa.setup')); // the address by hand gives nothing either
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->getJson(route('ra.storefront.order-alerts'))->assertForbidden();
        $this->appLogin($this->owner)->assertStatus(403)->assertJsonPath('error', 'mfa_setup_required')->assertJsonPath('skips_left', 0)->assertJsonMissingPath('skip_token');
        $this->assertSame(3, $this->used($this->owner));
        // It is each admin's own count.
        $this->login($this->manager);
        $this->get(route('ra.mfa.setup'))->assertSee('You have 3 skips left');
    }

    public function test_one_sign_in_uses_one_skip_however_often_it_is_pressed(): void
    {
        $this->skipOnWeb($this->owner);
        $this->post(route('ra.mfa.later'))->assertRedirect(); $this->post(route('ra.mfa.later'))->assertRedirect();
        $this->assertSame(1, $this->used($this->owner));
        $this->get(route('ra.mfa.setup'))->assertOk()->assertSee('You skipped this for now.')->assertSee('You have 2 skips left')->assertDontSee('Skip for now');
        $this->post(route('ra.logout'));
        $this->login($this->owner);
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertSee('You have 2 skips left');
        // Signing in again without signing out is a new sign-in too.
        $this->post(route('ra.mfa.later'));
        auth()->logout();
        $this->post('/login', ['email' => $this->owner->email, 'password' => self::PASS]);
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
    }

    public function test_each_skip_is_in_the_sign_in_history(): void
    {
        $this->skipOnWeb($this->owner); $this->skipInApp($this->owner)->assertOk();
        $rows = DB::table('ra_audit_logs')->where('action', 'auth.mfa_setup_later')->where('actor_id', $this->owner->id)->where('ra_shop_id', $this->shop)->orderBy('id')->pluck('details')->map(fn ($d) => json_decode($d, true))->all();
        $this->assertSame([['skip' => 1, 'left' => 2, 'via' => 'web'], ['skip' => 2, 'left' => 1, 'via' => 'app']], $rows);
    }

    public function test_web_and_app_share_the_count(): void
    {
        $this->skipOnWeb($this->owner);
        $r = $this->appLogin($this->owner)->assertStatus(403)->assertJsonPath('error', 'mfa_setup_required')->assertJsonPath('skips_left', 2);
        $ok = $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $r->json('skip_token')])->assertOk()->assertJsonPath('skips_left', 1);
        $this->withHeader('Authorization', 'Bearer '.$ok->json('token'))->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('user.mfa', false);
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        // The same token cannot be used again, and does not use another skip.
        $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $r->json('skip_token')])->assertStatus(401);
        $this->assertSame(2, $this->used($this->owner));
        $spare = $this->appLogin($this->owner)->json('skip_token');
        $this->skipOnWeb($this->owner);
        // A token given while a skip was left is no use once the web has used it.
        $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $spare])->assertStatus(403)->assertJsonPath('skips_left', 0);
        $this->assertSame([3, 1], [$this->used($this->owner), DB::table('ra_mobile_sessions')->count()]);
    }

    public function test_a_skip_token_is_not_a_code_and_a_code_token_is_not_a_skip(): void
    {
        $skip = $this->appLogin($this->owner)->json('skip_token');
        $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $skip, 'code' => '123456'])->assertStatus(401);
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $skip])->assertStatus(401);
        $this->owner->forceFill(['mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()])->save();
        $code = $this->appLogin($this->owner)->assertOk()->assertJsonPath('mfa_required', true)->assertJsonMissingPath('skip_token')->json('challenge_token');
        $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $code])->assertStatus(401);
        $this->assertSame([0, 0], [$this->used($this->owner), DB::table('ra_mobile_sessions')->count()]);
    }

    public function test_sensitive_actions_still_need_the_authenticator(): void
    {
        $this->skipOnWeb($this->owner);
        $this->post(route('ra.staff.create'), ['name' => 'New staff', 'email' => 'staff@example.test', 'role' => 'cashier'])->assertRedirect(route('ra.mfa.setup'));
        $this->post(route('ra.account.emails.add'), ['email' => 'other@example.test'])->assertRedirect(route('ra.mfa.setup'));
        $this->postJson(route('ra.staff.create'), ['name' => 'x'])->assertForbidden()->assertJson(['message' => 'Set up two-step sign-in before doing this.']);
        $this->assertSame(0, DB::table('users')->where('email', 'staff@example.test')->count());
    }

    public function test_who_gets_no_skips(): void
    {
        $this->login($this->admin);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Skip for now');
        $this->post(route('ra.mfa.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/admin')->assertRedirect(route('ra.mfa.setup'));
        // Other staff: the web does not ask them, and the app still needs an authenticator.
        $this->appLogin($this->cashier)->assertStatus(403)->assertJsonMissingPath('skips_left')->assertJsonMissingPath('skip_token');
        // Already has one: asked for the code.
        $this->manager->forceFill(['mfa_secret' => RaTotp::newSecret(), 'mfa_enabled_at' => now()])->save();
        $this->login($this->manager);
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->post(route('ra.mfa.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->assertSame(0, DB::table('ra_mfa_skips')->count());
    }

    private function enrol()
    {
        $this->get(route('ra.mfa.setup'))->assertOk();
        $code = RaTotp::code(session('ra_mfa_setup_secret'), intdiv(now()->getTimestamp(), 30));
        return $this->post(route('ra.mfa.setup.save'), ['code' => $code, 'password' => self::PASS]);
    }

    public function test_setting_it_up_ends_the_skips_even_after_a_reset(): void
    {
        $this->skipOnWeb($this->manager);
        $this->enrol()->assertRedirect(route('ra.mfa.codes'));
        $this->login($this->manager);
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed' => $this->admin->id])->post(route('ra.mfa.reset', $this->manager->id))->assertRedirect();
        $this->login($this->manager->fresh());
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Skip for now');
        $this->post(route('ra.mfa.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
    }

    public function test_the_seven_day_window_is_used_first_and_ending_it_leaves_no_skips(): void
    {
        $w = app(RaMfaDeferral::class);
        $w->grant($this->admin, $this->owner, null);
        $this->login($this->owner);
        $this->get(route('ra.mfa.setup'))->assertSee('Set up later')->assertSee('After that you can skip it at 3 more sign-ins.')->assertDontSee('Skip for now');
        $this->post(route('ra.mfa.later'))->assertRedirect();
        $this->followingRedirects()->get('/pos')->assertOk();
        $this->assertSame(0, $this->used($this->owner));
        $this->travel(7)->days();
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertSee('You have 3 skips left');
        $w->revoke($this->admin, $w->grant($this->admin, tap($this->manager)->forceFill(['created_at' => now()]), null)->id);
        $this->login($this->manager);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Skip for now');
    }

    public function test_switching_it_off_asks_for_setup_at_once(): void
    {
        $this->skipOnWeb($this->owner);
        config(['ra_identity.mfa_skips_enabled' => false]);
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
    }

    public function test_pos_pages_in_the_app_use_the_phones_own_skip_and_setup_there_shows_the_recovery_codes(): void
    {
        config(['ra_mobile_staff.app_pages_shops' => 'all']);
        $token = $this->skipInApp($this->owner)->assertOk()->json('token');
        $other = $this->skipInApp($this->owner)->assertOk()->json('token');
        $pass = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/staff/web-pass', ['to' => '/account/phones'])->assertOk()->json('pass');
        $this->flushHeaders(); $this->flushSession(); $this->app['auth']->forgetGuards();
        $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass])->assertRedirect('/account/phones');
        $this->get('/account/phones')->assertOk();
        $this->assertSame(2, $this->used($this->owner)); // no skip for the page itself
        $this->post(route('ra.staff.create'), ['name' => 'x'])->assertRedirect(route('ra.mfa.setup'));
        $this->enrol()->assertRedirect(route('ra.mfa.codes'));
        $this->get(route('ra.mfa.codes'))->assertOk()->assertSee('recovery', false);
        $this->flushSession(); $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('user.mfa', true);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$other)->getJson('/api/v1/staff/context')->assertStatus(401); // the other phone signs in again, with a code
    }

    public function test_skip_works_on_the_separate_staff_address_and_not_on_super_admins(): void
    {
        config(['ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test', 'ra_portals.operator_host' => 'operator.example.test', 'ra_portals.account_pages_on_portal_hosts' => false]);
        $this->actingAs($this->owner);
        // The page opens at the top, where the skip is, not down at the code box.
        $this->get('https://staff.example.test/account/two-step/setup')->assertOk()->assertSee('Skip for now')->assertDontSee('autofocus');
        config(['ra_identity.mfa_skips_enabled' => false]);
        $this->post('https://staff.example.test/account/two-step/later')->assertNotFound(); // as before while the switch is off
        config(['ra_identity.mfa_skips_enabled' => true]);
        $this->post('https://staff.example.test/account/two-step/later')->assertRedirect();
        $this->assertSame(1, $this->used($this->owner));
        $this->post('https://operator.example.test/account/two-step/later')->assertNotFound();
    }

    public function test_two_requests_at_once_cannot_share_or_repeat_a_skip(): void
    {
        $row = fn ($no, $signIn) => DB::table('ra_mfa_skips')->insertOrIgnore(['user_id' => $this->owner->id, 'ra_shop_id' => $this->shop, 'skip_no' => $no, 'sign_in' => $signIn, 'via' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([1, 0, 0], [$row(1, 'a'), $row(1, 'b'), $row(2, 'a')]);
    }

    public function test_without_the_table_setup_is_required_and_the_migration_rolls_back(): void
    {
        $m = require database_path('migrations/2026_12_31_150000_create_ra_mfa_skips.php');
        $m->down();
        $this->assertFalse(RaMfaSkips::enabled());
        $this->login($this->owner);
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Skip for now');
        $m->up();
        $this->assertTrue(RaMfaSkips::enabled());
    }
}
