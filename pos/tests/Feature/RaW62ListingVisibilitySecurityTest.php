<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** W62: authentic W61/W28 HTTP routes; database is ALWAYS synthetic SQLite :memory:. */
class RaW62ListingVisibilitySecurityTest extends TestCase
{
    private User $supplier;
    private User $otherSupplier;
    private User $buyer;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true,
        ]);
        DB::purge('sqlite');
        $db=DB::connection('sqlite');
        if($db->getDriverName()!=='sqlite'||$db->getDatabaseName()!==':memory:'){
            throw new \RuntimeException('W62 refuses non-memory SQLite database');
        }
        Schema::create('ra_shops', function(Blueprint $t){$t->id();$t->string('name');$t->string('status');});
        Schema::create('users', function(Blueprint $t){$t->id();$t->string('name')->nullable();$t->string('email')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('ra_wholesale_supplier_applications', function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('status');});
        Schema::create('ra_wholesale_products',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('status');$t->string('name');$t->string('sku');
            $t->string('category')->default('parts');$t->text('description')->nullable();$t->decimal('unit_price',10,2)->default(80);
            $t->unsignedInteger('min_order_quantity')->default(1);$t->unsignedInteger('available_quantity')->default(6);
            $t->unsignedInteger('lead_time_days')->default(2);$t->timestamps();
        });
        Schema::create('ra_wholesale_listing_visibility_audits',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('supplier_shop_id');
            $t->unsignedBigInteger('changed_by');$t->string('old_status');$t->string('new_status');
            $t->string('reason');$t->timestamps();
        });
        Schema::create('ra_wholesale_order_requests',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');
            $t->unsignedBigInteger('product_id');$t->unsignedBigInteger('requested_by');$t->string('request_key');
            $t->unsignedInteger('quantity');$t->decimal('quoted_unit_price',10,2);$t->decimal('indicative_total',13,2);
            $t->string('status')->default('requested');$t->text('buyer_note')->nullable();$t->timestamps();
        });
        DB::table('ra_shops')->insert([
            ['id'=>1,'name'=>'W62 Supplier A','status'=>'approved'],
            ['id'=>2,'name'=>'W62 Buyer','status'=>'approved'],
            ['id'=>3,'name'=>'W62 Supplier B','status'=>'approved'],
        ]);
        DB::table('ra_wholesale_supplier_applications')->insert([
            ['ra_shop_id'=>1,'status'=>'approved'],['ra_shop_id'=>3,'status'=>'approved'],
        ]);
        DB::table('ra_wholesale_products')->insert([
            ['id'=>101,'ra_shop_id'=>1,'status'=>'approved','name'=>'Synthetic Samsung','sku'=>'W62-ONE','unit_price'=>80,'available_quantity'=>6,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>102,'ra_shop_id'=>1,'status'=>'pending','name'=>'Synthetic Pending','sku'=>'W62-PENDING','unit_price'=>80,'available_quantity'=>6,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>103,'ra_shop_id'=>1,'status'=>'rejected','name'=>'Synthetic Rejected','sku'=>'W62-REJECTED','unit_price'=>80,'available_quantity'=>6,'created_at'=>now(),'updated_at'=>now()],
            ['id'=>301,'ra_shop_id'=>3,'status'=>'approved','name'=>'Other Supplier','sku'=>'W62-OTHER','unit_price'=>80,'available_quantity'=>6,'created_at'=>now(),'updated_at'=>now()],
        ]);
        $this->supplier=$this->qaUser(11,1,'owner');
        $this->otherSupplier=$this->qaUser(33,3,'owner');
        $this->buyer=$this->qaUser(22,2,'owner');
        $this->cashier=$this->qaUser(44,1,'cashier');
    }
    private function qaUser(int $id,int $shop,string $role):User
    {
        $u=new User();$u->id=$id;$u->ra_shop_id=$shop;$u->ra_role=$role;$u->ra_status='active';$u->exists=true;return $u;
    }
    private function change(int $id,string $action='pause',string $reason='W62 synthetic visibility test')
    {
        return $this->post(route('ra.wholesale.visibility.change',$id),['action'=>$action,'reason'=>$reason]);
    }
    private function listingStatus(int $id=101):string{return (string)DB::table('ra_wholesale_products')->where('id',$id)->value('status');}
    private function audits():int{return DB::table('ra_wholesale_listing_visibility_audits')->count();}
    private function qaRequest():array{return ['product_id'=>101,'quantity'=>1,'request_key'=>'W62_SYNTHETIC_REQUEST_123456789','buyer_note'=>'W62 synthetic enquiry'];}

    public function test_supplier_page_shows_only_own_approved_and_paused():void
    {
        $this->actingAs($this->supplier);
        $res=$this->get(route('ra.wholesale.visibility.index'));
        $res->assertOk()->assertViewIs('ra.wholesale.w61-listing-visibility');
        $this->assertSame([101],$res->viewData('items')->pluck('id')->all());
        $this->assertSame(0,$this->audits());
    }
    public function test_pause_saves_status_and_actor_audit():void
    {
        $this->actingAs($this->supplier);
        $this->change(101)->assertRedirect()->assertSessionHas('success');
        $this->assertSame('paused',$this->listingStatus());$this->assertSame(1,$this->audits());
        $a=DB::table('ra_wholesale_listing_visibility_audits')->first();
        $this->assertSame('approved',$a->old_status);$this->assertSame('paused',$a->new_status);
        $this->assertSame(11,(int)$a->changed_by);$this->assertSame(1,(int)$a->supplier_shop_id);
    }
    public function test_resume_restores_approval_with_second_audit():void
    {
        $this->actingAs($this->supplier);$this->change(101)->assertSessionHas('success');
        $this->change(101,'resume','W62 restore approved visibility')->assertSessionHas('success');
        $this->assertSame('approved',$this->listingStatus());$this->assertSame(2,$this->audits());
        $this->assertSame('paused',DB::table('ra_wholesale_listing_visibility_audits')->orderByDesc('id')->value('old_status'));
        $this->assertSame('approved',DB::table('ra_wholesale_listing_visibility_audits')->orderByDesc('id')->value('new_status'));
    }
    public function test_replayed_pause_cannot_repeat_audit():void
    {
        $this->actingAs($this->supplier);$this->change(101)->assertSessionHas('success');
        $this->change(101)->assertSessionHas('error');
        $this->assertSame('paused',$this->listingStatus());$this->assertSame(1,$this->audits());
    }
    public function test_replayed_resume_cannot_repeat_audit():void
    {
        $this->actingAs($this->supplier);$this->change(101)->assertSessionHas('success');
        $this->change(101,'resume')->assertSessionHas('success');
        $this->change(101,'resume')->assertSessionHas('error');
        $this->assertSame('approved',$this->listingStatus());$this->assertSame(2,$this->audits());
    }
    public function test_foreign_supplier_cannot_pause_other_supplier_product():void
    {
        $this->actingAs($this->otherSupplier);$this->change(101)->assertSessionHas('error');
        $this->assertSame('approved',$this->listingStatus());$this->assertSame(0,$this->audits());
    }
    public function test_buyer_cannot_access_supplier_page_or_pause():void
    {
        $this->actingAs($this->buyer);
        $this->get(route('ra.wholesale.visibility.index'))->assertForbidden();
        $this->change(101)->assertForbidden();$this->assertSame('approved',$this->listingStatus());$this->assertSame(0,$this->audits());
    }
    public function test_cashier_cannot_pause_listing():void
    {
        $this->actingAs($this->cashier);$this->change(101)->assertForbidden();
        $this->assertSame('approved',$this->listingStatus());$this->assertSame(0,$this->audits());
    }
    public function test_revoked_supplier_application_denies_change():void
    {
        DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',1)->update(['status'=>'pending']);
        $this->actingAs($this->supplier);$this->change(101)->assertForbidden();
        $this->assertSame('approved',$this->listingStatus());$this->assertSame(0,$this->audits());
    }
    public function test_pending_and_rejected_listings_cannot_be_resumed():void
    {
        $this->actingAs($this->supplier);
        $this->change(102,'resume')->assertSessionHas('error');
        $this->change(103,'resume')->assertSessionHas('error');
        $this->assertSame('pending',$this->listingStatus(102));$this->assertSame('rejected',$this->listingStatus(103));
        $this->assertSame(0,$this->audits());
    }
    public function test_reason_and_action_validation_block_writes():void
    {
        $this->actingAs($this->supplier);
        $this->change(101,'pause','bad')->assertSessionHasErrors('reason');
        $this->change(101,'approve','W62 prohibited action')->assertSessionHasErrors('action');
        $this->assertSame('approved',$this->listingStatus());$this->assertSame(0,$this->audits());
    }
    public function test_paused_listing_denies_direct_buyer_enquiry():void
    {
        $this->actingAs($this->supplier);$this->change(101)->assertSessionHas('success');
        $this->actingAs($this->buyer);
        $this->post(route('ra.wholesale.orders.store'),$this->qaRequest())->assertSessionHas('error');
        $this->assertSame(0,DB::table('ra_wholesale_order_requests')->count());
        $this->assertSame('paused',$this->listingStatus());
    }
    public function test_resumed_listing_allows_buyer_enquiry_again():void
    {
        $this->actingAs($this->supplier);$this->change(101)->assertSessionHas('success');
        $this->change(101,'resume')->assertSessionHas('success');
        $this->actingAs($this->buyer);
        $this->post(route('ra.wholesale.orders.store'),$this->qaRequest())->assertSessionHas('success');
        $this->assertSame(1,DB::table('ra_wholesale_order_requests')->count());
    }
}
