<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\AgentChat\{RaAgentMask, RaAgentTyped};
use App\Services\{RaPlatformAccounts, RaRetailRateSheet};
use App\Services\Prices\RaPriceModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Typing to the Repair Agent does real jobs (owner, 30 Dec 2026). Google is faked: each test says what it answers, and reads what it was sent. */
class RaAgentTypedTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private User $till; private User $bench; private User $other; private int $n = 0; private array $google = []; private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->shop = RaShop::create(['name' => 'Typed Test Shop', 'slug' => 'typed-test', 'contact_email' => 't@example.test', 'status' => 'approved']);
        $two = RaShop::create(['name' => 'Next Door', 'slug' => 'next-door', 'contact_email' => 'n@example.test', 'status' => 'approved']);
        [$this->a, $this->b] = array_map(fn ($n) => RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => $n, 'is_active' => true]), ['Main branch', 'Leeds']);
        $user = fn ($role, $shop, $n) => User::create(['name' => ucfirst($n), 'email' => "typed-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        [$this->owner, $this->manager, $this->till, $this->bench, $this->other] = [$user('owner', $this->shop->id, 'owner'), $user('manager', $this->shop->id, 'manager'), $user('cashier', $this->shop->id, 'till'), $user('technician', $this->shop->id, 'bench'), $user('owner', $two->id, 'other')];
        foreach ([$this->manager, $this->till, $this->bench] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $both = $this->shop->id.','.$two->id;
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $both, 'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $both, 'ra_eva_hands.shops' => $both, 'ra_agent_typed.shops' => $both,
            'ra_price_page.shops' => 'all', 'ra_agent_typed.pence_in' => 24, 'ra_agent_typed.pence_cached' => 2.4, 'ra_agent_typed.pence_out' => 198]);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->owner->id);
        Http::fake(['generativelanguage.googleapis.com/*:generateContent' => function ($r) {
            $this->sent[] = json_decode($r->body(), true);
            $x = array_shift($this->google) ?? 'OK.';
            if (is_int($x)) return Http::response(['error' => ['message' => 'no']], $x);
            $parts = is_string($x) ? [['text' => $x]] : array_map(fn ($c) => ['functionCall' => ['name' => $c[0], 'args' => (object) ($c[1] ?? [])], 'thoughtSignature' => 'mark'], $x);
            return Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => $parts]]], 'usageMetadata' => ['promptTokenCount' => 1000, 'cachedContentTokenCount' => 400, 'candidatesTokenCount' => 20, 'thoughtsTokenCount' => 30]]);
        }]);
    }

    /** @param string|int|array ...$google what Google answers, in order: words, an error number, or a list of tool calls */
    private function say(User $u, string $body, ?int $chat = null, array $more = [], string|int|array ...$google)
    {
        $this->google = $google; $this->sent = [];
        $this->travel(6)->seconds();
        return $this->actingAs($u)->postJson('/pos/agent/messages', $more + ['body' => $body, 'token' => 'typed-'.str_pad(++$this->n, 6, '0', STR_PAD_LEFT), 'chat' => $chat]);
    }

    private function step(User $u, array $d, string|int|array ...$google)
    {
        $this->google = $google; $this->sent = [];
        return $this->actingAs($u)->postJson('/pos/agent/messages/step', $d);
    }

    private function model(string $brand, string $name, array $prices = [], ?int $shop = null): int
    {
        $shop ??= $this->shop->id; $t = DB::table('ra_device_types')->where('ra_shop_id', $shop)->value('id') ?? RaPriceModels::add($shop, $this->owner->id, 'types', 'Mobile Phones');
        $b = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('name', $brand)->value('id') ?? RaPriceModels::add($shop, $this->owner->id, 'brands', $brand, $t);
        $id = RaPriceModels::addModel($shop, $this->owner->id, $b, $name, null); $s = app(RaRetailRateSheet::class);
        foreach ($prices as $r => $p) { $row = ['model_id' => (string) $id, 'service' => $r, 'price' => $p, 'active' => '1', 'publish_website' => '1']; $s->write('repair', $shop, $row, $s->preview('repair', $shop, $row)['fingerprint']); }
        return $id;
    }

    private function prices(?int $shop = null): array
    {
        return DB::table('ra_repair_services')->where('ra_shop_id', $shop ?? $this->shop->id)->where('is_active', true)->get()->mapWithKeys(fn ($r) => ["$r->device_model $r->repair_name" => (int) $r->price_pence])->sortKeys()->all();
    }

    private function stock(): array
    {
        return DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('s.ra_shop_id', $this->shop->id)->orderBy('p.name')->get(['p.name', 's.quantity', 's.ra_branch_id'])->map(fn ($r) => "$r->name $r->quantity @$r->ra_branch_id")->all();
    }

    private function told(int $k = -1): string
    {
        $c = ($k < 0 ? end($this->sent) : $this->sent[$k])['contents'];
        return json_encode(end($c), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private const TWO = [['model' => 'iPhone 15', 'brand' => 'Apple', 'kind' => 'phone', 'repair' => 'LCD screen', 'price' => '120', 'stock' => 5], ['model' => 'iPhone 15 Pro', 'brand' => 'Apple', 'kind' => 'phone', 'repair' => 'LCD screen', 'price' => '180', 'stock' => 3]];

    public function test_it_is_off_until_a_shop_is_named_and_then_the_old_answers_stay(): void
    {
        $this->assertSame('', (string) (require base_path('config/ra_agent_typed.php'))['shops']);
        config(['ra_agent_typed.shops' => '']);
        $r = $this->say($this->owner, 'i want to add iphone 15 and 15 pro lcd repair prices and stock.')->assertOk();
        $this->assertSame([], $this->sent);
        $this->assertArrayNotHasKey('do', $r->json());
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertDontSee('What you type is read by Google', false);
        $this->postJson('/pos/agent/messages/step', ['turn' => (string) \Illuminate\Support\Str::uuid(), 'results' => []])->assertStatus(409);
        $this->postJson('/pos/agent/jobs/1', ['answer' => 'yes', 'chat' => $r->json('chat')])->assertNotFound();
        config(['ra_agent_typed.shops' => (string) $this->shop->id]);
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertSee('What you type is read by Google', false);
        $this->assertFalse(RaAgentTyped::on($this->other));
    }

    public function test_the_first_message_adds_models_prices_and_stock_on_a_yes_and_a_tap(): void
    {
        $r = $this->say($this->owner, 'i want to add iphone 15 and 15 pro lcd repair prices and stock.', null, [], 'How much for each, and how many parts do you have?')->assertOk();
        $chat = $r->json('chat');
        $this->assertStringContainsString('How much for each', $r->json('messages.1.text'));
        // Eva's own guide and tools, and the four more for typing.
        $names = array_column($this->sent[0]['tools'][0]['functionDeclarations'], 'name');
        foreach (['open_page', 'look', 'fill', 'press', 'go_ahead', 'check_models', 'price_job', 'book_repair', 'booking_customer', 'chat_card'] as $n) $this->assertContains($n, $names);
        $this->assertArrayNotHasKey('temperature', $this->sent[0]['generationConfig']);

        $r = $this->say($this->owner, '15 is 120, 5 of them, pro 180 and 3', $chat, [], [['price_job', ['items' => self::TWO]]], "iPhone 15 LCD screen £120, 5 in stock\niPhone 15 Pro LCD screen £180, 3 in stock\nShall I save it?")->assertOk();
        $card = collect($r->json('messages'))->last()['data'];
        $this->assertSame(['job', 'waiting', true, '£120', 5, 0], [$card['type'], $card['status'], $card['rows'][0]['new'], $card['rows'][0]['price'], $card['rows'][0]['stock'], $card['rows'][0]['had']]);
        $this->assertSame([[], []], [$this->prices(), $this->stock()]); // reading back saves nothing

        // A typed yes saves the models and prices. The stock still needs the tap.
        $this->say($this->owner, 'yes', $chat, [], [['price_job', ['agreed' => 'yes']]], 'Prices saved. Tap Yes on the card for the stock.')->assertOk();
        $this->assertSame(['iPhone 15 LCD screen' => 12000, 'iPhone 15 Pro LCD screen' => 18000], $this->prices());
        $this->assertSame([], $this->stock());
        $this->assertStringContainsString('not saved yet', $this->told());
        foreach ([$this->manager, $this->other, $this->till] as $u) $this->assertContains($this->actingAs($u)->postJson("/pos/agent/jobs/{$card['id']}", ['answer' => 'yes', 'chat' => $chat])->status(), [403, 404]);
        $this->actingAs($this->owner)->postJson("/pos/agent/jobs/{$card['id']}", ['answer' => 'yes', 'chat' => $chat])->assertOk()->assertJsonPath('card.status', 'done');
        $this->assertEqualsCanonicalizing(["iPhone 15 Pro LCD screen 3 @{$this->b->id}", "iPhone 15 LCD screen 5 @{$this->b->id}"], $this->stock()); // the branch they work in now, named on the card
        $this->assertSame('Leeds', $card['branch']);
        $this->assertSame([12000, 18000], DB::table('ra_products')->where('ra_shop_id', $this->shop->id)->orderBy('price_pence')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->postJson("/pos/agent/jobs/{$card['id']}", ['answer' => 'yes', 'chat' => $chat])->assertStatus(409); // once only
        $this->assertCount(2, $this->stock());
        $this->assertSame([], $this->prices($this->other->ra_shop_id));
        $this->assertSame(2, DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop->id)->count());
    }

    public function test_only_the_persons_own_yes_saves(): void
    {
        $r = $this->say($this->owner, 'add iphone 15 lcd 120', null, [], [['price_job', ['items' => [['stock' => null] + self::TWO[0]]]], ['price_job', ['agreed' => 'add iphone 15']]], 'iPhone 15 LCD screen £120. Shall I save it?')->assertOk();
        $this->assertSame([], $this->prices()); // the words were not a yes
        $chat = $r->json('chat');
        foreach (['how much is that?', 'no make it 130', 'what'] as $said) $this->say($this->owner, $said, $chat, [], [['price_job', ['agreed' => 'yes']]], 'Shall I save it?')->assertOk();
        $this->assertSame([], $this->prices());
        $this->assertStringContainsString('has not said yes', $this->told());
        $this->say($this->owner, 'yeah go on', $chat, [], [['price_job', ['agreed' => 'yeah go on']]], 'Saved.')->assertOk();
        $this->assertSame(['iPhone 15 LCD screen' => 12000], $this->prices());

        $yes = fn ($w, $said, $asked = true) => RaAgentTyped::agreed($w, ['said' => $said, 'asked' => $asked]);
        foreach (['yes', 'Yes please', 'yep', 'ok', 'haan ji', 'go ahead', 'sure thing'] as $w) $this->assertTrue($yes($w, $w), $w);
        foreach (['no', 'not yet', 'yes?', '120', 'dont save it', 'yes but change the pro'] as $w) $this->assertFalse($yes($w, $w), $w);
        $this->assertFalse($yes('yes', 'screen please')); // words the person never typed
        $this->assertFalse($yes('ok', 'ok', false)); // nothing was asked
    }

    public function test_a_model_named_with_its_maker_is_found_again_for_the_booking(): void
    {
        $r = $this->say($this->owner, 'nokia 3310 software 20', null, [], [['price_job', ['for_booking' => true, 'items' => [['model' => 'Nokia 3310', 'brand' => 'Nokia', 'kind' => 'phone', 'repair' => 'Software', 'price' => '20']]]]], 'Shall I save it?');
        $r = $this->say($this->owner, 'yes', $r->json('chat'), [], [['price_job', ['agreed' => 'yes']]], [['book_repair', ['model' => 'Nokia 3310', 'repair' => 'Software']]]);
        $this->assertStringStartsWith('/pos/repairs/fast/new?add=', $r->json('do.calls.0.a.url'));
    }

    public function test_a_change_shows_the_old_price_and_uses_the_shops_own_names(): void
    {
        $this->model('Apple', 'iPhone 13', ['Screen replacement' => '90.00', 'Battery replacement' => '45.00']);
        $this->model('Apple', 'iPhone 13 Pro', ['Screen replacement' => '140.00']);
        $r = $this->say($this->owner, 'chnage iphone 13 lcd to 95', null, [], [['check_models', ['models' => [['model' => 'iphone 13']], 'repair' => 'lcd']]], [['price_job', ['items' => [['model' => 'iPhone 13', 'brand' => 'Apple', 'repair' => 'lcd', 'price' => '95']]]]], 'Shall I save it?')->assertOk();
        $this->assertStringContainsString('£90', $this->told(1));
        $this->assertStringNotContainsString('£140', $this->told(1)); // never the 13 Pro
        $row = collect($r->json('messages'))->last()['data']['rows'][0];
        $this->assertSame(['iPhone 13', false, 'Screen replacement', '£95', '£90'], [$row['model'], $row['new'], $row['repair'], $row['price'], $row['was']]);
        $this->say($this->owner, 'yes', $r->json('chat'), [], [['price_job', ['agreed' => 'yes']]], 'Saved.');
        $this->assertSame(['iPhone 13 Battery replacement' => 4500, 'iPhone 13 Pro Screen replacement' => 14000, 'iPhone 13 Screen replacement' => 9500], $this->prices());
    }

    public function test_extra_parts_go_on_top_of_the_part_the_shop_has_and_only_if_nothing_changed(): void
    {
        $this->model('Apple', 'iPhone 13', ['Screen replacement' => '90.00']);
        foreach (['iPhone 13 LCD screen' => 3, 'iPhone 13 Pro LCD screen' => 9] as $n => $q) { $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => md5($n), 'name' => $n, 'category' => 'Parts', 'price_pence' => 4000, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]); DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $id, 'quantity' => $q, 'created_at' => now(), 'updated_at' => now()]); }
        $job = [['price_job', ['items' => [['model' => 'iPhone 13', 'brand' => 'Apple', 'repair' => 'lcd', 'stock' => 10, 'more' => true]]]]];
        $r = $this->say($this->manager, 'got 10 more iphone 13 lcds in', null, [], $job, 'Shall I save it?')->assertOk();
        $card = collect($r->json('messages'))->last()['data'];
        $this->assertSame([13, 3, false], [$card['rows'][0]['stock'], $card['rows'][0]['had'], $card['rows'][0]['part_new']]);
        $this->assertStringNotContainsString('13 in stock', $this->told()); // Google isn't told how many there are
        DB::table('ra_stocks')->where('quantity', 3)->update(['quantity' => 2]); // one used since
        $this->postJson("/pos/agent/jobs/{$card['id']}", ['answer' => 'yes', 'chat' => $r->json('chat')])->assertStatus(422);
        $r = $this->say($this->manager, 'again', $r->json('chat'), [], $job, 'Shall I save it?');
        $this->postJson('/pos/agent/jobs/'.collect($r->json('messages'))->last()['data']['id'], ['answer' => 'yes', 'chat' => $r->json('chat')])->assertOk();
        $this->assertSame(["iPhone 13 LCD screen 12 @{$this->a->id}", "iPhone 13 Pro LCD screen 9 @{$this->a->id}"], $this->stock());
    }

    public function test_stock_of_a_product_is_set_or_added_with_a_tap(): void
    {
        foreach ([['USB-C cable 1m', $this->shop->id, 40], ['USB-C cable 2m', $this->shop->id, 4], ['Tempered glass iPhone 14', $this->shop->id, 30], ['Lightning cable', $this->other->ra_shop_id, 8]] as [$n, $s, $q]) { $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $s, 'sku' => md5($n), 'name' => $n, 'category' => 'Accessories', 'price_pence' => 799, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]); if ($s === $this->shop->id) DB::table('ra_stocks')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $id, 'quantity' => $q, 'created_at' => now(), 'updated_at' => now()]); }
        $this->say($this->till, 'sell a usb c cabel', null, [], [['check_products', ['names' => ['USB C cable', 'lightning cable']]]], 'Which one?');
        $this->assertStringContainsString('USB-C cable 1m', $this->told()); $this->assertStringContainsString('£7.99', $this->told()); $this->assertStringContainsString('Not in the shop', $this->told()); $this->assertStringNotContainsString('40', $this->told()); // no count
        $job = fn ($p, $n, $more) => [['stock_job', ['items' => [['product' => $p, 'count' => $n, 'more' => $more]]]]];
        $r = $this->say($this->manager, 'add 20 usb c cables', null, [], $job('USB-C cables', 20, true), 'Which one?');
        $this->assertStringContainsString('USB-C cable 1m, USB-C cable 2m', $this->told());
        $this->say($this->manager, 'add lightning cable 5', null, [], $job('Lightning cable', 5, true), 'Not here.');
        $this->assertStringContainsString('not_in_the_shop', $this->told()); // next door's
        $r = $this->say($this->manager, '1m one, and glass is 25 now', $r->json('chat'), [], [['stock_job', ['items' => [['product' => 'usb-c cable 1m', 'count' => 20, 'more' => true], ['product' => 'iPhone 14 tempered glass', 'count' => 25, 'more' => false]]]]], 'Tap Yes on the card.');
        $card = collect($r->json('messages'))->last()['data'];
        $this->assertSame([[60, 40], [25, 30]], array_map(fn ($x) => [$x['stock'], $x['had']], $card['rows']));
        $r = $this->say($this->manager, 'yes', $r->json('chat'), [], [['price_job', ['agreed' => 'yes']]], 'All added.');
        $this->assertSame('Nothing is saved yet. Tap Yes on the card to go ahead.', collect($r->json('messages'))->last()['text']);
        $r = $this->say($this->manager, 'ok', $r->json('chat'), [], "That's saved. Anything else?"); // without even trying
        $this->assertSame('Nothing is saved yet. Tap Yes on the card to go ahead.', collect($r->json('messages'))->last()['text']);
        $this->assertContains("USB-C cable 1m 40 @{$this->a->id}", $this->stock());
        $this->postJson("/pos/agent/jobs/{$card['id']}", ['answer' => 'yes', 'chat' => $r->json('chat')])->assertOk();
        $this->assertSame(["Tempered glass iPhone 14 25 @{$this->a->id}", "USB-C cable 1m 60 @{$this->a->id}", "USB-C cable 2m 4 @{$this->a->id}"], $this->stock());
        $this->say($this->till, 'add 20 usb c cables', null, [], $job('USB-C cable 1m', 20, true), 'Only the owner can.');
        $this->assertStringContainsString('Only the shop owner or a manager', $this->told());
    }

    public function test_a_repair_for_a_missing_model_is_added_and_the_booking_carries_on_beside_the_chat(): void
    {
        $r = $this->say($this->owner, 'book iphone 14 repair', null, [], [['book_repair', ['model' => 'iPhone 14']]], 'iPhone 14 is not in your list yet. Which repair, and what do you charge?')->assertOk();
        $chat = $r->json('chat');
        $this->assertNull($r->json('go')); // it stays in AI view
        $this->assertStringContainsString('offer to add it', $this->told());
        $this->say($this->owner, 'screen 110', $chat, [], [['price_job', ['for_booking' => true, 'items' => [['model' => 'iPhone 14', 'brand' => 'Apple', 'repair' => 'Screen', 'price' => '110']]]]], 'iPhone 14 Screen £110. Shall I save it?')->assertOk();
        $r = $this->say($this->owner, 'yes', $chat, [], [['price_job', ['agreed' => 'yes']]], [['book_repair', ['model' => 'iPhone 14', 'repair' => 'Screen']]])->assertOk();
        $do = $r->json('do');
        $id = DB::table('ra_repair_services')->where('ra_shop_id', $this->shop->id)->value('id');
        $this->assertSame(['show_address', "/pos/repairs/fast/new?add=$id"], [$do['calls'][0]['n'], $do['calls'][0]['a']['url']]);
        $this->assertArrayHasKey('pages', $do);
        $r = $this->step($this->owner, ['turn' => $do['turn'], 'results' => [['page' => 'Book Repair', 'buttons' => ['Next']]]], 'What name and number, or is it a walk-in?')->assertOk();
        $this->assertStringContainsString('walk-in', collect($r->json('messages'))->last()['text']);
        // Its next message is told what was done, so nothing is saved twice.
        $this->say($this->owner, 'walk in', $chat, ['page' => '/pos/repairs/fast/new?add='.$id], 'OK.');
        $this->assertStringContainsString('price_job SAVED: iPhone 14 Screen £110', $this->told());
        $this->assertStringContainsString('Open beside the chat: Book Repair', $this->told());
        $this->get("/pos/repairs/fast/new?add=$id")->assertOk();
    }

    public function test_two_repairs_in_one_message_go_on_one_booking(): void
    {
        $this->model('Apple', 'iPhone 13', ['Screen replacement' => '90.00', 'Battery replacement' => '45.00', 'Back glass' => '65.00']);
        $r = $this->say($this->owner, 'book ip13 screen and battery', null, [], [['check_models', ['models' => [['model' => 'iPhone 13', 'brand' => 'Apple']], 'repair' => 'screen, battery']]], [['book_repair', ['model' => 'iPhone 13', 'repair' => 'screen and battery']]]);
        $this->assertStringContainsString('£90', $this->told()); $this->assertStringContainsString('£45', $this->told()); $this->assertStringNotContainsString('£65', $this->told());
        $ids = DB::table('ra_repair_services')->where('ra_shop_id', $this->shop->id)->pluck('id', 'repair_name');
        $this->assertSame('/pos/repairs/fast/new?add='.$ids['Screen replacement'].','.$ids['Battery replacement'], urldecode($r->json('do.calls.0.a.url')));
    }

    public function test_it_never_says_a_price_nobody_gave_it(): void
    {
        $page = ['page' => 'Book Repair', 'on_the_booking' => ['device' => 'Apple iPhone 14', 'repairs' => [['repair' => 'Screen', 'price' => '£81.00']], 'total' => '£81.00']];
        $turn = $this->say($this->owner, 'book iphone 14 screen', null, [], [['look']])->json('do.turn');
        $r = $this->step($this->owner, ['turn' => $turn, 'results' => [$page]], 'iPhone 14 screen, £120. Shall I book it in?', 'iPhone 14 screen, £81. Shall I book it in?');
        $this->assertSame('iPhone 14 screen, £81. Shall I book it in?', collect($r->json('messages'))->last()['text']);
        $this->assertStringContainsString('£120 is not a price', $this->told());
        $turn = $this->say($this->owner, 'book iphone 14 screen', $r->json('chat'), [], [['look']])->json('do.turn');
        $r = $this->step($this->owner, ['turn' => $turn, 'results' => [$page]], 'It is £125. Shall I book it in?', 'It is £125. Shall I book it in?');
        $this->assertSame('Apple iPhone 14, Screen £81.00. Shall I book it in?', collect($r->json('messages'))->last()['text']);
        $r = $this->say($this->owner, 'how much is an s23 screen', $r->json('chat'), [], 'It is £77.50. Anything else?', 'It is £77.50. Anything else?');
        $this->assertStringNotContainsString('£', collect($r->json('messages'))->last()['text']);
        // Change is worked out from two amounts it knows. "Sold" is a claim like any other.
        $r = $this->say($this->owner, 'cable is 7.99, they gave 10', $r->json('chat'), [], 'That is £2.01 change. Shall I complete the sale?');
        $this->assertStringContainsString('£2.01', collect($r->json('messages'))->last()['text']);
        $turn = $this->say($this->owner, 'yes', $r->json('chat'), [], [['press', ['button' => 'Complete sale', 'agreed' => 'yes']]])->json('do.turn');
        $r = $this->step($this->owner, ['turn' => $turn, 'results' => [['waiting' => 'Nothing is saved yet.']]], 'Sold.');
        $this->assertSame('Nothing is saved yet. Tap Yes on the card to go ahead.', collect($r->json('messages'))->last()['text']);
    }

    public function test_it_never_says_sold_saved_or_booked_unless_the_pos_did_it(): void
    {
        $claims = new \ReflectionMethod(RaAgentTyped::class, 'claims'); $claims->setAccessible(true);
        foreach (["I've completed the sale with £10 cash.", 'I have completed the sale, anything else?', 'The sale is completed.', 'Sold.', 'Sale complete!', 'All booked in.', "That's sold for £7.99.", 'OK, booked.', 'The booking has been completed.', 'You have sold one cable.', 'Payment taken.', "It's all done."] as $x) $this->assertNotNull($claims->invoke(null, $x), $x);
        foreach (["I've saved that.", 'The price has been updated.', 'Saved.', "I've added the customer.", 'I have set the price to £50.', 'That’s now saved.', 'Stock updated.', "I've changed it to £60."] as $x) $this->assertSame('save', $claims->invoke(null, $x), $x);
        foreach (['Shall I complete the sale?', 'Is it booked in?', "I've added the cable to the basket.", "I've filled in £10.", 'Nothing is saved yet.', "It isn't booked yet.", 'Tap Yes and the sale is completed.', 'Once it is saved, I can book it.', 'Your completed sales are on the screen.', "I've opened Reports.", 'You can see repairs due today.', "I've set up the booking.", 'The screen repair is £81.', 'Which repairs are done?', 'Press Save when it is ready.'] as $x) $this->assertNull($claims->invoke(null, $x), $x);
        $end = fn ($r) => collect($r->json('messages'))->last()['text'];

        // What went wrong on 30 December: the cash typed while the card waits, a look, and then "completed".
        $chat = $this->say($this->owner, 'sell a usb c cable cash', null, [], [['press', ['button' => 'Complete sale']]]);
        $r = $this->step($this->owner, ['turn' => $chat->json('do.turn'), 'results' => [['waiting' => 'Nothing is saved yet.']]], 'Please tap Yes on the card.');
        $wait = ['page' => '/pos/checkout', 'waiting' => true];
        $r = $this->say($this->owner, 'they gave a tenner', $chat->json('chat'), $wait, [['look']]);
        $this->assertStringContainsString('call fill with just that box', $this->told());
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['page' => 'Checkout']]], "I've completed the sale with £10 cash.");
        $this->assertSame('Nothing is saved yet. Tap Yes on the card to go ahead.', $end($r));
        $turn = $r->json('do.turn'); $this->assertNotNull($turn); // kept, so the tap is heard
        // The tap, refused by the POS and then accepted.
        $r = $this->step($this->owner, ['turn' => $turn, 'told' => 'The person tapped yes, but the POS did not accept it, so it is not saved.'], 'The sale is completed.');
        $this->assertStringStartsWith("That isn't saved yet.", $end($r));
        $r = $this->say($this->owner, 'try again', $chat->json('chat'), $wait, 'Tap Yes on the card.');
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'told' => 'The person tapped yes and the POS has carried it out.'], 'The sale is completed.');
        $this->assertSame('The sale is completed.', $end($r));
        // Later it may say so again when asked, but a new sale needs its own.
        $this->assertSame("Yes, it's sold.", $end($this->say($this->owner, 'did it go through', $chat->json('chat'), [], "Yes, it's sold.")));
        $this->assertStringNotContainsString('sold', $end($this->say($this->owner, 'now sell a charger 14.99', $chat->json('chat'), [], "I've sold the charger.")));
        // An earlier save in the same job doesn't make a later step done, however many looks come between.
        $r = $this->say($this->owner, 'do both', $chat->json('chat'), [], [['press', ['button' => 'Save']]]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['saved' => 'The POS has carried it out.']]], [['press', ['button' => 'Next']]]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['pressed' => true]]], [['look']]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['page' => 'Book Repair']]], "I've saved the price. The repair is booked.");
        $this->assertStringNotContainsString('booked', $end($r));
        // With no step at all, nothing was done.
        $this->assertStringNotContainsString('completed', $end($this->say($this->manager, 'sell a cable', null, [], "I've completed the sale.")));
    }

    public function test_roles_are_kept(): void
    {
        $this->model('Apple', 'iPhone 13', ['Screen replacement' => '90.00']);
        $change = [['price_job', ['items' => [['model' => 'iPhone 13', 'brand' => 'Apple', 'repair' => 'screen', 'price' => '50']]]]];
        foreach ([$this->till, $this->bench] as $u) { $this->say($u, 'change iphone 13 screen to 50', null, [], $change, 'Only the owner can.')->assertOk(); $this->assertStringContainsString($u === $this->till ? 'Only the owner or a manager can change it' : 'Only the shop owner or a manager', $this->told()); }
        // The counter may add a price that is missing, for a booking, as on Book Repair itself. Never change one, and never stock.
        $new = [['price_job', ['items' => [['model' => 'iPhone 13', 'brand' => 'Apple', 'repair' => 'Battery', 'price' => '45', 'stock' => 7]]]]];
        $r = $this->say($this->till, 'book iphone 13 battery 45', null, [], $new, 'Shall I save it?');
        $this->assertNull(collect($r->json('messages'))->last()['data']['rows'][0]['stock']);
        $this->say($this->till, 'yes', $r->json('chat'), [], [['price_job', ['agreed' => 'yes']]], 'Saved.');
        $this->assertSame(['iPhone 13 Battery' => 4500, 'iPhone 13 Screen replacement' => 9000], $this->prices());
        $this->assertSame([], $this->stock());
        // Someone who has lost the job since the card was made can't save it.
        $r = $this->say($this->manager, 'iphone 13 screen 95', null, [], [['price_job', ['items' => [['model' => 'iPhone 13', 'brand' => 'Apple', 'repair' => 'screen', 'price' => '95']]]]], 'Shall I save it?');
        $this->manager->forceFill(['ra_role' => 'cashier'])->save();
        $this->actingAs($this->manager->fresh())->postJson('/pos/agent/jobs/'.collect($r->json('messages'))->last()['data']['id'], ['answer' => 'yes', 'chat' => $r->json('chat')])->assertForbidden();
        $this->assertSame(9000, $this->prices()['iPhone 13 Screen replacement']);
    }

    public function test_one_shop_never_sees_or_changes_another(): void
    {
        $this->model('Apple', 'iPhone 13', ['Screen replacement' => '77.00'], $this->other->ra_shop_id);
        $this->say($this->owner, 'price for iphone 13 screen', null, [], [['check_models', ['models' => [['model' => 'iPhone 13', 'brand' => 'Apple']]]]], 'Not yet.');
        $this->assertStringNotContainsString('77', $this->told());
        $this->assertStringContainsString('in_the_shop\\":false', json_encode($this->told()));
        $do = $this->say($this->owner, 'open stock', null, [], [['open_page', ['page' => 'Inventory']]])->json('do');
        foreach ([$this->other, $this->manager] as $u) $this->step($u, ['turn' => $do['turn'], 'results' => [['page' => 'x']]])->assertStatus(409);
    }

    public function test_customer_details_are_hidden_from_google_and_put_back_in_the_pos(): void
    {
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->shop->id, 'name' => 'Sample Person', 'phone' => '07700900111', 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->say($this->owner, 'book iphone 14 screen for sample person 07700 900111 sam@example.test imei 490154203237518 LS1 4AP', null, [], [['booking_customer', ['name' => '[name 1]', 'phone' => '[phone 1]']]])->assertOk();
        $out = json_encode($this->sent, JSON_UNESCAPED_UNICODE);
        foreach (['ample person', '900111', 'sam@example', '4901542', 'LS1'] as $x) $this->assertStringNotContainsStringIgnoringCase($x, $out);
        $this->assertSame(['booking_customer', 'sample person', '07700 900111'], [$r->json('do.calls.0.n'), $r->json('do.calls.0.a.name'), $r->json('do.calls.0.a.phone')]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['customer' => 'Sample Person 07700900111 is on it']]], 'Shall I book it in for [name 1]?')->assertOk();
        $this->assertStringNotContainsStringIgnoringCase('900111', json_encode($this->sent));
        $this->assertSame('Shall I book it in for sample person?', collect($r->json('messages'))->last()['text']);
        $this->say($this->owner, 'yes', $r->json('chat'), [], 'OK.');
        $this->assertStringNotContainsStringIgnoringCase('sample person', json_encode($this->sent));
        foreach (['bob jones 07700900444' => '[name 1] [phone 1]', 'cancel samples repair' => 'cancel [name 1]s repair', 'text 07700900444' => 'text [phone 1]', 'book iphone 14 for zara 07700900445' => 'book iphone 14 for [name 1] [phone 1]'] as $in => $want) $this->assertSame($want, (new RaAgentMask($this->shop->id))->hide($in));
        foreach (['bob jones' => '[name 1]', 'bob jones, walk in' => '[name 1], walk in', 'walk in' => 'walk in', 'no its fine' => 'no its fine'] as $in => $want) $this->assertSame($want, (new RaAgentMask($this->shop->id))->named($in));
        $m = new RaAgentMask($this->shop->id); // money, models and quantities are not customer details
        $this->assertSame('iphone 15 pro max 256gb 129.99 x 12 sku A2849', $m->hide('iphone 15 pro max 256gb 129.99 x 12 sku A2849'));
    }

    public function test_a_tap_a_stop_and_an_old_step(): void
    {
        $r = $this->say($this->owner, 'open stock', null, [], [['press', ['button' => 'Save', 'agreed' => 'open stock']]])->assertOk();
        $this->assertArrayNotHasKey('agreed', $r->json('do.calls.0.a')); // not a yes, so the card on the page waits for the tap
        $turn = $r->json('do.turn');
        $r = $this->step($this->owner, ['turn' => $turn, 'results' => [['waiting' => 'Nothing is saved yet.']]], 'Tap Yes to save it.')->assertOk();
        $this->assertSame([$turn, []], [$r->json('do.turn'), $r->json('do.calls')]);
        $this->step($this->owner, ['turn' => $turn, 'told' => 'The person tapped Yes. It saved.'], 'Saved.')->assertOk();
        $this->step($this->owner, ['turn' => $turn, 'told' => 'The person tapped Yes. It saved.'])->assertStatus(409);
        $r = $this->say($this->owner, 'open stock', $r->json('chat'), [], [['open_page', ['page' => 'Inventory']]]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['error' => 'Stopped.']], 'stop' => true])->assertOk();
        $this->assertSame([], $this->sent);
        $this->assertStringStartsWith('Stopped.', collect($r->json('messages'))->last()['text']);
        // It can't call a thing done while its card waits, whatever Google says.
        $r = $this->say($this->owner, 'yes', $r->json('chat'), [], [['press', ['button' => 'Add to stock', 'agreed' => 'yes']]]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['waiting' => 'Nothing is saved yet.']]], 'That has been added to stock.');
        $this->assertSame('Nothing is saved yet. Tap Yes on the card to go ahead.', collect($r->json('messages'))->last()['text']);
        // A yes to the booking also answers "Book without it?", and nothing else.
        $r = $this->say($this->owner, 'shall we', $r->json('chat'), [], 'Shall I book it in?');
        $r = $this->say($this->owner, 'yes', $r->json('chat'), [], [['press', ['button' => 'Confirm booking', 'agreed' => 'yes']]]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['pressed' => true, 'buttons' => ['Add IMEI', 'Book without it']]]], [['press', ['button' => 'Book without it']], ['press', ['button' => 'Send text']]]);
        $this->assertStringContainsString('gave no IMEI', $this->told());
        $this->assertSame(['yes', null], [$r->json('do.calls.0.a.agreed'), $r->json('do.calls.1.a.agreed')]);
        $r = $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['waiting' => 'Nothing is saved yet.'], ['error' => 'No.']]], 'I have booked it in. Anything else?');
        $this->assertSame('Nothing is saved yet. Tap Yes on the card to go ahead.', collect($r->json('messages'))->last()['text']);
        $r = $this->say($this->owner, 'sell a cable', $r->json('chat'), [], [['open_page', ['page' => 'Checkout', 'search' => 'cable']]]);
        $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['page' => 'Checkout']]], 'One moment.');
        $this->assertStringContainsString('search_not_done', $this->told());
        // A press that only moved the page on is never reported as done.
        $r = $this->say($this->owner, 'book it in', $r->json('chat'), [], [['press', ['button' => 'Next']]]);
        $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['pressed' => true]]], 'One more step.');
        $this->assertStringContainsString('nothing_saved', $this->told());
    }

    public function test_without_google_it_says_so_and_opens_the_right_page(): void
    {
        foreach ([[503, 'isn\'t answering'], [429, 'used up for now'], [400, 'did not accept']] as [$n, $words]) {
            $r = $this->say($this->owner, 'i want to add iphone 15 and 15 pro lcd repair prices and stock.', null, [], $n, $n, $n)->assertOk();
            $this->assertStringContainsString($words, $r->json('messages.1.text'));
            $this->assertStringNotContainsString('I don\'t have an answer', $r->json('messages.1.text'));
            $this->assertStringStartsWith('/pos/prices', $r->json('go'));
        }
        $this->assertSame('/pos/repairs/fast/new', parse_url($this->say($this->owner, 'book iphone 14 repair', null, [], 503, 503, 503)->json('go'), PHP_URL_PATH));
        $this->model('Apple', 'iPhone 13', ['Screen replacement' => '90.00']);
        $r = $this->say($this->owner, 'book nokia 3310 repair', null, [], 429); $this->assertStringContainsString('You can add it on that page', $r->json('messages.1.text')); $this->assertStringNotContainsString("can't find", $r->json('messages.1.text'));
        foreach (['new repair iphone 15 pro screen customer jo bloggs' => '/pos/repairs/fast/new', 's22 chargin port 60 now not 55' => '/pos/prices', 'tecno spark 20 scren 55 pounds add plz' => '/pos/prices', 'add custmer ali' => '/pos/customers', 'custmer wants money back for case' => '/pos/returns', 'add 20 usb c cables to stock' => '/pos/stock/add'] as $x => $to)
            if ($to !== '/pos/stock/add' || config('ra_pos_tools.stock_wizard')) $this->assertSame($to, parse_url((string) $this->say($this->owner, $x, null, [], 429)->json('go'), PHP_URL_PATH), $x);
        $this->assertSame('Here.', collect($this->say($this->owner, 'open stock', null, [], 503, 503, 'Here.')->json('messages'))->last()['text']); // busy for a moment only
        config(['ra_eva_hands.shops' => '0']);
        $r = $this->say($this->owner, 'refund recipt 1001')->assertOk();
        $this->assertSame([], $this->sent);
        $this->assertStringContainsString('not switched on', $r->json('messages.1.text'));
    }

    public function test_its_use_is_counted_and_the_months_limit_stops_it(): void
    {
        $r = $this->say($this->owner, 'hw much is s23 scren', null, [], [['check_models', ['models' => [['model' => 'Galaxy S23', 'brand' => 'Samsung']]]]], 'No price yet.')->assertOk();
        $use = DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->shop->id)->first();
        // Each of the two steps: 600 new, 400 seen before, 50 out.
        $this->assertSame([1, 2, 2 * (600 * 24 + 960 + 50 * 198)], [(int) $use->messages, (int) $use->ai_calls, (int) $use->cost_micropence]);
        DB::table('ra_agent_pro_use')->update(['cost_micropence' => 99999999999]);
        $r = $this->say($this->owner, 'hw much is s23 scren', $r->json('chat'))->assertOk();
        $this->assertSame([], $this->sent);
        $this->assertStringContainsString('limit for the month', collect($r->json('messages'))->last()['text']);
    }

    public function test_classic_opens_only_when_asked_and_calls_and_support_come_first(): void
    {
        $r = $this->say($this->owner, 'go to classic view pls')->assertOk();
        $this->assertSame([[], '/pos'], [$this->sent, parse_url((string) $r->json('go'), PHP_URL_PATH)]);
        $this->say($this->owner, 'open reports', $r->json('chat'), ['call' => true])->assertOk();
        $this->assertSame([], $this->sent); // in a call, Eva does the work
        DB::table('ra_support_chat_messages')->insert(['thread_id' => $r->json('chat'), 'sender' => 'support', 'body' => 'Hello, I can help.', 'created_at' => now()]);
        $this->say($this->owner, 'thanks, the printer is stuck', $r->json('chat'))->assertOk();
        $this->assertSame([], $this->sent);
    }

    public function test_the_trial_is_limited_by_day_and_by_days_and_a_plan_ends_it(): void
    {
        $end = fn ($r) => collect($r->json('messages'))->last()['text']; $id = $this->shop->id;
        config(['ra_agent_typed.shops' => '', 'ra_agent_typed.trial_shops' => '', 'ra_eva_hands.shops' => '0']);
        $this->say($this->owner, 'how much is an s23 screen', null, [], 'Hello.')->assertOk()->assertJsonPath('trial', null); $this->assertSame([], $this->sent); // off
        // On: Google answers, and the shop's calls do not get her hands with it. Full use wins over the trial.
        config(['ra_agent_typed.trial_shops' => (string) $id, 'ra_agent_typed.trial_messages' => 3]);
        $this->assertFalse(\App\Services\AgentPro\EvaHands::on($this->owner));
        $this->actingAs($this->owner)->get('/pos/agent')->assertOk()->assertSee('rc-trial', false)->assertSee('ra-eva-hands.js', false);
        $this->say($this->owner, 'hi', null, [], 503, 503, 503)->assertJsonPath('trial.left', 3); // no answer, no charge
        $r = $this->say($this->owner, 'open stock', null, [], [['open_page', ['page' => 'Stock']]])->assertJsonPath('trial.left', 2); $this->assertNotNull($r->json('do.turn'));
        $this->step($this->owner, ['turn' => $r->json('do.turn'), 'results' => [['page' => 'Stock']]], 'Here it is.')->assertOk()->assertJsonPath('trial.left', 2);
        $this->assertFalse(\App\Services\AgentPro\EvaHands::on($this->owner));
        $this->actingAs($this->owner)->postJson('/pos/eva/labels', ['texts' => ['Save']])->assertOk();
        // One count for the whole shop. The neighbour is not in it.
        $this->say($this->till, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 1);
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 0);
        $r = $this->say($this->owner, 'i want to add iphone 15 lcd repair prices', null, [], 'No.')->assertOk(); $this->assertSame([], $this->sent);
        $this->assertStringContainsString("Today's 3 trial messages are used up. More come tomorrow, or you can upgrade at any time", $end($r)); $this->assertStringStartsWith('/pos/prices', $r->json('go'));
        $this->assertStringNotContainsString('few minutes', $end($r));
        $this->say($this->other, 'hello', null, [], 'Hi.')->assertJsonPath('trial', null); $this->assertSame([], $this->sent);
        // Upgrade works when nothing is left, asks the team and changes nothing.
        $this->assertStringContainsString('answer here with the plans', $end($this->say($this->owner, 'Upgrade'))); $this->assertStringContainsString('Only the shop owner', $end($this->say($this->till, 'can i upgrade please')));
        $this->assertSame(0, DB::table('ra_agent_pro_shops')->where('ra_shop_id', $id)->count()); $this->assertSame([], $this->sent);
        // Fresh the next day, over after the fourteenth.
        $this->travel(1)->days(); $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 2);
        $this->travel(12)->days(); $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 2)->assertJsonPath('trial.over', false);
        $this->travel(1)->days(); $r = $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.over', true); $this->assertSame([], $this->sent); $this->assertStringContainsString('trial of the full chat with Eva has ended', $end($r));
        // A plan, or full use, has no trial limit.
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $id, 'tier' => 'standard', 'created_at' => now(), 'updated_at' => now()]);
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial', null); $this->assertCount(1, $this->sent);
        DB::table('ra_agent_pro_shops')->delete(); config(['ra_agent_typed.shops' => (string) $id, 'ra_eva_hands.shops' => (string) $id]);
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial', null); $this->assertCount(1, $this->sent);
    }

    public function test_a_shop_can_have_its_own_two_weeks_that_start_when_one_login_signs_in(): void
    {
        $this->travelTo(now()->setTime(10, 0)); $id = $this->shop->id; Http::fake(['*auth_tokens*' => Http::response(['name' => 'auth_tokens/sample'])]);
        $new = User::create(['name' => 'Second', 'email' => 'typed-second@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        config(['ra_agent_typed.shops' => '', 'ra_agent_typed.trial_shops' => 'all', 'ra_agent_pro.voice_shops' => 'all', 'ra_agent_pro.voice_long_shops' => "$id", 'ra_agent_pro.voice_shop_minutes' => '']);
        $row = fn () => DB::table('ra_agent_shops')->where('ra_shop_id', $id)->first(); $voice = fn (string $m = 'live') => \App\Services\AgentPro\EvaVoice::personLeft($this->owner, $m) / 60; $trial = fn () => \App\Services\AgentChat\RaAgentTrial::of($id);
        $in = function (User $u) { event(new \Illuminate\Auth\Events\Login('web', $u, false)); };
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 9); // the usual trial is running
        $in($new); $this->assertNull($row()->own_from); // nobody is named
        config(['ra_agent_typed.trial_own' => "$id:{$new->id}:20:30:10:10"]);
        // Before that login: ten messages, 30 minutes, and no days counted. Others signing in change nothing.
        $in($this->owner); $in($this->till); $in($this->other); $this->travel(20)->days();
        $this->assertSame(['of' => 10, 'left' => 10, 'ends' => null, 'over' => false, 'eva' => null], $trial()); $this->assertSame([30, 30], [$voice(), $voice('ptt')]); $this->assertNull($row()->own_from);
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 9);
        // It signs in: a fresh count of 20, and the fourteen days start. A second sign-in starts nothing again.
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/login', ['email' => 'typed-second@example.test', 'password' => 'test-password-123456']); $this->assertAuthenticatedAs($new);
        $first = now()->toDateString(); $this->assertSame($first, substr((string) $row()->own_from, 0, 10)); $this->assertSame([20, 20, now()->addDays(13)->format('j F')], [$trial()['of'], $trial()['left'], $trial()['ends']]);
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 19); $in($new); $this->assertSame(19, $trial()['left']);
        $this->travel(6)->days(); $in($new); $this->assertSame([20, 30, 30], [$trial()['left'], $voice(), $voice('ptt')]); // day 7
        $this->assertSame($first, substr((string) $row()->own_from, 0, 10));
        $this->travel(1)->days(); $this->assertSame([10, 10, 10], [$trial()['left'], $voice(), $voice('ptt')]); // day 8
        DB::table('ra_agent_pro_use')->insert(['ra_shop_id' => $id, 'day' => now()->toDateString(), 'voice_seconds' => 600, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, (int) $voice()); $this->assertSame('tomorrow', \App\Services\AgentChat\RaAgentShares::buttons($this->owner)['live']['back']);
        $this->travel(1)->days(); $this->assertSame(10, $voice()); // ten every day, not ten in all
        $this->travel(5)->days(); $this->assertSame([10, 10, false], [$trial()['left'], $voice(), $trial()['over']]); // day 14
        $this->travel(1)->days(); $this->assertSame([0, 0, true], [$trial()['left'], (int) $voice(), $trial()['over']]);
        $b = \App\Services\AgentChat\RaAgentShares::buttons($this->owner)['live']; $this->assertSame([true, 0, 'when you upgrade'], [$b['on'], $b['seconds'], $b['back']]);
        $this->actingAs($this->owner)->postJson('/pos/eva/start')->assertStatus(429)->assertJsonPath('message', 'Your trial minutes with Eva are used up. You can upgrade at any time.');
        $this->sent = []; $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.over', true); $this->assertSame([], $this->sent);
        $this->actingAs($this->owner)->get('/pos/agent/usage')->assertOk();
        // The neighbour keeps the usual trial. A plan ends the two weeks.
        $this->assertSame([10, 600], [\App\Services\AgentChat\RaAgentTrial::of((int) $this->other->ra_shop_id)['of'], \App\Services\AgentPro\EvaVoice::secondsLeft((int) $this->other->ra_shop_id)]);
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $id, 'tier' => 'standard', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull($trial()); $this->assertNull(\App\Services\AgentChat\RaAgentTrial::ownDay($id));
    }

    public function test_the_app_starts_a_shops_own_two_weeks_too(): void
    {
        $id = $this->shop->id; config(['ra_agent_typed.shops' => '', 'ra_agent_typed.trial_shops' => 'all', 'ra_agent_typed.trial_own' => "$id:{$this->owner->id}:20:30:10:10", 'ra_mobile_staff.enabled' => true, 'ra_identity.mfa_skips_enabled' => true]);
        $from = fn () => DB::table('ra_agent_shops')->where('ra_shop_id', $id)->value('own_from');
        $go = ['email' => $this->owner->email, 'password' => 'test-password-123456', 'device_name' => 'Phone', 'platform' => 'android'];
        $this->postJson('/api/v1/staff/auth/login', ['password' => 'wrong-password-1'] + $go)->assertStatus(401); $this->assertNull($from());
        $token = $this->postJson('/api/v1/staff/auth/login', $go)->assertStatus(403)->json('skip_token'); $this->assertNull($from()); // not in yet
        $this->postJson('/api/v1/staff/auth/skip', ['challenge_token' => $token])->assertOk(); $this->assertSame(now()->toDateString(), substr((string) $from(), 0, 10));
    }

    public function test_the_trial_has_ten_minutes_of_eva_in_total_for_the_whole_shop(): void
    {
        $this->travelTo(now()->setTime(10, 0)); /* the calls below take ten minutes and must stay in one day */ $id = $this->shop->id; Http::fake(['*auth_tokens*' => Http::response(['name' => 'auth_tokens/sample'])]);
        config(['ra_agent_typed.shops' => '', 'ra_agent_pro.voice_shops' => 'all', 'ra_agent_pro.voice_long_shops' => '0', 'ra_agent_pro.voice_shop_minutes' => '']);
        $left = fn (string $m = 'live') => \App\Services\AgentPro\EvaVoice::personLeft($this->owner, $m);
        $this->assertSame([600, 600], [$left(), $left('ptt')]); // off: ten a day each, as before
        config(['ra_agent_typed.trial_shops' => 'all']);
        $talk = function (int $s, string $mode = 'live') {
            $c = $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => $mode])->assertOk()->json('call'); $this->travel($s)->seconds();
            $this->postJson('/pos/eva/end', ['call' => $c, 'talked' => $s])->assertOk();
        };
        $talk(240); $this->assertSame([360, 360], [$left(), $left('ptt')]); // one pot
        $this->travel(1)->days(); $this->assertSame(360, $left()); // no more the next day
        $talk(60, 'ptt'); $talk(290); $this->assertSame([10, 10], [$left(), $left('ptt')]);
        $this->postJson('/pos/eva/start')->assertStatus(429)->assertJsonPath('message', 'Your trial minutes with Eva are used up. You can upgrade at any time.');
        $b = \App\Services\AgentChat\RaAgentShares::buttons($this->owner); $this->assertTrue($b['live']['on']); $this->assertSame('when you upgrade', $b['live']['back']);
        $this->actingAs($this->owner)->get('/pos/agent/usage')->assertOk()->assertSee('10 minutes in the trial', false);
        $this->say($this->owner, 'hello', null, [], 'Hi.')->assertJsonPath('trial.left', 9)->assertJsonPath('trial.eva', 10); // typing is counted apart; the call began the days
        $this->assertSame(now()->subDay()->toDateString(), substr((string) DB::table('ra_agent_shops')->where('ra_shop_id', $id)->value('typed_from'), 0, 10));
        // The neighbour has a pot of its own. Shops with their own or longer minutes, and full use, keep what they have.
        $this->assertSame(600, \App\Services\AgentPro\EvaVoice::secondsLeft((int) $this->other->ra_shop_id));
        config(['ra_agent_pro.voice_shop_minutes' => "$id:20"]); $this->assertGreaterThan(600, $left());
        config(['ra_agent_pro.voice_shop_minutes' => '', 'ra_agent_typed.shops' => (string) $id]); $this->travel(1)->days(); $this->assertSame([600, 600], [$left(), $left('ptt')]);
        config(['ra_agent_typed.shops' => '']);
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->other->ra_shop_id)->delete(); DB::table('ra_agent_shops')->updateOrInsert(['ra_shop_id' => $this->other->ra_shop_id], ['typed_from' => now()->subDays(14)->toDateString()]);
        $this->assertSame(0, \App\Services\AgentPro\EvaVoice::secondsLeft((int) $this->other->ra_shop_id)); // over after fourteen days
    }
}
