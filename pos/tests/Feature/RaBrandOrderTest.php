<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\{RaBrandOrder, RaProductDeviceFilter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaBrandOrderTest extends TestCase
{
    use RefreshDatabase;

    private const RIGHT = ['Apple', 'Samsung', 'Google', 'Huawei', 'OnePlus', 'Honor', 'Sony', 'Lenovo', 'Motorola', 'Amazon Fire Tablets', 'OPPO', 'Xiaomi Redmi', 'TCL', 'Infinix', 'Alcatel', 'Nokia', 'Samsonite'];

    public function test_the_owners_order_then_a_to_z_in_php_and_in_the_database(): void
    {
        $mixed = self::RIGHT; sort($mixed); $this->assertSame('Alcatel', $mixed[0]);
        $this->assertSame(self::RIGHT, RaBrandOrder::sort($mixed)->all());
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'S', 'slug' => 's', 'contact_email' => 's@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($mixed as $b) DB::table('ra_catalog_devices')->insert(['ra_shop_id' => $shop, 'brand' => $b, 'model' => 'One', 'device_type' => 'Phone', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(self::RIGHT, DB::table('ra_catalog_devices')->orderByRaw(RaBrandOrder::sql('brand'))->orderBy('brand')->pluck('brand')->all());
        $this->expectException(\InvalidArgumentException::class); RaBrandOrder::sql('brand; drop table x');
    }

    public function test_stock_and_price_pages_start_with_apple_not_amazon(): void
    {
        $n = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'S', 'slug' => 's', 'contact_email' => 's@example.test', 'status' => 'approved'] + $n);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $n);
        foreach (['Amazon', 'Google', 'Samsung', 'Apple'] as $b) {
            $id = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => $b] + $n);
            $d = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => $b, 'model' => "$b One", 'device_type' => 'Phone', 'device_type_id' => $type, 'device_brand_id' => $id, 'active' => 1] + $n);
            $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $b, 'name' => "$b screen", 'price_pence' => 1000, 'cost_pence' => 500, 'vat_bps' => 2000, 'is_active' => 1] + $n);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $p, 'device_id' => $d, 'channel' => 'part'] + $n);
        }
        $this->assertSame(['Apple', 'Samsung', 'Google', 'Amazon'], RaProductDeviceFilter::options($shop)['brands']);
        $u = User::query()->forceCreate(['name' => 'O', 'email' => 'o@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        foreach (['/pos/inventory/grid', '/pos/products/bulk', '/pos/pricing/bulk', '/pos/catalog-manager/devices', '/pos/catalog-manager/repairs', '/pos/catalog-manager/buy', '/pos/catalog-manager/sell', '/pos/grids/repairs', '/pos/grids/devices'] as $page) {
            $html = $this->actingAs($u)->get($page)->assertOk()->getContent();
            preg_match_all('/(?<=[>"])(Apple|Samsung|Google|Amazon)(?=[<"])/', $html, $m);
            $this->assertSame(['Apple', 'Samsung', 'Google', 'Amazon'], array_values(array_unique($m[1])), $page);
        }
        $this->assertSame(['Apple', 'Samsung', 'Google', 'Amazon'], collect($this->get('/pos/repairs/fast/new')->assertOk()->viewData('deviceBrands'))->pluck('name')->all());
    }
}
