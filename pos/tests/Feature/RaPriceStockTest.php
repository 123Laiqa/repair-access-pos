<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Prices\{RaPriceAccessories, RaPricePage as Page, RaPriceStock as Stock};
use App\Services\StorefrontCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Stock beside the one price page (26 Dec 2026): IMEIs for devices, a number for accessories. Made-up data only. */
class RaPriceStockTest extends TestCase
{
    use RefreshDatabase;

    private const U = '/pos/stock/list';
    private const A = '350000000000014', B = '350000000000022';

    private function shop(string $name): object
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        $b = array_map(fn ($n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => $n, 'is_active' => 1] + $now), ['High Street', 'Market']);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $m = [];
        foreach (['Phone' => 'iPhone 16', 'Laptop' => 'MacBook Air'] as $t => $x) {
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $t] + $now);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
            $m[$t] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => $t, 'brand' => 'Apple', 'model' => $x, 'active' => 1] + $now);
        }
        config(['ra_price_page.shops' => preg_replace('/^0?,/', '', config('ra_price_page.shops').','.$shop)]);
        $s = (object) ['id' => $shop, 'owner' => $u('owner'), 'manager' => $u('manager'), 'cashier' => $u('cashier'), 'm' => $m, 'b' => $b];
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b[0], 'user_id' => $s->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\Prices\RaPriceGrades::splitShop($shop);
        $s->key = array_key_first(Page::columns($shop, 'buy'));
        return $s;
    }

    private function price(object $s, string $type, int $size, string $price): void
    {
        Page::change($s->id, $s->owner->id, 'buy', ['d' => $s->m[$type], 'g' => $size, 'key' => $s->key], ['price' => $price]);
        Page::prepare($s->id, $s->owner->id, 'buy');
        $this->assertSame([], Page::step($s->id, $s->owner->id, 'buy', 0)['failed']);
    }

    private function add(object $s, array $units, array $more = [], int $status = 200)
    {
        return $this->actingAs($more['as'] ?? $s->owner)->postJson(self::U.'/devices', array_diff_key($more, ['as' => 1]) + ['branch' => $s->b[0], 'd' => $s->m['Phone'], 'g' => 128, 'key' => $s->key, 'units' => $units])->assertStatus($status);
    }

    public function test_imeis_with_colours_raise_the_count_and_put_the_phone_on_the_website(): void
    {
        $s = $this->shop('Sample Stock Shop');
        $this->add($s, [['imei' => self::A]], [], 422)->assertSee('Put a price on it first');
        $this->price($s, 'Phone', 128, '509');
        $this->actingAs($s->owner)->get(self::U)->assertOk()->assertSee('Customers are buying from you')->assertSee('iPhone 16');
        $row = $this->getJson(self::U)->assertOk()->json('rows');
        $this->assertSame([['iPhone 16', '128 GB', 50900, 0]], array_map(fn ($r) => [$r['n'], $r['gl'], $r['p'], $r['st']], $row));
        $this->add($s, [['imei' => self::A, 'colour' => ''], ['imei' => '35-000000-000002-2', 'colour' => 'Pink']])->assertJson(['st' => 2, 'added' => 2, 'ask' => []]);
        $this->assertSame([self::A => '', self::B => 'Pink'], collect(Stock::units($s->id, $s->b[0], $s->m['Phone'], 128, $s->key))->pluck('colour', 'imei')->all());
        $p = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $s->id)->orderBy('p.id')->get(['p.price_pence', 'p.publish_website', 'd.colour', 'd.category_id']);
        $this->assertSame([[50900, 1, null], [50900, 1, 'Pink']], $p->map(fn ($x) => [(int) $x->price_pence, (int) $x->publish_website, $x->colour])->all());
        $this->assertSame($p[0]->category_id, $p[1]->category_id);
        $this->assertSame(['purchase', 'purchase'], DB::table('ra_stock_movements')->where('ra_shop_id', $s->id)->pluck('reason')->all());
        \App\Support\StorefrontTenant::use($s->id, $s->b[0], 'x.example.test');
        $this->assertCount(2, collect(StorefrontCatalogue::items(true))->where('channel', 'buy'));
        \App\Support\StorefrontTenant::reset();
        // The same colour again uses the same line.
        $this->add($s, [['imei' => '350000000000030', 'colour' => 'pink']])->assertJson(['st' => 3]);
        $this->assertSame(2, DB::table('ra_products')->where('ra_shop_id', $s->id)->count());
        // The other branch has its own number.
        $this->assertSame(0, $this->getJson(self::U.'?branch='.$s->b[1])->json('rows.0.st'));
    }

    public function test_a_wrong_or_repeated_imei_adds_nothing_at_all(): void
    {
        $s = $this->shop('Sample Check Shop');
        $this->price($s, 'Phone', 128, '509'); $this->price($s, 'Laptop', 0, '700');
        $this->add($s, [['imei' => self::A]]);
        $this->add($s, [['imei' => self::B], ['imei' => self::A]], [], 422)->assertSee('already in your stock');
        $this->add($s, [['imei' => self::B], ['imei' => self::B]], [], 422)->assertSee('twice');
        $this->add($s, [['imei' => self::B], ['imei' => '350000000000018']], [], 422)->assertSee('not a valid IMEI');
        $this->add($s, [['imei' => 'C02XK1']], [], 422);
        $this->assertSame(1, DB::table('ra_serial_units')->where('ra_shop_id', $s->id)->count());
        $this->add($s, [['imei' => 'c02xk1abc']], ['d' => $s->m['Laptop'], 'g' => 0])->assertJson(['st' => 1]);
        $this->assertTrue(DB::table('ra_serial_units')->where('serial', 'C02XK1ABC')->exists());
    }

    public function test_a_phone_reported_stolen_is_only_added_after_a_second_yes(): void
    {
        $s = $this->shop('Sample Stolen Shop');
        $this->price($s, 'Phone', 128, '509');
        config(['ra_connections.imei_checks_enabled' => true, 'ra_connections.imei_price_pence' => 0]);
        \App\Services\Connections\RaDeviceChecks::$provider = new class implements \App\Services\Connections\Imei\ImeiProvider {
            public function name(): string { return 'test'; }
            public function check(string $imei): array { return ['result' => $imei === '350000000000014' ? 'blacklisted' : 'clear', 'reference' => null, 'details' => []]; }
        };
        try {
            $this->assertStringContainsString('lost or stolen', $this->add($s, [['imei' => self::A], ['imei' => self::B]])->assertJson(['added' => 0])->json('ask.0'));
            $this->assertSame(0, DB::table('ra_serial_units')->count());
            $this->add($s, [['imei' => self::A], ['imei' => self::B]], ['anyway' => true])->assertJson(['added' => 2]);
            // A check that costs money is never started from here.
            config(['ra_connections.imei_price_pence' => 20]); $n = DB::table('ra_device_checks')->count();
            $this->add($s, [['imei' => '350000000000030']])->assertJson(['added' => 1]);
            $this->assertSame($n, DB::table('ra_device_checks')->count());
        } finally { \App\Services\Connections\RaDeviceChecks::$provider = null; }
    }

    private function accessory(object $s): int
    {
        RaPriceAccessories::start($s->id, $s->owner->id);
        $cat = collect(RaPriceAccessories::categories($s->id))->firstWhere('n', 'Cases and covers');
        RaPriceAccessories::change($s->id, $s->owner->id, ['c' => array_search('Tough case', $cat['subs'], true), 'r' => (string) $s->m['Phone']], ['price' => '22']);
        $this->assertSame([], Stock::accessories($s->id, $s->b[0], $cat, \App\Services\RepairPrices\RaRepairPriceSheet::models($s->id), 0));
        RaPriceAccessories::step($s->id, $s->owner->id, 0);
        return (int) DB::table('ra_products')->where('ra_shop_id', $s->id)->where('name', 'Tough case, iPhone 16')->value('id');
    }

    public function test_an_accessory_number_saves_by_itself_and_never_overwrites_a_sale(): void
    {
        $s = $this->shop('Sample Number Shop');
        $id = $this->accessory($s);
        $set = fn (array $d, int $status = 200) => $this->actingAs($s->owner)->postJson(self::U."/accessories/$id", $d + ['branch' => $s->b[0]])->assertStatus($status);
        $this->actingAs($s->owner)->get(self::U.'/accessories')->assertOk()->assertSee('It saves by itself');
        $this->assertSame([['iPhone 16', 'Tough case', 2200, 0]], array_map(fn ($r) => [$r['a'], $r['n'], $r['p'], $r['st']], $this->getJson(self::U.'/accessories')->json('rows')));
        $set(['to' => 5, 'was' => 0, 'received' => true])->assertJson(['st' => 5]);
        $set(['to' => 3, 'was' => 5, 'received' => true])->assertJson(['st' => 3]);
        $set(['to' => 8, 'was' => 3])->assertJson(['st' => 8]);
        $this->assertSame([[5, 'purchase'], [-2, 'correction'], [5, 'correction']], DB::table('ra_stock_movements')->where('ra_product_id', $id)->orderBy('id')->get()->map(fn ($m) => [(int) $m->quantity_change, $m->reason])->all());
        // One was sold meanwhile; and an answer that got lost can't be saved twice.
        DB::table('ra_stocks')->where('ra_product_id', $id)->update(['quantity' => 7]);
        $set(['to' => 9, 'was' => 8, 'received' => true], 422)->assertSee('changed to 7');
        $set(['to' => -1, 'was' => 7], 422); $set(['to' => 90000, 'was' => 7], 422);
        $this->assertSame(7, (int) DB::table('ra_stocks')->where('ra_product_id', $id)->value('quantity'));
        $this->assertSame(2200, (int) DB::table('ra_products')->where('id', $id)->value('price_pence'));
    }

    public function test_only_own_branches_and_own_shop_and_never_till_staff(): void
    {
        $s = $this->shop('Sample Own Shop'); $o = $this->shop('Sample Other Stock');
        $this->price($s, 'Phone', 128, '509'); $this->price($o, 'Phone', 128, '400');
        $id = $this->accessory($s);
        $one = [['imei' => self::A]];
        $this->add($s, $one, ['as' => $s->manager, 'branch' => $s->b[1]], 422)->assertSee('one of your branches');
        $this->add($s, $one, ['as' => $o->owner], 422);
        $this->add($s, $one, ['as' => $o->owner, 'branch' => $o->b[0]], 422);
        $this->actingAs($o->owner)->postJson(self::U."/accessories/$id", ['branch' => $o->b[0], 'to' => 5, 'was' => 0])->assertStatus(422);
        $this->actingAs($s->cashier)->get(self::U)->assertNotFound();
        $this->add($s, $one, ['as' => $s->cashier], 404);
        $this->add($s, $one, ['as' => $s->manager])->assertJson(['st' => 1]);
        // The same IMEI in another shop's stock says nothing to this one.
        $this->add($o, $one)->assertJson(['st' => 1]);
        $this->actingAs($s->manager)->get('/pos/inventory')->assertOk()->assertSee('/pos/stock/list', false);
        config(['ra_price_page.shops' => (string) $o->id]);
        $this->actingAs($s->owner)->get(self::U)->assertNotFound();
        $this->get('/pos/inventory')->assertOk()->assertDontSee('/pos/stock/list', false);
    }
}
