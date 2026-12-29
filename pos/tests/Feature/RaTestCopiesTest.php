<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Support\{RaFrontendSites, TestCopy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, Crypt, DB, Hash, Http, Mail};
use App\Services\Hosting\{RaHostingDriver, RaNetProbe};
use Tests\Support\{FakeCpanel, FakeNetProbe};
use Tests\TestCase;

/** Two test copies of a shop's POS that can never message anyone or take money. Made-up shops and people only. */
class RaTestCopiesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $real; private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'ra_phone_trade.shops' => '0']);
        $this->real = RaShop::create(['name' => 'Demo Traders', 'slug' => 'demo-traders', 'contact_email' => 'shop@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->real->id, 'name' => 'High Street', 'address' => '1 Test Road', 'is_active' => true]);
        DB::table('ra_frontend_sites')->insert(['host' => 'pos1.demo-traders.test', 'slug' => 'x', 'ra_shop_id' => $this->real->id, 'secret' => Crypt::encryptString('s'), 'status' => 'active', 'storefront_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->file = sys_get_temp_dir().'/copies-'.uniqid().'.txt';
    }

    protected function tearDown(): void { @unlink($this->file); parent::tearDown(); }

    /** @return User[] */
    private function made(): array
    {
        Artisan::call('ra:test-copies', ['step' => 'make', '--from' => $this->real->id, '--file' => $this->file]);
        return User::where('email', 'like', 'owner@%pos%')->orderBy('id')->get()->all();
    }

    private function sent(): int { return count(app('mailer')->getSymfonyTransport()->messages()); }

    public function test_it_makes_two_marked_shops_with_private_logins_and_leaves_the_real_shop_alone(): void
    {
        $was = DB::table('ra_shops')->find($this->real->id);
        [$two, $three, $pos] = $this->made(); $said = Artisan::output();
        $this->assertSame(['owner@testpos2.demo-traders.test', 'owner@testpos3.demo-traders.test', 'owner@pos.demo-traders.test'], [$two->email, $three->email, $pos->email]);
        $this->assertTrue(TestCopy::is($pos->ra_shop_id));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->file)), -4));
        preg_match_all('/Password: (\S+)/', file_get_contents($this->file), $m);
        $this->assertTrue(Hash::check($m[1][0], $two->password) && Hash::check($m[1][1], $three->password) && $m[1][0] !== $m[1][1]);
        foreach ($m[1] as $p) $this->assertStringNotContainsString($p, $said);
        $this->assertEquals($was, DB::table('ra_shops')->find($this->real->id));
        $this->assertTrue(TestCopy::is($two->ra_shop_id) && TestCopy::is($three->ra_shop_id) && !TestCopy::is($this->real->id));
        $this->assertSame(0, $this->sent());
        $this->assertSame('1 Test Road', DB::table('ra_branches')->where('ra_shop_id', $two->ra_shop_id)->value('address'));
        // A second run makes nothing more. New passwords replace the old ones.
        $this->artisan('ra:test-copies', ['step' => 'make', '--from' => $this->real->id, '--file' => $this->file.'2'])->assertFailed();
        $this->assertSame(4, RaShop::count());
        // A copy added later leaves the ones already made alone.
        $pos->forceFill(["email" => "gone@example.test"])->save(); RaShop::find($pos->ra_shop_id)->forceFill(['slug' => 'gone'])->save();
        $this->artisan('ra:test-copies', ['step' => 'make', '--from' => $this->real->id, '--file' => $this->file.'3'])->assertSuccessful();
        $this->assertStringNotContainsString('testpos', file_get_contents($this->file.'3')); unlink($this->file.'3');
        unlink($this->file);
        $this->artisan('ra:test-copies', ['step' => 'renew', '--from' => $this->real->id, '--file' => $this->file])->assertSuccessful();
        $this->assertFalse(Hash::check($m[1][0], $two->fresh()->password));
    }

    public function test_a_copy_opens_on_the_phone_dashboard_and_says_it_is_a_test_copy(): void
    {
        [$two] = $this->made();
        $as = fn (User $u) => $this->actingAs($u)->withSession(['ra_mfa_passed' => $u->id, 'mfa_passed' => true]);
        $as($two)->get('/pos')->assertRedirect(route('ra.phones.home'));
        $as($two)->get('/pos/phones/dashboard')->assertOk()->assertSee('ra-test-copy', false)->assertSee('Test copy');
        $owner = User::forceCreate(['name' => 'Real', 'email' => 'real@example.test', 'password' => 'x', 'ra_shop_id' => $this->real->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $as($owner)->get('/pos')->assertOk()->assertDontSee('ra-test-copy', false);
        $as($owner)->get('/pos/phones/dashboard')->assertNotFound();
    }

    public function test_nothing_leaves_a_copy_by_email_web_card_or_timer(): void
    {
        [$two] = $this->made(); $shop = (int) $two->ra_shop_id;
        $mail = fn (string $to) => Mail::raw('Hello', fn ($m) => $m->to($to)->subject('Hi'));
        // Signed in to a copy: nothing goes, to anyone.
        $this->actingAs($two); $mail('someone@example.test'); $this->assertSame(0, $this->sent());
        Http::fake();
        try { Http::post('https://api.twilio.com/x'); $this->fail('went out'); } catch (\RuntimeException $e) { $this->assertStringContainsString('test copy', $e->getMessage()); }
        Http::get('https://api.postcodes.io/postcodes/TE11ST');
        Http::assertSentCount(1);
        $stops = function (callable $f) { try { $f(); $this->fail('not stopped'); } catch (\Illuminate\Validation\ValidationException $e) { $this->assertStringContainsString('test copy', $e->getMessage()); } };
        $stops(fn () => app(\App\Services\RaStripePaymentService::class)->clientForShop($shop, 'test'));
        $stops(fn () => app(\App\Services\RaPlatformBilling::class)->client());
        $stops(fn () => app(\App\Services\RaBusinessEmail::class)->send($two, 1, []));
        $stops(fn () => \App\Services\Phones\Invoices::whatsapp($two, $shop, 1, '07700900123', 'k'));
        $stops(fn () => \App\Services\Phones\Invoices::email($two, $shop, 1, 'a@example.test', 'x', 'pdf', 'k'));

        // Nobody signed in, as on a timer: people known only from the copy get nothing; a real shop's customer still does.
        $this->app['auth']->forgetGuards();
        DB::table('ra_customers')->insert([['ra_shop_id' => $shop, 'name' => 'Only Here', 'email' => 'only@example.test'], ['ra_shop_id' => $shop, 'name' => 'Both', 'email' => 'both@example.test'], ['ra_shop_id' => $this->real->id, 'name' => 'Both', 'email' => 'both@example.test']]);
        $mail('ONLY@example.test'); $mail($two->email); $this->assertSame(0, $this->sent());
        $mail('both@example.test'); $mail('stranger@example.test'); $this->assertSame(2, $this->sent());
        $this->assertContains($shop, \App\Services\RaPrivacyLock::lockedShops());
        $this->assertNotContains((int) $this->real->id, \App\Services\RaPrivacyLock::lockedShops());
    }

    public function test_a_repair_update_waiting_in_a_copy_is_cancelled_even_when_the_real_shop_has_the_same_customer(): void
    {
        [$two] = $this->made(); $shop = (int) $two->ra_shop_id;
        $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id');
        foreach ([$shop, $this->real->id] as $s) $c[$s] = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $s, 'name' => 'Both', 'email' => 'both@example.test', 'created_at' => now(), 'updated_at' => now()]);
        $r = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $c[$shop], 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Screen', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_email_preferences')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_repair_id' => $r, 'ra_customer_id' => $c[$shop], 'enabled' => 1, 'recipient_email' => 'both@example.test', 'created_at' => now(), 'updated_at' => now()]);
        $o = DB::table('ra_repair_email_outbox')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_repair_id' => $r, 'ra_repair_event_id' => 1, 'recipient_email' => 'both@example.test', 'subject' => 'S', 'body' => 'B', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        config(['mail.default' => 'real', 'mail.mailers.real' => ['transport' => 'array']]);
        Artisan::call('ra:repair-status-email');
        $this->assertSame('cancelled', DB::table('ra_repair_email_outbox')->where('id', $o)->value('status'), Artisan::output());
        $this->assertSame(0, $this->sent());
    }

    public function test_the_two_addresses_go_in_the_shops_own_hosting_account_in_their_own_folders(): void
    {
        $cp = new FakeCpanel(); $net = new FakeNetProbe();
        $cp->account('traders', 'shop@example.test', ['demo-traders.test' => 'main']);
        $this->app->instance(RaHostingDriver::class, $cp); $this->app->instance(RaNetProbe::class, $net);
        $run = function () { Artisan::call('ra:test-copies', ['step' => 'addresses', '--from' => $this->real->id]); return Artisan::output(); };
        $this->assertStringContainsString('make the copy first', $run());
        $this->made();
        $site = $cp->files['/home/traders/public_html'];
        foreach (['testpos2', 'testpos3', 'pos'] as $l) $net->https["https://$l.demo-traders.test/login"] = ['ok' => false, 'status' => 0, 'error' => 'x', 'body' => ''];
        $this->assertStringContainsString('ADDRESSES=waiting', $run()); // no certificate yet
        $this->assertSame(1, $cp->certRequests);
        $this->assertSame(['testpos2.demo-traders.test', 'testpos3.demo-traders.test', 'pos.demo-traders.test'], $cp->added);
        $this->assertSame($site, $cp->files['/home/traders/public_html']);
        foreach ($cp->writes as $w) $this->assertMatchesRegularExpression('~^/home/traders/(testpos[23]|pos)\.demo-traders\.test/~', $w);
        $this->assertSame(['disabled', 'disabled', 'disabled'], DB::table('ra_frontend_sites')->where('notes', 'Test copy')->pluck('status')->all());
        foreach (['testpos2', 'testpos3', 'pos'] as $l) $net->https["https://$l.demo-traders.test/login"] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => 'Email Password'];
        $this->assertStringContainsString('ADDRESSES=ok', $run());
        $this->assertSame(['active', 'active', 'active'], DB::table('ra_frontend_sites')->where('notes', 'Test copy')->pluck('status')->all());
        $this->assertSame('active', DB::table('ra_frontend_sites')->where('host', 'pos1.demo-traders.test')->value('status'));
        $this->assertCount(3, $cp->added);
        $this->artisan('ra:test-copies', ['step' => 'off', '--from' => $this->real->id])->assertSuccessful();
        $this->assertSame(['active' => 1, 'disabled' => 3], DB::table('ra_frontend_sites')->selectRaw('status, count(*) n')->groupBy('status')->orderBy('status')->pluck('n', 'status')->all());
    }

    public function test_a_trade_message_waiting_from_a_copy_is_never_emailed(): void
    {
        [$two] = $this->made();
        foreach ([$two->ra_shop_id, $this->real->id] as $s) {
            $o = DB::table('ra_trade_orders')->insertGetId(['trader_shop_id' => $s, 'buyer_shop_id' => $this->real->id, 'placed_by' => $two->id, 'request_key' => "k$s", 'status' => 'requested', 'lines_count' => 1, 'total_pence' => 100, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_order_mail_outbox')->insert(['trade_order_id' => $o, 'recipient_email' => "stranger$s@example.test", 'subject' => 'S', 'body' => 'B', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
        config(['mail.default' => 'real', 'mail.mailers.real' => ['transport' => 'array'], 'ra_trade_tracking.mail_auto_send' => true]);
        Artisan::call('ra:trade-send-mail', ['--auto' => true]);
        $this->assertSame(['failed', 'sent'], DB::table('ra_trade_order_mail_outbox')->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, $this->sent());
    }

    public function test_the_address_step_works_with_the_apps_own_checker(): void
    {
        $cp = new FakeCpanel(); $cp->account('traders', 'shop@example.test', ['demo-traders.test' => 'main']);
        $this->app->instance(RaHostingDriver::class, $cp);
        Http::fake(['*' => Http::response('Email Password')]);
        $this->made();
        $this->artisan('ra:test-copies', ['step' => 'addresses', '--from' => $this->real->id])->expectsOutputToContain('ADDRESSES=ok')->assertSuccessful();
    }

    public function test_an_address_that_already_has_someones_files_is_left_alone(): void
    {
        $cp = new FakeCpanel(); $cp->account('traders', 'shop@example.test', ['demo-traders.test' => 'main']);
        $cp->subs['traders']['testpos2.demo-traders.test'] = '/home/traders/testpos2.demo-traders.test';
        $cp->files['/home/traders/testpos2.demo-traders.test'] = ['old.html' => 'keep'];
        $this->app->instance(RaHostingDriver::class, $cp); $this->app->instance(RaNetProbe::class, new FakeNetProbe());
        $this->made();
        $this->artisan('ra:test-copies', ['step' => 'addresses', '--from' => $this->real->id])->expectsOutputToContain('already has other files')->expectsOutputToContain('ADDRESSES=waiting');
        $this->assertSame(['old.html' => 'keep'], $cp->files['/home/traders/testpos2.demo-traders.test']);
        $this->assertNotContains('/home/traders/testpos2.demo-traders.test/index.php', $cp->writes);
        $writes = $cp->writes; $added = $cp->added;
        $this->artisan('ra:test-copies', ['step' => 'look', '--from' => $this->real->id])->expectsOutputToContain('1 files: old.html')->assertSuccessful();
        $this->assertSame([$writes, $added], [$cp->writes, $cp->added]);
    }
}
