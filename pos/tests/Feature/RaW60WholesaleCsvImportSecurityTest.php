<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** W60: actual W54 preview and confirmation HTTP handlers, synthetic SQLite :memory: only. */
class RaW60WholesaleCsvImportSecurityTest extends TestCase
{
    private User $supplier;
    private User $otherSupplier;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default','sqlite');
        config()->set('database.connections.sqlite',[
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true,
        ]);
        DB::purge('sqlite');
        $conn=DB::connection('sqlite');
        if ($conn->getDriverName() !== 'sqlite' || $conn->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('W60 refuses any database other than synthetic SQLite :memory:');
        }
        Schema::create('ra_shops',fn(Blueprint $t)=> $this->createShopSchema($t));
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name')->nullable();$t->string('email')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('ra_wholesale_supplier_applications',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('status');});
        Schema::create('ra_wholesale_products',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('status');$t->string('name');$t->string('sku');$t->unsignedInteger('available_quantity');$t->unsignedInteger('min_order_quantity')->default(1);$t->timestamps();});
        Schema::create('ra_wholesale_csv_import_batches',function(Blueprint $t){$t->id();$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('imported_by');$t->char('token_hash',64)->unique();$t->unsignedSmallInteger('row_count');$t->string('reason',220);$t->timestamps();});
        Schema::create('ra_wholesale_stock_revisions',function(Blueprint $t){$t->id();$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('changed_by');$t->unsignedInteger('previous_quantity');$t->unsignedInteger('new_quantity');$t->string('reason',300);$t->timestamps();});
        DB::table('ra_shops')->insert([['id'=>1,'name'=>'QA supplier A','status'=>'approved'],['id'=>2,'name'=>'QA supplier B','status'=>'approved']]);
        DB::table('ra_wholesale_supplier_applications')->insert([['ra_shop_id'=>1,'status'=>'approved'],['ra_shop_id'=>2,'status'=>'approved']]);
        DB::table('ra_wholesale_products')->insert([
            ['id'=>101,'ra_shop_id'=>1,'status'=>'approved','name'=>'Synthetic A','sku'=>'QA-SKU-A','available_quantity'=>5,'min_order_quantity'=>1,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>102,'ra_shop_id'=>1,'status'=>'approved','name'=>'Synthetic B','sku'=>'QA-SKU-B','available_quantity'=>3,'min_order_quantity'=>1,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>201,'ra_shop_id'=>2,'status'=>'approved','name'=>'Other supplier','sku'=>'QA-FOREIGN','available_quantity'=>7,'min_order_quantity'=>1,'created_at'=>now(),'updated_at'=>now()],
        ]);
        $this->supplier=$this->makeQaUser(11,1,'owner');
        $this->otherSupplier=$this->makeQaUser(22,2,'owner');
        $this->cashier=$this->makeQaUser(33,1,'cashier');
    }
    private function createShopSchema(Blueprint $t):void {$t->id();$t->string('name');$t->string('status');}
    private function makeQaUser(int $id,int $shop,string $role):User
    {
        $u=new User();$u->id=$id;$u->ra_shop_id=$shop;$u->ra_role=$role;$u->ra_status='active';$u->exists=true;return $u;
    }
    private function qaCsv(array $rows):string
    {
        return "sku,expected_quantity,new_quantity\n".implode("\n",$rows);
    }
    private function qaToken(array $rows,?int $shop=null,?int $user=null,?int $timestamp=null,?string $nonce=null):string
    {
        $payload=['shop'=>$shop??1,'user'=>$user??11,'iat'=>$timestamp??time(),'nonce'=>$nonce??bin2hex(random_bytes(16)),
            'reason'=>'W60 synthetic QA import','rows'=>$rows];
        return Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR));
    }
    private function qaRow(string $sku='QA-SKU-A',int $expected=5,int $new=6):array
    {
        return ['sku'=>$sku,'expected'=>$expected,'new'=>$new];
    }
    private function qaPreview(string $csv)
    {
        return $this->post(route('ra.wholesale.csv.preview'),['csv_text'=>$csv,'reason'=>'W60 synthetic QA import']);
    }
    private function qaConfirm(string $token)
    {
        return $this->post(route('ra.wholesale.csv.confirm'),['preview_token'=>$token]);
    }
    private function qaQty(int $product=101):int
    {
        return (int)DB::table('ra_wholesale_products')->where('id',$product)->value('available_quantity');
    }
    private function qaNoWrites():void
    {
        $this->assertSame(0,DB::table('ra_wholesale_csv_import_batches')->count());
        $this->assertSame(0,DB::table('ra_wholesale_stock_revisions')->count());
    }
    public function test_preview_is_nonposting_and_returns_one_row():void
    {
        $this->actingAs($this->supplier);
        $response=$this->qaPreview($this->qaCsv(['QA-SKU-A,5,6']));
        $response->assertOk()->assertViewIs('ra.wholesale.w54-import');
        $this->assertCount(1,$response->viewData('preview'));
        $this->assertNotEmpty($response->viewData('token'));
        $this->assertSame(5,$this->qaQty());$this->qaNoWrites();
    }
    public function test_invalid_header_is_rejected_without_write():void
    {
        $this->actingAs($this->supplier);
        $this->qaPreview("sku,new_quantity,expected_quantity\nQA-SKU-A,6,5")->assertRedirect()->assertSessionHas('error');
        $this->qaNoWrites();$this->assertSame(5,$this->qaQty());
    }
    public function test_repeated_sku_preview_is_rejected():void
    {
        $this->actingAs($this->supplier);
        $this->qaPreview($this->qaCsv(['QA-SKU-A,5,6','QA-SKU-A,5,7']))->assertSessionHas('error');
        $this->qaNoWrites();
    }
    public function test_stale_expected_quantity_preview_is_rejected():void
    {
        $this->actingAs($this->supplier);
        $this->qaPreview($this->qaCsv(['QA-SKU-A,4,6']))->assertSessionHas('error');
        $this->assertSame(5,$this->qaQty());$this->qaNoWrites();
    }
    public function test_foreign_supplier_sku_is_not_visible_to_preview():void
    {
        $this->actingAs($this->supplier);
        $this->qaPreview($this->qaCsv(['QA-FOREIGN,7,8']))->assertSessionHas('error');
        $this->assertSame(7,$this->qaQty(201));$this->qaNoWrites();
    }
    public function test_confirm_creates_batch_revision_and_quantity():void
    {
        $this->actingAs($this->supplier);
        $this->qaConfirm($this->qaToken([$this->qaRow()]))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(6,$this->qaQty());
        $this->assertSame(1,DB::table('ra_wholesale_csv_import_batches')->count());
        $this->assertSame(1,DB::table('ra_wholesale_stock_revisions')->count());
        $this->assertSame(5,(int)DB::table('ra_wholesale_stock_revisions')->value('previous_quantity'));
        $this->assertSame(6,(int)DB::table('ra_wholesale_stock_revisions')->value('new_quantity'));
    }
    public function test_same_preview_replay_changes_nothing():void
    {
        $this->actingAs($this->supplier);$token=$this->qaToken([$this->qaRow()]);
        $this->qaConfirm($token)->assertSessionHas('success');
        $this->qaConfirm($token)->assertSessionHas('error');
        $this->assertSame(6,$this->qaQty());
        $this->assertSame(1,DB::table('ra_wholesale_csv_import_batches')->count());
        $this->assertSame(1,DB::table('ra_wholesale_stock_revisions')->count());
    }
    public function test_quantity_changed_after_preview_blocks_confirmation():void
    {
        $this->actingAs($this->supplier);$token=$this->qaToken([$this->qaRow()]);
        DB::table('ra_wholesale_products')->where('id',101)->update(['available_quantity'=>8]);
        $this->qaConfirm($token)->assertSessionHas('error');
        $this->assertSame(8,$this->qaQty());$this->qaNoWrites();
    }
    public function test_multiline_batch_is_atomic_when_second_row_stale():void
    {
        $this->actingAs($this->supplier);$token=$this->qaToken([$this->qaRow(),$this->qaRow('QA-SKU-B',3,4)]);
        DB::table('ra_wholesale_products')->where('id',102)->update(['available_quantity'=>9]);
        $this->qaConfirm($token)->assertSessionHas('error');
        $this->assertSame(5,$this->qaQty(101));$this->assertSame(9,$this->qaQty(102));$this->qaNoWrites();
    }
    public function test_multiline_valid_batch_commits_all_or_nothing():void
    {
        $this->actingAs($this->supplier);
        $token=$this->qaToken([$this->qaRow(),$this->qaRow('QA-SKU-B',3,4)]);
        $this->qaConfirm($token)->assertSessionHas('success');
        $this->assertSame(6,$this->qaQty(101));$this->assertSame(4,$this->qaQty(102));
        $this->assertSame(1,DB::table('ra_wholesale_csv_import_batches')->count());
        $this->assertSame(2,DB::table('ra_wholesale_stock_revisions')->count());
    }
    public function test_expired_token_cannot_write():void
    {
        $this->actingAs($this->supplier);
        $this->qaConfirm($this->qaToken([$this->qaRow()],timestamp:time()-1200))->assertSessionHas('error');
        $this->assertSame(5,$this->qaQty());$this->qaNoWrites();
    }
    public function test_foreign_account_and_cashier_cannot_confirm():void
    {
        $token=$this->qaToken([$this->qaRow()]);
        $this->actingAs($this->otherSupplier);
        $this->qaConfirm($token)->assertSessionHas('error');
        $this->actingAs($this->cashier);
        $this->qaConfirm($token)->assertForbidden();
        $this->assertSame(5,$this->qaQty());$this->qaNoWrites();
    }
}
