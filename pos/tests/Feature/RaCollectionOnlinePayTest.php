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
class RaCollectionOnlinePayTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;

    private array $shops = [];
    private array $created=[];
    private bool $rejectExplicit=false;
    private ?\Stripe\Checkout\Session $retrieved=null;
    private const HOST='testweb.collection-pilot.example';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['lookup.xyzmart.shop/*' => fn ($r) => Http::response(['status' => 'ok', 'source' => 'local_index', 'postcode' => 'BB11 1AA', 'manual_entry' => true,
            'addresses' => [['line1' => '4 Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA', 'label' => 'x'], ['line1'=>'Sample House','town'=>'','postcode'=>'BB11 1AA','label'=>'Sample House, BB11 1AA']],
            'postcode_location' => ['latitude' => 53.8458, 'longitude' => -2.24332, 'source' => 'ONSPD_NOV_2026_GB', 'approximate' => true]])]);
        config(['ra_website_home.enabled' => true, 'ra_website_home.repair_modes_enabled' => true]);
        $this->travelTo(now('Europe/London')->next('Monday')->setTime(8, 0)->utc());
        foreach (['pilot', 'other'] as $name) {
            $shop = RaShop::query()->forceCreate(['id'=>$name==='pilot'?3:4,'name' => ucfirst($name), 'slug' => $name, 'contact_email' => "$name@example.test", 'status' => 'approved']);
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
            if($this->rejectExplicit && isset($params['payment_method_types'])) throw \Stripe\Exception\InvalidRequestException::factory('Unsupported payment methods',400,null,null,null,null,'payment_method_types');
            return \Stripe\Checkout\Session::constructFrom(['id'=>'cs_test_pickup'.count($this->created),'object'=>'checkout.session','status'=>'open','payment_status'=>'unpaid','url'=>'https://checkout.stripe.com/c/pay/cs_test_pickup'.count($this->created)]);
        });
        $sessions->shouldReceive('retrieve')->andReturnUsing(fn()=>$this->retrieved);
        $client=\Mockery::mock(\Stripe\StripeClient::class);$client->checkout=(object)['sessions'=>$sessions];
        $this->partialMock(\App\Services\RaStripePaymentService::class,fn($m)=>$m->shouldReceive('clientForShop')->andReturn($client));
        $this->bind('pilot');
    }

    protected function tearDown(): void { $this->collectionScope(null); StorefrontTenant::reset(); parent::tearDown(); }

    private function bind(string $name): void { $this->collectionScope($name==='pilot'?self::HOST:null); StorefrontTenant::reset(); StorefrontTenant::use($this->shops[$name][0], $this->shops[$name][1], $name==='pilot'?self::HOST:null); }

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

    public function test_listed_collection_accepts_named_building_without_street_or_town_and_rejects_tampering(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $data=['visit'=>$day,'collection_window'=>'morning','collection_payment'=>'deposit'];
        $addr=['house'=>'','street'=>'Sample House','town'=>'','postcode'=>'BB11 1AA','listed'=>true];
        $wrong=array_replace($addr,['street'=>'Fictitious House']);
        $this->refused(fn()=>$this->book('collect','pilot',$data+['address'=>$wrong]),'Choose a listed');
        $r=$this->book('collect','pilot',$data+['address'=>$addr]);
        $this->assertSame('awaiting_payment',$r['status']);
        $saved=json_decode($this->saved($r['ref'])->details,true)['repair_fulfilment']['address'];
        $this->assertSame('Sample House',$saved['street']);
        $this->assertSame('',$saved['house']);
        $this->assertSame('',$saved['town']);
        Mail::assertNothingSent();
    }

    public function test_mandatory_collection_rejects_missing_payment_and_unavailable_provider(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $this->assertTrue(\App\Services\RaCollectionOnlinePay::required($this->shops['pilot'][0]));
        $this->assertTrue($this->service()->available($this->shops['pilot'][0]));
        $this->refused(fn()=>$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning']),'collection payment');
        $this->refused(fn()=>$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'store']),'collection payment');
        config(['ra_stripe.website_checkout'=>false]);
        $this->refused(fn()=>$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'deposit']),'Online payment is not available');
        $this->assertSame(0,DB::table('ra_public_repair_requests')->count());
        $this->assertSame([], $this->created);
    }

    public function test_deposit_only_trusted_paid_session_finalizes_and_capacity_is_held(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        DB::table('ra_branch_hours')->where('ra_branch_id',$this->shops['pilot'][1])->update(['closes'=>'10:00']);
        $key=(string)Str::uuid();$data=['key'=>$key,'email'=>'test@example.test','visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'deposit'];
        $r=$this->book('collect','pilot',$data);$row=$this->saved($r['ref']);$ref=$row->reference;
        $this->assertSame('awaiting_payment',$r['status']);
        $this->assertSame('awaiting_payment',$this->publicRequest($ref)->status);
        $this->assertSame('pending',$row->email_state);
        Mail::assertNothingSent();
        $this->assertSame(900,json_decode($row->details,true)['collection_payment']['amount_pence']);
        $this->refused(fn()=>$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'deposit']),'no longer available');
        $same=$this->book('collect','pilot',$data);
        $this->assertSame($ref,$same['ref']);
        $this->assertSame(1,DB::table('ra_public_repair_requests')->count());
        $url=$this->service()->start($row->ra_shop_id,$ref);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_pickup1',$url);
        $this->assertSame(900,$this->created[0][0]['line_items'][0]['price_data']['unit_amount']);
        $this->assertArrayNotHasKey('payment_method_types',$this->created[0][0]);
        $this->assertStringEndsWith('-dynamic',$this->created[0][1]['idempotency_key']);
        $this->assertStringContainsString('https://'.self::HOST,$this->created[0][0]['success_url']);
        $this->retrieved=$this->providerSession($row,'deposit',900,'open','unpaid');
        $this->assertSame($url,$this->service()->start($row->ra_shop_id,$ref));
        $this->assertCount(1,$this->created);
        $this->assertSame('pending',$this->service()->confirm($row->ra_shop_id,'cs_test_pickup1',$ref,'test'));
        $this->retrieved=$this->providerSession($row,'deposit',901);
        $this->assertSame('unknown',$this->service()->confirm($row->ra_shop_id,'cs_test_pickup1',$ref,'test'));
        $this->assertSame('awaiting_payment',$this->publicRequest($ref)->status);
        $this->retrieved=$this->providerSession($row,'deposit');
        $this->assertSame('unknown',$this->service()->confirm($this->shops['other'][0],'cs_test_pickup1',$ref,'test'));
        $this->assertSame(['paid'=>1,'expired'=>0,'unknown'=>0],$this->service()->reconcileExpired());
        $this->assertSame('paid',$this->service()->confirm($row->ra_shop_id,'cs_test_pickup1',$ref,'test'));
        $this->assertSame('pending',$this->publicRequest($ref)->status);
        $this->assertSame('part_paid',$this->publicRequest($ref)->payment_state);
        $this->assertSame(1,DB::table('ra_audit_logs')->where('ra_shop_id',$row->ra_shop_id)->where('action','collection.payment_verified')->count());
        $this->assertSame(900,json_decode($this->saved($ref)->details,true)['collection_payment']['paid_pence']);
    }

    public function test_checkout_uses_saved_merchant_method_configuration_without_explicit_types(): void
    {
        $this->mock(\App\Services\RaWebsiteWallets::class,fn($m)=>$m->shouldReceive('configFor')->andReturn('pmc_synthetic'));
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $r=$this->book('collect','pilot',['visit'=>$day,'collection_window'=>'morning','collection_payment'=>'full']);
        $row=$this->saved($r['ref']);
        $this->assertNotNull($this->service()->start($row->ra_shop_id,$row->reference));
        $this->assertSame('pmc_synthetic',$this->created[0][0]['payment_method_configuration']);
        $this->assertArrayNotHasKey('payment_method_types',$this->created[0][0]);
    }

    public function test_definitive_legacy_rejection_retries_with_pinned_dynamic_configuration(): void
    {
        $this->mock(\App\Services\RaWebsiteWallets::class,fn($m)=>$m->shouldReceive('configFor')->andReturn('pmc_synthetic'));
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $r=$this->book('collect','pilot',['visit'=>$day,'collection_window'=>'morning','collection_payment'=>'full']);
        $row=$this->saved($r['ref']); $d=json_decode($row->details,true);
        $d['collection_payment']['expires_at']=now()->addMinutes(45)->timestamp;
        $d['collection_payment']['payment_types']=['card','klarna'];
        DB::table('ra_storefront_requests')->where('id',$row->id)->update(['details'=>json_encode($d)]);
        $this->rejectExplicit=true;
        $this->assertNotNull($this->service()->start($row->ra_shop_id,$row->reference));
        $this->assertCount(2,$this->created);
        $this->assertSame(['card','klarna'],$this->created[0][0]['payment_method_types']);
        $this->assertArrayNotHasKey('payment_method_types',$this->created[1][0]);
        $this->assertSame('pmc_synthetic',$this->created[1][0]['payment_method_configuration']);
        $this->assertStringEndsWith('-dynamic',$this->created[1][1]['idempotency_key']);
        $this->assertSame('awaiting_payment',$this->publicRequest($row->reference)->status);
    }

    public function test_full_payment_and_provider_verified_expiry_releases_capacity(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $r=$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'full']);
        $row=$this->saved($r['ref']);
        $this->assertSame(9000,json_decode($row->details,true)['collection_payment']['amount_pence']);
        $this->service()->start($row->ra_shop_id,$row->reference);
        $this->assertSame(9000,$this->created[0][0]['line_items'][0]['price_data']['unit_amount']);
        $this->retrieved=$this->providerSession($row,'full',9000,'expired','unpaid');
        $this->assertSame('expired',$this->service()->confirm($row->ra_shop_id,'cs_test_pickup1',$row->reference,'test'));
        $this->assertSame('cancelled',$this->publicRequest($row->reference)->status);
        $again=$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'full']);
        $this->assertNotSame($row->reference,$again['ref']);
        $this->assertSame('awaiting_payment',$again['status']);
    }

    public function test_postal_and_other_shops_unaffected(): void
    {
        $r=$this->book('postal');
        $this->assertSame('pending',$r['status']);
        $this->assertArrayNotHasKey('collection_payment',json_decode($this->saved($r['ref'])->details,true));
        $this->bind('other');
        Http::fake(['api.postcodes.io/*'=>Http::response(['status'=>200,'result'=>['postcode'=>'BB11 1AA','latitude'=>53.8458,'longitude'=>-2.24332]])]);
        $r=$this->book('collect','other');
        $this->assertSame('pending',$r['status']);
        $this->assertSame([], $this->created);
        $this->assertSame(1900,\App\Services\RaCollectionOnlinePay::amount(18999,'deposit'));
        $this->assertSame(2000,\App\Services\RaCollectionOnlinePay::amount(19999,'deposit'));
    }

    public function test_no_unsaved_checkout_holds_slot_forever(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $r=$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'deposit']);
        $row=$this->saved($r['ref']);
        DB::table('ra_storefront_requests')->where('id',$row->id)->update(['created_at'=>now()->subMinutes(60)]);
        $this->assertSame(['paid'=>0,'expired'=>1,'unknown'=>0],$this->service()->reconcileExpired());
        $this->assertSame('cancelled',$this->publicRequest($row->reference)->status);
        $this->assertSame('expired',json_decode($this->saved($row->reference)->details,true)['collection_payment']['status']);
        $this->assertSame([], $this->created);
    }
    public function test_full_payment_is_verified_and_lookalike_metadata_cannot_settle(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $r=$this->book('collect','pilot',['visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'full']);
        $row=$this->saved($r['ref']);$ref=$row->reference;
        $this->service()->start($row->ra_shop_id,$ref);
        $this->retrieved=$this->providerSession($row,'full',9000,'complete','paid',['client_reference_id'=>'collection-999999']);
        $this->assertSame('unknown',$this->service()->confirm($row->ra_shop_id,'cs_test_pickup1',$ref,'test'));
        $this->assertSame('awaiting_payment',$this->publicRequest($ref)->status);
        $this->retrieved=$this->providerSession($row,'full',9000);
        $this->assertSame('paid',$this->service()->confirm($row->ra_shop_id,'cs_test_pickup1',$ref,'test'));
        $this->assertSame('paid',$this->publicRequest($ref)->payment_state);
        $this->assertSame(9000,json_decode($this->saved($ref)->details,true)['collection_payment']['paid_pence']);
        $this->assertStringContainsString('estimated balance £0.00',$this->publicRequest($ref)->issue);
    }

    private function signed(string $method,string $uri): array
    {
        $ts=(string)time();
        $sig=hash_hmac('sha256',\App\Support\RaFrontendSites::signatureBase($ts,self::HOST,$method,$uri,'203.0.113.9'),'synthetic-only');
        return ['X-RA-Site'=>self::HOST,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.self::HOST];
    }
    public function test_signed_storefront_checkout_and_paid_return(): void
    {
        $day=now('Europe/London')->addDay()->format('Y-m-d');
        $input=['key'=>(string)Str::uuid(),'type'=>'repair','name'=>'Sample Person','email'=>'signed@example.test','phone'=>'07700900012','terms'=>true,
            'method'=>'collect','model'=>'repair-'.$this->shops['pilot'][2],'service'=>'Screen','total'=>9000,'fulfilment'=>['mode'=>'collect_return'],
            'address'=>['house'=>'4','street'=>'Sample Street','town'=>'Sampleton','postcode'=>'BB11 1AA'],'visit'=>"$day",'collection_window'=>'morning','collection_payment'=>'deposit'];
        $this->collectionScope(null); StorefrontTenant::reset();
        \App\Support\RaFrontendSites::forgetInstalled();
        $res=$this->withHeaders($this->signed('POST','/shop-request.php'))->postJson('https://pos-origin.phonelabsburnley.co.uk/shop-request.php',$input);
        $res->assertOk()->assertJsonPath('payUrl','https://checkout.stripe.com/c/pay/cs_test_pickup1')->assertJsonPath('status','awaiting_payment');
        $row=$this->saved($res->json('ref'));
        $this->retrieved=$this->providerSession($row,'deposit');
        $uri='/shop-paid.php?ref='.$row->reference.'&session_id=cs_test_pickup1';
        $this->flushHeaders();
        $ret=$this->withHeaders($this->signed('GET',$uri))->get('https://pos-origin.phonelabsburnley.co.uk'.$uri);
        $ret->assertOk()->assertSee('Payment received')->assertSee('£9.00')->assertSee('£81.00')->assertSee('requested, not confirmed');
        $this->assertSame('pending',$this->publicRequest($row->reference)->status);
    }
}
