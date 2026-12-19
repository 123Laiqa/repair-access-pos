<?php

namespace Tests\Feature;

use App\Console\Commands\RaSptCatalogueMatch;
use App\Models\RaShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 19 Dec call: read-only dry run matching the SPT shop's POS products to brand, device type and model. Sample data only. */
class RaSptCatalogueMatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_are_matched_through_the_spt_link_and_unmatched_ones_are_listed(): void
    {
        $shop = RaShop::create(['name' => 'Sample Parts', 'slug' => 'sample-parts', 'contact_email' => 's@example.test', 'status' => 'approved'])->id;
        $id = fn (int $n) => str_pad(dechex($n), 24, 'a', STR_PAD_LEFT);
        $brands = [['_id' => $id(1), 'name' => 'Apple']];
        $devices = [['_id' => $id(2), 'name' => 'iPhone'], ['_id' => $id(3), 'name' => 'iPads']];
        $models = [['_id' => $id(4), 'name' => 'iPhone 13', 'brand' => $id(1), 'device' => $id(2)], ['_id' => $id(5), 'name' => 'iPad Air 5', 'brand' => ['_id' => $id(1)], 'device' => $id(3)]];
        $products = [['_id' => $id(10), 'sku' => 'DIS-1', 'name' => 'OLED', 'model' => $id(4)], ['_id' => $id(11), 'sku' => 'DIS-2', 'name' => 'OLED', 'model' => $id(4)],
            ['_id' => $id(12), 'sku' => 'DIS-3', 'name' => 'Incell', 'model' => ['_id' => $id(5)]], ['_id' => $id(13), 'sku' => 'DIS-4', 'name' => 'Service Pack'],
            ['_id' => $id(14), 'sku' => 'DIS-9', 'name' => 'Battery', 'model' => $id(4)]];
        $mk = fn ($sku, $name) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'category' => 'Display', 'price_pence' => 0, 'cost_pence' => 0,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $link = fn ($local, $src) => DB::table('ra_switch_links')->insert(['ra_shop_id' => $shop, 'source_system' => 'spt', 'kind' => 'product', 'source_id' => $src, 'local_id' => $local, 'created_at' => now(), 'updated_at' => now()]);
        $link($mk('DIS-1', 'OLED'), $id(10)); $link($mk('DIS-2', 'OLED'), $id(11)); $mk('DIS-3', 'Incell'); $link($mk('DIS-4', 'Service Pack'), $id(13)); $mk('LOCAL-1', 'Shop item');
        $before = DB::table('ra_products')->get()->toJson();

        $r = RaSptCatalogueMatch::analyse($shop, $brands, $devices, $models, $products, [$id(10) => ['x' => ['web' => 99]]]);
        $this->assertStringStartsWith('RESULT: 3 of 5 POS products matched', $r['lines'][0]);
        $by = collect($r['rows'])->keyBy('sku');
        $this->assertSame(['Apple', 'Phone', 'iPhone', 'iPhone 13', 'Apple iPhone 13 OLED', $id(10)], [$by['DIS-1']['brand'], $by['DIS-1']['device_type'], $by['DIS-1']['device_line'], $by['DIS-1']['model'], $by['DIS-1']['suggested_name'], $by['DIS-1']['spt_product_id']]);
        $this->assertSame(['matched', 'Tablet'], [$by['DIS-3']['status'], $by['DIS-3']['device_type']]);   // found by SKU only
        $this->assertSame('SPT product has no model', $by['DIS-4']['reason']);
        $this->assertStringContainsString('not from SPT', $by['LOCAL-1']['reason']);
        $text = implode("\n", $r['lines']);
        $this->assertStringContainsString('Duplicates (same model and same part name, more than one SKU): 1 groups, e.g. DIS-1 + DIS-2', $text);
        $this->assertStringContainsString('1 SPT products are not in the POS', $text);
        $this->assertStringContainsString('Apple | iPads -> Tablet : 1', $text);
        $this->assertSame($before, DB::table('ra_products')->get()->toJson());   // nothing changed
    }
}
