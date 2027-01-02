<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentChat\{RaAgentTables, RaAgentTyped};
use App\Services\AgentPro\EvaVoice;
use App\Services\RaPlatformAccounts;
use App\Services\Spt\RaSptDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Http};
use Tests\TestCase;

/** Eva's own tables (owner, 2 Jan 2027): no page opened, prices read out and changed after one yes. Practised on made-up records only. */
class RaAgentTablesTest extends TestCase
{
    use RefreshDatabase;

    private User $me; private User $other; private array $google = []; private array $sent = []; private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->me, $this->other] = [$this->owner('tables'), $this->owner('next')];
        $all = $this->me->ra_shop_id.','.$this->other->ra_shop_id;
        config(['ra_spt.enabled' => true, 'ra_spt.writes_enabled' => true, 'ra_spt.shop_ids' => [], 'ra_spt.sample_shop_ids' => [(string) $this->me->ra_shop_id, (string) $this->other->ra_shop_id], 'ra_agent_typed.tables_shops' => (string) $this->me->ra_shop_id,
            'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all, 'ra_agent_typed.shops' => $all]);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->me->id);
        Http::fake(['generativelanguage.googleapis.com/*:generateContent' => function ($r) {
            $this->sent[] = $r->data(); $x = array_shift($this->google) ?? 'Done.';
            if (is_int($x)) return Http::response([], $x);
            return Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => is_string($x) ? [['text' => $x]] : array_map(fn ($c) => ['functionCall' => ['name' => $c[0], 'args' => $c[1] ?: (object) []]], $x)], 'finishReason' => 'STOP']], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5]]);
        }]);
    }

    private function owner(string $n): User
    {
        $shop = RaShop::create(['name' => "Sample $n", 'slug' => "tab-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n-owner@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    private function say(string $body, ?int $chat = null, string|int|array ...$google)
    {
        $this->google = $google; $this->sent = []; $this->travel(6)->seconds();
        return $this->actingAs($this->me)->postJson('/pos/agent/messages', ['body' => $body, 'token' => 'tables-'.str_pad((string) ++$this->n, 6, '0', STR_PAD_LEFT), 'chat' => $chat]);
    }

    private function show(array $d) { return $this->actingAs($this->me)->postJson('/pos/agent/table', $d); }

    private function save(array $d) { return $this->actingAs($this->me)->postJson('/pos/agent/table/save', $d); }

    private function ask(string $tool, array $args = []) { $this->travel(4)->seconds(); return $this->actingAs($this->me)->postJson('/pos/agent/table/ask', ['tool' => $tool, 'args' => $args]); }

    private function price(string $name, string $list = 'Sample trade', string $kind = 'App'): string
    {
        return preg_match("/$kind (£[\\d.]+)/u", $this->show(['section' => 'Prices', 'q' => $name])->json('rows.0.cells')[$list] ?? '', $m) ? $m[1] : '?';
    }

    public function test_it_is_off_until_a_shop_is_named_and_only_for_its_owner_and_managers(): void
    {
        $this->assertSame('', (string) (require base_path('config/ra_agent_typed.php'))['tables_shops']);
        $this->assertTrue(RaAgentTables::on($this->me)); $this->assertFalse(RaAgentTables::on($this->other));
        foreach (['table' => ['section' => 'Prices'], 'table/ask' => ['tool' => 'show_table', 'args' => ['section' => 'Prices']], 'table/save' => ['section' => 'Prices', 'id' => 'x', 'step' => 'edit']] as $p => $d) $this->actingAs($this->other)->postJson("/pos/agent/$p", $d)->assertNotFound();
        $this->assertContains('open_page', array_column(EvaVoice::setup($this->other, 'm', 'live')['tools'][0]['functionDeclarations'], 'name'));
        $till = User::forceCreate(['name' => 'Till', 'email' => 'till@example.test', 'password' => bcrypt('x'), 'ra_shop_id' => $this->me->ra_shop_id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->assertFalse(RaAgentTables::on($till));
        config(['ra_agent_typed.tables_shops' => '0']); $this->assertFalse(RaAgentTables::on($this->me));
    }

    public function test_she_has_tables_and_no_way_to_open_a_page(): void
    {
        $setup = EvaVoice::setup($this->me, 'm', 'live'); $tools = array_column($setup['tools'][0]['functionDeclarations'], 'name');
        $this->assertSame(RaAgentTables::TOOLS, array_slice($tools, 0, 4));
        $this->assertSame([], array_intersect(['open_page', 'look', 'fill', 'press', 'show_page', 'go_ahead'], $tools));
        $text = json_encode($setup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['You open no pages', 'Waiting for approval', 'Shall I save it?'] as $t) $this->assertStringContainsString($t, $text);
        foreach (['show_page', 'open_page', "You can't see the shop's sales", "I've put a button on your screen for", 'Old dashboard: '] as $t) $this->assertStringNotContainsString($t, $text);
        $this->say('hello', null, 'Hello.')->assertOk();
        $names = array_column($this->sent[0]['tools'][0]['functionDeclarations'], 'name');
        $this->assertSame([], array_intersect(['open_page', 'price_job', 'check_models', 'book_repair', 'stock_job'], $names));
        $this->assertContains('change_price', $names);
    }

    public function test_every_section_shows_as_a_table(): void
    {
        $this->assertSame([], array_diff(array_keys(RaSptDashboard::PAGES), ['dashboard', 'website-pricing'], array_column((new \ReflectionClassConstant(RaAgentTables::class, 'SECTIONS'))->getValue(), 'page')));
        foreach ((new \ReflectionClassConstant(RaAgentTables::class, 'SECTIONS'))->getValue() as $name => $s) {
            $r = $this->show(['section' => $name])->assertOk();
            $this->assertTrue($r->json('ok'), $name.': '.$r->json('error'));
        }
        $this->show(['section' => 'Nothing like it'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_she_finds_a_part_the_way_people_say_it_and_reads_its_prices(): void
    {
        $r = $this->ask('show_table', ['section' => 'Prices', 'search' => 'iphone 14 lcd'])->assertOk();
        $this->assertSame(1, $r->json('say.how_many'));
        $this->assertSame('iPhone 14 OLED screen', $r->json('say.prices.0.part'));
        $this->assertSame('Web £20.00 · App £20.00', $r->json('say.prices.0.Sample trade'));
        $this->assertSame(['type' => 'table', 'section' => 'Prices', 'q' => 'iphone 14 lcd', 'only' => '', 'n' => 1], $r->json('card'));
        $this->assertSame(0, $this->ask('show_table', ['section' => 'Prices', 'search' => 'iphone 99 screen'])->json('say.how_many'));
    }

    public function test_words_match_a_model_and_not_its_bigger_brother(): void
    {
        $l = fn (string ...$n) => array_map(fn ($x) => ['name' => $x], $n); $f = fn (array $l, string $q) => array_column(RaSptDashboard::byWords($l, ['name'], $q)[0], 'name');
        $s = $l('Samsung Galaxy S21 OLED', 'Samsung Galaxy S21 Ultra OLED', 'Samsung Galaxy S21 Ultra Battery', 'Samsung Galaxy S21+ LCD', 'Galaxy A52 Screen');
        $this->assertSame(['Samsung Galaxy S21 Ultra OLED'], $f($s, 'the price of Samsung S21 Ultra screen'));
        $this->assertSame(['Samsung Galaxy S21 Ultra OLED'], $f($s, 's21ultra oled'));
        $this->assertSame(['Samsung Galaxy S21 OLED'], $f($s, 'S21 screen'));
        $this->assertSame(['Samsung Galaxy S21+ LCD'], $f($s, 's21 plus display'));
        $this->assertSame([], $f($s, 'S21 Ultra charging port') ? array_diff($f($s, 'S21 Ultra charging port'), ['Samsung Galaxy S21 Ultra OLED', 'Samsung Galaxy S21 Ultra Battery']) : []);
        $this->assertTrue(RaSptDashboard::byWords($s, ['name'], 'S21 Ultra charging port')[1]);
        $this->assertSame([], $f($s, 'iPhone 15 screen'));
    }

    public function test_a_part_saved_without_its_phone_is_still_found_and_said_with_it(): void
    {
        $p = fn (string $m, string $n, string $b = 'Apple') => ['name' => $n, 'model' => ['name' => $m], 'brand' => ['name' => $b], 'category' => 'Display'];
        $l = [$p('S21 Ultra', 'Incell', 'Samsung'), $p('S21 Ultra', 'Original Pulled Out 14 Days', 'Samsung'), $p('S21', 'OLED With Frame', 'Samsung'), $p('iPhone 14', 'FHD'), $p('iPhone 14 Pro', 'Soft OLED'), $p('iPhone 12', 'Pulled 14days')];
        $f = fn (string $q) => array_map(fn ($x) => RaAgentTables::part($x['model']['name'], $x['name']), RaSptDashboard::byWords($l, ['name', 'brand.name', 'model.name', 'category'], $q)[0]);
        $this->assertSame(['S21 Ultra Incell', 'S21 Ultra Original Pulled Out 14 Days'], $f('prices for Samsung S21 Ultra screen'));
        $this->assertSame(['S21 OLED With Frame'], $f('s21 screen')); $this->assertSame(['iPhone 14 FHD'], $f('iphone 14 screen'));
        $this->assertSame(['iPhone 14 FHD'], $f('iphone 14 battery')); $this->assertSame(['iPhone 12 Pulled 14days'], $f('iphone 12 lcd'));
        $this->assertSame('Galaxy S23 Battery', RaAgentTables::part('Galaxy S23', 'Galaxy S23 Battery')); $this->assertSame('Cable', RaAgentTables::part('–', 'Cable'));
    }

    public function test_a_typed_price_is_read_back_then_saved_after_one_yes(): void
    {
        $one = [['change_price', ['part' => 'iPhone 14 OLED screen', 'prices' => [['list' => 'Trade', 'kind' => 'app', 'price' => '45']]]]];
        $r = $this->say('make the iphone 14 screen 45 on the app for trade', null, $one, 'iPhone 14 OLED screen, Sample trade App: £45, was £20. Shall I save it?')->assertOk();
        $chat = $r->json('chat'); $m = collect($r->json('messages'))->last();
        $this->assertSame(['price_ask', 'waiting', '£45.00', '£20.00'], [$m['data']['type'], $m['data']['status'], $m['data']['lines'][0]['price'], $m['data']['lines'][0]['was']]);
        $this->assertSame('£20.00', $this->price('iPhone 14 OLED screen'));
        // Not a yes: nothing is saved, whatever Google says.
        $r = $this->say('hmm what is the battery', $chat, [['change_price', ['agreed' => 'yes']]], 'Saved.');
        $this->assertSame('£20.00', $this->price('iPhone 14 OLED screen'));
        $this->assertStringNotContainsString('Saved', collect($r->json('messages'))->last()['text']);
        $r = $this->say('yes save it', $chat, [['change_price', ['agreed' => 'yes save it']]], 'Saved. It is £45 now.');
        $this->assertSame('£45.00', $this->price('iPhone 14 OLED screen')); $this->assertSame('£20.00', $this->price('iPhone 14 OLED screen', 'Sample retail'));
        $this->assertStringContainsString('Saved', collect($r->json('messages'))->last()['text']);
        $this->assertSame('done', $this->show(['card' => $m['data']['id']])->json('status'));
        // The same yes saves nothing twice.
        $this->say('yes', $chat, [['change_price', ['agreed' => 'yes']]], 'Saved.'); $this->assertNull(RaAgentTables::waiting($this->me));
    }

    public function test_a_spoken_price_and_the_taps_on_its_card(): void
    {
        $new = fn (string $p) => $this->ask('change_price', ['part' => 'iphone 15 battery', 'prices' => [['list' => 'all', 'kind' => 'both', 'price' => $p]]])->assertOk();
        $r = $new('30'); $this->assertCount(4, $r->json('say.read_back')); $this->assertSame('App customers get a message about it.', $r->json('say.also_say'));
        $this->assertArrayHasKey('error', $this->ask('change_price', ['agreed' => 'how much was it before'])->json('say'));
        $this->assertSame('£25.00', $this->price('iPhone 15 Battery'));
        $this->assertCount(4, $this->ask('change_price', ['agreed' => 'yes'])->json('say.saved'));
        $this->assertSame('£30.00', $this->price('iPhone 15 Battery', 'Sample retail', 'Web'));
        $id = $new('31')->json('card.id'); $two = $new('32')->json('card.id');
        $this->assertFalse($this->save(['card' => $id, 'yes' => true])->json('ok')); // a newer one took its place
        $this->assertTrue($this->save(['card' => $two, 'yes' => false])->json('ok'));
        $this->assertFalse($this->save(['card' => $two, 'yes' => true])->json('ok'));
        $this->assertSame('£30.00', $this->price('iPhone 15 Battery'));
        $three = $new('33')->json('card.id'); $this->actingAs($this->other)->postJson('/pos/agent/table/save', ['card' => $three, 'yes' => true])->assertNotFound();
        $this->assertTrue($this->save(['card' => $three, 'yes' => true])->json('ok')); $this->assertSame('£33.00', $this->price('iPhone 15 Battery'));
        $four = $new('34')->json('card.id'); $this->travel(16)->minutes(); $this->assertFalse($this->save(['card' => $four, 'yes' => true])->json('ok'));
        // It says why when it can't, and never guesses between two parts.
        foreach ([['part' => 'Nokia 3310 screen', 'prices' => [['list' => 'all', 'kind' => 'app', 'price' => '5']]], ['part' => 'iphone 15 battery', 'prices' => [['list' => 'Gold', 'kind' => 'app', 'price' => '5']]], ['part' => 'iphone 15 battery', 'prices' => [['list' => 'all', 'kind' => 'app', 'price' => 'cheap']]]] as $bad) $this->assertNotEmpty($this->ask('change_price', $bad)->json('say.error'));
        $this->assertGreaterThan(1, count($this->ask('change_price', ['part' => 'iphone 15', 'prices' => [['list' => 'all', 'kind' => 'app', 'price' => '5']]])->json('say.parts')));
    }

    public function test_customers_waiting_for_approval_stay_on_the_screen_and_need_a_tap(): void
    {
        $r = $this->say('how many customers are waiting for approval', null, [['show_table', ['section' => 'Waiting for approval']]], '3 are waiting. They are on your screen.');
        $sent = json_encode($this->sent); foreach (['Lantern', 'Sample Owner', 'example.test', '07700'] as $t) $this->assertStringNotContainsString($t, $sent);
        $this->assertStringContainsString('"how_many":3', $sent);
        $card = collect($r->json('messages'))->last()['data']; $this->assertSame(['table', 'Waiting for approval', 'pending'], [$card['type'], $card['section'], $card['only']]);
        $this->assertStringNotContainsString('Lantern', (string) DB::table('ra_support_chat_messages')->pluck('data')->implode(' '));
        $t = $this->show($card); $this->assertSame(3, $t->json('total')); $this->assertSame(['approve', 'reject', 'edit', 'delete'], $t->json('rows.0.steps'));
        $ids = array_column($t->json('rows'), 'id');
        // By its number on the screen, with what was said filled in. Nothing is saved by that.
        $r = $this->ask('change_row', ['section' => 'Waiting for approval', 'number' => 2, 'step' => 'approve', 'values' => [['field' => 'Price list', 'value' => 'the trade list']]]);
        $this->assertSame([$ids[1], 'approve'], [$r->json('card.id'), $r->json('card.step')]); $this->assertStringNotContainsString('Corner', json_encode($r->json('say')));
        $f = $this->show(['section' => 'Waiting for approval', 'id' => $ids[1], 'step' => 'approve', 'fill' => $r->json('card.fill')]);
        $list = $f->json('fields.0.value'); $this->assertSame('Sample trade', $f->json('fields.0.options')[$list]); $this->assertSame(3, $this->show($card)->json('total'));
        $this->assertFalse($this->save(['section' => 'Waiting for approval', 'id' => $ids[1], 'step' => 'approve', 'values' => []])->json('ok'));
        $this->assertTrue($this->save(['section' => 'Waiting for approval', 'id' => $ids[1], 'step' => 'approve', 'values' => ['price_list_id' => $list]])->json('ok'));
        $this->assertTrue($this->save(['section' => 'Waiting for approval', 'id' => $ids[0], 'step' => 'reject'])->json('ok'));
        $this->assertTrue($this->save(['section' => 'Waiting for approval', 'id' => $ids[2], 'step' => 'edit', 'values' => ['businessName' => 'Sample New Name']])->json('ok'));
        $this->assertSame([1, 'Sample New Name'], [$this->show($card)->json('total'), $this->show(['section' => 'Waiting for approval', 'id' => $ids[2], 'step' => 'edit'])->json('title')]);
        $this->assertTrue($this->save(['section' => 'Waiting for approval', 'id' => $ids[2], 'step' => 'delete'])->json('ok'));
        $this->assertSame(0, $this->show($card)->json('total'));
    }

    public function test_the_real_service_offers_only_what_it_can_do(): void
    {
        $this->assertFalse((require base_path('config/ra_spt.php'))['verify_steps']);
        RaSptDashboard::use(999999); $this->assertFalse(RaSptDashboard::verifySteps());
        config(['ra_spt.verify_steps' => true]); $this->assertTrue(RaSptDashboard::verifySteps());
    }

    public function test_the_other_rows_save_from_their_own_forms_and_keep_what_is_not_shown(): void
    {
        $id = $this->show(['section' => 'Products', 'q' => 'iphone 13 battery'])->json('rows.0.id');
        $f = $this->show(['section' => 'Products', 'id' => $id, 'step' => 'edit', 'fill' => ['stock' => '45']])->assertOk(); $v = array_column($f->json('fields'), 'value', 'name'); $this->assertSame('45', $v['stock']);
        $this->assertTrue($this->save(['section' => 'Products', 'id' => $id, 'step' => 'edit', 'values' => $v])->json('ok'));
        $this->assertSame('45', array_column($this->show(['section' => 'Products', 'id' => $id, 'step' => 'edit'])->json('fields'), 'value', 'name')['stock']);
        $model = $this->show(['section' => 'Models', 'q' => 'iphone 13'])->json('rows.0.id'); $before = collect(Cache::get('ra_spt_sample:3')['models'])->firstWhere('_id', $model);
        $this->assertTrue($this->save(['section' => 'Models', 'id' => $model, 'step' => 'edit', 'values' => ['name' => 'iPhone 13 X', 'active' => '1']])->json('ok'));
        $after = collect(Cache::get('ra_spt_sample:3')['models'])->firstWhere('_id', $model);
        $this->assertSame(['iPhone 13 X', $before['releaseYear'], $before['categories']], [$after['name'], $after['releaseYear'], $after['categories']]);
        $brand = $this->show(['section' => 'Brands', 'q' => 'samsung'])->json('rows.0.id');
        $this->assertFalse($this->save(['section' => 'Brands', 'id' => $brand, 'step' => 'delete', 'values' => ['confirm_name' => 'Apple']])->json('ok'));
        $this->assertTrue($this->save(['section' => 'Products', 'id' => $id, 'step' => 'delete'])->json('ok')); $this->assertNotContains($id, array_column($this->show(['section' => 'Products', 'q' => 'iphone 13 battery'])->json('rows'), 'id'));
        $order = $this->show(['section' => 'Orders'])->json('rows.0.id'); $v = array_column($this->show(['section' => 'Orders', 'id' => $order, 'step' => 'edit', 'fill' => ['status' => 'shipped']])->json('fields'), 'value', 'name');
        $this->assertTrue(($r = $this->save(['section' => 'Orders', 'id' => $order, 'step' => 'edit', 'values' => $v]))->json('ok'), (string) $r->json('say'));
        $who = $this->show(['section' => 'Customers'])->json('rows.0'); $this->assertSame(['edit', 'suspend'], $who['steps']);
        $this->assertTrue($this->save(['section' => 'Customers', 'id' => $who['id'], 'step' => 'suspend'])->json('ok')); $this->assertSame(['edit', 'reactivate'], $this->show(['section' => 'Customers'])->json('rows.0.steps'));
        $t = $this->show(['section' => 'Support tickets'])->json('rows.0.id'); $this->assertTrue($this->save(['section' => 'Support tickets', 'id' => $t, 'step' => 'reply', 'values' => ['body' => 'Yes you can']])->json('ok'));
        $d = $this->show(['section' => 'New phone sign-ins'])->json('rows.0.id'); $this->assertTrue($this->save(['section' => 'New phone sign-ins', 'id' => $d, 'step' => 'approve'])->json('ok'));
        $this->save(['section' => 'Team', 'id' => $d, 'step' => 'edit'])->assertNotFound();
        $price = $this->show(['section' => 'Prices', 'q' => 'iphone 15 screen'])->json('rows.0.id'); $f = $this->show(['section' => 'Prices', 'id' => $price, 'step' => 'edit'])->json('fields');
        $was = array_column($f, 'was', 'name'); $v = $was; $v[array_key_first($v)] = '61';
        $this->assertTrue($this->save(['section' => 'Prices', 'id' => $price, 'step' => 'edit', 'values' => $v, 'was' => $was])->json('ok'));
        $this->assertSame('£61.00', $this->price('iphone 15 screen', 'Sample retail', 'Web'));
        Http::assertNothingSent();
    }

    public function test_when_google_does_not_answer_she_still_shows_the_table(): void
    {
        $r = $this->say('what are the prices for iphone 14 screen', null, 503, 503, 503)->assertOk(); $m = collect($r->json('messages'))->last();
        $this->assertSame(['table', 'Prices'], [$m['data']['type'], $m['data']['section']]); $this->assertNull($r->json('go'));
        $this->assertSame(1, $this->show($m['data'])->json('total'));
    }
}
