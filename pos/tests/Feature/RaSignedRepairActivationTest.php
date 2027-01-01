<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaCollectionWindows;
use App\Services\RaLocalPostcodeLookup;
use App\Services\RaQuickModels;
use App\Services\RaServiceQuote;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class RaSignedRepairActivationTest extends TestCase
{
    use RefreshDatabase;
    private const SECRET='synthetic-only-repair-activation';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_quick_models.checkout_sites'=>\App\Services\RaQuickModels::VERIFIED]);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['https://lookup.xyzmart.shop/*'=>function ($r) {
            parse_str(parse_url($r->url(),PHP_URL_QUERY)??'',$q);
            $pc=RaLocalPostcodeLookup::format($q['postcode']??'');
            $unknown=$pc==='BT99 9ZZ';
            // Synthetic points at exact straight-line distance boundaries. No real geodata.
            $miles=['BB11 1AB'=>2.99,'BB11 1AD'=>3.00,'BB11 1AE'=>4.99,'BB11 1AF'=>5.00,
                'BB11 1AG'=>6.99,'BB11 1AH'=>7.00,'BB11 1AJ'=>9.99,'BB11 1AL'=>10.00,'BB11 1AN'=>10.01,
                'BB11 1AP'=>2.996,'BB11 1AQ'=>3.004,'BB11 1AR'=>4.996,'BB11 1AS'=>5.004,
                'BB11 1AT'=>6.996,'BB11 1AU'=>7.004,'BB11 1AW'=>9.996,'BB11 1AX'=>10.004,'BB11 1AY'=>9.999999][$pc]??null;
            $latitude=$miles!==null?53.789+rad2deg($miles/3958.8):($pc==='M1 1AE'?53.483487:53.789);
            return Http::response(['status'=>$unknown?'no_matches':'ok','source'=>'local_index','postcode'=>$pc,
                'postcode_location'=>$unknown?null:['latitude'=>$latitude,'longitude'=>-2.24,'source'=>'ONSPD_NOV_2026_GB','approximate'=>true],
                'postcode_unverified'=>$unknown,'manual_entry'=>true,'addresses'=>$unknown?[]:[['line1'=>'Fixture Building','town'=>'Sampleton','postcode'=>$pc]]],200);
        }]);
        $seen=[];
        foreach(RaQuickModels::VERIFIED as $host=>[$shop,$branch]) {
            if(!isset($seen[$shop])) {
                RaShop::query()->forceCreate(['id'=>$shop,'name'=>'Fixture '.$shop,'slug'=>'fixture-'.$shop,'contact_email'=>'shop-'.$shop.'@example.test','status'=>'approved']);
                RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$shop,'name'=>'Main','is_active'=>true,'latitude'=>53.789,'longitude'=>-2.24]);
                $seen[$shop]=true;
            }
            foreach([$host,substr($host,8)] as $name) DB::table('ra_frontend_sites')->insert(['host'=>$name,'slug'=>str_replace('.','-',$name),'ra_shop_id'=>$shop,
                'default_branch_id'=>in_array($host,['testweb.ifixrepairs.co.uk','testweb.5gconnect.co.uk'],true)?null:$branch,
                'secret'=>Crypt::encryptString(self::SECRET),'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        }
        config(['ra_website_home.repair_modes_enabled'=>true,'ra_quick_models.phonelabs'=>false,
            'ra_quick_models.targets'=>implode(',',array_map(fn($h,$v)=>$h.'='.implode(':',$v),array_keys(RaQuickModels::VERIFIED),RaQuickModels::VERIFIED)),
            'ra_postcode.local_enabled'=>true,'ra_postcode.local_shops'=>RaLocalPostcodeLookup::TESTWEB_BATCH,
            'ra_postcode.collection_windows_enabled'=>true,'ra_postcode.collection_payment_enabled'=>false,
            'ra_postcode.collection_rollout_pairs'=>'','ra_postcode.collection_payment_shop'=>0,'ra_postcode.collection_payment_host'=>'',
            'ra_postcode.dataset_epoch'=>'fixture-activation']);
        RaFrontendSites::forgetInstalled();
    }

    protected function tearDown():void { StorefrontTenant::reset();parent::tearDown(); }

    private function signed(string $host,string $uri,array $body=[]): \Illuminate\Testing\TestResponse
    {
        StorefrontTenant::reset(); $this->flushHeaders();
        $ts=(string)time();$method=$body?'POST':'GET';
        $sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,$method,$uri,'203.0.113.9'),self::SECRET);
        $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.$host]);
        $url='https://pos-origin.phonelabsburnley.co.uk'.$uri;
        return $body?$this->postJson($url,$body):$this->get($url);
    }

    private function saveModes(int $shop, array $on,array $free=[]):void
    {
        $m=[];foreach($on as $k) $m[$k]=['enabled'=>true,'charge_enabled'=>!in_array($k,$free,true)];
        app(RaServiceQuote::class)->saveMethods($shop,['repair'=>$m]);
    }

    public function test_mobile_booth_empty_store_then_each_remote_service_and_rollback(): void
    {
        $h='testweb.mobileboothsheffield.co.uk';
        $catalogue=fn()=>$this->signed($h,'/shop-catalogue.php')->assertOk();
        $prefix='shop.websiteFulfilment.repair.';
        $modes=['postal'=>'postal','collection'=>'collectReturn','on_site'=>'atHome'];
        config(['ra_stripe.mode'=>'live','ra_quick_models.checkout_sites'=>[]]);
        $this->signed($h,'/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
        $catalogue()->assertJsonPath('shop.websiteFulfilment.repair',null);
        config(['ra_quick_models.checkout_sites'=>[$h=>[27,30]]]);
        $this->signed($h,'/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
        config(['ra_quick_models.checkout_sites'=>[$h=>[27,31]]]);
        $this->signed($h,'/')->assertOk()->assertSee('function repairUnavailableNotice()',false);
        foreach (['mobileboothsheffield.co.uk','testweb.hexhalifax.co.uk'] as $outside) {
            $this->signed($outside,'/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
        }
        $this->signed('testweb.phonelabs.co.uk','/')->assertOk()->assertSee('function repairUnavailableNotice()',false);
        $empty=$catalogue()->assertJsonPath($prefix.'store.enabled',true);
        $empty->assertJsonPath($prefix.'retailPayment.payAtStore',true)->assertJsonPath($prefix.'retailPayment.online',false);
        $this->assertArrayNotHasKey('store',$empty->json($prefix.'paymentOptions'));
        DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>27,'method'=>'pay_at_store','mode'=>'live','enabled'=>0]);
        $catalogue()->assertJsonPath($prefix.'paymentOptions.store.payAtStore',false)->assertJsonPath($prefix.'retailPayment.payAtStore',false);
        DB::table('ra_payment_method_settings')->where('ra_shop_id',27)->update(['enabled'=>1]);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>27,'method'=>'pay_at_store','workflow'=>'repair','allowed'=>1]);
        $catalogue()->assertJsonPath($prefix.'paymentOptions.store.payAtStore',true);
        foreach ($modes as $key) $empty->assertJsonPath($prefix.$key.'.enabled',false);
        $svc=app(RaServiceQuote::class);
        $svc->saveCharges(27,['postal_repair'=>['price'=>'6.25','active'=>true]]);
        foreach (['collect_my_device','fix_at_my_address'] as $type) {
            $svc->saveBands(27,$type,[['min'=>0,'max'=>3,'price'=>'4.25']]);
        }
        foreach (array_merge(array_keys($modes),[null]) as $mode) {
            $this->saveModes(27,$mode===null?['in_store']:['in_store',$mode]);
            $r=$catalogue()->assertJsonPath($prefix.'store.enabled',true);
            foreach ($modes as $code=>$key) $r->assertJsonPath($prefix.$key.'.enabled',$mode===$code);
            if ($mode==='collection') $r->assertJsonPath($prefix.'collectReturn.paymentRequired',true)
                ->assertJsonPath($prefix.'collectReturn.onlinePaymentAvailable',false);
            if ($mode==='postal') $r->assertJsonPath($prefix.'postal.standard.feePence',625);
        }
        config(['ra_quick_models.checkout_sites'=>[]]);
        $this->signed($h,'/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
        $catalogue()->assertJsonPath($prefix.'store.enabled',true);
    }

    public function test_every_verified_preview_reads_switches_and_only_real_fees():void
    {
        $path='/shop-catalogue.php';$prefix='shop.websiteFulfilment.repair.';
        $service=app(RaServiceQuote::class);
        foreach(RaQuickModels::VERIFIED as $host=>[$shop,$branch]) {
            $this->saveModes($shop,[]);
            $r=$this->signed($host,$path)->assertOk();
            foreach(['store','postal','collectReturn','atHome'] as $key) $r->assertJsonPath($prefix.$key.'.enabled',false);
            $this->saveModes($shop,['in_store','postal','collection','on_site']);
            // All remote charges and coverage are missing at first.
            DB::table('ra_service_charges')->where('ra_shop_id',$shop)->delete();
            DB::table('ra_distance_bands')->where('ra_shop_id',$shop)->delete();
            $r=$this->signed($host,$path)->assertOk()->assertJsonPath($prefix.'store.enabled',true);
            foreach(['postal','collectReturn','atHome'] as $key) $r->assertJsonPath($prefix.$key.'.enabled',false)->assertJsonStructure(['shop'=>['websiteFulfilment'=>['repair'=>[$key=>['unavailableReason']]]]]);
            $service->saveCharges($shop,['postal_repair'=>['price'=>'10.00','active'=>true]]);
            $service->saveBands($shop,'collect_my_device',[['min'=>0,'max'=>3,'price'=>'0'],['min'=>3,'max'=>7,'price'=>'15']]);
            $service->saveBands($shop,'fix_at_my_address',[['min'=>0,'max'=>2,'price'=>'12.50']]);
            $this->signed($host,$path)->assertOk()->assertJsonPath($prefix.'postal.enabled',true)
                ->assertJsonPath($prefix.'postal.standard.feePence',1000)->assertJsonPath($prefix.'collectReturn.enabled',true)
                ->assertJsonPath($prefix.'collectReturn.feeVaries',true)->assertJsonPath($prefix.'collectReturn.paymentRequired',true)
                ->assertJsonPath($prefix.'collectReturn.onlinePaymentAvailable',false)->assertJsonPath($prefix.'atHome.enabled',true);
            $this->signed($host,'/')->assertOk()->assertSee('function raCollectionPopup()',false)
                ->assertSee('function repairUnavailableNotice()',false);
            $this->signed($host,'/shop-request.php',['action'=>'repair_quote','method'=>'home','address'=>['postcode'=>'BB11 1AA','town'=>'Fake']])
                ->assertOk()->assertJsonPath('feePence',1250);
            $this->signed($host,'/shop-request.php',['action'=>'repair_quote','method'=>'collect','address'=>['postcode'=>'BB11 1AA','town'=>'Fake']])
                ->assertOk()->assertJsonPath('feePence',0);
            $r=$this->signed($host,'/shop-request.php',['action'=>'repair_quote','method'=>'collect','address'=>['postcode'=>'M1 1AE','town'=>'Fake']]);
            $r->assertJsonPath('available',false);
            $this->signed($host,'/shop-postcode.php?postcode=BB11%201AA')->assertOk()->assertJsonPath('data.addresses.0.line1','Fixture Building');
            $this->signed(substr($host,8),'/')->assertOk()->assertDontSee('function raCollectionPopup()',false);
            $this->assertTrue(RaCollectionWindows::settingsEnabled($shop));
        }
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        $this->assertSame(0,DB::table('ra_public_repair_requests')->count());
        Mail::assertNothingSent();
    }

    public function test_free_is_explicit_and_service_switch_off_rejects_read_only_quote():void
    {
        $h='testweb.houseofrepairs.uk';$s=44;
        $this->saveModes($s,['postal','collection','on_site'],['postal','collection','on_site']);
        $r=$this->signed($h,'/shop-catalogue.php')->assertOk();
        $p='shop.websiteFulfilment.repair.';
        $r->assertJsonPath($p.'store.enabled',false)->assertJsonPath($p.'postal.enabled',true)->assertJsonPath($p.'postal.standard.feePence',0)
            ->assertJsonPath($p.'collectReturn.enabled',false)->assertJsonPath($p.'atHome.enabled',false);
        $this->saveModes($s,['in_store']);
        $this->signed($h,'/shop-request.php',['action'=>'repair_quote','method'=>'postal','address'=>['postcode'=>'BB11 1AA']])->assertStatus(422);
        $this->signed($h,'/shop-catalogue.php')->assertOk()->assertJsonPath($p.'store.enabled',true)->assertJsonPath($p.'postal.enabled',false);
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        Mail::assertNothingSent();
    }
    public function test_postal_and_home_listed_canonical_buildings_are_verified_before_total_and_forgery_rolls_back(): void
    {
        $shop=44;$host='testweb.houseofrepairs.uk';$now=['created_at'=>now(),'updated_at'=>now()];
        $type=DB::table('ra_device_types')->insertGetId(['ra_shop_id'=>$shop,'name'=>'Phones']+$now);
        $brand=DB::table('ra_device_brands')->insertGetId(['ra_shop_id'=>$shop,'device_type_id'=>$type,'name'=>'Sample']+$now);
        $device=DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id'=>$shop,'device_type_id'=>$type,'device_brand_id'=>$brand,'brand'=>'Sample','model'=>'Sample Phone','active'=>1]+$now);
        DB::table('ra_repair_services')->insert(['ra_shop_id'=>$shop,'device_brand'=>'Sample','device_model'=>'Sample Phone','repair_name'=>'Screen','model_key'=>'sample-phone','repair_key'=>'screen','price_pence'=>8000,'is_active'=>1,'publish_website'=>true,'device_id'=>$device]+$now);
        $this->saveModes($shop,['postal','on_site']);
        $service=app(RaServiceQuote::class);
        $service->saveCharges($shop,['postal_repair'=>['price'=>'10.00','active'=>true]]);
        $service->saveBands($shop,'fix_at_my_address',[['min'=>0,'max'=>3,'price'=>'12.50'],['min'=>3,'max'=>5,'price'=>'20']]);
        foreach(['postal'=>'postal','home'=>'at_home'] as $method=>$mode){
            $body=['key'=>(string)\Illuminate\Support\Str::uuid(),'type'=>'repair','method'=>$method,
                'model'=>'repair-'.$device,'service'=>'Screen','name'=>'Fixture Customer','email'=>'fixture@example.test','phone'=>'07700900012',
                'terms'=>true,'total'=>1,'fulfilment'=>['mode'=>$mode]+($method==='postal'?['serviceKey'=>'standard']:[]),
                'address'=>['listed'=>true,'house'=>'','street'=>'Fixture Building','town'=>'Sampleton','postcode'=>'BB11 1AA']];
            $this->signed($host,'/shop-request.php',$body)->assertStatus(422)->assertJsonPath('error',
                'The charge for this repair option at your address is £'.($method==='postal'?'10.00':'12.50').'. Please review the total and confirm again.');
            if($method==='home'){
                // The same server-side checkout quote must reprice using unrounded
                // distance, not the browser's supplied total.
                $body['address']['postcode']='BB11 1AP';
                $this->signed($host,'/shop-request.php',$body)->assertStatus(422)->assertJsonPath('error','The charge for this repair option at your address is £12.50. Please review the total and confirm again.');
                $body['address']['postcode']='BB11 1AD';
                $this->signed($host,'/shop-request.php',$body)->assertStatus(422)->assertJsonPath('error','The charge for this repair option at your address is £20.00. Please review the total and confirm again.');
                $body['address']['postcode']='BB11 1AF';
                $this->signed($host,'/shop-request.php',$body)->assertStatus(422)->assertJsonPath('error','Sorry, this address is outside our service area.');
                $body['address']['postcode']='BB11 1AA';
            }
            $body['address']['street']='Forged Building';
            $this->signed($host,'/shop-request.php',$body)->assertStatus(422)->assertJsonPath('error','Choose a listed repair address again, or enter your address manually.');
            $this->signed('houseofrepairs.uk','/shop-request.php',$body)->assertStatus(422);
        }
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        $this->assertSame(0,DB::table('ra_public_repair_requests')->count());
        Mail::assertNothingSent();
    }
    public function test_signed_collection_exact_cutoff_and_each_price_band_preserves_legacy_last_inclusive():void
    {
        $shop=3;$host='testweb.phonelabs.co.uk';$svc=app(RaServiceQuote::class);
        $this->saveModes($shop,['collection']);
        $svc->saveBands($shop,'collect_my_device',[['min'=>0,'max'=>3,'price'=>'0'],['min'=>3,'max'=>5,'price'=>'10'],
            ['min'=>5,'max'=>7,'price'=>'15'],['min'=>7,'max'=>10,'price'=>'20']]);
        $this->assertSame(2000,$svc->bandFor($shop,'collect_my_device',10.00)['price_pence']);
        $this->assertNull($svc->bandFor($shop,'collect_my_device',10.00,true));
        foreach(['BB11 1AA'=>[0,0.0],'BB11 1AB'=>[0,2.99],'BB11 1AD'=>[1000,3.0],
            'BB11 1AE'=>[1000,4.99],'BB11 1AF'=>[1500,5.0],'BB11 1AG'=>[1500,6.99],
            'BB11 1AH'=>[2000,7.0],'BB11 1AJ'=>[2000,9.99],
            'BB11 1AP'=>[0,2.996],'BB11 1AQ'=>[1000,3.0],'BB11 1AR'=>[1000,4.996],'BB11 1AS'=>[1500,5.0],
            'BB11 1AT'=>[1500,6.996],'BB11 1AU'=>[2000,7.0],'BB11 1AW'=>[2000,9.996],'BB11 1AY'=>[2000,9.999]] as $pc=>[$fee,$miles]) {
            $r=$this->signed($host,'/shop-request.php',['action'=>'repair_quote','method'=>'collect','address'=>['postcode'=>$pc]]);
            $r->assertOk()->assertJsonPath('available',true)->assertJsonPath('feePence',$fee);
            $this->assertEquals($miles,$r->json('miles'));
        }
        foreach(['BB11 1AL','BB11 1AN','BB11 1AX'] as $pc)
            $this->signed($host,'/shop-request.php',['action'=>'repair_quote','method'=>'collect','address'=>['postcode'=>$pc]])
                ->assertOk()->assertJsonPath('available',false)->assertJsonPath('reason_code','outside_service_area');
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        Mail::assertNothingSent();
    }

    public function test_signed_postal_requires_explicit_standard_fee_not_return_only():void
    {
        $shop=44;$host='testweb.houseofrepairs.uk';$svc=app(RaServiceQuote::class);
        $prefix='shop.websiteFulfilment.repair.postal';
        $this->saveModes($shop,['postal']);
        $svc->saveCharges($shop,['postal_return'=>['price'=>'5','active'=>true]]);
        $quote=['action'=>'repair_quote','method'=>'postal','address'=>['postcode'=>'BB11 1AA']];
        foreach(['customer','shop'] as $payer){
            $svc->setReturnPayer($shop,$payer);
            $this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'.enabled',false);
            $this->signed($host,'/shop-request.php',$quote)->assertStatus(422)->assertJsonPath('error','Please contact the shop to confirm the service fee.');
        }
        $svc->saveCharges($shop,['postal_repair'=>['price'=>'0','active'=>true]]);
        $svc->setReturnPayer($shop,'customer');
        $this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'.enabled',true)->assertJsonPath($prefix.'.standard.feePence',500);
        $this->signed($host,'/shop-request.php',$quote)->assertOk()->assertJsonPath('feePence',500);
        $svc->setReturnPayer($shop,'shop');
        $this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'.standard.feePence',0);
        $svc->saveCharges($shop,['postal_repair'=>['price'=>'10','active'=>true],'postal_return'=>['price'=>'5','active'=>true]]);
        $svc->setReturnPayer($shop,'customer');
        $this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'.standard.feePence',1500);
        $this->signed($host,'/shop-request.php',$quote)->assertOk()->assertJsonPath('feePence',1500);
        $svc->saveCharges($shop,['postal_repair'=>['price'=>'10','active'=>false]]);
        $this->saveModes($shop,['postal'],['postal']);
        $this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'.enabled',true)->assertJsonPath($prefix.'.standard.feePence',0);
        $this->signed($host,'/shop-request.php',$quote)->assertOk()->assertJsonPath('feePence',0)->assertJsonPath('feePayer','shop');
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        Mail::assertNothingSent();
    }
    public function test_working_batch_config_is_default_off_exact_and_signed_only_without_merchant_activation():void
    {
        $names=['RA_MOBILE_BOOTH_TESTWEB','RA_WORKING_TESTWEB_CHECKOUT'];
        $saved=array_intersect_key($_ENV,array_flip($names));
        $map=function(string $booth,string $remaining)use($names){
            $_ENV[$names[0]]=$booth;$_ENV[$names[1]]=$remaining;
            return (require config_path('ra_quick_models.php'))['checkout_sites'];
        };
        $remaining=['testweb.5gconnect.co.uk'=>[19,23],'testweb.hexhalifax.co.uk'=>[20,24],
            'testweb.ifixrepairs.co.uk'=>[21,25],'testweb.mobilewhiz.co.uk'=>[22,26],'testweb.topmobilerepair.co.uk'=>[26,30],
            'testweb.fonehutoldham.com'=>[31,35],'testweb.icanfix.co.uk'=>[39,44],'testweb.ifixscreens.uk'=>[42,47],
            'testweb.werepairanyphone.co.uk'=>[43,48],'testweb.westendrepairs.co.uk'=>[45,50]];
        $booth=['testweb.mobileboothsheffield.co.uk'=>[27,31]];
        try {
            foreach($names as $name) $_ENV[$name]='false';
            $this->assertSame([],(require config_path('ra_quick_models.php'))['checkout_sites']);
            $this->assertSame([],$map('false','1'));
            $this->assertSame([],$map('false','all'));
            $this->assertSame($booth,$map('true','false'));
            $this->assertSame($remaining,$map('false','true'));
            $this->assertSame($booth+$remaining,$map('true','true'));
            config(['ra_quick_models.checkout_sites'=>$map('true','true'),'ra_stripe.mode'=>'live',
                'ra_stripe.live_enabled'=>true,'ra_stripe.website_checkout'=>true,
                'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.reviewed_merchants'=>[],
                'ra_postcode.phonelabs_live_elements_account'=>'acct_fixtureReserved']);
            $prefix='shop.websiteFulfilment.repair.';
            foreach($remaining as $host=>[$shop,$branch]){
                // Explicitly empty merchant/service fixtures: the code flag may expose a
                // store visit, but cannot switch on remote methods or online payments.
                $this->assertTrue(RaQuickModels::checkoutShop($shop));
                $this->signed($host,'/')->assertOk()->assertSee('function repairUnavailableNotice()',false);
                $r=$this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'store.enabled',true);
                $r->assertJsonPath($prefix.'postal.enabled',false)->assertJsonPath($prefix.'collectReturn.enabled',false)
                    ->assertJsonPath($prefix.'atHome.enabled',false)->assertJsonPath($prefix.'retailPayment.online',false)
                    ->assertJsonPath($prefix.'inlineRepair',false)->assertJsonPath($prefix.'collectReturn.onlinePaymentAvailable',false);
                $this->assertFalse(\App\Services\RaTestwebPaymentReview::scoped($shop));
                $this->signed(substr($host,8),'/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
                // Disabling a shop's own in-store service is absolute.
                $this->saveModes($shop,[]);
                $this->signed($host,'/shop-catalogue.php')->assertOk()->assertJsonPath($prefix.'store.enabled',false);
            }
            $this->assertFalse(\App\Services\RaOwnerMerchant::available(26));
            $this->assertFalse(RaQuickModels::checkoutShop(44));
            foreach(['testweb.houseofrepairs.uk','testweb.houseofrepairs.co.uk'] as $house) {
                $this->signed($house,'/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
                $this->signed($house,'/shop-catalogue.php')->assertOk()->assertJsonPath('shop.websiteFulfilment.repair',null);
            }
            // Catalogue permission remains independent and still required.
            config(['ra_quick_models.targets'=>'testweb.5gconnect.co.uk=19:23']);
            $this->signed('testweb.hexhalifax.co.uk','/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
            $this->signed('testweb.5gconnect.co.uk','/')->assertOk()->assertSee('function repairUnavailableNotice()',false);
            config(['ra_quick_models.checkout_sites'=>$map('true','false')]);
            $this->signed('testweb.5gconnect.co.uk','/')->assertOk()->assertDontSee('function repairUnavailableNotice()',false);
            $this->assertFalse(RaQuickModels::checkoutShop(19));
            $this->assertTrue(RaQuickModels::checkoutShop(27));
            $this->assertSame(0,DB::table('ra_stripe_settings')->count());
            $this->assertSame(0,DB::table('ra_storefront_requests')->count());
            $this->assertSame(0,DB::table('ra_public_repair_requests')->count());
            Mail::assertNothingSent();
        }finally{
            foreach($names as $name) unset($_ENV[$name]);
            foreach($saved as $name=>$value) $_ENV[$name]=$value;
        }
    }

    public function test_merchant_quote_never_enters_central_intake(): void
    {
        config(['ra_sales_intake.enabled'=>true, 'ra_sales_intake.host'=>'sales.example.test',
            'ra_sales_intake.signup_since'=>'2026-01-01T00:00:00Z',
            'services.crm'=>['installation'=>'fixture','secret'=>'fixture','url'=>'https://crm.example.test']]);
        $this->assertTrue(\App\Services\RaSalesIntake::enabled());
        foreach (RaQuickModels::VERIFIED as $host=>[$shop]) {
            $this->saveModes($shop, ['postal']);
            app(RaServiceQuote::class)->saveCharges($shop, ['postal_repair'=>['price'=>'10.00','active'=>true]]);
            $this->signed($host, '/shop-request.php', [
                'action'=>'repair_quote','method'=>'postal','address'=>['postcode'=>'BB11 1AA'],
            ])->assertOk()->assertJsonPath('feePence', 1000);
        }
        $this->assertSame(['queued'=>0,'delivered'=>0,'failed'=>0], \App\Services\RaSalesIntake::run());
        $this->assertDatabaseCount('ra_sales_intake_outbox', 0);
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
    }
}
