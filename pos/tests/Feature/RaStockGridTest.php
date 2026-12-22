<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner, 19 Dec call: catalogue buttons on Stock, back links on every sub-page, the optional Series step (off by default),
 * brand / device type / model filters, and editable Products and Inventory grids. Synthetic shops only.
 */
class RaStockGridTest extends TestCase
{
    use RefreshDatabase;

    protected function shop(string $name): array
    {
        config(['ra_starter_menus.enabled' => true]);
        $shop = RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => 'retail']);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-{$shop->id}@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop->id]);
        return [$shop->id, $branch, $make('owner'), $make('manager'), $make('cashier')];
    }

    /** Device type > brand > model and a product linked to that model; returns [productId, modelId, typeId]. */
    protected function product(int $shop, string $sku, string $type, string $brand, string $model, int $pence = 1000, bool $serial = false): array
    {
        $now = now();
        $t = DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('name', $type)->value('id')
            ?: DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $type, 'created_at' => $now, 'updated_at' => $now]);
        $b = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $t)->where('name', $brand)->value('id')
            ?: DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $t, 'name' => $brand, 'created_at' => $now, 'updated_at' => $now]);
        $m = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('brand', $brand)->where('model', $model)->value('id')
            ?: DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => $brand, 'model' => $model, 'device_type' => $type, 'device_type_id' => $t, 'device_brand_id' => $b, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => "$model screen", 'category' => 'Display', 'price_pence' => $pence, 'cost_pence' => 0,
            'vat_bps' => 2000, 'serialized' => $serial, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $p, 'device_id' => $m, 'channel' => 'parts', 'created_at' => $now, 'updated_at' => $now]);
        return [$p, $m, $t];
    }

    public function test_stock_page_has_catalogue_buttons_and_every_sub_page_has_a_back_link(): void
    {
        [$shop, $branch, $owner, $manager, $cashier] = $this->shop('Grid Phones');
        $stock = $this->actingAs($owner)->get('/pos/menu/stock')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~data-stock-catalogue.*href="'.preg_quote(route('ra.catalog2.home'), '~').'">▧ Catalogue management</a>.*href="'.preg_quote(route('ra.catalog2.library'), '~').'">▣ Device types, Brands &amp; Models</a>~s', $stock);
        // Catalogue pages are no longer listed under Settings.
        $this->actingAs($owner)->get('/pos/manage-features')->assertOk()->assertDontSee('href="'.route('ra.catalog2.library').'" data-pl="page"', false);
        // Back links: catalogue overview -> Stock; a catalogue page -> the catalogue overview; a settings page -> Plugins.
        $this->actingAs($owner)->get(route('ra.catalog2.home'))->assertOk()->assertSee('data-ra-back href="'.route('ra.starter.section', ['section' => 'stock']).'">← Stock</a>', false);
        $this->actingAs($owner)->get(route('ra.catalog2.library'))->assertOk()->assertSee('data-ra-back href="'.route('ra.catalog2.home').'">← Catalogue Overview</a>', false);
        $this->actingAs($owner)->get('/pos/branches')->assertOk()->assertSee('data-ra-back href="'.route('ra.features.shop', ['tab' => 'pages']).'">← Plugins</a>', false);
        $this->actingAs($owner)->get('/pos/inventory/grid')->assertOk()->assertSee('← Inventory</a>', false);
        // Top-level pages have no back link.
        $this->assertStringNotContainsString('data-ra-back', $this->actingAs($owner)->get('/pos')->getContent());
        // A cashier cannot open the catalogue manager, so gets no buttons.
        $this->actingAs($cashier)->get('/pos/menu/stock')->assertOk()->assertDontSee('data-stock-catalogue', false);
    }

    public function test_series_step_is_off_until_the_owner_turns_it_on_and_saved_series_are_kept(): void
    {
        [$shop, $branch, $owner, $manager] = $this->shop('Grid Phones');
        [, $m] = $this->product($shop, 'S-1', 'Phone', 'Samsung', 'Galaxy S22');
        $b = (int) DB::table('ra_device_brands')->where('ra_shop_id', $shop)->value('id');
        $t = (int) DB::table('ra_device_types')->where('ra_shop_id', $shop)->value('id');
        $series = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $shop, 'device_brand_id' => $b, 'name' => 'S Series']);
        DB::table('ra_catalog_devices')->where('id', $m)->update(['series_id' => $series]);
        $this->assertFalse((bool) DB::table('ra_shops')->where('id', $shop)->value('catalogue_series_enabled'));

        $page = $this->actingAs($owner)->get(route('ra.catalog2.library'))->assertOk();
        $page->assertSee('Series step:</strong> Off', false)->assertDontSee('Create series')->assertDontSee('data-series-field', false);
        // Editing the model while Series is off leaves its series alone.
        $this->actingAs($owner)->post(route('ra.catalog2.model.save'), ['id' => $m, 'device_type_id' => $t, 'device_brand_id' => $b, 'model' => 'Galaxy S22'])->assertRedirect();
        $this->assertSame($series, (int) DB::table('ra_catalog_devices')->where('id', $m)->value('series_id'));

        $this->actingAs($manager)->post(route('ra.catalog2.series.setting'), ['enabled' => 1])->assertForbidden();
        $this->actingAs($owner)->post(route('ra.catalog2.series.setting'), ['enabled' => 1])->assertRedirect(route('ra.catalog2.library'));
        $this->assertTrue((bool) DB::table('ra_shops')->where('id', $shop)->value('catalogue_series_enabled'));
        $this->actingAs($owner)->get(route('ra.catalog2.library'))->assertSee('Create series')->assertSee('data-series-field', false)->assertSee('S Series');
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $shop, 'action' => 'catalogue.series_on']);
    }

    public function test_products_inventory_and_bulk_edit_filter_by_brand_device_type_and_model(): void
    {
        [$shop, $branch, $owner] = $this->shop('Grid Phones');
        [$other] = $this->shop('Other Phones');
        [, $iphone, $phone] = $this->product($shop, 'AP-1', 'Phone', 'Apple', 'iPhone 13');
        [, , $tablet] = $this->product($shop, 'AP-2', 'Tablet', 'Apple', 'iPad Air 5');
        $this->product($shop, 'SA-1', 'Phone', 'Samsung', 'Galaxy S22');
        $this->product($other, 'OT-1', 'Phone', 'Apple', 'iPhone 13');

        $this->actingAs($owner)->get('/pos/products?brand=Apple')->assertOk()->assertSee('AP-1')->assertSee('AP-2')->assertDontSee('SA-1')->assertSee('data-device-filter', false);
        $this->actingAs($owner)->get("/pos/products?brand=Apple&type=$tablet")->assertSee('AP-2')->assertDontSee('AP-1');
        $this->actingAs($owner)->get("/pos/inventory?model=$iphone")->assertOk()->assertSee('<td>AP-1</td>', false)->assertDontSee('<td>AP-2</td>', false)->assertDontSee('<td>SA-1</td>', false);
        $this->actingAs($owner)->get("/pos/products/bulk?type=$phone")->assertOk()->assertSee('AP-1')->assertSee('SA-1')->assertDontSee('AP-2');
        $this->actingAs($owner)->get('/pos/inventory/grid?brand=Samsung')->assertOk()->assertSee('SA-1')->assertDontSee('AP-1')->assertDontSee('OT-1');
        // Brand options are this shop's only.
        $opts = \App\Support\RaProductDeviceFilter::options($shop);
        $this->assertSame(['Apple', 'Samsung'], $opts['brands']);
        $this->assertSame(['Phone', 'Tablet'], array_values($opts['types']));
    }

    public function test_products_grid_cells_save_with_checks(): void
    {
        [$shop, $branch, $owner, $manager, $cashier] = $this->shop('Grid Phones');
        [$other] = $this->shop('Other Phones');
        [$p] = $this->product($shop, 'AP-1', 'Phone', 'Apple', 'iPhone 13', 4599);
        [$q] = $this->product($shop, 'AP-2', 'Phone', 'Apple', 'iPhone 14');
        [$x] = $this->product($other, 'OT-1', 'Phone', 'Apple', 'iPhone 13');
        $this->actingAs($owner)->get('/pos/products/bulk')->assertOk()->assertSee('data-col="price_pence" data-orig="45.99"', false)->assertSee('Fill selected rows')->assertSee('Full screen');

        $r = $this->actingAs($manager)->postJson(route('ra.products.bulk.save'), ['changes' => [
            ['row' => (string) $p, 'col' => 'price_pence', 'value' => '49.50', 'orig' => '45.99'],
            ['row' => (string) $p, 'col' => 'name', 'value' => 'iPhone 13 OLED', 'orig' => 'iPhone 13 screen'],
            ['row' => (string) $q, 'col' => 'sku', 'value' => 'AP-1', 'orig' => 'AP-2'],              // duplicate SKU
            ['row' => (string) $q, 'col' => 'price_pence', 'value' => '20', 'orig' => '99.99'],       // changed meanwhile
            ['row' => (string) $x, 'col' => 'price_pence', 'value' => '1', 'orig' => '10.00'],        // other shop
            ['row' => (string) $q, 'col' => 'vat_bps', 'value' => '0', 'orig' => '2000'],             // not editable
            ['row' => (string) $q, 'col' => 'is_active', 'value' => 'No', 'orig' => 'Yes'],
        ]])->assertOk();
        $this->assertCount(3, $r->json('saved'));
        $msgs = collect($r->json('errors'))->pluck('message')->all();
        $this->assertSame(['Another product already uses this SKU.', 'Changed by someone else since you opened the page (now "10.00"). Reload to see it.',
            'Product not found in your shop.', 'This column cannot be changed here.'], $msgs);
        $this->assertSame([4950, 'iPhone 13 OLED'], [(int) DB::table('ra_products')->where('id', $p)->value('price_pence'), DB::table('ra_products')->where('id', $p)->value('name')]);
        $this->assertFalse((bool) DB::table('ra_products')->where('id', $q)->value('is_active'));
        $this->assertSame(1000, (int) DB::table('ra_products')->where('id', $x)->value('price_pence'));
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $shop, 'action' => 'products.bulk_edit']);
        $this->actingAs($cashier)->postJson(route('ra.products.bulk.save'), ['changes' => [['row' => (string) $p, 'col' => 'price_pence', 'value' => '1', 'orig' => '49.50']]])->assertForbidden();
    }

    public function test_inventory_grid_saves_quantity_as_a_stock_correction_and_box_and_row(): void
    {
        [$shop, $branch, $owner] = $this->shop('Grid Phones');
        [$other, $otherBranch] = $this->shop('Other Phones');
        [$p] = $this->product($shop, 'AP-1', 'Phone', 'Apple', 'iPhone 13');
        [$s] = $this->product($shop, 'DEV-1', 'Phone', 'Apple', 'iPhone 15', 50000, true);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $p, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->get('/pos/inventory')->assertSee(route('ra.inventory.grid'), false);
        $this->actingAs($owner)->get('/pos/inventory/grid')->assertOk()->assertSee('data-col="q:'.$branch.'" data-orig="3"', false)->assertSee('readonly', false);

        $r = $this->actingAs($owner)->postJson(route('ra.inventory.grid.save'), ['changes' => [
            ['row' => (string) $p, 'col' => "q:$branch", 'value' => '8', 'orig' => '3'],
            ['row' => (string) $p, 'col' => "box:$branch", 'value' => '007', 'orig' => ''],
            ['row' => (string) $s, 'col' => "q:$branch", 'value' => '2', 'orig' => '0'],
            ['row' => (string) $p, 'col' => "q:$otherBranch", 'value' => '5', 'orig' => '0'],
            ['row' => (string) $p, 'col' => 'price_pence', 'value' => '12.00', 'orig' => '10.00'],
        ]])->assertOk();
        $this->assertCount(3, $r->json('saved'));
        $this->assertSame(['Tracks IMEI/serial: change it one unit at a time on the Inventory page.', 'Branch is unavailable or not assigned to you.'], collect($r->json('errors'))->pluck('message')->all());
        $row = DB::table('ra_stocks')->where('ra_product_id', $p)->where('ra_branch_id', $branch)->first();
        $this->assertSame([8, '007'], [(int) $row->quantity, $row->box_number]);
        $this->assertDatabaseHas('ra_stock_movements', ['ra_product_id' => $p, 'ra_branch_id' => $branch, 'quantity_change' => 5, 'reason' => 'correction']);
        $this->assertSame(1200, (int) DB::table('ra_products')->where('id', $p)->value('price_pence'));
        // A stale page cannot overwrite a newer count.
        $r = $this->actingAs($owner)->postJson(route('ra.inventory.grid.save'), ['changes' => [['row' => (string) $p, 'col' => "q:$branch", 'value' => '1', 'orig' => '3']]])->assertStatus(422);
        $this->assertStringContainsString('now 8', $r->json('errors.0.message'));
        $this->assertSame(8, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->where('ra_branch_id', $branch)->value('quantity'));
    }

    public function test_device_type_or_brand_first_is_chosen_per_shop_and_series_defaults_command_is_undoable(): void
    {
        [$shop, , $owner, $manager, $cashier] = $this->shop('Order Phones');
        [$other, , $otherOwner] = $this->shop('Other Phones');
        $this->product($shop, 'O-1', 'Phone', 'Samsung', 'Galaxy S22');
        DB::table('ra_shops')->where('id', $other)->update(['catalogue_series_enabled' => true]);

        $page = $this->actingAs($owner)->get(route('ra.catalog2.library'))->assertOk();
        $page->assertSee('data-level-order', false)->assertSee('data-brand-first="0"', false)->assertSee('Put Brand first')->assertDontSee('id="catalogBrandName"', false);
        $this->assertTrue(strpos($page->getContent(), 'data-level="type"') < strpos($page->getContent(), 'data-level="brand"'));

        $this->actingAs($cashier)->post(route('ra.catalog2.order.setting'), ['first' => 'brand'])->assertForbidden();
        $this->actingAs($manager)->postJson(route('ra.catalog2.order.setting'), ['first' => 'brand'])->assertOk()->assertJson(['first' => 'brand']);
        $page = $this->actingAs($owner)->get(route('ra.catalog2.library'))->assertOk();
        $page->assertSee('data-brand-first="1"', false)->assertSee('id="catalogBrandName"', false)->assertSee('Put Device type first');
        $this->assertTrue(strpos($page->getContent(), 'data-level="brand"') < strpos($page->getContent(), 'data-level="type"'));
        $this->actingAs($otherOwner)->get(route('ra.catalog2.library'))->assertSee('data-brand-first="0"', false);   // other shop unchanged
        $this->actingAs($owner)->post(route('ra.catalog2.order.setting'), ['first' => 'type'])->assertRedirect(route('ra.catalog2.library'));
        $this->assertNull(DB::table('ra_shops')->where('id', $shop)->value('catalogue_level_order'));

        // Command: Series off for every shop, Brand first for the named shop; preview first, then undo.
        $out = implode("\n", \App\Console\Commands\RaCatalogueDefaults::change([$shop], false));
        $this->assertStringContainsString('(preview: nothing changed)', $out);
        $this->assertTrue((bool) DB::table('ra_shops')->where('id', $other)->value('catalogue_series_enabled'));
        $out = implode("\n", \App\Console\Commands\RaCatalogueDefaults::change([$shop], true));
        $this->assertStringContainsString('APPLIED', $out);
        $this->assertFalse((bool) DB::table('ra_shops')->where('id', $other)->value('catalogue_series_enabled'));
        $this->assertSame('brand', DB::table('ra_shops')->where('id', $shop)->value('catalogue_level_order'));
        $this->assertNull(DB::table('ra_shops')->where('id', $other)->value('catalogue_level_order'));
        $this->assertSame(['UNDONE: 2 shops put back.'], \App\Console\Commands\RaCatalogueDefaults::change([], false, true));
        $this->assertTrue((bool) DB::table('ra_shops')->where('id', $other)->value('catalogue_series_enabled'));
        $this->assertNull(DB::table('ra_shops')->where('id', $shop)->value('catalogue_level_order'));
    }
}
