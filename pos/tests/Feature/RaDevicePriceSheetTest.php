<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\DevicePrices\RaDevicePriceSheet as Sheet;
use App\Services\RaTradeConditions;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Buy and sell price sheet (24 Dec 2026). Sell = the shop pays the customer; Buy = the customer pays the shop. Made-up data only. */
class RaDevicePriceSheetTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name, bool $on = true): array
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        $m = fn ($model) => DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $model, 'active' => 1] + $now);
        if ($on) config(['ra_device_sheet.shops' => preg_replace('/^0?,/', '', config('ra_device_sheet.shops').','.$shop)]);
        return [$shop, $u('owner'), $u('manager'), $u('cashier'), $m('iPhone 13'), $m('iPhone 12')];
    }

    private function product(int $shop, int $device, string $cond, ?string $colour, int $pence, int $gb = 128): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => "Phone $cond $colour", 'sku' => 'S'.uniqid(), 'category' => 'Devices', 'price_pence' => $pence, 'cost_pence' => 0, 'serialized' => 1, 'is_active' => 1] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'buy', 'device_id' => $device, 'brand' => 'Apple', 'condition' => $cond, 'colour' => $colour, 'storage_gb' => $gb] + $now);
        return $id;
    }

    private function price(int $id): int
    {
        return (int) DB::table('ra_products')->where('id', $id)->value('price_pence');
    }

    private function row(int $shop, int $device, int $gb, string $key): array
    {
        return collect(Sheet::rows($shop, Models::models($shop)->where('id', $device)->values())[$device])->first(fn ($x) => $x['size'] === $gb && $x['key'] === $key);
    }

    private function save($u, array $d, int $status = 200)
    {
        return $this->actingAs($u)->postJson(route('ra.grid.devices.price'), $d)->assertStatus($status);
    }

    public function test_sell_is_what_the_shop_pays_and_buy_is_what_it_charges(): void
    {
        [$shop, $owner, $manager, $cashier, $phone] = $this->shop('Sample Sheet Shop');
        $this->actingAs($cashier)->get(route('ra.grid.devices'))->assertNotFound();
        $page = $this->actingAs($manager)->get(route('ra.grid.devices'))->assertOk()->assertSee('Your Sell price')->assertSee('Your Buy price')->assertSee('Brand new')->assertSee('Very good')->assertSee('Faulty')->assertDontSee('id="editc"', false);
        // The memory sizes this model was made in, five conditions each, and nothing written by looking.
        $this->assertSame([128, 256, 512], array_values(array_unique(array_column(Sheet::rows($shop, Models::models($shop)->where('id', $phone)->values())[$phone], 'size'))));
        $this->assertSame(0, DB::table('ra_trade_conditions')->count());

        $cell = ['device' => $phone, 'size' => 128, 'condition' => 'as_new'];
        $this->save($manager, $cell + ['side' => 'sell', 'value' => '£1,250'])->assertJson(['sell' => 125000, 'buy' => null]);
        $this->save($manager, $cell + ['side' => 'sell', 'value' => '250'])->assertJson(['sell' => 25000]);
        $this->save($manager, $cell + ['side' => 'buy', 'value' => '399.99'])->assertJson(['sell' => 25000, 'buy' => 39999, 'note' => null]);
        $v = DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->get();
        $this->assertCount(1, $v);
        $this->assertSame([25000, 'As new', 128], [(int) $v[0]->offer_pence, $v[0]->condition, (int) $v[0]->storage_gb]);
        $p = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->get(['p.*', 'd.condition', 'd.colour']);
        $this->assertCount(1, $p);
        $this->assertSame([39999, 'As new', null, 0, 1], [(int) $p[0]->price_pence, $p[0]->condition, $p[0]->colour, (int) $p[0]->publish_website, (int) $p[0]->serialized]);
        $this->assertStringContainsString('customer', $this->save($manager, $cell + ['side' => 'sell', 'value' => '500'])->json('note'));

        foreach (['', 'abc', '-5', '20000'] as $bad) $this->save($owner, $cell + ['side' => 'buy', 'value' => $bad], 422);
        $this->save($owner, $cell + ['side' => 'buy', 'value' => '0'], 422);
        $this->save($owner, ['condition' => 'mint', 'device' => $phone, 'size' => 128, 'side' => 'buy', 'value' => '9'], 422);
        [$b, $other] = $this->shop('Sample Other Shop');
        $this->save($other, $cell + ['side' => 'buy', 'value' => '1'], 422);
        $this->assertSame(39999, (int) DB::table('ra_products')->where('ra_shop_id', $shop)->value('price_pence'));
        $this->assertSame(0, DB::table('ra_products')->where('ra_shop_id', $b)->count());
        // Empty only, search and one model on its own page.
        $this->actingAs($owner)->get(route('ra.grid.devices', ['empty' => 1]))->assertOk()->assertSee('iPhone 13');
        $this->actingAs($owner)->get(route('ra.grid.devices', ['q' => 'iphone 12']))->assertOk()->assertSee('iPhone 12')->assertDontSee('iPhone 13');
        $this->actingAs($owner)->get(route('ra.grid.devices', ['model' => $phone, 'add' => '1TB']))->assertOk()->assertSee('1 TB')->assertDontSee('iPhone 12');
        // The retail device form offers the same conditions and keeps what a device already has.
        $this->product($shop, $phone, 'Excellent', 'Pink', 100);
        $this->actingAs($owner)->get(route('ra.retail.index'))->assertOk()->assertSee('<option value="Brand new">Brand new</option>', false)->assertSee('Excellent (existing)');
        $this->actingAs($owner)->get(route('ra.grid.devices', ['tab' => 'sell']))->assertOk()->assertSee('class="ds buy"', false);
    }

    public function test_one_price_covers_all_colours_until_a_colour_has_its_own(): void
    {
        [$shop, $owner, , , $phone] = $this->shop('Sample Colour Shop');
        $c = ['device' => $phone, 'size' => 128, 'condition' => 'good', 'side' => 'buy'];
        $this->save($owner, $c + ['colour' => 'Pink', 'value' => '300'], 422);
        $this->save($owner, $c + ['value' => '300'])->assertJson(['buy' => 30000]);
        $j = $this->save($owner, $c + ['colour' => 'Midnight', 'value' => '320'])->assertJson(['buy' => 30000]);
        $this->assertSame(32000, $j->json('colours.Midnight'));
        $this->assertNull($j->json('colours.Pink'));
        // The shared price moves, Midnight keeps its own; emptied, it follows again.
        $this->save($owner, $c + ['value' => '310'])->assertJson(['buy' => 31000, 'colours' => ['Midnight' => 32000]]);
        $this->assertNull($this->save($owner, $c + ['colour' => 'midnight', 'value' => ''])->json('colours.Midnight'));
        $this->save($owner, $c + ['value' => '290'])->assertJson(['buy' => 29000, 'colours' => ['Midnight' => null]]);
        $this->assertSame([29000, 29000], DB::table('ra_products')->where('ra_shop_id', $shop)->orderBy('id')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());

        // A shop that only has devices by colour: the price most of them share is the one for all colours.
        [$a, $b, $d] = [$this->product($shop, $phone, 'Very Good', 'Blue', 20000), $this->product($shop, $phone, 'Very Good', 'Pink', 20000), $this->product($shop, $phone, 'Very Good', 'Red', 25000)];
        $x = $this->row($shop, $phone, 128, 'very_good');
        $this->assertSame([20000, null, 25000], [$x['buy'], $x['colours']['Blue'], $x['colours']['Red']]);
        $n = DB::table('ra_products')->count();
        $this->save($owner, ['condition' => 'very_good', 'value' => '210'] + $c)->assertJson(['buy' => 21000]);
        $this->assertSame([21000, 21000, 25000], [$this->price($a), $this->price($b), $this->price($d)]);
        $this->assertSame($n, DB::table('ra_products')->count());
        // Every colour different: what the person typed for all colours is what they see again.
        $e = $this->product($shop, $phone, 'Like New', 'Blue', 40000); $f = $this->product($shop, $phone, 'Pristine', 'Pink', 41000);
        $this->save($owner, ['condition' => 'as_new', 'value' => '450'] + $c)->assertJson(['buy' => 45000, 'colours' => ['Pink' => 41000]]);
        $this->assertSame([45000, 41000], [$this->price($e), $this->price($f)]);
    }

    public function test_five_conditions_at_most_and_a_shops_older_ones_stay_untouched(): void
    {
        [$shop, $owner, $manager, , $phone, $old] = $this->shop('Sample Grades Shop');
        $t = app(RaTradeConditions::class);
        $grade = $t->save($shop, $owner->id, ['name' => 'Grade B · Unlocked', 'bullets' => 'x', 'scope_mode' => 'selected', 'scopes' => [['kind' => 'model', 'id' => $old]]]);
        $good = $t->save($shop, $owner->id, ['name' => 'Good', 'bullets' => "Our own words", 'scope_mode' => 'selected', 'scopes' => [['kind' => 'model', 'id' => $old]]]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $legacy = DB::table('ra_sell_valuations')->insertGetId(['ra_shop_id' => $shop, 'device_id' => $old, 'grade' => 'B', 'offer_pence' => 7700, 'active' => 1] + $t->valuationFields($shop, $old, $grade, ['storage_gb' => 128]) + ['storage_gb' => 128] + $now);
        $before = (array) DB::table('ra_sell_valuations')->find($legacy);
        $this->product($shop, $phone, 'Excellent', 'Pink', 5000);

        $this->assertSame(['Our own words'], Sheet::conditions($shop)['good']['lines']);
        $this->actingAs($owner)->get(route('ra.grid.devices'))->assertOk()->assertDontSee('Grade B')->assertSee('1 older offer and 1 device in other conditions');
        // "Good" already exists, so it is used, not doubled, and now covers every model.
        $this->save($owner, ['device' => $phone, 'size' => 128, 'condition' => 'good', 'side' => 'sell', 'value' => '99'])->assertJson(['sell' => 9900]);
        $this->assertSame([2, 'good', 'global'], [DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->count(), DB::table('ra_trade_conditions')->where('id', $good)->value('standard'), DB::table('ra_trade_conditions')->where('id', $good)->value('scope_mode')]);
        $this->assertSame($before, (array) DB::table('ra_sell_valuations')->find($legacy));

        $set = fn ($u, $d, $s = 200) => $this->actingAs($u)->postJson(route('ra.grid.devices.conditions'), $d)->assertStatus($s);
        $set($manager, ['key' => 'faulty', 'on' => false], 403);
        $set($owner, ['key' => 'sixth', 'on' => true], 422);
        // Off: gone from the sheet and refused; its price is kept and comes back.
        $set($owner, ['key' => 'good', 'on' => false])->assertJson(['conditions' => ['good' => ['on' => false]]]);
        $this->save($owner, ['device' => $phone, 'size' => 128, 'condition' => 'good', 'side' => 'sell', 'value' => '5'], 422);
        $this->assertNotContains('good', array_column(Sheet::rows($shop, Models::models($shop))[$phone], 'key'));
        $set($owner, ['key' => 'good', 'on' => true]);
        $this->assertSame(9900, $this->row($shop, $phone, 128, 'good')['sell']);
        foreach (['new', 'as_new', 'very_good', 'faulty'] as $k) $set($owner, ['key' => $k, 'on' => false]);
        $set($owner, ['key' => 'good', 'on' => false], 422);
        $set($owner, ['key' => 'as_new', 'on' => true]);

        // Renaming keeps both prices where they are, on the shop's devices too.
        $this->save($owner, ['device' => $phone, 'size' => 128, 'condition' => 'good', 'side' => 'buy', 'value' => '150']);
        $set($owner, ['key' => 'good', 'name' => 'As new', 'lines' => ''], 422);
        $set($owner, ['key' => 'good', 'name' => 'Tidy', 'lines' => "A few marks\nAll works"])->assertJson(['conditions' => ['good' => ['name' => 'Tidy', 'lines' => ['A few marks', 'All works']]]]);
        $x = $this->row($shop, $phone, 128, 'good');
        $this->assertSame(['Tidy', 9900, 15000], [$x['condition'], $x['sell'], $x['buy']]);
        $this->assertSame('iPhone 13 128GB Tidy', DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', 'like', 'DEV-%')->value('name'));
    }

    public function test_short_words_are_ready_and_detailed_ones_wait_for_approval(): void
    {
        [$shop, $owner, , , $phone] = $this->shop('Sample Words Shop');
        $short = 'Light marks that are hard to see'; $draft = 'Light marks you only see up close';
        $this->actingAs($owner)->get(route('ra.grid.devices'))->assertOk()->assertSee($short)->assertDontSee($draft);
        $this->save($owner, ['device' => $phone, 'size' => 128, 'condition' => 'very_good', 'side' => 'sell', 'value' => '99']);
        $this->assertSame(config('ra_device_sheet.conditions.very_good.short'), Sheet::conditions($shop)['very_good']['lines']);
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($owner)->get(route('ra.admin.device-prices'))->assertForbidden();
        $this->actingAs($owner)->post(route('ra.admin.device-prices.words'), [])->assertForbidden();
        $this->actingAs($admin)->get(route('ra.admin.device-prices'))->assertOk()->assertSee($draft)->assertSee('Approve the Detailed words')->assertSee('Sample Words Shop');
        $words = array_map(fn ($c) => ['short' => implode("\n", $c['short']), 'detailed' => implode("\n", $c['detailed'])], config('ra_device_sheet.conditions'));
        $words['good']['short'] = $words['very_good']['short'] = 'Our edited words';
        // Saving is not approving.
        $this->actingAs($admin)->post(route('ra.admin.device-prices.words'), ['words' => $words])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($owner)->get(route('ra.grid.devices'))->assertOk()->assertSee('Our edited words')->assertDontSee($draft);
        $this->actingAs($admin)->post(route('ra.admin.device-prices.words'), ['words' => $words, 'detailed_ok' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($owner)->get(route('ra.grid.devices'))->assertOk()->assertSee($draft);
        $this->actingAs($admin)->get(route('ra.admin.device-prices'))->assertDontSee('Approve the Detailed words');
        // What the shop already had stays as it was.
        $this->assertSame(config('ra_device_sheet.conditions.very_good.short'), Sheet::conditions($shop)['very_good']['lines']);
        $this->assertSame(['Our edited words'], Sheet::conditions($shop)['good']['lines']);
    }

    public function test_a_market_list_shows_its_range_beside_the_right_model_and_changes_no_price(): void
    {
        [$shop, $owner, , , $phone] = $this->shop('Sample List Shop');
        config(['ra_reference_prices.enabled' => true]);
        DB::table('ra_catalog_devices')->where('id', $phone)->update(['model' => 'iPhone SE (2020)']);
        $brand = DB::table('ra_master_catalogue')->insertGetId(['parent_id' => 0, 'kind' => 'brand', 'name' => 'Apple', 'sort_order' => 1, 'published' => 1]);
        foreach (['iPhone SE 2nd Gen', 'iPhone SE 3rd Gen'] as $n) DB::table('ra_master_catalogue')->insert(['parent_id' => $brand, 'kind' => 'model', 'name' => $n, 'sort_order' => 1, 'published' => 0]);
        $svc = app(\App\Services\DevicePricing\RaReferencePrices::class);
        $id = DB::table('ra_reference_sources')->where('key', 'cex-cash')->value('id');
        $svc->updateSource((int) $id, ['status' => 'approved', 'allowed_uses' => ['show'], 'licence_note' => 'Sample note for a test'], 1);
        $row = fn ($grade, $size, $low, $mid, $high) => ['brand' => 'Apple', 'model' => 'iPhone SE (2nd generation)', 'storage' => $size, 'grade' => $grade, 'price_pence' => $mid, 'low_pence' => $low, 'high_pence' => $high];
        $n = $svc->ingest((int) $id, [$row('Good', '128GB', 5000, 6000, 7500), $row('Faulty', null, 900, 900, 900)], 'list', null);
        $this->assertSame([2, 2], [$n['saved'], $n['matched']]);
        $svc->review(DB::table('ra_reference_prices')->pluck('id')->all(), 'accepted', 1);
        $good = $this->row($shop, $phone, 128, 'good');
        $this->assertSame([[5000, 6000, 7500], null, null], [$good['market']['sell'], $good['market']['buy'], $good['sell']]);
        // One price for a faulty phone of any memory size.
        foreach ([64, 256] as $gb) $this->assertSame([900, 900, 900], $this->row($shop, $phone, $gb, 'faulty')['market']['sell']);
        $this->assertNull($this->row($shop, $phone, 256, 'good')['market']['sell']);
        // Shown only: no button to fill prices with it, and asking for it does nothing.
        $this->actingAs($owner)->get(route('ra.grid.devices'))->assertOk()->assertSee('£75')->assertDontSee('Fill every empty price with')->assertDontSee('Market prices are not loaded yet');
        $this->actingAs($owner)->postJson(route('ra.grid.devices.fill'), ['brand' => 'iPhone', 'side' => 'sell', 'level' => 'low', 'go' => 1])->assertOk()->assertJson(['done' => 0]);
        $this->assertSame(0, DB::table('ra_sell_valuations')->count());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->ingest((int) $id, [$row('Good', '128GB', 6500, 6000, 7500)], 'list', null);
    }

    public function test_the_same_model_is_known_by_its_other_spellings(): void
    {
        $k = \App\Services\DevicePrices\RaModelSpelling::key(...);
        foreach ([['Samsung', 'Galaxy Z Flip 5', 'Galaxy Z Flip5'], ['Samsung', 'Samsung Galaxy S24 Plus', 'Galaxy S24+'], ['Samsung', 'Galaxy A52 (A526)', 'Galaxy A52'], ['Samsung', 'Galaxy A35 5G', 'Galaxy A35'], ['Samsung', 'Galaxy Z Fold 6 5G', 'Galaxy Z Fold6'], ['Google', 'Google Pixel 9 Pro XL', 'Pixel 9 Pro XL'],
            ['iPhone', 'iPhone SE (2022)', 'iPhone SE (3rd generation)'], ['Apple', 'iPad Mini 6', 'iPad mini (6th generation)'], ['Apple', 'iPad 10TH Gen (2022)', 'iPad (10th generation)']] as [$b, $x, $y]) $this->assertSame($k($b, $y), $k($b, $x), $x);
        foreach ([['Samsung', 'Galaxy A7 (2017)', 'Galaxy A7 (2018)'], ['Samsung', 'Galaxy A51 5G', 'Galaxy A51'], ['Samsung', 'Galaxy A32 5G', 'Galaxy A32'], ['Samsung', 'Galaxy S24 FE', 'Galaxy S24'], ['Samsung', 'Galaxy Z Flip7 FE', 'Galaxy Z Flip7'], ['Samsung', 'Galaxy Z Fold8 Ultra', 'Galaxy Z Fold8'],
            ['iPhone', 'iPhone SE (2020)', 'iPhone SE (2022)'], ['iPhone', 'iPhone 17e', 'iPhone 17']] as [$b, $x, $y]) $this->assertNotSame($k($b, $y), $k($b, $x), $x);
    }

    public function test_market_prices_come_from_approved_sources_and_never_mix_the_two_sides(): void
    {
        [$shop, $owner, , , $phone] = $this->shop('Sample Market Shop');
        config(['ra_reference_prices.enabled' => true]);
        $brand = DB::table('ra_master_catalogue')->insertGetId(['parent_id' => 0, 'kind' => 'brand', 'name' => 'Apple', 'sort_order' => 1, 'published' => 1]);
        $model = DB::table('ra_master_catalogue')->insertGetId(['parent_id' => $brand, 'kind' => 'model', 'name' => 'iPhone 13', 'sort_order' => 1, 'published' => 1]);
        $src = fn ($type, $status, $n) => DB::table('ra_reference_sources')->insertGetId(['key' => "s$n", 'name' => "Source $n", 'price_type' => $type, 'status' => $status, 'allowed_uses' => json_encode(['show', 'apply']), 'licence_checked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $add = fn ($s, $type, $p, $at = null) => DB::table('ra_reference_prices')->insert(['source_id' => $s, 'master_model_id' => $model, 'raw_model' => 'iPhone 13', 'storage_gb' => 128, 'grade' => 'Good', 'region' => 'GB', 'currency' => 'GBP', 'price_type' => $type,
            'price_pence' => $p, 'observed_at' => $at ?? now(), 'entered_via' => 'admin', 'match_status' => 'matched', 'review_status' => 'accepted', 'created_at' => now(), 'updated_at' => now()]);
        $add($src('buyback_cash', 'approved', 1), 'buyback_cash', 10000);
        $add($b = $src('buyback_cash', 'approved', 2), 'buyback_cash', 9000, now()->subDay()); $add($b, 'buyback_cash', 13000);
        $add($src('buyback_voucher', 'approved', 3), 'buyback_voucher', 99900);
        $add($src('buyback_cash', 'proposed', 4), 'buyback_cash', 100);
        $add($r = $src('retail_sale', 'approved', 5), 'retail_sale', 22000);
        $x = $this->row($shop, $phone, 128, 'good')['market'];
        $this->assertSame([[10000, 11500, 13000], [22000, 22000, 22000]], [$x['sell'], $x['buy']]);
        $fill = fn ($d) => $this->actingAs($owner)->postJson(route('ra.grid.devices.fill'), $d + ['brand' => 'iPhone', 'level' => 'medium'])->assertOk()->json();
        $this->assertSame(1, $fill(['side' => 'sell', 'go' => 0])['empty']);
        $this->assertSame(0, DB::table('ra_sell_valuations')->count());
        $this->assertSame(['done' => 1, 'skip' => 0, 'left' => 0], $fill(['side' => 'sell', 'go' => 1]));
        $this->assertSame([11500, null], [$this->row($shop, $phone, 128, 'good')['sell'], $this->row($shop, $phone, 128, 'good')['buy']]);
        // Old prices are shown but never filled in.
        DB::table('ra_reference_prices')->where('source_id', $r)->update(['observed_at' => now()->subDays(9)]);
        $this->assertSame(0, $fill(['side' => 'buy', 'go' => 0])['empty']);
    }

    public function test_switched_off_keeps_the_earlier_grid_with_the_customers_words(): void
    {
        [, $owner, , , $phone] = $this->shop('Sample Off Shop', false);
        $this->save($owner, ['device' => $phone, 'size' => 128, 'condition' => 'good', 'side' => 'sell', 'value' => '9'], 404);
        $this->actingAs($owner)->get(route('ra.grid.devices'))->assertOk()->assertSee('Device buy and sell prices')->assertSee('the customer sells to you, so it is what you pay')->assertDontSee('Your Sell price');
    }
}
