<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaStocktakeTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $case; private int $phone; private User $owner; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00'));
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-st', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'st-owner@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->cashier = User::query()->forceCreate(['name' => 'Cash', 'email' => 'st-cash@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->cashier->id] + $now);
        $this->case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Clear case', 'sku' => 'CASE-1', 'barcode' => '5012345678900', 'serialized' => 0, 'price_pence' => 999] + $now);
        $this->phone = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'iPhone 12 used', 'sku' => 'IP12', 'serialized' => 1, 'price_pence' => 29900] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->case, 'quantity' => 10] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->phone, 'quantity' => 3] + $now);
        foreach (['350000000000001', '350000000000002', '350000000000003'] as $s) {
            DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->phone, 'serial' => $s, 'status' => 'in_stock'] + $now);
        }
        config(['ra_stocktake.enabled' => true]);
        $this->travel(5)->minutes();
    }

    private function start(): int
    {
        $this->actingAs($this->owner)->post('/pos/stocktake', ['branch_id' => $this->branch, 'name' => 'December count'])->assertRedirect();
        return (int) DB::table('ra_stocktakes')->value('id');
    }

    private function counted(int $id, string $code, int $qty = 1, string $mode = 'add', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->post("/pos/stocktake/{$id}/count", ['code' => $code, 'quantity' => $qty, 'mode' => $mode]);
    }

    private function sell(int $product, int $qty = 1): void
    {
        DB::table('ra_stocks')->where('ra_product_id', $product)->where('ra_branch_id', $this->branch)->decrement('quantity', $qty);
    }

    private function stock(int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_product_id', $product)->where('ra_branch_id', $this->branch)->value('quantity');
    }

    public function test_sales_after_a_line_was_counted_are_kept_when_posting(): void
    {
        $id = $this->start();
        $this->counted($id, '5012345678900', 8, 'set')->assertSessionHas('message', 'Clear case: counted 8.');
        $this->travel(10)->minutes();
        $this->sell($this->case); // the till stays open: one case sold after it was counted (shelf now 7)
        $this->actingAs($this->owner)->get("/pos/stocktake/{$id}")->assertOk()->assertSee('Clear case')->assertSee('-2');
        $this->actingAs($this->owner)->post("/pos/stocktake/{$id}/post", ['confirm' => 1])->assertRedirect()->assertSessionHas('message', 'Stocktake posted: 1 product(s) adjusted.');
        $this->assertSame(7, $this->stock($this->case));
        $this->assertSame(-2, (int) DB::table('ra_stock_movements')->where('ra_product_id', $this->case)->value('quantity_change'));
        $this->assertSame('Stocktake #'.$id.': December count', DB::table('ra_stock_movements')->value('reason'));
        $this->assertSame('posted', DB::table('ra_stocktakes')->value('status'));
        $this->counted($id, 'CASE-1')->assertSessionHasErrors('code'); // closed
    }

    public function test_a_line_that_moved_while_being_counted_must_be_recounted(): void
    {
        $id = $this->start();
        $this->counted($id, 'CASE-1', 3);
        $this->sell($this->case);
        $this->counted($id, 'CASE-1', 2)->assertSessionHas('message', 'Clear case: counted 5.');
        $this->actingAs($this->owner)->get("/pos/stocktake/{$id}")->assertSee('Recount');
        $this->actingAs($this->owner)->post("/pos/stocktake/{$id}/post", ['confirm' => 1])->assertSessionHasErrors('stocktake');
        $this->assertSame(9, $this->stock($this->case));
        $this->counted($id, 'CASE-1', 9, 'set');
        $this->actingAs($this->owner)->post("/pos/stocktake/{$id}/post", ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(9, $this->stock($this->case));
        $this->assertSame(0, DB::table('ra_stock_movements')->count()); // count matched: nothing to change
    }

    public function test_tracked_devices_are_counted_by_imei_and_unscanned_units_are_removed(): void
    {
        $id = $this->start();
        $this->counted($id, 'IP12')->assertSessionHasErrors('code');
        $this->counted($id, '350000000000001')->assertSessionHas('message', 'iPhone 12 used: 350000000000001 counted.');
        $this->counted($id, '350000000000001')->assertSessionHas('message', '350000000000001 was already counted.');
        $this->counted($id, '350000000000002');
        $this->counted($id, '359999999999999')->assertSessionHas('message', "359999999999999 is not in this shop's stock. It is listed for checking.");
        DB::table('ra_serial_units')->where('serial', '350000000000002')->update(['status' => 'sold']); // sold after it was scanned
        $this->sell($this->phone);
        $this->actingAs($this->owner)->get("/pos/stocktake/{$id}")->assertSee('Not scanned: 350000000000003')->assertSee('359999999999999');
        $this->actingAs($this->owner)->post("/pos/stocktake/{$id}/post", ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame('removed', DB::table('ra_serial_units')->where('serial', '350000000000003')->value('status'));
        $this->assertSame('in_stock', DB::table('ra_serial_units')->where('serial', '350000000000001')->value('status'));
        $this->assertSame(1, $this->stock($this->phone));
    }

    public function test_one_failing_line_stops_the_whole_post(): void
    {
        $id = $this->start();
        $this->counted($id, 'CASE-1', 0, 'set');
        $this->counted($id, '350000000000001');
        // The case line applies first; the device line then fails, so the case change must be undone too.
        DB::table('ra_stocks')->where('ra_product_id', $this->phone)->update(['quantity' => 0]);
        $this->actingAs($this->owner)->post("/pos/stocktake/{$id}/post", ['confirm' => 1])->assertSessionHasErrors('stocktake');
        $this->assertSame(10, $this->stock($this->case));
        $this->assertSame(3, DB::table('ra_serial_units')->where('status', 'in_stock')->count());
        $this->assertSame('open', DB::table('ra_stocktakes')->value('status'));
    }

    public function test_roles_branches_shops_and_switch(): void
    {
        $this->actingAs($this->cashier)->post('/pos/stocktake', ['branch_id' => $this->branch, 'name' => 'x'])->assertForbidden();
        $id = $this->start();
        $this->actingAs($this->owner)->post('/pos/stocktake', ['branch_id' => $this->branch, 'name' => 'Second'])->assertSessionHasErrors('name');
        $this->counted($id, 'CASE-1', 4, 'set')->assertSessionHasNoErrors();
        $this->actingAs($this->cashier)->post("/pos/stocktake/{$id}/post", ['confirm' => 1])->assertForbidden();
        $this->actingAs($this->cashier)->post("/pos/stocktake/{$id}/cancel")->assertForbidden();

        $now = ['created_at' => now(), 'updated_at' => now()];
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-st', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $outsider = User::query()->forceCreate(['name' => 'Out', 'email' => 'st-out@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($outsider)->get("/pos/stocktake/{$id}")->assertNotFound();
        $this->counted($id, 'CASE-1', 1, 'add', $outsider)->assertNotFound();

        $elsewhere = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market St', 'is_active' => 1] + $now);
        $cashier2 = User::query()->forceCreate(['name' => 'C2', 'email' => 'st-c2@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $elsewhere, 'user_id' => $cashier2->id] + $now);
        $this->counted($id, 'CASE-1', 1, 'add', $cashier2)->assertForbidden();

        $this->actingAs($this->owner)->post("/pos/stocktake/{$id}/cancel")->assertRedirect();
        $this->assertSame(10, $this->stock($this->case));
        $this->assertSame(['stocktake.started', 'stocktake.cancelled'], DB::table('ra_audit_logs')->orderBy('id')->pluck('action')->all());

        config(['ra_stocktake.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/stocktake')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/inventory')->assertOk()->assertDontSee('/pos/stocktake');
    }
}
