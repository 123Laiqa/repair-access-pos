<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Prices\{RaAccessoryKinds as Kinds, RaAccessorySort as Sort, RaAccessorySuggest as Suggest, RaAccessoryTypes as Types, RaFindAccessories as Find, RaPriceAccessories as A};
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

/** Prices page pictures 34 to 38 of 30 Dec 2026: sort a mixed list, more types, cables and chargers, tablets, categories to add. Made-up shops and prices. */
class RaAccessoryTypesTest extends TestCase
{
    use RefreshDatabase;

    private const U = '/pos/prices/accessories';
    /** name => price. A list as a shop may have it: everything in one category. */
    private const MIX = ['iPhone 15 clear case' => 1000, 'iPhone 14 wallet case' => 2000, 'Samsung S24 tempered glass' => 1200, 'iPhone 14 privacy glass' => 1500, 'USB-C to Lightning cable 1m' => 800, '20W USB-C plug' => 1500, 'Wireless earbuds black' => 2500, 'Car vent holder' => 1200, 'Power bank 10000mAh' => 2200,
        'Pink case new' => 900, 'Cable black' => 500, 'Glass 3 pack' => 700, 'Ring thing' => 300];

    private function shop(string $name, bool $start = false, bool $on = true): object
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false, 'ra_price_page.shops' => 'all', 'ra_price_page.accessory_types.shops' => $on ? 'all' : '0']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => 'retail'])->id;
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $m = $b = [];
        foreach (['Phone' => ['Apple' => ['iPhone 14', 'iPhone 15'], 'Samsung' => ['Galaxy S24']], 'Tablet' => ['Apple' => ['iPad 10']]] as $kind => $brands) {
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $kind] + $now);
            foreach ($brands as $n => $models) {
                $b["$kind $n"] = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => $n] + $now);
                foreach ($models as $x) $m[$x] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $b["$kind $n"], 'device_type' => $kind, 'brand' => $n, 'model' => $x, 'active' => 1] + $now);
            }
        }
        $owner = $u('owner'); if ($start) A::start($shop, $owner->id);
        return (object) ['id' => $shop, 'owner' => $owner, 'cashier' => $u('cashier'), 'm' => $m, 'b' => $b];
    }

    private function category(object $s, string $name, ?int $parent = null): int
    {
        return DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $s->id, 'parent_id' => $parent, 'name' => $name, 'channel' => 'accessories', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function item(object $s, string $name, int $pence, ?int $cat = null, array $more = [], ?int $trade = null): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $s->id, 'name' => $name, 'sku' => 'S'.crc32($name.$s->id), 'category' => 'Accessories', 'price_pence' => $pence, 'trade_price_pence' => $trade, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 1] + $now);
        DB::table('ra_catalog_product_details')->insert($more + ['ra_shop_id' => $s->id, 'product_id' => $id, 'channel' => 'accessories', 'category_id' => $cat] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $s->id, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $s->id)->value('id'), 'ra_product_id' => $id, 'quantity' => 3] + $now);
        return $id;
    }

    /** @return array{object, int, array<string, int>} the shop, its one category, and its items by name */
    private function mixed(string $name): array
    {
        $s = $this->shop($name); $c = $this->category($s, 'Accessories'); $ids = [];
        foreach (self::MIX as $n => $p) $ids[$n] = $this->item($s, $n, $p, $c);
        return [$s, $c, $ids];
    }

    /** What must never change: name, price, stock and the rest of the item, without the category it stands in. */
    private function facts(object $s): array
    {
        return [DB::table('ra_products')->where('ra_shop_id', $s->id)->orderBy('id')->get()->map(fn ($x) => collect((array) $x)->except(['category', 'updated_at'])->all())->all(), DB::table('ra_stocks')->where('ra_shop_id', $s->id)->orderBy('id')->get()->map(fn ($x) => (array) $x)->all()];
    }

    private function where(int $id): string
    {
        $c = DB::table('ra_catalog_categories')->find(DB::table('ra_catalog_product_details')->where('product_id', $id)->value('category_id'));
        return ($c->parent_id ? DB::table('ra_catalog_categories')->where('id', $c->parent_id)->value('name').' / ' : '').$c->name;
    }

    private function cat(object $s, string $name): int
    {
        foreach (A::categories($s->id) as $c) { if ($c['n'] === $name) return $c['id']; foreach ($c['subs'] as $id => $n) if ($n === $name) return $id; }
        $this->fail("No category $name");
    }

    private function page(object $s, array $q): array
    {
        return $this->actingAs($s->owner)->getJson(self::U.'?'.http_build_query($q))->assertOk()->json();
    }

    private function market(string $key, array $p, string $brand = '', string $model = ''): void
    {
        DB::table('ra_market_accessory_prices')->insert(['item_key' => $key, 'brand_key' => $brand, 'model_key' => $model, 'low_pence' => $p[0], 'medium_pence' => $p[1], 'high_pence' => $p[2], 'created_at' => now(), 'updated_at' => now()]);
    }

    private function links(int $id): array
    {
        return DB::table('ra_accessory_model_links')->where('product_id', $id)->orderBy('device_id')->pluck('device_id')->map(fn ($i) => (int) $i)->all();
    }

    public function test_a_name_says_its_place_and_nothing_is_guessed(): void
    {
        $r = fn (string $n) => ($k = Kinds::read($n)) ? trim($k['cat'].' / '.$k['sub'], ' /') : null;
        foreach (['iPhone 15 clear case' => 'Cases and covers / Clear case', 'iPhone 16 slim case' => 'Cases and covers / Slim or patterned case', 'iPhone 15 case with screen protector' => 'Cases and covers / Case and screen protector set', 'iPad 10 case' => 'Cases and covers / Tablet case',
            'iPhone 15 privacy glass 2 pack' => 'Screen protectors / Privacy glass pack', 'Samsung S24 tempered glass' => 'Screen protectors / Tempered glass', 'iPhone 15 back protector' => 'Screen protectors / Back protector', '20W USB-C plug' => 'Chargers and cables / Plug charger', 'Cable black' => 'Chargers and cables / Cable',
            'Wireless charging pad' => 'Chargers and cables / Wireless charger', 'Car charger 20W' => 'Chargers and cables / Car charger', 'HDMI cable' => 'Adapters', 'microSD card 64GB' => 'Memory cards', 'Apple AirTag' => 'Trackers', 'Ring thing' => null, 'Laptop charger 65W' => null, 'iPhone 13 battery' => null] as $n => $want) $this->assertSame($want, $r($n), $n);
        foreach (['USB-C to USB-C cable 1m' => ['USB-C to USB-C', '1m'], 'USB A to Lightning lead 2 metre' => ['USB to Lightning', '2m'], 'USB-C cable 1m' => [null, '1m'], 'USB-C to Lightning cable' => ['USB-C to Lightning', null], 'USB-C to USB-C cable 2.5m' => ['USB-C to USB-C', null]] as $n => $want) $this->assertSame($want, Kinds::box('cable', $n), $n);
        foreach (['20W USB-C plug' => ['15W to 25W', 'plug'], '20W charger with cable' => ['15W to 25W', 'set'], 'iPhone charger' => [null, null], '28W plug' => [null, 'plug']] as $n => $want) $this->assertSame($want, Kinds::box('power', $n), $n);
    }

    public function test_a_mixed_list_is_checked_first_then_sorted_and_only_the_unclear_ones_are_asked(): void
    {
        [$s, $c, $ids] = $this->mixed('Sample Mixed Shop'); $was = $this->facts($s);
        $j = $this->page($s, ['cat' => $c]);
        $this->assertSame([count(self::MIX), null], [$j['sort']['n'], $j['sort']['undo']]);
        // Looking moves nothing.
        $this->get(self::U.'/sort')->assertOk()->assertSee('Sort your accessories')->assertSee('Nothing moves until you press the button');
        $p = Sort::page($s->id);
        $this->assertSame(9, $p['found']);
        $this->assertSame(['Cable black' => 'cable', 'Glass 3 pack' => 'phone', 'Pink case new' => 'phone', 'Ring thing' => 'place'], collect($p['ask'])->pluck('ask', 'n')->sortKeys()->all());
        $this->assertSame([$was, 1], [$this->facts($s), DB::table('ra_catalog_categories')->where('ra_shop_id', $s->id)->count()]);
        // Two answered, two left where they are.
        $this->postJson(self::U.'/sort', ['mark' => $p['mark'], 'answers' => [$ids['Pink case new'] => ['c' => 'Cases and covers', 'v' => (string) $s->m['iPhone 15']], $ids['Cable black'] => ['c' => 'Chargers and cables', 'v' => 'cable:USB to USB-C|1m'], $ids['Glass 3 pack'] => ['c' => 'Screen protectors', 'v' => '']]])->assertOk()->assertExactJson(['sorted' => 11]);
        $this->assertSame($was, $this->facts($s));
        foreach (['iPhone 15 clear case' => 'Cases and covers / Clear case', 'iPhone 14 wallet case' => 'Cases and covers / Wallet case', 'Samsung S24 tempered glass' => 'Screen protectors / Tempered glass', 'USB-C to Lightning cable 1m' => 'Chargers and cables / Cable', '20W USB-C plug' => 'Chargers and cables / Plug charger', 'Wireless earbuds black' => 'Headphones / Wireless earbuds', 'Car vent holder' => 'Car holders', 'Power bank 10000mAh' => 'Power banks',
            'Pink case new' => 'Cases and covers', 'Cable black' => 'Chargers and cables / Cable', 'Glass 3 pack' => 'Accessories', 'Ring thing' => 'Accessories'] as $n => $want) $this->assertSame($want, $this->where($ids[$n]), $n);
        $this->assertSame([[$s->m['iPhone 15']], [$s->m['Galaxy S24']], [$s->m['iPhone 15']], []], [$this->links($ids['iPhone 15 clear case']), $this->links($ids['Samsung S24 tempered glass']), $this->links($ids['Pink case new']), $this->links($ids['Glass 3 pack'])]);
        // The cable stands in its box, and the old list still has the two that were left.
        $box = $this->page($s, ['cat' => $this->cat($s, 'Chargers and cables'), 'sub' => $this->cat($s, 'Cable')]);
        $row = collect($box['rows'])->firstWhere('k', 'USB to USB-C');
        $this->assertSame(['box', 'cable', [$ids['Cable black']]], [$box['mode'], $box['form'], $row['cells']['1m']]);
        $this->assertSame(['Glass 3 pack', 'Ring thing'], collect($this->page($s, ['cat' => $c])['items'])->pluck('n')->sort()->values()->all());
        $this->assertSame(1, (int) DB::table('ra_catalog_categories')->where('id', $c)->value('active'));
        // The website has the same groups.
        $web = A::forWebsite($s->id);
        $this->assertSame(['Cases and covers', 'Clear case', 'model'], [$web['by'][$this->cat($s, 'Clear case')]['n'], $web['by'][$this->cat($s, 'Clear case')]['sub'], $web['by'][$this->cat($s, 'Clear case')]['goes']]);
        $this->assertSame(11, $this->page($s, [])['sort']['undo']['n']);
    }

    public function test_undo_puts_every_item_back_and_nothing_is_deleted(): void
    {
        [$s, $c, $ids] = $this->mixed('Sample Undo Shop');
        A::link($s->id, $ids['iPhone 14 wallet case'], [$s->m['iPhone 15']]); // the shop's own link
        $details = fn () => DB::table('ra_catalog_product_details')->where('ra_shop_id', $s->id)->orderBy('id')->get(['product_id', 'category_id', 'connector', 'box_row', 'box_col'])->map(fn ($x) => (array) $x)->all();
        $text = fn () => DB::table('ra_products')->where('ra_shop_id', $s->id)->orderBy('id')->pluck('category', 'id')->all();
        $was = [$this->facts($s), $details(), $text(), $this->links($ids['iPhone 14 wallet case']), $this->links($ids['iPhone 15 clear case'])];
        $this->actingAs($s->owner);
        $this->postJson(self::U.'/sort', ['mark' => Sort::plan($s->id)['mark'], 'answers' => []])->assertExactJson(['sorted' => 9]);
        // The shop's own choice of phone is kept by the sort.
        $this->assertSame([$s->m['iPhone 15']], $this->links($ids['iPhone 14 wallet case']));
        $made = DB::table('ra_catalog_categories')->where('ra_shop_id', $s->id)->count(); $id = $this->page($s, [])['sort']['undo']['id'];
        $this->post(self::U.'/sort/undo', ['id' => $id])->assertRedirect(self::U)->assertSessionHas('message', '9 items are back where they were.');
        $this->assertSame($was, [$this->facts($s), $details(), $text(), $this->links($ids['iPhone 14 wallet case']), $this->links($ids['iPhone 15 clear case'])]);
        $this->assertSame([$made, ['Accessories']], [DB::table('ra_catalog_categories')->where('ra_shop_id', $s->id)->count(), array_column(A::categories($s->id), 'n')]);
        $this->postJson(self::U.'/sort/undo', ['id' => $id])->assertStatus(422);
        // Sorted again, one item is moved by hand: undo leaves that one.
        $this->postJson(self::U.'/sort', ['mark' => Sort::plan($s->id)['mark'], 'answers' => []])->assertExactJson(['sorted' => 9]);
        $this->postJson(self::U.'/item/'.$ids['Car vent holder'], ['name' => 'Car vent holder', 'c' => $this->cat($s, 'Power banks')])->assertOk();
        $this->post(self::U.'/sort/undo', ['id' => Sort::offer($s->id, [], [])['undo']['id']])->assertSessionHas('message', '8 items are back where they were. 1 you moved yourself stayed where you put it.');
        $this->assertSame(['Power banks', 'Accessories'], [$this->where($ids['Car vent holder']), $this->where($ids['Power bank 10000mAh'])]);
    }

    public function test_an_emptied_old_list_leaves_the_page_but_is_kept_and_a_waiting_price_keeps_it(): void
    {
        $s = $this->shop('Sample Empty Shop'); $c = $this->category($s, 'Accessories'); $this->item($s, 'iPhone 15 clear case', 1000, $c); $this->item($s, 'Power bank 10000mAh', 2000, $c);
        A::prepare($s->id, $s->owner->id);
        Sort::go($s->id, $s->owner->id, Sort::plan($s->id)['mark'], []);
        $this->assertNotContains('Accessories', array_column(A::categories($s->id), 'n'));
        $this->assertSame([1, 1], [(int) DB::table('ra_catalog_categories')->where('id', $c)->value('active'), DB::table('ra_catalog_categories')->where('id', $c)->count()]);
        Sort::undo($s->id, $s->owner->id, (int) DB::table('ra_accessory_sorts')->max('id'));
        $this->assertSame(['Accessories'], array_column(A::categories($s->id), 'n'));
        A::change($s->id, $s->owner->id, ['c' => $c, 'r' => 'New thing', 'new' => true], ['price' => '4']);
        Sort::go($s->id, $s->owner->id, Sort::plan($s->id)['mark'], []);
        $this->assertContains('Accessories', array_column(A::categories($s->id), 'n'));
        $this->assertSame([400], array_column(A::drafts($s->id), 'p'));
    }

    public function test_a_changed_list_a_proper_category_and_computer_things_are_left_alone(): void
    {
        [$s, $c] = $this->mixed('Sample Careful Shop');
        $lap = $this->category($s, 'Laptop accessories'); foreach (['Laptop charger 65W', 'iPhone case for bag', 'USB-C to USB-C cable 1m'] as $n) $this->item($s, $n, 900, $lap);
        $own = $this->category($s, 'Phone cases'); $odd = $this->item($s, 'Power bank 5000mAh', 900, $own); $this->item($s, 'iPhone 15 tough case', 900, $own);
        $p = Sort::plan($s->id); $moved = array_column($p['found'] + $p['ask'], 'n');
        $this->assertSame([], array_values(array_intersect(['Laptop charger 65W', 'USB-C to USB-C cable 1m', 'Power bank 5000mAh', 'iPhone 15 tough case'], $moved)));
        // Cases go into the shop's own "Phone cases"; no second one is made.
        $this->item($s, 'iPhone 14 clear case', 500, $c);
        $this->actingAs($s->owner)->postJson(self::U.'/sort', ['mark' => $p['mark'], 'answers' => []])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(0, DB::table('ra_accessory_sorts')->count());
        $this->postJson(self::U.'/sort', ['mark' => Sort::plan($s->id)['mark'], 'answers' => []])->assertOk();
        $this->assertSame([1, 'Phone cases'], [DB::table('ra_catalog_categories')->where('ra_shop_id', $s->id)->whereNull('parent_id')->where('name', 'like', '%case%')->count(), $this->where($odd)]);
        // A shop with only computer categories is not asked anything.
        $k = $this->shop('Sample Computer Shop'); $x = $this->category($k, 'Computer accessories'); foreach (['Mouse', 'Laptop charger', 'USB-C to USB-C cable 1m', 'Phone case'] as $n) $this->item($k, $n, 900, $x);
        $this->assertSame(0, $this->page($k, [])['sort']['n']);
    }

    public function test_types_are_ticked_named_and_unticked_without_touching_an_item(): void
    {
        $s = $this->shop('Sample Types Shop', true); $cases = $this->cat($s, 'Cases and covers'); $id = $this->item($s, 'iPhone 15 clear case', 1000, $this->cat($s, 'Clear case')); A::link($s->id, $id, [$s->m['iPhone 15']]);
        $at = ['cat' => $cases, 'brand' => $s->b['Phone Apple']]; $names = fn ($j) => array_column($j['columns'], 'n'); $ticks = fn ($j) => array_column($j['ticks'], 'on', 'n');
        $j = $this->page($s, $at);
        $this->assertNotContains('Slim or patterned case', $names($j)); $this->assertNotContains('Tablet case', $names($j));
        $this->assertSame([true, false, false], [$ticks($j)['Clear case'], $ticks($j)['Slim or patterned case'], $ticks($j)['Case and screen protector set']]);
        $this->postJson(self::U.'/types', ['cat' => $cases, 'name' => 'Slim or patterned case', 'on' => true])->assertOk();
        $this->postJson(self::U.'/types', ['cat' => $cases, 'name' => 'Festival case', 'on' => true])->assertOk();
        $j = $this->page($s, $at);
        $this->assertSame([true, true, true], [in_array('Slim or patterned case', $names($j)), in_array('Festival case', $names($j)), $ticks($j)['Slim or patterned case']]);
        // Its suggested price is there at once.
        $this->market('cases: slim or patterned case', [900, 1400, 1900], 'iphone', 'iphone 15');
        $slim = $this->cat($s, 'Slim or patterned case');
        $this->assertSame([900, 1400, 1900], $this->page($s, $at + ['view' => 'suggested'])['m']["c$slim|{$s->m['iPhone 15']}"]);
        // A type with an item keeps its column; one with nothing in it goes, and comes back.
        $was = $this->facts($s);
        $clear = $this->cat($s, 'Clear case'); $tough = $this->cat($s, 'Tough case');
        foreach ([$tough, $slim] as $x) $this->postJson(self::U.'/types', ['cat' => $cases, 'id' => (string) $x, 'on' => false])->assertOk();
        $this->assertSame([], array_intersect(['Tough case', 'Slim or patterned case'], $names($this->page($s, $at))));
        $this->postJson(self::U.'/types', ['cat' => $cases, 'id' => (string) $tough, 'name' => 'Strong case', 'on' => true])->assertOk();
        $this->assertContains('Strong case', $names($this->page($s, $at)));
        $this->postJson(self::U.'/types', ['cat' => $cases, 'id' => (string) $tough, 'name' => 'Clear case', 'on' => true])->assertStatus(422);
        $this->assertSame([$was, $clear], [$this->facts($s), (int) DB::table('ra_catalog_product_details')->where('product_id', $id)->value('category_id')]);
    }

    public function test_unticking_a_type_with_items_only_takes_its_column_away(): void
    {
        $s = $this->shop('Sample Untick Shop', true); $cases = $this->cat($s, 'Cases and covers'); $wallet = $this->cat($s, 'Wallet case'); $id = $this->item($s, 'iPhone 15 wallet case', 1000, $wallet); A::link($s->id, $id, [$s->m['iPhone 15']]); $was = $this->facts($s);
        $this->actingAs($s->owner)->postJson(self::U.'/types', ['cat' => $cases, 'id' => (string) $wallet, 'on' => false])->assertOk();
        $j = $this->page($s, ['cat' => $cases, 'brand' => $s->b['Phone Apple']]);
        $this->assertNotContains('Wallet case', array_column($j['columns'], 'n')); $this->assertFalse(array_column($j['ticks'], 'on', 'n')['Wallet case']);
        $this->assertSame($was, $this->facts($s)); $this->assertSame('Cases and covers / Wallet case', $this->where($id));
        $this->assertArrayHasKey($wallet, A::forWebsite($s->id)['by']);
    }

    public function test_cables_by_length_and_chargers_by_power_with_a_price_that_goes_live(): void
    {
        $s = $this->shop('Sample Cable Shop', true); $root = $this->cat($s, 'Chargers and cables'); $cable = $this->cat($s, 'Cable'); $plug = $this->cat($s, 'Plug charger');
        $this->market('cables: usb-c to usb-c, up to 1.2m', [500, 900, 1300]); $this->market('plug chargers: plug charger with cable, 15w to 25w', [1200, 1900, 2500]); $this->market('cables: 2-in-1 charging cable', [700, 1200, 1500]);
        $j = $this->page($s, ['cat' => $root, 'sub' => $cable, 'view' => 'suggested']);
        $this->assertSame([['Short', '1 metre', '2 metres', '3 metres or more'], 'USB-C to USB-C', 'iPhone 15 and newer, most Android phones'], [array_column($j['columns'], 'n'), $j['rows'][0]['n'], $j['rows'][0]['note']]);
        $this->assertSame([[500, 900, 1300], [700, 1200, 1500]], [$j['m']["c$cable|USB-C to USB-C|1m"], $j['m']["c$cable|2-in-1 cable|1m"]]);
        $this->assertSame([1200, 1900, 2500], $this->page($s, ['cat' => $root, 'sub' => $plug, 'view' => 'suggested'])['m']["c$plug|15W to 25W|set"]);
        $this->postJson(self::U.'/cell', ['c' => $cable, 'r' => 'USB-C to USB-C|1m', 'price' => '9'])->assertOk();
        $this->postJson(self::U.'/cell', ['c' => $cable, 'r' => 'USB-C to USB-B|2m', 'price' => '7'])->assertOk(); // a line of the shop's own
        $this->postJson(self::U.'/cell', ['c' => $plug, 'r' => '15W to 25W|set', 'price' => '19'])->assertOk();
        $this->postJson(self::U.'/cell', ['c' => $cable, 'r' => 'USB-C to USB-C|9m', 'price' => '9'])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_products')->where('ra_shop_id', $s->id)->count());
        A::prepare($s->id, $s->owner->id); $this->assertSame([], A::step($s->id, $s->owner->id, 0)['failed']);
        $this->assertSame(['Plug charger 15W to 25W with cable' => 1900, 'USB-C to USB-B cable, 2 metres' => 700, 'USB-C to USB-C cable, 1 metre' => 900], DB::table('ra_products')->where('ra_shop_id', $s->id)->orderBy('name')->pluck('price_pence', 'name')->map(fn ($p) => (int) $p)->all());
        $rows = collect($this->page($s, ['cat' => $root, 'sub' => $cable])['rows'])->keyBy('k');
        $this->assertSame([1, 1], [count($rows['USB-C to USB-C']['cells']['1m']), count($rows['USB-C to USB-B']['cells']['2m'])]);
        // Columns: one more, one renamed, one put away.
        foreach ([['name' => '5 metres', 'on' => true], ['id' => 'short', 'name' => '20 cm', 'on' => true], ['id' => '3m', 'on' => false]] as $d) $this->postJson(self::U.'/types', ['cat' => $root, 'sub' => $cable] + $d)->assertOk();
        $this->assertSame(['20 cm', '1 metre', '2 metres', '5 metres'], array_column($this->page($s, ['cat' => $root, 'sub' => $cable])['columns'], 'n'));
        // Wireless and car chargers are short lists.
        $w = $this->page($s, ['cat' => $root, 'sub' => $this->cat($s, 'Wireless charger')]);
        $this->assertSame(['any', 5], [$w['mode'], count($w['list'])]);
    }

    public function test_an_old_price_for_a_plug_keeps_its_item_and_is_never_put_in_a_length_or_power(): void
    {
        $s = $this->shop('Sample Old Plug Shop', true, false); // before the switch
        $root = $this->cat($s, 'Chargers'); $cable = $this->cat($s, 'Cable'); $id = $this->item($s, 'Lightning cable', 800, $cable, ['connector' => 'Lightning']);
        $this->actingAs($s->owner)->postJson(self::U.'/cell', ['c' => $cable, 'r' => 'USB-C', 'price' => '6'])->assertOk();
        config(['ra_price_page.accessory_types.shops' => (string) $s->id]);
        $j = $this->page($s, ['cat' => $root, 'sub' => $cable]);
        $this->assertSame(['Chargers', []], [collect($j['cats'])->firstWhere('id', $root)['n'], array_merge(...array_column($j['rows'], 'cells'))]);
        $this->assertSame([$id, "c$cable|USB-C"], $j['lost']); $this->assertSame([800, 600, 'Cable, USB-C'], [$j['items'][$id]['p'], $j['items']["c$cable|USB-C"]['p'], $j['items']["c$cable|USB-C"]['n']]);
        // The waiting one goes live as the item it was typed for, with no length.
        A::prepare($s->id, $s->owner->id); $this->assertSame([], A::step($s->id, $s->owner->id, 0)['failed']);
        $new = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.name', 'Cable, USB-C')->first(['p.price_pence', 'd.box_row', 'd.box_col', 'd.connector']);
        $this->assertSame([600, null, null, 'USB-C'], [(int) $new->price_pence, $new->box_row, $new->box_col, $new->connector]);
        // The check page asks which cable; the answer moves it into the box and nothing else.
        $p = Sort::page($s->id); $this->assertSame([0, 2, true], [$p['found'], count($p['ask']), $p['ask'][0]['fixed']]); $was = $this->facts($s);
        $this->postJson(self::U.'/sort', ['mark' => $p['mark'], 'answers' => [$id => ['c' => 'Chargers and cables', 'v' => 'cable:USB to Lightning|1m']]])->assertOk()->assertExactJson(['sorted' => 1]);
        $row = collect($this->page($s, ['cat' => $root, 'sub' => $cable])['rows'])->firstWhere('k', 'USB to Lightning');
        $this->assertSame([[$id], $was, 'Chargers / Cable'], [$row['cells']['1m'], $this->facts($s), $this->where($id)]);
        // And with the pencil.
        $this->postJson(self::U."/item/$id", ['name' => 'Lightning cable', 'c' => $cable, 'row' => 'USB to Lightning', 'col' => '2m'])->assertOk();
        $this->assertSame(['USB to Lightning', '2m'], array_values((array) DB::table('ra_catalog_product_details')->where('product_id', $id)->first(['box_row', 'box_col'])));
    }

    public function test_tablets_have_their_own_types_and_the_first_price_makes_the_column(): void
    {
        $s = $this->shop('Sample Tablet Shop', false, false); A::start($s->id, $s->owner->id); config(['ra_price_page.accessory_types.shops' => 'all']); // a shop from before
        $cases = $this->cat($s, 'Cases and covers'); $ipad = $s->m['iPad 10'];
        $this->market('tablet accessories: tablet case', [1500, 2500, 3500], 'apple', 'ipad 10');
        $j = $this->page($s, ['cat' => $cases, 'brand' => $s->b['Tablet Apple'], 'view' => 'suggested']); $n = DB::table('ra_catalog_categories')->count();
        $this->assertSame([['Tablet case'], true, '~Cases and covers/Tablet case', 'c~Cases and covers/Tablet case|'.$ipad], [array_column($j['columns'], 'n'), $j['tablets'], $j['columns'][0]['id'], array_key_first($j['m'])]);
        $this->assertNotContains('Tablet case', array_column($this->page($s, ['cat' => $cases, 'brand' => $s->b['Phone Apple']])['columns'], 'n'));
        $this->assertSame($n, DB::table('ra_catalog_categories')->count());
        $r = $this->postJson(self::U.'/cell', ['place' => 'Cases and covers/Tablet case', 'r' => (string) $ipad, 'price' => '25'])->assertOk()->json();
        $t = $this->cat($s, 'Tablet case');
        $this->assertSame([["c$t|$ipad"], $cases], [array_keys($r['items']), $r['cat']]);
        $this->postJson(self::U.'/cell', ['place' => 'Made up/Thing', 'r' => (string) $ipad, 'price' => '25'])->assertStatus(422);
        $this->assertSame([['Tablet case'], ['Tablet case']], [array_column($this->page($s, ['cat' => $cases, 'brand' => $s->b['Tablet Apple']])['columns'], 'n'), array_column($this->page($s, ['cat' => $cases, 'brand' => $s->b['Tablet Apple']])['ticks'], 'n')]);
        $this->assertNotContains('Tablet case', array_column($this->page($s, ['cat' => $cases, 'brand' => $s->b['Phone Apple']])['columns'], 'n'));
    }

    public function test_a_category_to_add_is_made_with_its_first_price(): void
    {
        $s = $this->shop('Sample Add Shop', true); $n = DB::table('ra_catalog_categories')->count(); $this->market('adapters: travel adapter', [500, 800, 1200]);
        $j = $this->page($s, ['add' => 'Adapters', 'view' => 'suggested']);
        $this->assertSame(['any', 'Adapters', 8, ['Adapters', 'Memory cards', 'Stands', 'Watch straps', 'Straps and grips', 'Trackers'], [500, 800, 1200], $n], [$j['mode'], $j['add'], count($j['list']), $j['adds'], $j['m']['c~Adapters/|Travel adapter'], DB::table('ra_catalog_categories')->count()]);
        $c = $this->postJson(self::U.'/cell', ['place' => 'Adapters/', 'r' => 'Travel adapter', 'price' => '8'])->assertOk()->json('cat');
        $j = $this->page($s, ['cat' => $c]);
        $this->assertSame([8, 800, false], [count($j['list']), $j['items']["c$c|Travel adapter"]['p'], in_array('Adapters', $j['adds'], true)]);
        // Filling a whole new one.
        $this->market('trackers: apple airtag', [2500, 2900, 3500]); $q = ['add' => 'Trackers', 'level' => 'medium'];
        $this->postJson(self::U.'/fill', $q + ['go' => false])->assertExactJson(['count' => 1]);
        $t = $this->postJson(self::U.'/fill', $q + ['go' => true])->assertOk()->assertJson(['count' => 1])->json('cat');
        $this->assertSame(2900, A::drafts($s->id)["c$t|Apple AirTag"]['p']);
        $this->postJson(self::U.'/fill', ['add' => 'Nonsense', 'level' => 'low', 'go' => true])->assertStatus(422);
    }

    public function test_find_accessories_has_the_new_types_and_places(): void
    {
        $s = $this->shop('Sample Find Shop', true);
        $rows = collect(Find::page($s->id, Models::models($s->id)));
        foreach (['Slim or patterned case', 'Film', 'Travel adapter', 'Clip-on or wireless microphone'] as $n) $this->assertFalse($rows->firstWhere('n', $n)['on'] ?? null, $n);
        $this->actingAs($s->owner)->get(self::U.'/find')->assertOk();
        $this->postJson(self::U.'/find', ['on' => [$rows->firstWhere('n', 'Slim or patterned case')['k']], 'off' => []])->assertOk();
        $this->assertContains('Slim or patterned case', array_column($this->page($s, ['cat' => $this->cat($s, 'Cases and covers'), 'brand' => $s->b['Phone Apple']])['columns'], 'n'));
    }

    public function test_only_the_shops_own_owner_and_nothing_without_the_switch(): void
    {
        [$s, $c, $ids] = $this->mixed('Sample Mine Shop'); [$o, $oc, $oids] = $this->mixed('Sample Theirs Shop'); $was = $this->facts($o); $mark = Sort::plan($s->id)['mark'];
        $this->actingAs($s->cashier);
        $this->get(self::U.'/sort')->assertNotFound(); $this->postJson(self::U.'/sort', ['mark' => $mark, 'answers' => []])->assertNotFound(); $this->postJson(self::U.'/types', ['cat' => $c, 'name' => 'Film', 'on' => true])->assertNotFound(); $this->postJson(self::U.'/sort/undo', ['id' => 1])->assertNotFound();
        $this->actingAs($s->owner);
        $this->postJson(self::U.'/sort', ['mark' => $mark, 'answers' => [$oids['Ring thing'] => ['c' => 'Power banks']]])->assertStatus(422);
        $this->postJson(self::U.'/sort', ['mark' => $mark, 'answers' => [$ids['Pink case new'] => ['c' => 'Cases and covers', 'v' => (string) $o->m['iPhone 15']]]])->assertStatus(422);
        $this->postJson(self::U.'/types', ['cat' => $oc, 'name' => 'Film', 'on' => true])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_accessory_sorts')->count());
        Sort::go($o->id, $o->owner->id, Sort::plan($o->id)['mark'], []);
        $this->postJson(self::U.'/sort/undo', ['id' => (int) DB::table('ra_accessory_sorts')->max('id')])->assertStatus(422);
        $this->assertSame([$was, 'Power banks'], [$this->facts($o), $this->where($oids['Power bank 10000mAh'])]);
        config(['ra_price_page.accessory_types.shops' => (string) $o->id]);
        foreach (['/sort'] as $u) $this->get(self::U.$u)->assertNotFound();
        $this->postJson(self::U.'/types', ['cat' => $c, 'name' => 'Film', 'on' => true])->assertNotFound();
        $j = $this->page($s, ['cat' => $c]); $this->assertSame([false, false], [isset($j['sort']), isset($j['more'])]);
    }

    public function test_no_trade_price_and_no_source_name_gets_into_the_pages(): void
    {
        [$s, $c] = $this->mixed('Sample Quiet Shop'); $this->item($s, 'iPhone 15 tough case', 1500, $c, [], 4321);
        $this->actingAs($s->owner)->get(self::U.'/sort')->assertOk()->assertDontSee('4321')->assertDontSee('43.21');
        Sort::go($s->id, $s->owner->id, Sort::plan($s->id)['mark'], []);
        $this->assertStringNotContainsString('4321', json_encode(A::forWebsite($s->id)));
        $this->assertStringNotContainsString('4321', json_encode($this->page($s, ['cat' => $this->cat($s, 'Cases and covers')])));
    }

    public function test_the_migration_goes_back_and_the_page_works_without_it(): void
    {
        $s = $this->shop('Sample Back Shop', true); $m = require database_path('migrations/2026_12_31_150000_add_accessory_types_and_sorting.php');
        $m->down(); $this->assertFalse(Kinds::on($s->id));
        $this->assertArrayNotHasKey('more', $this->page($s, []));
        $m->up(); $this->assertTrue(Kinds::on($s->id) && Schema::hasColumn('ra_catalog_product_details', 'box_row'));
        $this->assertTrue($this->page($s, [])['more']);
    }

    public function test_what_is_counted_is_what_the_page_shows(): void
    {
        $s = $this->shop('Sample Count Shop', true, false); foreach (['iPhone 14', 'iPhone 15'] as $m) $this->market('cases: slim or patterned case', [900, 1400, 1900], 'iphone', strtolower($m));
        $this->market('clear case', [900, 1200, 1500], 'iphone', 'iphone 15'); $this->market('cables: usb-c to usb-c, up to 1.2m', [500, 900, 1300]); $this->market('trackers: apple airtag', [2500, 2900, 3500]);
        $count = function () use ($s) { $all = Models::models($s->id); $o = Types::offered($s->id, $all); return array_map(fn ($l) => count(Suggest::market($l, $all, Kinds::on($s->id))), $o); };
        $this->assertSame(['page' => 1, 'tick' => 0], $count());
        config(['ra_price_page.accessory_types.shops' => 'all']);
        $this->assertSame(['page' => 2, 'tick' => 3], $count());
    }
}
