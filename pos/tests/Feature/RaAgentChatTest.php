<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\AgentChat\{RaAgentChat, RaAgentShares};
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** The new Repair Agent chat (owner approved the design, 24 Dec 2026). Google is faked; nothing outside is called. */
class RaAgentChatTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private User $till; private User $other; private int $case; private int $phone; private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->shop = RaShop::create(['name' => 'Chat Test Shop', 'slug' => 'chat-test', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $two = RaShop::create(['name' => 'Next Door', 'slug' => 'next-door', 'contact_email' => 'n@example.test', 'status' => 'approved']);
        $this->a = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Main branch', 'is_active' => true]);
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Leeds', 'is_active' => true]);
        $user = fn ($role, $shop, $n) => User::create(['name' => ucfirst($n), 'email' => "chat-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        [$this->owner, $this->manager, $this->till, $this->other] = [$user('owner', $this->shop->id, 'owner'), $user('manager', $this->shop->id, 'manager'), $user('cashier', $this->shop->id, 'till'), $user('owner', $two->id, 'other')];
        foreach ([$this->manager, $this->till] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['CASE' => 5, 'CABLE' => 41] as $sku => $qty) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => ucfirst(strtolower($sku)).' item', 'price_pence' => 1000, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $id, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
            $sku === 'CASE' ? $this->case = $id : null;
        }
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => (string) $this->shop->id, 'ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false, 'ra_marketing.enabled' => true]);
    }

    private function say(User $u, string $body, ?int $chat = null, ?string $token = null)
    {
        $this->travel(6)->seconds(); // under the messages-a-minute limit
        return $this->actingAs($u)->postJson('/pos/agent/messages', ['body' => $body, 'token' => $token ?? 'token-'.str_pad(++$this->n, 6, '0', STR_PAD_LEFT), 'chat' => $chat]);
    }

    private function file(User $u, string $csv, array $more = [])
    {
        return $this->actingAs($u)->post('/pos/agent/file', $more + ['file' => UploadedFile::fake()->createWithContent('my-stock.csv', $csv), 'token' => 'file-'.str_pad(++$this->n, 6, '0', STR_PAD_LEFT)], ['Accept' => 'application/json']);
    }

    private function qty(): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $this->a->id)->where('ra_product_id', $this->case)->value('quantity');
    }

    private function voice(): void
    {
        config(['ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => (string) $this->shop->id, 'ra_agent_pro.voice_long_shops' => 'all']);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->owner->id);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/sample'])]);
    }

    public function test_only_named_shops_get_it_and_the_rest_keep_the_old_window(): void
    {
        $this->assertSame('0', (require base_path('config/ra_agent_chat.php'))['shops']);
        $this->get('/pos/agent')->assertRedirect();
        foreach (['', '/state', '/pages', '/usage'] as $p) $this->actingAs($this->other)->getJson("/pos/agent$p")->assertNotFound();
        $this->say($this->other, 'Hello')->assertNotFound();
        $this->actingAs($this->other)->get('/pos')->assertOk()->assertSee('id="ra-agent"', false)->assertDontSee('id="ra-chat"', false)->assertDontSee('ra-views', false);
        $this->actingAs($this->owner)->get('/pos')->assertOk()->assertDontSee('id="ra-agent"', false)->assertSee('id="ra-chat"', false)->assertSee('Classic <span', false);
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertSee('Pick a job, or just say it')->assertSee('Who can use what');
        $this->actingAs($this->till)->get('/pos/agent')->assertOk()->assertDontSee('Who can use what')->assertSee('Book a repair')->assertDontSee('Load my stock');
        config(['ra_support_chat.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/agent')->assertNotFound();
    }

    public function test_chats_are_private_named_and_never_sent_twice(): void
    {
        $r = $this->say($this->owner, 'Where do I refund a case?', null, 'token-same-1')->assertOk();
        $this->assertSame('Where do I refund a case?', $r->json('chats.0.title'));
        $this->assertCount(2, $r->json('messages'));
        $again = $this->say($this->owner, 'Where do I refund a case?', null, 'token-same-1')->assertOk();
        $this->assertSame($r->json('chat'), $again->json('chat'));
        $this->assertCount(2, $again->json('messages'));
        $this->say($this->owner, 'Second chat')->assertOk()->assertJsonCount(2, 'chats');
        foreach ([$this->manager, $this->other] as $u) $this->actingAs($u)->getJson('/pos/agent/state?chat='.$r->json('chat'))->assertNotFound();
        $this->say($this->manager, 'Let me in', $r->json('chat'))->assertNotFound();
        $this->actingAs($this->manager)->getJson('/pos/agent/state')->assertOk()->assertJsonCount(0, 'chats');
    }

    public function test_the_right_file_shows_old_and_new_and_loads_with_one_tap_only_once(): void
    {
        $r = $this->file($this->manager, "SKU,Quantity\nCASE,12\nCABLE,41\n")->assertOk();
        $m = $r->json('messages.1');
        $this->assertSame('Yes, this is the right template. All 2 products match your POS.', $m['text']);
        $this->assertSame(['name' => 'Case item', 'sku' => 'CASE', 'now' => 5, 'new' => 12], $m['data']['rows'][0]);
        $this->assertTrue($m['data']['ready']);
        $this->assertSame(5, $this->qty()); // looking changes nothing
        foreach ([$this->owner, $this->other, $this->till] as $u) $this->assertContains($this->actingAs($u)->postJson("/pos/agent/stock/{$m['id']}")->status(), [403, 404]);
        $this->assertSame(5, $this->qty());
        $done = $this->actingAs($this->manager)->postJson("/pos/agent/stock/{$m['id']}")->assertOk();
        $this->assertSame(12, $this->qty());
        $this->assertSame('Done. Your stock is in the POS.', collect($done->json('messages'))->last()['text']);
        $this->get(collect($done->json('messages'))->last()['data']['receipt'])->assertOk();
        DB::table('ra_stocks')->where('ra_product_id', $this->case)->update(['quantity' => 11]); // one sold since
        $this->postJson("/pos/agent/stock/{$m['id']}")->assertOk();
        $this->assertSame(11, $this->qty());
        $this->assertSame(1, DB::table('ra_support_chat_messages')->where('body', 'Done. Your stock is in the POS.')->count());
        $this->get('/pos')->assertOk()->assertDontSee('Stock count confirmed');
    }

    public function test_the_wrong_file_says_what_is_missing_and_changes_nothing(): void
    {
        $m = $this->file($this->manager, "Item,Price\nCASE,12\n")->assertOk()->json('messages.1');
        $this->assertStringContainsString('not the right template', $m['text']);
        $this->assertSame(['SKU', 'Quantity'], array_column($m['data']['missing'], 0));
        $this->get($m['data']['stock'])->assertOk();
        $this->get($m['data']['products'])->assertOk();
        $bad = $this->file($this->manager, "SKU,Quantity\nCASE,12\nNOT-HERE,3\n")->assertOk()->json('messages.1');
        $this->assertStringContainsString('1 row needs fixing', $bad['text']);
        $this->assertSame('NOT-HERE', $bad['data']['issues'][0]['sku']);
        $this->actingAs($this->manager)->postJson("/pos/agent/stock/{$bad['id']}")->assertNotFound();
        $this->assertStringContainsString('could not use this file', $this->file($this->manager, 'x')->assertOk()->json('messages.1.text'));
        $this->assertSame(5, $this->qty());
    }

    public function test_it_asks_for_the_branch_checks_the_role_and_refuses_an_old_or_changed_check(): void
    {
        $csv = "SKU,Quantity\nCASE,12\n";
        $this->assertSame(['Leeds', 'Main branch'], array_column($this->file($this->owner, $csv)->assertOk()->json('messages.1.data.branches'), 'name'));
        $this->assertStringContainsString('Only the shop owner or a manager', $this->file($this->till, $csv)->assertOk()->json('messages.1.text'));
        $id = $this->file($this->owner, $csv, ['branch_id' => $this->a->id])->assertOk()->json('messages.1.id');
        DB::table('ra_stocks')->where('ra_product_id', $this->case)->update(['quantity' => 4]);
        $this->actingAs($this->owner)->postJson("/pos/agent/stock/$id")->assertStatus(422);
        $this->assertSame(4, $this->qty());
        $id = $this->file($this->owner, $csv, ['branch_id' => $this->a->id])->assertOk()->json('messages.1.id');
        $this->travel(31)->minutes();
        $this->actingAs($this->owner)->postJson("/pos/agent/stock/$id")->assertStatus(409);
        $this->assertSame(4, $this->qty());
    }

    public function test_a_feature_is_switched_only_by_the_owners_yes_and_can_be_undone(): void
    {
        $on = fn () => (bool) \App\Support\RaShopFeatures::states($this->shop->id)['gift-cards']['preferred'];
        $was = $on();
        $word = $was ? 'off' : 'on';
        $m = $this->say($this->owner, "Switch gift cards $word")->assertOk()->json('messages.1');
        $this->assertSame('waiting', $m['data']['card']['status']);
        $this->assertSame($was, $on());
        $card = $m['data']['card']['id'];
        $this->actingAs($this->manager)->postJson("/pos/agent/cards/$card", ['answer' => 'yes'])->assertForbidden();
        $this->actingAs($this->other)->postJson("/pos/agent/cards/$card", ['answer' => 'yes'])->assertNotFound();
        $this->actingAs($this->owner)->postJson("/pos/agent/cards/$card", ['answer' => 'yes'])->assertOk()->assertJsonPath('card.can_undo', true)->assertJsonPath('page', $was ? null : '/pos/gift-cards');
        $this->assertSame(!$was, $on());
        $this->postJson("/pos/agent/cards/$card", ['answer' => 'undo'])->assertOk();
        $this->assertSame($was, $on());
        $this->assertStringContainsString('Only the shop owner', $this->say($this->manager, "Switch gift cards $word")->json('messages.1.text'));
    }

    public function test_banners_pages_video_and_facebook_answers(): void
    {
        $this->assertSame(['type' => 'banner', 'big' => '20% off', 'line' => 'screen repairs', 'tag' => 'This weekend only', 'shop' => 'Chat Test Shop'], $this->say($this->owner, 'Make a banner. 20% off screen repairs this weekend')->json('messages.1.data'));
        $this->assertNull($this->say($this->owner, 'Make a banner')->json('messages.1.data'));
        $pages = fn ($u) => collect($this->actingAs($u)->getJson('/pos/agent/pages')->assertOk()->json('data.groups'))->pluck('pages')->flatten(1);
        foreach ([$this->owner, $this->till] as $u) foreach ($pages($u) as $p) $this->assertContains($this->actingAs($u)->get($p['url'])->status(), [200, 302], $p['label']);
        $this->assertFalse($pages($this->till)->contains('label', 'Staff'));
        $this->assertStringContainsString('not switched on', $this->say($this->owner, 'Make a video')->json('messages.1.text'));
        config(['ra_videos.shops' => (string) $this->shop->id]);
        $this->assertCount(3, $this->say($this->owner, 'Make a video')->json('messages.1.data.templates'));
        // A pretend Facebook connection is never offered.
        $this->assertNull($this->say($this->owner, 'Connect Facebook')->json('messages.1.data.connect'));
        config(['ra_marketing.social.enabled' => true, 'ra_marketing.social.meta_provider' => 'meta', 'ra_marketing.social.meta_app_id' => 'sample']);
        $this->assertSame('/pos/marketing/connect/facebook', $this->say($this->owner, 'Connect Facebook')->json('messages.1.data.connect'));
        $this->assertStringContainsString('Only the shop owner', $this->say($this->manager, 'Connect Facebook')->json('messages.1.text'));
    }

    public function test_the_view_is_remembered_and_the_overview_stays_reachable(): void
    {
        $this->actingAs($this->owner)->get('/pos')->assertOk();
        $this->post('/pos/agent/view', ['view' => 'ai'])->assertRedirect('/pos/agent');
        $this->get('/pos')->assertOk(); // already started this session
        $this->flushSession();
        $this->actingAs($this->owner)->get('/pos')->assertRedirect('/pos/agent');
        $this->get('/pos')->assertOk();
        $this->say($this->owner, 'Switch to classic view')->assertOk()->assertJsonPath('go', '/pos');
        $this->flushSession();
        $this->actingAs($this->owner)->get('/pos')->assertOk();
        $this->assertSame('classic', RaAgentChat::view($this->till));
    }

    public function test_something_eva_said_can_be_reported_to_support(): void
    {
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertSee('Report something Eva said');
        $this->say($this->owner, 'Report about Eva: she opened classic view and was rude')->assertOk()->assertJsonPath('go', null)->assertSee('Our support team can see your report');
        $this->assertDatabaseHas('ra_support_chat_messages', ['body' => 'Report about Eva: she opened classic view and was rude']);
        $this->assertGreaterThan(0, (int) DB::table('ra_support_chat_threads')->where('ra_shop_id', $this->owner->ra_shop_id)->max('support_unread'), 'support sees a new message');
    }

    public function test_messages_are_counted_per_person_and_support_still_gets_them_when_used_up(): void
    {
        $give = fn ($n, $who = null) => $this->actingAs($this->owner)->postJson('/pos/agent/usage', ['person' => ($who ?? $this->till)->id, 'messages' => $n, 'ptt' => 0, 'live' => 0]);
        $give(1)->assertOk();
        $this->say($this->till, 'Where are repairs?')->assertOk()->assertJsonPath('left.messages', 0);
        $r = $this->say($this->till, 'Where are customers?')->assertOk();
        $this->assertStringContainsString('used up', $r->json('messages.1.text'));
        $this->assertSame(2, (int) DB::table('ra_support_chat_threads')->where('user_id', $this->till->id)->sum('support_unread'));
        $give(0)->assertOk();
        $this->assertStringContainsString('not switched on for you', collect($this->say($this->till, 'Hello?')->json('messages'))->last()['text']);
        // Together never more than the plan, and only the owner decides.
        $most = RaAgentShares::plan($this->shop->id)['messages'][0];
        $give($most, $this->manager)->assertOk()->assertJsonPath('mine.messages', 0);
        $give(1)->assertStatus(422);
        $this->actingAs($this->manager)->postJson('/pos/agent/usage', ['share' => true])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/agent/usage', ['person' => $this->other->id, 'messages' => 1, 'ptt' => 0, 'live' => 0])->assertNotFound();
        $this->postJson('/pos/agent/usage', ['share' => false])->assertOk()->assertJsonPath('mine.messages', $most);
        $this->assertSame(0, RaAgentShares::left($this->manager, 'messages'));
    }

    public function test_staff_talk_only_with_minutes_the_owner_gave_and_each_person_is_counted(): void
    {
        $this->voice();
        $this->actingAs($this->owner)->get('/pos/eva')->assertRedirect('/pos/agent');
        $this->actingAs($this->till)->postJson('/pos/eva/start', ['mode' => 'live'])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/agent/usage', ['person' => $this->till->id, 'messages' => 5, 'ptt' => 2, 'live' => 0])->assertOk();
        $left = $this->actingAs($this->till)->getJson('/pos/agent/state')->json('left');
        $this->assertSame([true, 120, false], [$left['ptt']['on'], $left['ptt']['seconds'], $left['live']['on']]);
        $this->postJson('/pos/eva/start', ['mode' => 'live'])->assertForbidden();
        $call = $this->postJson('/pos/eva/start', ['mode' => 'ptt'])->assertOk()->assertJson(['seconds' => 120])->json('call');
        $this->postJson('/pos/eva/start', ['mode' => 'ptt'])->assertStatus(429);
        $this->travel(60)->seconds();
        $this->postJson('/pos/eva/end', ['call' => $call, 'talked' => 45])->assertOk()->assertJsonPath('left.ptt', 75);
        $this->assertSame([45, 45], [(int) DB::table('ra_agent_people_use')->where('user_id', $this->till->id)->value('ptt_seconds'), (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->shop->id)->value('ptt_seconds')]);
        // The owner has the rest, not the employee's part.
        $this->assertSame((RaAgentShares::plan($this->shop->id)['ptt'][0] - 2) * 60, RaAgentShares::left($this->owner, 'ptt'));
    }

    public function test_support_sees_the_file_name_and_can_answer(): void
    {
        $chat = $this->file($this->manager, "SKU,Quantity\nCASE,12\n")->json('chat');
        $admin = User::create(['name' => 'Support', 'email' => 'chat-admin@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->get("/admin/support-chats/$chat")->assertOk()->assertSee('[File: my-stock.csv]')->assertSee('right template');
        $this->post(route('ra.support_chat.reply', $chat), ['body' => 'Looks good to me', 'client_token' => 'admin-token-1'])->assertRedirect();
        $this->assertContains('team', array_column($this->actingAs($this->manager)->getJson("/pos/agent/state?chat=$chat")->json('messages'), 'from'));
    }

    public function test_the_menu_figures_and_usage_are_real_and_follow_the_role(): void
    {
        $boot = fn (User $u) => \App\Services\AgentChat\RaAgentChat::boot($u);
        $this->actingAs($this->owner);
        $b = $boot($this->owner);
        $this->assertLessThanOrEqual(5, count(\App\Services\AgentChat\RaAgentChat::menu($this->owner)[0]));
        foreach ($b['menu'] as $m) $this->assertStringStartsWith('/', $m['url']);
        $this->assertSame(['tasks', 'text', 'live', 'ptt'], array_keys($b['use']['today']));
        $this->assertSame(['used' => 0, 'limit' => null], $b['use']['today']['tasks']);
        $this->assertNotContains('Who can use what', array_column($boot($this->till)['starters'], 0));

        // Eva's finished jobs: counted for the person, and only where Eva may work in the POS.
        config(['ra_eva_hands.shops' => '0']);
        $this->postJson('/pos/agent/task')->assertNotFound();
        \App\Services\AgentChat\RaAgentShares::count((int) $this->till->ra_shop_id, (int) $this->till->id, 'tasks', 1);
        \App\Services\AgentChat\RaAgentShares::count((int) $this->till->ra_shop_id, (int) $this->till->id, 'voice_seconds', 61);
        \App\Services\AgentChat\RaAgentShares::count((int) $this->till->ra_shop_id, (int) $this->till->id, 'tasks', 4, now()->subMonths(2)->toDateString());
        $use = $boot($this->till)['use'];
        $this->assertSame([1, 2, 1], [$use['today']['tasks']['used'], $use['today']['live']['used'], $use['month']['tasks']['used']]);
        $this->assertSame(0, $boot($this->owner)['use']['today']['tasks']['used'], 'One person never sees another person\'s count');
        $r = $this->say($this->owner, 'How much have we used?')->assertOk();
        $this->assertSame('usage', collect($r->json('messages'))->last()['data']['type']);
        $this->assertNotNull($r->json('messages.0.at'));
        $this->assertNotNull($r->json('chats.0.at'));
    }
}
