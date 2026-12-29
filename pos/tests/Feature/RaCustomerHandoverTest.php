<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\RaCustomerHandover as H;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class RaCustomerHandoverTest extends TestCase
{
    use RefreshDatabase;
    private User $admin; private User $owner; private User $other;
    private string $original='Test-Temporary-9012';
    private string $replacement='New-Private-Customer-7291';
    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce'=>false,'ra_customer_handover.enabled'=>true]);
        $this->travelTo('2027-03-01 09:00:00');
        $shop=fn($s)=>DB::table('ra_shops')->insertGetId(['name'=>"Synthetic $s",'slug'=>"syn-$s",'contact_email'=>"$s@example.test",'status'=>'approved','created_at'=>now(),'updated_at'=>now()]);
        $a=$shop('one'); $b=$shop('two');
        foreach([$a,$b] as $id) DB::table('ra_branches')->insert(['ra_shop_id'=>$id,'name'=>'Main','is_active'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $u=fn($shop,$role,$name)=>User::forceCreate(['name'=>$name,'email'=>"$name@example.test",'password'=>bcrypt($this->original),'ra_role'=>$role,'ra_status'=>'active','ra_shop_id'=>$shop]);
        $this->admin=$u(null,'super_admin','operator'); $this->owner=$u($a,'owner','owner'); $this->other=$u($b,'owner','other');
        $this->admin->forceFill(['mfa_secret'=>RaTotp::newSecret(),'mfa_enabled_at'=>now()])->save();
        config(['ra_customer_handover.owners'=>[$a.':'.$this->owner->id]]);
    }
    private function arm(): string {
        return app(H::class)->arm($this->admin,$this->owner->id,$this->owner->ra_shop_id,$this->owner->email);
    }
    private function login(string $password, ?User $user=null): void {
        $this->post('/login',['email'=>($user??$this->owner)->email,'password'=>$password])->assertRedirect();
    }
    private function claim(): string {
        $temporary=$this->arm();
        $this->login($temporary);
        $this->get('/pos')->assertRedirect(route('ra.customer_handover.password'));
        $this->get(route('ra.customer_handover.password'))->assertOk()->assertSee('Set your own password');
        $this->post(route('ra.customer_handover.password.save'),['password'=>$this->replacement,'password_confirmation'=>$this->replacement])->assertRedirect(route('ra.mfa.setup'));
        return $temporary;
    }
    private function out(): void { $this->post('/logout')->assertRedirect(); $this->flushSession(); }
    public function test_real_login_requires_password_then_exactly_three_skips_and_fourth_enrolment(): void
    {
        $temporary=$this->claim();
        $this->assertFalse(Hash::check($temporary,$this->owner->fresh()->password));
        $this->assertTrue(Hash::check($this->replacement,$this->owner->fresh()->password));
        // Three unique password-authenticated sessions, repeat post is idempotent.
        for($i=1;$i<=3;$i++){
            $this->get(route('ra.mfa.setup'))->assertOk()->assertSee('Set up later');
            $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.home'));
            $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.home'));
            $this->assertSame($i,(int)H::row($this->owner)->skips_used);
            $this->get('/pos')->assertOk();
            $this->postJson(route('ra.staff.create'),['name'=>'Blocked'])->assertForbidden();
            $this->out(); $this->login($this->replacement);
        }
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Set up later');
        $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
        $this->get(route('ra.mfa.setup'))->assertOk();
        $secret=session('ra_mfa_setup_secret');
        $this->post(route('ra.mfa.setup.save'),['password'=>$this->replacement,'code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))])->assertRedirect(route('ra.mfa.codes'));
        $this->get(route('ra.mfa.codes'))->assertOk()->assertSee('recovery codes');
        $this->get(route('ra.mfa.codes'))->assertRedirect();
        $this->assertSame('enrolled',H::row($this->owner)->state);
        $this->assertCount(8,$this->owner->fresh()->mfa_recovery_codes);
        $this->get('/pos')->assertOk();
        $this->out(); config(['ra_customer_handover.enabled'=>false]);
        $this->login($this->replacement);
        $this->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->post(route('ra.mfa.verify'),['code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))])->assertSessionHasErrors('code');
        $this->travel(30)->seconds();
        $this->post(route('ra.mfa.verify'),['code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))])->assertRedirect();
        $this->get('/pos')->assertOk();
    }
    public function test_feature_off_untargeted_tenant_and_direct_session_cannot_bypass(): void {
        config(['ra_customer_handover.enabled'=>false]);
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed'=>$this->admin->id])->get(route('ra.customer_handover.index'))->assertNotFound();
        $this->assertSame(0,DB::table(H::TABLE)->count());
        config(['ra_customer_handover.enabled'=>true]);
        $this->arm();
        $this->actingAs($this->owner->fresh())->withSession(['ra_mfa_passed'=>$this->owner->id,'ra_mfa_later'=>$this->owner->id]);
        $this->get('/pos')->assertForbidden();
        $this->postJson(route('ra.customer_handover.later'))->assertForbidden();
        $this->assertFalse(H::nativeAllowed($this->owner->fresh()));
        $this->assertFalse(H::recoveryAllowed($this->owner->fresh()));
        $this->actingAs($this->other)->withSession([])->get('/pos')->assertOk();
        $this->assertFalse($this->other->fresh()->mfaRequired());
        $this->assertTrue(Hash::check($this->original,$this->other->fresh()->password));
    }
    public function test_expiry_and_stale_login_do_not_admit(): void {
        $this->claim();
        $session=session(H::KEY);
        $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.home'));
        $this->out(); $this->login($this->replacement);
        $this->withSession([H::KEY=>$session])->postJson(route('ra.customer_handover.later'))->assertForbidden();
        $this->assertSame(1,(int)H::row($this->owner)->skips_used);
        $this->out(); $this->login($this->replacement);
        $this->travel(7)->days();
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Set up later');
        $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.mfa.setup'));
        $this->get('/pos')->assertRedirect(route('ra.mfa.setup'));
    }
    public function test_exact_operator_button_and_cancel(): void {
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed'=>$this->admin->id]);
        $this->get(route('ra.customer_handover.index'))->assertOk()->assertSee('Deliver to customer')->assertSee($this->owner->email)->assertDontSee($this->other->email);
        $data=['email'=>$this->owner->email,'password'=>$this->original,'confirmed'=>'1'];
        $this->post(route('ra.customer_handover.arm',[$this->other->ra_shop_id,$this->other->id]),$data)->assertStatus(422);
        $this->post(route('ra.customer_handover.arm',[$this->owner->ra_shop_id,$this->owner->id]),$data)->assertOk()->assertSee('shown once');
        $this->post(route('ra.customer_handover.cancel',[$this->owner->ra_shop_id,$this->owner->id]),$data)->assertRedirect();
        $this->assertSame('cancelled',H::row($this->owner)->state);
        $this->assertSame(0,(int)H::row($this->owner)->skips_used);
    }

    public function test_staff_portal_routes_and_native_first_login_cannot_bypass(): void {
        $temporary=$this->arm();
        config(['ra_portals.enabled'=>true,'ra_portals.staff_host'=>'staff.example.test','ra_portals.operator_host'=>'operator.example.test',
            'ra_portals.service_hosts'=>['api.example.test'],'ra_mobile_staff.enabled'=>true]);
        [$status,$body]=app(\App\Services\RaMobileStaff::class)->start($this->owner->email,$temporary,'Synthetic phone','android');
        $this->assertSame(401,$status);
        $this->assertArrayNotHasKey('challenge_token',$body);
        $this->postJson('https://api.example.test/api/v1/staff/auth/login',['email'=>$this->owner->email,'password'=>$temporary,'device_name'=>'Synthetic phone','platform'=>'android'])->assertUnauthorized()->assertJsonMissingPath('challenge_token');
        $this->post('https://staff.example.test/login',['email'=>$this->owner->email,'password'=>$temporary])->assertRedirect();
        $this->get('https://staff.example.test/account/customer-handover/password')->assertOk()->assertSee('Set your own password');
        $this->post('https://staff.example.test/account/customer-handover/password',['password'=>$this->replacement,'password_confirmation'=>$this->replacement])->assertRedirect();
        $this->get('https://staff.example.test/account/two-step/setup')->assertOk()->assertSee('Set up later');
        $this->post('https://staff.example.test/account/customer-handover/later')->assertRedirect();
        $this->assertSame(1,(int)H::row($this->owner)->skips_used);
        $this->get('https://staff.example.test/pos')->assertOk();
        $this->get('https://operator.example.test/account/customer-handover/password')->assertNotFound();
        $this->assertFalse(H::nativeAllowed($this->owner->fresh()));
        $this->assertFalse(H::recoveryAllowed($this->owner->fresh()));
    }
    public function test_bad_operator_credentials_and_rearm_after_claim_are_denied(): void {
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed'=>$this->admin->id]);
        $this->post(route('ra.customer_handover.arm',[$this->owner->ra_shop_id,$this->owner->id]),['email'=>$this->owner->email,'password'=>'wrong','confirmed'=>1])->assertForbidden();
        $this->assertNull(H::row($this->owner));
        $this->out();
        $temporary=$this->claim();
        $this->out();
        $this->post('/login',['email'=>$this->owner->email,'password'=>$temporary])->assertSessionHasErrors('email');
        $this->assertSame(0,(int)H::row($this->owner)->skips_used);
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed'=>$this->admin->id]);
        $d=['email'=>$this->owner->email,'password'=>$this->original,'confirmed'=>1];
        $this->post(route('ra.customer_handover.arm',[$this->owner->ra_shop_id,$this->owner->id]),$d)->assertStatus(422);
        $this->post(route('ra.customer_handover.cancel',[$this->owner->ra_shop_id,$this->owner->id]),$d)->assertStatus(422);
        $this->assertSame('claimed',H::row($this->owner)->state);
    }
}
