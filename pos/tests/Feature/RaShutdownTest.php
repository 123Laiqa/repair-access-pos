<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPrivacyLock;
use App\Services\RaShutdown;
use App\Services\RaTotp;
use App\Services\RaTradeBuying;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** POS Shutdown: made-up retail shops, one trade seller with two invited shops, and another supplier. */
class RaShutdownTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'test-password-123456';
    private RaShop $shop; private RaShop $other; private User $owner; private User $otherOwner; private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        RaPrivacyLock::flush();
        $this->travelTo('2027-03-01 10:00:00');
        config(['mail.default' => 'array', 'ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
        $this->shop = $this->makeShop('Shut Shop'); $this->other = $this->makeShop('Open Shop');
        config(['ra_privacy_lock.shutdown_shops' => (string) $this->shop->id]);
        $this->owner = $this->user('owner', $this->shop->id); $this->otherOwner = $this->user('owner', $this->other->id);
        $this->secret = RaTotp::newSecret();
        $this->owner->forceFill(['mfa_secret' => $this->secret, 'mfa_enabled_at' => now(), 'mfa_last_step' => 0])->save();
    }

    private function makeShop(string $name, string $mode = 'retail'): RaShop
    {
        $s = RaShop::create(['name' => $name, 'slug' => \Str::slug($name), 'contact_email' => \Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
        RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'High Street', 'is_active' => true]);

        return $s;
    }

    private function user(string $role, ?int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => self::PW, 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function code(): string
    {
        $this->travel(31)->seconds(); // each authenticator code works once

        return RaTotp::code($this->secret, intdiv(now()->getTimestamp(), 30));
    }

    private function shut(array $with = [], ?User $as = null)
    {
        RaPrivacyLock::flush();
        $as ??= $this->owner->fresh();
        if (!RaShutdown::settings((int) $as->ra_shop_id)->passcode_hash && $as->ra_role === 'owner') app(RaShutdown::class)->newPasscode($as);

        return $this->actingAs($as)->post(route('ra.shutdown.shut'), $with + ['website_mode' => 'pause', 'trade_mode' => 'receive', 'understood' => '1', 'password' => self::PW,
            'confirm_name' => DB::table('ra_shops')->where('id', $as->ra_shop_id)->value('name')] + ($as->hasMfa() ? ['code' => $this->code()] : []));
    }

    private function mails(): array
    {
        return array_map(fn ($m) => ['to' => $m->getEnvelope()->getRecipients()[0]->getAddress(), 'subject' => $m->getOriginalMessage()->getSubject(), 'body' => $m->getOriginalMessage()->getTextBody()],
            iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
    }

    private function emailed(): string
    {
        $m = collect($this->mails())->last(fn ($m) => str_contains($m['subject'], 'backup code'));
        $this->assertSame(1, preg_match('/([2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4})/', $m['body'], $x));

        return $x[1];
    }

    private function locked(?RaShop $s = null): bool
    {
        RaPrivacyLock::flush();

        return RaPrivacyLock::active((int) ($s ?? $this->shop)->id) !== null;
    }

    private function guest(): self
    {
        auth()->logout(); $this->flushSession(); RaPrivacyLock::flush(); Cache::flush();

        return $this;
    }

    public function test_the_button_is_in_the_header_for_the_owner_of_a_chosen_shop_only(): void
    {
        $page = route('ra.desktop.index');
        $this->actingAs($this->owner)->get($page)->assertOk()->assertSee('class="ra-shutdown"', false);
        $this->actingAs($this->otherOwner)->get($page)->assertOk()->assertDontSee('class="ra-shutdown"', false)->assertSee('Privacy Lock');
        $this->actingAs($this->otherOwner)->get(route('ra.shutdown'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('ra.shutdown'))->assertOk()->assertSee('1. Keep website visible, pause new transactions (recommended)')
            ->assertSee('2. Keep website fully operational, including bookings')->assertSee('3. Take website offline too')->assertDontSee('Orders from your invited shops');
        $this->actingAs($this->owner)->get(route('ra.privacy_lock'))->assertRedirect(route('ra.shutdown'));
        foreach (['manager', 'cashier', 'technician'] as $role) {
            $u = $this->user($role, $this->shop->id);
            $this->actingAs($u)->get($page)->assertDontSee('class="ra-shutdown"', false);
            $this->actingAs($u)->get(route('ra.shutdown'))->assertForbidden();
            $this->shut([], $u)->assertForbidden();
        }
        $this->shut([], $this->user('super_admin', null))->assertForbidden();
    }

    public function test_a_new_shop_gets_its_backup_code_at_sign_up_and_cannot_shut_down_without_one(): void
    {
        $codes = fn () => collect($this->mails())->filter(fn ($m) => $m['subject'] === 'Your POS backup code');
        $this->assertSame([$this->owner->email], $codes()->pluck('to')->values()->all()); // the other shop was made without the switch
        DB::table('ra_shutdown_settings')->delete(); app('mailer')->getSymfonyTransport()->flush(); // as for a shop from before the switch
        $this->actingAs($this->owner)->get(route('ra.shutdown'))->assertSee('You need a backup code first')->assertSee('Get my backup code');
        $this->post(route('ra.shutdown.shut'), ['website_mode' => 'pause', 'understood' => '1', 'password' => self::PW, 'code' => $this->code(), 'confirm_name' => 'Shut Shop'])->assertSessionHasErrors('password');
        $this->assertFalse($this->locked());

        config(['ra_privacy_lock.shutdown_shops' => 'all']);
        $this->guest()->post(route('ra.register.submit'), ['name' => 'New Owner', 'shop_name' => 'New Shop', 'email' => 'new@example.test', 'password' => self::PW, 'password_confirmation' => self::PW])->assertRedirect();
        $new = User::where('email', 'new@example.test')->first();
        $this->assertSame(['new@example.test'], $codes()->pluck('to')->values()->all());
        $hash = DB::table('ra_shutdown_settings')->where('ra_shop_id', $new->ra_shop_id)->value('passcode_hash');
        $this->assertNotNull($hash);
        $this->user('owner', (int) $new->ra_shop_id); // a second owner does not replace it
        $this->user('manager', (int) $new->ra_shop_id);
        $this->assertCount(1, $codes());
        $this->assertSame($hash, DB::table('ra_shutdown_settings')->where('ra_shop_id', $new->ra_shop_id)->value('passcode_hash'));
        // Mail down at sign-up: the shop still opens, and is asked to get a code later.
        \Illuminate\Support\Facades\Mail::shouldReceive('raw')->andThrow(new \RuntimeException('mail down'));
        $late = $this->makeShop('Late Shop'); $this->user('owner', $late->id);
        $this->assertNull(DB::table('ra_shutdown_settings')->where('ra_shop_id', $late->id)->value('passcode_hash'));
    }

    public function test_support_visits_and_wrong_answers_never_shut_a_shop(): void
    {
        foreach ([['password' => 'wrong-password'], ['code' => '000000'], ['confirm_name' => 'Open Shop'], ['understood' => '0'], ['website_mode' => 'x']] as $bad) {
            $this->shut($bad)->assertSessionHasErrors();
            $this->guest();
        }
        $this->assertFalse($this->locked());
        $this->owner->forceFill(['ra_support_grant_id' => 9])->save();
        $this->assertFalse(\App\Services\RaShutdown::for($this->owner->fresh()));
        config(['ra_privacy_lock.shutdown_shops' => '0']);
        $this->guest()->get(route('ra.reopen'))->assertNotFound();
    }

    public function test_shutting_down_signs_everyone_out_and_never_emails_the_backup_code(): void
    {
        $staff = $this->user('cashier', $this->shop->id);
        $staff->forceFill(['remember_token' => 'keep-me'])->save();
        DB::table('ra_mobile_sessions')->insert(['user_id' => $staff->id, 'ra_shop_id' => $this->shop->id, 'device_name' => 'Phone', 'platform' => 'ios', 'token_hash' => 'x', 'credential_stamp' => 'y', 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        $this->shut()->assertOk()->assertSee('Your POS is shut down');
        $this->assertGuest();
        $this->assertTrue($this->locked());
        $this->assertNull($staff->fresh()->remember_token);
        $this->assertNotNull(DB::table('ra_mobile_sessions')->value('revoked_at'));
        $code = $this->emailed();
        $mail = collect($this->mails())->last();
        $this->assertSame([$this->owner->email, 'Your POS is shut down'], [$mail['to'], $mail['subject']]);
        $this->assertStringNotContainsString($code, $mail['body']);
        $this->assertSame(1, collect($this->mails())->filter(fn ($m) => str_contains($m['body'], $code))->count()); // only when it was made
        $all = json_encode([DB::table('ra_shop_locks')->get(), DB::table('ra_shutdown_settings')->get(), DB::table('ra_audit_logs')->get()]);
        $this->assertStringNotContainsString($code, $all);
        $this->assertStringNotContainsString(str_replace('-', '', $code), $all);
        // Staff see a neutral page that says how to reopen; other shops carry on.
        $this->actingAs($staff->fresh())->get('/pos/inventory')->assertStatus(423)->assertSee('Reopen my POS')->assertDontSee('Shut Shop');
        $this->actingAs($staff->fresh())->getJson('/pos/inventory')->assertStatus(423)->assertExactJson(['message' => 'POS unavailable.']);
        $this->guest()->actingAs($this->otherOwner)->get(route('ra.desktop.index'))->assertOk();
    }

    public function test_the_passcode_alone_reopens_and_works_once(): void
    {
        $this->shut();
        $code = $this->emailed();
        $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => 'AAAA-BBBB-CCCC'])->assertSessionHasErrors('passcode');
        $this->assertTrue($this->locked());
        $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => ' '.strtolower(str_replace('-', ' ', $code))])->assertRedirect(route('login'));
        $this->assertFalse($this->locked());
        $row = DB::table('ra_shop_locks')->first();
        $this->assertSame(['restored', 'passcode', null], [$row->status, $row->restored_how, $row->restored_by]);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'shutdown.reopened')->where('ra_shop_id', $this->shop->id)->exists());
        $this->assertSame('Your POS is open again', collect($this->mails())->last()['subject']);
        // Shut again: the old passcode is no use, the new one is.
        $this->guest()->shut();
        $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $code])->assertSessionHasErrors('passcode');
        $this->assertTrue($this->locked());
    }

    public function test_the_owner_sign_in_reopens_with_two_step_only_when_it_is_on(): void
    {
        $this->shut();
        $try = fn (array $d) => $this->guest()->post(route('ra.reopen.submit'), $d + ['way' => 'login', 'email' => $this->owner->email, 'password' => self::PW]);
        $try(['password' => 'wrong-password'])->assertSessionHasErrors('email');
        $try([])->assertSessionHasErrors('code');
        $staff = $this->user('manager', $this->shop->id);
        $try(['email' => $staff->email])->assertSessionHasErrors('email');
        $try(['email' => $this->otherOwner->email])->assertSessionHasErrors('email');
        $this->assertTrue($this->locked());
        $try(['code' => $this->code()])->assertRedirect(route('login'));
        $this->assertFalse($this->locked());
        $this->assertSame('login', DB::table('ra_shop_locks')->value('restored_how'));
        // The backup code was not used, so it still stands. Without two-step sign-in, email and password are enough.
        $this->assertNotNull(DB::table('ra_shutdown_settings')->value('passcode_hash'));
        config(['ra_identity.mfa_enforce' => false]);
        $this->owner->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null])->save();
        $this->guest()->shut()->assertOk();
        $try([])->assertRedirect(route('login'));
        $this->assertFalse($this->locked());
    }

    public function test_support_reopens_with_the_passcode_alone(): void
    {
        $this->shut();
        $code = $this->emailed(); $staff = $this->user('super_admin', null);
        $this->guest()->actingAs($staff)->get(route('ra.admin.privacy_locks'))->assertOk()->assertSee('Reopen with a backup code')->assertSee('Shut Shop')->assertDontSee($code);
        $this->actingAs($this->otherOwner)->post(route('ra.admin.privacy_locks.passcode'), ['passcode' => $code])->assertForbidden();
        $this->actingAs($staff)->post(route('ra.admin.privacy_locks.passcode'), ['passcode' => 'AAAA-BBBB-CCCC'])->assertSessionHasErrors('passcode');
        $this->actingAs($staff)->post(route('ra.admin.privacy_locks.passcode'), ['passcode' => $code])->assertRedirect(route('ra.admin.privacy_locks'));
        $this->assertFalse($this->locked());
        $this->assertSame(['support', $staff->id], [DB::table('ra_shop_locks')->value('restored_how'), (int) DB::table('ra_shop_locks')->value('restored_by')]);
    }

    public function test_a_saved_passcode_works_once_and_wrong_tries_are_limited(): void
    {
        $this->actingAs($this->owner->fresh())->post(route('ra.shutdown.passcode'), ['password' => 'nope-nope-nope', 'code' => $this->code()])->assertSessionHasErrors('password');
        $this->actingAs($this->owner->fresh())->post(route('ra.shutdown.passcode'), ['password' => self::PW, 'code' => $this->code()])->assertRedirect();
        $saved = $this->emailed();
        $this->get(route('ra.shutdown'))->assertSee($saved);
        $this->get(route('ra.shutdown'))->assertDontSee($saved);
        // It opens nothing while the shop is not shut down.
        $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $saved])->assertSessionHasErrors('passcode');
        $this->shut();
        $this->guest();
        for ($i = 0; $i < 8; $i++) $this->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => 'AAAA-BBBB-CCCC']);
        $this->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $saved])->assertSessionHasErrors('passcode');
        $this->assertTrue($this->locked());
        $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $saved])->assertRedirect(route('login'));
        $this->assertFalse($this->locked());
        $this->assertNull(DB::table('ra_shutdown_settings')->value('passcode_hash'));
    }

    public function test_preferences_are_kept_and_never_skip_the_password(): void
    {
        $this->actingAs($this->owner->fresh())->post(route('ra.shutdown.settings'), ['website_mode' => 'open', 'skip_choice' => '1'])->assertRedirect(route('ra.shutdown'));
        $this->get(route('ra.shutdown'))->assertOk()->assertSee('data-chosen', false)->assertSee('Your password')->assertSee('Type your shop name');
        $this->shut(['website_mode' => 'open', 'password' => ''])->assertSessionHasErrors('password');
        $this->assertFalse($this->locked());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'shutdown.preferences_saved')->exists());
    }

    public function test_the_three_website_choices(): void
    {
        $token = 'ra122_'.str_repeat('a', 48);
        DB::table('ra_api_clients')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => null, 'name' => 'Site', 'token_hash' => hash('sha256', $token), 'scope' => 'branches:read', 'created_at' => now(), 'updated_at' => now()]);
        $web = function (string $method, string $path): int {
            RaPrivacyLock::flush();
            $this->app->instance('request', Request::create('https://shop.example.test'.$path, $method));
            try { StorefrontTenant::use((int) $this->shop->id); return 200; } catch (HttpResponseException $e) { return $e->getResponse()->getStatusCode(); } finally { StorefrontTenant::reset(); }
        };
        $sends = ['/shop-request.php', '/storefront/account/trade/order', '/storefront/account/trade/repairs', '/storefront/account/repair-quotations', '/storefront/account/chat/threads',
            '/api/v1/retail/requests', '/api/v1/market/sellers/shut-shop/requests'];
        $own = ['/storefront/account/code', '/storefront/account/verify', '/storefront/account/logout', '/storefront/account/support/4/reply', '/api/v1/retail/account/settings'];
        foreach (['pause' => [200, 503, 200], 'open' => [200, 200, 200], 'offline' => [503, 503, 503]] as $mode => [$look, $send, $account]) {
            $this->shut(['website_mode' => $mode]);
            $this->assertSame($look, $web('GET', '/shop-catalogue.php'), $mode);
            foreach ($sends as $p) $this->assertSame($send, $web('POST', $p), "$mode $p");
            foreach ($own as $p) $this->assertSame($account, $web('POST', $p), "$mode $p");
            $api = fn (string $m, string $p) => $this->guest()->withHeaders(['Authorization' => 'Bearer '.$token])->json($m, $p);
            $this->assertSame($look, $api('GET', '/api/v1/branches')->status(), $mode);
            $r = $api('POST', '/api/v1/bookings');
            $mode === 'open' ? $this->assertNotSame(503, $r->status()) : $r->assertStatus(503);
            if ($mode === 'pause') $r->assertJson(['paused' => true]);
            $this->guest()->withHeaders(['Authorization' => ''])->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $this->emailed()])->assertRedirect();
            $this->assertSame([200, 200], [$web('GET', '/'), $web('POST', '/shop-request.php')], "after $mode");
        }
    }

    public function test_trade_orders_follow_the_traders_choice_and_other_shops_are_untouched(): void
    {
        $trader = $this->makeShop('Sample Parts Trader', 'trade'); $rival = $this->makeShop('Other Trader', 'both');
        config(['ra_privacy_lock.shutdown_shops' => (string) $trader->id]);
        $boss = $this->user('owner', $trader->id);
        $buyers = [$this->makeShop('Buyer One'), $this->makeShop('Buyer Two')];
        $item = [];
        foreach ([$trader, $rival] as $t) $item[$t->id] = DB::table('ra_products')->insertGetId(['ra_shop_id' => $t->id, 'sku' => 'S'.$t->id, 'name' => 'Sample Screen', 'category' => 'Parts', 'price_pence' => 5000,
            'trade_price_pence' => 3000, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$trader, $buyers[0]], [$trader, $buyers[1]], [$rival, $buyers[0]]] as [$t, $b]) DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $t->id, 'ra_shop_id' => $b->id, 'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$trader, $buyers[0]], [$trader, $buyers[1]], [$rival, $buyers[0]]] as [$t, $b]) app(RaTradeBuying::class)->setOffer($t->id, $boss->id, $b->id, ['lines' => ['part']]);
        $people = array_map(fn ($b) => $this->user('owner', $b->id), $buyers);
        $order = function (int $b, RaShop $t) use ($buyers, $people, $item): ?string {
            RaPrivacyLock::flush();
            try { app(RaTradeBuying::class)->place($buyers[$b]->id, $people[$b]->id, ['request_key' => \Str::random(30), 'trader_shop_id' => $t->id, 'qty' => [$item[$t->id] => 1]]); return null; }
            catch (ValidationException $e) { return $e->getMessage(); }
        };
        $this->actingAs($boss)->get(route('ra.shutdown'))->assertOk()->assertSee('Orders from your invited shops')->assertSee('2 invited shops');
        $links = DB::table('ra_trade_shop_links')->orderBy('id')->get()->toArray();
        foreach (['pause', 'open', 'offline'] as $web) foreach (['receive', 'pause'] as $trade) {
            $this->shut(['website_mode' => $web, 'trade_mode' => $trade], $boss->fresh())->assertOk();
            $lock = DB::table('ra_shop_locks')->whereNotNull('active_shop_id')->first();
            $this->assertSame([$web, $trade], [$lock->website_mode, $lock->trade_mode]);
            foreach ([0, 1] as $b) $trade === 'pause' ? $this->assertStringContainsString('This trader is temporarily unavailable to accept orders.', $order($b, $trader)) : $this->assertNull($order($b, $trader));
            $this->assertNull($order(0, $rival)); // another supplier still takes orders
            $this->guest()->actingAs($people[0])->get(route('ra.desktop.index'))->assertOk(); // invited shops keep their own POS
            $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $this->emailed()])->assertRedirect();
            $this->assertNull($order(1, $trader));
        }
        $this->assertEquals($links, DB::table('ra_trade_shop_links')->orderBy('id')->get()->toArray());
    }

    public function test_an_owner_without_an_authenticator_can_still_shut_down_and_desktop_tills_are_counted(): void
    {
        config(['ra_identity.mfa_enforce' => false, 'ra_privacy_lock.shutdown_shops' => 'all']);
        DB::table('ra_devices')->insert(['ra_shop_id' => $this->other->id, 'ra_branch_id' => RaBranch::where('ra_shop_id', $this->other->id)->value('id'), 'name' => 'Till', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_device_settings')->insert(['ra_shop_id' => $this->other->id, 'offline_hours' => 24, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->otherOwner)->get(route('ra.shutdown'))->assertOk()->assertSee('1 desktop till')->assertSee('up to 24 hours')->assertDontSee('Authenticator code');
        $this->shut([], $this->otherOwner)->assertOk();
        $this->assertTrue($this->locked($this->other));
    }

    public function test_eva_cannot_press_it_and_sign_in_carries_on_to_the_page(): void
    {
        $hit = fn (string $p) => collect(config('ra_eva_hands.person_only'))->contains(fn ($x) => preg_match('~^'.$x.'$~', $p) === 1);
        foreach (['/pos/shutdown', '/pos/shutdown/passcode', '/pos/settings/privacy-lock', '/reopen'] as $p) $this->assertTrue($hit($p), $p);
        $this->assertFalse($hit('/pos/inventory'));
        $this->get(route('ra.shutdown'))->assertRedirect();
        $this->post(route('ra.login.submit'), ['email' => $this->owner->email, 'password' => self::PW])->assertRedirect(route('ra.shutdown'));
        $this->guest()->get(route('login'))->assertDontSee('Reopen it');
        // The way in from our website: both choices, then the normal sign-in; nothing where the button is off.
        $this->get('/close-or-reopen')->assertOk()->assertSee('Shut down my POS')->assertSee(route('ra.shutdown'))->assertSee(route('ra.reopen'));
        $this->actingAs($this->otherOwner)->get(route('ra.shutdown'))->assertForbidden()->assertSee('not switched on for your shop yet');
        $this->actingAs($this->user('manager', $this->shop->id))->get(route('ra.shutdown'))->assertForbidden()->assertSee('Only the shop');
        config(['ra_privacy_lock.shutdown_shops' => '0']);
        $this->guest()->get('/close-or-reopen')->assertNotFound();
        config(['ra_privacy_lock.shutdown_shops' => 'all']);
        $this->get(route('login'))->assertSee('Reopen it');
    }

    public function test_the_banner_shows_on_a_paused_website_and_a_failed_email_shows_the_backup_code_once(): void
    {
        $banner = new \ReflectionMethod(\App\Support\RaDedicatedStorefront::class, 'pausedBanner');
        $page = response('<html><body class="x"><h1>Hi</h1></body></html>')->header('Content-Type', 'text/html; charset=UTF-8');
        $banner->invoke(null, $page);
        $this->assertStringContainsString('<body class="x"><div role="status"', $page->getContent());
        $this->assertStringContainsString('not taking new bookings', $page->getContent());
        $css = response('<body>')->header('Content-Type', 'text/css');
        $banner->invoke(null, $css);
        $this->assertSame('<body>', $css->getContent());

        \Illuminate\Support\Facades\Mail::shouldReceive('raw')->andThrow(new \RuntimeException('mail down'));
        $this->actingAs($this->owner->fresh())->post(route('ra.shutdown.passcode'), ['password' => self::PW, 'code' => $this->code()])->assertRedirect();
        $this->assertSame(1, preg_match('/([2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4})/', $this->get(route('ra.shutdown'))->getContent(), $m));
        $this->shut()->assertOk();
        $this->guest()->post(route('ra.reopen.submit'), ['way' => 'passcode', 'passcode' => $m[1]])->assertRedirect(route('login'));
        $this->assertFalse($this->locked());
    }
}
