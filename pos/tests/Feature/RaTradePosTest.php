<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaTradeLines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Trade POS (staging approval 13 Dec): Parts / Accessories / Device sales switches and trader presets,
 * customer price lists at the counter, and bulk stock add / bulk sales. Synthetic shops only.
 */
class RaTradePosTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $shop; protected RaBranch $branch; protected User $owner; protected User $manager; protected User $cashier;
    protected int $screen; protected int $case; protected int $phone; protected int $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Sample Parts Supplier', 'slug' => 'sample-parts', 'contact_email' => 'parts@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Counter', 'is_active' => true]);
        $this->owner = $this->user('owner', $this->shop->id);
        $this->manager = $this->user('manager', $this->shop->id);
        $this->cashier = $this->user('cashier', $this->shop->id);
        foreach ([$this->cashier, $this->manager] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->screen = $this->product('SCR-1', 'Sample Screen', 4000, false, ['category' => 'Parts', 'trade_price_pence' => 3000]);
        $this->case = $this->product('CASE-1', 'Sample Case', 1000, false, ['product_line' => 'accessory', 'trade_price_pence' => 600]);
        $this->phone = $this->product('PH-1', 'Sample Phone', 20000, true, ['trade_price_pence' => 17000]);
        $this->service = $this->product('SVC-1', 'Sample Labour', 2500, false);
        $this->stock($this->screen, 50); $this->stock($this->case, 50); $this->stock($this->service, 50); $this->stock($this->phone, 3);
        foreach (['356000000000011', '356000000000012', '356000000000013'] as $s) $this->unit($this->phone, $s);
    }

    protected function user(string $role, int $shop, string $prefix = ''): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $prefix.$role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function product(string $sku, string $name, int $price, bool $serial, array $extra = [], ?int $shop = null): int
    {
        return DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $shop ?? $this->shop->id, 'sku' => $sku, 'name' => $name, 'price_pence' => $price, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => $serial, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function stock(int $product, int $qty, ?int $branch = null, ?int $shop = null): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop ?? $this->shop->id, 'ra_branch_id' => $branch ?? $this->branch->id, 'ra_product_id' => $product, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function unit(int $product, string $serial): void
    {
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $product, 'serial' => $serial, 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function sale(array $items, array $extra = []): array
    {
        return $extra + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => 'card_recorded', 'items' => $items];
    }

    protected function qty(int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $this->branch->id)->where('ra_product_id', $product)->value('quantity');
    }

    // ---- A: switches and presets ------------------------------------------------------------

    public function test_lines_are_worked_out_without_changing_stored_products(): void
    {
        $lines = RaTradeLines::linesFor($this->shop->id, DB::table('ra_products')->where('ra_shop_id', $this->shop->id)->get());
        $this->assertSame(['part', 'accessory', 'device', null], [$lines[$this->screen], $lines[$this->case], $lines[$this->phone], $lines[$this->service]]);
        $this->assertNull(DB::table('ra_products')->where('id', $this->screen)->value('product_line'));
        $this->assertSame(['part' => true, 'accessory' => true, 'device' => true], RaTradeLines::enabled($this->shop->id), 'on by default: nothing changes for existing shops');
    }

    public function test_parts_first_preset_stops_new_device_sales_only(): void
    {
        $this->actingAs($this->manager)->post('/pos/manage-features/trade-preset', ['preset' => 'parts_accessories'])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/manage-features')->assertOk()->assertSee('What you mainly sell')->assertSee('Parts sales');
        $this->actingAs($this->owner)->post('/pos/manage-features/trade-preset', ['preset' => 'parts_accessories'])->assertRedirect('/pos/manage-features');
        $this->assertSame(['part' => true, 'accessory' => true, 'device' => false], RaTradeLines::enabled($this->shop->id));
        $this->assertSame(['part', 'accessory', 'device'], RaTradeLines::order($this->shop->id));
        $this->assertTrue(\App\Support\RaShopFeatures::allows($this->shop->id, 'retail-repairs'), 'repairs are not touched');

        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->phone, 'quantity' => 1, 'serial' => '356000000000011']]))
            ->assertSessionHasErrors(['items' => 'Device sales are switched off in Manage Features (Sample Phone).']);
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->screen, 'quantity' => 2, 'serial' => ''], ['product_id' => $this->case, 'quantity' => 1, 'serial' => ''], ['product_id' => $this->service, 'quantity' => 1, 'serial' => '']]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(3, DB::table('ra_serial_units')->where('status', 'in_stock')->count(), 'devices stay in stock');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'feature.trade_preset_applied')->count());
    }

    public function test_devices_first_preset_and_single_switch_without_losing_data(): void
    {
        $this->actingAs($this->owner)->post('/pos/manage-features/trade-preset', ['preset' => 'devices_accessories']);
        $this->assertSame(['part' => false, 'accessory' => true, 'device' => true], RaTradeLines::enabled($this->shop->id));
        $this->assertSame(['device', 'accessory', 'part'], RaTradeLines::order($this->shop->id));
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->screen, 'quantity' => 1, 'serial' => '']]))->assertSessionHasErrors('items');
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->phone, 'quantity' => 1, 'serial' => '356000000000012']]))->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post('/pos/manage-features/sell-accessories', ['enabled' => 0])->assertRedirect();
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->case, 'quantity' => 1, 'serial' => '']]))
            ->assertSessionHasErrors(['items' => 'Accessories sales are switched off in Manage Features (Sample Case).']);
        $this->assertSame(50, $this->qty($this->case));
        $this->assertSame(4000, (int) DB::table('ra_products')->where('id', $this->screen)->value('price_pence'));

        $this->actingAs($this->owner)->post('/pos/manage-features/retail-checkout', ['enabled' => 0]);
        $this->assertSame(['part' => false, 'accessory' => false, 'device' => false], RaTradeLines::enabled($this->shop->id));
        $this->actingAs($this->owner)->post('/pos/manage-features/retail-checkout', ['enabled' => 1]);
        $this->assertSame(['part' => false, 'accessory' => false, 'device' => true], RaTradeLines::enabled($this->shop->id), 'own choices come back');
    }

    public function test_owner_can_set_the_line_on_a_product(): void
    {
        $p = DB::table('ra_products')->find($this->service);
        $this->actingAs($this->owner)->patch('/pos/products/'.$p->id, ['name' => $p->name, 'sku' => $p->sku, 'price' => '25.00', 'cost' => '1.00', 'vat_bps' => 2000, 'is_active' => 1, 'product_line' => 'part']);
        $this->assertSame('part', DB::table('ra_products')->where('id', $this->service)->value('product_line'));
        $this->actingAs($this->owner)->patch('/pos/products/'.$p->id, ['name' => $p->name, 'sku' => $p->sku, 'price' => '25.00', 'cost' => '1.00', 'vat_bps' => 2000, 'is_active' => 1, 'product_line' => 'shoe'])->assertSessionHasErrors('product_line');
    }

    // ---- B: customer price lists ---------------------------------------------------------------

    protected function list(string $name, string $basis = 'trade', int $bps = 0, ?int $shop = null): int
    {
        return DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $shop ?? $this->shop->id, 'name' => $name, 'basis' => $basis, 'adjust_bps' => $bps, 'rounding' => 'none', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function customer(string $name, ?int $list = null, ?int $shop = null): int
    {
        return DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop ?? $this->shop->id, 'name' => $name, 'phone' => '07000 000000', 'price_list_id' => $list, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_owner_manages_lists_and_cashier_cannot(): void
    {
        $this->actingAs($this->cashier)->get('/pos/price-lists')->assertForbidden();
        $this->actingAs($this->cashier)->post('/pos/price-lists', ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/price-lists', ['name' => 'Bulk Buyers', 'basis' => 'trade', 'percent' => '-10', 'rounding' => 'none'])->assertRedirect();
        $id = (int) DB::table('ra_price_lists')->where('name', 'Bulk Buyers')->value('id');
        $this->assertSame(-1000, (int) DB::table('ra_price_lists')->where('id', $id)->value('adjust_bps'));
        $this->actingAs($this->owner)->post('/pos/price-lists', ['name' => 'Bulk Buyers'])->assertSessionHasErrors('name');
        $this->actingAs($this->owner)->post("/pos/price-lists/$id/items", ['sku' => 'CASE-1', 'price' => '4.50'])->assertRedirect();
        $this->actingAs($this->owner)->post("/pos/price-lists/$id/items", ['sku' => 'NOPE', 'price' => '4.50'])->assertSessionHasErrors('sku');
        $this->actingAs($this->owner)->get('/pos/price-lists?list='.$id)->assertOk()->assertSee('Bulk Buyers')->assertSee('Trade price -10%')->assertSee('£4.50');

        $products = DB::table('ra_products')->whereIn('id', [$this->screen, $this->case, $this->service])->get();
        $prices = \App\Services\RaPriceLists::prices($this->shop->id, DB::table('ra_price_lists')->find($id), $products);
        $this->assertSame([2700, 450, 2250], [$prices[$this->screen], $prices[$this->case], $prices[$this->service]], 'trade -10%, own price, retail fallback -10%');

        [$otherShop, $otherOwner] = $this->otherShop();
        $this->actingAs($otherOwner)->get('/pos/price-lists?list='.$id)->assertOk()->assertDontSee('Bulk Buyers');
        $this->actingAs($otherOwner)->post("/pos/price-lists/$id", ['name' => 'Taken'])->assertNotFound();
        $this->actingAs($otherOwner)->post('/pos/customers/'.$this->customer('Mine').'/price-list', ['price_list_id' => $id])->assertNotFound();
    }

    protected function otherShop(): array
    {
        $shop = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => true]);
        return [$shop, $this->user('owner', $shop->id, 'other-')];
    }

    public function test_counter_uses_customer_list_then_counter_default_then_retail_and_keeps_charged_price(): void
    {
        $trade = $this->list('Trade A', 'trade');
        $vip = $this->list('Walk-in Promo', 'retail', -500);
        $buyer = $this->customer('Sample Trade Buyer', $trade);
        $walkinCustomer = $this->customer('Sample Retail Customer');

        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->screen, 'quantity' => 2, 'serial' => '']], ['customer_id' => $buyer]))->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->latest('id')->first();
        $this->assertSame([6000, 'Trade A', 'customer'], [(int) $sale->total_pence, $sale->price_list_name, $sale->price_list_source]);
        $this->assertSame(3000, (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->value('unit_pence'));

        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->screen, 'quantity' => 1, 'serial' => '']], ['customer_id' => $walkinCustomer]))->assertSessionHasNoErrors();
        $this->assertSame([4000, null], [(int) DB::table('ra_sales')->latest('id')->value('total_pence'), DB::table('ra_sales')->latest('id')->value('price_list_name')], 'no list and no default: retail as before');

        $this->actingAs($this->owner)->post('/pos/price-lists/counter-default', ['price_list_id' => $vip])->assertRedirect();
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([['product_id' => $this->screen, 'quantity' => 1, 'serial' => '']]))->assertSessionHasNoErrors();
        $walk = DB::table('ra_sales')->latest('id')->first();
        $this->assertSame([3800, 'counter_default'], [(int) $walk->total_pence, $walk->price_list_source]);

        // A later list change never alters a past invoice.
        DB::table('ra_price_lists')->where('id', $trade)->update(['adjust_bps' => -5000]);
        $this->assertSame(6000, (int) DB::table('ra_sales')->where('id', $sale->id)->value('total_pence'));
        $this->actingAs($this->cashier)->get('/pos/sales/'.$sale->id)->assertOk()->assertSee('Prices · Trade A');
    }

    public function test_only_owner_or_manager_can_override_or_save_a_list_and_retry_gives_one_invoice(): void
    {
        $trade = $this->list('Trade A', 'trade');
        $new = $this->customer('New Trade Customer');
        $items = [['product_id' => $this->case, 'quantity' => 3, 'serial' => '']];
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($items, ['customer_id' => $new, 'price_list_id' => $trade]))
            ->assertSessionHasErrors(['price_list_id' => 'Only an owner or manager can choose a price list for a new counter sale.']);
        $this->actingAs($this->manager)->post('/pos/checkout', $this->sale($items, ['price_list_id' => $trade, 'save_price_list' => 1]))->assertSessionHasErrors('price_list_id');

        $payload = $this->sale($items, ['customer_id' => $new, 'price_list_id' => $trade, 'save_price_list' => 1, 'branch_id' => $this->branch->id]);
        $this->actingAs($this->owner)->post('/pos/checkout', $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/checkout', $payload)->assertSessionHasNoErrors(); // network retry, same form
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(47, $this->qty($this->case), 'stock deducted once');
        $sale = DB::table('ra_sales')->first();
        $this->assertSame([1800, 'override'], [(int) $sale->total_pence, $sale->price_list_source]);
        $this->assertSame($trade, (int) DB::table('ra_customers')->where('id', $new)->value('price_list_id'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'customer.price_list_assigned')->count());

        $this->actingAs($this->owner)->post('/pos/checkout', $this->sale($items, ['price_list_id' => 999999]))->assertSessionHasErrors('price_list_id');
    }

    public function test_counter_quote_shows_the_list_and_never_another_shops_list(): void
    {
        $trade = $this->list('Trade A', 'trade');
        $buyer = $this->customer('Sample Trade Buyer', $trade);
        $this->actingAs($this->cashier)->postJson('/pos/price-lists/quote', ['customer_id' => $buyer, 'product_ids' => [$this->screen, $this->case]])
            ->assertOk()->assertJson(['list' => ['name' => 'Trade A'], 'source' => 'customer', 'prices' => [$this->screen => 3000, $this->case => 600]]);
        $this->actingAs($this->cashier)->postJson('/pos/price-lists/quote', ['price_list_id' => $trade, 'product_ids' => [$this->screen]])->assertForbidden();
        [$otherShop, $otherOwner] = $this->otherShop();
        $theirs = $this->list('Their List', 'retail', -9000, $otherShop->id);
        $this->actingAs($this->owner)->postJson('/pos/price-lists/quote', ['price_list_id' => $theirs, 'product_ids' => [$this->screen]])->assertStatus(422);
        $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->assertSee('Price list for this sale')->assertSee('Trade A')->assertDontSee('Their List');
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertDontSee('Price list for this sale');
    }

    public function test_card_link_charges_the_customer_list_and_refuses_a_one_sale_override(): void
    {
        $trade = $this->list('Trade A', 'trade');
        $buyer = $this->customer('Sample Trade Buyer', $trade);
        \Illuminate\Support\Facades\DB::beginTransaction();
        $snap = app(\App\Services\RaStripeCartSnapshot::class)->capture($this->shop->id, $this->branch->id, $this->owner->id, $buyer, [['product_id' => $this->screen, 'quantity' => 1, 'serial' => '']]);
        \Illuminate\Support\Facades\DB::rollBack();
        $this->assertSame(3000, $snap['lines'][0]['unit_pence']);
        $this->actingAs($this->owner)->post('/pos/online-payments', $this->sale([['product_id' => $this->screen, 'quantity' => 1, 'serial' => '']], ['price_list_id' => $trade]))->assertSessionHasErrors('price_list_id');
    }

    public function test_website_never_shows_trade_or_app_prices_and_app_prices_can_be_kept_for_approved_trade_accounts(): void
    {
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Cases', 'channel' => 'accessories', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_products')->where('id', $this->case)->update(['publish_website' => 1, 'website_price_pence' => 1200, 'app_price_pence' => 700]);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->shop->id, 'product_id' => $this->case, 'category_id' => $cat, 'channel' => 'accessories', 'brand' => 'Generic', 'created_at' => now(), 'updated_at' => now()]);
        \App\Support\StorefrontTenant::use($this->shop->id, $this->branch->id);
        $acct = DB::table('ra_storefront_accounts')->insertGetId(['ra_shop_id' => $this->shop->id, 'email' => 'buyer@example.test', 'verified_at' => now()]);
        $price = function (string $channel, ?int $account = null) {
            $req = \Illuminate\Http\Request::create('/api/v1/retail/catalogue');
            $req->setLaravelSession($store = app('session')->driver());
            $store->flush();
            if ($account) $store->put(\App\Http\Controllers\StorefrontAccountController::ACCOUNT, $account);
            app()->instance('request', $req);
            $before = \App\Services\StorefrontCatalogue::$channel;
            \App\Services\StorefrontCatalogue::$channel = $channel;
            try { $items = \App\Services\StorefrontCatalogue::items(); } finally { \App\Services\StorefrontCatalogue::$channel = $before; }
            $item = collect($items)->firstWhere('id', 'stock-'.$this->case);
            $this->assertStringNotContainsString('trade', strtolower(json_encode(array_keys($item))));
            return $item['price'];
        };
        try {
            $this->assertEquals(12, $price('web'), 'website price, no login');
            $this->assertEquals(7, $price('app'), 'unchanged default: app price in the app');
            $this->actingAs($this->owner)->post('/pos/price-lists/app-prices', ['app_prices_trade_only' => 1])->assertRedirect();
            $this->assertEquals(12, $price('app'), 'public app view falls back to the website price');
            $this->assertEquals(12, $price('app', $acct), 'signed in but not approved');
            $this->actingAs($this->owner)->post('/pos/price-lists/trade-buyers', ['email' => 'nobody@example.test'])->assertSessionHasErrors('email');
            $this->actingAs($this->owner)->post('/pos/price-lists/trade-buyers', ['email' => 'buyer@example.test'])->assertRedirect();
            $this->assertEquals(7, $price('app', $acct), 'approved trade account sees the app price');
            $this->assertEquals(12, $price('web', $acct), 'the website keeps the website price');
            $id = (int) DB::table('ra_trade_buyer_accounts')->value('id');
            $this->actingAs($this->cashier)->post("/pos/price-lists/trade-buyers/$id/revoke")->assertForbidden();
            $this->actingAs($this->owner)->post("/pos/price-lists/trade-buyers/$id/revoke")->assertRedirect();
            $this->assertEquals(12, $price('app', $acct));
        } finally {
            \App\Support\StorefrontTenant::reset();
        }
    }

    // ---- C: bulk stock add and bulk sales ---------------------------------------------------------

    public function test_bulk_stock_add_previews_then_adds_once_and_only_when_every_row_is_valid(): void
    {
        $this->actingAs($this->cashier)->get('/pos/inventory/bulk-add')->assertForbidden();
        $this->actingAs($this->manager)->get('/pos/inventory/bulk-add')->assertOk()->assertSee('Bulk stock add');
        $bad = "SCR-1, 10\nSCR-1, 5\nPH-1, 3\nPH-1, 356000000000011\nPH-1, 356000000000021\nPH-1, 356000000000021\nNOPE, 2\nCASE-1, abc";
        $page = $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/preview', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => $bad])->assertOk();
        $page->assertSee('SKU listed more than once')->assertSee('one row per device with its IMEI')->assertSee('already recorded in your shop')
            ->assertSee('IMEI listed more than once')->assertSee('No product with this SKU')->assertSee('Enter a whole quantity')->assertDontSee('units to Counter');

        $good = "SCR-1, 10\nCASE-1\t5\nPH-1, 356000000000021\nPH-1, 356000000000022";
        $page = $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/preview', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => $good])->assertOk()->assertSee('Add 17 units to Counter');
        preg_match('/name="batch" value="([^"]+)"/', $page->getContent(), $b); preg_match('/name="fingerprint" value="([^"]+)"/', $page->getContent(), $f);
        $confirm = ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => $good, 'batch' => $b[1], 'fingerprint' => $f[1]];
        $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/confirm', $confirm)->assertRedirect('/pos/inventory/bulk-add')->assertSessionHas('message');
        $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/confirm', $confirm)->assertSessionHas('message', 'This list was already added. Nothing was added again.');
        $this->assertSame([60, 55, 5], [$this->qty($this->screen), $this->qty($this->case), $this->qty($this->phone)]);
        $this->assertSame(2, DB::table('ra_serial_units')->whereIn('serial', ['356000000000021', '356000000000022'])->where('status', 'in_stock')->count());
        $this->assertSame(4, DB::table('ra_stock_movements')->where('reason', 'purchase')->count());
        $this->assertSame(1, DB::table('ra_bulk_stock_batches')->count());

        // Stale preview: the list is checked again on confirm, so a row that is no longer valid adds nothing.
        $lines = "SCR-1, 1\nPH-1, 356000000000023";
        $page = $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/preview', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => $lines])->assertOk();
        preg_match('/name="batch" value="([^"]+)"/', $page->getContent(), $b); preg_match('/name="fingerprint" value="([^"]+)"/', $page->getContent(), $f);
        $this->unit($this->phone, '356000000000023'); // the device was recorded another way meanwhile
        $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/confirm', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => $lines, 'batch' => $b[1], 'fingerprint' => $f[1]])->assertSessionHasErrors('lines');
        $this->assertSame(60, $this->qty($this->screen), 'all or nothing');
        $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/confirm', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => 'SCR-1, 9', 'batch' => $b[1], 'fingerprint' => $f[1]])->assertSessionHasErrors('lines');
        $this->assertSame(60, $this->qty($this->screen), 'a changed list cannot reuse a preview');
    }

    public function test_bulk_stock_add_respects_switches_and_branches(): void
    {
        $this->actingAs($this->owner)->post('/pos/manage-features/trade-preset', ['preset' => 'parts_accessories']);
        $this->actingAs($this->owner)->post('/pos/inventory/bulk-add/preview', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => "PH-1, 356000000000031\nSCR-1, 2"])
            ->assertOk()->assertSee('Device sales are switched off');
        $other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Not Mine', 'is_active' => true]);
        $this->actingAs($this->manager)->post('/pos/inventory/bulk-add/preview', ['branch_id' => $other->id, 'reason' => 'purchase', 'lines' => 'SCR-1, 2'])->assertForbidden();
        [$otherShop, $otherOwner] = $this->otherShop();
        $this->actingAs($otherOwner)->post('/pos/inventory/bulk-add/preview', ['branch_id' => $this->branch->id, 'reason' => 'purchase', 'lines' => 'SCR-1, 2'])->assertStatus(403);
    }

    public function test_bulk_sale_list_previews_prices_and_problems_then_posts_one_invoice_on_retry(): void
    {
        $trade = $this->list('Trade A', 'trade');
        $buyer = $this->customer('Sample Trade Buyer', $trade);
        DB::table('ra_serial_units')->where('serial', '356000000000013')->update(['status' => 'sold']);
        $text = "SCR-1, 4\nCASE-1 2\n356000000000011\nPH-1, 356000000000012\nPH-1, 2\n356000000000013\nSCR-1, 1\nSVC-1, 51\n999999999999999";
        $r = $this->actingAs($this->cashier)->postJson('/pos/checkout/bulk-lines', ['branch_id' => $this->branch->id, 'customer_id' => $buyer, 'lines' => $text])->assertOk();
        $rows = collect($r->json('rows'));
        $this->assertSame(['ok', 'ok', 'ok', 'ok', 'needs_imei', 'unavailable', 'duplicate', 'short', 'not_found'], $rows->pluck('status')->all());
        $this->assertSame([3000, 600, 17000, 17000], $rows->take(4)->pluck('unit_pence')->all());
        $this->assertSame(4 * 3000 + 2 * 600 + 2 * 17000, $r->json('total_pence'));
        $this->assertSame('Trade A', $r->json('price_list.name'));
        $this->assertSame(0, DB::table('ra_sales')->count(), 'checking writes nothing');

        // A one-sale list choice is for an owner or manager.
        $this->actingAs($this->cashier)->postJson('/pos/checkout/bulk-lines', ['branch_id' => $this->branch->id, 'price_list_id' => $trade, 'lines' => 'SCR-1, 1'])->assertForbidden();

        // The ready rows go through the normal checkout: one invoice, stock and devices taken once on retry.
        $items = [['product_id' => $this->screen, 'quantity' => 4, 'serial' => ''], ['product_id' => $this->case, 'quantity' => 2, 'serial' => ''],
            ['product_id' => $this->phone, 'quantity' => 1, 'serial' => '356000000000011'], ['product_id' => $this->phone, 'quantity' => 1, 'serial' => '356000000000012']];
        $payload = $this->sale($items, ['customer_id' => $buyer]);
        $this->actingAs($this->cashier)->post('/pos/checkout', $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->cashier)->post('/pos/checkout', $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame($r->json('total_pence'), (int) DB::table('ra_sales')->value('total_pence'));
        $this->assertSame([46, 48], [$this->qty($this->screen), $this->qty($this->case)]);
        $this->assertSame(0, DB::table('ra_serial_units')->where('status', 'in_stock')->count());
    }

    public function test_bulk_sale_list_respects_switches_and_branch_access(): void
    {
        $this->actingAs($this->owner)->post('/pos/manage-features/trade-preset', ['preset' => 'devices_accessories']);
        $r = $this->actingAs($this->cashier)->postJson('/pos/checkout/bulk-lines', ['branch_id' => $this->branch->id, 'lines' => "SCR-1, 1\n356000000000011"])->assertOk();
        $this->assertSame(['switched_off', 'ok'], collect($r->json('rows'))->pluck('status')->all());
        $other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Not Mine', 'is_active' => true]);
        $this->actingAs($this->cashier)->postJson('/pos/checkout/bulk-lines', ['branch_id' => $other->id, 'lines' => 'SCR-1, 1'])->assertForbidden();
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertSee('Paste a list: SKU and quantity, or IMEIs');
    }
}
