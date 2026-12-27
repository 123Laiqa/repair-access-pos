<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\AccessoryPrices\RaAccessoryPriceSheet as Sheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Accessory price sheet (24 Dec 2026), built and switched off. Made-up data only. */
class RaAccessoryPriceSheetTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name, bool $on = true): array
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false, 'ra_supplier_catalogue.enabled' => true]);
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        foreach (['iPhone 15', 'iPhone 15 Pro'] as $m) DB::table('ra_catalog_devices')->insert(['ra_shop_id' => $shop, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $m, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        if ($on) config(['ra_accessory_prices.shops' => preg_replace('/^0?,/', '', config('ra_accessory_prices.shops').','.$shop)]);
        return [$shop, $u('owner'), $u('manager'), $u('cashier')];
    }

    private function product(int $shop, string $name, int $pence, array $detail = [], array $more = []): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId($more + ['ra_shop_id' => $shop, 'name' => $name, 'sku' => 'S'.uniqid(), 'category' => 'Accessories', 'price_pence' => $pence, 'cost_pence' => 0, 'is_active' => 1] + $now);
        DB::table('ra_catalog_product_details')->insert($detail + ['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'accessories'] + $now);
        return $id;
    }

    private function row(int $shop, string $accessory, string $show): ?array
    {
        return collect(Sheet::rows($shop))->first(fn ($x) => $x['accessory'] === $accessory && $x['show'] === $show);
    }

    public function test_names_are_read_the_same_way_for_the_shop_and_the_sellers(): void
    {
        // Every usual row is recognised by the name it gets when it is first priced.
        foreach (config('ra_accessory_prices.rows') as $tab => $kinds) foreach ($kinds as $accessory => $types) foreach ($types as $type)
            $this->assertSame([$tab, $accessory, $type], Sheet::kind($type === 'Any model' ? $accessory : "$accessory $type"), "$accessory $type");
        $m = [1 => 'iphone 15', 2 => 'iphone 15 pro'];
        foreach ([
            'Anker 20W USB C Fast Charger UK Plug' => ['Chargers', 'Plug charger', '20W USB-C'], 'Type-C 45 W in car charger' => ['Chargers', 'Car charger', '45W USB-C'],
            '20W charger with USB-C cable' => ['Chargers', 'Plug charger', null], 'USB charger' => ['Chargers', 'Plug charger', null],
            'MagSafe 3-in-1 charging station' => ['Chargers', 'Wireless charger', '3 in 1'], 'Lightning to USB cable 2m' => ['Cables', 'USB-A to Lightning cable', '2m'],
            'Type C to Type C lead 1 metre' => ['Cables', 'USB-C to USB-C cable', '1m'], 'HDMI cable 2m' => ['Cables', 'Cable', null],
            'iPhone 15 Pro clear case' => ['Cases', 'Clear case', 'iphone 15 pro'], 'iPhone 99 clear case' => ['Cases', 'Clear case', null], 'iPhone 15 tempered glass' => ['Screen protectors', 'Tempered glass', 'iphone 15'],
            'iPhone 15 charging port' => null, 'Car phone holder' => null, 'AirPods case cover' => null,
        ] as $name => $want) $this->assertSame($want, Sheet::kind($name, $m), $name);
    }

    public function test_usual_rows_the_shops_own_and_saving(): void
    {
        [$shop, $owner, $manager, $cashier] = $this->shop('Sample Accessory Shop');
        $a = $this->product($shop, 'Fast charger', 1500, ['accessory_type' => 'Plug charger', 'wattage' => '20W', 'connector' => 'USB-C']);
        $this->product($shop, 'Phone holder', 999, ['accessory_type' => 'Holder']);
        $this->product($shop, 'Old charger 30W USB-C', 700, [], ['is_active' => 0]);
        $this->assertSame(['p'.$a, 1500], [$this->row($shop, 'Plug charger', '20W USB-C')['ref'], $this->row($shop, 'Plug charger', '20W USB-C')['price']]);
        $this->assertNull($this->row($shop, 'Plug charger', '30W USB-C')['price']);
        $this->assertSame('More', $this->row($shop, 'Holder', 'Phone holder')['tab']);

        $this->actingAs($cashier)->get(route('ra.grid.accessories'))->assertNotFound();
        $this->actingAs($manager)->get(route('ra.grid.accessories'))->assertOk()->assertSee('Plug charger')->assertSee('£15')->assertSee('Market prices are not loaded yet')->assertDontSee('Tempered glass');
        $this->actingAs($owner)->get(route('ra.grid.accessories', ['tab' => 'Screen protectors']))->assertOk()->assertSee('Tempered glass');
        $this->actingAs($owner)->get(route('ra.grid.accessories', ['q' => 'car 45w']))->assertOk()->assertSee('45W USB-C')->assertDontSee('Plug charger');
        $this->actingAs($owner)->get(route('ra.grid.accessories', ['empty' => 1]))->assertOk()->assertDontSee('20W USB-C, 1')->assertSee('30W USB-C');

        $save = fn ($u, $ref, $v, $s = 200) => $this->actingAs($u)->postJson(route('ra.grid.accessories.price'), ['ref' => $ref, 'value' => $v])->assertStatus($s);
        $save($manager, 'p'.$a, '£16.50')->assertJson(['ref' => 'p'.$a, 'price' => 1650]);
        $n = DB::table('ra_products')->count();
        $ref = $this->row($shop, 'Plug charger', '30W USB-C')['ref'];
        $new = $save($manager, $ref, '20')->json('ref');
        // Sent twice from an old page: still one product.
        $this->assertSame($new, $save($manager, $ref, '21')->json('ref'));
        $this->assertSame($n + 1, DB::table('ra_products')->count());
        $p = DB::table('ra_products')->find((int) substr($new, 1));
        $this->assertSame(['Plug charger 30W USB-C', 2100, 0, 0], [$p->name, (int) $p->price_pence, (int) $p->serialized, (int) $p->publish_website]);
        $this->assertSame(0, DB::table('ra_stocks')->count());
        foreach (['', '0', 'abc', '20000'] as $bad) $save($owner, 'p'.$a, $bad, 422);
        $save($owner, 'x1', '5', 422); $save($owner, 'n000000000000', '5', 422);
        [, $other] = $this->shop('Sample Other Shop');
        $save($other, 'p'.$a, '1', 422);
        $this->assertSame(1650, (int) DB::table('ra_products')->where('id', $a)->value('price_pence'));

        // A second one of the same kind: both are listed, by name.
        $this->product($shop, 'Anker 20W USB-C charger', 1900);
        $this->assertSame(['Anker 20W USB-C charger', 'Fast charger'], collect(Sheet::rows($shop))->where('match', Sheet::key('Plug charger', '20W USB-C'))->pluck('show')->sort()->values()->all());
    }

    public function test_trade_prices_sit_beside_the_right_row(): void
    {
        [$shop, $owner] = $this->shop('Sample Trade Shop');
        $now = ['created_at' => now(), 'updated_at' => now()];
        $s = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Sample Parts Ltd'] + $now);
        foreach ([['20W USB-C mains charger plug', 350, 'in_stock'], ['20W Type C plug charger basic', 320, 'in_stock'], ['20W USB-C plug charger promo', 100, 'out'], ['iPhone 15 clear case', 90, 'in_stock'], ['45W USB-C plug charger', 690, 'out']] as $i => [$name, $p, $st])
            DB::table('ra_supplier_catalogue_items')->insert(['ra_shop_id' => $shop, 'ra_po_supplier_id' => $s, 'supplier_sku' => "A$i", 'name' => $name, 'cost_pence' => $p, 'stock_status' => $st, 'active' => 1] + $now);
        $t = Sheet::trade($shop, Sheet::rows($shop));
        $this->assertSame(320, $t[Sheet::key('Plug charger', '20W USB-C')]["s$s"]['pence']);
        $this->assertSame('out', $t[Sheet::key('Plug charger', '45W USB-C')]["s$s"]['stock']);
        // A case for one model is never shown as the price of a case for any model.
        $this->assertArrayNotHasKey(Sheet::key('Clear case', 'Any model'), $t);
        $this->actingAs($owner)->get(route('ra.grid.accessories'))->assertOk()->assertSee('£3.20')->assertSee('Sample Parts Ltd: 45W USB-C plug charger, out of stock')->assertSee('Grey price: out of stock');
    }

    public function test_it_is_off_until_a_shop_is_named(): void
    {
        $this->assertSame('0', (string) (require config_path('ra_accessory_prices.php'))['shops']);
        [, $owner] = $this->shop('Sample Off Shop', false);
        $this->actingAs($owner)->get(route('ra.grid.accessories'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('ra.grid.accessories.price'), ['ref' => 'n000000000000', 'value' => '5'])->assertNotFound();
        $this->actingAs($owner)->get('/pos/all-pages')->assertDontSee('Accessory prices');
    }
}
