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
class RaW172StockTransferSecurityTest extends TestCase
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
        Schema::create('ra_stripe_stock_reservations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_stripe_payment_attempt_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->string('serial', 120)->nullable();
            $t->unsignedInteger('quantity');
            $t->string('status', 20)->default('reserved');
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->unique(['ra_stripe_payment_attempt_id', 'ra_product_id'], 'ra_stripe_reservation_attempt_product_unique');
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
        foreach ([
            '2026_10_26_120000_create_ra_purchase_orders.php',
            '2026_10_27_000001_create_ra_goods_receipts.php',
            '2026_10_27_100000_create_ra_supplier_rmas.php',
            '2026_10_27_150000_create_ra_stock_controls.php',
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


    private function createTransfer(int $quantity): int
    {
        $this->actingAs($this->owner)->post(
            route('ra.stock.transfer.create'),
            [
                'source_branch_id' => 11,
                'destination_branch_id' => 12,
                'product_id' => $this->product,
                'quantity' => $quantity,
            ]
        )->assertRedirect();

        return (int) DB::table('ra_stock_transfers')->value('id');
    }

    public function test_duplicate_dispatch_does_not_deduct_stock_twice(): void
    {
        $this->receive(5, '00000000-0000-4000-8000-000000017201');
        $id = $this->createTransfer(2);
        $url = route('ra.stock.transfer.dispatch', $id);

        $this->actingAs($this->owner)->post($url)->assertRedirect();
        $this->assertSame(3, $this->stock(11));

        $this->actingAs($this->owner)->post($url)->assertStatus(409);

        $this->assertSame(3, $this->stock(11));
        $this->assertSame(1, DB::table('ra_stock_movements')
            ->where('reason', 'transfer_out')->count());
    }

    public function test_insufficient_stock_rejects_dispatch(): void
    {
        $this->receive(1, '00000000-0000-4000-8000-000000017202');
        $id = $this->createTransfer(2);

        $this->actingAs($this->owner)->post(
            route('ra.stock.transfer.dispatch', $id)
        )->assertStatus(422);

        $this->assertSame(1, $this->stock(11));
        $this->assertSame('draft', DB::table('ra_stock_transfers')
            ->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('ra_stock_movements')
            ->where('reason', 'transfer_out')->count());
    }

    public function test_other_shop_cannot_dispatch_transfer(): void
    {
        $this->receive(5, '00000000-0000-4000-8000-000000017203');
        $id = $this->createTransfer(2);

        $this->actingAs($this->outsider)->post(
            route('ra.stock.transfer.dispatch', $id)
        )->assertStatus(404);

        $this->assertSame(5, $this->stock(11));
        $this->assertSame('draft', DB::table('ra_stock_transfers')
            ->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('ra_stock_movements')
            ->where('reason', 'transfer_out')->count());
    }
}
