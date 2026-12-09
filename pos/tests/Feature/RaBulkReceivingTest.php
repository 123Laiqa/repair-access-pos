<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** 0104 bulk stock: many IMEIs against one goods-receiving line. Synthetic data only. */
class RaBulkReceivingTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other;
    private User $owner; private User $manager; private User $cashier;
    private int $phone; private int $cable; private int $po; private int $phoneLine; private int $cableLine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Recv Shop', 'slug' => 'recv-shop', 'contact_email' => 'recv@example.test', 'status' => 'approved']);
        $this->owner = $this->user('recv-owner@example.test', 'owner');
        $this->manager = $this->user('recv-mgr@example.test', 'manager');
        $this->cashier = $this->user('recv-cash@example.test', 'cashier');
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Main', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Other', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->other->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->phone = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'PH', 'name' => 'Sample Phone', 'price_pence' => 20000, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->cable = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CB', 'name' => 'Sample Cable', 'price_pence' => 900, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $supplier = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sample Supplier', 'created_at' => now(), 'updated_at' => now()]);
        $this->po = DB::table('ra_purchase_orders')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_po_supplier_id' => $supplier, 'created_by' => $this->owner->id, 'status' => 'submitted', 'reference' => 'PO-RECV-1', 'created_at' => now(), 'updated_at' => now()]);
        $this->phoneLine = $this->line($this->phone, 'Sample Phone', 4, 15000);
        $this->cableLine = $this->line($this->cable, 'Sample Cable', 10, 200);
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->other->id, 'ra_product_id' => $this->phone, 'serial' => '359000000000999', 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $email, string $role): User
    {
        return User::create(['name' => strtok($email, '@'), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function line(int $product, string $name, int $qty, int $cost): int
    {
        return DB::table('ra_purchase_order_lines')->insertGetId(['ra_purchase_order_id' => $this->po, 'ra_product_id' => $product, 'product_name' => $name, 'sku' => 'S', 'quantity' => $qty, 'unit_cost_pence' => $cost, 'vat_bps' => 2000, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function url(string $suffix = ''): string
    {
        return '/pos/purchase-orders/'.$this->po.'/receive'.$suffix;
    }

    private function stock(): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $this->branch->id)->where('ra_product_id', $this->phone)->value('quantity');
    }

    public function test_check_reports_row_errors_without_writing(): void
    {
        $rows = "359000000000101, 140.00, A1, 2\n359000000000101\n359000000000999\n, 10\n359000000000102, abc\n359000000000103, , ".str_repeat('x', 41);
        $json = $this->actingAs($this->owner)->postJson($this->url('/bulk-check'), ['line_id' => $this->phoneLine, 'rows' => $rows])->assertOk()->json();
        $this->assertSame([true, false, false, false, false, false], array_column($json['rows'], 'ok'));
        $this->assertSame(14000, $json['rows'][0]['unit_cost_pence']);
        $this->assertSame('A1', $json['rows'][0]['box_number']);
        $this->assertStringContainsString('more than once', $json['rows'][1]['errors'][0]);
        $this->assertStringContainsString('Already recorded', $json['rows'][2]['errors'][0]);
        $this->assertStringContainsString('Enter the IMEI', $json['rows'][3]['errors'][0]);
        $this->assertStringContainsString('Unit cost', $json['rows'][4]['errors'][0]);
        $this->assertNull($json['rows'][4]['unit_cost_pence']);
        $this->assertStringContainsString('40 characters', $json['rows'][5]['errors'][0]);
        $this->assertSame(0, DB::table('ra_goods_receipts')->count());
        $this->assertSame(1, DB::table('ra_serial_units')->count());
    }

    public function test_a_valid_batch_posts_every_device_once(): void
    {
        $key = (string) Str::uuid();
        $payload = ['line_id' => $this->phoneLine, 'batch_key' => $key, 'rows' => "359000000000101, 140.00, A1, 2\n359000000000102\n359000000000103\t160\tB2\t1"];
        $this->actingAs($this->manager)->post($this->url('/bulk'), $payload)->assertForbidden(); // order is at a branch they are not assigned to
        $this->actingAs($this->owner)->post($this->url('/bulk'), $payload)->assertRedirect()->assertSessionHas('message', '3 devices received. Stock and movements recorded.');
        $this->assertSame(3, $this->stock());
        $this->assertSame(3, DB::table('ra_goods_receipts')->where('batch_key', $key)->count());
        $this->assertSame([14000, 15000, 16000], DB::table('ra_goods_receipts')->where('batch_key', $key)->orderBy('id')->pluck('unit_cost_pence')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('B2', DB::table('ra_serial_units')->where('serial', '359000000000103')->value('box_number'));
        $this->assertSame('in_stock', DB::table('ra_serial_units')->where('serial', '359000000000101')->value('status'));
        $this->assertSame(3, DB::table('ra_stock_movements')->where('reason', 'purchase')->where('ra_product_id', $this->phone)->count());
        // A retry of the same batch adds nothing; the same key with other devices is refused.
        $this->actingAs($this->owner)->post($this->url('/bulk'), $payload)->assertSessionHas('message', 'This delivery batch was already received. No duplicate stock added.');
        $this->actingAs($this->owner)->post($this->url('/bulk'), ['rows' => "359000000000104"] + $payload)->assertStatus(409);
        $this->assertSame(3, $this->stock());
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'po.goods_received_bulk')->count());
    }

    public function test_one_bad_row_rejects_the_whole_batch(): void
    {
        $this->actingAs($this->owner)->post($this->url('/bulk'), ['line_id' => $this->phoneLine, 'batch_key' => (string) Str::uuid(), 'rows' => "359000000000101\n359000000000999"])
            ->assertRedirect()->assertSessionHasErrors('rows')->assertSessionHas('bulk_check');
        $this->assertSame(0, DB::table('ra_goods_receipts')->count());
        $this->assertSame(0, $this->stock());
        $this->assertNull(DB::table('ra_serial_units')->where('serial', '359000000000101')->first());
    }

    public function test_more_devices_than_due_or_untracked_lines_are_refused(): void
    {
        DB::table('ra_goods_receipts')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_purchase_order_id' => $this->po, 'ra_purchase_order_line_id' => $this->phoneLine, 'ra_product_id' => $this->phone, 'received_by' => $this->owner->id, 'quantity' => 3, 'idempotency_key' => 'prior', 'created_at' => now(), 'updated_at' => now()]);
        $json = $this->actingAs($this->owner)->postJson($this->url('/bulk'), ['line_id' => $this->phoneLine, 'batch_key' => (string) Str::uuid(), 'rows' => "359000000000101\n359000000000102"])->assertStatus(422)->json();
        $this->assertSame([true, false], array_column($json['rows'], 'ok'));
        $this->actingAs($this->owner)->postJson($this->url('/bulk-check'), ['line_id' => $this->cableLine, 'rows' => '123'])->assertOk()->assertJsonPath('rows.0.ok', false);
    }

    public function test_other_shops_cashiers_and_closed_orders_are_refused(): void
    {
        $otherShop = RaShop::create(['name' => 'Other', 'slug' => 'other-recv', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $outsider = User::create(['name' => 'Outsider', 'email' => 'out@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $otherShop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $payload = ['line_id' => $this->phoneLine, 'batch_key' => (string) Str::uuid(), 'rows' => '359000000000101'];
        $this->actingAs($outsider)->postJson($this->url('/bulk-check'), $payload)->assertNotFound();
        $this->actingAs($outsider)->postJson($this->url('/bulk'), $payload)->assertNotFound();
        $this->actingAs($this->cashier)->postJson($this->url('/bulk'), $payload)->assertForbidden();
        DB::table('ra_purchase_orders')->where('id', $this->po)->update(['status' => 'received']);
        $this->actingAs($this->owner)->postJson($this->url('/bulk'), $payload)->assertStatus(422);
        $this->assertSame(0, DB::table('ra_goods_receipts')->count());
    }

    public function test_receiving_page_shows_the_bulk_panel_for_tracked_lines(): void
    {
        $this->actingAs($this->owner)->get($this->url())->assertOk()->assertSee('Receive several devices')->assertSee('IMEI, unit cost, box, row', false);
    }
}
