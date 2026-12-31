<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\AgentPro\{EvaHands, EvaVoice};
use App\Services\Computers\{Computers, Pictures, ScreenHelp};
use App\Services\{RaPrivacyLock, RaSignInMemory};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Screen help, step 2: a shop asks, named staff offer, the owner or a manager allows it in the app, and everything that ends it. Made-up shops only. */
class RaScreenHelpTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $staff; private int $pc; private string $token; private string $pic;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->shop, $this->branch, $this->owner] = $this->shop('one');
        [$this->pc, $this->token] = $this->till($this->shop, $this->branch);
        $this->staff = $this->helper('Sam Helper');
        config(['ra_desktop_devices.enabled' => true, 'ra_computer.shops' => 'all', 'ra_computer.helpers' => (string) $this->staff->id]);
        Computers::write($this->device(), ['help_on' => true, 'app_version' => '0.3.0']);
        $this->pic = random_bytes(28).'PICTURE-BYTES'.random_bytes(2000);
    }

    protected function tearDown(): void
    {
        foreach (DB::table('ra_computer_helps')->pluck('uid') as $u) Pictures::forget($u);
        RaPrivacyLock::flush();
        parent::tearDown();
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Shop $n", 'slug' => "shop-$n", 'contact_email' => "$n@example.test", 'phone' => '0', 'status' => 'approved']);
        $b = RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'High Street', 'address' => 'x', 'phone' => '0', 'is_active' => true]);
        return [$s, $b, $this->person($s, 'owner', $n)];
    }

    private function person(RaShop $s, string $role, string $n, ?RaBranch $b = null): User
    {
        $u = User::forceCreate(['name' => ucfirst($role).' '.$n, 'email' => "$role-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $s->id, 'ra_role' => $role, 'ra_status' => 'active', 'email_verified_at' => now()]);
        if ($b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $s->id, 'ra_branch_id' => $b->id, 'user_id' => $u->id]);
        return $u;
    }

    private function helper(string $name, bool $two = true): User
    {
        return User::forceCreate(['name' => $name, 'email' => md5($name).'@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active', 'email_verified_at' => now()] + ($two ? ['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()] : []));
    }

    private function till(RaShop $s, RaBranch $b, string $name = 'Counter 1'): array
    {
        $t = 'radev_'.substr(str_repeat(md5($name.$s->id), 2), 0, 48);
        return [DB::table('ra_devices')->insertGetId(['ra_shop_id' => $s->id, 'ra_branch_id' => $b->id, 'name' => $name, 'platform' => 'Windows', 'status' => 'active', 'token_hash' => hash('sha256', $t), 'token_issued' => true, 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]), $t];
    }

    private function device(?int $id = null): object { return DB::table('ra_devices')->find($id ?? $this->pc); }
    private function row(string $uid): object { return DB::table('ra_computer_helps')->where('uid', $uid)->first(); }
    private function app_(string $method, string $path, array $d = [], ?string $token = null) { return $this->json($method, '/api/v1/desktop/'.$path, $d, ['Authorization' => 'Bearer '.($token ?? $this->token)]); }

    private function send(string $uid, int $n, ?string $body = null, ?string $note = null, ?string $token = null)
    {
        return $this->call('POST', "/api/v1/desktop/help/$uid/picture?n=$n".($note ? "&note=$note" : ''), [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->token), 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], $note ? '' : ($body ?? $this->pic));
    }

    private function asStaff(?User $u = null, bool $code = true): self
    {
        $u ??= $this->staff; $this->actingAs($u);
        return $code ? $this->withSession(['ra_mfa_passed' => $u->id]) : $this;
    }

    private function asShop(?User $u = null): self { $u ??= $this->owner; $this->actingAs($u); return $this->withSession(['ra_mfa_passed' => $u->id]); }

    private function ask(): string
    {
        $this->asShop()->post("/pos/this-computer/$this->pc/help")->assertRedirect("/pos/this-computer/$this->pc")->assertSessionHasNoErrors();
        return DB::table('ra_computer_helps')->where('open_device_id', $this->pc)->value('uid');
    }

    /** Asked and offered, with the viewer's own browser secret. @return array{0: string, 1: string} */
    private function offered(): array
    {
        $uid = $this->ask();
        $this->asStaff()->post("/admin/computer-help/$uid/offer")->assertRedirect("/admin/computer-help/$uid");
        return [$uid, session('ra_help.'.$uid)];
    }

    private function proof(string $uid, ?User $u = null): string { return $this->asShop($u)->getJson("/pos/this-computer/$this->pc/help/$uid/who")->assertOk()->json('proof'); }

    private function live(string $what = 'window'): array
    {
        [$uid, $key] = $this->offered();
        $this->app_('POST', "help/$uid/allow", ['proof' => $this->proof($uid), 'what' => $what])->assertOk()->assertJsonPath('seconds', 1800);
        $this->send($uid, 1)->assertOk()->assertJsonPath('state', 'live');
        return [$uid, $key];
    }

    /** What the viewer's page is given. @return array{0: array, 1: string} */
    private function look(string $uid, string $key, ?User $u = null): array
    {
        $r = $this->asStaff($u)->withSession(['ra_help.'.$uid => $key])->get("/admin/computer-help/$uid/picture")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $n = unpack('N', $r->getContent())[1];
        return [json_decode(substr($r->getContent(), 4, $n), true), substr($r->getContent(), 4 + $n)];
    }

    private function assertOver(string $uid, string $why, string $key): void
    {
        $this->assertSame('ended', $this->row($uid)->status); $this->assertSame($why, $this->row($uid)->end_why);
        $this->assertNull(Pictures::head($uid)); $this->assertNull($this->row($uid)->viewer_key);
        [$s, $p] = $this->look($uid, $key);
        $this->assertSame(['ended', ''], [$s['state'], $p]); $this->assertArrayNotHasKey('key', $s);
        $this->send($uid, 99)->assertStatus(410); $this->assertNull(Pictures::head($uid));
    }

    public function test_the_whole_way_from_asking_to_the_end(): void
    {
        $t = DB::table('ra_support_tickets')->insertGetId(['ra_shop_id' => $this->shop->id, 'created_by' => $this->owner->id, 'subject' => 'Receipts come out blank', 'priority' => 'normal', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $this->asShop()->get("/pos/this-computer/$this->pc")->assertOk()->assertSee('Receipts come out blank')->assertSee('Ask for help');
        $this->post("/pos/this-computer/$this->pc/help", ['ticket' => $t])->assertSessionHasNoErrors();
        $uid = DB::table('ra_computer_helps')->value('uid');
        $this->app_('GET', 'computer')->assertJsonPath('help.may', true)->assertJsonPath('help_request.state', 'asked')->assertJsonPath('help_request.name', null);
        $this->asStaff()->get('/admin/computer-help')->assertOk()->assertSee('Shop one')->assertSee('Counter 1')->assertSee('Receipts come out blank')->assertSee('Offer to help');
        $this->post("/admin/computer-help/$uid/offer")->assertRedirect("/admin/computer-help/$uid"); $key = session('ra_help.'.$uid);
        $this->app_('GET', 'computer')->assertJsonPath('help_request.state', 'offered')->assertJsonPath('help_request.name', 'Sam Helper');
        [$s, $p] = $this->look($uid, $key); $this->assertSame('offered', $s['state']); $this->assertArrayNotHasKey('key', $s); $this->assertSame('', $p);
        $given = $this->app_('POST', "help/$uid/allow", ['proof' => $this->proof($uid), 'what' => 'screen'])->assertOk()->json('key');
        $this->send($uid, 1)->assertOk();
        [$s, $p] = $this->look($uid, $key);
        $this->assertSame($this->pic, $p); $this->assertSame([$given, 1, null, 'Owner one'], [$s['key'], $s['seq'], $s['note'], $s['by']]);
        $this->asStaff()->withSession(['ra_help.'.$uid => $key])->get("/admin/computer-help/$uid")->assertOk()->assertSee('Shop one')->assertSee('Counter 1')->assertSee('Owner one')->assertSee('End session')->assertSee('Time left');
        $this->asShop()->get("/pos/this-computer/$this->pc")->assertSee('Sam Helper from Repair Access can see this screen')->assertSee('Stop sharing');
        $this->get('/pos/devices')->assertOk()->assertSee('can see the screen of Counter 1'); // on the POS pages too
        $this->asStaff()->post("/admin/computer-help/$uid/end")->assertRedirect('/admin/computer-help');
        $this->assertOver($uid, 'stopped_staff', $key);
        $words = DB::table('ra_computer_log')->where('part', 'help')->orderBy('id')->get(['words', 'who'])->map(fn ($l) => $l->who.': '.$l->words)->all();
        $this->assertSame(['Owner one: Asked for screen help.', 'Sam Helper: Sam Helper at Repair Access offered to help.', 'Owner one: Allowed Sam Helper to see the whole screen. See only, 30 minutes at most.', 'Sam Helper: Screen help ended: repair Access ended it.'], $words);
    }

    public function test_the_app_tells_its_version_whenever_it_asks(): void
    {
        foreach (['0.2.0' => '0.2.0', '0.3.1' => '0.3.1', 'x' => '0.3.1', '' => '0.3.1'] as $told => $kept) {
            $this->app_('GET', 'computer?version='.$told)->assertOk();
            $this->assertSame($kept, Computers::rules($this->device())->app_version);
        }
    }

    public function test_switched_off_is_not_found_even_for_a_malformed_call_and_the_memory_is_still_cleared(): void
    {
        [$uid] = $this->live(); config(['ra_computer.shops' => '0']);
        foreach (['allow', 'picture', 'end'] as $call) $this->app_('POST', "help/$uid/$call", [])->assertNotFound();
        $this->artisan('ra:screen-help-tidy')->assertOk();
        $this->assertNull(Pictures::head($uid)); $this->assertSame('ended', $this->row($uid)->status);
    }

    public function test_dont_allow_and_no_answer(): void
    {
        [$uid, $key] = $this->offered();
        $this->app_('POST', "help/$uid/end", ['why' => 'refused', 'proof' => $this->proof($uid)])->assertOk();
        $this->assertOver($uid, 'refused', $key); $this->assertSame($this->owner->id, (int) $this->row($uid)->ended_by);
        $this->app_('GET', 'computer')->assertJsonPath('help_request', null);
        [$two, $key] = $this->offered(); $this->assertNotSame($uid, $two); $proof = $this->proof($two);
        $this->travel(121)->seconds();
        $this->app_('POST', "help/$two/allow", ['proof' => $proof, 'what' => 'window'])->assertForbidden(); // too late, and the proof has gone too
        $this->assertOver($two, 'no_answer', $key);
        DB::table('ra_devices')->update(['last_seen_at' => now()]);
        $three = $this->ask(); $this->travel(16)->minutes(); // nobody picked it up
        $this->asStaff()->post("/admin/computer-help/$three/offer")->assertRedirect('/admin/computer-help')->assertSessionHasErrors('help');
        $this->assertSame('no_answer', $this->row($three)->end_why);
    }

    public function test_staff_cannot_start_it_and_nobody_can_be_reached_when_the_app_is_closed(): void
    {
        $this->asStaff()->post("/pos/this-computer/$this->pc/help")->assertForbidden();
        $this->asStaff()->post('/admin/computer-help/3f0c4d3e-1111-4222-8333-444455556666/offer')->assertNotFound();
        DB::table('ra_devices')->where('id', $this->pc)->update(['last_seen_at' => now()->subMinutes(4)]);
        $this->asShop()->post("/pos/this-computer/$this->pc/help")->assertSessionHasErrors('help');
        DB::table('ra_devices')->where('id', $this->pc)->update(['last_seen_at' => now()]); Computers::write($this->device(), ['app_version' => '0.2.0']);
        $this->post("/pos/this-computer/$this->pc/help")->assertSessionHasErrors('help');
        Computers::write($this->device(), ['app_version' => '0.3.0', 'help_on' => false]);
        $this->post("/pos/this-computer/$this->pc/help")->assertSessionHasErrors('help');
        config(['ra_computer.pictures' => storage_path('framework')]); // a real disk
        Computers::write($this->device(), ['help_on' => true]); $this->post("/pos/this-computer/$this->pc/help")->assertSessionHasErrors('help');
        $this->assertSame(0, DB::table('ra_computer_helps')->count());
        // Somebody from Repair Access inside the shop's POS on a support visit is not the shop.
        config(['ra_computer.pictures' => '/dev/shm']); $visit = $this->person($this->shop, 'owner', 'visit'); $visit->ra_support_grant_id = 5;
        $this->assertFalse(ScreenHelp::mayAllow($visit, $this->device()));
        try { ScreenHelp::ask($visit, $this->device(), 'page'); $this->fail(); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
    }

    public function test_only_the_owner_or_a_manager_allows_and_only_from_the_computer(): void
    {
        $cashier = $this->person($this->shop, 'cashier', 'c', $this->branch); $manager = $this->person($this->shop, 'manager', 'm', $this->branch); $away = $this->person($this->shop, 'manager', 'away');
        [$uid] = $this->offered(); $allow = fn (string $proof, ?string $token = null) => $this->app_('POST', "help/$uid/allow", ['proof' => $proof, 'what' => 'window'], $token);
        $r = $this->asShop($cashier)->getJson("/pos/this-computer/$this->pc/help/$uid/who")->assertOk()->assertJsonPath('may', false);
        $allow($r->json('proof'))->assertForbidden(); $this->assertSame('offered', $this->row($uid)->status);
        $this->asShop($away)->getJson("/pos/this-computer/$this->pc/help/$uid/who")->assertForbidden();
        $allow(str_repeat('a', 48))->assertForbidden();
        $this->asShop()->postJson("/api/v1/desktop/help/$uid/allow", ['proof' => $p = $this->proof($uid), 'what' => 'window'])->assertUnauthorized(); // the POS sign-in alone is not enough
        $allow($this->proof($uid, $manager))->assertOk(); $this->assertSame($manager->id, (int) $this->row($uid)->allowed_by);
        $allow($p)->assertStatus(409); // an old proof, and it is already running
    }

    public function test_another_shop_gets_nothing(): void
    {
        [$shop2, $branch2, $owner2] = $this->shop('two'); [$pc2, $token2] = $this->till($shop2, $branch2); Computers::write($this->device($pc2), ['help_on' => true, 'app_version' => '0.3.0']);
        [$uid, $key] = $this->offered();
        $proof = $this->asShop()->getJson("/pos/this-computer/$this->pc/help/$uid/who")->json('proof');
        $this->app_('POST', "help/$uid/allow", ['proof' => $proof, 'what' => 'window'], $token2)->assertNotFound();
        $this->asShop($owner2)->getJson("/pos/this-computer/$this->pc/help/$uid/who")->assertNotFound(); $this->getJson("/pos/this-computer/$pc2/help/$uid/who")->assertNotFound();
        $this->getJson("/pos/this-computer/$this->pc/help")->assertNotFound(); $this->post("/pos/this-computer/$this->pc/help")->assertNotFound(); $this->post("/pos/this-computer/$this->pc/help/switch", ['on' => 0])->assertNotFound();
        $this->app_('POST', "help/$uid/allow", ['proof' => $this->proof($uid), 'what' => 'window'])->assertOk();
        $this->send($uid, 1, token: $token2)->assertNotFound(); $this->app_('POST', "help/$uid/end", ['why' => 'time_up'], $token2)->assertNotFound();
        $this->assertSame('live', $this->row($uid)->status);
        foreach ([$owner2, $this->owner] as $u) { $this->asShop($u)->withSession(['ra_help.'.$uid => $key])->get("/admin/computer-help/$uid/picture")->assertForbidden(); $this->get('/admin/computer-help')->assertForbidden(); }
        $this->app_('GET', 'computer', [], $token2)->assertJsonPath('help_request', null);
        $this->post("/pos/this-computer/$pc2/help", ['ticket' => 999]);
    }

    public function test_one_viewer_in_one_browser_and_an_old_link_is_no_use(): void
    {
        $second = $this->helper('Pat Second'); config(['ra_computer.helpers' => $this->staff->id.','.$second->id]);
        [$uid, $key] = $this->live();
        $this->asStaff($second)->post("/admin/computer-help/$uid/offer")->assertSessionHasErrors('help');
        $this->asStaff($second)->withSession(['ra_help.'.$uid => $key]); $this->get("/admin/computer-help/$uid")->assertForbidden(); $this->get("/admin/computer-help/$uid/picture")->assertForbidden(); $this->post("/admin/computer-help/$uid/end")->assertForbidden();
        $this->flushSession(); $this->asStaff(); $this->get("/admin/computer-help/$uid")->assertForbidden(); $this->get("/admin/computer-help/$uid/picture")->assertForbidden(); // the same person in another browser
        $this->assertSame($this->pic, $this->look($uid, $key)[1]);
        $this->asShop()->post("/pos/this-computer/$this->pc/stop"); $this->assertOver($uid, 'stopped_shop', $key);
        $this->asStaff()->withSession(['ra_help.'.$uid => $key])->get("/admin/computer-help/$uid")->assertRedirect('/admin/computer-help');
        $this->post("/admin/computer-help/$uid/offer")->assertSessionHasErrors('help');
        $this->asShop()->getJson("/pos/this-computer/$this->pc/help/$uid/who")->assertNotFound();
        $this->app_('POST', "help/$uid/allow", ['proof' => str_repeat('b', 48), 'what' => 'window'])->assertForbidden(); $this->assertSame('ended', $this->row($uid)->status);
    }

    public function test_only_named_staff_with_a_code_in_this_sign_in(): void
    {
        $uid = $this->ask(); $other = $this->helper('Not Named'); $bare = $this->helper('No Phone', false);
        $this->asStaff($other)->get('/admin/computer-help')->assertForbidden(); $this->post("/admin/computer-help/$uid/offer")->assertForbidden();
        config(['ra_computer.helpers' => $this->staff->id.','.$bare->id]);
        foreach ([true, false] as $enforced) { // the rule stays when two-step is switched off for everybody
            config(['ra_identity.mfa_enforce' => $enforced]);
            $this->flushSession(); $this->asStaff(null, false)->get('/admin/computer-help')->assertRedirect(route('ra.mfa.challenge'));
            $this->flushSession(); $this->asStaff($bare, false)->get('/admin/computer-help')->assertRedirect(route('ra.mfa.setup'));
            $this->flushSession(); $this->assertContains($this->asStaff(null, false)->post("/admin/computer-help/$uid/offer")->getStatusCode(), [302, 403]); $this->assertSame('asked', $this->row($uid)->status);
        }
        $this->asStaff()->withSession([RaSignInMemory::SESSION_TRUSTED => $this->staff->id])->get('/admin/computer-help')->assertRedirect(route('ra.mfa.challenge')); // a trusted device is not a code
        $this->flushSession(); $this->asStaff()->get('/admin/computer-help')->assertOk()->assertSee('Two-step sign-in is switched off for staff');
        // Taken off the list while helping: over at once.
        $this->post("/admin/computer-help/$uid/offer"); $this->app_('POST', "help/$uid/allow", ['proof' => $this->proof($uid), 'what' => 'window'])->assertOk();
        config(['ra_computer.helpers' => '0']); $this->send($uid, 1)->assertStatus(410); $this->assertSame('viewer_left', $this->row($uid)->end_why);
    }

    public function test_every_stop_ends_it_and_the_picture_goes(): void
    {
        $admin = $this->staff;
        $ways = [
            'stopped_shop' => fn () => $this->asShop()->post("/pos/this-computer/$this->pc/stop")->assertRedirect(),
            'stopped_eva' => function () { $this->eva(); $this->asShop()->postJson('/pos/computer-help/eva', ['do' => 'stop', 'computer' => $this->pc])->assertOk(); },
            'app_closed' => fn ($uid) => $this->app_('POST', "help/$uid/end", ['why' => 'app_closed'])->assertOk(),
            'switched_off' => fn () => $this->asShop()->post("/pos/this-computer/$this->pc/help/switch", ['on' => 0])->assertRedirect(),
            'stopped_all' => fn () => $this->asStaff($admin)->post('/admin/computers', ['do' => 'stop'])->assertRedirect(),
        ];
        foreach ($ways as $why => $do) {
            [$uid, $key] = $this->live(); $this->assertNotNull(Pictures::head($uid)); $stops = $this->app_('GET', 'computer')->json('stops');
            $do($uid);
            $this->assertOver($uid, $why, $key);
            if (in_array($why, ['stopped_shop', 'stopped_eva', 'stopped_all'], true)) $this->assertGreaterThan($stops, $this->app_('GET', 'computer')->json('stops')); // the app hears it too
            Computers::write($this->device(), ['help_on' => true]); DB::table('ra_computer_master')->update(['stopped' => false]);
        }
        // Shut down: the same call the header button makes.
        [$uid, $key] = $this->live();
        app(RaPrivacyLock::class)->close($this->owner, false, null);
        $this->assertSame('shut_down', $this->row($uid)->end_why); $this->assertNull(Pictures::head($uid)); $this->send($uid, 5)->assertStatus(423);
        [$s, $p] = $this->look($uid, $key); $this->assertSame(['ended', ''], [$s['state'], $p]);
    }

    public function test_a_removed_till_ends_it(): void
    {
        [$uid, $key] = $this->live();
        DB::table('ra_devices')->where('id', $this->pc)->update(['status' => 'revoked']);
        [$s, $p] = $this->look($uid, $key); $this->assertSame(['ended', ''], [$s['state'], $p]); $this->assertNull(Pictures::head($uid)); $this->send($uid, 5)->assertUnauthorized();
    }

    public function test_time_up_the_internet_cut_and_the_viewer_gone(): void
    {
        [$uid, $key] = $this->live();
        for ($m = 1; $m < 30; $m++) { $this->travel(60)->seconds(); Pictures::put($uid, $m * 10, 'x', null); Pictures::look($uid); }
        // Kept alive in memory by hand above; the clock is what ends it. Each step was a gap for the app, so it is set just before.
        $this->travel(59)->seconds(); Pictures::put($uid, 500, $this->pic, null); $this->assertSame($this->pic, $this->look($uid, $key)[1]);
        $this->travel(2)->seconds(); $this->look($uid, $key); $this->assertOver($uid, 'time_up', $key);
        DB::table('ra_devices')->update(['last_seen_at' => now()]);
        [$uid, $key] = $this->live(); $this->travel(6)->seconds();
        [$s, $p] = $this->look($uid, $key); $this->assertSame(['live', 'late', ''], [$s['state'], $s['note'], $p]); // six seconds old: not shown
        $this->travel(15)->seconds(); $this->look($uid, $key); $this->assertOver($uid, 'lost', $key);
        [$uid, $key] = $this->live();
        for ($i = 1; $i <= 13; $i++) { $this->travel(10)->seconds(); $r = $this->send($uid, 1 + $i); } // the app goes on, nobody is looking
        $r->assertStatus(410); $this->assertSame('viewer_left', $this->row($uid)->end_why);
        [$uid] = $this->live(); $this->travel(25)->seconds(); $this->artisan('ra:screen-help-tidy')->assertSuccessful(); $this->assertSame('lost', $this->row($uid)->end_why); // with nobody asking at all
    }

    public function test_pause_and_private_pages_show_no_picture(): void
    {
        [$uid, $key] = $this->live();
        foreach (['paused', 'private', 'none'] as $k => $note) {
            $this->send($uid, 10 * $k + 5, note: $note)->assertOk();
            [$s, $p] = $this->look($uid, $key); $this->assertSame([$note, ''], [$s['note'], $p]);
            $this->send($uid, 10 * $k + 4)->assertOk(); $this->assertSame('', $this->look($uid, $key)[1]); // sent before the pause, arrived after it
            if ($note === 'paused') { $this->assertSame(1, (int) $this->row($uid)->paused); $this->asShop()->get("/pos/this-computer/$this->pc")->assertSee('Paused'); }
            $this->send($uid, 10 * $k + 6)->assertOk(); $this->assertSame($this->pic, $this->look($uid, $key)[1]);
        }
        $this->assertSame(['Paused. No picture is sent.', 'Carried on after a pause.'], DB::table('ra_computer_log')->where('words', 'like', '%pause%')->orWhere('words', 'like', 'Paused%')->orderBy('id')->pluck('words')->all());
    }

    public function test_pictures_never_reach_the_database_the_cache_a_log_or_a_disk(): void
    {
        config(['cache.default' => 'database', 'session.driver' => 'database']);
        [$uid, $key] = $this->live(); $this->send($uid, 2); $this->look($uid, $key); $given = Pictures::head($uid)['key'];
        foreach (DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false) as $t) {
            $all = serialize(DB::table($t)->get()->all());
            $this->assertStringNotContainsString('PICTURE-BYTES', $all, $t); $this->assertStringNotContainsString($given, $all, $t);
        }
        $this->assertStringStartsWith('/dev/shm/ra-help-', Pictures::folder()); $this->assertSame(0700, fileperms(Pictures::folder()) & 0777);
        foreach (glob(storage_path('logs').'/*') ?: [] as $f) $this->assertStringNotContainsString('PICTURE-BYTES', (string) file_get_contents($f));
        $this->send($uid, 3, str_repeat('x', 700001))->assertStatus(413);
        $this->asShop()->post("/pos/this-computer/$this->pc/stop"); $this->assertOver($uid, 'stopped_shop', $key);
        // One left behind by a server that stopped half way.
        $file = Pictures::folder().'/left-behind'; file_put_contents($file, 'x'); touch($file, time() - 60); $this->artisan('ra:screen-help-tidy'); $this->assertFileDoesNotExist($file);
        config(['ra_computer.pictures' => base_path('storage')]); $this->assertNull(Pictures::folder());
    }

    public function test_switched_off_is_not_found_everywhere(): void
    {
        [$uid, $key] = $this->live();
        foreach ([['ra_computer.shops' => '0'], ['ra_computer.shops' => 'all', 'ra_computer.ready.help' => false]] as $off) {
            config($off);
            $this->asStaff()->withSession(['ra_help.'.$uid => $key]); foreach (['', "/$uid", "/$uid/picture"] as $at) $this->get('/admin/computer-help'.$at)->assertNotFound();
            $this->post("/admin/computer-help/$uid/offer")->assertNotFound(); $this->post("/admin/computer-help/$uid/end")->assertNotFound();
            $this->asShop(); $this->get("/pos/this-computer/$this->pc/help")->assertNotFound(); $this->post("/pos/this-computer/$this->pc/help")->assertNotFound(); $this->get("/pos/this-computer/$this->pc/help/$uid/who")->assertNotFound(); $this->postJson('/pos/computer-help/eva', ['do' => 'ask'])->assertNotFound();
            $this->app_('POST', "help/$uid/allow", ['proof' => str_repeat('a', 48), 'what' => 'window'])->assertNotFound(); $this->send($uid, 9)->assertNotFound(); $this->app_('POST', "help/$uid/end", ['why' => 'refused'])->assertNotFound();
        }
        config(['ra_computer.shops' => '0', 'ra_computer.ready.help' => true]); $this->app_('GET', 'computer')->assertNotFound();
    }

    private function eva(): void
    {
        config(['ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_support_chat.enabled' => true, 'ra_agent_pro.voice_shops' => 'all', 'ra_agent_chat.shops' => 'all', 'ra_eva_hands.shops' => 'all']);
        $this->assertTrue(ScreenHelp::forEva($this->owner));
    }

    public function test_eva_asks_and_stops_but_never_allows_or_sees(): void
    {
        $this->asShop()->postJson('/pos/computer-help/eva', ['do' => 'ask'])->assertNotFound(); // no Eva in this shop
        $this->eva();
        $this->postJson('/pos/computer-help/eva', ['do' => 'ask', 'computer' => $this->pc])->assertOk(); $h = DB::table('ra_computer_helps')->first(); $this->assertSame(['asked', 'eva'], [$h->status, $h->via]);
        $this->postJson('/pos/computer-help/eva', ['do' => 'allow'])->assertStatus(422);
        $this->asStaff()->post("/admin/computer-help/$h->uid/offer"); $proof = $this->proof($h->uid);
        $this->postJson('/pos/computer-help/eva', ['do' => 'allow', 'computer' => $this->pc, 'proof' => $proof])->assertStatus(422); $this->assertSame('offered', $this->row($h->uid)->status);
        $this->postJson('/pos/computer-help/eva', ['do' => 'stop'])->assertOk(); $this->assertSame('stopped_eva', $this->row($h->uid)->end_why); // the only open computer, without its number
        [, , $two] = $this->shop('two'); $this->asShop($two)->postJson('/pos/computer-help/eva', ['do' => 'ask', 'computer' => $this->pc])->assertStatus(422);
        $setup = json_encode(EvaVoice::setup($this->owner, 'x', 'live')); $this->assertStringContainsString('screen_help', $setup); $this->assertStringContainsString('You can never allow it', $setup);
        $rules = EvaHands::browser($this->owner); $hit = fn (string $list, string $path) => (bool) array_filter($rules[$list], fn ($p) => preg_match('#^(?:'.$p.')$#', $path));
        $this->assertTrue($hit('routine', '/pos/this-computer/7/help')); $this->assertTrue($hit('handsOff', '/pos/this-computer/7/help/switch')); $this->assertFalse($hit('routine', '/pos/this-computer/7/help/switch'));
        config(['ra_computer.shops' => '0']); $this->assertStringNotContainsString('screen_help', json_encode(EvaVoice::setup($this->owner, 'x', 'live')));
    }

    /** The app keeps its own list of pages it never shows. Every sign-in, code and card page of the POS must be on it. */
    public function test_the_app_hides_every_sign_in_code_and_card_page(): void
    {
        $file = base_path('../desktop/src/private-pages.json'); if (!is_file($file)) $this->markTestSkipped('the app is not beside the POS here');
        $list = json_decode(file_get_contents($file), true); $hidden = fn (string $p) => (bool) array_filter($list, fn ($x) => preg_match('#'.$x.'#i', $p));
        foreach (['ra.login', 'ra.mfa.*', 'ra.password.*', 'ra.logins*', 'ra.lock*', 'ra.till-care.pin', 'ra.till_pin.*', 'ra.shutdown*', 'ra.reopen', 'ra.close_or_reopen', 'ra.privacy_lock', 'ra.stripe.settings', 'ra.paypal', 'ra.pay-later', 'ra.terminals', 'ra.integrations', 'ra.billing*', 'ra.direct-debit', 'ra.account.*'] as $name) {
            $n = 0;
            foreach (app('router')->getRoutes() as $r) if (in_array('GET', $r->methods(), true) && \Illuminate\Support\Str::is($name, (string) $r->getName()) && !str_starts_with($r->uri(), 'api/')) {
                $n++; $this->assertTrue($hidden('/'.preg_replace('/\{[^}]+\}/', '1', $r->uri())), $r->getName().' '.$r->uri());
            }
            $this->assertGreaterThan(0, $n, $name);
        }
        foreach (['/pos', '/pos/repairs/12', '/pos/products', '/pos/this-computer/3', '/pos/devices', '/pos/checkout'] as $p) $this->assertFalse($hidden($p), $p);
    }

    public function test_a_password_is_not_shown_while_somebody_may_be_looking(): void
    {
        $this->assertFalse(\App\Services\Logins\Logins::watched($this->owner)); $this->offered(); $this->assertTrue(\App\Services\Logins\Logins::watched($this->owner));
    }
}
