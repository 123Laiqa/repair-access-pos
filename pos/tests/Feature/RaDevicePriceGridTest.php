<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaTradeConditions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Price grid look for repair prices and device buy/sell prices (owner, 18 Dec 2026). Synthetic data only. */
class RaDevicePriceGridTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name): array
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $shop = RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'High Street', 'is_active' => 1] + $now);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-{$shop->id}@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop->id]);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Phone'] + $now);
        $tablet = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Tablet'] + $now);
        $b1 = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        $b2 = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $tablet, 'name' => 'Apple'] + $now);
        $s1 = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $shop->id, 'device_brand_id' => $b1, 'name' => 'iPhone']);
        $s2 = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $shop->id, 'device_brand_id' => $b2, 'name' => 'iPad']);
        $phone = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $type, 'device_brand_id' => $b1, 'series_id' => $s1, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => 'iPhone 15', 'active' => 1] + $now);
        $pad = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $tablet, 'device_brand_id' => $b2, 'series_id' => $s2, 'device_type' => 'Tablet', 'brand' => 'Apple', 'model' => 'iPad Air 5', 'active' => 1] + $now);
        return [$shop->id, $make('owner'), $make('manager'), $make('cashier'), $phone, $pad, $branch];
    }

    public function test_repair_grid_shows_one_device_and_saves_prices_for_the_till_and_catalogue(): void
    {
        [$shop, $owner, $manager, $cashier, $phone, $pad] = $this->shop('Sample Grid Shop');
        DB::table('ra_repair_services')->insert(['ra_shop_id' => $shop, 'device_id' => $phone, 'device_brand' => 'Apple', 'device_model' => 'iPhone 15', 'model_key' => 'iphone 15',
            'repair_key' => 'screen', 'repair_name' => 'Screen', 'price_pence' => 12000, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($cashier)->get(route('ra.grid.repairs'))->assertNotFound();
        $this->actingAs($owner)->get(route('ra.grid.repairs', ['brand' => 'apple', 'device' => 'iphone']))->assertOk()
            ->assertSee('iPhone 15')->assertDontSee('iPad Air 5')->assertSee('Screen')->assertSee('120.00');

        // Change an existing price; add a new repair for the model.
        $this->actingAs($manager)->postJson(route('ra.grid.repairs.cell'), ['device_id' => $phone, 'repair' => 'Screen', 'value' => '129.99'])->assertOk()->assertJson(['display' => '129.99']);
        $this->assertSame(12999, (int) DB::table('ra_repair_services')->where('device_id', $phone)->where('repair_key', 'screen')->value('price_pence'));
        $this->actingAs($owner)->postJson(route('ra.grid.repairs.cell'), ['device_id' => $phone, 'repair' => 'Battery', 'value' => '59'])->assertOk();
        $this->assertSame(5900, (int) DB::table('ra_repair_services')->where('device_id', $phone)->where('repair_key', 'battery')->value('price_pence'));
        $this->assertSame(5900, (int) DB::table('ra_catalog_repair_types')->where('device_id', $phone)->where('name', 'Battery')->value('price_pence'));
        $this->actingAs($owner)->get(route('ra.grid.repairs', ['brand' => 'apple', 'device' => 'iphone']))->assertSee('Battery')->assertSee('59.00')->assertSee('ra.gridcols.', false)->assertSee('Reset column widths', false);
        $this->actingAs($owner)->postJson(route('ra.grid.repairs.cell'), ['device_id' => $phone, 'repair' => 'Screen', 'value' => 'abc'])->assertStatus(422);

        // Another shop can't touch these.
        [, $other] = $this->shop('Sample Other Shop');
        $this->actingAs($other)->postJson(route('ra.grid.repairs.cell'), ['device_id' => $phone, 'repair' => 'Screen', 'value' => '1'])->assertNotFound();
        $this->assertSame(12999, (int) DB::table('ra_repair_services')->where('device_id', $phone)->where('repair_key', 'screen')->value('price_pence'));

        // Book a Repair's "Manage Repair Prices" opens the grid; switched off it goes back to the list.
        $this->assertStringContainsString(route('ra.grid.repairs'), view('ra.partials.manage_prices', ['context' => 'repair'])->render());
        config(['ra_price_grids.enabled' => false]);
        $this->actingAs($owner)->get(route('ra.grid.repairs'))->assertNotFound();
        $this->assertStringContainsString(route('ra.catalog2.repairs'), view('ra.partials.manage_prices', ['context' => 'repair'])->render());
    }

    public function test_device_grid_saves_buy_offers_and_sell_prices_by_size_and_condition_and_stock_in_shows_the_price(): void
    {
        [$shop, $owner, $manager, , $phone, $pad, $branch] = $this->shop('Sample Device Shop');
        $good = app(RaTradeConditions::class)->save($shop, $owner->id, ['name' => 'Good', 'bullets' => "Works fully", 'scope_mode' => 'global', 'scopes' => []]);

        $this->actingAs($owner)->get(route('ra.grid.devices', ['brand' => 'apple', 'device' => 'iphone']))->assertOk()
            ->assertSee('iPhone 15')->assertDontSee('iPad Air 5')->assertSee('128GB')->assertSee('Good')->assertSee('Buy and sell');

        // Buy: a Sell To Us offer for 128GB Good, then an update to the same one.
        $cell = ['device_id' => $phone, 'storage_gb' => 128, 'condition_id' => $good];
        $this->actingAs($manager)->postJson(route('ra.grid.devices.cell'), $cell + ['kind' => 'buy', 'value' => '250'])->assertOk()->assertJson(['display' => '250.00']);
        $this->actingAs($manager)->postJson(route('ra.grid.devices.cell'), $cell + ['kind' => 'buy', 'value' => '260'])->assertOk();
        $offers = DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('device_id', $phone)->get();
        $this->assertSame([1, 26000, 128, $good], [$offers->count(), (int) $offers[0]->offer_pence, (int) $offers[0]->storage_gb, (int) $offers[0]->trade_condition_id]);

        // Sell: creates one IMEI-tracked retail device, then updates its price.
        $this->actingAs($owner)->postJson(route('ra.grid.devices.cell'), $cell + ['kind' => 'sell', 'value' => '399'])->assertOk();
        $this->actingAs($owner)->postJson(route('ra.grid.devices.cell'), $cell + ['kind' => 'sell', 'value' => '389.99'])->assertOk();
        $sell = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->get(['p.*', 'd.storage_gb', 'd.condition', 'd.device_id']);
        $this->assertSame([1, 38999, 1, 'iPhone 15 128GB Good', 'Good', $phone], [$sell->count(), (int) $sell[0]->price_pence, (int) $sell[0]->serialized, $sell[0]->name, $sell[0]->condition, (int) $sell[0]->device_id]);
        $this->assertSame(0, DB::table('ra_stocks')->where('ra_product_id', $sell[0]->id)->sum('quantity'));

        $this->actingAs($owner)->get(route('ra.grid.devices', ['brand' => 'apple', 'device' => 'iphone', 'tab' => 'both']))->assertSee('260.00')->assertSee('389.99');
        $this->actingAs($owner)->get(route('ra.grid.devices', ['brand' => 'apple', 'device' => 'iphone', 'tab' => 'sell']))->assertSee('389.99')->assertDontSee('260.00');
        $this->actingAs($owner)->postJson(route('ra.grid.devices.cell'), $cell + ['kind' => 'buy', 'value' => 'x'])->assertStatus(422);
        [, $other] = $this->shop('Sample Other Device Shop');
        $this->actingAs($other)->postJson(route('ra.grid.devices.cell'), $cell + ['kind' => 'sell', 'value' => '1'])->assertNotFound();

        // Stock-in: the price is already there; keeping it changes nothing, a new price is saved.
        $this->actingAs($owner)->get(route('ra.inventory'))->assertOk()->assertSee('data-price="389.99"', false);
        $this->actingAs($owner)->post(route('ra.inventory.adjust'), ['branch_id' => $branch, 'product_id' => $sell[0]->id, 'change' => 1, 'serial' => '356938035643809', 'reason' => 'purchase', 'price' => '389.99'])
            ->assertSessionHas('message', 'Stock movement recorded.');
        $this->actingAs($owner)->post(route('ra.inventory.adjust'), ['branch_id' => $branch, 'product_id' => $sell[0]->id, 'change' => 1, 'serial' => '356938035643817', 'reason' => 'purchase', 'price' => '379'])
            ->assertSessionHas('message', 'Stock movement recorded. Sale price updated.');
        $this->assertSame(37900, (int) DB::table('ra_products')->where('id', $sell[0]->id)->value('price_pence'));
        $this->assertSame(2, (int) DB::table('ra_stocks')->where('ra_product_id', $sell[0]->id)->sum('quantity'));
    }
}
