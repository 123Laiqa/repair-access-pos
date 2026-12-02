<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaBulkPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BulkPricingTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $slug): array
    {
        $shop = RaShop::create(['name' => "Shop $slug", 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved']);
        $owner = User::create(['name' => 'Owner', 'email' => "o-$slug@example.test", 'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Phones', 'created_at' => now(), 'updated_at' => now()]);
        $apple = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $type, 'name' => 'Apple', 'created_at' => now(), 'updated_at' => now()]);
        $samsung = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $type, 'name' => 'Samsung', 'created_at' => now(), 'updated_at' => now()]);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Phones', 'channel' => 'buy', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $products = [];
        foreach ([['iPhone 13', $apple, 40000], ['iPhone 14', $apple, 50000], ['Galaxy S23', $samsung, 45000]] as [$model, $brand, $price]) {
            $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop->id, 'brand' => '', 'model' => $model, 'device_type' => 'Phones',
                'device_type_id' => $type, 'device_brand_id' => $brand, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => $slug.'-'.$model, 'name' => $model, 'price_pence' => $price,
                'cost_pence' => (int) ($price * 0.6), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop->id, 'product_id' => $id, 'channel' => 'buy', 'category_id' => $cat,
                'device_id' => $device, 'created_at' => now(), 'updated_at' => now()]);
            $products[$model] = $id;
        }
        return compact('shop', 'owner', 'type', 'apple', 'samsung', 'cat', 'products');
    }

    private function price(int $id, string $column): ?int
    {
        $v = DB::table('ra_products')->where('id', $id)->value($column);
        return $v === null ? null : (int) $v;
    }

    public function test_trade_price_is_set_from_retail_minus_a_percentage_for_one_brand(): void
    {
        $s = $this->shop('a');
        $this->actingAs($s['owner'])->post(route('ra.pricing.bulk.apply'), ['target' => 'trade', 'base' => 'retail', 'percent' => -20, 'brand_id' => $s['apple']])
            ->assertRedirect();
        $this->assertSame(32000, $this->price($s['products']['iPhone 13'], 'trade_price_pence'));
        $this->assertSame(40000, $this->price($s['products']['iPhone 14'], 'trade_price_pence'));
        $this->assertNull($this->price($s['products']['Galaxy S23'], 'trade_price_pence'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'product.bulk_price')->exists());
    }

    public function test_app_price_from_web_price_with_rounding(): void
    {
        $s = $this->shop('b');
        DB::table('ra_products')->where('id', $s['products']['iPhone 13'])->update(['website_price_pence' => 41000]);
        app(RaBulkPricing::class)->apply($s['shop']->id, $s['owner']->id, ['target' => 'app', 'base' => 'web', 'percent' => 5, 'rounding' => '99']);
        $this->assertSame(43099, $this->price($s['products']['iPhone 13'], 'app_price_pence'));
        $this->assertSame(52599, $this->price($s['products']['iPhone 14'], 'app_price_pence'));
    }

    public function test_preview_shows_changes_without_saving(): void
    {
        $s = $this->shop('c');
        $this->actingAs($s['owner'])->get(route('ra.pricing.bulk', ['target' => 'trade', 'base' => 'retail', 'percent' => -10, 'model_id' => DB::table('ra_catalog_devices')->where('model', 'Galaxy S23')->value('id')]))
            ->assertOk()->assertSee('Galaxy S23')->assertSee('£405.00')->assertDontSee('<td>iPhone 14</td>', false);
        $this->assertNull($this->price($s['products']['Galaxy S23'], 'trade_price_pence'));
    }

    public function test_rounding_helpers(): void
    {
        $this->assertSame(1234, RaBulkPricing::round(1234, 'none'));
        $this->assertSame(1200, RaBulkPricing::round(1234, 'pound'));
        $this->assertSame(1299, RaBulkPricing::round(1234, '99'));
        $this->assertSame(1299, RaBulkPricing::round(1299, '99'));
    }

    public function test_other_shops_products_are_never_changed_and_cashiers_cannot_use_it(): void
    {
        $a = $this->shop('d');
        $b = $this->shop('e');
        app(RaBulkPricing::class)->apply($a['shop']->id, $a['owner']->id, ['target' => 'retail', 'base' => 'retail', 'percent' => 10]);
        $this->assertSame(44000, $this->price($a['products']['iPhone 13'], 'price_pence'));
        $this->assertSame(40000, $this->price($b['products']['iPhone 13'], 'price_pence'));

        $cashier = User::create(['name' => 'C', 'email' => 'c-d@example.test', 'password' => 'example-secure-password-1234',
            'ra_shop_id' => $a['shop']->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->actingAs($cashier)->get(route('ra.pricing.bulk'))->assertForbidden();
    }

    public function test_invalid_percentages_are_refused(): void
    {
        $s = $this->shop('f');
        $this->actingAs($s['owner'])->post(route('ra.pricing.bulk.apply'), ['target' => 'trade', 'base' => 'retail', 'percent' => -95])
            ->assertSessionHasErrors('percent');
    }

    public function test_trade_and_app_prices_can_be_edited_on_the_product(): void
    {
        $s = $this->shop('g');
        $id = $s['products']['iPhone 13'];
        $this->actingAs($s['owner'])->patch(route('ra.products.update', $id), ['name' => 'iPhone 13', 'sku' => 'g-iPhone 13', 'price' => '400.00',
            'cost' => '240.00', 'vat_bps' => 2000, 'trade_price' => '330.00', 'app_price' => '395.00'])->assertRedirect();
        $this->assertSame(33000, $this->price($id, 'trade_price_pence'));
        $this->assertSame(39500, $this->price($id, 'app_price_pence'));
    }
}
