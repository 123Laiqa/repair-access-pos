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
    private function operatorCode(): string
    {
        $this->travel(31)->seconds();
        return RaTotp::code($this->admin->fresh()->mfa_secret,intdiv(now()->getTimestamp(),30));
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
        $deadline=H::row($this->owner)->expires_at;
        $this->assertFalse(Hash::check($temporary,$this->owner->fresh()->password));
        $this->assertTrue(Hash::check($this->replacement,$this->owner->fresh()->password));
        // Three unique password-authenticated sessions, repeat post is idempotent.
        for($i=1;$i<=3;$i++){
            $this->get(route('ra.mfa.setup'))->assertOk()->assertSee('Set up later');
            $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.home'));
            $this->post(route('ra.customer_handover.later'))->assertRedirect(route('ra.home'));
            $this->assertSame($i,(int)H::row($this->owner)->skips_used);
            $this->assertSame($deadline,H::row($this->owner)->expires_at);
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
        $data=['email'=>$this->owner->email,'password'=>$this->original,'code'=>$this->operatorCode(),'confirmed'=>'1'];
        $this->post(route('ra.customer_handover.arm',[$this->other->ra_shop_id,$this->other->id]),$data)->assertStatus(422);
        $data['code']=$this->operatorCode();
        $this->post(route('ra.customer_handover.arm',[$this->owner->ra_shop_id,$this->owner->id]),$data)->assertOk()->assertSee('shown once');
        $data['code']=$this->operatorCode();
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
        $this->post(route('ra.customer_handover.arm',[$this->owner->ra_shop_id,$this->owner->id]),['email'=>$this->owner->email,'password'=>'wrong','code'=>$this->operatorCode(),'confirmed'=>1])->assertForbidden();
        $this->assertNull(H::row($this->owner));
        $this->out();
        $temporary=$this->claim();
        $this->out();
        $this->post('/login',['email'=>$this->owner->email,'password'=>$temporary])->assertSessionHasErrors('email');
        $this->assertSame(0,(int)H::row($this->owner)->skips_used);
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed'=>$this->admin->id]);
        $d=['email'=>$this->owner->email,'password'=>$this->original,'code'=>$this->operatorCode(),'confirmed'=>1];
        $this->post(route('ra.customer_handover.arm',[$this->owner->ra_shop_id,$this->owner->id]),$d)->assertStatus(422);
        $d['code']=$this->operatorCode();
        $this->post(route('ra.customer_handover.cancel',[$this->owner->ra_shop_id,$this->owner->id]),$d)->assertStatus(422);
        $this->assertSame('claimed',H::row($this->owner)->state);
    }

    public function test_signed_branded_pos_handoff_and_cross_tenant_boundaries(): void
    {
        \App\Support\RaFrontendSites::forgetInstalled();
        $origin='https://pos-origin.phonelabsburnley.co.uk';
        $hosts=['pos.prepared-owner.example'=>$this->owner,'pos.other-tenant.example'=>$this->other];
        $secrets=[];
        foreach ($hosts as $host=>$owner) {
            $secret='synthetic-private-'.str_repeat((string)$owner->id,32);
            $secrets[$host]=$secret;
            DB::table('ra_frontend_sites')->insert(['host'=>$host,'slug'=>str_replace('.','-',$host),'ra_shop_id'=>$owner->ra_shop_id,
                'secret'=>\Illuminate\Support\Facades\Crypt::encryptString($secret),'status'=>'active','storefront_enabled'=>false,
                'assets_version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        }
        $signed=function(string $method,string $path,string $host='pos.prepared-owner.example') use($secrets) {
            $ts=(string)time();$ip='203.0.113.9';
            $sig=hash_hmac('sha256',\App\Support\RaFrontendSites::signatureBase($ts,$host,$method,$path,$ip),$secrets[$host]);
            return ['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>$ip];
        };
        $temporary=$this->arm();
        $this->get($origin.'/login',$signed('GET','/login'))->assertOk()->assertHeader('X-Repair-Access-Portal','staff');
        // Exact branded site belonging to a different shop must refuse the prepared owner's credentials.
        $this->post($origin.'/login',['email'=>$this->owner->email,'password'=>$temporary],$signed('POST','/login','pos.other-tenant.example'))
            ->assertSessionHasErrors('email');
        $this->post($origin.'/login',['email'=>$this->owner->email,'password'=>$temporary],$signed('POST','/login'))
            ->assertRedirect('https://pos.prepared-owner.example/account/customer-handover/password');
        $path='/account/customer-handover/password';
        $this->get($origin.$path,$signed('GET',$path))->assertOk()->assertSee('https://pos.prepared-owner.example'.$path,false);
        // A forwarded request for a different tenant cannot use a prepared owner's authenticated state.
        $this->get($origin.$path,$signed('GET',$path,'pos.other-tenant.example'))->assertForbidden();
        $this->post($origin.$path,['password'=>$this->replacement,'password_confirmation'=>$this->replacement],$signed('POST',$path))
            ->assertRedirect('https://pos.prepared-owner.example/account/two-step/setup');
        $path='/account/two-step/setup';
        $this->get($origin.$path,$signed('GET',$path))->assertOk()->assertSee('https://pos.prepared-owner.example/account/customer-handover/later',false);
        $path='/account/customer-handover/later';
        $this->post($origin.$path,[],$signed('POST',$path))->assertRedirect('https://pos.prepared-owner.example');
        $this->get($origin.'/pos',$signed('GET','/pos'))->assertOk();
        $this->get($origin.'/pos',$signed('GET','/pos','pos.other-tenant.example'))->assertForbidden();
        $this->get($origin.'/admin/customer-handover',$signed('GET','/admin/customer-handover'))->assertNotFound();
        $this->assertSame(1,(int)H::row($this->owner)->skips_used);
        $this->assertNull(H::row($this->other));
        // Continue to a real authenticator enrollment on the same branded host.
        $path='/account/two-step/setup';
        $this->get($origin.$path,$signed('GET',$path))->assertOk();
        $secret=session('ra_mfa_setup_secret');
        $this->post($origin.$path,['password'=>$this->replacement,'code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))],$signed('POST',$path))
            ->assertRedirect('https://pos.prepared-owner.example/account/two-step/codes');
        $this->get($origin.'/account/two-step/codes',$signed('GET','/account/two-step/codes'))->assertOk()->assertSee('recovery codes');
        $this->get($origin.'/pos',$signed('GET','/pos'))->assertOk();
        $this->assertSame('enrolled',H::row($this->owner)->state);
    }

    public function test_native_and_device_entry_points_require_enrollment_then_work_normally(): void
    {
        config(['ra_mobile_staff.enabled'=>true,'ra_mobile_staff.full_app'=>true,'ra_mobile_staff.app_pages_shops'=>'all',
            'ra_mobile_staff.read_only_shops'=>'0','ra_desktop_devices.enabled'=>true,'ra_desktop_devices.pin_iterations'=>1000]);
        $this->claim();
        $this->post(route('ra.customer_handover.later'))->assertRedirect();
        $this->postJson('/account/till-pin',['pin'=>'426193','pin_confirmation'=>'426193','password'=>$this->replacement])->assertForbidden();
        $this->assertFalse(DB::table('ra_till_pins')->where('user_id',$this->owner->id)->exists());
        $this->out();
        $data=['email'=>$this->owner->email,'password'=>$this->replacement,'device_name'=>'Synthetic native test','platform'=>'android'];
        $this->postJson('/api/v1/staff/auth/login',$data)->assertUnauthorized();
        $this->login($this->replacement);
        $this->get(route('ra.mfa.setup'))->assertOk();
        $secret=session('ra_mfa_setup_secret');
        $this->post(route('ra.mfa.setup.save'),['password'=>$this->replacement,'code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))])->assertRedirect(route('ra.mfa.codes'));
        $this->get(route('ra.mfa.codes'))->assertOk();
        $this->assertTrue(H::nativeAllowed($this->owner->fresh()));
        $this->post('/account/till-pin',['pin'=>'426193','pin_confirmation'=>'426193','password'=>$this->replacement])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('ra_till_pins')->where('user_id',$this->owner->id)->exists());
        $this->out();
        $this->travel(31)->seconds();
        $challenge=$this->postJson('/api/v1/staff/auth/login',$data)->assertOk()->assertJsonPath('mfa_required',true)->json('challenge_token');
        $token=$this->postJson('/api/v1/staff/auth/mfa',['challenge_token'=>$challenge,'code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))])->assertOk()->json('token');
        $this->flushHeaders();$this->app['auth']->forgetGuards();
        $this->withHeader('Authorization','Bearer '.$token)->getJson('/api/v1/staff/context')->assertOk();
        $this->app['auth']->forgetGuards();
        $pass=$this->withHeader('Authorization','Bearer '.$token)->postJson('/api/v1/staff/web-pass',['to'=>'/pos'])->assertOk()->json('pass');
        $this->flushHeaders();$this->app['auth']->forgetGuards();
        $this->get('/pos/app-open',[\App\Services\RaAppWeb::HEADER=>$pass])->assertRedirect('/pos');
        $this->flushHeaders();
        $this->get('/pos')->assertOk();
        $this->assertSame(1,(int)H::row($this->owner)->skips_used);
    }

    public function test_historical_pin_or_unexpired_offline_lease_refuses_arming(): void
    {
        config(['ra_desktop_devices.enabled'=>true,'ra_desktop_devices.pin_iterations'=>1000]);
        $device=app(\App\Services\RaDesktopDevices::class);
        $branch=DB::table('ra_branches')->where('ra_shop_id',$this->owner->ra_shop_id)->value('id');
        $id=DB::table('ra_devices')->insertGetId(['ra_shop_id'=>$this->owner->ra_shop_id,'ra_branch_id'=>$branch,'name'=>'Synthetic prior till',
            'status'=>'revoked','offline_until'=>now()->addMinutes(10),'created_at'=>now(),'updated_at'=>now()]);
        $this->assertFalse(H::eligible($this->owner->fresh()));
        DB::table('ra_devices')->where('id',$id)->update(['offline_until'=>now()->subMinute()]);
        $this->assertTrue(H::eligible($this->owner->fresh()));
        $device->setPin($this->owner->fresh(),'426193',$this->original);
        $this->assertFalse(H::eligible($this->owner->fresh()));
        $device->clearPin($this->owner->fresh(),$this->owner->id);
        $this->assertFalse(DB::table('ra_till_pins')->where('user_id',$this->owner->id)->exists());
        $this->assertFalse(H::eligible($this->owner->fresh()),'cached historical PIN must stay ineligible');
        $this->assertNull(H::row($this->owner));
    }

    public function test_reset_tokens_cannot_cross_handover_and_stale_verified_sessions_are_refused(): void
    {
        $tokens=fn()=>DB::table('ra_password_resets')->where('user_id',$this->owner->id);
        $createToken=function(string $token) { DB::table('ra_password_resets')->insert(['user_id'=>$this->owner->id,'token_hash'=>hash('sha256',$token),
            'sent_to'=>$this->owner->email,'expires_at'=>now()->addHour(),'created_at'=>now(),'updated_at'=>now()]); };
        $old=str_repeat('x',48);$createToken($old);
        $this->claim();
        $this->assertSame(0,$tokens()->count());
        $this->out();
        $this->post('/forgot-password',['email'=>$this->owner->email])->assertRedirect();
        $this->assertSame(0,$tokens()->count());
        // Deliberately inject a synthetic preexisting token: receiving it cannot bypass the gate.
        $createToken($old);
        $this->post('/reset-password',['token'=>$old,'password'=>'Different-Password-990','password_confirmation'=>'Different-Password-990'])->assertForbidden();
        $this->assertTrue(Hash::check($this->replacement,$this->owner->fresh()->password));
        $this->login($this->replacement);
        $this->get(route('ra.mfa.setup'))->assertOk();
        $secret=session('ra_mfa_setup_secret');
        $this->post(route('ra.mfa.setup.save'),['password'=>$this->replacement,'code'=>RaTotp::code($secret,intdiv(now()->getTimestamp(),30))])->assertRedirect(route('ra.mfa.codes'));
        $this->assertSame(0,$tokens()->count());
        $verified=session(H::VERIFIED);
        $oldLogin=session(H::KEY);
        $this->assertIsString($verified);
        $this->get('/pos')->assertOk();
        // Mimic a stale file-cache session after sign-out everywhere: the persisted epoch must invalidate it.
        app(\App\Services\RaSignInMemory::class)->forgetEverywhere($this->owner->fresh(),'test_revocation');
        $this->actingAs($this->owner->fresh())->withSession(['ra_mfa_passed'=>$this->owner->id,H::VERIFIED=>$verified])
            ->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->out();
        // Simulate real operator MFA reset while an old verified browser session exists.
        $this->actingAs($this->admin)->withSession(['ra_mfa_passed'=>$this->admin->id])->post(route('ra.mfa.reset',[$this->owner->id]))->assertRedirect();
        $this->out();
        $this->actingAs($this->owner->fresh())->withSession([H::KEY=>$oldLogin,'ra_mfa_passed'=>$this->owner->id,H::VERIFIED=>$verified])
            ->get(route('ra.mfa.setup'))->assertForbidden();
        $this->out();
        $this->login($this->replacement);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertDontSee('Set up later');
        $newSecret=session('ra_mfa_setup_secret');
        $this->assertNotSame($secret,$newSecret);
        $this->post(route('ra.mfa.setup.save'),['password'=>$this->replacement,'code'=>RaTotp::code($newSecret,intdiv(now()->getTimestamp(),30))])->assertRedirect(route('ra.mfa.codes'));
        $this->withSession(['ra_mfa_passed'=>$this->owner->id,H::VERIFIED=>$verified])->get('/pos')->assertRedirect(route('ra.mfa.challenge'));
        $this->assertSame('enrolled',H::row($this->owner)->state);
        $this->assertSame(0,(int)H::row($this->owner)->skips_used);
    }

    public function test_revocation_also_invalidates_an_admitted_grace_session(): void
    {
        $this->claim();
        $this->post(route('ra.customer_handover.later'))->assertRedirect();
        $old=session(H::KEY);
        $this->get('/pos')->assertOk();
        app(\App\Services\RaSignInMemory::class)->forgetEverywhere($this->owner->fresh(),'test_revocation');
        $this->actingAs($this->owner->fresh())->withSession([H::KEY=>$old]);
        $this->get('/pos')->assertForbidden();
        $this->get(route('ra.mfa.setup'))->assertForbidden();
        $this->postJson(route('ra.customer_handover.later'))->assertForbidden();
        $this->assertSame(1,(int)H::row($this->owner)->skips_used);
        $this->out();$this->login($this->replacement);
        $this->get(route('ra.mfa.setup'))->assertOk()->assertSee('2 login skips left');
    }
}
