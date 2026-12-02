<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Actual native Goods Receiving HTTP controller. Never connects to live MySQL. */
class RaW53GoodsReceiptSecurityTest extends TestCase
{
    private User $owner;
    private User $other;
    private User $cashier;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true,
        ]);
        DB::purge('sqlite');
        $db=DB::connection('sqlite');
        if ($db->getDriverName()!=='sqlite' || $db->getDatabaseName()!==':memory:') {
            throw new \RuntimeException('W53 refuses any database except SQLite :memory:');
        }
        Schema::create('ra_shops', function(Blueprint $t){$t->id();$t->string('name');$t->string('status');});
        Schema::create('users', function(Blueprint $t){$t->id();$t->string('name')->nullable();$t->string('email')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('ra_branches', function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('name');$t->boolean('is_active')->default(true);$t->softDeletes();$t->timestamps();});
        Schema::create('ra_branch_user', function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('user_id');$t->timestamps();});
        Schema::create('ra_products', function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('sku');$t->string('name');$t->boolean('serialized')->default(false);$t->timestamps();});
        Schema::create('ra_stocks',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedInteger('quantity')->default(0);$t->timestamps();$t->unique(['ra_branch_id','ra_product_id']);});
        Schema::create('ra_serial_units',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_product_id');$t->string('serial');$t->string('status');$t->timestamps();$t->unique(['ra_shop_id','serial']);});
        Schema::create('ra_stock_movements',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedBigInteger('user_id')->nullable();$t->unsignedBigInteger('ra_sale_id')->nullable();$t->integer('quantity_change');$t->string('reason');$t->string('serial')->nullable();$t->timestamps();});
        Schema::create('ra_audit_logs',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('actor_id');$t->string('action');$t->text('details')->nullable();$t->timestamps();});
        foreach(['2026_10_26_120000_create_ra_purchase_orders.php','2026_10_27_000001_create_ra_goods_receipts.php'] as $name){
            $p=database_path('migrations/'.$name);
            if (!is_file($p)) throw new \RuntimeException("W53 required migration missing: $name");
            (require $p)->up();
        }
        DB::table('ra_shops')->insert([['id'=>1,'name'=>'W53 synthetic shop','status'=>'approved'],['id'=>2,'name'=>'W53 unrelated shop','status'=>'approved']]);
        DB::table('ra_branches')->insert([['id'=>10,'ra_shop_id'=>1,'name'=>'W53 branch','is_active'=>1,'created_at'=>now(),'updated_at'=>now()],['id'=>20,'ra_shop_id'=>2,'name'=>'W53 other','is_active'=>1,'created_at'=>now(),'updated_at'=>now()]]);
        DB::table('ra_products')->insert([['id'=>100,'ra_shop_id'=>1,'sku'=>'W53-N','name'=>'W53 normal','serialized'=>0,'created_at'=>now(),'updated_at'=>now()],['id'=>101,'ra_shop_id'=>1,'sku'=>'W53-S','name'=>'W53 serial','serialized'=>1,'created_at'=>now(),'updated_at'=>now()],['id'=>200,'ra_shop_id'=>2,'sku'=>'W53-OTHER','name'=>'Other','serialized'=>0,'created_at'=>now(),'updated_at'=>now()]]);
        DB::table('ra_po_suppliers')->insert(['id'=>50,'ra_shop_id'=>1,'name'=>'Synthetic supplier','created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_purchase_orders')->insert([
            ['id'=>1000,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_po_supplier_id'=>50,'created_by'=>101,'status'=>'submitted','reference'=>'W53-PO1','created_at'=>now(),'updated_at'=>now()],
            ['id'=>1001,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_po_supplier_id'=>50,'created_by'=>101,'status'=>'draft','reference'=>'W53-PO2','created_at'=>now(),'updated_at'=>now()],
        ]);
        DB::table('ra_purchase_order_lines')->insert([
            ['id'=>3001,'ra_purchase_order_id'=>1000,'ra_product_id'=>100,'product_name'=>'Normal','sku'=>'W53-N','quantity'=>2,'unit_cost_pence'=>1000,'vat_bps'=>0,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>3002,'ra_purchase_order_id'=>1000,'ra_product_id'=>101,'product_name'=>'Serial','sku'=>'W53-S','quantity'=>2,'unit_cost_pence'=>1000,'vat_bps'=>0,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>3003,'ra_purchase_order_id'=>1001,'ra_product_id'=>100,'product_name'=>'Draft','sku'=>'W53-N','quantity'=>1,'unit_cost_pence'=>1000,'vat_bps'=>0,'created_at'=>now(),'updated_at'=>now()],
        ]);
        $this->owner=$this->user(101,1,'owner');$this->other=$this->user(201,2,'owner');$this->cashier=$this->user(102,1,'cashier');$this->manager=$this->user(103,1,'manager');
    }
    private function user(int $id,int $shop,string $role):User{$u=new User();$u->id=$id;$u->ra_shop_id=$shop;$u->ra_role=$role;$u->ra_status='active';$u->exists=true;return $u;}
    private function postReceipt(int $line,int $quantity,string $key,?string $serial=null,int $po=1000){return $this->post(route('ra.grn.receive',$po),['line_id'=>$line,'quantity'=>$quantity,'idempotency_key'=>$key,'serial'=>$serial]);}
    private function key(int $n):string{return sprintf('00000000-0000-4000-8000-%012d',$n);}
    private function qty():int{return (int)DB::table('ra_stocks')->where('ra_branch_id',10)->where('ra_product_id',100)->value('quantity');}

    public function test_successful_receipt_writes_stock_receipt_movement_and_audit():void
    {$this->actingAs($this->owner);$this->postReceipt(3001,1,$this->key(1))->assertRedirect();$this->assertSame(1,$this->qty());$this->assertDatabaseCount('ra_goods_receipts',1);$this->assertDatabaseHas('ra_stock_movements',['ra_shop_id'=>1,'quantity_change'=>1,'reason'=>'purchase']);$this->assertDatabaseHas('ra_audit_logs',['action'=>'po.goods_received']);}
    public function test_same_idempotency_key_replay_has_no_extra_stock_or_event():void
    {$this->actingAs($this->owner);$this->postReceipt(3001,1,$this->key(2))->assertRedirect();$this->postReceipt(3001,1,$this->key(2))->assertRedirect();$this->assertSame(1,$this->qty());$this->assertDatabaseCount('ra_goods_receipts',1);$this->assertDatabaseCount('ra_stock_movements',1);$this->assertDatabaseCount('ra_audit_logs',1);}
    public function test_idempotency_key_reused_with_different_quantity_is_rejected():void
    {$this->actingAs($this->owner);$this->postReceipt(3001,1,$this->key(3))->assertRedirect();$this->postReceipt(3001,2,$this->key(3))->assertStatus(409);$this->assertSame(1,$this->qty());$this->assertDatabaseCount('ra_goods_receipts',1);}
    public function test_over_receipt_is_rejected_and_has_no_second_movement():void
    {$this->actingAs($this->owner);$this->postReceipt(3001,2,$this->key(4))->assertRedirect();$this->postReceipt(3001,1,$this->key(5))->assertSessionHasErrors('quantity');$this->assertSame(2,$this->qty());$this->assertDatabaseCount('ra_goods_receipts',1);}
    public function test_draft_purchase_order_cannot_receive():void
    {$this->actingAs($this->owner);$this->postReceipt(3003,1,$this->key(6),null,1001)->assertStatus(422);$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_wrong_purchase_order_line_is_rejected():void
    {$this->actingAs($this->owner);$this->postReceipt(3003,1,$this->key(7))->assertStatus(422);$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_unrelated_shop_owner_cannot_receive_or_read():void
    {$this->actingAs($this->other);$this->postReceipt(3001,1,$this->key(8))->assertNotFound();$this->get(route('ra.grn.show',1000))->assertNotFound();$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_cashier_cannot_receive():void
    {$this->actingAs($this->cashier);$this->postReceipt(3001,1,$this->key(9))->assertForbidden();$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_unassigned_manager_cannot_receive():void
    {$this->actingAs($this->manager);$this->postReceipt(3001,1,$this->key(10))->assertForbidden();$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_serialized_requires_one_unit_and_nonempty_serial():void
    {$this->actingAs($this->owner);$this->postReceipt(3002,2,$this->key(11),'W53-IMEI-11')->assertSessionHasErrors('serial');$this->postReceipt(3002,1,$this->key(12),null)->assertSessionHasErrors('serial');$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_serialized_duplicate_serial_rejected_with_no_stock_increment():void
    {$this->actingAs($this->owner);$this->postReceipt(3002,1,$this->key(13),'W53-IMEI-13')->assertRedirect();$this->postReceipt(3002,1,$this->key(14),'W53-IMEI-13')->assertSessionHasErrors('serial');$this->assertDatabaseCount('ra_serial_units',1);$this->assertDatabaseCount('ra_goods_receipts',1);$this->assertSame(1,(int)DB::table('ra_stocks')->where('ra_product_id',101)->value('quantity'));}
    public function test_nonserialized_rejects_serial():void
    {$this->actingAs($this->owner);$this->postReceipt(3001,1,$this->key(15),'NOT-ALLOWED')->assertSessionHasErrors('serial');$this->assertDatabaseCount('ra_goods_receipts',0);}
    public function test_invalid_idempotency_key_is_rejected():void
    {$this->actingAs($this->owner);$this->postReceipt(3001,1,'not-uuid')->assertSessionHasErrors('idempotency_key');$this->assertDatabaseCount('ra_goods_receipts',0);}
}
