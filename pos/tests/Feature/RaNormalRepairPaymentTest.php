<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaLocalBookingPage;
use App\Services\RaServiceQuote;
use App\Services\StorefrontRequests;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// Address list and collection time on the website of a shop using the local postcode service; every other shop unchanged.
class RaNormalRepairPaymentTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;

    private array $shops = [];
    private array $created=[];
    private bool $rejectExplicit=false;
    private string $account='acct_merchant3';
    private array $walletDomains=[];
    private string $failure='';
    private ?\Stripe\Checkout\Session $retrieved=null;
    private const HOST='testweb.phonelabs.co.uk';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['lookup.xyzmart.shop/*' => fn ($r) => Http::response(['status' => 'ok', 'source' => 'local_index', 'postcode' => 'BB11 1AA', 'manual_entry' => true,
            'addresses' => [['line1' => '4 Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA', 'label' => 'x']],
            'postcode_location' => ['latitude' => 53.8458, 'longitude' => -2.24332, 'source' => 'ONSPD_NOV_2026_GB', 'approximate' => true]])]);
        config(['ra_website_home.enabled' => true, 'ra_website_home.repair_modes_enabled' => true]);
        $this->travelTo(now('Europe/London')->next('Monday')->setTime(8, 0)->utc());
        // Fixture IDs match the isolated production allowlist. No provider connection is made.
        foreach ([1,2] as $id) RaShop::create(['name'=>'Reserved'.$id,'slug'=>'reserved'.$id,'contact_email'=>'reserved'.$id.'@example.test','status'=>'approved']);
        foreach (['pilot', 'other'] as $name) {
            $shop = RaShop::create(['name' => ucfirst($name), 'slug' => $name, 'contact_email' => "$name@example.test", 'status' => 'approved']);
            $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => true]);
            DB::table('ra_branches')->where('id', $branch->id)->update(['latitude' => 53.7891, 'longitude' => -2.24332, 'hours_structured' => true, 'slot_minutes' => 60, 'slot_capacity' => 1]);
            for ($d = 1; $d <= 7; $d++) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $branch->id, 'weekday' => $d, 'opens' => '09:00', 'closes' => '12:00', 'closed' => false]);
            $now = ['created_at' => now(), 'updated_at' => now()];
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Phones'] + $now);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
            $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop->id, 'brand' => 'Sample', 'model' => 'Sample Phone', 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $shop->id, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone', 'repair_name' => 'Screen', 'model_key' => 'sample-phone',
                'repair_key' => 'screen', 'price_pence' => 8000, 'is_active' => 1, 'publish_website' => true, 'device_id' => $device] + $now);
            $q = app(RaServiceQuote::class);
            $q->saveMethods($shop->id, ['repair' => ['in_store' => ['enabled' => 1], 'postal' => ['enabled' => 1, 'charge_enabled' => 1], 'collection' => ['enabled' => 1, 'charge_enabled' => 1]]]);
            $q->saveCharges($shop->id, ['postal_repair' => ['price' => '10', 'active' => 1]]);
            $q->saveBands($shop->id, 'collect_my_device', [['min' => 0, 'max' => 3, 'price' => '0'], ['min' => 3, 'max' => 5, 'price' => '10']]);
            $this->shops[$name] = [$shop->id, $branch->id, $device];
        }
        config(['ra_postcode.local_enabled' => true, 'ra_postcode.local_shops' => (string) $this->shops['pilot'][0]]);
        $pilot=$this->shops['pilot'][0]; $branch=$this->shops['pilot'][1];
        DB::table('ra_frontend_sites')->insert(['host'=>self::HOST,'slug'=>'collection-test','ra_shop_id'=>$pilot,'default_branch_id'=>$branch,'secret'=>\Illuminate\Support\Facades\Crypt::encryptString('synthetic-only'),'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id'=>$pilot,'domain'=>self::HOST,'default_branch_id'=>$branch,'created_at'=>now(),'updated_at'=>now()]);
        config(['app.url'=>'https://pos.example.test','ra_stripe.mode'=>'test','ra_stripe.checkout_enabled'=>true,'ra_financial.actions_enabled'=>true,'ra_stripe.website_checkout'=>true,
            'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.collection_payment_shop'=>$pilot,'ra_postcode.collection_payment_host'=>self::HOST,
            'mail.default'=>'smtp','mail.mailers.smtp.transport'=>'smtp']);
        DB::table('ra_stripe_settings')->insert(['ra_shop_id'=>$pilot,'mode'=>'test','publishable_key'=>'pk_test_sample123','secret_key_encrypted'=>\Illuminate\Support\Facades\Crypt::encryptString('sk_test_sample123'),'webhook_secret_encrypted'=>null,'enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
        foreach(['card','klarna','pay_at_store'] as $m){
            DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>$pilot,'mode'=>'test','method'=>$m,'enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$pilot,'workflow'=>'repair','method'=>$m,'allowed'=>1,'created_at'=>now(),'updated_at'=>now()]);
        }
        $sessions=\Mockery::mock();
        $sessions->shouldReceive('create')->andReturnUsing(function(array $params,array $opts){
            $this->created[]=[$params,$opts];
            if (config('ra_stripe.mode')==='live') {
                $inline=isset($params['ui_mode']);
                if ($inline && $this->failure==='timeout') throw new \RuntimeException('Synthetic provider timeout');
                if (($inline || ($params['allowed_payment_method_types']??[])===['klarna']) && $this->failure==='rejected') throw \Stripe\Exception\InvalidRequestException::factory(
                    'Synthetic unsupported parameter',400,null,null,['Request-Id'=>'req_fixture'],'parameter_unknown','allowed_payment_method_types');
                return $this->retrieved=\Stripe\Checkout\Session::constructFrom([
                    'id'=>'cs_live_fixture','object'=>'checkout.session','ui_mode'=>$inline?'elements':'hosted_page','status'=>'open',
                    'payment_method_types'=>$params['allowed_payment_method_types']??[],
                    'client_secret'=>$inline?'cs_live_fixture_secret_fixture':null,'payment_status'=>'unpaid','currency'=>'gbp','livemode'=>true,
                    'url'=>$inline?null:'https://checkout.stripe.com/c/pay/cs_live_fixture',
                    'mode'=>'payment','amount_total'=>$params['line_items'][0]['price_data']['unit_amount'],
                    'client_reference_id'=>$params['client_reference_id'],'metadata'=>$params['metadata'],
                ]);
            }
            if (($params['ui_mode']??'')==='elements') {
                return $this->retrieved=\Stripe\Checkout\Session::constructFrom([
                    'id'=>'cs_test_inline1','object'=>'checkout.session','ui_mode'=>'elements','status'=>'open',
                    'client_secret'=>'cs_test_inline1_secret_fixture','payment_status'=>'unpaid','currency'=>'gbp','livemode'=>false,
                    'mode'=>'payment','amount_total'=>$params['line_items'][0]['price_data']['unit_amount'],
                    'client_reference_id'=>$params['client_reference_id'],'metadata'=>$params['metadata'],
                ]);
            }
            if($this->rejectExplicit && isset($params['payment_method_types'])) throw \Stripe\Exception\InvalidRequestException::factory('Unsupported payment methods',400,null,null,null,null,'payment_method_types');
            return \Stripe\Checkout\Session::constructFrom(['id'=>'cs_test_pickup'.count($this->created),'object'=>'checkout.session','status'=>'open','payment_status'=>'unpaid','url'=>'https://checkout.stripe.com/c/pay/cs_test_pickup'.count($this->created)]);
        });
        $sessions->shouldReceive('retrieve')->andReturnUsing(fn()=>$this->retrieved);
        $client=\Mockery::mock(\Stripe\StripeClient::class);$client->checkout=(object)['sessions'=>$sessions];
        $accounts=\Mockery::mock();
        $accounts->shouldReceive('retrieve')->andReturnUsing(fn()=>(object)['id'=>$this->account]);
        $client->accounts=$accounts;
        $domains=\Mockery::mock();
        $domains->shouldReceive('all')->andReturnUsing(fn()=>(object)['data'=>$this->walletDomains]);
        $client->paymentMethodDomains=$domains;
        $this->partialMock(\App\Services\RaStripePaymentService::class,fn($m)=>$m->shouldReceive('clientForShop')->andReturn($client));
        $this->bind('pilot');
    }

    protected function tearDown(): void { $this->collectionScope(null); StorefrontTenant::reset(); parent::tearDown(); }

    private function bind(string $name): void { StorefrontTenant::reset(); StorefrontTenant::use($this->shops[$name][0], $this->shops[$name][1], $name==='pilot'?self::HOST:null); $this->collectionScope($name==='pilot'?self::HOST:null); }

    private function book(string $method, string $shop = 'pilot', array $over = []): array
    {
        return StorefrontRequests::submit(array_filter(array_replace(['key' => (string) Str::uuid(), 'type' => 'repair', 'name' => 'Sample Person', 'email' => Str::random(6).'@example.test', 'phone' => '07700900012',
            'terms' => true, 'method' => $method, 'model' => 'repair-'.$this->shops[$shop][2], 'service' => 'Screen', 'total' => 9000,
            'fulfilment' => ['mode' => $method === 'collect' ? 'collect_return' : 'postal'] + ($method === 'postal' ? ['serviceKey' => 'standard'] : []),
            'address' => ['house' => '4', 'street' => 'Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA']], $over), fn ($v) => $v !== null));
    }

    private function refused(callable $do, string $words): void
    {
        try { $do(); $this->fail('Expected a refusal: '.$words); }
        catch (ValidationException $e) { $this->assertStringContainsString($words, implode(' ', collect($e->errors())->flatten()->all())); }
    }


    private function service(): \App\Services\RaCollectionOnlinePay { return app(\App\Services\RaCollectionOnlinePay::class); }
    private function saved(string $ref): object {return DB::table('ra_storefront_requests')->where('reference',$ref)->first();}
    private function publicRequest(string $ref): object {return DB::table('ra_public_repair_requests')->where('reference',$ref)->first();}
    private function providerSession(object $row,string $choice,int $amount=900,string $status='complete',string $payment='paid',array $over=[]): \Stripe\Checkout\Session
    {
        return \Stripe\Checkout\Session::constructFrom(array_replace(['id'=>'cs_test_pickup1','object'=>'checkout.session','mode'=>'payment','livemode'=>false,'currency'=>'gbp',
            'amount_total'=>$amount,'client_reference_id'=>'collection-'.$row->id,'payment_intent'=>'pi_sample','status'=>$status,'payment_status'=>$payment,
            'metadata'=>['ra_shop_id'=>(string)$row->ra_shop_id,'ra_storefront_request_id'=>(string)$row->id,'ra_reference'=>$row->reference,'ra_collection_payment'=>'1','choice'=>$choice],
            'url'=>'https://checkout.stripe.com/c/pay/cs_test_pickup1'],$over));
    }


    private function enableNormal(): void { config(['ra_postcode.repair_website_payment_enabled'=>true]); }
    private function normal(string $method,array $over=[],string $shop='pilot'): array
    {
        $base=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Sample Person','email'=>Str::random(6).'@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>$method,'model'=>'repair-'.$this->shops[$shop][2],'service'=>'Screen','total'=>$method==='store'?8000:9000];
        if($method==='store') $base['visit']=now('Europe/London')->addDay()->format('Y-m-d').' 09:00';
        else $base+=['fulfilment'=>['mode'=>'postal','serviceKey'=>'standard'],'address'=>['house'=>'4','street'=>'Sample Street','town'=>'Sampleton','postcode'=>'BB11 1AA']];
        return StorefrontRequests::submit(array_filter(array_replace($base,$over),fn($v)=>$v!==null));
    }
    private function normalProvider(object $row,string $method,int $amount,array $over=[]): \Stripe\Checkout\Session
    {
        return $this->providerSession($row,'full',$amount,'complete','paid',array_replace([
            'client_reference_id'=>'repair-'.$row->id,
            'metadata'=>['ra_shop_id'=>(string)$row->ra_shop_id,'ra_storefront_request_id'=>(string)$row->id,'ra_reference'=>$row->reference,'ra_repair_payment'=>'1','choice'=>'full'],
        ],$over));
    }
    public function test_default_off_and_other_shop_are_unchanged(): void
    {
        $this->assertNull($this->service()->normalOptions($this->shops['pilot'][0]));
        $this->refused(fn()=>$this->normal('store',['repair_payment'=>'online','repair_payment_method'=>'card']),'Choose an available');
        $r=$this->normal('store');$this->assertSame('pending',$r['status']);$this->assertFalse(\App\Services\RaCollectionOnlinePay::owns($this->saved($r['ref'])));
        $this->enableNormal();$this->bind('other');
        $this->assertNull($this->service()->normalOptions($this->shops['other'][0]));
        $this->refused(fn()=>$this->normal('store',['repair_payment'=>'online','repair_payment_method'=>'card'],'other'),'Choose an available');
        $r=$this->normal('store',[],'other');$this->assertSame('pending',$r['status']);
        $this->assertSame([],$this->created);
    }
    public function test_signed_footer_uses_collection_eligibility_without_instalment_copy(): void
    {
        $shop=$this->shops['pilot'][0];
        config(['ra_quick_models.phonelabs'=>true,'ra_postcode.repair_website_payment_enabled'=>false,
            'ra_website_home.repair_online_payment'=>false]);
        RaBranch::query()->forceCreate(['id'=>4,'ra_shop_id'=>$shop,'name'=>'Pilot branch','is_active'=>true,'latitude'=>53.7891,'longitude'=>-2.24332]);
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['default_branch_id'=>4]);
        $this->assertFalse(app(\App\Services\RaWebsiteHome::class)->publicPayments($shop)['repair']['klarna']['enabled']);
        $footer=function () {
            StorefrontTenant::reset();
            \App\Support\RaFrontendSites::forgetInstalled();
            $this->flushHeaders();
            $html=$this->withHeaders($this->signed('GET','/'))->get('https://pos-origin.phonelabsburnley.co.uk/')
                ->assertOk()->assertSee('raq-picker',false)->getContent();
            $this->assertSame(1,preg_match('/const marks = (.*);/',$html,$match));
            return array_keys(json_decode($match[1],true,512,JSON_THROW_ON_ERROR));
        };
        $this->assertContains('klarna',$footer());
        $method=DB::table('ra_payment_method_settings')->where('ra_shop_id',$shop)->where('method','klarna');
        $method->update(['enabled'=>false]);
        $this->assertNotContains('klarna',$footer());
        $method->update(['enabled'=>true]);
        $permission=DB::table('ra_workflow_payment_methods')->where('ra_shop_id',$shop)->where('method','klarna')->where('workflow','repair');
        $permission->update(['allowed'=>false]);
        $this->assertNotContains('klarna',$footer());
        $permission->update(['allowed'=>true]);
        config(['ra_postcode.collection_payment_enabled'=>false]);
        $this->assertNotContains('klarna',$footer());
        config(['ra_postcode.collection_payment_enabled'=>true]);
        DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->update(['enabled'=>false]);
        $this->assertNotContains('klarna',$footer());
        $this->assertSame([],$this->created);
    }

    public function test_merchant_options_and_full_store_payment_verified_idempotently(): void
    {
        $this->enableNormal();$shop=$this->shops['pilot'][0];
        foreach(['apple_pay','google_pay'] as $m){
            DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>$shop,'mode'=>'test','method'=>$m,'enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$shop,'workflow'=>'repair','method'=>$m,'allowed'=>1,'created_at'=>now(),'updated_at'=>now()]);
        }
        $o=app(\App\Services\RaWebsiteHome::class)->publicRepair($shop);
        $this->assertSame(['payAtStore'=>true,'online'=>true,'methods'=>['card','apple_pay','google_pay','klarna']],$o['paymentOptions']['store']);
        $this->assertSame(['payLater'=>false,'online'=>true,'methods'=>['card','apple_pay','google_pay','klarna']],$o['paymentOptions']['postal']);
        $this->assertSame(['card','apple_pay','google_pay','klarna'],$o['collectReturn']['paymentMethods']);
        $data=['key'=>(string)Str::uuid(),'email'=>'normal@example.test','repair_payment'=>'online','repair_payment_method'=>'apple_pay'];
        $r=$this->normal('store',$data);$row=$this->saved($r['ref']);
        $this->assertSame('awaiting_payment',$r['status']);$this->assertSame('awaiting_payment',$this->publicRequest($r['ref'])->status);
        $p=\App\Services\RaCollectionOnlinePay::snapshot($row);$this->assertSame(8000,$p['amount_pence']);$this->assertSame('apple_pay',$p['preferred_method']);
        Mail::assertNothingSent();
        $url=$this->service()->start($shop,$r['ref']);$this->assertSame('https://checkout.stripe.com/c/pay/cs_test_pickup1',$url);
        $params=$this->created[0][0];$opts=$this->created[0][1];$this->assertSame(8000,$params['line_items'][0]['price_data']['unit_amount']);
        $this->assertArrayNotHasKey('payment_method_types',$params);$this->assertStringStartsWith('ra-repair-test-',$opts['idempotency_key']);
        $this->assertSame('1',$params['metadata']['ra_repair_payment']);$this->assertArrayNotHasKey('ra_collection_payment',$params['metadata']);
        $this->assertSame($r['ref'],$this->normal('store',$data)['ref']);
        $this->retrieved=$this->normalProvider($row,'store',8001);
        $this->assertSame('unknown',$this->service()->confirm($shop,'cs_test_pickup1',$r['ref'],'test'));
        $this->assertSame('awaiting_payment',$this->publicRequest($r['ref'])->status);
        $this->retrieved=$this->normalProvider($row,'store',8000,['payment_status'=>'unpaid']);
        $this->assertSame('pending',$this->service()->confirm($shop,'cs_test_pickup1',$r['ref'],'test'));
        $this->retrieved=$this->normalProvider($row,'store',8000);
        $this->assertSame('unknown',$this->service()->confirm($this->shops['other'][0],'cs_test_pickup1',$r['ref'],'test'));
        $this->assertSame('paid',$this->service()->confirm($shop,'cs_test_pickup1',$r['ref'],'test'));
        $this->assertSame('paid',$this->publicRequest($r['ref'])->payment_state);
        $this->assertSame('pending',$this->publicRequest($r['ref'])->status);
        $this->assertSame('paid',$this->service()->confirm($shop,'cs_test_pickup1',$r['ref'],'test'));
        $this->assertSame(1,DB::table('ra_audit_logs')->where('ra_shop_id',$shop)->where('action','repair.payment_verified')->count());
        $this->assertSame(1,DB::table('ra_public_repair_requests')->count());
        $this->assertCount(1,$this->created);
    }
    public function test_postal_online_and_deferred_are_not_pay_at_store(): void
    {
        $this->enableNormal();$shop=$this->shops['pilot'][0];
        $this->refused(fn()=>$this->normal('postal',['repair_payment'=>'pay_at_store']),'Choose an available');
        $this->refused(fn()=>$this->normal('store',['repair_payment'=>'pay_later']),'Choose an available');
        $this->refused(fn()=>$this->normal('postal',['repair_payment'=>'online','repair_payment_method'=>'google_pay']),'Choose an available');
        $this->refused(fn()=>$this->normal('postal',['repair_payment'=>'online','repair_payment_method'=>'card','total'=>100]),'charge');
        $r=$this->normal('postal',['repair_payment'=>'online','repair_payment_method'=>'klarna']);$row=$this->saved($r['ref']);
        $this->assertSame('awaiting_payment',$r['status']);$this->assertSame(9000,\App\Services\RaCollectionOnlinePay::snapshot($row)['amount_pence']);
        $this->assertNull($this->publicRequest($r['ref'])->appointment_at);Mail::assertNothingSent();
        $this->assertNotNull($this->service()->start($shop,$r['ref']));
        $this->retrieved=$this->normalProvider($row,'postal',9000,['status'=>'expired','payment_status'=>'unpaid']);
        $this->assertSame('expired',$this->service()->confirm($shop,'cs_test_pickup1',$r['ref'],'test'));
        $this->assertSame('cancelled',$this->publicRequest($r['ref'])->status);Mail::assertNothingSent();
        $this->refused(fn()=>$this->normal('postal',['repair_payment'=>'pay_later']),'Choose an available');

    }
    public function test_unavailable_online_and_disabled_pay_at_store_fail_closed(): void
    {
        $this->enableNormal();$shop=$this->shops['pilot'][0];
        config(['ra_stripe.website_checkout'=>false]);
        $this->assertSame(['payAtStore'=>true,'online'=>false,'methods'=>[]],$this->service()->normalOptions($shop)['store']);
        $this->refused(fn()=>$this->normal('store',['repair_payment'=>'online','repair_payment_method'=>'card']),'Choose an available');
        $this->refused(fn()=>$this->normal('store'),'Choose an available');
        DB::table('ra_workflow_payment_methods')->where(['ra_shop_id'=>$shop,'workflow'=>'repair','method'=>'pay_at_store'])->update(['allowed'=>false]);
        $this->refused(fn()=>$this->normal('store',['repair_payment'=>'pay_at_store']),'Choose an available');
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());$this->assertSame([],$this->created);Mail::assertNothingSent();
        $this->refused(fn()=>$this->normal('postal',['repair_payment'=>'pay_later']),'Choose an available');
    }
    public function test_collection_preference_is_distinct_from_deposit_and_cannot_choose_deferred(): void
    {
        $this->enableNormal();$day=now('Europe/London')->addDay()->format('Y-m-d');
        $data=['visit'=>$day,'collection_window'=>'morning','collection_payment'=>'deposit','repair_payment_method'=>'klarna'];
        $this->refused(fn()=>$this->book('collect','pilot',$data+['repair_payment'=>'pay_at_store']),'repair payment');
        $r=$this->book('collect','pilot',$data);$row=$this->saved($r['ref']);$p=\App\Services\RaCollectionOnlinePay::snapshot($row);
        $this->assertSame('deposit',$p['choice']);$this->assertSame('klarna',$p['preferred_method']);$this->assertSame(900,$p['amount_pence']);
        $this->assertSame('awaiting_payment',$r['status']);Mail::assertNothingSent();
        $this->assertNotNull($this->service()->start($row->ra_shop_id,$r['ref']));
        $this->assertSame('1',$this->created[0][0]['metadata']['ra_collection_payment']);$this->assertArrayNotHasKey('payment_method_types',$this->created[0][0]);
    }

    private function signed(string $method,string $uri): array
    {
        $ts=(string)time();
        $sig=hash_hmac('sha256',\App\Support\RaFrontendSites::signatureBase($ts,self::HOST,$method,$uri,'203.0.113.9'),'synthetic-only');
        return ['X-RA-Site'=>self::HOST,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.self::HOST];
    }
    public function test_signed_normal_store_checkout_return_and_replay_after_switch_off(): void
    {
        $this->enableNormal();
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Sample Person','email'=>'signednormal@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>'store','model'=>'repair-'.$this->shops['pilot'][2],'service'=>'Screen','total'=>8000,'visit'=>$day.' 09:00','repair_payment'=>'online','repair_payment_method'=>'card'];
        StorefrontTenant::reset();\App\Support\RaFrontendSites::forgetInstalled();
        $res=$this->withHeaders($this->signed('POST','/shop-request.php'))->postJson('https://pos-origin.phonelabsburnley.co.uk/shop-request.php',$input);
        $res->assertOk()->assertJsonPath('payUrl','https://checkout.stripe.com/c/pay/cs_test_pickup1')->assertJsonPath('status','awaiting_payment');
        $row=$this->saved($res->json('ref'));
        $this->retrieved=$this->normalProvider($row,'store',8000);
        config(['ra_postcode.repair_website_payment_enabled'=>false]);
        $uri='/shop-paid.php?ref='.$row->reference.'&session_id=cs_test_pickup1';
        $this->flushHeaders();
        $ret=$this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri);
        $ret->assertOk()->assertSee('Payment received')->assertSee('£80.00')->assertSee('£0.00')->assertSee('preferred visit')->assertDontSee('confirm your requested collection');
        $this->assertSame('pending',$this->publicRequest($row->reference)->status);
        $this->flushHeaders();
        $again=$this->withHeaders($this->signed('POST','/shop-request.php'))->postJson('https://pos-origin.phonelabsburnley.co.uk/shop-request.php',$input);
        $again->assertOk()->assertJsonPath('paid',true)->assertJsonPath('ref',$row->reference)->assertJsonMissingPath('payUrl');
        $this->assertCount(1,$this->created);
    }
    public function test_unstarted_normal_payment_reconciliation_expires_without_email(): void
    {
        $this->enableNormal();
        $r=$this->normal('store',['repair_payment'=>'online','repair_payment_method'=>'card']);
        $row=$this->saved($r['ref']);
        DB::table('ra_storefront_requests')->where('id',$row->id)->update(['created_at'=>now()->subMinutes(60)]);
        $this->assertSame(['paid'=>0,'expired'=>1,'unknown'=>0],$this->service()->reconcileExpired());
        $this->assertSame('cancelled',$this->publicRequest($r['ref'])->status);
        $this->assertSame('expired',$this->publicRequest($r['ref'])->payment_state);
        $this->assertSame('expired',\App\Services\RaCollectionOnlinePay::snapshot($this->saved($r['ref']))['status']);
        $this->assertSame([],$this->created);Mail::assertNothingSent();
    }

    public static function inlineRepairs(): array
    {
        return [['collect','deposit',900],['collect','full',9000],['store','full',8000],['postal','full',9000],['home','full',8000]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inlineRepairs')]
    public function test_signed_elements_repair(string $method,string $choice,int $due): void
    {
        $this->enableNormal();
        [$shop,$branch,$device]=$this->shops['pilot'];
        config(['ra_postcode.inline_elements_enabled'=>true,'ra_postcode.inline_elements_pairs'=>self::HOST.'='.$shop]);
        $date=now('Europe/London')->addDay()->format('Y-m-d');
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Test Customer','email'=>'example@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>$method,'model'=>'repair-'.$device,'service'=>'Screen','total'=>in_array($method,['store','home'])?8000:9000,'inline_elements'=>true];
        if ($method==='home') {
            app(RaServiceQuote::class)->saveMethods($shop,['repair'=>['on_site'=>['enabled'=>1]]]);
            app(RaServiceQuote::class)->saveBands($shop,'fix_at_my_address',[['min'=>0,'max'=>5,'price'=>'0']]);
        }
        if ($method==='store') $input['visit']=$date.' 09:00';
        else $input+=['fulfilment'=>['mode'=>['collect'=>'collect_return','postal'=>'postal','home'=>'at_home'][$method]]+($method==='postal'?['serviceKey'=>'standard']:[]),
            'address'=>['house'=>'4','street'=>'Sample Street','town'=>'Sampleton','postcode'=>'BB11 1AA']];
        if ($method==='collect') $input+=['visit'=>$date,'collection_window'=>'morning','collection_payment'=>$choice];
        else $input+=['repair_payment'=>'online'];
        StorefrontTenant::reset();\App\Support\RaFrontendSites::forgetInstalled();
        $res=$this->withHeaders($this->signed('POST','/shop-request.php'))->postJson('https://pos-origin.phonelabsburnley.co.uk/shop-request.php',$input);
        $this->assertSame(200,$res->status(),(string)$res->json("error"));
        $res->assertOk()->assertJsonPath('payElements.duePence',$due)->assertJsonPath('status','awaiting_payment')->assertJsonMissingPath('payUrl');
        $row=$this->saved($res->json('ref'));
        $this->assertSame('awaiting_payment',$this->publicRequest($row->reference)->status);
        $this->assertSame('unknown',$this->service()->confirm($shop+1,'cs_test_inline1',$row->reference));
        $this->assertSame('pending',$this->service()->confirm($shop,'cs_test_inline1',$row->reference));
        Mail::assertNothingSent();
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_test';
        $uri='/shop-paid.php?ref='.$row->reference.'&session_id=cs_test_inline1';
        $this->flushHeaders();
        $this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri)->assertOk()->assertSee('Payment received');
        $this->assertSame('pending',$this->publicRequest($row->reference)->status);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
    }

    public function test_signed_accessory_elements_verified_by_schedule_with_one_customer_and_one_admin_message(): void
    {
        $this->enableNormal();
        [$shop,$branch]=$this->shops['pilot'];
        $now=['created_at'=>now(),'updated_at'=>now()];
        config(['ra_postcode.inline_elements_enabled'=>true,'ra_postcode.inline_elements_pairs'=>self::HOST.'='.$shop,
            'ra_website.booking_copies_enabled'=>true,'mail.from.address'=>'shop@example.test']);
        foreach (['admin','second'] as $name) DB::table('ra_booking_recipients')->insert(['ra_shop_id'=>$shop,'email'=>$name.'@example.test','active'=>true]+$now);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$shop,'workflow'=>'buy','method'=>'card','allowed'=>1]+$now);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => 'CASE-1', 'name' => 'Sample case', 'price_pence' => 1200, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => true] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $product, 'category_id' => $cat, 'channel' => 'accessories'] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 20] + $now);

        $sent=new \ArrayObject();
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id'=>\App\Support\RaShopFeatures::DEFAULT_PLAN,'feature'=>'website-customer-receipts']);
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class,function($e)use($sent){
            $sent[]=$e->message->getTo()[0]->getAddress();
            return false;
        });
        $input=['key'=>(string)Str::uuid(),'type'=>'buy','name'=>'Test Person','email'=>'customer@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>'store','items'=>[['id'=>'stock-'.$product,'qty'=>2,'price'=>1200]],'total'=>2400,'retail_payment'=>'online','inline_elements'=>true];
        StorefrontTenant::reset();\App\Support\RaFrontendSites::forgetInstalled();
        $res=$this->withHeaders($this->signed('POST','/shop-request.php'))->postJson('https://pos-origin.phonelabsburnley.co.uk/shop-request.php',$input);
        $res->assertOk()->assertJsonPath('payElements.duePence',2400)->assertJsonPath('status','awaiting_payment')->assertJsonMissingPath('payUrl');
        $row=$this->saved($res->json('ref'));
        $this->assertStringNotContainsString('_secret_fixture',$row->details);
        $this->assertSame('pending',$this->service()->confirm($shop,'cs_test_inline1',$row->reference));
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_test';
        $this->retrieved->amount_total=2401;
        $this->assertSame('unknown',$this->service()->confirm($shop,'cs_test_inline1',$row->reference));
        $this->assertCount(0,$sent);
        $this->retrieved->amount_total=2400;
        $this->assertSame(1,$this->service()->reconcileExpired()['paid']);
        $this->assertSame('paid',$this->service()->confirm($shop,'cs_test_inline1',$row->reference));
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
        $this->assertSame(['customer@example.test','admin@example.test'],(array)$sent);
        $this->assertSame(18,(int)StorefrontRequests::stock($product,$shop,$branch)->value('quantity'));
    }

    private function liveFixture(): array
    {
        $this->assertSame(3,$this->shops['pilot'][0]);
        config(['ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,'ra_postcode.phonelabs_live_elements_account'=>'acct_merchant3']);
        DB::table('ra_stripe_settings')->where('ra_shop_id',3)->update(['mode'=>'live','publishable_key'=>'pk_live_fixture',
            'secret_key_encrypted'=>\Illuminate\Support\Facades\Crypt::encryptString('sk_live_fixture')]);
        DB::table('ra_payment_method_settings')->where('ra_shop_id',3)->update(['mode'=>'live']);
        return ['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Fixture Only','email'=>'fixture@example.test','phone'=>'07700900012',
            'method'=>'collect','visit'=>now('Europe/London')->addDay()->format('Y-m-d'),'collection_window'=>'morning','collection_payment'=>'deposit',
            'model'=>'repair-'.$this->shops['pilot'][2],'service'=>'Screen','total'=>9000,'inline_elements'=>true,'terms'=>true,
            'fulfilment'=>['mode'=>'collect_return'],'address'=>['house'=>'4','street'=>'Sample Street','town'=>'Sampleton','postcode'=>'BB11 1AA']];
    }

    private function signedPost(array $input)
    {
        StorefrontTenant::reset();\App\Support\RaFrontendSites::forgetInstalled();$this->flushHeaders();
        return $this->withHeaders($this->signed('POST','/shop-request.php'))->postJson('https://pos-origin.phonelabsburnley.co.uk/shop-request.php',$input);
    }

    public function test_signed_klarna_deposit_retry_cancel_and_verified_return(): void
    {
        $input=$this->liveFixture()+['hosted_klarna'=>true];
        $r=$this->signedPost($input)->assertOk()->assertJsonPath('status','awaiting_payment')
            ->assertJsonPath('payUrl','https://checkout.stripe.com/c/pay/cs_live_fixture')->assertJsonMissingPath('payElements');
        $ref=$r->json('ref');
        [$params,$opts]=$this->created[0];
        $this->assertSame(['klarna'],$params['allowed_payment_method_types']);
        $this->assertSame(false,$params['adaptive_pricing']['enabled']);
        $this->assertSame(\App\Services\RaInlineRepairCheckout::API,$opts['stripe_version']);
        foreach (['ui_mode','return_url','payment_method_types','payment_method_configuration'] as $k) $this->assertArrayNotHasKey($k,$params);
        $this->assertSame(900,$params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
        $this->assertSame('acct_merchant3',$params['metadata']['ra_account']);
        $this->assertStringEndsWith('-hosted-klarna',$opts['idempotency_key']);
        $base='/shop-paid.php?ref='.$ref;
        $this->assertSame('https://'.self::HOST.$base.'&session_id={CHECKOUT_SESSION_ID}',$params['success_url']);
        $this->assertSame('https://'.self::HOST.$base.'&cancelled=1',$params['cancel_url']);
        $this->withCredentials()->withCookie('__Host-repair_access_storefront',session()->getId());
        $this->signedPost($input)->assertOk()->assertJsonPath('payUrl',$r->json('payUrl'));
        $this->assertCount(1,$this->created);
        $return=function($suffix) use ($base) {
            StorefrontTenant::reset();$this->flushHeaders();$uri=$base.$suffix;
            return $this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri);
        };
        $return('&cancelled=1')->assertOk()->assertDontSee('Payment received');
        $return('&session_id=cs_live_fixture')->assertOk()->assertDontSee('Payment received');
        $this->assertSame('awaiting_payment',$this->publicRequest($ref)->status);
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_fixture';
        $this->retrieved->payment_method_types=['card'];
        $this->assertSame('unknown',$this->service()->confirm(3,'cs_live_fixture',$ref));
        $this->retrieved->payment_method_types=['klarna'];
        $this->retrieved->amount_total=9000;
        $this->assertSame('unknown',$this->service()->confirm(3,'cs_live_fixture',$ref));
        $this->retrieved->amount_total=900;
        Mail::assertNothingSent();
        $return('&session_id=cs_live_fixture')->assertOk()->assertSee('Payment received');
        $this->assertSame(900,$this->service()::snapshot($this->saved($ref))['paid_pence']);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
    }

    public function test_hosted_klarna_full_is_reconciled_only_on_saved_account(): void
    {
        $input=$this->liveFixture()+['hosted_klarna'=>true];$input['collection_payment']='full';
        $ref=$this->signedPost($input)->assertOk()->json('ref');
        $this->assertSame(9000,$this->created[0][0]['line_items'][0]['price_data']['unit_amount']);
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_fixture';
        config(['ra_postcode.phonelabs_live_elements_account'=>'']);
        $this->account='acct_wrong';
        $this->assertSame(1,$this->service()->reconcileExpired()['unknown']);
        Mail::assertNothingSent();
        $this->account='acct_merchant3';
        $this->assertSame(1,$this->service()->reconcileExpired()['paid']);
        $this->assertSame(9000,$this->service()::snapshot($this->saved($ref))['paid_pence']);
    }

    public function test_hosted_klarna_never_downgrades_or_ignores_workflow(): void
    {
        $input=$this->liveFixture()+['hosted_klarna'=>true];
        $this->failure='rejected';
        $this->signedPost($input)->assertStatus(503)->assertJsonMissingPath('payUrl');
        $this->assertCount(1,$this->created);
        DB::table('ra_workflow_payment_methods')->where(['ra_shop_id'=>3,'method'=>'klarna','workflow'=>'repair'])->update(['allowed'=>false]);
        $input['key']=(string)Str::uuid();
        $this->signedPost($input)->assertStatus(422);
        $this->assertCount(1,$this->created);
        Mail::assertNothingSent();
    }

    public function test_hosted_klarna_postal_repair_and_expiry(): void
    {
        $input=$this->liveFixture()+['hosted_klarna'=>true,'repair_payment'=>'online'];
        unset($input['visit'],$input['collection_payment'],$input['collection_window']);
        $input['method']='postal';$input['fulfilment']=['mode'=>'postal','serviceKey'=>'standard'];
        $ref=$this->signedPost($input)->assertOk()->assertJsonMissingPath('payElements')->json('ref');
        $this->assertSame('1',$this->created[0][0]['metadata']['ra_repair_payment']);
        $this->assertSame(9000,$this->created[0][0]['line_items'][0]['price_data']['unit_amount']);
        $this->retrieved->status='expired';
        $this->assertSame(1,$this->service()->reconcileExpired()['expired']);
        $this->assertSame('cancelled',$this->publicRequest($ref)->status);
        Mail::assertNothingSent();
    }

    public function test_live_signed_account_pin_and_unpaid_reconciliation(): void
    {
        $input=$this->liveFixture();
        $this->assertTrue($this->service()::normalEnabled(3));
        $this->assertFalse($this->service()::normalEnabled(4));
        config(['ra_postcode.phonelabs_live_elements_account'=>'']);
        $this->assertFalse($this->service()::normalEnabled(3));
        config(['ra_postcode.phonelabs_live_elements_account'=>'acct_merchant3']);
        $r=$this->signedPost($input)->assertOk()->assertJsonPath('payElements.mode','live')->assertJsonPath('payElements.duePence',900)
            ->assertJsonPath('status','awaiting_payment')->assertJsonMissingPath('payUrl');
        $this->assertStringNotContainsString('sk_live_', $r->getContent());
        $ref=$r->json('ref');
        $this->assertStringNotContainsString('_secret_fixture',$this->saved($ref)->details);
        $this->assertSame('pending',$this->service()->confirm(3,'cs_live_fixture',$ref));
        $this->assertSame('unknown',$this->service()->confirm(3,'cs_test_fixture',$ref));
        $this->assertSame('awaiting_payment',$this->publicRequest($ref)->status);
        config(['ra_postcode.phonelabs_live_elements_account'=>'']);
        $this->account='acct_wrong';
        $this->assertSame(1,$this->service()->reconcileExpired()['unknown']);
        $this->account='acct_merchant3';
        $this->retrieved->status='expired';
        $this->assertSame(1,$this->service()->reconcileExpired()['expired']);
        $this->assertSame('cancelled',$this->publicRequest($ref)->status);
        Mail::assertNothingSent();
    }

    public function test_account_mismatch_cannot_create_a_session(): void
    {
        $input=$this->liveFixture();
        $this->account='acct_wrong';
        $this->signedPost($input)->assertStatus(503);
        $this->assertCount(0,$this->created);Mail::assertNothingSent();
    }

    public function test_only_definitive_rejection_allows_hosted_full_fallback(): void
    {
        $input=$this->liveFixture();$input['collection_payment']='full';
        $this->failure='rejected';
        $r=$this->signedPost($input)->assertOk()->assertJsonMissingPath('payElements')
            ->assertJsonPath('payUrl','https://checkout.stripe.com/c/pay/cs_live_fixture');
        $this->assertCount(2,$this->created);
        $this->assertSame(9000,$this->created[1][0]['line_items'][0]['price_data']['unit_amount']);
        $this->assertArrayNotHasKey('return_url',$this->created[1][0]);
        $this->assertSame(['card'],$this->created[1][0]['allowed_payment_method_types']);
        $this->assertSame('pending',$this->service()->confirm(3,'cs_live_fixture',$r->json('ref')));
        Mail::assertNothingSent();
    }

    public function test_timeout_cannot_downgrade_to_hosted(): void
    {
        $input=$this->liveFixture();
        $this->failure='timeout';
        $this->signedPost($input)->assertStatus(503)->assertJsonMissingPath('payUrl');
        $this->assertCount(1,$this->created);
        $this->assertSame('elements',$this->created[0][0]['ui_mode']);
        $this->assertSame('awaiting_payment',StorefrontRequests::table()->first()->status);
        Mail::assertNothingSent();
    }

    public function test_live_full_elements_uses_signed_host_and_exact_amount(): void
    {
        $input=$this->liveFixture();$input['collection_payment']='full';
        $res=$this->signedPost($input)->assertOk()->assertJsonPath('payElements.duePence',9000)->assertJsonPath('payElements.mode','live');
        [$params,$opts]=$this->created[0];
        $this->assertSame('acct_merchant3',$params['metadata']['ra_account']);
        $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
        $this->assertSame('https://testweb.phonelabs.co.uk/shop-paid.php?ref='.$res->json('ref').'&session_id={CHECKOUT_SESSION_ID}',$params['return_url']);
        $this->assertSame(['card'],$params['allowed_payment_method_types']);
        $this->assertArrayNotHasKey('payment_method_configuration',$params);
        $this->assertArrayNotHasKey('success_url',$params);
        $this->assertStringContainsString('-live-3-',$opts['idempotency_key']);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
        Mail::assertNothingSent();
    }

    /** Use real rendered mail and a process-local transport. No SMTP connection is opened. */
    private function receiptSink(): \Illuminate\Mail\Transport\ArrayTransport
    {
        config(['ra_website.booking_copies_enabled'=>true,'mail.from.address'=>'shop@example.test']);
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id'=>\App\Support\RaShopFeatures::DEFAULT_PLAN,'feature'=>'website-customer-receipts']);
        foreach ([null,$this->shops['pilot'][1]] as $branch) {
            DB::table('ra_booking_recipients')->insert(['ra_shop_id'=>3,'ra_branch_id'=>$branch,
                'email'=>$branch?'branch@example.test':'shop@example.test','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        }
        $sink=new \Illuminate\Mail\Transport\ArrayTransport();
        $manager=new \Illuminate\Mail\MailManager($this->app);
        $manager->extend('smtp',fn()=>$sink);
        Mail::swap($manager);
        $this->assertSame($sink,Mail::mailer()->getSymfonyTransport());
        return $sink;
    }

    public static function cardRailCases(): array
    {
        return [['card','deposit',false],['apple_pay','full',true],['google_pay','deposit',true]];
    }

    // Stripe reports all three as card. Only the offered wallet and return path vary in this fixture.
    #[\PHPUnit\Framework\Attributes\DataProvider('cardRailCases')]
    public function test_signed_card_rail_settlement_and_private_receipts(string $method,string $choice,bool $poll): void
    {
        $input=$this->liveFixture();$input['collection_payment']=$choice;
        $sink=$this->receiptSink();
        if ($method!=='card') {
            DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id'=>3,'mode'=>'live','method'=>$method],['enabled'=>true]);
            DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id'=>3,'workflow'=>'repair','method'=>$method],['allowed'=>true]);
            $this->walletDomains=[(object)['domain_name'=>self::HOST,'enabled'=>true,'livemode'=>true,
                $method=>(object)['status'=>'active']]];
        }
        $due=$choice==='full'?9000:900;
        $ref=$this->signedPost($input)->assertOk()->assertJsonPath('payElements.duePence',$due)
            ->assertJsonPath('payElements.wallets.applePay',$method==='apple_pay')
            ->assertJsonPath('payElements.wallets.googlePay',$method==='google_pay')->json('ref');
        $this->assertSame(['card'],$this->created[0][0]['allowed_payment_method_types']);
        $this->withCredentials()->withCookie('__Host-repair_access_storefront',session()->getId());
        $this->signedPost($input)->assertOk()->assertJsonPath('ref',$ref);
        $this->assertCount(1,$this->created);
        $return=function(string $suffix='session_id=cs_live_fixture') use ($ref) {
            StorefrontTenant::reset();$this->flushHeaders();$uri='/shop-paid.php?ref='.$ref.'&'.$suffix;
            return $this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri);
        };
        $reconcile=function() {
            StorefrontTenant::reset();
            $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        };
        $return('cancelled=1')->assertOk()->assertDontSee('Payment received');
        $return()->assertOk()->assertDontSee('Payment received');
        $this->retrieved->status='complete';
        $reconcile();
        $this->assertSame('awaiting_payment',$this->publicRequest($ref)->status);
        $this->retrieved->payment_status='paid';
        $reconcile(); // Missing intent is insufficient proof.
        $this->assertSame('awaiting_payment',$this->saved($ref)->status);
        $this->assertCount(0,$sink->messages());
        $this->retrieved->payment_intent='pi_fixture';
        if ($poll) $reconcile();
        else $return()->assertOk()->assertSee('Payment received');
        $this->assertSame('pending',$this->publicRequest($ref)->status);
        $this->assertSame($due===900?'part_paid':'paid',$this->publicRequest($ref)->payment_state);
        $this->assertSame('accepted',$this->saved($ref)->email_state);
        $return()->assertOk()->assertSee('Payment received');
        $reconcile();
        StorefrontRequests::notifyAccepted($this->saved($ref));
        $this->assertCount(2,$sink->messages());
        [$customer,$admin]=$sink->messages()->map(fn($sent)=>$sent->getOriginalMessage())->all();
        $this->assertSame(['fixture@example.test','branch@example.test'],[$customer->getTo()[0]->getAddress(),$admin->getTo()[0]->getAddress()]);
        foreach ([$customer,$admin] as $email) {
            $this->assertCount(1,$email->getTo());$this->assertEmpty($email->getCc());$this->assertEmpty($email->getBcc());
            $this->assertStringContainsString($ref,$email->getTextBody());
            $this->assertStringNotContainsString('cs_live_',$email->toString());
        }
        $this->assertStringContainsString('Paid online: £'.number_format($due/100,2),$admin->getTextBody());
        $this->assertStringContainsString('Remaining balance: £'.number_format((9000-$due)/100,2),$admin->getTextBody());
        $this->assertStringContainsString('Paid online: £'.number_format($due/100,2),$customer->getTextBody());
        $this->assertStringContainsString('Remaining balance: £'.number_format((9000-$due)/100,2),$customer->getTextBody());
        $this->assertStringContainsString('Payment received',$customer->getHtmlBody());
        $this->assertStringNotContainsString('Booking confirmation',$customer->getHtmlBody());
        $this->assertStringNotContainsString('Please try to arrive',$customer->getHtmlBody());
    }

    public function test_postal_receipt_delivery_failure_and_explicit_retry_do_not_duplicate_admin_copy(): void
    {
        $input=$this->liveFixture()+['repair_payment'=>'online'];
        unset($input['visit'],$input['collection_payment'],$input['collection_window']);
        $input['method']='postal';$input['fulfilment']=['mode'=>'postal','serviceKey'=>'standard'];
        $sink=$this->receiptSink();
        $fail=true;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class,function($event)use(&$fail) {
            if ($fail && $event->message->getTo()[0]->getAddress()==='fixture@example.test') {
                $fail=false;
                throw new \RuntimeException('Synthetic mail failure');
            }
        });
        $ref=$this->signedPost($input)->assertOk()->json('ref');
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_fixture';
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame('failed',$this->saved($ref)->email_state);
        $this->assertSame('paid',$this->publicRequest($ref)->payment_state);
        $this->assertCount(1,$sink->messages());
        $this->assertSame('branch@example.test',$sink->messages()[0]->getOriginalMessage()->getTo()[0]->getAddress());
        StorefrontRequests::email($this->saved($ref),true);
        StorefrontRequests::email($this->saved($ref),true);
        StorefrontRequests::notifyAccepted($this->saved($ref));
        $this->assertCount(2,$sink->messages());
        $this->assertSame('accepted',$this->saved($ref)->email_state);
        $message=$sink->messages()[1]->getOriginalMessage();
        $this->assertSame('fixture@example.test',$message->getTo()[0]->getAddress());
        $this->assertStringContainsString('posting instructions',$message->getHtmlBody());
        $this->assertStringNotContainsString('Please try to arrive',$message->getHtmlBody());
    }

    public function test_unpaid_expiry_never_notifies_or_confirms(): void
    {
        $input=$this->liveFixture();$sink=$this->receiptSink();
        $ref=$this->signedPost($input)->assertOk()->json('ref');
        $this->retrieved->status='expired';
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame('cancelled',$this->publicRequest($ref)->status);
        $this->assertSame('expired',$this->publicRequest($ref)->payment_state);
        StorefrontRequests::notifyAccepted($this->saved($ref));
        $this->assertCount(0,$sink->messages());
    }

    public function test_live_wallet_retry_rechecks_domain_and_workflow_before_verified_return(): void
    {
        $input=$this->liveFixture();
        foreach (['apple_pay','google_pay'] as $method) {
            DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id'=>3,'mode'=>'live','method'=>$method],['enabled'=>true]);
            DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id'=>3,'workflow'=>'repair','method'=>$method],['allowed'=>true]);
        }
        $this->walletDomains=[(object)['domain_name'=>self::HOST,'enabled'=>true,'livemode'=>true,
            'apple_pay'=>(object)['status'=>'active'],'google_pay'=>(object)['status'=>'active']]];
        $first=$this->signedPost($input)->assertOk()->assertJsonPath('payElements.wallets.applePay',true)
            ->assertJsonPath('payElements.wallets.googlePay',true);
        $ref=$first->json('ref');
        $this->withCredentials()->withCookie('__Host-repair_access_storefront',session()->getId());
        DB::table('ra_workflow_payment_methods')->where(['ra_shop_id'=>3,'workflow'=>'repair','method'=>'apple_pay'])->update(['allowed'=>false]);
        $this->walletDomains[0]->google_pay->status='inactive';
        $this->signedPost($input)->assertOk()->assertJsonPath('payElements.sessionId','cs_live_fixture')
            ->assertJsonPath('payElements.wallets.applePay',false)->assertJsonPath('payElements.wallets.googlePay',false);
        $this->assertCount(1,$this->created);
        $uri='/shop-paid.php?ref='.$ref.'&session_id=cs_live_fixture';
        $return=function() use ($uri) {
            StorefrontTenant::reset();$this->flushHeaders();
            return $this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri);
        };
        $return()->assertOk()->assertDontSee('Payment received');
        Mail::assertNothingSent();
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_fixture';
        $return()->assertOk()->assertSee('Payment received');
        $this->assertSame(900,$this->service()::snapshot($this->saved($ref))['paid_pence']);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
    }
}
