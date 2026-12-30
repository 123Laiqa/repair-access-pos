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
    private array $expired=[];
    private bool $rejectExplicit=false;
    private string $account='acct_merchant3';
    private array $walletDomains=[];
    private string $klarnaCapability='inactive';
    private string $failure='';
    private ?\Stripe\Checkout\Session $retrieved=null;
    private const HOST='testweb.phonelabs.co.uk';

    private string $host=self::HOST;
    private const CANDIDATES=[27=>['testweb.mobileboothsheffield.co.uk',31],20=>['testweb.hexhalifax.co.uk',24],26=>['testweb.topmobilerepair.co.uk',30],39=>['testweb.icanfix.co.uk',44]];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_quick_models.checkout_sites'=>\App\Services\RaQuickModels::VERIFIED]);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['lookup.xyzmart.shop/*' => fn ($r) => Http::response(['status' => 'ok', 'source' => 'local_index', 'postcode' => 'BB11 1AA', 'manual_entry' => true,
            'addresses' => [['line1' => '4 Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA', 'label' => 'x']],
            'postcode_location' => ['latitude' => 53.8458, 'longitude' => -2.24332, 'source' => 'ONSPD_NOV_2026_GB', 'approximate' => true]])]);
        config(['ra_website_home.enabled' => true, 'ra_website_home.repair_modes_enabled' => true]);
        $this->travelTo(now('Europe/London')->next('Monday')->setTime(8, 0)->utc());
        // Fixture IDs match the isolated production allowlist. No provider connection is made.
        foreach ([1,2] as $id) RaShop::create(['name'=>'Reserved'.$id,'slug'=>'reserved'.$id,'contact_email'=>'reserved'.$id.'@example.test','status'=>'approved']);
        $target=$this->providedData()['merchant']??3;
        if ($target===27) config(['ra_quick_models.checkout_sites'=>['testweb.mobileboothsheffield.co.uk'=>[27,31]]]);
        if ($target===26) config(['ra_postcode.top_mobile_rejected_merchant'=>['account_sha256'=>hash('sha256','acct_old_fixture26'),
            'pk_sha256'=>hash('sha256','pk_live_old_fixture26'),'business_sha256'=>hash('sha256','Wrong synthetic merchant')]]);
        if ($target!==3) [$this->host,$targetBranch]=self::CANDIDATES[$target];
        foreach (['pilot', 'other'] as $name) {
            $shop = RaShop::forceCreate(($name==='pilot' && $target!==3?['id'=>$target]:[])+['name' => ucfirst($name), 'slug' => $name, 'contact_email' => "$name@example.test", 'status' => 'approved']);
            $branch = RaBranch::forceCreate(($name==='pilot' && $target!==3?['id'=>$targetBranch]:[])+['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => true]);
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
        DB::table('ra_frontend_sites')->insert(['host'=>$this->host,'slug'=>'collection-test','ra_shop_id'=>$pilot,'default_branch_id'=>$branch,'secret'=>\Illuminate\Support\Facades\Crypt::encryptString('synthetic-only'),'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id'=>$pilot,'domain'=>$this->host,'default_branch_id'=>$branch,'created_at'=>now(),'updated_at'=>now()]);
        config(['app.url'=>'https://pos.example.test','ra_stripe.mode'=>'test','ra_stripe.checkout_enabled'=>true,'ra_financial.actions_enabled'=>true,'ra_stripe.website_checkout'=>true,
            'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.collection_payment_shop'=>$pilot,'ra_postcode.collection_payment_host'=>$this->host,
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
        $sessions->shouldReceive('expire')->andReturnUsing(function($id){
            if ($this->retrieved->status!=='open') throw \Stripe\Exception\InvalidRequestException::factory('Synthetic: only open sessions can be expired',400);
            $this->expired[]=$id;$this->retrieved->status='expired';
            return $this->retrieved;
        });
        $client=\Mockery::mock(\Stripe\StripeClient::class);$client->checkout=(object)['sessions'=>$sessions];
        $accounts=\Mockery::mock();
        $accounts->shouldReceive('retrieve')->andReturnUsing(fn()=>(object)['id'=>$this->account,'business_profile'=>(object)['name'=>'Synthetic merchant'],'country'=>'GB','charges_enabled'=>true,'capabilities'=>(object)['card_payments'=>'active','klarna_payments'=>$this->klarnaCapability]]);
        $client->accounts=$accounts;
        $domains=\Mockery::mock();
        $domains->shouldReceive('all')->andReturnUsing(fn()=>(object)['data'=>$this->walletDomains]);
        $client->paymentMethodDomains=$domains;
        $this->partialMock(\App\Services\RaStripePaymentService::class,fn($m)=>$m->shouldReceive('clientForShop')->andReturn($client));
        if ($target!==3) {
            $this->account='acct_merchant'.$target;
            config(['ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,'ra_postcode.phonelabs_live_elements_account'=>'acct_merchant3',
                'ra_postcode.local_shops'=>\App\Services\RaLocalPostcodeLookup::TESTWEB_BATCH,
                'ra_postcode.collection_payment_host'=>self::HOST,'ra_postcode.collection_payment_shop'=>3,
                'ra_postcode.collection_rollout_pairs'=>$this->host.'='.$target,
                'ra_quick_models.targets'=>$this->host.'='.$target.':'.$targetBranch,
                'ra_postcode.reviewed_merchants'=>[$target=>['account'=>$this->account,'pk_sha256'=>hash('sha256','pk_live_fixture'),'business_sha256'=>hash('sha256','Synthetic merchant')]]]);
            DB::table('ra_stripe_settings')->where('ra_shop_id',$target)->update(['mode'=>'live','publishable_key'=>'pk_live_fixture',
                'secret_key_encrypted'=>\Illuminate\Support\Facades\Crypt::encryptString('sk_live_fixture')]);
            DB::table('ra_payment_method_settings')->where('ra_shop_id',$target)->update(['mode'=>'live']);
        }
        $this->bind('pilot');
    }

    protected function tearDown(): void { $this->collectionScope(null); StorefrontTenant::reset(); parent::tearDown(); }

    private function bind(string $name): void { StorefrontTenant::reset(); StorefrontTenant::use($this->shops[$name][0], $this->shops[$name][1], $name==='pilot'?$this->host:null); $this->collectionScope($name==='pilot'?$this->host:null); }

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
        $this->assertSame(['payLater'=>true,'online'=>true,'methods'=>['card','apple_pay','google_pay','klarna']],$o['paymentOptions']['postal']);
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
        $this->refused(fn()=>$this->normal('postal',['repair_payment'=>'pay_later','repair_payment_method'=>'card']),'Choose an available');
        $r=$this->normal('postal',['repair_payment'=>'pay_later']);
        $this->assertSame('pending',$r['status']);$this->assertSame('due',$this->publicRequest($r['ref'])->payment_state);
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
        $sig=hash_hmac('sha256',\App\Support\RaFrontendSites::signatureBase($ts,$this->host,$method,$uri,'203.0.113.9'),'synthetic-only');
        return ['X-RA-Site'=>$this->host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.$this->host];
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
        $rows=[['collect','deposit',900],['collect','full',9000],['store','full',8000],['postal','full',9000],['home','full',8000]];
        return array_merge($rows,array_map(fn($r)=>$r+['merchant'=>20],$rows));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inlineRepairs')]
    public function test_signed_elements_repair(string $method,string $choice,int $due,int $merchant=3): void
    {
        $session=$merchant===3?'cs_test_inline1':'cs_live_fixture';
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
        if ($merchant!==3) {
            $res->assertJsonPath('payElements.host',$this->host);
            $params=$this->created[0][0];
            $this->assertSame(['card'],$params['allowed_payment_method_types']);
            $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
            $this->assertSame((string)$branch,$params['metadata']['ra_branch_id']);
            $this->assertSame($this->account,$params['metadata']['ra_account']);
            config(['ra_postcode.reviewed_merchants'=>[]]);
            $this->assertFalse($this->service()->available($shop));
            $this->assertFalse(app(\App\Services\RaInlineRepairCheckout::class)->canOffer($shop));
            config(['ra_postcode.collection_rollout_pairs'=>'']);
        }
        $row=$this->saved($res->json('ref'));
        $this->assertSame('awaiting_payment',$this->publicRequest($row->reference)->status);
        $this->assertSame('unknown',$this->service()->confirm($shop+1,$session,$row->reference));
        $this->assertSame('pending',$this->service()->confirm($shop,$session,$row->reference));
        Mail::assertNothingSent();
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_test';
        $uri='/shop-paid.php?ref='.$row->reference.'&session_id='.$session;
        $this->flushHeaders();
        $this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri)->assertOk()->assertSee('Payment received');
        $this->assertSame('pending',$this->publicRequest($row->reference)->status);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
    }

    public static function retailMerchants(): array { return [['merchant'=>3],['merchant'=>26],['merchant'=>39],['merchant'=>27]]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('retailMerchants')]
    public function test_signed_accessory_elements_verified_by_schedule_with_one_customer_and_one_admin_message(int $merchant): void
    {
        $session=$merchant===3?'cs_test_inline1':'cs_live_fixture';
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
        if ($merchant!==3) {
            $res->assertJsonPath('payElements.host',$this->host);
            $params=$this->created[0][0];
            $this->assertSame(['card'],$params['allowed_payment_method_types']);
            $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
            $this->assertSame((string)$branch,$params['metadata']['ra_branch_id']);
            $this->assertSame($this->account,$params['metadata']['ra_account']);
            config(['ra_postcode.reviewed_merchants'=>[]]);
            $this->assertFalse($this->service()->available($shop));
            $this->assertFalse(app(\App\Services\RaInlineRepairCheckout::class)->canOffer($shop));
            config(['ra_postcode.collection_rollout_pairs'=>'']);
        }
        $row=$this->saved($res->json('ref'));
        $this->assertStringNotContainsString('_secret_fixture',$row->details);
        $this->assertSame('pending',$this->service()->confirm($shop,$session,$row->reference));
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_test';
        $this->retrieved->amount_total=2401;
        $this->assertSame('unknown',$this->service()->confirm($shop,$session,$row->reference));
        $this->assertCount(0,$sent);
        $this->retrieved->amount_total=2400;
        if ($merchant!==3) {
            $this->retrieved->metadata->ra_branch_id='4';
            $this->assertSame('unknown',$this->service()->confirm($shop,$session,$row->reference));
            $this->retrieved->metadata->ra_branch_id=(string)$branch;
            $this->retrieved->payment_method_types=['card','klarna'];
            $this->assertSame('unknown',$this->service()->confirm($shop,$session,$row->reference));
            $this->retrieved->payment_method_types=['card'];
            DB::table('ra_frontend_sites')->where('host',$this->host)->delete();
            $this->account='acct_wrong';
            $this->assertSame(1,$this->service()->reconcileExpired()['unknown']);
            $this->account='acct_merchant'.$merchant;
            $this->assertCount(0,$sent);
        }
        $this->assertSame(1,$this->service()->reconcileExpired()['paid']);
        $this->assertSame('paid',$this->service()->confirm($shop,$session,$row->reference));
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

    public static function blockedMerchants(): array
    {
        return array_map(fn($case)=>['case'=>$case,'merchant'=>26],['merchant','wrong_host','rejected','timeout','klarna','missing_elements','wrong_total']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blockedMerchants')]
    public function test_additional_merchant_never_downgrades(string $case,int $merchant): void
    {
        if ($case==='merchant') $this->account='acct_merchant3';
        if ($case==='wrong_host') $this->host=self::CANDIDATES[39][0];
        $this->failure=$case;
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Sample Person','email'=>'sample@example.test',
            'phone'=>'07700900012','terms'=>true,'method'=>'store','model'=>'repair-'.$this->shops['pilot'][2],
            'service'=>'Screen','total'=>8000,'inline_elements'=>true,'repair_payment'=>'online',
            'visit'=>now('Europe/London')->addDay()->format('Y-m-d').' 09:00'];
        if ($case==='missing_elements') unset($input['inline_elements']);
        if ($case==='wrong_total') $input['total']=30;
        if ($case==='klarna') $input['repair_payment_method']='klarna';
        $res=$this->signedPost($input);
        $this->assertGreaterThanOrEqual(400,$res->status());
        $this->assertCount(in_array($case,['rejected','timeout'],true)?1:0,$this->created);
        $res->assertJsonMissingPath('payUrl')->assertJsonMissingPath('payElements');
        Mail::assertNothingSent();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('additionalSites')]
    public function test_additional_signed_page_and_method_claims(int $merchant): void
    {
        $branch=self::CANDIDATES[$merchant][1];
        config(['ra_quick_models.targets'=>$this->host.'='.$merchant.':'.$branch]);
        $shop=app(\App\Services\RaWebsiteHome::class);
        $repair=$shop->publicRepair($merchant);
        $this->assertSame(['card'],$repair['collectReturn']['paymentMethods']);
        $this->assertTrue($repair['inlineRepair']);
        $this->assertFalse($repair['retailPayment']['online']);
        $this->assertFalse($shop->publicPayments($merchant)['repair']['klarna']['enabled']);
        StorefrontTenant::reset();
        \App\Support\RaFrontendSites::forgetInstalled();
        $html=$this->withHeaders($this->signed('GET','/'))->get('https://pos-origin.phonelabsburnley.co.uk/')
            ->assertOk()->assertSee('function raInlineElementsMount(',false)
            ->assertSee(\App\Services\RaInlineRepairCheckout::SDK,false)->getContent();
        $this->assertSame(1,preg_match('/const marks = (.*);/',$html,$match));
        $marks=json_decode($match[1],true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(['visa','mastercard'],array_keys($marks));
        // Generic buy is enabled, but this signed site has no approved merchant.
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$merchant,'workflow'=>'buy','method'=>'card','allowed'=>1]);
        config(['ra_postcode.reviewed_merchants'=>[],'ra_postcode.collection_rollout_pairs'=>'']);
        $this->bind('pilot');
        $this->assertFalse(app(\App\Services\RaStorefrontOnlinePay::class)->available($merchant));
        $this->assertSame(['pay_at_store'],app(\App\Services\RaPaymentMethods::class)->eligible($merchant,'repair'));
        $this->assertFalse($this->service()->available($merchant));
        StorefrontTenant::reset();
        \App\Support\RaFrontendSites::forgetInstalled();
        $this->flushHeaders();
        $this->withHeaders($this->signed('GET','/'))->get('https://pos-origin.phonelabsburnley.co.uk/')
            ->assertOk()->assertSee('const marks = [];',false)->assertDontSee(\App\Services\RaInlineRepairCheckout::SDK,false);
        $this->assertSame([],$this->created);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('additionalSites')]
    public function test_signed_merchant_without_collection_pair_requires_payment_and_verified_klarna(int $merchant): void
    {
        config(['ra_postcode.collection_rollout_pairs'=>'',
            'ra_quick_models.targets'=>$this->host.'='.$merchant.':'.self::CANDIDATES[$merchant][1]]);
        $date=now('Europe/London')->addDay()->format('Y-m-d');
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Fixture Person','email'=>'fixture@example.test',
            'phone'=>'07700900012','terms'=>true,'method'=>'collect','model'=>'repair-'.$this->shops['pilot'][2],
            'service'=>'Screen','total'=>9000,'inline_elements'=>true,'hosted_klarna'=>true,
            'visit'=>$date,'collection_window'=>'morning','fulfilment'=>['mode'=>'collect_return'],
            'address'=>['house'=>'4','street'=>'Sample Street','town'=>'Sampleton','postcode'=>'BB11 1AA']];
        $this->signedPost($input)->assertStatus(422);
        $input['collection_payment']='deposit';
        $this->signedPost($input)->assertStatus(422);
        $this->assertCount(0,$this->created);
        $this->klarnaCapability='active';
        DB::table('ra_payment_method_settings')->where('ra_shop_id',$merchant)->where('method','card')->update(['enabled'=>false]);
        $noKlarna=$input; unset($noKlarna['hosted_klarna']);
        $this->signedPost($noKlarna)->assertStatus(422);
        $this->assertCount(0,$this->created);
        $this->signedPost($input)->assertOk()->assertJsonPath('paymentRequired',true)->assertJsonMissingPath('payElements');
        $params=$this->created[0][0];
        $this->assertSame(['klarna'],$params['allowed_payment_method_types']);
        $this->assertSame(900,$params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
        $this->assertSame($this->host,parse_url($params['success_url'],PHP_URL_HOST));
        $this->assertSame('klarna',$params['metadata']['ra_tender']);
        Mail::assertNothingSent();
        $this->retrieved->status='complete';
        $this->retrieved->payment_status='paid';
        $this->retrieved->payment_intent='pi_synthetic';
        $this->assertSame(1,$this->service()->reconcileExpired()['paid']);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('additionalSites')]
    public function test_counter_only_requires_explicit_permission_and_collection_pair_is_insufficient(int $merchant): void
    {
        $targets=config('ra_quick_models.targets');
        config(['ra_quick_models.targets'=>'']);
        $this->assertFalse(\App\Services\RaTestwebPaymentReview::signed($merchant));
        $this->assertFalse($this->service()->available($merchant));
        config(['ra_quick_models.targets'=>$targets,'ra_postcode.reviewed_merchants'=>[]]);
        DB::table('ra_payment_method_settings')->where('ra_shop_id',$merchant)->where('method','pay_at_store')->update(['enabled'=>0]);
        $this->assertFalse($this->service()->normalOptions($merchant)['store']['payAtStore']);
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Fixture Buyer','email'=>'buyer@example.test',
            'phone'=>'07700900012','terms'=>true,'method'=>'store','model'=>'repair-'.$this->shops['pilot'][2],
            'service'=>'Screen','total'=>8000,'visit'=>now('Europe/London')->addDay()->format('Y-m-d').' 09:00'];
        $this->signedPost($input)->assertStatus(422);
        $this->signedPost($input+['repair_payment'=>'pay_at_store'])->assertStatus(422);
        $this->assertSame([],$this->created);
        DB::table('ra_payment_method_settings')->where('ra_shop_id',$merchant)->where('method','pay_at_store')->update(['enabled'=>1]);
        $this->signedPost($input+['repair_payment'=>'pay_at_store'])->assertOk()->assertJsonPath('status','pending');
        $this->assertSame([],$this->created);
    }

    public function test_pending_phonelabs_storefront_session_prevents_live_rotation(): void
    {
        $this->signedPost($this->liveFixture())->assertOk()->assertJsonPath('status','awaiting_payment');
        $this->collectionScope(null);
        StorefrontTenant::reset();
        $this->flushHeaders();
        $user=\App\Models\User::create(['name'=>'Fixture Owner','email'=>'fixture-owner@example.test',
            'password'=>'test-only-password','ra_shop_id'=>3,'ra_role'=>'owner','ra_status'=>'active']);
        $this->actingAs($user)->post('https://pos.example.test/pos/settings/stripe',['publishable_key'=>'pk_live_changed',
            'secret_key'=>'sk_live_changed'])->assertStatus(409);
        $this->assertSame('pk_live_fixture',DB::table('ra_stripe_settings')->where('ra_shop_id',3)->value('publishable_key'));
    }

    public static function selfServiceShops(): array { return [['merchant'=>20],['merchant'=>39],['merchant'=>27]]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('selfServiceShops')]
    public function test_owner_review_reaches_signed_checkout_without_manual_account_pin(int $merchant): void
    {
        $this->collectionScope(null);
        StorefrontTenant::reset();
        config(['ra_postcode.reviewed_merchants'=>[],'ra_postcode.collection_rollout_pairs'=>'',
            'ra_quick_models.targets'=>$this->host.'='.$merchant.':'.self::CANDIDATES[$merchant][1]]);
        $user=\App\Models\User::create(['name'=>'Fixture Owner','email'=>'fixture-owner@example.test',
            'password'=>'test-only-password','ra_shop_id'=>$merchant,'ra_role'=>'owner','ra_status'=>'active']);
        $this->actingAs($user)->post('/pos/stripe-settings/testweb',['step'=>'review'])->assertSessionHasNoErrors();
        $review=session('stripe.review.'.$merchant.'.'.$user->id);
        $this->assertTrue($review['allowed']);
        $this->post('/pos/stripe-settings/testweb',['step'=>'confirm','ownership'=>1,'nonce'=>$review['nonce'],
            'account_id'=>$this->account,'dashboard_pk'=>'pk_live_fixture','current_password'=>'test-only-password'])
            ->assertSessionHasNoErrors();
        $this->assertSame([],$this->created);
        auth()->logout();
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Fixture Buyer','email'=>'buyer@example.test',
            'phone'=>'07700900012','terms'=>true,'method'=>'store','model'=>'repair-'.$this->shops['pilot'][2],
            'service'=>'Screen','total'=>8000,'inline_elements'=>true,'repair_payment'=>'online',
            'visit'=>now('Europe/London')->addDay()->format('Y-m-d').' 09:00'];
        $this->signedPost($input)->assertOk()->assertJsonPath('payElements.duePence',8000)
            ->assertJsonPath('payElements.host',$this->host)->assertJsonPath('status','awaiting_payment');
        $this->assertSame($this->account,$this->created[0][0]['metadata']['ra_account']);
        Mail::assertNothingSent();
        $this->retrieved->status='complete';
        $this->retrieved->payment_status='paid';
        $this->retrieved->payment_intent='pi_synthetic';
        $this->assertSame(1,$this->service()->reconcileExpired()['paid']);
        $this->assertSame(0,$this->service()->reconcileExpired()['paid']);
    }

    /** A shop that has never opened its payment settings or saved a Stripe key still takes store bookings and orders. */
    #[\PHPUnit\Framework\Attributes\DataProvider('additionalSites')]
    public function test_new_shop_without_stripe_keys_takes_store_repairs_and_store_orders(int $merchant): void
    {
        config(['ra_postcode.reviewed_merchants'=>[]]);
        foreach (['ra_stripe_settings','ra_payment_method_settings','ra_workflow_payment_methods'] as $table) DB::table($table)->where('ra_shop_id',$merchant)->delete();
        $repair=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Fixture Buyer','email'=>'buyer@example.test',
            'phone'=>'07700900012','terms'=>true,'method'=>'store','model'=>'repair-'.$this->shops['pilot'][2],
            'service'=>'Screen','total'=>8000,'visit'=>now('Europe/London')->addDay()->format('Y-m-d').' 09:00'];
        $this->signedPost($repair)->assertOk()->assertJsonPath('status','pending');
        $product=$this->accessory();
        $buy=['key'=>(string)Str::uuid(),'type'=>'buy','name'=>'Fixture Buyer','email'=>'buyer@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>'store','items'=>[['id'=>'stock-'.$product,'qty'=>1,'price'=>1200]],'total'=>1200,'retail_payment'=>'pay_at_store'];
        $this->signedPost($buy)->assertOk()->assertJsonPath('status','pending')->assertJsonMissingPath('payUrl');
        $this->assertSame([],$this->created);
    }

    /** Pay at Store also covers postal and at-home repairs, unless the shop switched it off. Collect My Device is never included. */
    #[\PHPUnit\Framework\Attributes\DataProvider('additionalSites')]
    public function test_postal_and_home_repairs_can_be_paid_to_the_shop_without_stripe_keys(int $merchant): void
    {
        config(['ra_postcode.reviewed_merchants'=>[]]);
        app(RaServiceQuote::class)->saveMethods($merchant,['repair'=>['in_store'=>['enabled'=>1],'postal'=>['enabled'=>1,'charge_enabled'=>1],'collection'=>['enabled'=>1,'charge_enabled'=>1],'on_site'=>['enabled'=>1]]]);
        app(RaServiceQuote::class)->saveBands($merchant,'fix_at_my_address',[['min'=>0,'max'=>5,'price'=>'0']]);
        foreach (['ra_stripe_settings','ra_payment_method_settings','ra_workflow_payment_methods'] as $table) DB::table($table)->where('ra_shop_id',$merchant)->delete();
        $send=fn(string $method,array $over=[])=>$this->signedPost(array_replace(['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Fixture Buyer','email'=>'buyer@example.test',
            'phone'=>'07700900012','terms'=>true,'method'=>$method,'model'=>'repair-'.$this->shops['pilot'][2],'service'=>'Screen','total'=>$method==='home'?8000:9000,
            'fulfilment'=>['mode'=>['postal'=>'postal','home'=>'at_home','collect'=>'collect_return'][$method]]+($method==='postal'?['serviceKey'=>'standard']:[]),
            'address'=>['house'=>'4','street'=>'Sample Street','town'=>'Sampleton','postcode'=>'BB11 1AA'],'repair_payment'=>'pay_later'],$over));
        foreach (['postal','home'] as $method) {
            $ref=$send($method)->assertOk()->assertJsonPath('status','pending')->assertJsonMissingPath('payUrl')->json('ref');
            $this->assertSame('due',$this->publicRequest($ref)->payment_state);
            $this->assertStringContainsString('Payment to be arranged with shop.',$this->publicRequest($ref)->issue);
        }
        $send('postal',['repair_payment'=>'pay_at_store'])->assertUnprocessable();
        $send('collect',['visit'=>now('Europe/London')->addDay()->format('Y-m-d'),'collection_window'=>'morning'])->assertUnprocessable();
        // The shop switches Pay at Store off for repairs.
        DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>$merchant,'mode'=>'live','method'=>'pay_at_store','enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$merchant,'workflow'=>'repair','method'=>'pay_at_store','allowed'=>0,'created_at'=>now(),'updated_at'=>now()]);
        foreach (['postal','home'] as $method) $send($method)->assertUnprocessable();
        $this->assertSame(2,DB::table('ra_storefront_requests')->count());
        $this->assertSame([],$this->created);
    }

    private function accessory(int $stock=20): int
    {
        [$shop,$branch]=$this->shops['pilot'];
        $now=['created_at'=>now(),'updated_at'=>now()];
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => 'CASE-1', 'name' => 'Sample case', 'price_pence' => 1200, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => true] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $product, 'category_id' => $cat, 'channel' => 'accessories'] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => $stock] + $now);
        return $product;
    }

    private function guest(): void { $this->withCredentials()->withCookie('__Host-repair_access_storefront',session()->getId()); }

    public function test_switching_between_klarna_and_card_releases_the_unpaid_hold_and_starts_again(): void
    {
        $this->klarnaCapability='active';
        $card=$this->liveFixture();
        $first=$this->signedPost($card+['hosted_klarna'=>true])->assertOk()->json('ref');
        $this->guest();
        // Same details and key, Card instead of Klarna: the open Klarna session is closed at Stripe first.
        $this->signedPost($card)->assertOk()->assertExactJson(['restart'=>true]);
        $this->assertSame(['cs_live_fixture'],$this->expired);
        $this->assertSame('cancelled',$this->saved($first)->status);
        $this->assertSame('cancelled',$this->publicRequest($first)->status);
        // The time slot holds one booking, so this only works because the first hold was released.
        $second=$this->signedPost(['key'=>(string)Str::uuid()]+$card)->assertOk()->assertJsonPath('payElements.duePence',900)->json('ref');
        $this->assertNotSame($first,$second);
        Mail::assertNothingSent();
    }

    public function test_changed_amount_releases_the_previous_hold_and_an_expired_one_restarts(): void
    {
        $input=$this->liveFixture();
        $first=$this->signedPost($input)->assertOk()->json('ref');
        $this->guest();
        $full=['key'=>(string)Str::uuid(),'previous_key'=>$input['key'],'collection_payment'=>'full']+$input;
        $second=$this->signedPost($full)->assertOk()->assertJsonPath('payElements.duePence',9000)->json('ref');
        $this->assertSame('cancelled',$this->saved($first)->status);
        $this->retrieved->status='expired';
        $this->assertSame(1,$this->service()->reconcileExpired()['expired']);
        $this->assertSame('cancelled',$this->saved($second)->status);
        $this->signedPost($full)->assertOk()->assertExactJson(['restart'=>true]);
        $this->signedPost(['key'=>(string)Str::uuid()]+$full)->assertOk()->assertJsonPath('payElements.duePence',9000);
    }

    public function test_a_hold_already_paid_is_never_released_or_charged_twice(): void
    {
        $this->klarnaCapability='active';
        $input=$this->liveFixture();
        $ref=$this->signedPost($input+['hosted_klarna'=>true])->assertOk()->json('ref');
        $this->guest();
        $this->retrieved->status='complete';$this->retrieved->payment_status='unpaid';
        $this->signedPost($input)->assertStatus(422)->assertJsonPath('error','A payment you started is still being checked. Please wait a minute and try again. Do not pay twice.');
        $this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_fixture';
        $this->signedPost($input)->assertOk()->assertExactJson(['paidRef'=>$ref]);
        $this->assertSame('paid',$this->service()::snapshot($this->saved($ref))['status']);
        $this->assertCount(1,$this->created);
        // Once it is a finished booking, the next different booking in the same tab goes ahead.
        $next=['key'=>(string)Str::uuid(),'previous_key'=>$input['key'],'visit'=>now('Europe/London')->addDays(2)->format('Y-m-d')]+$input;
        $this->signedPost($next)->assertOk()->assertJsonPath('status','awaiting_payment');
        $this->assertSame('pending',$this->saved($ref)->status);
    }

    public function test_choosing_pay_at_store_after_opening_card_frees_the_last_item(): void
    {
        $merchant=$this->shops['pilot'][0];
        $input=$this->liveFixture();
        $product=$this->accessory(1);
        foreach (['card','pay_at_store'] as $m) DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$merchant,'workflow'=>'buy','method'=>$m,'allowed'=>1]);
        $buy=['key'=>(string)Str::uuid(),'type'=>'buy','name'=>'Fixture Buyer','email'=>'buyer@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>'store','items'=>[['id'=>'stock-'.$product,'qty'=>1,'price'=>1200]],'total'=>1200,'retail_payment'=>'online','inline_elements'=>true];
        $this->signedPost($buy)->assertOk()->assertJsonPath('payElements.duePence',1200);
        $this->guest();
        $counter=['key'=>(string)Str::uuid(),'previous_key'=>$buy['key'],'retail_payment'=>'pay_at_store']+$buy; unset($counter['inline_elements']);
        $this->signedPost($counter)->assertOk()->assertJsonPath('status','pending')->assertJsonMissingPath('payElements');
        $this->assertSame(0,(int)StorefrontRequests::stock($product,...$this->shops['pilot'])->value('quantity'));
    }

    public function test_klarna_page_is_opened_for_the_uk_whatever_the_browser_language(): void
    {
        $this->klarnaCapability='active';
        $this->signedPost($this->liveFixture()+['hosted_klarna'=>true])->assertOk();
        $this->assertSame('en-GB',$this->created[0][0]['locale']);
        $this->assertSame('required',$this->created[0][0]['billing_address_collection']);
    }

    public function test_confirmation_page_says_what_was_paid_and_only_claims_an_accepted_email(): void
    {
        $ref=$this->signedPost($this->liveFixture())->assertOk()->json('ref');
        $get=function(string $suffix='') use ($ref) {
            StorefrontTenant::reset();$this->flushHeaders();$uri='/shop-paid.php?ref='.$ref.$suffix;
            return $this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri)->assertOk();
        };
        $get('&cancelled=1')->assertSee('Payment not completed')->assertSee($ref)->assertSee('Check status')->assertSee('Return to homepage')->assertDontSee('Payment received')->assertDontSee('emailed');
        $this->retrieved->status='complete';$this->retrieved->payment_status='paid';$this->retrieved->payment_intent='pi_fixture';
        // Works without session_id too: the saved payment is the one that is checked.
        $page=$get()->assertSee('Payment received')->assertSee('Main')->assertSee('£9.00')->assertSee('£81.00')->assertSee('Part paid')->assertSee('Check status')->assertSee('Return to homepage');
        DB::table('ra_storefront_requests')->where('reference',$ref)->update(['email_state'=>'failed']);
        $get()->assertDontSee('Your confirmation was sent')->assertSee('Keep your reference');
        DB::table('ra_storefront_requests')->where('reference',$ref)->update(['email_state'=>'accepted']);
        $get()->assertSee('Your confirmation was sent to your email address.')->assertDontSee('fixture@example.test');
    }

    public static function additionalSites(): array
    {
        return [['merchant'=>20],['merchant'=>26],['merchant'=>39],['merchant'=>27]];
    }
}
