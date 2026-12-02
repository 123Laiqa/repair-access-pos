<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * P25 live-handler HTTP tests with synthetic in-memory SQLite fixtures only.
 * Never run on MySQL. No production inventory, money or IMEI records used.
 */
class RaP25ProcurementWorkflowTest extends TestCase
{
    private User $owner;
    private User $outsider;
    private int $po;
    private int $line;
    private int $product = 21;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        $db = DB::connection('sqlite');
        if ($db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('P25 refuses any database other than in-memory SQLite.');
        }
        Schema::create('ra_shops', function (Blueprint $t) {
            $t->id(); $t->string('status', 40);
        });
        Schema::create('ra_branches', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id');
            $t->string('name'); $t->boolean('is_active')->default(true); $t->softDeletes();
        });
        Schema::create('ra_branch_user', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_branch_id'); $t->unsignedBigInteger('user_id'); $t->timestamps();
        });
        Schema::create('ra_products', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('name');
            $t->string('sku')->nullable(); $t->boolean('is_active')->default(true);
            $t->boolean('serialized')->default(false);
            $t->unsignedInteger('vat_bps')->default(2000);
            $t->unsignedBigInteger('cost_pence')->default(1000);
        });
        Schema::create('ra_stocks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_product_id'); $t->unsignedInteger('quantity')->default(0);
            $t->timestamps(); $t->unique(['ra_branch_id','ra_product_id']);
        });
        Schema::create('ra_serial_units', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_product_id'); $t->string('serial'); $t->string('status');
            $t->timestamps();
        });
        Schema::create('ra_stock_movements', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_product_id'); $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_sale_id')->nullable(); $t->integer('quantity_change');
            $t->string('reason'); $t->string('serial')->nullable(); $t->timestamps();
        });
        Schema::create('ra_audit_logs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('actor_id');
            $t->string('action'); $t->text('details')->nullable(); $t->timestamps();
        });
        // P25_RMA_TEST_USERS_TABLE
        // Minimal parent table for nullable Stripe user FK.
        Schema::create('users', function (Blueprint $t) {
            $t->id();
        });

        // P25_RMA_TEST_SALES_TABLE
        // Minimal parent table for Stripe payment attempt FK.
        Schema::create('ra_sales', function (Blueprint $t) {
            $t->id();
        });

        foreach ([
            '2026_10_26_120000_create_ra_purchase_orders.php',
            '2026_10_27_000001_create_ra_goods_receipts.php',
            '2026_10_27_100000_create_ra_supplier_rmas.php',
            '2026_10_27_150000_create_ra_stock_controls.php',
            // P25_RMA_STRIPE_TEST_MIGRATIONS
            '2026_11_17_130000_create_ra_stripe_payment_attempts.php',
            '2026_11_17_140000_create_ra_stripe_stock_reservations.php',
        ] as $migration) {
            $path = database_path('migrations/'.$migration);
            if (!is_file($path)) throw new \RuntimeException('P25 migration missing: '.$migration);
            (require $path)->up();
        }
        DB::table('ra_shops')->insert([['id'=>1,'status'=>'approved'],['id'=>2,'status'=>'approved']]);
        DB::table('ra_branches')->insert([
            ['id'=>11,'ra_shop_id'=>1,'name'=>'P25 source','is_active'=>1],
            ['id'=>12,'ra_shop_id'=>1,'name'=>'P25 destination','is_active'=>1],
            ['id'=>21,'ra_shop_id'=>2,'name'=>'Other shop','is_active'=>1],
        ]);
        DB::table('ra_products')->insert([
            ['id'=>$this->product,'ra_shop_id'=>1,'name'=>'P25 synthetic cable','sku'=>'P25','is_active'=>1,'serialized'=>0,'vat_bps'=>2000],
            ['id'=>22,'ra_shop_id'=>2,'name'=>'Other shop product','sku'=>'P25-X','is_active'=>1,'serialized'=>0,'vat_bps'=>2000],
        ]);
        $this->owner = $this->fakeUser(101,1,'owner');
        $this->outsider = $this->fakeUser(102,2,'owner');
        $supplier = DB::table('ra_po_suppliers')->insertGetId([
            'ra_shop_id'=>1,'name'=>'P25 Synthetic Supplier','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->po = DB::table('ra_purchase_orders')->insertGetId([
            'ra_shop_id'=>1,'ra_branch_id'=>11,'ra_po_supplier_id'=>$supplier,
            'created_by'=>101,'status'=>'submitted','reference'=>'PO-P25-SYNTHETIC',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->line = DB::table('ra_purchase_order_lines')->insertGetId([
            'ra_purchase_order_id'=>$this->po,'ra_product_id'=>$this->product,
            'product_name'=>'P25 synthetic cable','sku'=>'P25','quantity'=>5,
            'unit_cost_pence'=>1000,'vat_bps'=>2000,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }


    // P13_PURCHASE_ORDER_REGRESSION
    private function p13CreateDraft(): int
    {
        $supplier = (int) DB::table('ra_po_suppliers')
            ->where('ra_shop_id', 1)->value('id');

        $this->actingAs($this->owner)->post(route('ra.po.create'), [
            'ra_branch_id' => 11,
            'supplier_id' => $supplier,
            'lines' => [[
                'product_id' => $this->product,
                'quantity' => 2,
                'unit_cost' => '12.50',
            ]],
        ])->assertRedirect();

        return (int) DB::table('ra_purchase_orders')
            ->where('status', 'draft')->value('id');
    }

    public function test_p13_draft_creation_does_not_change_stock(): void
    {
        $before = $this->stock(11);
        $id = $this->p13CreateDraft();

        $this->assertGreaterThan(0, $id);
        $this->assertSame($before, $this->stock(11));
        $this->assertSame(
            1250,
            (int) DB::table('ra_purchase_order_lines')
                ->where('ra_purchase_order_id', $id)
                ->value('unit_cost_pence')
        );
    }

    public function test_p13_submit_once_and_reject_repeat(): void
    {
        $id = $this->p13CreateDraft();
        $url = route('ra.po.status', $id);

        $this->actingAs($this->owner)->post($url, [
            'action' => 'submit',
        ])->assertRedirect();

        $this->assertSame('submitted',
            DB::table('ra_purchase_orders')->where('id', $id)->value('status'));

        $this->actingAs($this->owner)->post($url, [
            'action' => 'submit',
        ])->assertStatus(422);

        $this->assertSame(0, $this->stock(11));
    }

    public function test_p13_cancelled_draft_cannot_be_submitted(): void
    {
        $id = $this->p13CreateDraft();
        $url = route('ra.po.status', $id);

        $this->actingAs($this->owner)->post($url, [
            'action' => 'cancel',
        ])->assertRedirect();

        $this->assertSame('cancelled',
            DB::table('ra_purchase_orders')->where('id', $id)->value('status'));

        $this->actingAs($this->owner)->post($url, [
            'action' => 'submit',
        ])->assertStatus(422);

        $this->assertSame(0, $this->stock(11));
    }

    public function test_p13_cross_shop_and_cashier_access_denied(): void
    {
        $id = $this->p13CreateDraft();

        $this->actingAs($this->outsider)
            ->post(route('ra.po.status', $id), [
                'action' => 'submit',
            ])->assertStatus(404);

        $cashier = $this->fakeUser(103, 1, 'cashier');

        $this->actingAs($cashier)
            ->post(route('ra.po.status', $id), [
                'action' => 'submit',
            ])->assertStatus(403);

        $this->assertSame('draft',
            DB::table('ra_purchase_orders')->where('id', $id)->value('status'));
    }

    private function fakeUser(int $id, int $shop, string $role): User
    {
        $u = new User(); $u->id=$id; $u->ra_shop_id=$shop;
        $u->ra_role=$role; $u->ra_status='active'; $u->exists=true;
        return $u;
    }

    private function stock(int $branch): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id',$branch)
            ->where('ra_product_id',$this->product)->value('quantity');
    }

    private function receive(int $quantity, string $key): void
    {
        $this->actingAs($this->owner)->post(route('ra.grn.receive',$this->po), [
            'line_id'=>$this->line,'quantity'=>$quantity,'idempotency_key'=>$key,
        ])->assertRedirect();
    }

    public function test_goods_receipt_creates_once_and_replay_cannot_duplicate_stock(): void
    {
        $key='00000000-0000-4000-8000-000000002501';
        $this->receive(3,$key);
        $this->assertSame(3,$this->stock(11));
        $this->assertSame(1,DB::table('ra_goods_receipts')->count());
        $this->assertSame(1,DB::table('ra_stock_movements')->where('reason','purchase')->count());
        $this->receive(3,$key);
        $this->assertSame(3,$this->stock(11));
        $this->assertSame(1,DB::table('ra_goods_receipts')->count());
        $this->actingAs($this->owner)->post(route('ra.grn.receive',$this->po),[
            'line_id'=>$this->line,'quantity'=>2,'idempotency_key'=>$key,
        ])->assertStatus(409);
        $this->assertSame(3,$this->stock(11));
    }

    public function test_over_receipt_rejected_and_other_shop_denied(): void
    {
        $this->receive(4,'00000000-0000-4000-8000-000000002502');
        $this->actingAs($this->owner)->post(route('ra.grn.receive',$this->po),[
            'line_id'=>$this->line,'quantity'=>2,
            'idempotency_key'=>'00000000-0000-4000-8000-000000002503',
        ])->assertSessionHasErrors('quantity');
        $this->assertSame(4,$this->stock(11));
        $this->assertSame(1,DB::table('ra_goods_receipts')->count());
        $this->actingAs($this->outsider)->post(route('ra.grn.receive',$this->po),[
            'line_id'=>$this->line,'quantity'=>1,
            'idempotency_key'=>'00000000-0000-4000-8000-000000002504',
        ])->assertStatus(404);
        $this->assertSame(4,$this->stock(11));
    }

    public function test_transfer_dispatch_receive_once_and_duplicate_denied(): void
    {
        $this->receive(5,'00000000-0000-4000-8000-000000002505');
        $this->actingAs($this->owner)->post(route('ra.stock.transfer.create'),[
            'source_branch_id'=>11,'destination_branch_id'=>12,
            'product_id'=>$this->product,'quantity'=>2,
        ])->assertRedirect();
        $transfer=(int)DB::table('ra_stock_transfers')->value('id');
        $this->assertSame('draft',DB::table('ra_stock_transfers')->value('status'));
        $this->actingAs($this->owner)->post(route('ra.stock.transfer.dispatch',$transfer))->assertRedirect();
        $this->assertSame(3,$this->stock(11));
        $this->assertSame(0,$this->stock(12));
        $this->actingAs($this->owner)->post(route('ra.stock.transfer.receive',$transfer))->assertRedirect();
        $this->assertSame(3,$this->stock(11));
        $this->assertSame(2,$this->stock(12));
        $this->actingAs($this->owner)->post(route('ra.stock.transfer.receive',$transfer))->assertStatus(409);
        $this->assertSame(2,$this->stock(12));
        $this->assertSame(1,DB::table('ra_stock_movements')->where('reason','transfer_in')->count());
    }

    public function test_supplier_return_dispatch_deducts_stock_once(): void
    {
        $this->receive(4,'00000000-0000-4000-8000-000000002506');
        $requestKey='00000000-0000-4000-8000-000000002507';
        $this->actingAs($this->owner)->post(route('ra.rma.request',$this->po),[
            'line_id'=>$this->line,'quantity'=>2,
            'reason'=>'Damaged packaging synthetic QA','request_key'=>$requestKey,
        ])->assertRedirect();
        $rma=(int)DB::table('ra_supplier_rmas')->value('id');
        $this->assertSame(4,$this->stock(11));
        $this->actingAs($this->owner)->post(route('ra.rma.decision',[$this->po,$rma]),[
            'action'=>'approve','supplier_reference'=>'P25-SUP-APPROVED',
        ])->assertRedirect();
        $dispatchKey='00000000-0000-4000-8000-000000002508';
        $url=route('ra.rma.dispatch',[$this->po,$rma]);
        $this->actingAs($this->owner)->post($url,[
            'dispatch_reference'=>'P25-DISPATCH','dispatch_key'=>$dispatchKey,
        ])->assertRedirect();
        $this->assertSame(2,$this->stock(11));
        $this->actingAs($this->owner)->post($url,[
            'dispatch_reference'=>'P25-DISPATCH','dispatch_key'=>$dispatchKey,
        ])->assertRedirect();
        $this->assertSame(2,$this->stock(11));
        $this->assertSame(1,DB::table('ra_stock_movements')->where('reason','supplier_return')->count());
    }


    // P25_RMA_RESERVATION_REGRESSION
    private function prepareApprovedRma(int $quantity = 2): int
    {
        $this->receive(4, (string) \Illuminate\Support\Str::uuid());

        $this->actingAs($this->owner)->post(route('ra.rma.request', $this->po), [
            'line_id' => $this->line,
            'quantity' => $quantity,
            'reason' => 'Synthetic reservation regression',
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertRedirect();

        $rma = (int) DB::table('ra_supplier_rmas')->value('id');

        $this->actingAs($this->owner)->post(route('ra.rma.decision', [$this->po, $rma]), [
            'action' => 'approve',
            'supplier_reference' => 'P25-RESERVATION-QA',
        ])->assertRedirect();

        $this->assertSame('approved', DB::table('ra_supplier_rmas')->where('id', $rma)->value('status'));

        return $rma;
    }

    private function reserveForRma(int $quantity, ?string $serial = null): void
    {
        $token = (string) \Illuminate\Support\Str::uuid();

        $attempt = DB::table('ra_stripe_payment_attempts')->insertGetId([
            'ra_shop_id' => 1,
            'ra_branch_id' => 11,
            'user_id' => null,
            'checkout_token' => $token,
            'request_hash' => hash('sha256', $token),
            'mode' => 'test',
            'amount_pence' => 1000,
            'currency' => 'gbp',
            'cart_snapshot' => '[]',
            'status' => 'initiating',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ra_stripe_stock_reservations')->insert([
            'ra_stripe_payment_attempt_id' => $attempt,
            'ra_shop_id' => 1,
            'ra_branch_id' => 11,
            'ra_product_id' => $this->product,
            'serial' => $serial,
            'quantity' => $quantity,
            'status' => 'reserved',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function dispatchRma(int $rma)
    {
        return $this->actingAs($this->owner)->post(
            route('ra.rma.dispatch', [$this->po, $rma]),
            [
                'dispatch_reference' => 'P25-RESERVATION-DISPATCH',
                'dispatch_key' => (string) \Illuminate\Support\Str::uuid(),
            ]
        );
    }

    public function test_rma_rejects_dispatch_when_quantity_is_reserved(): void
    {
        $rma = $this->prepareApprovedRma(2);
        $this->reserveForRma(3);

        $this->dispatchRma($rma)->assertStatus(422);

        $this->assertSame(4, $this->stock(11));
        $this->assertSame('approved', DB::table('ra_supplier_rmas')->where('id', $rma)->value('status'));
    }

    public function test_rma_rejects_dispatch_of_reserved_serial(): void
    {
        $rma = $this->prepareApprovedRma(1);
        $serial = 'P25-RESERVED-IMEI-001';

        DB::table('ra_supplier_rmas')->where('id', $rma)->update(['serial' => $serial]);

        DB::table('ra_serial_units')->insert([
            'ra_shop_id' => 1,
            'ra_branch_id' => 11,
            'ra_product_id' => $this->product,
            'serial' => $serial,
            'status' => 'in_stock',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->reserveForRma(1, $serial);

        $this->dispatchRma($rma)->assertStatus(422);

        $this->assertSame(4, $this->stock(11));
        $this->assertSame('in_stock', DB::table('ra_serial_units')->where('serial', $serial)->value('status'));
    }

    public function test_rma_allows_dispatch_when_unreserved_stock_is_sufficient(): void
    {
        $rma = $this->prepareApprovedRma(2);
        $this->reserveForRma(1);

        $this->dispatchRma($rma)->assertRedirect();

        $this->assertSame(2, $this->stock(11));
        $this->assertSame('dispatched', DB::table('ra_supplier_rmas')->where('id', $rma)->value('status'));
        $this->assertSame(1, DB::table('ra_stock_movements')->where('reason', 'supplier_return')->count());
    }

    public function test_rejected_reserved_rma_dispatch_has_no_stock_side_effects(): void
    {
        $rma = $this->prepareApprovedRma(2);
        $this->reserveForRma(4);

        $before = DB::table('ra_stock_movements')->count();

        $this->dispatchRma($rma)->assertStatus(422);

        $this->assertSame(4, $this->stock(11));
        $this->assertSame('approved', DB::table('ra_supplier_rmas')->where('id', $rma)->value('status'));
        $this->assertSame($before, DB::table('ra_stock_movements')->count());
        $this->assertNull(DB::table('ra_supplier_rmas')->where('id', $rma)->value('dispatched_at'));
    }

    public function test_stock_count_stale_expected_balance_is_rejected(): void
    {
        $this->receive(3,'00000000-0000-4000-8000-000000002509');
        $this->actingAs($this->owner)->post(route('ra.stock.count.create'),[
            'branch_id'=>11,'product_id'=>$this->product,'counted_quantity'=>2,
            'reason'=>'P25 synthetic stock count',
        ])->assertRedirect();
        $count=(int)DB::table('ra_stock_counts')->value('id');
        DB::table('ra_stocks')->where('ra_branch_id',11)->where('ra_product_id',$this->product)
            ->update(['quantity'=>4]); // synthetic isolated external stock movement
        $this->actingAs($this->owner)->post(route('ra.stock.count.post',$count))->assertStatus(409);
        $this->assertSame(4,$this->stock(11));
        $this->assertSame('draft',DB::table('ra_stock_counts')->value('status'));
    }
}
