<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Sheet, RaScreenTypes as Types};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Repair price sheet, one-model screens, and buying the part. Sample shops, sellers and prices only. */
class RaRepairPriceSheetTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $trader; private int $branch; private User $owner; private array $m = []; private array $p = []; private int $item; private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->makeShop('Fix Shop');
        $this->trader = $this->makeShop('Sample Trade Parts', 'trade');
        $this->owner = $this->person('owner', $this->shop);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => true])->id;
        config(['ra_repair_prices.shops' => (string) $this->shop, 'ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true, 'ra_supplier_catalogue.enabled' => true]);
        foreach ([['Sony', 'Xperia 5'], ['Apple', 'iPhone 16'], ['Apple', 'iPhone 17 Pro'], ['Zen', 'Zen 1'], ['Samsung', 'Galaxy S24'], ['Apple', 'iPhone 17 Pro Max'], ['Apple', 'iPad 10']] as [$b, $n]) $this->m[$n] = $this->device($this->shop, $b, $n);

        DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $this->trader, 'ra_shop_id' => $this->shop, 'pos_enabled' => true, 'offer_parts' => true] + $this->now());
        $store = RaBranch::create(['ra_shop_id' => $this->trader, 'name' => 'Store', 'is_active' => true])->id;
        foreach ([['max', 'iPhone 17 Pro Max OLED Screen', 7000, 3], ['pro', 'OLED Screen for iPhone 17 Pro', 6400, 3], ['glass', 'iPhone 17 Pro Max Screen Protector', 200, 9], ['old', 'iPhone 17 Pro Max Battery', 2200, 0]] as [$k, $n, $price, $qty]) {
            $this->p[$k] = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->trader, 'sku' => 'T-'.$k, 'name' => $n, 'category' => 'Parts', 'price_pence' => 9999, 'trade_price_pence' => $price, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => 1] + $this->now());
            DB::table('ra_stocks')->insert(['ra_shop_id' => $this->trader, 'ra_branch_id' => $store, 'ra_product_id' => $this->p[$k], 'quantity' => $qty] + $this->now());
        }
        $this->supplier = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Example Spares'] + $this->now());
        $this->item = DB::table('ra_supplier_catalogue_items')->insertGetId(['ra_shop_id' => $this->shop, 'ra_po_supplier_id' => $this->supplier, 'supplier_sku' => 'E1', 'name' => 'LCD display', 'compatible' => 'iPhone 17 Pro Max', 'cost_pence' => 6600, 'stock_status' => 'in_stock', 'active' => 1] + $this->now());
    }

    private function now(): array { return ['created_at' => now(), 'updated_at' => now()]; }

    private function makeShop(string $n, string $mode = 'retail'): int
    {
        return RaShop::create(['name' => $n, 'slug' => Str::slug($n), 'contact_email' => Str::slug($n).'@example.test', 'status' => 'approved', 'business_mode' => $mode])->id;
    }

    private function person(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => "$role$shop@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function device(int $shop, string $brand, string $model, string $type = 'Mobile Phones'): int
    {
        $t = DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('name', $type)->value('id') ?? DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $type] + $this->now());
        $b = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $t)->where('name', $brand)->value('id') ?? DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $t, 'name' => $brand] + $this->now());
        return DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => $brand, 'model' => $model, 'device_type' => $type, 'device_type_id' => $t, 'device_brand_id' => $b, 'active' => 1] + $this->now());
    }

    private function market(string $model, string $repair, int $low, int $mid, int $high): void
    {
        DB::table('ra_market_repair_prices')->insert(['brand_key' => 'iphone', 'model_key' => $model, 'repair_key' => $repair, 'low_pence' => $low, 'medium_pence' => $mid, 'high_pence' => $high] + $this->now());
    }

    private function row(string $model, string $repair): ?array
    {
        $id = $this->m[$model];
        return collect(Sheet::rows($this->shop, Sheet::models($this->shop)->where('id', $id)->values())[$id])->firstWhere('repair', $repair);
    }

    private function price(string $model, string $repair, string $value)
    {
        return $this->actingAs($this->owner)->postJson('/pos/grids/repairs/cell', ['device_id' => $this->m[$model], 'repair' => $repair, 'value' => $value]);
    }

    public function test_only_named_shops_get_the_sheet_and_only_owners_and_managers(): void
    {
        $this->actingAs($this->owner)->get('/pos/grids/repairs')->assertOk()->assertSee('Type a price and press Enter')->assertSee('Market prices are not loaded yet');
        $this->actingAs($this->owner)->get('/pos/grids/repairs?grid=1')->assertOk()->assertSee('Add a repair column');
        foreach (['', '/find', '/model/'.$this->m['iPhone 16']] as $p) $this->actingAs($this->person('cashier'.strlen($p), $this->shop)->forceFill(['ra_role' => 'cashier']))->get('/pos/grids/repairs'.$p)->assertNotFound();
        config(['ra_repair_prices.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/grids/repairs')->assertOk()->assertSee('Add a repair column');
        $this->actingAs($this->owner)->get('/pos/grids/repairs/find')->assertNotFound();
        $this->actingAs($this->owner)->postJson('/pos/grids/repairs/fill', ['brand' => 'iPhone', 'level' => 'low', 'go' => 1])->assertNotFound();
    }

    public function test_brands_follow_the_owners_order_and_the_newest_biggest_model_is_first(): void
    {
        $models = Sheet::models($this->shop);
        $this->assertSame(['iPhone', 'Samsung', 'Sony', 'Apple', 'Zen'], $models->pluck('brand')->unique()->values()->all());
        $this->assertSame(['iPhone 17 Pro Max', 'iPhone 17 Pro', 'iPhone 16'], $models->where('brand', 'iPhone')->pluck('model')->values()->all());
        $this->actingAs($this->owner)->get('/pos/grids/repairs/find')->assertSeeInOrder(['Which device is it?', 'iPhone', 'Samsung', 'Sony', 'Zen']);
        $this->actingAs($this->owner)->get('/pos/grids/repairs/find?type=phone&brand=iPhone')->assertSee('Which iPhone?')->assertSeeInOrder(['iPhone 17 Pro Max', 'iPhone 16']);
        $this->actingAs($this->owner)->get('/pos/grids/repairs?q=galaxy')->assertSee('Galaxy S24')->assertDontSee('iPhone 16<', false);
    }

    public function test_a_typed_price_is_the_one_the_till_uses_and_empty_only_hides_it(): void
    {
        $this->assertSame(['Screen', 'Battery', 'Back glass', 'Charging port', 'Camera'], array_column(Sheet::rows($this->shop, Sheet::models($this->shop))[$this->m['iPhone 16']], 'repair'));
        $this->price('iPhone 16', 'Screen', '£129')->assertOk()->assertJson(['display' => '129.00']);
        $this->assertSame(12900, (int) DB::table('ra_repair_services')->where('ra_shop_id', $this->shop)->where('device_id', $this->m['iPhone 16'])->value('price_pence'));
        $this->assertSame(12900, $this->row('iPhone 16', 'Screen')['price']);
        $data = $this->actingAs($this->owner)->get('/pos/grids/repairs?empty=1')->assertOk()->viewData('rows');
        $this->assertNotContains('Screen', array_column($data[$this->m['iPhone 16']], 'repair'));
        $this->price('iPhone 16', 'Screen', 'abc')->assertStatus(422);
        // A repair the shop switched off stays off the sheet, and is not offered again as an empty row.
        DB::table('ra_repair_services')->where('ra_shop_id', $this->shop)->update(['is_active' => 0]);
        $this->assertNull($this->row('iPhone 16', 'Screen'));
    }

    public function test_a_repair_not_on_the_list_gets_an_empty_row_and_is_kept_once_it_has_a_price(): void
    {
        $at = '/pos/grids/repairs?q=iPhone+16&add[]=Rear+camera+replacement&add[]=screen&add[]=%3Cb%3E&add[][x]=1';
        $h = $this->actingAs($this->owner)->get($at)->assertOk()->assertSee('Your price, iPhone 16, Rear camera replacement')->assertDontSee('<b>"', false)->getContent();
        $this->assertSame(1, preg_match_all('/aria-label="Your price, iPhone 16, screen"/i', $h)); // already there: not added twice
        $this->assertNull($this->row('iPhone 16', 'Rear camera replacement'));
        $this->price('iPhone 16', 'Rear camera replacement', '80')->assertOk();
        $this->assertSame(8000, $this->row('iPhone 16', 'Rear camera replacement')['price']);
    }

    public function test_market_prices_show_and_fill_only_empty_prices_after_counting(): void
    {
        $this->market('iphone 17 pro max', 'screen', 22000, 25000, 29000);
        $this->market('iphone 17 pro max', 'battery', 7500, 8900, 11000);
        $this->market('iphone 17 pro', 'screen', 20000, 22900, 27000);
        $this->price('iPhone 17 Pro Max', 'Screen', '260')->assertOk();
        $this->actingAs($this->owner)->get('/pos/grids/repairs')->assertSee('£250')->assertSee('id="fill"', false);
        $ask = ['brand' => 'iPhone', 'level' => 'medium'];
        $this->actingAs($this->owner)->postJson('/pos/grids/repairs/fill', $ask + ['go' => 0])->assertOk()->assertJson(['empty' => 2]);
        $this->assertNull($this->row('iPhone 17 Pro Max', 'Battery')['price']);
        $this->actingAs($this->owner)->postJson('/pos/grids/repairs/fill', $ask + ['go' => 1])->assertOk()->assertJson(['done' => 2, 'left' => 0]);
        $this->assertSame([26000, 8900, 22900], [$this->row('iPhone 17 Pro Max', 'Screen')['price'], $this->row('iPhone 17 Pro Max', 'Battery')['price'], $this->row('iPhone 17 Pro', 'Screen')['price']]);
        // Two kinds of screen: one market price can't say which, so neither shows it.
        $this->price('iPhone 17 Pro', 'Screen copy', '99')->assertOk();
        $this->assertNull($this->row('iPhone 17 Pro', 'Screen copy')['market']);
    }

    public function test_parts_go_to_the_right_model_and_repair(): void
    {
        $all = Sheet::models($this->shop);
        $parts = RaPartSellers::parts($this->shop, $all, $all);
        $this->assertSame([[6600, 'Example Spares'], [7000, 'Sample Trade Parts']], array_map(fn ($p) => [$p['pence'], $p['name']], $parts[$this->m['iPhone 17 Pro Max']]['screen']));
        $this->assertSame([6400], array_column($parts[$this->m['iPhone 17 Pro']]['screen'], 'pence'));
        $this->assertSame('out', $parts[$this->m['iPhone 17 Pro Max']]['battery'][0]['stock']);
        $this->assertArrayNotHasKey($this->m['iPhone 16'], $parts);
        $names = [1 => 'iphone 13', 2 => 'iphone 13 pro', 3 => 'iphone 1', 4 => 'galaxy s21+', 5 => 'galaxy s21'];
        $this->assertSame([], RaPartSellers::fits('iPhone 13 Pro Max battery', $names));
        $this->assertSame([2, 1], RaPartSellers::fits('Battery iPhone 13 Pro / iPhone 13', $names));
        $this->assertSame([4], RaPartSellers::fits('Galaxy S21+ screen', $names));
        foreach (['Screen protector' => null, 'Front camera' => null, 'Rear camera' => 'camera', 'Battery cover' => 'back glass', 'Charging port flex' => 'charging port', 'LCD Screen (OLED)' => 'screen', 'Water damage' => null] as $n => $k) $this->assertSame($k, Sheet::kind($n), $n);
        // The trader stops offering parts: their prices go at once.
        DB::table('ra_trade_shop_links')->update(['offer_parts' => false]);
        $this->assertSame(['Example Spares'], array_column(RaPartSellers::sellers($this->shop), 'name'));
    }

    public function test_buying_from_a_trade_supplier_sends_one_order_at_the_price_shown(): void
    {
        $id = 't'.$this->trader.'-'.$this->p['max'];
        $buy = ['part' => $id, 'qty' => 2, 'pence' => 7000, 'key' => Str::random(32)];
        $this->actingAs($this->owner)->postJson('/pos/grids/repairs/buy', ['pence' => 6900] + $buy)->assertStatus(422)->assertSee('The price is now');
        $this->actingAs($this->owner)->postJson('/pos/grids/repairs/buy', ['part' => 't'.$this->trader.'-'.$this->p['old'], 'pence' => 2200] + $buy)->assertStatus(422); // out of stock
        $this->assertSame(0, DB::table('ra_trade_orders')->count());
        foreach ([1, 2] as $again) $this->actingAs($this->owner)->postJson('/pos/grids/repairs/buy', $buy)->assertOk()->assertJson(['sent' => true]);
        $this->assertSame([14000, 'requested', $this->trader], [(int) DB::table('ra_trade_orders')->sole()->total_pence, DB::table('ra_trade_orders')->sole()->status, (int) DB::table('ra_trade_orders')->sole()->trader_shop_id]);
        $rows = $this->actingAs($this->owner)->get('/pos/grids/repairs/model/'.$this->m['iPhone 17 Pro Max'])->assertOk()->viewData('rows');
        $this->assertTrue(collect($rows[0]['parts'])->firstWhere('id', $id)['done']['sent']); // still shown as ordered after a refresh
        // Another shop has no link to this trader.
        $far = $this->makeShop('Far Shop');
        config(['ra_repair_prices.shops' => 'all']);
        $this->actingAs($this->person('owner', $far))->postJson('/pos/grids/repairs/buy', ['key' => Str::random(32)] + $buy)->assertStatus(422);
        $this->actingAs($this->person('manager', $far))->get('/pos/grids/repairs/model/'.$this->m['iPhone 16'])->assertNotFound();
        $this->assertSame(1, DB::table('ra_trade_orders')->count());
    }

    public function test_buying_from_a_price_list_makes_one_draft_and_sends_nothing(): void
    {
        $buy = ['part' => 's'.$this->supplier.'-'.$this->item, 'qty' => 3, 'pence' => 6600, 'key' => Str::random(32), 'branch' => $this->branch];
        $this->actingAs($this->owner)->postJson('/pos/grids/repairs/buy', ['branch' => 999] + $buy)->assertForbidden();
        foreach ([1, 2] as $again) $this->actingAs($this->owner)->postJson('/pos/grids/repairs/buy', $buy)->assertOk()->assertJson(['sent' => false]);
        $this->assertSame('draft', DB::table('ra_purchase_orders')->sole()->status);
        $this->assertSame([3, 6600], [(int) DB::table('ra_purchase_order_lines')->sole()->quantity, (int) DB::table('ra_purchase_order_lines')->sole()->unit_cost_pence]);
        $this->assertSame([$buy['part']], array_keys(RaPartSellers::onOrder($this->shop, [$buy['part'], 't'.$this->trader.'-'.$this->p['max']])));
    }

    public function test_the_one_price_page_shows_an_invited_shop_only_its_own_trader(): void
    {
        config(['ra_price_page.shops' => (string) $this->shop, 'ra_price_grids.enabled' => true]);
        DB::table('ra_trade_shop_links')->update(['kind' => 'supplier']);
        $brand = DB::table('ra_catalog_devices')->where('id', $this->m['iPhone 16'])->value('device_brand_id');
        $see = fn () => $this->actingAs($this->owner)->getJson('/pos/prices/repairs?view=suggested&brand='.$brand)->assertOk();
        $all = $see()->json('trade');
        $this->assertEqualsCanonicalizing(['Sample Trade Parts', 'Example Spares'], array_column($all['sellers'], 'n'));
        $this->assertSame([7000, true], $all['prices'][$this->m['iPhone 17 Pro Max']]['screen:oled']['t'.$this->trader]);
        // A customer page, or the table view, never carries them.
        $this->assertSame([], $this->actingAs($this->owner)->getJson('/pos/prices/repairs?view=table&brand='.$brand)->json('trade.sellers'));
        DB::table('ra_trade_shop_links')->where('trader_shop_id', $this->trader)->update(['kind' => 'invited']);
        $r = $see();
        $this->assertSame([['Sample Trade Parts'], true], [array_column($r->json('trade.sellers'), 'n'), $r->json('trade.one')]);
        $this->assertStringNotContainsString('Example Spares', $r->getContent());
        $this->assertStringNotContainsString('6600', $r->getContent());
    }

    private function part(string $name, int $price, int $qty = 2): void
    {
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->trader, 'sku' => 'T-'.Str::random(8), 'name' => $name, 'category' => 'Parts', 'price_pence' => 9999, 'trade_price_pence' => $price, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => 1] + $this->now());
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->trader, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $this->trader)->value('id'), 'ra_product_id' => $id, 'quantity' => $qty] + $this->now());
    }

    public function test_a_screens_type_is_read_from_its_name_and_never_guessed(): void
    {
        foreach (['iPhone 13 Soft OLED Screen' => 'Soft OLED', 'iPhone 13 LCD OLED with Frame' => 'OLED with frame', 'In-Cell display' => 'Incell', 'HD+ screen' => 'HD Plus', 'FHD screen' => 'FHD', 'LCD Screen (black)' => 'LCD', 'Original Pulled OLED' => 'Original pulled',
            'Genuine screen' => 'Original', 'Service Pack' => 'Service pack', 'Service Pack OLED without frame' => 'Service pack', 'OEM screen' => 'OEM', 'Fold 5 inner OLED screen' => 'Inner OLED', 'Fold 5 Outer Service Pack' => 'Outer Service pack', 'FHD Incell' => 'FHD Incell'] as $n => $is) {
            $this->assertSame('screen', Sheet::kind($n), $n);
            $this->assertSame($is, Types::label(Types::key($n)), $n);
            $this->assertSame(Types::key($n), Types::key(Types::name(Types::key($n))), $n);
        }
        foreach (['Screen replacement', 'iPhone 13 screen'] as $n) $this->assertSame('', Types::key($n));
        $this->assertSame('lcd', Types::key('Switch OLED LCD screen', 'Switch OLED'));
        $this->assertSame(['Budget', 'Type not given'], [Types::label('', 'Budget screen'), Types::label('', 'Screen repair')]);
        // Other parts are also sold as service packs.
        foreach (['Sim tray service pack', 'Loudspeaker flex pulled', 'Service pack fingerprint sensor'] as $n) $this->assertNull(Sheet::kind($n), $n);
        $this->assertSame(['back glass', 'battery', 'charging port'], array_map(Sheet::kind(...), ['Back cover service pack', 'Battery service pack', 'Charging port service pack']));
    }

    public function test_every_screen_type_has_its_own_line_and_only_its_own_prices(): void
    {
        config(['ra_price_page.shops' => (string) $this->shop, 'ra_price_grids.enabled' => true]);
        $m = $this->m['iPhone 17 Pro']; $t = 't'.$this->trader;
        $this->part('iPhone 17 Pro Soft OLED Screen', 5200); $this->part('iPhone 17 Pro Soft OLED Screen black', 5000); $this->part('iPhone 17 Pro Incell', 1400, 0); $this->part('iPhone 17 Pro Service Pack', 9600); $this->part('iPhone 17 Pro display assembly', 3100);
        $this->market('iphone 17 pro', 'oled screen', 20000, 22900, 27000); $this->market('iphone 17 pro', 'screen', 100, 200, 300);
        $see = fn (string $more = '') => $this->actingAs($this->owner)->getJson("/pos/prices/repairs?view=suggested&model=$m$more")->assertOk();
        $j = $see()->json(); $cells = $j['rows'][0]['rows'][0]['cells'];
        $this->assertSame(['Soft OLED', 'OLED', 'Incell', 'Service pack', 'Type not given'], array_column(array_filter($j['columns'], fn ($c) => isset($c['tl'])), 'tl'));
        $this->assertSame([[5000, true], [6400, true], [1400, false], [9600, true], [3100, true]], array_map(fn ($k) => $j['trade']['prices'][$m]["screen:$k"][$t], ['soft', 'oled', 'incell', 'service', '']));
        $this->assertArrayNotHasKey('screen', $j['trade']['prices'][$m]);
        // The OLED price stays on the OLED line, and the plain one on the line without a type.
        $this->assertSame([null, [20000, 22900, 27000], null, [100, 200, 300]], [$cells['soft oled screen']['m'], $cells['oled screen']['m'], $cells['service pack screen']['m'], $cells['screen']['m']]);
        // Filling with Medium uses only those two.
        $this->postJson('/pos/prices/repairs/fill', ['level' => 'medium', 'go' => true, 'model' => $m])->assertOk()->assertJson(['count' => 2]);
        $this->assertSame(['22900' => 'OLED screen', '200' => 'Screen'], DB::table('ra_price_changes')->pluck('cell', 'price_pence')->map(fn ($c) => json_decode($c, true)['r'])->all());
        // A type can be renamed: it keeps its prices. And added.
        $brand = DB::table('ra_catalog_devices')->where('id', $m)->value('device_brand_id');
        $this->postJson('/pos/prices/repairs/column', ['key' => 'Service pack screen', 'name' => 'Premium screen', 'brand' => $brand])->assertOk();
        $this->postJson('/pos/prices/repairs/column', ['name' => 'HD Plus', 'screen' => true, 'brand' => $brand])->assertOk();
        $j = $see()->json(); $cells = $j['rows'][0]['rows'][0]['cells'];
        $this->assertSame(['service', 'Premium'], [$cells['premium screen']['t'], $cells['premium screen']['tl']]);
        $this->assertArrayNotHasKey('service pack screen', $cells);
        $this->assertContains('HD Plus screen', array_column($j['columns'], 'n'));
        // The table shows the lines without a trade price in it; another shop has none of this.
        $table = $this->getJson("/pos/prices/repairs?view=table&model=$m"); $this->assertContains('Soft OLED', array_column($table->json('columns'), 'tl')); $this->assertSame([], $table->json('trade.sellers')); $this->assertStringNotContainsString('9600', $table->getContent());
        $far = $this->makeShop('Far Shop'); config(['ra_price_page.shops' => 'all', 'ra_repair_prices.shops' => 'all']); $x = $this->device($far, 'Apple', 'iPhone 17 Pro');
        $this->assertSame(['Screen'], array_column(array_filter($this->actingAs($this->person('owner', $far))->getJson("/pos/prices/repairs?view=suggested&model=$x")->json('columns'), fn ($c) => isset($c['tl'])), 'n'));
    }

    public function test_prices_already_on_the_oled_and_lcd_lines_stay(): void
    {
        config(['ra_price_page.shops' => (string) $this->shop, 'ra_price_grids.enabled' => true]);
        $m = $this->m['iPhone 16'];
        foreach (['OLED screen' => '149', 'LCD screen' => '79'] as $r => $p) $this->actingAs($this->owner)->postJson('/pos/prices/repairs/cell', ['d' => $m, 'r' => $r, 'price' => $p])->assertOk();
        for ($after = 0, $i = 0; $i < 3; $i++) $after = $this->postJson('/pos/prices/repairs/live', ['after' => $after, 'start' => !$i])->assertOk()->json('after');
        $c = $this->getJson("/pos/prices/repairs?view=table&model=$m")->json('rows.0.rows.0.cells');
        $this->assertSame([14900, 'OLED', 7900, 'LCD'], [$c['oled screen']['p'], $c['oled screen']['tl'], $c['lcd screen']['p'], $c['lcd screen']['tl']]);
        $this->assertArrayNotHasKey('screen', $c);
        $this->assertSame(['LCD screen', 'Screen'], [\App\Services\Prices\RaPricePage::knownRepair($this->shop, 'LCD'), \App\Services\Prices\RaPricePage::knownRepair($this->shop, 'Screen')]);
    }
}
