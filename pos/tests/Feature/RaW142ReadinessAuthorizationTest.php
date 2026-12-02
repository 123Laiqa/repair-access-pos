<?php
namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaW142RepairReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** W142-D: GET authorization regression; testing SQLite :memory: only. */
final class RaW142ReadinessAuthorizationTest extends TestCase
{
    use RefreshDatabase;
    private int $shopId;
    private int $branchId;
    private int $repairId;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'sqlite' || DB::getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('W142-D requires SQLite :memory:; refusing to run elsewhere.');
        }
        $shop = RaShop::create(['name'=>'W142 D Test Shop','slug'=>'w142-d-shop','contact_email'=>'w142d@example.test','status'=>'approved']);
        $branch = RaBranch::create(['ra_shop_id'=>$shop->id,'name'=>'Main','is_active'=>true]);
        $this->shopId=(int)$shop->id;
        $this->branchId=(int)$branch->id;
        $customer=DB::table('ra_customers')->insertGetId(['ra_shop_id'=>$this->shopId,'name'=>'Test Customer','created_at'=>now(),'updated_at'=>now()]);
        $this->repairId=DB::table('ra_repairs')->insertGetId(['ra_shop_id'=>$this->shopId,'ra_branch_id'=>$this->branchId,'ra_customer_id'=>$customer,'device_brand'=>'Test','device_model'=>'Model','fault'=>'Synthetic','status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
    }

    private function actor(string $role, ?int $shopId=null, string $status='active'): User
    {
        static $n=0; $n++;
        return User::create(['name'=>'W142 '.$role,'email'=>'w142d'.$n.'@example.test','password'=>'test-only-password','ra_shop_id'=>$shopId??$this->shopId,'ra_role'=>$role,'ra_status'=>$status]);
    }
    private function url(?int $id=null): string
    {
        return route('ra.w142.readiness.show',['id'=>$id??$this->repairId]);
    }
    public function test_unauthenticated_request_redirects_to_login(): void
    {
        $this->get($this->url())->assertRedirect();
    }
    public function test_owner_can_view_read_only_diagnostic(): void
    {
        $this->actingAs($this->actor('owner'))->get($this->url())->assertOk()
            ->assertSee('PAYMENT NOT CERTIFIED')->assertSee('HANDOVER LOCKED')
            ->assertSee('Payment settlement:')->assertHeader('X-Robots-Tag','noindex, nofollow');
    }
    public function test_assigned_manager_can_view(): void
    {
        $manager=$this->actor('manager');
        DB::table('ra_branch_user')->insert(['ra_shop_id'=>$this->shopId,'ra_branch_id'=>$this->branchId,'user_id'=>$manager->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($manager)->get($this->url())->assertOk();
    }
    public function test_unassigned_manager_is_forbidden(): void
    {
        $this->actingAs($this->actor('manager'))->get($this->url())->assertForbidden();
    }
    public function test_cashier_and_technician_are_forbidden(): void
    {
        foreach (['cashier','technician'] as $role) {
            $this->actingAs($this->actor($role))->get($this->url())->assertForbidden();
        }
    }
    public function test_cross_shop_owner_cannot_view_repair(): void
    {
        $other=RaShop::create(['name'=>'W142 Other Shop','slug'=>'w142-d-other','contact_email'=>'w142other@example.test','status'=>'approved']);
        $this->actingAs($this->actor('owner',(int)$other->id))->get($this->url())->assertNotFound();
    }
    public function test_inactive_staff_cannot_view(): void
    {
        $this->actingAs($this->actor('owner',null,'inactive'))->get($this->url())->assertForbidden();
    }
    public function test_unknown_repair_is_not_found(): void
    {
        $this->actingAs($this->actor('owner'))->get($this->url(999999))->assertNotFound();
    }
}
