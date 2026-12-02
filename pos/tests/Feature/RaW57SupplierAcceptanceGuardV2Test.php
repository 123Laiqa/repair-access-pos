<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Isolated actual W56/W28 HTTP endpoint test. Absolutely no production DB access. */
class RaW57SupplierAcceptanceGuardV2Test extends TestCase
{
    private User $supplier;
    private User $other;
    private User $buyer;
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
        if ($conn->getDriverName()!=='sqlite' || $conn->getDatabaseName()!==':memory:') {
            throw new \RuntimeException('W57 refuses to run against anything except SQLite :memory:');
        }
        Schema::create('ra_shops',function(Blueprint $t){$t->id();$t->string('name');$t->string('status');});
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name')->nullable();$t->string('email')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('ra_wholesale_supplier_applications',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('status');});
        Schema::create('ra_wholesale_products',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('status');$t->string('name');$t->string('sku');$t->unsignedInteger('available_quantity');$t->unsignedInteger('min_order_quantity')->default(1);});
        Schema::create('ra_wholesale_order_requests',function(Blueprint $t){$t->id();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('product_id');$t->unsignedInteger('quantity');$t->string('status');$t->text('supplier_note')->nullable();$t->unsignedBigInteger('decided_by')->nullable();$t->timestamp('decided_at')->nullable();$t->timestamps();});
        Schema::create('ra_wholesale_handoffs',function(Blueprint $t){$t->id();$t->unsignedBigInteger('order_request_id')->unique();$t->string('status');});
        DB::table('ra_shops')->insert([['id'=>1,'name'=>'W57 Supplier','status'=>'approved'],['id'=>2,'name'=>'W57 buyer','status'=>'approved'],['id'=>3,'name'=>'W57 unrelated','status'=>'approved']]);
        DB::table('ra_wholesale_supplier_applications')->insert([['ra_shop_id'=>1,'status'=>'approved'],['ra_shop_id'=>3,'status'=>'approved']]);
        DB::table('ra_wholesale_products')->insert([['id'=>101,'ra_shop_id'=>1,'status'=>'approved','name'=>'W57 Samsung','sku'=>'W57-101','available_quantity'=>3,'min_order_quantity'=>1],['id'=>303,'ra_shop_id'=>3,'status'=>'approved','name'=>'W57 other','sku'=>'W57-303','available_quantity'=>1,'min_order_quantity'=>1]]);
        $this->insertSyntheticEnquiry(1,1,'requested');
        $this->supplier=$this->makeSyntheticUser(11,1,'owner');
        $this->buyer=$this->makeSyntheticUser(22,2,'owner');
        $this->other=$this->makeSyntheticUser(33,3,'owner');
        $this->cashier=$this->makeSyntheticUser(44,1,'cashier');
    }
    private function makeSyntheticUser(int $id,int $shop,string $role):User
    {
        $u=new User();$u->id=$id;$u->ra_shop_id=$shop;$u->ra_role=$role;$u->ra_status='active';$u->exists=true;return $u;
    }
    private function insertSyntheticEnquiry(int $id,int $quantity,string $status='requested',int $supplier=1,int $product=101):void
    {
        DB::table('ra_wholesale_order_requests')->insert(['id'=>$id,'buyer_shop_id'=>2,'supplier_shop_id'=>$supplier,'product_id'=>$product,'quantity'=>$quantity,'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
    }
    private function submitSyntheticDecision(int $id,string $decision='accepted')
    {
        return $this->post(route('ra.wholesale.orders.decide',$id),['decision'=>$decision,'supplier_note'=>'W57 isolated QA decision']);
    }
    private function getEnquiryStatus(int $id):string
    {
        return (string)DB::table('ra_wholesale_order_requests')->where('id',$id)->value('status');
    }
    private function countAcceptedEnquiries():int
    {
        return (int)DB::table('ra_wholesale_order_requests')->where('supplier_shop_id',1)->where('status','accepted')->count();
    }
    public function test_allowed_acceptance_is_saved():void
    {
        $this->actingAs($this->supplier);$this->submitSyntheticDecision(1)->assertRedirect()->assertSessionHas('success');
        $this->assertSame('accepted',$this->getEnquiryStatus(1));$this->assertSame(1,$this->countAcceptedEnquiries());
        $this->assertSame(11,(int)DB::table('ra_wholesale_order_requests')->where('id',1)->value('decided_by'));
    }
    public function test_exact_limit_is_allowed():void
    {
        $this->insertSyntheticEnquiry(2,2,'accepted');$this->actingAs($this->supplier);
        $this->submitSyntheticDecision(1)->assertSessionHas('success');$this->assertSame('accepted',$this->getEnquiryStatus(1));
    }
    public function test_over_limit_rejected_without_state_change():void
    {
        $this->insertSyntheticEnquiry(2,3,'accepted');$this->actingAs($this->supplier);
        $this->submitSyntheticDecision(1)->assertRedirect()->assertSessionHas('error');
        $this->assertSame('requested',$this->getEnquiryStatus(1));$this->assertSame(1,$this->countAcceptedEnquiries());
        $this->assertNull(DB::table('ra_wholesale_order_requests')->where('id',1)->value('decided_by'));
    }
    public function test_received_handover_no_longer_consumes_accepted_cap():void
    {
        $this->insertSyntheticEnquiry(2,3,'accepted');DB::table('ra_wholesale_handoffs')->insert(['order_request_id'=>2,'status'=>'received']);
        $this->actingAs($this->supplier);$this->submitSyntheticDecision(1)->assertSessionHas('success');$this->assertSame('accepted',$this->getEnquiryStatus(1));
    }
    public function test_dispatched_and_preparing_handover_still_count():void
    {
        foreach (['dispatched','preparing'] as $state) {
            $this->insertSyntheticEnquiry($state==='dispatched'?2:3,2,'accepted');
            DB::table('ra_wholesale_handoffs')->insert(['order_request_id'=>$state==='dispatched'?2:3,'status'=>$state]);
        }
        $this->actingAs($this->supplier);$this->submitSyntheticDecision(1)->assertSessionHas('error');$this->assertSame('requested',$this->getEnquiryStatus(1));
    }
    public function test_requested_enquiries_do_not_consume_acceptance_cap():void
    {
        $this->insertSyntheticEnquiry(2,99,'requested');$this->actingAs($this->supplier);
        $this->submitSyntheticDecision(1)->assertSessionHas('success');$this->assertSame('accepted',$this->getEnquiryStatus(1));
    }
    public function test_rejection_allowed_even_when_exposure_is_full():void
    {
        $this->insertSyntheticEnquiry(2,3,'accepted');$this->actingAs($this->supplier);
        $this->submitSyntheticDecision(1,'rejected')->assertSessionHas('success');$this->assertSame('rejected',$this->getEnquiryStatus(1));
    }
    public function test_replay_after_acceptance_does_not_mutate_decision():void
    {
        $this->actingAs($this->supplier);$this->submitSyntheticDecision(1)->assertSessionHas('success');
        $this->submitSyntheticDecision(1,'rejected')->assertSessionHas('error');
        $this->assertSame('accepted',$this->getEnquiryStatus(1));$this->assertSame(1,$this->countAcceptedEnquiries());
    }
    public function test_other_shop_owner_cannot_decide():void
    {
        $this->actingAs($this->other);$this->submitSyntheticDecision(1)->assertSessionHas('error');
        $this->assertSame('requested',$this->getEnquiryStatus(1));
    }
    public function test_buyer_owner_and_cashier_cannot_decide():void
    {
        foreach ([$this->buyer,$this->cashier] as $u) {
            $this->actingAs($u);$this->submitSyntheticDecision(1)->assertForbidden();$this->assertSame('requested',$this->getEnquiryStatus(1));
        }
    }
    public function test_unapproved_supplier_cannot_accept():void
    {
        DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',1)->update(['status'=>'pending']);
        $this->actingAs($this->supplier);$this->submitSyntheticDecision(1)->assertForbidden();$this->assertSame('requested',$this->getEnquiryStatus(1));
    }
    public function test_missing_handoff_table_fails_closed():void
    {
        Schema::drop('ra_wholesale_handoffs');$this->actingAs($this->supplier);
        $this->submitSyntheticDecision(1)->assertSessionHas('error');$this->assertSame('requested',$this->getEnquiryStatus(1));
    }
}
