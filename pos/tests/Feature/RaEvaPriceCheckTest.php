<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{EvaPriceCheck as Check, EvaVoice};
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, Cache, DB, Http};
use Tests\TestCase;

/** Eva's weekly price check (owner, 30 Dec 2026): she notes prices that look far out and reminds the owner; no price ever changes. Made-up shops and prices. */
class RaEvaPriceCheckTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $far; private User $owner; private User $manager; private User $till; private User $other; private array $m = []; private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-28 09:40:00');
        $this->shop = $this->makeShop('price-one'); $this->far = $this->makeShop('price-two');
        [$this->owner, $this->manager, $this->till, $this->other] = [$this->person('owner', $this->shop), $this->person('manager', $this->shop), $this->person('cashier', $this->shop), $this->person('owner', $this->far)];
        foreach (['Galaxy J3', 'Galaxy J5', 'Galaxy S20', 'Galaxy S21', 'Galaxy S22', 'Galaxy S23', 'Galaxy S24'] as $x) $this->m[$x] = $this->device($this->shop, 'Samsung', $x);
        $both = "$this->shop,$this->far";
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false, 'ra_repair_prices.shops' => $both, 'ra_price_page.shops' => $both, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $both, 'ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false,
            'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $both, 'ra_agent_pro.voice_long_shops' => 'all', 'ra_eva_hands.shops' => $both, 'ra_eva_price_check.shops' => $both]);
    }

    private function now(): array { return ['created_at' => now(), 'updated_at' => now()]; }

    private function makeShop(string $slug): int
    {
        $id = (int) RaShop::create(['name' => "Sample $slug", 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved'])->id;
        DB::table('ra_branches')->insert(['ra_shop_id' => $id, 'name' => 'High Street', 'is_active' => 1] + $this->now());
        return $id;
    }

    private function person(string $role, int $shop): User
    {
        $u = User::forceCreate(['name' => $role, 'email' => "$role-$shop@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id'), 'user_id' => $u->id] + $this->now());
        return $u;
    }

    private function device(int $shop, string $brand, string $model): int
    {
        $t = DB::table('ra_device_types')->where('ra_shop_id', $shop)->value('id') ?? DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $this->now());
        $b = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('name', $brand)->value('id') ?? DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $t, 'name' => $brand] + $this->now());
        return DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => $brand, 'model' => $model, 'device_type' => 'Phone', 'device_type_id' => $t, 'device_brand_id' => $b, 'active' => 1] + $this->now());
    }

    private function price(string $model, string $repair, int $pence, ?int $shop = null, ?int $device = null): void
    {
        DB::table('ra_repair_services')->updateOrInsert(['ra_shop_id' => $shop ?? $this->shop, 'device_id' => $device ?? $this->m[$model], 'repair_key' => \App\Support\RaRepairServiceIdentity::key($repair)], ['device_brand' => 'Sample', 'device_model' => $model, 'model_key' => mb_strtolower($model), 'repair_name' => $repair, 'price_pence' => $pence, 'is_active' => 1, 'publish_website' => 1] + $this->now());
    }

    private function market(string $model, string $repair, int $low, int $mid, int $high): void
    {
        DB::table('ra_market_repair_prices')->insert(['brand_key' => 'samsung', 'model_key' => mb_strtolower($model), 'repair_key' => $repair, 'low_pence' => $low, 'medium_pence' => $mid, 'high_pence' => $high] + $this->now());
    }

    /** One price far too low, one far too high, one in order. */
    private function odd(): void
    {
        $this->market('Galaxy J3', 'battery', 3000, 3500, 4500); $this->market('Galaxy S24', 'battery', 5000, 6000, 7000); $this->market('Galaxy S23', 'battery', 5000, 6000, 7000);
        $this->price('Galaxy J3', 'Battery', 1200); $this->price('Galaxy S24', 'Battery', 60000); $this->price('Galaxy S23', 'Battery', 4500);
    }

    private function names(?int $shop = null): array { return array_map(fn ($n) => $n->name, Check::open($shop ?? $this->shop)); }

    private function say(User $u, string $body, ?int $chat = null)
    {
        $this->travel(6)->seconds();
        return $this->actingAs($u)->postJson('/pos/agent/messages', ['body' => $body, 'token' => 'token-'.str_pad((string) ++$this->n, 6, '0', STR_PAD_LEFT), 'chat' => $chat])->assertOk();
    }

    private function cards($r): array { return array_values(array_filter($r->json('messages'), fn ($m) => ($m['data']['type'] ?? '') === 'prices')); }

    /** Every table that holds a price, as it is now. */
    private function allPrices(): string
    {
        return json_encode(array_map(fn ($t) => DB::table($t)->orderBy('id')->get(), ['ra_repair_services', 'ra_catalog_repair_types', 'ra_products', 'ra_sell_valuations', 'ra_price_changes', 'ra_market_repair_prices']));
    }

    public function test_off_by_default_and_then_nothing_is_noted_or_said(): void
    {
        $this->assertSame('0', (require base_path('config/ra_eva_price_check.php'))['shops']);
        config(['ra_eva_price_check.shops' => '0']); $this->odd();
        $this->assertSame(0, Check::run()); $this->artisan('ra:eva-prices', ['--shop' => $this->shop])->expectsOutput('The price check is off.');
        $this->assertSame(0, DB::table('ra_eva_price_notes')->count());
        $this->actingAs($this->owner)->postJson('/pos/agent/prices', ['do' => 'list'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertDontSee('Prices to check');
        $this->assertStringNotContainsString('odd_prices', json_encode(EvaVoice::setup($this->owner, 'x', 'live')));
    }

    public function test_she_notes_what_is_far_out_once_a_week_and_changes_no_price(): void
    {
        $this->odd(); $was = $this->allPrices();
        $this->assertSame(2, Check::run()); // both shops
        $this->assertSame(['Galaxy S24, Battery', 'Galaxy J3, Battery'], $this->names()); $this->assertSame([], $this->names($this->far));
        $this->assertDatabaseHas('ra_eva_price_notes', ['name' => 'Galaxy J3, Battery', 'way' => 'low', 'price_pence' => 1200, 'why' => 'Suggested prices are £30 to £45.']);
        $this->assertDatabaseHas('ra_eva_price_notes', ['name' => 'Galaxy S24, Battery', 'way' => 'high', 'why' => 'Suggested prices are £50 to £70.']);
        $this->assertSame($was, $this->allPrices()); Http::assertNothingSent();
        // Not again until a week has gone; the hourly run then finds it.
        $this->price('Galaxy S23', 'Battery', 900); $this->travel(6)->days(); $this->assertSame(0, Check::run()); $this->assertCount(2, $this->names());
        $this->travel(1)->days(); $this->assertSame(2, Check::run()); $this->assertCount(3, $this->names()); $this->assertSame(0, Check::run());
    }

    public function test_without_a_suggested_price_it_looks_at_similar_models_and_not_at_the_newest_ones(): void
    {
        foreach (['Galaxy S20' => 5000, 'Galaxy S21' => 5500, 'Galaxy S22' => 900, 'Galaxy S23' => 6000, 'Galaxy S24' => 6500] as $x => $p) $this->price($x, 'Battery', $p);
        // A screen gets dearer model by model: the oldest is cheap, and in order.
        $a = $this->device($this->shop, 'Apple', 'iPhone 8'); $this->m['iPhone 8'] = $a; $this->price('iPhone 8', 'Screen', 4500);
        foreach (['iPhone 11' => 7000, 'iPhone 12' => 9000, 'iPhone 13' => 10000, 'iPhone 14' => 16000, 'iPhone 15' => 24000, 'iPhone 16' => 28000, 'iPhone 17' => 32000, 'iPhone 17 Pro' => 36000, 'iPhone 17 Pro Max' => 40000] as $x => $p) { $this->m[$x] = $this->device($this->shop, 'Apple', $x); $this->price($x, 'Screen', $p); }
        Check::look($this->shop);
        $this->assertSame(['Galaxy S22, Battery'], $this->names()); $this->assertDatabaseHas('ra_eva_price_notes', ['why' => 'Your similar models are about £58.']);
        // Too few to compare with: nothing is guessed.
        DB::table('ra_repair_services')->whereIn('device_id', [$this->m['Galaxy S20']])->delete(); Check::look($this->shop); $this->assertSame([], $this->names());
    }

    public function test_the_chat_reminds_the_owner_once_when_prices_come_up_and_only_people_who_may_change_them(): void
    {
        $this->odd(); Check::run(); $was = $this->allPrices();
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertSee('Prices to check'); $this->actingAs($this->till)->get('/pos/agent')->assertOk()->assertDontSee('Prices to check');
        $this->assertSame([], $this->cards($r = $this->say($this->owner, 'How do I add a customer?'))); // never first thing
        $r = $this->say($this->owner, 'How do I change the price of my stock?', $r->json('chat')); $card = $this->cards($r); $this->assertCount(1, $card);
        $this->assertSame('I found 2 prices that don\'t look right. I haven\'t changed them. Please check them.', $card[0]['text']);
        $this->assertSame(['Galaxy S24, Battery', '£600', 'Looks too high', 'Galaxy J3, Battery', '£12', 'Looks too low', "/pos/prices/repairs?model={$this->m['Galaxy J3']}"],
            [$card[0]['data']['prices'][0]['name'], $card[0]['data']['prices'][0]['price'], $card[0]['data']['prices'][0]['looks'], $card[0]['data']['prices'][1]['name'], $card[0]['data']['prices'][1]['price'], $card[0]['data']['prices'][1]['looks'], $card[0]['data']['prices'][1]['url']]);
        $this->assertSame('prices', end($r->json()['messages'])['data']['type']); // after the answer to what was asked
        $this->assertCount(1, $this->cards($this->say($this->owner, 'What does a battery cost?', $r->json('chat')))); // still the one card, not a second
        foreach ([$this->till, $this->other] as $u) $this->assertSame([], $this->cards($this->say($u, 'What is the price of a battery?')));
        // Asked for by name it comes every time. Signing in again reminds once more.
        $this->assertCount(1, $this->cards($this->say($this->owner, 'Prices to check')));
        $this->flushSession(); $this->assertCount(1, $this->cards($this->say($this->owner, 'How much is a Galaxy S20 screen?')));
        $this->assertCount(1, $this->cards($this->say($this->manager, 'Our battery is £12')));
        $this->assertSame($was, $this->allPrices()); Http::assertNothingSent();
    }

    public function test_when_prices_do_not_come_up_the_chat_says_it_after_a_few_messages(): void
    {
        $this->odd(); Check::run();
        foreach (['Good morning', 'How do I add a customer?'] as $x) $this->assertSame([], $this->cards($this->say($this->owner, $x)));
        $this->assertCount(1, $this->cards($this->say($this->owner, 'Thank you'))); $this->assertSame([], $this->cards($this->say($this->owner, 'Thank you again')));
        // A new day counts from the start.
        $this->travel(1)->days(); $this->assertSame([], $this->cards($this->say($this->owner, 'Good morning'))); $this->assertCount(1, $this->cards($this->say($this->owner, 'What should I charge for a screen?')));
    }

    public function test_a_new_admins_prices_are_looked_at_as_soon_as_they_come_in(): void
    {
        $this->odd(); $was = $this->allPrices(); $notes = fn () => DB::table('ra_eva_price_notes')->count();
        $this->actingAs($this->till)->get('/pos/agent')->assertOk(); $this->assertSame(0, $notes());
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk(); $this->assertSame(2, $notes()); $this->assertDatabaseMissing('ra_eva_waiting', ['ra_shop_id' => $this->far]);
        $this->assertCount(1, $this->cards($this->say($this->owner, 'What are my prices?')));
        // While they are new and still putting prices in: once each day they come in. Later the weekly look is enough.
        $this->price('Galaxy S23', 'Battery', 900); $this->get('/pos/agent')->assertOk(); $this->assertSame(2, $notes());
        $this->travel(25)->hours(); $this->get('/pos/agent')->assertOk(); $this->assertSame(3, $notes());
        $this->travel(20)->days(); Check::look($this->shop); $this->price('Galaxy S23', 'Screen', 100); $this->market('Galaxy S23', 'screen', 9000, 10000, 12000);
        $this->travel(2)->days(); $this->get('/pos/agent')->assertOk(); $this->assertSame(3, $notes());
        $this->travel(6)->days(); $this->get('/pos/agent')->assertOk(); $this->assertSame(4, $notes());
        config(['ra_eva_price_check.shops' => '0']); $this->flushSession(); DB::table('ra_eva_waiting')->delete(); $this->actingAs($this->owner)->get('/pos/agent')->assertOk(); $this->assertSame(0, DB::table('ra_eva_waiting')->count());
        $this->assertSame(json_decode($was, true)[4], json_decode($this->allPrices(), true)[4]);
    }

    public function test_it_stays_until_the_price_is_fixed_or_the_shop_says_it_is_right(): void
    {
        $this->odd(); Check::run(); $id = fn ($n) => (int) DB::table('ra_eva_price_notes')->where('name', $n)->value('id');
        $right = fn (User $u, $i) => $this->actingAs($u)->postJson('/pos/agent/prices', ['do' => 'right', 'id' => $i]);
        $right($this->other, $id('Galaxy J3, Battery'))->assertOk()->assertJson(['ok' => false]); $right($this->till, $id('Galaxy J3, Battery'))->assertNotFound(); $this->assertCount(2, $this->names());
        $this->postJson('/pos/agent/prices', ['do' => 'change', 'id' => 1])->assertNotFound(); $this->actingAs($this->owner)->postJson('/pos/agent/prices', ['do' => 'change', 'id' => 1])->assertUnprocessable();
        // Typed on the price page: it waits there, so she says nothing. Taken back: she does.
        $at = ['d' => $this->m['Galaxy J3'], 'r' => 'Battery']; $this->postJson('/pos/prices/repairs/cell', $at + ['price' => '35'])->assertOk(); $this->assertSame(['Galaxy S24, Battery'], $this->names());
        $this->postJson('/pos/prices/repairs/cell', $at + ['price' => ''])->assertOk(); $this->assertCount(2, $this->names());
        $this->price('Galaxy J3', 'Battery', 3500); $this->assertSame(['Galaxy S24, Battery'], $this->names());
        // "It's right" holds over the weeks, until that price changes.
        $right($this->owner, $id('Galaxy S24, Battery'))->assertOk()->assertJson(['ok' => true, 'count' => 0]); $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $this->shop, 'action' => 'eva.price_is_right']);
        $this->travel(7)->days(); Check::run(); $this->assertSame([], $this->names());
        $this->price('Galaxy S24', 'Battery', 65000); $this->travel(7)->days(); Check::run(); $this->assertSame(['Galaxy S24, Battery'], $this->names());
        $this->assertSame(1, DB::table('ra_eva_price_notes')->where('ra_shop_id', $this->shop)->count()); // the fixed one is gone
    }

    public function test_a_price_put_on_the_list_by_hand_stays_there_whatever_the_rules_say(): void
    {
        $this->price('Galaxy J3', 'Battery', 2900); $this->price('Galaxy J3', 'Screen', 5000); $this->market('Galaxy J3', 'battery', 3000, 3500, 4500); $was = $this->allPrices();
        $run = fn (array $o) => Artisan::call('ra:eva-prices', ['--shop' => $this->shop, '--model' => 'galaxy j3', '--why' => 'Copied from an old website.'] + $o);
        Check::look($this->shop); $this->assertSame([], $this->names());
        $run(['--show' => true]); $this->assertStringContainsString('1 price(s) found. Nothing was kept.', Artisan::output()); $this->assertSame([], $this->names());
        $run([]); $run([]); $this->assertSame(['Galaxy J3, Battery'], $this->names());
        $this->travel(7)->days(); Check::run(); $this->assertSame(['Copied from an old website.', 'Looks too low'], [Check::show($this->owner)['prices'][0]['why'], Check::show($this->owner)['prices'][0]['looks']]);
        $this->assertSame($was, $this->allPrices());
        $this->price('Galaxy J3', 'Battery', 3400); $this->assertSame([], $this->names()); $this->travel(7)->days(); Check::run(); $this->assertSame(0, DB::table('ra_eva_price_notes')->count());
    }

    public function test_in_a_call_she_does_not_open_with_it_and_never_changes_it(): void
    {
        $this->odd(); Check::run(); RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->owner->id); Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/sample'])]);
        $said = json_encode(EvaVoice::setup($this->owner, 'x', 'live'), JSON_UNESCAPED_UNICODE);
        foreach (['"name":"odd_prices"', 'Repair price of \"Galaxy J3, Battery\" is £12. Looks too low. Suggested prices are £30 to £45.', 'You never change one of these by yourself', "Don't open with it. Say it once: as soon as they talk about prices, stock prices too", '2 in all'] as $t) $this->assertStringContainsString($t, $said);
        // Her first words are not about prices. It counts as said only when she fetches the list to say it, so a short call doesn't use it up.
        $this->assertNull($this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'live'])->assertOk()->json('hello'));
        $this->postJson('/pos/agent/prices', ['do' => 'list'])->assertOk()->assertJson(['count' => 2]);
        $this->assertStringContainsString('They have heard this already', json_encode(EvaVoice::setup($this->owner, 'x', 'live')));
        $this->assertSame([], $this->cards($this->say($this->owner, 'What are my prices?'))); // and the chat does not say it again
        // Her own tool only lists and marks. Nobody else's calls know of these prices.
        $tool = collect(EvaVoice::setup($this->owner, 'x', 'live')['tools'])->pluck('functionDeclarations')->flatten(1)->firstWhere('name', 'odd_prices'); $this->assertSame(['action', 'id'], array_keys($tool['parameters']['properties']));
        foreach ([$this->till, $this->other] as $u) $this->assertStringNotContainsString('odd_prices', json_encode(EvaVoice::setup($u, 'x', 'live')));
        foreach (['/pos/agent/prices'] as $p) $this->assertTrue((bool) array_filter(config('ra_eva_hands.person_only'), fn ($x) => preg_match('#^'.$x.'$#', $p)));
    }

    public function test_a_call_where_she_did_not_get_to_it_leaves_it_for_the_chat(): void
    {
        $this->odd(); Check::run(); RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->owner->id); Http::fake(['generativelanguage.googleapis.com/*' => Http::response('no', 500)]);
        $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'live'])->assertStatus(502);
        $this->assertCount(1, $this->cards($this->say($this->owner, 'Hello, what does a battery cost?')));
    }

    public function test_her_reminders_page_lists_them_and_each_person_can_switch_them_off(): void
    {
        config(['ra_eva_reminders.shops' => (string) $this->shop]); $this->odd(); Check::run();
        $this->actingAs($this->owner)->get('/pos/eva/alerts')->assertOk()->assertSee('Prices to check')->assertSee('Galaxy J3, Battery: £12')->assertSee('Prices that don&#039;t look right', false);
        $this->actingAs($this->till)->get('/pos/eva/alerts')->assertOk()->assertDontSee('Prices to check')->assertDontSee('Galaxy J3');
        $this->actingAs($this->owner)->postJson('/pos/eva/alerts', ['topics' => ['price' => false]])->assertOk();
        $this->assertSame([], $this->cards($this->say($this->owner, 'What are my prices?'))); $this->assertCount(1, $this->cards($this->say($this->manager, 'What are my prices?')));
        $id = (int) DB::table('ra_eva_price_notes')->where('name', 'Galaxy J3, Battery')->value('id');
        $this->actingAs($this->owner)->post('/pos/agent/prices', ['do' => 'right', 'id' => $id])->assertRedirect(); $this->get('/pos/eva/alerts')->assertDontSee('Galaxy J3, Battery: £12');
    }

    public function test_paying_more_for_a_phone_than_it_sells_for_is_noted_first(): void
    {
        $this->odd(); \App\Services\Prices\RaPriceGrades::splitShop($this->shop); $d = $this->m['Galaxy S24'];
        $set = function (string $tab, string $label, string $price) use ($d) {
            foreach (\App\Services\Prices\RaPricePage::columns($this->shop, $tab) as $k => $c) if ($c['label'] === $label || $c['name'] === $label) $key = $k;
            $this->actingAs($this->owner)->postJson("/pos/prices/$tab/cell", ['d' => $d, 'g' => 128, 'key' => $key, 'price' => $price])->assertOk();
            $this->postJson("/pos/prices/$tab/live", ['after' => 0, 'start' => true])->assertOk()->assertJson(['failed' => []]);
        };
        $set('buy', 'A', '300'); $set('sell', 'Excellent', '320'); Check::look($this->shop);
        $x = Check::show($this->owner)['prices'][0]; $this->assertSame(['Sell price', '£320', 'Looks too high'], [$x['kind'], $x['price'], $x['looks']]); $this->assertStringContainsString('so you would lose money', $x['why']);
        $this->assertStringContainsString('/pos/prices/sell?model=', $x['url']);
    }

    public function test_an_accessory_is_compared_with_the_others_of_its_kind(): void
    {
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Speakers', 'channel' => 'accessories', 'active' => 1, 'goes_with' => 'any'] + $this->now());
        foreach ([1500, 1600, 1700, 1800, 19000] as $i => $p) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => "SP$i", 'name' => "Sample speaker $i", 'price_pence' => $p, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1] + $this->now());
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->shop, 'product_id' => $id, 'channel' => 'accessories', 'category_id' => $cat] + $this->now());
        }
        Check::look($this->shop); $this->assertSame(['Sample speaker 4'], $this->names()); $this->assertSame('Accessory price', Check::show($this->owner)['prices'][0]['kind']);
    }

    public function test_a_shop_on_the_earlier_price_sheet_and_a_shut_shop(): void
    {
        config(['ra_price_page.shops' => '0']); $this->odd(); Check::look($this->shop);
        $this->assertStringStartsWith('/pos/grids/repairs?q=Galaxy', Check::show($this->owner)['prices'][0]['url']);
        DB::table('ra_shops')->where('id', $this->far)->update(['status' => 'suspended']); Cache::flush(); DB::table('ra_eva_waiting')->delete(); $this->assertSame(1, Check::run());
    }
}
