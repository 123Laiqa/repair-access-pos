<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{AgentProSettings, AiGuide, EvaVoice};
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Talk to Eva (owner, 24 Dec 2026): test shop only, key never leaves the server, minutes capped. Google is faked. */
class RaEvaVoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->other] = [$this->owner('one'), $this->owner('two')];
        config(['ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => (string) $this->owner->ra_shop_id, 'ra_agent_pro.voice_long_shops' => 'all']);
        $this->key = 'sample-'.str_repeat('k', 12);
    }

    private function owner(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Hidden Shop $n", 'slug' => "eva-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::create(['name' => "Hidden Person $n", 'email' => "eva-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function connect($answer = null): void
    {
        RaPlatformAccounts::save('gemini', ['api_key' => $this->key], $this->other->id);
        Http::fake(['generativelanguage.googleapis.com/*' => $answer ?? Http::response(['name' => 'auth_tokens/sample pass'])]);
    }

    private function used(): int
    {
        return (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->owner->ra_shop_id)->value('voice_seconds');
    }

    public function test_every_shop_can_have_her_with_ten_minutes_each(): void
    {
        $this->connect();
        config(['ra_agent_pro.voice_shops' => 'all', 'ra_agent_pro.voice_long_shops' => (string) $this->owner->ra_shop_id]);
        $this->actingAs($this->owner)->get('/pos/eva')->assertOk()->assertSee('{"live":1800,"ptt":1800}', false);
        $this->actingAs($this->other)->get('/pos/eva')->assertOk()->assertSee('{"live":600,"ptt":600}', false);
        $this->actingAs($this->other)->postJson('/pos/eva/start')->assertOk()->assertJsonPath('seconds', 300);
        $this->postJson('/pos/eva/start')->assertOk();
        $this->postJson('/pos/eva/start')->assertStatus(429);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk(); // one shop's test never uses up another's
        $this->assertFalse(EvaVoice::named('', 3));
        $this->assertFalse(EvaVoice::named('0', 3));
        $this->assertFalse(EvaVoice::named('13,24', 3));
    }

    public function test_only_the_owner_of_a_named_shop_can_open_it(): void
    {
        $this->assertSame('', (require base_path('config/ra_agent_pro.php'))['voice_shops']);
        $this->connect();
        $this->get('/pos/eva')->assertRedirect();
        $this->actingAs($this->other)->get('/pos/eva')->assertNotFound();
        $this->actingAs($this->other)->postJson('/pos/eva/start')->assertNotFound();
        $this->actingAs($this->owner('three', 'manager', $this->owner->ra_shop_id))->postJson('/pos/eva/start')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/eva')->assertOk()->assertSee('Push to talk')->assertSee('{"live":1800,"ptt":1800}', false)->assertDontSee($this->key);
        $labels = fn ($u) => collect($this->actingAs($u)->getJson(route('ra.find_pages'))->assertOk()->json('items'))->pluck('label');
        $this->assertTrue($labels($this->owner)->contains('Talk to Eva'));
        $this->assertFalse($labels($this->other)->contains('Talk to Eva'));
        config(['ra_agent_pro.voice_shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/eva')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_without_a_key_it_says_where_to_save_it_and_counts_nothing(): void
    {
        $this->actingAs($this->owner)->get('/pos/eva')->assertOk()->assertSee('Google Gemini API')->assertDontSee('id="eva-go"', false);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(409);
        $this->assertSame(0, $this->used());
    }

    public function test_the_browser_gets_a_short_one_use_pass_and_never_the_key_or_shop_details(): void
    {
        $this->connect();
        $this->freezeSecond();
        $r = $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk()->assertJson(['model' => 'models/gemini-live-1', 'seconds' => 300]);
        $this->assertStringEndsWith('BidiGenerateContentConstrained?access_token=auth_tokens%2Fsample%20pass', $r->json('url'));
        $this->assertStringNotContainsString($this->key, $r->getContent());
        Http::assertSent(function ($q) {
            $s = $q['bidiGenerateContentSetup'];
            return $q->url() === 'https://generativelanguage.googleapis.com/v1beta/auth_tokens' && $q->hasHeader('x-goog-api-key', $this->key) && $q['uses'] === 1
                && $q['expireTime'] === now()->addSeconds(315)->utc()->format('Y-m-d\TH:i:s\Z')
                && $s['generationConfig']['speechConfig'] === ['languageCode' => 'en-GB', 'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => 'Kore']]]
                && array_column($s['tools'][0]['functionDeclarations'], 'name') === ['show_page'] && str_contains($q->body(), '"inputAudioTranscription":{}')
                && !preg_match('/Hidden (Shop|Person)|example\.test/', $q->body());
        });
    }

    public function test_unused_time_comes_back_once_and_only_to_the_caller(): void
    {
        $this->connect();
        $this->freezeSecond();
        $call = $this->actingAs($this->owner)->postJson('/pos/eva/start')->json('call');
        $this->assertSame(300, $this->used());
        $this->travel(40)->seconds();
        config(['ra_agent_pro.voice_shops' => $this->owner->ra_shop_id.','.$this->other->ra_shop_id]);
        $this->actingAs($this->other)->postJson('/pos/eva/end', ['call' => $call])->assertOk();
        $this->assertSame(300, $this->used());
        $this->actingAs($this->owner)->postJson('/pos/eva/end', ['call' => $call])->assertOk()->assertJson(['left' => ['live' => 1760, 'ptt' => 1800]]);
        $this->actingAs($this->owner)->postJson('/pos/eva/end', ['call' => $call])->assertOk();
        $this->assertSame(40, $this->used());
    }

    public function test_push_to_talk_has_its_own_minutes_and_lets_the_button_decide_when_you_speak(): void
    {
        $this->connect();
        $this->freezeSecond();
        $start = fn () => $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'ptt'])->assertOk()->assertJson(['seconds' => 600, 'open' => 600])->json('call');
        $end = fn (string $call, ?int $talked) => $this->actingAs($this->owner)->postJson('/pos/eva/end', ['call' => $call, 'talked' => $talked])->assertOk()->json('left');
        $call = $start();
        Http::assertSent(fn ($q) => $q['bidiGenerateContentSetup']['realtimeInputConfig'] === ['automaticActivityDetection' => ['disabled' => true]]);
        $this->travel(100)->seconds();
        $this->assertSame(['live' => 1800, 'ptt' => 1760], $end($call, 40)); // the talking, not the waiting
        $call = $start();
        $this->travel(100)->seconds();
        $this->assertSame(1735, $end($call, 0)['ptt']); // never less than a quarter of the open line
        $this->assertSame(1135, $end($start(), null)['ptt']); // a page that says nothing gets nothing back
        $this->assertSame(0, $this->used());
        $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'other'])->assertStatus(422);
        DB::table('ra_agent_pro_use')->update(['ptt_seconds' => 1790]);
        $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'ptt'])->assertStatus(429);
        $l = EvaVoice::limits($this->owner->ra_shop_id);
        $this->assertSame(['used' => 30, 'limit' => 30, 'month' => null, 'off' => true, 'back' => 'tomorrow'], $l['ptt']);
        $this->assertFalse($l['live']['off']); // one limit never switches the other off
        $admin = User::create(['name' => 'SA', 'email' => 'eva-lim@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->get('/admin/agent-pro')->assertOk()->assertSee('Limit reached, off until tomorrow')->assertSee('Today: 0 of 30 min');
        $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'live'])->assertOk();
    }

    public function test_while_we_test_every_shop_has_ten_minutes_a_day_and_named_shops_thirty_whatever_the_plan(): void
    {
        $this->connect();
        $this->assertSame('23,24', (require base_path('config/ra_agent_pro.php'))['voice_long_shops']); // SPT Manchester and our test shop
        $shop = (int) $this->owner->ra_shop_id;
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $shop, 'tier' => 'premium']);
        AgentProSettings::save(['premium_ptt' => 50], (int) $this->owner->id);
        config(['ra_agent_pro.voice_shops' => 'all', 'ra_agent_pro.voice_long_shops' => '']);
        $ten = ['used' => 0, 'limit' => 10, 'month' => null, 'off' => false, 'back' => 'tomorrow'];
        $this->assertSame(['live' => $ten, 'ptt' => $ten], EvaVoice::limits($shop));
        $this->actingAs($this->owner)->get('/pos/eva')->assertOk()->assertSee('{"live":600,"ptt":600}', false);
        $a = app(\App\Services\AgentPro\AgentPro::class)->allowance($shop, AgentProSettings::tier($shop));
        $this->assertSame([600, 600], [$a['voice_seconds_left'], $a['ptt_seconds_left']]);
        $this->assertSame([[10, 'day'], [10, 'day']], [\App\Services\AgentChat\RaAgentShares::plan($shop)['live'], \App\Services\AgentChat\RaAgentShares::plan($shop)['ptt']]);
        $meters = collect(AiGuide::use($shop)['meters'])->keyBy('name');
        $this->assertSame([10, 'today'], [$meters['Live voice calls']['limit'], $meters['Live voice calls']['per']]);
        DB::table('ra_agent_pro_use')->insert(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'voice_seconds' => 600]);
        $this->assertSame([0, 600], [EvaVoice::secondsLeft($shop), EvaVoice::secondsLeft($shop, 'ptt')]);
        $this->postJson('/pos/eva/start')->assertStatus(429);
        config(['ra_agent_pro.voice_long_shops' => (string) $shop]);
        $this->assertSame([1200, 1800], [EvaVoice::secondsLeft($shop), EvaVoice::secondsLeft($shop, 'ptt')]);
        $this->travel(1)->days();
        $this->assertSame(1800, EvaVoice::secondsLeft($shop));
    }

    public function test_one_shop_can_have_its_own_minutes_a_day_and_every_other_shop_keeps_its_own(): void
    {
        $this->connect();
        [$shop, $next] = [(int) $this->owner->ra_shop_id, (int) $this->other->ra_shop_id];
        config(['ra_agent_pro.voice_shops' => 'all', 'ra_agent_pro.voice_long_shops' => '', 'ra_agent_pro.voice_shop_minutes' => "9$shop:77,$shop:200"]);
        foreach (['live', 'ptt'] as $mode) $this->assertSame([12000, 600], [EvaVoice::secondsLeft($shop, $mode), EvaVoice::secondsLeft($next, $mode)]);
        $this->assertSame([200, 'day'], \App\Services\AgentChat\RaAgentShares::plan($shop)['live']);
        // 195 minutes in, a whole call still starts; the last one gets only what is left, then none until tomorrow.
        DB::table('ra_agent_pro_use')->insert(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'voice_seconds' => 11640]);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk()->assertJsonPath('seconds', 300);
        $this->postJson('/pos/eva/start')->assertOk()->assertJsonPath('seconds', 60);
        $this->postJson('/pos/eva/start')->assertStatus(429);
        config(['ra_agent_pro.voice_shop_minutes' => 'none']);
        $this->assertSame(600, EvaVoice::secondsLeft($next));
    }

    public function test_the_shops_plan_sets_both_limits_and_the_owner_sets_push_to_talk(): void
    {
        config(['ra_agent_pro.voice_testing' => false]);
        $this->connect();
        $shop = $this->owner->ra_shop_id;
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $shop, 'tier' => 'premium']);
        // Premium: 100 live minutes a month, 20% in one day. Push to talk is not in the plan yet, so the test limit applies.
        $this->assertSame([1200, 1800], [EvaVoice::secondsLeft($shop), EvaVoice::secondsLeft($shop, 'ptt')]);
        $admin = User::create(['name' => 'SA', 'email' => 'eva-sa@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->get('/admin/agent-pro')->assertOk()->assertSee('Push to talk minutes a month')->assertSee('name="premium_ptt" value="0"', false);
        $form = array_diff_key(AgentProSettings::defaults(), ['switches' => 1]) + ['month_cap_pounds' => 50];
        foreach ($form as $k => $v) if (str_ends_with($k, '_in') || str_ends_with($k, '_out')) $form[$k] = null;
        $this->actingAs($admin)->post('/admin/agent-pro', ['premium_ptt' => 50] + $form)->assertSessionHasNoErrors();
        $this->assertSame(600, EvaVoice::secondsLeft($shop, 'ptt'));
        $this->assertSame(100, AgentProSettings::tier($shop)['voice']);
        DB::table('ra_agent_pro_use')->insert(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'ptt_seconds' => 120]);
        $meters = collect(AiGuide::use($shop)['meters'])->keyBy('name');
        $this->assertSame([2, 50], [$meters['Push to talk']['used'], $meters['Push to talk']['limit']]);
        $this->assertSame([0, 100], [$meters['Live voice calls']['used'], $meters['Live voice calls']['limit']]);
        $this->assertSame(['used' => 2, 'limit' => 10, 'month' => ['used' => 2, 'limit' => 50], 'off' => false, 'back' => 'tomorrow'], EvaVoice::limits($shop)['ptt']);
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->update(['ptt_seconds' => 3000]);
        $this->assertSame([true, 'next month'], [EvaVoice::limits($shop)['ptt']['off'], EvaVoice::limits($shop)['ptt']['back']]);
        AgentProSettings::save(['premium_ptt' => 0], $admin->id);
        $this->assertFalse(collect(AiGuide::use($shop)['meters'])->pluck('name')->contains('Push to talk'));
    }

    public function test_the_chat_window_offers_eva_only_to_an_owner_who_can_use_her(): void
    {
        config(['ra_support_chat.enabled' => true]);
        $tab = fn (User $u, string $page = '/pos') => str_contains($this->actingAs($u)->get($page)->assertOk()->assertSee('id="ra-agent"', false)->getContent(), 'data-raa="talk"');
        $this->assertFalse($tab($this->owner)); // no key yet
        $this->connect();
        $this->assertTrue($tab($this->owner));
        $this->assertFalse($tab($this->owner, '/pos/eva')); // already on her page
        $this->assertFalse($tab($this->other)); // her shop is not switched on
        $staff = User::create(['name' => 'Till', 'email' => 'eva-till@example.test', 'password' => 'test-password-123456', 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->owner->ra_shop_id]);
        $this->assertFalse($tab($staff));
        $this->actingAs($staff)->get('/pos/eva?window=1')->assertForbidden();
        $this->actingAs($this->other)->get('/pos/eva?window=1')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/eva?window=1')->assertOk()->assertSee('Push to talk')->assertSee('id="eva-limits"', false)->assertDontSee('id="ra-agent"', false)->assertDontSee($this->key);
    }

    public function test_the_day_limit_stops_calls_and_a_refused_key_costs_nothing(): void
    {
        $this->connect(Http::response(['error' => ['message' => 'bad '.$this->key]], 400));
        $r = $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(502);
        $this->assertStringContainsString('did not accept the Gemini key', $r->json('message'));
        $this->assertStringNotContainsString($this->key, $r->getContent());
        $this->assertSame(0, $this->used());
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->owner->ra_shop_id)->update(['voice_seconds' => 1790]);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(429);
        $this->assertSame(1790, $this->used());
    }

    public function test_her_training_and_the_persons_own_pages_go_with_every_call(): void
    {
        $this->connect();
        config(['ra_repair_prices.shops' => (string) $this->owner->ra_shop_id]);
        $pages = $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk()->json('pages');
        $this->assertSame('/pos/grids/repairs?q=', $pages['Repair prices']['find']);
        $this->assertArrayNotHasKey('Talk to Eva', $pages);
        foreach ($pages as $name => $p) $this->assertMatchesRegularExpression('#^(https?://[^/]+)?/(pos|account|support)#', $p['url'], $name);
        $said = '';
        Http::assertSent(function ($q) use (&$said) { $said = $q['bidiGenerateContentSetup']['systemInstruction']['parts'][0]['text']; return true; });
        foreach (['Submit Return Request', "is the shop's owner", 'Repair prices', 'Never say a price yourself', 'Reply in the language the person is speaking', 'warm, clear British English', 'Page and button names stay in English'] as $t) $this->assertStringContainsString($t, $said);
        // Shops are never told about our own office tools, and nothing about this shop is in her notes.
        foreach (['Super Admin', 'CRM', 'Hidden Shop'] as $t) $this->assertStringNotContainsString($t, $said);
        // Another role is only offered its own pages.
        $cashier = EvaVoice::pages($this->owner('till', 'cashier', $this->owner->ra_shop_id));
        $this->assertNotSame([], $only = array_diff_key($pages, $cashier));
        foreach (['Staff', 'Repair prices'] as $p) $this->assertArrayHasKey($p, $only, implode(', ', array_keys($only)));
    }

    public function test_where_she_can_work_the_pos_she_gets_her_tools_and_hears_only_our_own_wording(): void
    {
        $this->connect();
        $this->assertSame('', (require base_path('config/ra_eva_hands.php'))['shops']);
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => (string) $this->owner->ra_shop_id]);
        $this->assertNull($this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk()->json('hands'));
        $this->actingAs($this->owner)->postJson('/pos/eva/labels', ['texts' => ['Save']])->assertNotFound();

        config(['ra_eva_hands.shops' => (string) $this->owner->ra_shop_id]);
        $hands = $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertOk()->json('hands');
        $this->assertIsArray($hands);
        $sent = null;
        Http::assertSent(function ($q) use (&$sent) { $sent = $q['bidiGenerateContentSetup']; return true; });
        $this->assertSame(['open_page', 'look', 'fill', 'add_repair', 'press', 'go_ahead'], array_column($sent['tools'][0]['functionDeclarations'], 'name'));
        $said = $sent['systemInstruction']['parts'][0]['text'];
        foreach (['show_page', "you can't change anything", 'You cannot see the shop\'s records and', "can't see their prices", "can't see your prices", 'Going live needs their tap', "can't open pages yourself"] as $t) $this->assertStringNotContainsString($t, $said);
        $this->assertStringContainsString('ask them to tap Yes', $said);
        foreach (['their spoken go-ahead is enough', 'Shall I put them live?', 'What are we charging for', 'Walk-in customer'] as $t) $this->assertStringContainsString($t, $said);

        // A customer, a phone number or a price is never on the list of our own wording.
        $this->actingAs($this->owner)->postJson($hands['labels'], ['texts' => ['Create staff account', 'Zubaida Hidden-Person', '07700 900123', '£45.00', 'Search']])
            ->assertOk()->assertExactJson(['known' => ['Create staff account', 'Search']]);
        $this->actingAs($this->other)->postJson('/pos/eva/labels', ['texts' => ['Save']])->assertNotFound();

        // Money, prices, stock, messages and deleting always wait for the tap; security and plan pages are the person's own.
        $hit = fn (string $list, string $path) => (bool) array_filter($hands[$list], fn ($x) => preg_match('#^'.$x.'$#', $path));
        foreach (['/pos/checkout', '/pos/repairs', '/pos/customers', '/pos/customers/5', '/pos/grids/repairs/fill', '/pos/grids/devices/fill', '/pos/grids/repairs/buy', '/pos/price-grid/fill', '/pos/pricing/bulk', '/pos/repairs/3/sms', '/pos/returns/2/approve', '/pos/inventory/files/confirm', '/pos/products/9', '/pos/staff', '/pos/sms'] as $p) $this->assertFalse($hit('routine', $p), $p);
        foreach (['/account/two-step', '/pos/settings/plan/cancel', '/pos/settings/stripe', '/pos/staff/4/permanent', '/pos/customers/4/erase', '/pos/subscriptions/core/cancel', '/pos/unlock'] as $p) $this->assertTrue($hit('handsOff', $p), $p);
        // One price in a price sheet saves as it is said; filling many at once does not.
        foreach (['/pos/checkout/amount-due', '/pos/grids/repairs/cell', '/pos/grids/devices/price'] as $p) $this->assertTrue($hit('routine', $p), $p);
        // Prices and products save on a spoken go-ahead; money, stock counts, customers, bookings, bulk changes and deleting do not.
        foreach (['/pos/prices/repairs/live', '/pos/prices/accessories/live', '/pos/prices/sell/fill', '/pos/products', '/pos/products/9', '/pos/catalog-manager/buy/3', '/pos/app-management/spt/do/prices-set/64b0c0ffee64b0c0ffee64b0'] as $p) $this->assertTrue($hit('spoken', $p), $p);
        foreach (['/pos/checkout', '/pos/customers', '/pos/repairs/fast', '/pos/repairs/3/sms', '/pos/returns/2/approve', '/pos/inventory/files/confirm', '/pos/inventory/adjust', '/pos/pricing/bulk', '/pos/products/bulk', '/pos/prices/repairs/undo', '/pos/prices/buy/words',
            '/pos/catalog-manager/sell/4/permanent', '/pos/catalog-manager/sell/4/junk', '/pos/product-photos/3/4/delete', '/pos/app-management/spt/do/product-save', '/pos/app-management/spt/do/product-delete/64b0c0ffee64b0c0ffee64b0', '/pos/app-management/spt/do/broadcast'] as $p) $this->assertFalse($hit('spoken', $p), $p);
        // Everyday records save on a spoken go-ahead too (owner, 26 Dec 2026). Money, status, stock counts, messages and deleting do not.
        foreach (['/pos/repairs', '/pos/repairs/fast/new', '/pos/repairs/3/technician', '/pos/repair-tools/3/due', '/pos/customers', '/pos/customers/5', '/pos/estimates', '/pos/estimates/4/book', '/pos/leads/2/notes', '/pos/hours/clock'] as $p) $this->assertTrue($hit('everyday', $p), $p);
        foreach (['/pos/checkout', '/pos/repairs/3/status', '/pos/repairs/3/sms', '/pos/repairs/3/pay-links', '/pos/repair-tools/bulk', '/pos/estimates/4/status', '/pos/customers/merge', '/pos/customers/4/erase', '/pos/customers/4/notify-prefs', '/pos/customer-records/4/consent', '/pos/expenses',
            '/pos/inventory/adjust', '/pos/stock/add', '/pos/returns/2/approve', '/pos/store-credit/4', '/pos/hours/pay/runs', '/pos/live-chat/4/reply'] as $p) $this->assertFalse($hit('everyday', $p), $p);
        // The boxes that email the customer or record their consent are the ones on the booking screens.
        $this->assertSame($hands['tells'], ['booking_email_receipt', 'repair_status_consent', 'marketing_opt_in']);
        foreach (['ra/operations/quick_repair', 'ra/layouts2/_book'] as $v) foreach ($hands['tells'] as $n) $this->assertStringContainsString('name="'.$n.'"', (string) file_get_contents(resource_path("views/$v.blade.php")));
        $this->assertStringContainsString('Shall I book it in?', $said);

        // Every routine address is a real one, so a renamed page can't quietly stay on the list.
        $posts = collect(\Illuminate\Support\Facades\Route::getRoutes())->filter(fn ($r) => array_intersect(['POST', 'PATCH'], $r->methods()))->map(fn ($r) => '/'.preg_replace(['/\{action\}/', '/\{tab\}/', '/\{[^}]+\}/'], ['prices-set', 'repairs', '1'], $r->uri()));
        foreach (array_merge($hands['routine'], $hands['spoken'], $hands['everyday']) as $x) $this->assertTrue($posts->contains(fn ($p) => (bool) preg_match('#^'.$x.'$#', $p)), $x);
    }
}
