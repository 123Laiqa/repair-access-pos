<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{EvaReminders, EvaVoice};
use App\Services\Spt\RaSptDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Http};
use Tests\TestCase;

/** Eva's reminders and alerts (owner, 26 Dec 2026): own reminders, what waits in a shop's dashboard, and the on/off switches. */
class RaEvaRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $test; private User $other; private User $mate;
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-28 13:00:00'); // a Monday, UK winter time
        $this->test = $this->person('test'); $this->other = $this->person('other'); $this->mate = $this->person('mate', 'manager', (int) $this->test->ra_shop_id);
        $all = $this->test->ra_shop_id.','.$this->other->ra_shop_id;
        config(['ra_spt.enabled' => true, 'ra_spt.writes_enabled' => true, 'ra_spt.shop_ids' => [], 'ra_spt.sample_shop_ids' => [(string) $this->test->ra_shop_id], 'ra_notification_panel.enabled' => true,
            'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all, 'ra_eva_reminders.shops' => $all]);
    }

    private function person(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Sample $n", 'slug' => "rem-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function say(User $u, array $d) { return $this->actingAs($u)->postJson('/pos/eva/reminders', $d); }
    private function alerts(User $u, string $kind = '%') { return DB::table('ra_user_notifications')->where('user_id', $u->id)->where('kind', 'like', "eva-$kind"); }

    public function test_marketplace_advice_is_owner_and_shop_specific_and_off_by_default(): void
    {
        $path = '/pos/eva/alerts';
        $post = "$path/marketplace";
        $shop = $this->test->ra_shop_id;
        $on = ['shop' => $shop, 'action' => 'on'];
        $this->assertSame('0', config('ra_eva_reminders.marketplace_shops'));
        $this->actingAs($this->test)->get($path)->assertOk()->assertDontSee('Marketplace opportunities');
        $this->post($post, $on)->assertNotFound();
        config(['ra_eva_reminders.marketplace_shops' => (string) $shop]);
        $this->actingAs($this->other)->get($path)->assertDontSee('Marketplace opportunities');
        $this->post($post, ['shop' => $this->other->ra_shop_id, 'action' => 'on'])->assertNotFound();
        $this->actingAs($this->mate)->post($post, $on)->assertNotFound();
        $this->actingAs($this->test)->get($path)->assertSee('Turn on marketplace tips')->assertDontSee('Would one item');
        $this->postJson($path, ['topics' => ['marketplace' => true]])->assertOk();
        $this->assertDatabaseCount('ra_eva_marketplace_advice', 0);
        $this->post($post, $on)->assertRedirect($path);
        config(['ra_eva_reminders.marketplace_shops' => $shop.','.$this->other->ra_shop_id]);
        $this->travel(31)->days();
        $this->actingAs($this->other)->get($path)->assertSee('Turn on marketplace tips')->assertDontSee('Would one item');
        $this->post($post, ['action' => 'off', 'shop' => $shop])->assertNotFound();
        $this->test->ra_role = 'manager';
        $this->actingAs($this->test)->get($path)->assertDontSee('Marketplace opportunities');
        $this->test->ra_role = 'owner';
        $this->test->ra_shop_id = $this->other->ra_shop_id;
        $this->actingAs($this->test)->get($path)->assertSee('Turn on marketplace tips')->assertDontSee('Would one item');
        $this->assertDatabaseCount('ra_eva_marketplace_advice', 1);
    }

    public function test_marketplace_cadence_dismissal_master_switch_and_opt_out(): void
    {
        $path = '/pos/eva/alerts';
        $shop = $this->test->ra_shop_id;
        config(['ra_eva_reminders.marketplace_shops' => (string) $shop]);
        $this->actingAs($this->test);
        config(['ra_spt.sample_shop_ids' => []]); // Isolate from unrelated dashboard alerts.
        $change = fn ($action) => $this->post("$path/marketplace", ['shop' => $shop, 'action' => $action])->assertRedirect($path);
        $change('on');
        $this->travel(29)->days();
        $change('on');
        $this->assertDatabaseCount('ra_eva_marketplace_advice', 1);
        $this->get($path)->assertSee('Turn off marketplace tips')->assertDontSee('Would one item');
        $this->travel(1)->day();
        $this->artisan('ra:eva-reminders')->assertSuccessful();
        $this->getJson("$path/new")->assertJsonCount(0, 'alerts');
        $this->assertSame([], EvaReminders::pushes(now()->subDay()));
        $this->postJson($path, ['alerts' => false])->assertOk();
        $this->get($path)->assertDontSee('Would one item')->assertSee('Tips are paused')->assertSee('Turn off marketplace tips');
        $this->postJson($path, ['alerts' => true])->assertOk();
        $page = $this->get($path)->assertOk()->assertSee('Profit is never guaranteed')->assertSee('approved wholesale supplier')
            ->assertSee('Never buy from a retailer')->assertSee('Back Market')->assertSee('Etsy')->assertDontSee('guaranteed profit');
        $this->assertSame(1, substr_count($page->getContent(), 'Would one item'));
        $change('dismiss');
        $this->travel(29)->days();
        $change('dismiss');
        $this->get($path)->assertDontSee('Would one item');
        $this->travel(1)->day();
        $this->get($path)->assertSee('Would one item');
        $change('off');
        $change('dismiss');
        $this->travel(90)->days();
        $this->get($path)->assertSee('Turn on marketplace tips')->assertDontSee('Would one item');
        $this->assertDatabaseCount('ra_eva_marketplace_advice', 0);
        Http::assertNothingSent();
    }


    public function test_off_by_default_and_absent_everywhere(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_eva_reminders.php'))['shops']);
        config(['ra_eva_reminders.shops' => '0']);
        $this->actingAs($this->test)->get('/pos/eva/alerts')->assertNotFound();
        $this->say($this->test, ['do' => 'list'])->assertNotFound();
        $this->actingAs($this->test)->get('/pos')->assertDontSee('ra-eva-alerts.js')->assertDontSee('Reminders and alerts');
        $setup = json_encode(EvaVoice::setup($this->test, 'x', 'live'));
        $this->assertStringNotContainsString('"reminders"', $setup); $this->assertStringNotContainsString('Reminders and what is waiting', $setup);
        $this->assertSame(0, EvaReminders::run(true));
    }

    public function test_a_reminder_is_kept_in_uk_time_told_once_and_belongs_to_one_person(): void
    {
        $id = $this->say($this->test, ['do' => 'add', 'what' => 'Call the supplier', 'time' => '16:00'])->assertOk()->assertJsonPath('reminder.when', 'Today at 4:00 PM')->json('reminder.id');
        // A time that has gone today means tomorrow; "in 20 minutes" works too.
        $this->say($this->test, ['do' => 'add', 'what' => 'Open the post', 'time' => '09:30'])->assertJsonPath('reminder.when', 'Tomorrow at 9:30 AM');
        $soon = $this->say($this->test, ['do' => 'add', 'what' => 'Check the oven', 'minutes' => 20])->json('reminder.id');
        // Summer time: 9 AM in July is 8 AM UTC.
        $this->say($this->test, ['do' => 'add', 'what' => 'Service day', 'date' => '2027-07-05', 'time' => '09:00'])->assertOk(); $this->assertDatabaseHas('ra_eva_reminders', ['what' => 'Service day', 'due_at' => '2027-07-05 08:00:00']);
        foreach ([['what' => 'x', 'time' => '16:00'], ['what' => 'No time'], ['what' => 'Gone', 'date' => '2026-12-27', 'time' => '10:00'], ['time' => '10:00'], ['what' => 'Bad', 'time' => '25:00'], ['what' => 'Far', 'date' => '2030-01-01', 'time' => '10:00']] as $bad) $this->say($this->test, ['do' => 'add'] + $bad)->assertUnprocessable();

        $this->assertSame(0, EvaReminders::run(false)); $this->travel(21)->minutes();
        $this->assertSame(1, EvaReminders::run(false)); $this->assertSame(0, EvaReminders::run(false));
        $this->assertSame([0, 0], [$this->alerts($this->mate)->count(), $this->alerts($this->other)->count()]);
        $new = $this->actingAs($this->test)->getJson('/pos/eva/alerts/new?after=0')->assertOk()->assertJsonPath('sound', true)->assertJsonCount(1, 'alerts')->assertJsonPath('alerts.0.body', 'Check the oven')->assertJsonPath('alerts.0.reminder', $soon);
        $this->getJson('/pos/eva/alerts/new?after='.$new->json('last'))->assertJsonCount(0, 'alerts');
        foreach (['done', 'later', 'stop'] as $do) $this->say($this->mate, ['do' => $do, 'id' => $soon])->assertNotFound();
        $this->actingAs($this->mate)->get('/pos/eva/alerts')->assertOk()->assertDontSee('Check the oven');
        // Later: told again in an hour. Done: gone, and out of the bell.
        $this->say($this->test, ['do' => 'later', 'id' => $soon])->assertOk(); $this->assertSame(0, $this->alerts($this->test)->whereNull('read_at')->count());
        $this->travel(61)->minutes(); $this->assertSame(1, EvaReminders::run(false));
        $this->say($this->test, ['do' => 'done', 'id' => $soon])->assertOk(); $this->say($this->test, ['do' => 'done', 'id' => $soon])->assertNotFound();
        $this->actingAs($this->test)->get('/pos/eva/alerts')->assertOk()->assertSee('Call the supplier')->assertDontSee('Check the oven');
    }

    public function test_a_repeating_reminder_comes_back_at_the_same_uk_time_until_stopped(): void
    {
        $this->travelTo('2027-03-26 08:00:00');
        $id = $this->say($this->test, ['do' => 'add', 'what' => 'Count the till', 'time' => '09:00', 'every' => 'day'])->json('reminder.id');
        $this->travelTo('2027-03-27 12:00:00'); // the clocks go forward that night
        $this->assertSame(1, EvaReminders::run(false)); $this->say($this->test, ['do' => 'done', 'id' => $id])->assertOk();
        $this->assertDatabaseHas('ra_eva_reminders', ['id' => $id, 'due_at' => '2027-03-28 08:00:00', 'done_at' => null, 'told_at' => null]);
        $this->say($this->test, ['do' => 'stop', 'id' => $id])->assertOk(); $this->travel(3)->days(); $this->assertSame(0, EvaReminders::run(false));
    }

    public function test_what_waits_in_the_dashboard_is_told_once_by_number_only(): void
    {
        $this->assertSame(8, EvaReminders::run(true)); // shops, a device, orders and a message, each to the owner and the manager
        $this->assertSame(0, $this->alerts($this->other)->count());
        $this->assertSame('3 new shops to approve', $this->alerts($this->test, 'approval')->value('title'));
        $this->assertSame(0, EvaReminders::run(true));
        $w = EvaReminders::waiting($this->test); $this->assertSame('3 shops to approve', $w['approval']['text']); $this->assertSame('1 new device to let in', $w['device']['text']); $this->assertSame([], EvaReminders::waiting($this->other));
        $this->actingAs($this->test)->get('/pos/eva/alerts')->assertSee('3 shops to approve')->assertSee('New devices to let in'); $this->actingAs($this->other)->get('/pos/eva/alerts')->assertDontSee('New devices to let in');

        // Eva hears the numbers and where to open them, never who.
        $said = json_encode(EvaVoice::setup($this->test, 'x', 'live'), JSON_UNESCAPED_SLASHES);
        foreach (['3 shops to approve (page \"Old dashboard: Business Verification\")', 'Monday 28 December 2026, 1:00 PM', '"name":"reminders"'] as $t) $this->assertStringContainsString($t, $said);
        foreach (['Sample Lantern', 'Sample Corner', 'Sample Buyer', 'example.test'] as $t) $this->assertStringNotContainsString($t, $said);
        $this->assertStringContainsString('waiting', EvaReminders::hello($this->test)); $this->assertNull(EvaReminders::hello($this->other));

        // One is approved, so two are left and nobody is told again.
        $row = json_decode(DB::table('ra_eva_waiting')->where('kind', 'approval')->value('ids'))[0]; $list = '';
        $html = $this->actingAs($this->test)->get('/pos/app-management/spt/business-verification')->getContent(); preg_match('/<option value="([a-f0-9]{24})">/', $html, $list);
        $this->post(route('ra.spt.do', ['verify-approve', $row]), ['price_list_id' => $list[1]])->assertSessionHas('spt_ok');
        $this->assertSame(0, EvaReminders::run(true)); $this->assertSame('2 shops to approve', EvaReminders::waiting($this->test)['approval']['text']);
        // Counts that stopped coming are not repeated as if they were true.
        $this->travel(2)->hours(); $this->assertSame([], EvaReminders::waiting($this->test));
        Http::assertNothingSent();
    }

    public function test_a_failed_answer_neither_alerts_nor_wipes_the_count(): void
    {
        config(['ra_spt.shop_ids' => [(string) $this->test->ra_shop_id], 'ra_spt.sample_shop_ids' => [], 'ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_spt.token' => 'synthetic-token', 'ra_spt.cache_seconds' => 0]);
        $a = str_repeat('a', 24); $b = str_repeat('b', 24); $ok = true;
        Http::fake(function ($r) use (&$ok, $a, $b) { if (!$ok) return Http::response('no', 500); return Http::response(['data' => str_contains($r->url(), 'device-login') ? [['_id' => $a, 'status' => 'pending', 'expiresAt' => '2026-12-28T12:00:00Z'], ['_id' => $b, 'status' => 'pending', 'expiresAt' => '2026-12-28T18:00:00Z']] : []]); });
        $this->assertSame(2, EvaReminders::run(true)); $this->assertSame([$b], json_decode(DB::table('ra_eva_waiting')->where('kind', 'device')->value('ids'))); // the first had run out
        $ok = false; $this->assertSame(0, EvaReminders::run(true)); $this->assertSame(1, EvaReminders::waiting($this->test)['device']['count']);
        $ok = true; $this->assertSame(0, EvaReminders::run(true));
    }

    public function test_eva_may_use_these_two_addresses_and_no_other_of_her_own(): void
    {
        $hit = fn (string $list, string $path) => (bool) array_filter(config("ra_eva_hands.$list"), fn ($x) => preg_match('#^'.$x.'$#', $path));
        foreach (['/pos/eva/alerts', '/pos/eva/reminders'] as $p) $this->assertSame([false, true], [$hit('person_only', $p), $hit('routine', $p)], $p);
        foreach (['/pos/eva/start', '/pos/eva/end', '/pos/eva/labels', '/pos/eva/alerts/new'] as $p) $this->assertTrue($hit('person_only', $p), $p);
    }

    public function test_each_person_switches_alerts_kinds_and_sound_for_themselves(): void
    {
        $this->actingAs($this->test)->postJson('/pos/eva/alerts', ['topics' => ['approval' => false, 'made-up' => false]])->assertOk();
        $this->postJson('/pos/eva/alerts', ['sound' => false])->assertOk();
        $this->assertSame(['alerts' => true, 'sound' => false, 'topics' => ['approval' => false]], EvaReminders::choices((int) $this->test->id));
        EvaReminders::run(true); $this->assertSame(0, $this->alerts($this->test, 'approval')->count()); $this->assertSame(1, $this->alerts($this->test, 'device')->count()); $this->assertSame(1, $this->alerts($this->mate, 'approval')->count());
        $this->getJson('/pos/eva/alerts/new')->assertJsonPath('sound', false); $this->assertStringNotContainsString('shops to approve (page', json_encode(EvaVoice::setup($this->test, 'x', 'live')));
        $this->postJson('/pos/eva/alerts', ['alerts' => false])->assertOk(); $this->say($this->test, ['do' => 'add', 'what' => 'Quiet one', 'minutes' => 1]); $this->travel(2)->minutes(); $this->assertSame(0, EvaReminders::run(false));
        $this->postJson('/pos/eva/alerts', ['alerts' => 'maybe'])->assertUnprocessable();
    }
}
