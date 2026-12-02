<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** W40 authenticated HTTP regression. Synthetic SQLite :memory: ONLY; no live DB mutations. */
class RaW40WholesaleSecurityTest extends TestCase
{
    private User $buyer;
    private User $supplier;
    private User $outsider;
    private User $cashier;
    private User $manager;
    private User $admin;
    private int $product = 10;
    private int $order = 100;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default','sqlite');
        config()->set('database.connections.sqlite', [
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'', 'foreign_key_constraints'=>true,
        ]);
        DB::purge('sqlite');
        $db=DB::connection('sqlite');
        if ($db->getDriverName()!=='sqlite' || $db->getDatabaseName()!==':memory:') {
            throw new \RuntimeException('W40 refuses to use anything other than in-memory SQLite.');
        }
        Schema::create('ra_shops',function(Blueprint $t){$t->id();$t->string('name');$t->string('status');});
        $names=[
            '2026_11_03_120000_create_ra_wholesale_supplier_applications.php',
            '2026_11_03_123000_create_ra_wholesale_products.php',
            '2026_11_03_130000_create_ra_wholesale_order_requests.php',
            '2026_11_03_160000_create_ra_wholesale_handoffs.php',
            '2026_11_04_100000_create_ra_wholesale_disputes.php',
            '2026_11_04_103000_create_ra_wholesale_intake_drafts.php',
        ];
        foreach ($names as $name) {
            $path=database_path('migrations/'.$name);
            if (!is_file($path)) throw new \RuntimeException('W40 migration not found: '.$name);
            (require $path)->up();
        }
        DB::table('ra_shops')->insert([
            ['id'=>1,'name'=>'W40 synthetic buyer','status'=>'approved'],
            ['id'=>2,'name'=>'W40 synthetic supplier','status'=>'approved'],
            ['id'=>3,'name'=>'W40 unrelated shop','status'=>'approved'],
        ]);
        DB::table('ra_wholesale_supplier_applications')->insert([
            'ra_shop_id'=>2,'submitted_by'=>202,'business_name'=>'W40 supplier','contact_email'=>'supplier.invalid@example.test',
            'products_offered'=>'parts','status'=>'approved','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('ra_wholesale_products')->insert([
            'id'=>$this->product,'ra_shop_id'=>2,'submitted_by'=>202,'sku'=>'W40-SKU',
            'name'=>'Synthetic test component','category'=>'parts','unit_price'=>80,
            'min_order_quantity'=>1,'available_quantity'=>9,'lead_time_days'=>2,
            'status'=>'approved','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->buyer=$this->user(101,1,'owner');
        $this->supplier=$this->user(202,2,'owner');
        $this->outsider=$this->user(303,3,'owner');
        $this->cashier=$this->user(104,1,'cashier');
        $this->manager=$this->user(105,1,'manager');
        $this->admin=$this->user(999,null,'super_admin');
        DB::table('ra_wholesale_order_requests')->insert([
            'id'=>$this->order,'buyer_shop_id'=>1,'supplier_shop_id'=>2,'product_id'=>$this->product,
            'requested_by'=>101,'request_key'=>'W40_fixture_12345678901234','quantity'=>1,
            'quoted_unit_price'=>80,'indicative_total'=>80,'status'=>'requested',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function user(int $id,?int $shop,string $role):User
    {
        $u=new User();$u->id=$id;$u->ra_shop_id=$shop;$u->ra_role=$role;
        $u->ra_status='active';$u->exists=true;return $u;
    }
    private function orderStatus():string {return (string) DB::table('ra_wholesale_order_requests')->where('id',$this->order)->value('status');}
    private function accept():void
    {
        $this->actingAs($this->supplier)->post(route('ra.wholesale.orders.decide',$this->order),[
            'decision'=>'accepted','supplier_note'=>'W40 synthetic accepted',
        ])->assertRedirect();
        $this->assertSame('accepted',$this->orderStatus());
    }
    private function received():void
    {
        $this->accept();
        $this->actingAs($this->supplier)->post(route('ra.wholesale.handoffs.update',$this->order),[
            'action'=>'dispatched','carrier'=>'W40 Test Carrier','tracking_reference'=>'W40-TRACK-0001',
            'supplier_note'=>'Test dispatch only',
        ])->assertRedirect();
        $this->actingAs($this->buyer)->post(route('ra.wholesale.handoffs.confirm',$this->order))->assertRedirect();
        $this->assertSame('received',DB::table('ra_wholesale_handoffs')->where('order_request_id',$this->order)->value('status'));
    }

    public function test_cashier_and_manager_cannot_access_or_write_wholesale_endpoints():void
    {
        foreach([$this->cashier,$this->manager] as $u){
            $this->actingAs($u)->get(route('ra.wholesale.orders.buyer'))->assertForbidden();
            $this->actingAs($u)->post(route('ra.wholesale.orders.store'),[
                'product_id'=>$this->product,'quantity'=>1,'request_key'=>'W40_new_123456789012345',
            ])->assertForbidden();
            $this->actingAs($u)->get(route('ra.wholesale.disputes.buyer'))->assertForbidden();
            $this->actingAs($u)->get(route('ra.wholesale.intake.buyer'))->assertForbidden();
            $this->actingAs($u)->get(route('ra.wholesale.orders.admin'))->assertForbidden();
        }
        $this->assertSame(1,DB::table('ra_wholesale_order_requests')->count());
    }

    public function test_shop_owner_cannot_open_superadmin_and_admin_cannot_submit_buyer_order():void
    {
        $this->actingAs($this->buyer)->get(route('ra.wholesale.orders.admin'))->assertForbidden();
        $this->actingAs($this->supplier)->get(route('ra.wholesale.disputes.admin'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('ra.wholesale.orders.store'),[
            'product_id'=>$this->product,'quantity'=>1,'request_key'=>'W40_admin_1234567890123',
        ])->assertForbidden();
        $this->assertSame(1,DB::table('ra_wholesale_order_requests')->count());
    }

    public function test_other_shop_cannot_cancel_or_accept_and_buyer_cannot_accept_supplier_order():void
    {
        $this->actingAs($this->outsider)->post(route('ra.wholesale.orders.cancel',$this->order))->assertRedirect();
        $this->assertSame('requested',$this->orderStatus());
        $this->actingAs($this->buyer)->post(route('ra.wholesale.orders.decide',$this->order),[
            'decision'=>'accepted','supplier_note'=>'Wrong actor',
        ])->assertForbidden();
        $this->actingAs($this->outsider)->post(route('ra.wholesale.orders.decide',$this->order),[
            'decision'=>'rejected','supplier_note'=>'Wrong shop',
        ])->assertForbidden();
        $this->assertSame('requested',$this->orderStatus());
    }

    public function test_buyer_request_key_replay_creates_one_order_and_self_order_blocked():void
    {
        $key='W40_replay_123456789012345';
        for($i=0;$i<2;$i++){
            $this->actingAs($this->buyer)->post(route('ra.wholesale.orders.store'),[
                'product_id'=>$this->product,'quantity'=>2,'request_key'=>$key,'buyer_note'=>'W40 synthetic',
            ])->assertRedirect();
        }
        $this->assertSame(1,DB::table('ra_wholesale_order_requests')->where('buyer_shop_id',1)->where('request_key',$key)->count());
        $this->assertSame(2,DB::table('ra_wholesale_order_requests')->count());
        $this->actingAs($this->supplier)->post(route('ra.wholesale.orders.store'),[
            'product_id'=>$this->product,'quantity'=>1,'request_key'=>'W40_self_123456789012345',
        ])->assertRedirect();
        $this->assertSame(2,DB::table('ra_wholesale_order_requests')->count());
    }

    public function test_accepted_order_cannot_be_cancelled_or_redecided():void
    {
        $this->accept();
        $this->actingAs($this->buyer)->post(route('ra.wholesale.orders.cancel',$this->order))->assertRedirect();
        $this->actingAs($this->supplier)->post(route('ra.wholesale.orders.decide',$this->order),[
            'decision'=>'rejected','supplier_note'=>'Forbidden second decision',
        ])->assertRedirect();
        $this->assertSame('accepted',$this->orderStatus());
    }

    public function test_handoff_cross_shop_and_received_replay_blocked():void
    {
        $this->accept();
        $this->actingAs($this->outsider)->post(route('ra.wholesale.handoffs.confirm',$this->order))->assertRedirect();
        $this->assertSame(0,DB::table('ra_wholesale_handoffs')->count());
        $this->actingAs($this->supplier)->post(route('ra.wholesale.handoffs.update',$this->order),[
            'action'=>'dispatched','carrier'=>'W40 carrier','tracking_reference'=>'W40-ref','supplier_note'=>'W40 send',
        ])->assertRedirect();
        $this->actingAs($this->outsider)->post(route('ra.wholesale.handoffs.confirm',$this->order))->assertRedirect();
        $this->assertSame('dispatched',DB::table('ra_wholesale_handoffs')->where('order_request_id',$this->order)->value('status'));
        $this->actingAs($this->buyer)->post(route('ra.wholesale.handoffs.confirm',$this->order))->assertRedirect();
        $this->actingAs($this->buyer)->post(route('ra.wholesale.handoffs.confirm',$this->order))->assertRedirect();
        $this->assertSame('received',DB::table('ra_wholesale_handoffs')->where('order_request_id',$this->order)->value('status'));
        $this->assertSame(1,DB::table('ra_wholesale_handoffs')->count());
    }

    public function test_dispute_replay_and_wrong_shop_supplier_response_blocked():void
    {
        $this->received();
        for($i=0;$i<2;$i++){
            $this->actingAs($this->buyer)->post(route('ra.wholesale.disputes.open',$this->order),[
                'reason'=>'incorrect_item','buyer_note'=>'W40 synthetic wrong item received',
            ])->assertRedirect();
        }
        $this->assertSame(1,DB::table('ra_wholesale_disputes')->count());
        $id=(int)DB::table('ra_wholesale_disputes')->value('id');
        $this->actingAs($this->outsider)->post(route('ra.wholesale.disputes.respond',$id),[
            'supplier_note'=>'An unrelated supplier note',
        ])->assertForbidden();
        $this->actingAs($this->buyer)->post(route('ra.wholesale.disputes.respond',$id),[
            'supplier_note'=>'The buyer cannot act as supplier',
        ])->assertForbidden();
        $this->assertSame('open',DB::table('ra_wholesale_disputes')->value('status'));
        $this->actingAs($this->supplier)->post(route('ra.wholesale.disputes.respond',$id),[
            'supplier_note'=>'W40 synthetic response',
        ])->assertRedirect();
        $this->actingAs($this->supplier)->post(route('ra.wholesale.disputes.respond',$id),[
            'supplier_note'=>'Second attempt rejected',
        ])->assertRedirect();
        $this->assertSame('supplier_responded',DB::table('ra_wholesale_disputes')->value('status'));
    }

    public function test_intake_draft_duplicate_and_unrelated_shop_denied():void
    {
        $this->received();
        $this->actingAs($this->outsider)->post(route('ra.wholesale.intake.store',$this->order),[
            'intake_note'=>'W40 unrelated shop intake attempt',
        ])->assertRedirect();
        $this->assertSame(0,DB::table('ra_wholesale_intake_drafts')->count());
        for($i=0;$i<2;$i++){
            $this->actingAs($this->buyer)->post(route('ra.wholesale.intake.store',$this->order),[
                'intake_note'=>'W40 synthetic intake record',
            ])->assertRedirect();
        }
        $this->assertSame(1,DB::table('ra_wholesale_intake_drafts')->count());
        $this->assertSame('W40-SKU',DB::table('ra_wholesale_intake_drafts')->value('supplier_sku'));
        $this->assertSame(1,(int)DB::table('ra_wholesale_intake_drafts')->value('quantity'));
    }

    public function test_suspended_owner_is_denied_buyer_supplier_and_admin_interfaces():void
    {
        $u=$this->user(700,1,'owner');$u->ra_status='suspended';
        $this->actingAs($u)->get(route('ra.wholesale.orders.buyer'))->assertForbidden();
        $this->actingAs($u)->get(route('ra.wholesale.handoffs.buyer'))->assertForbidden();
        $this->actingAs($u)->get(route('ra.wholesale.disputes.buyer'))->assertForbidden();
        $this->actingAs($u)->get(route('ra.wholesale.intake.buyer'))->assertForbidden();
        $this->actingAs($u)->post(route('ra.wholesale.intake.store',$this->order),[
            'intake_note'=>'Should never be accepted',
        ])->assertForbidden();
        $this->assertSame(0,DB::table('ra_wholesale_intake_drafts')->count());
    }

    public function test_wrong_role_cannot_write_supplier_and_superadmin_disputes():void
    {
        $this->received();
        $this->actingAs($this->buyer)->post(route('ra.wholesale.disputes.open',$this->order),[
            'reason'=>'incorrect_item','buyer_note'=>'W40 isolated dispute case',
        ])->assertRedirect();
        $id=(int)DB::table('ra_wholesale_disputes')->value('id');
        $this->actingAs($this->buyer)->post(route('ra.wholesale.disputes.respond',$id),[
            'supplier_note'=>'Wrong buyer attempting supplier action',
        ])->assertForbidden();
        $this->actingAs($this->supplier)->post(route('ra.wholesale.disputes.decide',$id),[
            'decision'=>'closed_no_action','admin_note'=>'Wrong supplier attempting admin decision',
        ])->assertForbidden();
        $this->actingAs($this->cashier)->post(route('ra.wholesale.disputes.decide',$id),[
            'decision'=>'closed_no_action','admin_note'=>'Wrong cashier attempting admin decision',
        ])->assertForbidden();
        $this->assertSame('open',DB::table('ra_wholesale_disputes')->value('status'));
    }

    public function test_superadmin_cannot_write_buyer_intake_or_supplier_dispatch():void
    {
        $this->accept();
        $this->actingAs($this->admin)->post(route('ra.wholesale.handoffs.update',$this->order),[
            'action'=>'dispatched','carrier'=>'Not allowed','tracking_reference'=>'BAD',
        ])->assertForbidden();
        $this->actingAs($this->admin)->post(route('ra.wholesale.intake.store',$this->order),[
            'intake_note'=>'Admin must not create buyer intake',
        ])->assertForbidden();
        $this->assertSame(0,DB::table('ra_wholesale_handoffs')->count());
        $this->assertSame(0,DB::table('ra_wholesale_intake_drafts')->count());
    }

    public function test_unapproved_supplier_shop_cannot_access_supplier_handover_or_disputes():void
    {
        $u=$this->user(303,3,'owner');
        $this->actingAs($u)->get(route('ra.wholesale.handoffs.supplier'))->assertForbidden();
        $this->actingAs($u)->get(route('ra.wholesale.disputes.supplier'))->assertForbidden();
        $this->actingAs($u)->post(route('ra.wholesale.disputes.respond',999),[
            'supplier_note'=>'Unapproved supplier should be blocked',
        ])->assertForbidden();
    }

    private function enforceRealCsrf(): void
    {
        // Laravel normally bypasses CSRF in PHPUnit. Replace only this middleware
        // instance in the isolated test container so real token verification runs.
        $this->app->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, W40EnforcedCsrf::class);
        $this->app->bind(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, W40EnforcedCsrf::class);
    }

    public function test_w40_missing_csrf_token_is_rejected_before_buyer_order_write(): void
    {
        $this->enforceRealCsrf();
        $this->actingAs($this->buyer)->post(route('ra.wholesale.orders.store'), [
            'product_id'=>$this->product, 'quantity'=>1, 'request_key'=>'W40_csrf_missing_1234567890',
        ])->assertStatus(419);
        $this->assertSame(1, DB::table('ra_wholesale_order_requests')->count());
    }

    public function test_w40_invalid_csrf_token_is_rejected_before_buyer_order_write(): void
    {
        $this->enforceRealCsrf();
        $this->actingAs($this->buyer)->withSession(['_token'=>'W40_expected_session_token_1234567890'])
             ->post(route('ra.wholesale.orders.store'), [
                '_token'=>'W40_wrong_token','product_id'=>$this->product, 'quantity'=>1,
                'request_key'=>'W40_csrf_invalid_1234567890',
             ])->assertStatus(419);
        $this->assertSame(1, DB::table('ra_wholesale_order_requests')->count());
    }

    public function test_w40_valid_csrf_token_allows_buyer_order_action(): void
    {
        $this->enforceRealCsrf();
        $token='W40_matching_session_token_1234567890';
        $this->actingAs($this->buyer)->withSession(['_token'=>$token])
             ->post(route('ra.wholesale.orders.store'), [
                '_token'=>$token,'product_id'=>$this->product,'quantity'=>1,
                'request_key'=>'W40_csrf_valid_123456789012345',
             ])->assertRedirect();
        $this->assertSame(2, DB::table('ra_wholesale_order_requests')->count());
    }
}

/** Prevent testing-mode CSRF bypass; scope binding to this test application only. */
class W40EnforcedCsrf extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken
{
    protected function runningUnitTests() { return false; }
}
