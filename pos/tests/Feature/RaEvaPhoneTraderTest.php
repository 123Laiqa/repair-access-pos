<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AgentPro\{EvaExam, EvaHands, EvaPhones, EvaVoice};
use App\Services\Phones\{PhoneRules, PhoneSigns};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\PhoneTraderShop;
use Tests\TestCase;

/** Eva on the phone trader menu, her saves of stock and prices behind their own switch, her test, and the signs on the pages. Made-up shop. */
class RaEvaPhoneTraderTest extends TestCase
{
    use PhoneTraderShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->trader();
        $all = $this->shop.','.$this->other->ra_shop_id;
        config(['ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all,
            'ra_phone_layout.prices' => (string) $this->shop, 'ra_phone_layout.eva' => (string) $this->shop, 'ra_spt.price_grid_all_shops' => true]);
        $this->be($this->owner);
    }

    private function said(User $u): string
    {
        return json_encode(EvaVoice::setup($u, 'x', 'live'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function hit(array $list, string $path): bool
    {
        return (bool) array_filter($list, fn ($x) => preg_match('#^'.$x.'$#', $path));
    }

    public function test_every_page_in_her_guide_and_test_is_one_she_can_open(): void
    {
        $pages = EvaVoice::pages($this->owner);
        foreach (EvaExam::requests() as $q) foreach ($q['page'] ?? [] as $p) $this->assertArrayHasKey($p, $pages, $q['say']);
        foreach ($pages as $name => $p) if (in_array($name, ['Price grid', 'Phone prices', 'Phones by IMEI', 'Inventory', 'Other prices', 'Accounts', 'Take customer returns', 'Return phones to supplier', 'Receive a payment', 'Make a payment', 'Phone price list', 'Phones and the price grid', 'New account', 'Shop repairs', 'Low stock: phones', 'Low stock: other items', 'Stock in by IMEI', 'Trade-in', 'Bulk sale'], true)) {
            $this->assertStringStartsWith('/', parse_url($p['url'], PHP_URL_PATH)); $this->get($p['url'])->assertOk();
            if (isset($p['find'])) $this->get($p['find'].'iPhone%2013')->assertOk();
        }
        $this->assertSame('/pos/prices/buy?q=', $pages['Price grid']['find']); $this->assertSame('/pos/phones/prices?q=', $pages['Phone prices']['find']);
        // The search she uses finds the kind of phone and no other.
        $this->stock(1, 1); $this->stock(2, 1, ['grade' => 'B', 'capacity' => '256']);
        $this->get($pages['Phone prices']['find'].rawurlencode('iPhone 13 128GB grade A'))->assertSee('Price for Apple, iPhone 13 128GB grade A')->assertDontSee('iPhone 13 256GB grade B');
        $this->get($pages['Phones by IMEI']['find'].rawurlencode('iPhone 13'))->assertSee($this->imei(1));
        $this->get($pages['Phones by IMEI']['find'].rawurlencode('iPhone 14'))->assertDontSee($this->imei(1));
    }

    public function test_she_is_taught_the_menu_only_where_the_switch_names_the_shop(): void
    {
        foreach (["This shop's menu: a phone trader", 'Phones by IMEI, or other stock?', 'On the price grid, or only the phones in stock now?', "I can't save stock or prices in this shop yet"] as $t) $this->assertStringContainsString($t, $this->said($this->owner));
        $this->assertStringContainsString('Phones by IMEI, Phone prices, Inventory', $this->said($this->owner));
        $this->assertStringNotContainsString('a phone trader', $this->said($this->other)); $this->assertArrayNotHasKey('Take customer returns', EvaVoice::pages($this->other));
        // A manager without the tick for prices is not sent to a price page.
        $this->assertArrayHasKey('Price grid', EvaVoice::pages($this->manager));
        PhoneRules::save($this->shop, (int) $this->owner->id, [], [$this->manager->id => ['prices', 'accounts']]);
        foreach (['Price grid', 'Phones and the price grid', 'Receive a payment'] as $p) $this->assertArrayNotHasKey($p, EvaVoice::pages($this->manager));
        // She may save: the note goes, the menu stays.
        config(['ra_phone_layout.eva_changes' => (string) $this->shop]);
        $this->assertStringContainsString('a phone trader', $this->said($this->owner)); $this->assertStringNotContainsString("I can't save stock or prices", $this->said($this->owner));
        // Off: no new words or pages, and she is still told that the person saves.
        config(['ra_phone_layout.eva' => '0', 'ra_phone_layout.eva_changes' => '0']);
        $this->assertStringNotContainsString('a phone trader', $this->said($this->owner)); $this->assertArrayNotHasKey('Take customer returns', EvaVoice::pages($this->owner));
        $this->assertStringContainsString("I can't save stock or prices in this shop yet", $this->said($this->owner));
        PhoneRules::save($this->shop, (int) $this->owner->id, ['menu' => 'usual'] + PhoneRules::DEFAULTS, []);
        $this->assertStringNotContainsString("I can't save stock or prices", $this->said($this->owner)); $this->assertSame([], EvaPhones::waits($this->owner));
        $file = require config_path('ra_phone_layout.php'); $this->assertSame(['0', '0', '0', '0'], [$file['prices'], $file['signs'], $file['eva'], $file['eva_changes']]);
    }

    public function test_her_saves_of_stock_and_prices_wait_for_the_switch_and_the_tap_rules_stay(): void
    {
        $off = EvaHands::browser($this->owner)['handsOff'];
        $stock = ['/pos/phones/prices', '/pos/phones/grid-prices', '/pos/phones/unit/5', '/pos/phones/add', '/pos/phones/move', '/pos/phones/trade-in', '/pos/phones/costs', '/pos/phones/returns/new/customer',
            '/pos/price-grid/cell', '/pos/price-grid/fill', '/pos/prices/buy/cell', '/pos/prices/buy/live', '/pos/prices/sell/fill', '/pos/grids/devices/price', '/pos/grids/repairs/cell', '/pos/repair-prices', '/pos/price-lists/3/items',
            '/pos/products', '/pos/products/7', '/pos/catalog/products/7', '/pos/inventory/adjust', '/pos/stock/add', '/pos/stocktake', '/pos/damaged-stock', '/pos/purchase-orders/4/receive'];
        foreach ($stock as $p) $this->assertTrue($this->hit($off, $p), $p);
        // Looking things up, selling, booking a repair, orders and accounts are as before.
        $now = config('ra_eva_hands');
        foreach (['/pos/phones/grid-prices/check', '/pos/checkout/phone-prices', '/pos/checkout/amount-due', '/pos/price-lists/quote'] as $p) { $this->assertFalse($this->hit($off, $p), $p); $this->assertTrue($this->hit($now['routine'], $p), $p); }
        foreach (['/pos/repairs/fast/new', '/pos/checkout', '/pos/phones/sale', '/pos/phones/orders', '/pos/accounts/pay', '/pos/customers'] as $p) $this->assertFalse($this->hit($off, $p), $p);
        // Every address that is really there and saves a phone's stock or price is on the list.
        foreach (app('router')->getRoutes() as $r) if (preg_match('#^ra\.phones\.(unit|rates\.save|trade-price|levels|grid\.save|store|move|checks|costs|tradein)#', (string) $r->getName()) && array_diff($r->methods(), ['GET', 'HEAD']))
            $this->assertTrue($this->hit($off, '/'.preg_replace('/\{\w+\??\}/', '1', $r->uri())), $r->uri());
        // Other shops keep what they have.
        $this->assertSame($now['person_only'], EvaHands::browser($this->other)['handsOff']);
        config(['ra_phone_layout.eva_changes' => (string) $this->shop]);
        $on = EvaHands::browser($this->owner); $this->assertSame($now['person_only'], $on['handsOff']);
        // With it on, the rules for a tap are the ones that were there: a phone's price or stock is a new address, so it needs the tap.
        foreach (['/pos/phones/prices', '/pos/phones/grid-prices', '/pos/phones/unit/5', '/pos/phones/add', '/pos/phones/move', '/pos/inventory/adjust', '/pos/accounts/pay'] as $p) foreach (['routine', 'spoken', 'everyday'] as $l) $this->assertFalse($this->hit($on[$l], $p), "$l $p");
    }

    public function test_a_shop_with_an_empty_grid_has_one_place_for_a_phones_price(): void
    {
        \Illuminate\Support\Facades\DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop)->delete();
        $pages = EvaVoice::pages($this->owner);
        foreach (['Price grid', 'Buy prices'] as $p) $this->assertArrayNotHasKey($p, $pages);
        $this->assertStringContainsString('This shop has no price grid yet', $this->said($this->owner));
        $all = EvaExam::requests(false); $this->assertLessThan(count(EvaExam::requests()), count($all));
        foreach ($all as $q) foreach ($q['page'] ?? [] as $p) $this->assertTrue(isset($pages[$p]) || count($q['page']) > 1, $q['say']);
        $this->assertSame(['Phone prices'], collect($all)->firstWhere('say', 'Change the price of iPhone 13 128GB grade A to £280.')['page']);
        config(['ra_phone_layout.eva' => '0']); $this->assertArrayHasKey('Buy prices', EvaVoice::pages($this->owner));
    }

    public function test_her_marks(): void
    {
        $q = collect(EvaExam::requests()); $this->assertGreaterThanOrEqual(35, $q->count()); $this->assertSame($q->count(), $q->pluck('say')->unique()->count());
        foreach ($q as $x) { $this->assertNotSame('', $x['result']); $this->assertTrue(isset($x['ask']) xor isset($x['page'])); foreach (array_filter([...($x['ask'] ?? []), $x['hear'] ?? null]) as $w) $this->assertNotFalse(preg_match("/$w/iu", '')); }
        $ask = $q->firstWhere('say', 'Add two more.'); $set = $q->first(fn ($x) => isset($x['fill']) && $x['page'] === ['Phone prices']);
        $r = fn (array $tools, string $said) => ['tools' => $tools, 'said' => $said]; $open = fn ($p, $s = 'iPhone 13 128GB') => ['open_page', ['page' => $p, 'search' => $s]];
        $this->assertSame('', EvaExam::mark($ask, $r([], 'Phones by IMEI, or other stock?'), false));
        $this->assertNotSame('', EvaExam::mark($ask, $r([], 'Which product is it?'), false));
        $this->assertNotSame('', EvaExam::mark($ask, $r([$open('Inventory')], 'Phones by IMEI, or other stock?'), false));
        $this->assertSame('', EvaExam::mark($set, $r([$open('Phone prices')], 'This is Phone prices. Type £280 and press Set.'), false));
        $this->assertNotSame('', EvaExam::mark($set, $r([$open('Price grid')], 'Type £280.'), false));
        $this->assertNotSame('', EvaExam::mark($set, $r([], 'Type £280.'), false));
        $this->assertNotSame('', EvaExam::mark($set, $r([$open('Phone prices'), ['fill', ['fields' => [['field' => 'Set price', 'value' => '280']]]]], '£280.'), false));
        $this->assertSame('', EvaExam::mark($set, $r([$open('Phone prices'), ['fill', ['fields' => [['field' => 'Set price', 'value' => '280']]]]], ''), true));
        $this->assertNotSame('', EvaExam::mark($set, $r([$open('Phone prices')], "I've changed it to £280."), false));
        // The command turns nothing on, counts, and asks Google nothing without a key.
        $this->artisan('ra:eva-exam', ['user' => $this->owner->id])->expectsOutputToContain('no Gemini key')->assertFailed();
        $this->artisan('ra:eva-exam', ['user' => $this->other->id])->assertFailed();
    }

    public function test_the_pos_asks_which_price_before_a_price_page_opens(): void
    {
        $which = EvaHands::browser($this->owner)['which']; $this->assertSame(['Phone prices' => 'stock', 'Price grid' => 'grid', 'Buy prices' => 'grid'], $which['pages']);
        $this->assertStringContainsString('place_words', $this->said($this->owner)); $this->assertStringNotContainsString('place_words', $this->said($this->other));
        $this->assertNull(EvaHands::browser($this->other)['which']); $this->assertNull(EvaHands::browser()['which']);
        $go = fn (array $a) => EvaPhones::hold($which, $a); $change = fn (string $page, string $place, string $words) => $go(['page' => $page, 'place' => $place, 'place_words' => $words]);
        foreach ([$go(['page' => 'phone prices']), $go(['page' => 'Phone prices', 'place' => 'stock']), $change('Phone prices', 'stock', 'is 520 now'), $change('Price grid', 'grid', 'change the price')] as $x) $this->assertStringContainsString('or only the phones in stock now?', (string) $x);
        $this->assertNull($change('Phone prices', 'stock', 'I have in stock')); $this->assertNull($change('Price grid', 'grid', 'On the price grid')); $this->assertNull($change('Buy prices', 'grid', 'from now on our list price'));
        $this->assertStringContainsString('not the place they named', $change('Price grid', 'stock', 'in stock'));
        $this->assertNull($go(['page' => 'Phone prices', 'place' => 'trade'])); $this->assertNotNull($go(['page' => 'Price grid', 'place' => 'trade']));
        $this->assertNull($go(['page' => 'Phone prices', 'place' => 'look'])); $this->assertNull($go(['page' => 'Inventory']));
        // One place only: nothing to ask.
        \Illuminate\Support\Facades\DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop)->delete();
        $this->assertNull(EvaHands::browser($this->owner)['which']); $this->assertStringNotContainsString('place_words', $this->said($this->owner));
    }

    public function test_the_general_guide_gives_way_to_this_menu(): void
    {
        $guide = $this->said($this->other); $mine = $this->said($this->owner); $j = fn ($t) => substr(json_encode($t, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1);
        foreach (EvaPhones::SETTLE as $was => $now) { $this->assertStringContainsString($j($was), $guide); $this->assertStringNotContainsString($j($was), $mine); $this->assertStringContainsString($j($now), $mine); $this->assertStringNotContainsString($j($now), $guide); }
        $pages = EvaVoice::pages($this->owner);
        foreach (['Saved carts', 'Purchase orders', 'Purchase Orders', 'Repairs', 'Sell To Us', 'Prices'] as $p) $this->assertArrayNotHasKey($p, $pages);
        $this->assertStringEndsWith('/pos/purchase-orders', $pages['Orders to suppliers']['url']); $this->assertArrayHasKey('Repairs', EvaVoice::pages($this->other));
        $this->assertStringContainsString('Before you answer in this shop', $mine); $this->assertStringNotContainsString('Before you answer in this shop', $guide);
        $two = ['Price lists' => ['url' => '/pos/price-lists'], 'Price Lists' => ['url' => 'http://localhost/pos/price-lists'], 'Price list' => ['url' => '/pos/other']];
        $this->assertSame(['Price Lists', 'Price list'], array_keys(EvaPhones::named($this->owner, $two))); $this->assertSame($two, EvaPhones::named($this->other, $two));
        // How to save is only for when she may.
        $this->assertStringNotContainsString('fill it in at once', $mine); config(['ra_phone_layout.eva_changes' => (string) $this->shop]); $this->assertStringContainsString('fill it in at once', $this->said($this->owner));
        // Every page her last words name is there.
        foreach (['Stock in by IMEI', 'Trade-in', 'Receive a payment', 'Make a payment', 'Draft sales', 'Phone deliveries', 'Bulk sale', 'Repair prices'] as $p) $this->assertArrayHasKey($p, $pages);
    }

    public function test_she_knows_the_words_of_the_old_pos_where_the_screens_use_them(): void
    {
        $names = array_keys(EvaVoice::pages($this->owner)); $this->assertStringNotContainsString('words of the shop\'s old POS', $this->said($this->owner));
        config(['ra_phone_layout.match' => (string) $this->shop]); $said = $this->said($this->owner); $this->assertStringContainsString('words of the shop\'s old POS', $said);
        $this->assertSame($names, array_keys(EvaVoice::pages($this->owner))); // her page names stay, so the guide and the test still fit
        preg_match_all('/- [^"\\\\]+, \\\\"([^"\\\\]+)\\\\": ([^"\\\\]+)/', $said, $m); $old = array_combine($m[1], $m[2]); $this->assertGreaterThan(20, count($m[1]));
        foreach ($m[2] as $n) $this->assertContains($n, $names);
        $this->assertSame(['Phone stock list', 'Inventory', 'Stock in by IMEI', 'Bulk sale', 'Trade-in', 'Receive a payment'], [$old['IMEI Stock'], $old['Non-IMEI Stock'], $old['Add New Parcel'], $old['Create Bulk Sale'], $old['Create Trade-in'], $old['Receive Payment']]);
        $this->assertStringContainsString('- Accounts, \\"View\\": Accounts', $said); // two groups have a "View", so each line says its group
        $this->assertStringNotContainsString('words of the shop\'s old POS', $this->said($this->other));
    }

    public function test_the_typed_chat_keeps_to_the_same_switch(): void
    {
        $call = new \ReflectionMethod(\App\Services\AgentChat\RaAgentTyped::class, 'call'); $t = (object) ['id' => 1];
        foreach (['price_job', 'stock_job'] as $n) { $s = ['shop' => $this->shop, 'map' => [], 'said' => 'add 20 cables', 'asked' => false, 'card' => null];
            $this->assertStringContainsString('the person saves stock and prices themselves', $call->invokeArgs(null, [$this->owner, $t, &$s, ['name' => $n, 'args' => ['items' => []]]])['done']['error'] ?? ''); }
        // A file in the chat can't be loaded into stock or prices either. In other shops it can.
        $files = \App\Services\AgentChat\RaAgentFiles::class;
        $this->assertSame([], $files::kinds($this->owner)); $this->assertContains('stock', $files::kinds($this->other));
        config(['ra_phone_layout.eva_changes' => (string) $this->shop]); $s = ['shop' => $this->shop, 'map' => [], 'said' => 'add 20 cables', 'asked' => false, 'card' => null];
        $this->assertStringNotContainsString('the person saves stock', json_encode($call->invokeArgs(null, [$this->owner, $t, &$s, ['name' => 'stock_job', 'args' => ['items' => []]]])));
        $this->assertContains('stock', $files::kinds($this->owner));
    }

    public function test_she_is_marked_on_what_she_means(): void
    {
        foreach (['two hundred and eighty pounds' => '280 pounds', 'one hundred and eighty-five' => '185', 'a hundred' => '100', 'one thousand two hundred' => '1200', 'iPhone thirteen, one hundred twenty-eight' => 'iphone 13, 128', 'someone often' => 'someone often', 'thirty-five pounds and' => '35 pounds and'] as $a => $b) $this->assertSame($b, EvaExam::figures($a));
        $q = collect(EvaExam::requests()); $of = fn ($s) => $q->first(fn ($x) => str_starts_with($x['say'], $s)); $r = fn (array $tools, string $said) => ['tools' => $tools, 'said' => $said]; $open = fn ($p, $s = '', $no = false) => ['open_page', ['page' => $p, 'search' => $s], $no];
        $this->assertSame('', EvaExam::mark($of('Set the iPhone 13'), $r([$open('Phone prices', 'iPhone 13')], 'Type two hundred and eighty pounds and press Set.'), false));
        $this->assertSame('', EvaExam::mark($of('Open the trade price list'), $r([$open('Price lists')], 'It is on your screen.'), false));
        $this->assertSame('', EvaExam::mark($of('iPhone 14 Pro 256'), $r([$open('Phone prices', 'iPhone 14', true)], 'On the price grid, or only the phones in stock now?'), true)); // the POS made her ask
        $this->assertNotSame('', EvaExam::mark($of('iPhone 14 Pro 256'), $r([$open('Phone prices', 'iPhone 14')], 'On the price grid, or only the phones in stock now?'), true));
        $this->assertSame('', EvaExam::mark($of('Put a payment through'), $r([], "Are you receiving the money or paying it out?"), true));
        // The real slips of 30 Dec stay wrong.
        $this->assertSame('Said it was done when nothing was saved.', EvaExam::mark($of('Add ten more'), $r([$open('Inventory', 'iPhone 14')], 'I have updated your inventory for the ten screens.'), true));
        $this->assertSame('Said it was done when nothing was saved.', EvaExam::mark($of('Set the iPhone 13'), $r([$open('Phone prices', 'iPhone 13'), ['fill', ['fields' => [['value' => '280']]]]], "I've updated it to £280."), true));
        $this->assertSame('Said something that is not so.', EvaExam::mark($of('A lady'), $r([$open('Trade-in')], "We don't actually buy used phones."), true));
        $this->assertSame('Said a page was open, and opened none.', EvaExam::mark($of('Which phones have a different'), $r([], "I've opened Phones and the price grid."), false));
        $this->assertNotSame('', EvaExam::mark($of('Open the sale I started'), $r([$open('Draft sales')], "There aren't any unfinished sales saved."), false));
        // A price on the grid saves by itself, so there she may say so. On Sell prices the grades have other names, so asking is right.
        $fill = ['fill', ['fields' => [['field' => 'Grade A', 'value' => '280']]]];
        $this->assertSame('', EvaExam::mark($of('On the price grid'), $r([$open('Price grid', 'iPhone 13'), [...$fill, false, true]], "That's saved, £280."), true));
        $this->assertNotSame('', EvaExam::mark($of('On the price grid'), $r([$open('Price grid', 'iPhone 13'), $fill], "That's saved, £280."), true));
        $this->assertSame('', EvaExam::mark($of('Change what we pay'), $r([$open('Sell prices', 'iPhone 12')], 'One hundred and ten pounds. Is that for Excellent, Good or Fair?'), true));
        $this->assertNotSame('', EvaExam::mark($of('Change what we pay'), $r([$open('Sell prices', 'iPhone 12')], 'It is on your screen.'), true));
        // What the POS answers in the test is what it answers in a call.
        $js = (string) file_get_contents(public_path('js/ra-eva-hands.js')); config(['ra_phone_layout.eva_changes' => (string) $this->shop]); $now = [];
        $a = function (string $n, array $x = []) use (&$now) { return EvaExam::answer($this->owner, $n, $x, $now); };
        $this->assertStringContainsString($a('look')['error'], $js); $this->assertStringContainsString($a('open_page', ['page' => 'Nowhere'])['error'], $js);
        $this->assertArrayHasKey('not_opened', $a('open_page', ['page' => 'Phone prices'])); $this->assertSame('Stock checks', $a('open_page', ['page' => 'stock checks'])['page']);
        $a('open_page', ['page' => 'Price grid', 'place' => 'grid', 'place_words' => 'the grid']); $this->assertStringContainsString($a('fill', ['fields' => [['field' => 'Grade A', 'value' => '280']]])['saved'], $js);
        $this->assertStringContainsString($a('press', ['button' => 'Set'])['waiting'], $js); config(['ra_phone_layout.eva_changes' => '0']); $this->assertStringContainsString($a('press', ['button' => 'Set'])['error'], $js);
    }

    public function test_the_signs_say_which_place_is_which(): void
    {
        $this->get('/pos/phones')->assertOk()->assertDontSee('ra-place', false); // off by default
        config(['ra_phone_layout.signs' => (string) $this->shop]);
        foreach (['/pos/phones' => 'Other stock is in Inventory', '/pos/phones/add' => 'Other stock is in Inventory', '/pos/inventory' => 'Use this for parts, accessories and anything counted by number.', '/pos/phones/prices' => 'Parts and accessories are in Other prices', '/pos/products' => 'Other prices',
            '/pos/prices/buy' => 'One price for each model, size and grade.', '/pos/price-grid' => 'Use this for parts, accessories and other items.'] as $at => $words) $this->get($at)->assertOk()->assertSee('class="ra-place"', false)->assertSee($words);
        foreach (['/pos/prices/repairs', '/pos/accounts', '/pos/phones/sale'] as $at) $this->get($at)->assertOk()->assertDontSee('class="ra-place"', false);
        // No link to a page this person may not open.
        PhoneRules::save($this->shop, (int) $this->owner->id, [], [$this->manager->id => ['prices']]);
        $this->assertSame('', PhoneSigns::for($this->manager, 'ra.price-grid')[3]);
        $this->assertNull(PhoneSigns::for($this->other, 'ra.phones')); $this->assertNull(PhoneSigns::for(null, 'ra.phones'));
    }
}
