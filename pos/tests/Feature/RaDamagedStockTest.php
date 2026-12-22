<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaDamagedStock;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** SPT Manchester's request, 22 Dec: damaged and expired items stay on record per supplier and never go back on sale. Synthetic data only. */
class RaDamagedStockTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $far; private int $screen; private int $phone; private int $supplier;
    private User $owner; private User $manager; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true]);
        $this->shop = $this->shop('a');
        $this->branch = $this->row('ra_branches', ['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1]);
        $this->far = $this->row('ra_branches', ['ra_shop_id' => $this->shop, 'name' => 'Far Road', 'is_active' => 1]);
        $this->owner = $this->user('owner', $this->shop);
        $this->manager = $this->user('manager', $this->shop, $this->branch);
        $this->cashier = $this->user('cashier', $this->shop, $this->branch);
        $this->screen = $this->row('ra_products', ['ra_shop_id' => $this->shop, 'sku' => 'SCR-1', 'name' => 'Sample screen', 'price_pence' => 5000, 'cost_pence' => 2000, 'is_active' => 1]);
        $this->phone = $this->row('ra_products', ['ra_shop_id' => $this->shop, 'sku' => 'PH-1', 'name' => 'Sample phone', 'price_pence' => 20000, 'cost_pence' => 9000, 'serialized' => 1, 'is_active' => 1]);
        $this->row('ra_stocks', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->screen, 'quantity' => 10]);
        $this->row('ra_stocks', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->phone, 'quantity' => 1]);
        $this->row('ra_serial_units', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->phone, 'serial' => 'SN-IN', 'status' => 'in_stock']);
        $this->supplier = $this->row('ra_po_suppliers', ['ra_shop_id' => $this->shop, 'name' => 'Sample Parts Ltd']);
        $this->switchOn($this->shop);
    }

    private function row(string $t, array $d): int { return DB::table($t)->insertGetId($d + ['created_at' => now(), 'updated_at' => now()]); }
    private function shop(string $s): int { return $this->row('ra_shops', ['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail']); }
    private function switchOn(int $shop): void { DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $shop, 'feature' => 'damaged-stock', 'enabled' => 1]); }
    private function user(string $role, int $shop, ?int $branch = null): User
    {
        $u = User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-$shop@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        if ($branch) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }
    private function sale(int $product, int $qty, ?int $unit = null): array
    {
        $sale = $this->row('ra_sales', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'subtotal_pence' => 100, 'vat_pence' => 0, 'total_pence' => 100, 'paid_pence' => 100, 'payment_method' => 'cash', 'status' => 'completed']);
        $line = $this->row('ra_sale_lines', ['ra_sale_id' => $sale, 'ra_product_id' => $product, 'ra_serial_unit_id' => $unit, 'product_name' => 'Sample', 'sku' => 'S', 'quantity' => $qty, 'unit_pence' => 100, 'line_pence' => 100, 'vat_bps' => 0, 'vat_pence' => 0]);
        return [$sale, $line];
    }
    private function form(array $d = []): array
    {
        return $d + ['branch_id' => $this->branch, 'product_id' => $this->screen, 'quantity' => 1, 'kind' => 'damaged', 'source' => 'customer', 'supplier_id' => $this->supplier, 'request_key' => (string) Str::uuid()];
    }
    private function stock(int $product): int { return (int) DB::table('ra_stocks')->where('ra_branch_id', $this->branch)->where('ra_product_id', $product)->value('quantity'); }

    public function test_a_part_brought_back_is_kept_on_record_and_never_becomes_stock(): void
    {
        [$sale] = $this->sale($this->screen, 2);
        $before = DB::table('ra_sales')->find($sale);
        $this->actingAs($this->cashier)->post('/pos/damaged-stock', $form = $this->form(['receipt' => 'RA-'.str_pad((string) $sale, 6, '0', STR_PAD_LEFT), 'note' => 'Lines on screen']))
            ->assertRedirect('/pos/damaged-stock');
        $this->post('/pos/damaged-stock', $form); // double click
        $this->assertSame(1, DB::table('ra_damaged_stock')->count());
        $this->assertDatabaseHas('ra_damaged_stock', ['ra_sale_id' => $sale, 'ra_po_supplier_id' => $this->supplier, 'status' => 'with_us', 'unit_cost_pence' => 2000]);
        $this->assertSame(10, $this->stock($this->screen));
        $this->assertEquals($before, DB::table('ra_sales')->find($sale));
        // No more than were sold on that receipt.
        $this->post('/pos/damaged-stock', $this->form(['receipt' => (string) $sale, 'quantity' => 2]))->assertSessionHasErrors('quantity');
        $this->post('/pos/damaged-stock', $this->form(['receipt' => '999999']))->assertSessionHasErrors('receipt');
        // No later step puts it back.
        $id = DB::table('ra_damaged_stock')->value('id');
        foreach (array_keys(RaDamagedStock::STATUSES) as $s) $this->actingAs($this->owner)->post('/pos/damaged-stock/update', ['ids' => [$id], 'status' => $s])->assertSessionHasNoErrors();
        $this->assertSame(10, $this->stock($this->screen));
        $this->assertSame(0, DB::table('ra_stock_movements')->count());
    }

    public function test_items_from_the_shelf_leave_sellable_stock_once(): void
    {
        $this->actingAs($this->manager)->post('/pos/damaged-stock', $form = $this->form(['source' => 'shelf', 'kind' => 'expired', 'quantity' => 3]))->assertSessionHasNoErrors();
        $this->post('/pos/damaged-stock', $form);
        $this->assertSame(7, $this->stock($this->screen));
        $this->assertDatabaseHas('ra_stock_movements', ['ra_product_id' => $this->screen, 'quantity_change' => -3, 'reason' => 'damage']);
        $this->post('/pos/damaged-stock', $this->form(['source' => 'shelf', 'quantity' => 8]))->assertSessionHasErrors('quantity');
        $this->post('/pos/damaged-stock', $this->form(['source' => 'shelf', 'product_id' => $this->phone]))->assertSessionHasErrors('serial');
        $this->post('/pos/damaged-stock', $this->form(['product_id' => $this->phone, 'serial' => 'SN-IN']))->assertSessionHasErrors('serial'); // still in stock
        $this->post('/pos/damaged-stock', $this->form(['source' => 'shelf', 'product_id' => $this->phone, 'serial' => 'SN-IN']))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->stock($this->phone));
        $this->assertDatabaseMissing('ra_serial_units', ['serial' => 'SN-IN', 'status' => 'in_stock']);
        $this->post('/pos/damaged-stock', $this->form(['product_id' => $this->phone, 'serial' => 'SN-IN']))->assertSessionHasErrors('serial');
        $this->actingAs($this->cashier)->post('/pos/damaged-stock', $this->form(['source' => 'shelf']))->assertSessionHasErrors('source');
        $this->assertSame(2, DB::table('ra_damaged_stock')->count());
    }

    public function test_the_returns_page_feeds_the_list_without_counting_twice_and_blocks_putting_it_back(): void
    {
        config(['ra_financial.actions_enabled' => true]);
        $return = function (int $sale, int $line, string $checked) {
            $r = $this->row('ra_sale_returns', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_sale_id' => $sale, 'status' => 'approved', 'reason' => 'x']);
            $l = $this->row('ra_sale_return_lines', ['ra_sale_return_id' => $r, 'ra_sale_line_id' => $line, 'quantity' => 1, 'amount_pence' => 100, 'vat_pence' => 0]);
            $this->row('ra_return_condition_checks', ['ra_shop_id' => $this->shop, 'ra_sale_return_line_id' => $l, 'inspected_by' => $this->owner->id, 'condition' => $checked]);
            return $l;
        };
        $decide = fn (int $l, array $d) => app(\App\Http\Controllers\RaFinancialController::class)->inspectReturnLine(tap(\Illuminate\Http\Request::create('/x', 'POST', $d), fn ($q) => $q->setUserResolver(fn () => $this->owner)), $l);

        [$sale, $line] = $this->sale($this->screen, 1);
        $l = $return($sale, $line, 'faulty');
        $decide($l, ['disposition' => 'quarantine', 'condition' => 'faulty']);
        $this->assertDatabaseHas('ra_damaged_stock', ['ra_sale_return_line_id' => $l, 'source' => 'return', 'kind' => 'faulty', 'quantity' => 1]);

        // Logged at the counter first, then returned: one record, linked.
        [$sale2, $line2] = $this->sale($this->screen, 1);
        $this->actingAs($this->cashier)->post('/pos/damaged-stock', $this->form(['receipt' => (string) $sale2]))->assertSessionHasNoErrors();
        $l2 = $return($sale2, $line2, 'damaged');
        $decide($l2, ['disposition' => 'discard', 'condition' => 'damaged']);
        $this->assertSame(1, DB::table('ra_damaged_stock')->where('ra_sale_id', $sale2)->count());
        $this->assertDatabaseHas('ra_damaged_stock', ['ra_sale_id' => $sale2, 'ra_sale_return_line_id' => $l2]);

        // A tracked unit on the list can't be put back into stock from Returns.
        $unit = $this->row('ra_serial_units', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->phone, 'serial' => 'SN-SOLD', 'status' => 'sold']);
        [$sale3, $line3] = $this->sale($this->phone, 1, $unit);
        DB::table('ra_serial_units')->where('id', $unit)->update(['ra_sale_id' => $sale3]);
        $this->post('/pos/damaged-stock', $this->form(['product_id' => $this->phone, 'serial' => 'SN-SOLD']))->assertSessionHasNoErrors();
        try { $decide($return($sale3, $line3, 'good'), ['disposition' => 'restock', 'condition' => 'good']); $this->fail('Restocked a damaged unit'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertStringContainsString('damaged stock list', $e->getMessage()); }
        $this->assertSame('sold', DB::table('ra_serial_units')->where('id', $unit)->value('status'));
        $this->assertSame(10, $this->stock($this->screen));

        // Switched off: Returns works as before and nothing is added.
        DB::table('ra_feature_preferences')->where('feature', 'damaged-stock')->update(['enabled' => 0]);
        [$sale4, $line4] = $this->sale($this->screen, 1);
        $n = DB::table('ra_damaged_stock')->count();
        $decide($return($sale4, $line4, 'faulty'), ['disposition' => 'discard', 'condition' => 'faulty']);
        $this->assertSame($n, DB::table('ra_damaged_stock')->count());
    }

    public function test_supplier_lists_roles_branches_and_shops_stay_separate(): void
    {
        $this->actingAs($this->owner)->post('/pos/damaged-stock', $this->form(['quantity' => 2, 'note' => '=1+1']));
        $this->post('/pos/damaged-stock', $this->form(['branch_id' => $this->far, 'supplier_id' => null, 'new_supplier' => 'Another Supplier']));
        $this->post('/pos/damaged-stock', $this->form(['new_supplier' => 'another supplier'])); // same name, not a second supplier
        $this->assertSame(2, DB::table('ra_po_suppliers')->count());
        $page = $this->get('/pos/damaged-stock?supplier='.$this->supplier)->assertOk()->assertSee('Sample Parts Ltd')->assertSee('£40.00');
        $this->assertCount(1, $page->viewData('items'));
        $csv = $this->get('/pos/damaged-stock/export?supplier='.$this->supplier)->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv); $this->assertStringContainsString('20.00', $csv); $this->assertStringNotContainsString('Another', $csv);
        $this->getJson('/pos/damaged-stock/products?q=scre')->assertOk()->assertJsonPath('products.0.id', $this->screen);

        // A cashier sees only their branch, no costs, and can't change the list.
        $page = $this->actingAs($this->cashier)->get('/pos/damaged-stock')->assertOk()->assertDontSee('£40.00')->assertDontSee('Mark ticked items as');
        $this->assertCount(2, $page->viewData('items'));
        $this->assertStringNotContainsString('Unit cost', $this->get('/pos/damaged-stock/export')->streamedContent());
        $first = DB::table('ra_damaged_stock')->where('ra_branch_id', $this->branch)->value('id');
        $this->post('/pos/damaged-stock/update', ['ids' => [$first], 'status' => 'sent'])->assertForbidden();
        $this->post('/pos/damaged-stock', $this->form(['branch_id' => $this->far]))->assertForbidden();
        $far = DB::table('ra_damaged_stock')->where('ra_branch_id', $this->far)->value('id');
        $this->actingAs($this->manager)->post('/pos/damaged-stock/update', ['ids' => [$first, $far], 'status' => 'sent'])->assertNotFound();
        $this->post('/pos/damaged-stock/update', ['ids' => [$first], 'status' => 'sent'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ra_damaged_stock', ['id' => $first, 'status' => 'sent']);
        $this->assertDatabaseHas('ra_damaged_stock', ['id' => $far, 'status' => 'with_us']);

        // Another shop: off until its owner switches it on, and never sees or uses this shop's records.
        $b = $this->shop('b'); $other = $this->user('owner', $b);
        $this->actingAs($other)->get('/pos/damaged-stock')->assertForbidden();
        $this->assertFalse(RaShopFeatures::allows($b, 'damaged-stock'));
        $this->assertStringNotContainsString('/pos/damaged-stock"', $this->get('/pos')->getContent());
        $this->post(route('ra.features.preference', 'damaged-stock'), ['enabled' => 1]);
        $this->assertCount(0, $this->get('/pos/damaged-stock')->assertOk()->viewData('items'));
        $this->post('/pos/damaged-stock/update', ['ids' => [$first], 'status' => 'credited'])->assertNotFound();
        $bb = $this->row('ra_branches', ['ra_shop_id' => $b, 'name' => 'B', 'is_active' => 1]);
        $this->post('/pos/damaged-stock', $this->form(['branch_id' => $bb]))->assertSessionHasErrors('product_id');
        $mine = $this->row('ra_products', ['ra_shop_id' => $b, 'sku' => 'B1', 'name' => 'B item', 'price_pence' => 1, 'is_active' => 1]);
        $this->post('/pos/damaged-stock', $this->form(['branch_id' => $bb, 'product_id' => $mine]))->assertSessionHasErrors('supplier_id');
    }

    public function test_it_is_in_the_stock_menu_when_on_and_the_migration_starts_it_for_spt_only(): void
    {
        $this->actingAs($this->owner)->get('/pos/menu/stock')->assertOk()->assertSee('Damaged Stock');
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->update(['enabled' => 0]);
        $this->get('/pos/menu/stock')->assertOk()->assertDontSee('Damaged Stock');

        $spt = $this->shop('spt'); $c = $this->shop('c');
        DB::table('ra_shops')->where('id', $spt)->update(['name' => 'SPT Manchester']);
        $m = require database_path('migrations/2026_12_22_150000_create_ra_damaged_stock.php');
        $m->up(); $m->up();
        $this->assertTrue(RaShopFeatures::allows($spt, 'damaged-stock'));
        $this->assertFalse(RaShopFeatures::allows($c, 'damaged-stock'));
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'damaged-stock')); // an owner's own choice is kept
    }
}
