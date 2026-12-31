<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaLocalPostcodeLookup;
use App\Services\RaPostcodeLookup;
use App\Services\RaLocalBookingPage;
use App\Services\RaCollectionRollout;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class RaLocalPostcodeBatchScopeTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;

    private const SECRET='synthetic-batch-only';
    private const PAIRS=[
        3=>['testweb.phonelabs.co.uk',4],19=>['testweb.5gconnect.co.uk',23],
        20=>['testweb.hexhalifax.co.uk',24],21=>['testweb.ifixrepairs.co.uk',25],
        22=>['testweb.mobilewhiz.co.uk',26],26=>['testweb.topmobilerepair.co.uk',30],
        27=>['testweb.mobileboothsheffield.co.uk',31],31=>['testweb.fonehutoldham.com',35],
        39=>['testweb.icanfix.co.uk',44],42=>['testweb.ifixscreens.uk',47],
        43=>['testweb.werepairanyphone.co.uk',48],
    ];

    private function site(string $host,int $shop,int $branch): void
    {
        DB::table('ra_frontend_sites')->insert(['host'=>$host,'slug'=>str_replace('.','-',$host),'ra_shop_id'=>$shop,'default_branch_id'=>in_array($host,['testweb.5gconnect.co.uk','testweb.ifixrepairs.co.uk'],true)?null:$branch,
            'secret'=>Crypt::encryptString(self::SECRET),'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_quick_models.checkout_sites'=>\App\Services\RaQuickModels::VERIFIED]);
        foreach(self::PAIRS as $shop=>[$host,$branch]) {
            RaShop::query()->forceCreate(['id'=>$shop,'name'=>'Synthetic '.$shop,'slug'=>'synthetic-'.$shop,'contact_email'=>'shop-'.$shop.'@example.test','status'=>'approved']);
            RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$shop,'name'=>'Main','is_active'=>true]);
            $this->site($host,$shop,$branch);
            $this->site(substr($host,8),$shop,$branch);
        }
        config(['ra_postcode.local_enabled'=>true,'ra_postcode.local_shops'=>RaLocalPostcodeLookup::TESTWEB_BATCH,'ra_postcode.dataset_epoch'=>'synthetic-batch']);
        Http::preventStrayRequests();
        Http::fake(function($request) {
            $url=parse_url($request->url());parse_str($url['query']??'',$q);
            if ($url['host']==='api.postcodes.io') return Http::response(['result'=>['postcode'=>'BB11 1AA','latitude'=>53.789,'longitude'=>-2.24,'admin_district'=>'Legacy']],200);
            if ($url['host']!=='lookup.xyzmart.shop') throw new \RuntimeException('Unexpected provider');
            if (($url['path']??'')==='/autocomplete.php') return Http::response(['source'=>'local_index','postcodes'=>['BB11 1AA'],'manual_entry'=>true],200);
            $pc=RaLocalPostcodeLookup::format($q['postcode']??'');
            if ($pc==='M1 1AA') return Http::response(['status'=>'unavailable'],503);
            $unknown=$pc==='BT99 9ZZ';
            return Http::response(['status'=>$unknown?'no_matches':'ok','source'=>'local_index','postcode'=>$pc,
                'postcode_location'=>$unknown?null:['latitude'=>$pc==='M1 1AE'?53.483487:53.789,'longitude'=>-2.24,'source'=>'ONSPD_NOV_2026_GB','approximate'=>true],
                'postcode_unverified'=>$unknown,'manual_entry'=>true,'addresses'=>$unknown?[]:[['line1'=>'1 Sample Street','town'=>'Synthetic','postcode'=>$pc]]],200);
        });
    }
    protected function tearDown(): void { $this->collectionScope(null); StorefrontTenant::reset(); parent::tearDown(); }
    private function bind(int $shop,string $host,?int $branch=null): void
    {
        $this->collectionScope($host);StorefrontTenant::use($shop,$branch??self::PAIRS[$shop][1],$host);
    }
    private function signedGet(string $host,string $uri): \Illuminate\Testing\TestResponse
    {
        $this->flushHeaders();$ts=(string)time();
        $sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,'GET',$uri,'203.0.113.9'),self::SECRET);
        return $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9'])
            ->get('https://pos-origin.phonelabsburnley.co.uk'.$uri);
    }
    public function test_all_exact_pairs_and_main_domains_isolated(): void
    {
        foreach(self::PAIRS as $shop=>[$host,$branch]) {
            $this->bind($shop,$host);$this->assertTrue(RaLocalPostcodeLookup::enabledFor($shop),$host);
            $this->bind($shop,substr($host,8));$this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' main');
        }
        $this->bind(19,self::PAIRS[19][0]);$this->assertFalse(RaLocalPostcodeLookup::enabledFor(20));
        $this->assertFalse(RaCollectionRollout::eligible(19),'Local lookup is not permission to enable payments.');
        $this->collectionScope(null);$this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        $this->bind(19,self::PAIRS[19][0]);request()->attributes->remove(\App\Support\RaDedicatedStorefront::ORIGIN);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        $this->bind(19,self::PAIRS[19][0]);request()->attributes->remove(\App\Support\RaDedicatedStorefront::CUSTOMER);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        $this->bind(19,self::PAIRS[19][0],24);$this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        $this->bind(19,self::PAIRS[19][0]);DB::table('ra_frontend_sites')->where('host',self::PAIRS[19][0])->update(['preview_only'=>true]);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        DB::table('ra_frontend_sites')->where('host',self::PAIRS[19][0])->update(['preview_only'=>false,'storefront_enabled'=>false]);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        DB::table('ra_frontend_sites')->where('host',self::PAIRS[19][0])->update(['storefront_enabled'=>true,'default_branch_id'=>24]);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
        $this->bind(20,self::PAIRS[20][0]);config(['ra_postcode.local_enabled'=>false]);$this->assertFalse(RaLocalPostcodeLookup::enabledFor(20));
    }

    private function addExpandedSites(): array
    {
        $pairs=[
            'testweb.houseofrepairs.co.uk'=>[44,49],
            'testweb.houseofrepairs.uk'=>[44,49],
            'testweb.westendrepairs.co.uk'=>[45,50],
            'testweb.phonefixripon.co.uk'=>[50,56],
            'testweb.synthetic-extra.example.test'=>[99,99],
        ];
        foreach (array_unique(array_column($pairs,0)) as $shop) {
            $branch=match($shop){44=>49,45=>50,50=>56,default=>99};
            RaShop::query()->forceCreate(['id'=>$shop,'name'=>'Synthetic '.$shop,'slug'=>'synthetic-'.$shop,'contact_email'=>'shop-'.$shop.'@example.test','status'=>'approved']);
            RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$shop,'name'=>'Main','is_active'=>true]);
        }
        foreach ($pairs as $host=>[$shop,$branch]) {
            $this->site($host,$shop,$branch);
            $this->site(substr($host,8),$shop,$branch);
        }
        return $pairs;
    }

    public function test_explicit_expanded_profile_only_enrols_the_named_signed_hosts(): void
    {
        $pairs=$this->addExpandedSites();
        config(['ra_quick_models.targets'=>'','ra_quick_models.checkout_sites'=>[],
            'ra_quick_models.extra_sites'=>'testweb.synthetic-extra.example.test=99:99']);
        $old=RaLocalPostcodeLookup::TESTWEB_BATCH;
        $expanded=RaLocalPostcodeLookup::TESTWEB_EXPANDED_BATCH;
        $full=RaLocalPostcodeLookup::TESTWEB_RIPON_BATCH;
        $this->assertSame([3,19,20,21,22,26,27,31,39,42,43,44,45],RaLocalPostcodeLookup::testwebProfile($expanded));
        $this->assertSame([3,19,20,21,22,26,27,31,39,42,43,44,45,50],RaLocalPostcodeLookup::testwebProfile($full));
        config(['ra_postcode.local_shops'=>$expanded]);
        $this->bind(50,'testweb.phonefixripon.co.uk',56);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(50),'Earlier explicit cohort does not implicitly enroll Ripon.');
        config(['ra_postcode.local_shops'=>$old]);
        $extra='testweb.synthetic-extra.example.test';
        $this->bind(99,$extra,99);
        $this->assertTrue(RaLocalPostcodeLookup::enabledFor(99),'Legacy enrolled extra site remains eligible on original profile.');
        config(['ra_postcode.local_shops'=>$full]);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(99),'Explicit profile cannot enrol an unlisted extra site.');
        foreach (self::PAIRS as $shop=>[$host,$branch]) {
            $this->bind($shop,$host,$branch);
            $this->assertTrue(RaLocalPostcodeLookup::enabledFor($shop),$host);
            $this->bind($shop,substr($host,8),$branch);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' main');
        }
        foreach (array_diff_key($pairs,[$extra=>true]) as $host=>[$shop,$branch]) {
            $this->bind($shop,$host,$branch);
            $this->assertTrue(RaLocalPostcodeLookup::enabledFor($shop),$host);
            $this->assertFalse(\App\Services\RaQuickModels::eligible($shop),'Postcode enrollment is independent of checkout.');
            $this->assertFalse(RaCollectionRollout::eligible($shop),'No collection/payment enrollment.');
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop===44?45:44),'Wrong tenant.');
            $this->bind($shop,substr($host,8),$branch);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' main');
            $this->bind($shop,$host,$branch===49?50:49);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' wrong branch');
            $this->bind($shop,$host,$branch);
            request()->attributes->remove(\App\Support\RaDedicatedStorefront::ORIGIN);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' unsigned');
            $this->bind($shop,$host,$branch);
            request()->attributes->remove(\App\Support\RaDedicatedStorefront::CUSTOMER);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' staff');
            foreach ([
                ['preview_only'=>true],['storefront_enabled'=>false],
                ['status'=>'disabled'],['default_branch_id'=>$branch===49?50:49],
            ] as $mutated) {
                DB::table('ra_frontend_sites')->where('host',$host)->update($mutated);
                $this->bind($shop,$host,$branch);
                $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$host.' wrong registry row');
                DB::table('ra_frontend_sites')->where('host',$host)->update([
                    'preview_only'=>false,'storefront_enabled'=>true,'status'=>'active','default_branch_id'=>$branch,
                ]);
            }
            $this->bind($shop,$host,$branch);
            DB::table('ra_branches')->where('id',$branch)->update(['is_active'=>false]);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),'Inactive branch.');
            DB::table('ra_branches')->where('id',$branch)->update(['is_active'=>true]);
            $this->assertTrue(RaLocalPostcodeLookup::enabledFor($shop),'Restored valid scope.');
            $this->assertSame(0,DB::table('ra_workflow_service_methods')->where('ra_shop_id',$shop)->count());
            $this->assertSame(0,DB::table('ra_workflow_payment_methods')->where('ra_shop_id',$shop)->count());
        }
        foreach ([$old.',44',$old.',45',$old.',45,44',$old.',50',$old.',44,50,45',$full.',99',$full.' ',$full."\r"] as $bad) {
            $this->assertNull(RaLocalPostcodeLookup::testwebProfile($bad));
            config(['ra_postcode.local_shops'=>$bad]);
            $this->bind(44,'testweb.houseofrepairs.uk',49);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor(44));
        }
        config(['ra_postcode.local_shops'=>$full,'ra_postcode.local_enabled'=>false]);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(44),'Master switch still required.');
        Http::assertNothingSent();
    }

    public function test_expanded_profile_signed_postcode_routes_use_local_lookup_without_checkout_enrollment(): void
    {
        $pairs=$this->addExpandedSites();
        config(['ra_postcode.local_shops'=>RaLocalPostcodeLookup::TESTWEB_RIPON_BATCH,
            'ra_quick_models.targets'=>'','ra_quick_models.checkout_sites'=>[],
            'ra_quick_models.extra_sites'=>'testweb.synthetic-extra.example.test=99:99']);
        StorefrontTenant::reset();RaFrontendSites::forgetInstalled();
        foreach (array_diff_key($pairs,['testweb.synthetic-extra.example.test'=>true]) as $host=>[$shop,$branch]) {
            $this->signedGet($host,'/shop-postcode.php?postcode=BB11%201AA')->assertOk()
                ->assertJsonPath('manual_entry',true)->assertJsonPath('addresses.0.line1','1 Sample Street');
            $this->signedGet($host,'/shop-postcode.php?prefix=BB11')->assertOk()->assertJsonPath('postcodes.0','BB11 1AA');
            $this->signedGet($host,'/shop-postcode.php?postcode=BT99%209ZZ')->assertOk()->assertJsonPath('data.postcode_verified',false)->assertJsonCount(0,'addresses');
            $this->signedGet($host,'/shop-postcode.php?postcode=M1%201AA')->assertStatus(503)->assertJsonPath('manual_entry',true);
        }
        Http::assertNotSent(fn($r)=>str_contains($r->url(),'api.postcodes.io'));
        foreach ($pairs as $host=>[$shop,$branch]) {
            $this->signedGet(substr($host,8),'/shop-postcode.php?postcode=BB11%201AA')->assertOk()
                ->assertJsonPath('data.district','Legacy')->assertJsonMissingPath('addresses');
        }
        $this->signedGet('testweb.synthetic-extra.example.test','/shop-postcode.php?postcode=BB11%201AA')->assertOk()
            ->assertJsonPath('data.district','Legacy')->assertJsonMissingPath('addresses');
        $this->assertSame(0,DB::table('ra_public_repair_requests')->count());
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
    }

    public function test_ripon_rejects_the_historical_halifax_binding_even_on_the_explicit_profile(): void
    {
        $this->addExpandedSites();
        RaShop::query()->forceCreate(['id'=>18,'name'=>'Synthetic Halifax','slug'=>'synthetic-halifax','contact_email'=>'halifax@example.test','status'=>'approved']);
        RaBranch::query()->forceCreate(['id'=>58,'ra_shop_id'=>18,'name'=>'Historical Ripon branch','is_active'=>true]);
        $host='testweb.phonefixripon.co.uk';
        config(['ra_postcode.local_shops'=>RaLocalPostcodeLookup::TESTWEB_RIPON_BATCH,'ra_quick_models.extra_sites'=>'testweb.phonefixripon.co.uk=50:56']);
        DB::table('ra_frontend_sites')->where('host',$host)->update(['ra_shop_id'=>18,'default_branch_id'=>58]);
        $this->bind(18,$host,58);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(18));
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(50));
        DB::table('ra_frontend_sites')->where('host',$host)->update(['ra_shop_id'=>50,'default_branch_id'=>56]);
        $this->bind(50,$host,56);
        $this->assertTrue(RaLocalPostcodeLookup::enabledFor(50));
        Http::assertNothingSent();
    }

    public function test_signed_real_postcode_entry_points_and_manual_fallback(): void
    {
        StorefrontTenant::reset();RaFrontendSites::forgetInstalled();
        $h=self::PAIRS[19][0];
        $this->signedGet($h,'/shop-postcode.php?postcode=BB11%201AA')->assertOk()->assertJsonPath('manual_entry',true)->assertJsonPath('addresses.0.line1','1 Sample Street');
        $this->signedGet($h,'/shop-postcode.php?prefix=BB11')->assertOk()->assertJsonPath('postcodes.0','BB11 1AA');
        $this->signedGet($h,'/shop-postcode.php?postcode=BT99%209ZZ')->assertOk()->assertJsonPath('data.postcode_verified',false)->assertJsonPath('manual_entry',true)->assertJsonCount(0,'addresses');
        $this->signedGet($h,'/shop-postcode.php?postcode=M1%201AA')->assertStatus(503)->assertJsonPath('manual_entry',true);
        Http::assertNotSent(fn($r)=>str_contains($r->url(),'api.postcodes.io'));
        $this->signedGet(substr($h,8),'/shop-postcode.php?postcode=BB11%201AA')->assertOk()->assertJsonPath('data.district','Legacy')->assertJsonMissingPath('addresses');
        $this->signedGet(self::PAIRS[27][0],'/shop-postcode.php?postcode=BB11%201AA')->assertOk()->assertJsonPath('manual_entry',true);
        $this->assertCount(2,collect(Http::recorded())->filter(fn($p)=>str_contains($p[0]->url(),'lookup.xyzmart.shop')&&str_contains($p[0]->url(),'BB111AA'))); // different tenant caches
        // The other audited null-default row resolves to its known public branch on the real signed route.
        $this->signedGet(self::PAIRS[21][0],'/shop-postcode.php?postcode=BB11%201AA')->assertOk()->assertJsonPath('manual_entry',true);
    }

    public function test_no_twenty_lookup_cap_and_disabled_services_remain_disabled(): void
    {
        $shop=27;$this->bind($shop,self::PAIRS[$shop][0]);$local=app(RaLocalPostcodeLookup::class);
        $letters='ABDEFGHJLNPQRSTUWXYZ';$n=0;
        for($i=0;$i<5;$i++) for($j=0;$j<5;$j++) {
            $pc='BB11 1'.$letters[$i].$letters[$j];
            $this->assertTrue($local->address($pc,$shop)['postcode_verified']);$n++;
        }
        $this->assertSame(25,$n);$this->assertCount(25,Http::recorded());
        $this->assertSame(0,DB::table('ra_workflow_service_methods')->where('ra_shop_id',$shop)->count());
        $this->assertSame(0,DB::table('ra_workflow_payment_methods')->where('ra_shop_id',$shop)->count());
        $page=file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $this->assertStringContainsString('data-address-pick',RaLocalBookingPage::apply($page,$shop));
        $this->assertStringNotContainsString('function raCollectionPopup()',RaLocalBookingPage::apply($page,$shop));
        Http::assertNotSent(fn($r)=>str_contains($r->url(),'api.postcodes.io'));
    }

    public function test_verified_outside_quote_is_typed_and_unknown_or_unavailable_not_outside(): void
    {
        $shop=3;$branch=self::PAIRS[$shop][1];$host=self::PAIRS[$shop][0];
        config(['ra_website_home.enabled'=>true,'ra_website_home.repair_modes_enabled'=>true,
            'ra_postcode.collection_payment_shop'=>3,'ra_postcode.collection_payment_host'=>$host]);
        DB::table('ra_branches')->where('id',$branch)->update(['latitude'=>53.789,'longitude'=>-2.24]);
        DB::table('ra_shops')->where('id',$shop)->update(['main_branch_id'=>$branch]);
        $svc=app(\App\Services\RaServiceQuote::class);
        $svc->saveMethods($shop,['repair'=>['collection'=>['enabled'=>1,'charge_enabled'=>1]]]);
        $svc->saveBands($shop,'collect_my_device',[['min'=>0,'max'=>3,'price'=>'0'],['min'=>3,'max'=>5,'price'=>'10'],['min'=>5,'max'=>7,'price'=>'15'],['min'=>7,'max'=>9.99,'price'=>'20']]);
        StorefrontTenant::reset();RaFrontendSites::forgetInstalled();
        $quote=function($pc)use($host){
            $this->flushHeaders();$ts=(string)time();$uri='/shop-request.php';
            $sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,'POST',$uri,'203.0.113.9'),self::SECRET);
            return $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.$host])
                ->postJson('https://pos-origin.phonelabsburnley.co.uk'.$uri,['action'=>'repair_quote','method'=>'collect','address'=>['postcode'=>$pc,'town'=>'']]);
        };
        $quote('M1 1AE')->assertOk()->assertJsonPath('available',false)->assertJsonPath('reason_code','outside_service_area');
        $quote('BT99 9ZZ')->assertOk()->assertJsonPath('available',false)->assertJsonPath('reason_code','postcode_unverified');
        $quote('M1 1AA')->assertOk()->assertJsonPath('available',false)->assertJsonPath('reason_code','coverage_unavailable');
        $quote('BB11 1AA')->assertOk()->assertJsonPath('available',true)->assertJsonPath('feePence',0);
        $this->assertSame(0,DB::table('ra_public_repair_requests')->count());$this->assertSame(0,DB::table('ra_storefront_requests')->count());
        Http::assertNotSent(fn($r)=>str_contains($r->url(),'api.postcodes.io'));
    }

    public function test_sequential_profiles_never_enrol_a_later_shop_early(): void
    {
        $ids=array_keys(self::PAIRS);
        for($i=2;$i<=count($ids);$i++) {
            $profile=implode(',',array_slice($ids,0,$i));
            config(['ra_postcode.local_shops'=>$profile]);
            foreach(self::PAIRS as $shop=>[$host,$branch]) {
                $this->bind($shop,$host);
                $this->assertSame(in_array($shop,array_slice($ids,0,$i),true),RaLocalPostcodeLookup::enabledFor($shop),$profile.' / '.$host);
                $this->bind($shop,substr($host,8));
                $this->assertFalse(RaLocalPostcodeLookup::enabledFor($shop),$profile.' main '.$host);
            }
        }
        $this->assertNull(RaLocalPostcodeLookup::testwebProfile('3,20'));
        $this->assertNull(RaLocalPostcodeLookup::testwebProfile('3,19,19'));
        $this->assertNull(RaLocalPostcodeLookup::testwebProfile('3,19,44'));
        $this->assertNull(RaLocalPostcodeLookup::testwebProfile('3'));
    }

    public function test_malformed_profiles_are_off_even_in_a_correct_signed_context(): void
    {
        foreach(['3,999','3,19,999','3,20','3,19,19','19','19,20','3,19 ',' 3','03','3,','all','0',''] as $bad) {
            config(['ra_postcode.local_shops'=>$bad]);
            $this->bind(3,self::PAIRS[3][0]);$this->assertFalse(RaLocalPostcodeLookup::enabledFor(3),$bad);
            $this->bind(19,self::PAIRS[19][0]);$this->assertFalse(RaLocalPostcodeLookup::enabledFor(19),$bad);
            $this->assertFalse(RaLocalPostcodeLookup::enabledFor(999),$bad);
            $this->assertFalse(app(RaLocalPostcodeLookup::class)->address('BB11 1AA',19)['postcode_verified'],$bad);
        }
        Http::assertNothingSent();
        config(['ra_postcode.local_shops'=>'3']);
        $this->assertTrue(RaLocalPostcodeLookup::enabledFor(3));
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor(19));
    }

    public function test_payment_review_requires_independent_merchant_and_switches(): void
    {
        $host=self::PAIRS[27][0];
        config(['ra_quick_models.checkout_sites'=>[$host=>[27,31]]]);
        $this->bind(27,$host);
        $pk='pk_live_synthetic27';
        $secret='sk_live_synthetic27';
        $pin=['account'=>'acct_Synthetic27','pk_sha256'=>hash('sha256',$pk),'business_sha256'=>hash('sha256','Synthetic merchant')];
        $account=(object)['id'=>$pin['account'],'business_profile'=>(object)['name'=>'Synthetic merchant'],'country'=>'GB','charges_enabled'=>true,'capabilities'=>(object)['card_payments'=>'active']];
        $domain=(object)['domain_name'=>$host,'enabled'=>true,'livemode'=>true,'apple_pay'=>(object)['status'=>'active'],'google_pay'=>(object)['status'=>'active']];
        $client=\Mockery::mock(\Stripe\StripeClient::class);
        $client->accounts=\Mockery::mock();
        $client->accounts->shouldReceive('retrieve')->andReturn($account);
        $client->paymentMethodDomains=\Mockery::mock();
        $client->paymentMethodDomains->shouldReceive('all')->andReturn((object)['data'=>[$domain]]);
        $this->partialMock(\App\Services\RaStripePaymentService::class,fn($m)=>$m->shouldReceive('clientForShop')->with(27,'live')->andReturn($client));
        config(['app.url'=>'https://pos.example.test','ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,
            'ra_stripe.checkout_enabled'=>true,'ra_financial.actions_enabled'=>true,'ra_stripe.website_checkout'=>true,
            'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.phonelabs_live_elements_account'=>'acct_Synthetic3',
            'ra_quick_models.targets'=>$host.'=27:31','ra_postcode.collection_rollout_pairs'=>$host.'=27']);
        $pay=app(\App\Services\RaCollectionOnlinePay::class);
        $this->assertArrayNotHasKey('store',$pay->normalOptions(27));
        $pay->assertNormalChoice(27,'store',null,null);
        $this->assertFalse($pay->available(27));
        DB::table('ra_stripe_settings')->insert(['ra_shop_id'=>27,'mode'=>'live','publishable_key'=>$pk,
            'secret_key_encrypted'=>Crypt::encryptString($secret),'enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
        foreach(['card','apple_pay','google_pay','klarna','pay_at_store'] as $method){
            DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>27,'mode'=>'live','method'=>$method,'enabled'=>1]);
            DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>27,'workflow'=>'repair','method'=>$method,'allowed'=>1]);
        }
        $check=fn()=>app(\App\Services\RaTestwebPaymentReview::class)->methods(27,'repair');
        $this->assertSame([],$check());
        foreach([[27=>$pin,26=>$pin],[27=>$pin,19=>$pin],[27=>['account'=>'acct_Synthetic3']+$pin],
                 [27=>['pk_sha256'=>str_repeat('0',64)]+$pin]] as $bad){
            config(['ra_postcode.reviewed_merchants'=>$bad]);
            $this->assertSame([],$check());
        }
        $unrelated=['account'=>'acct_Unrelated','pk_sha256'=>hash('sha256','unrelated')]+$pin;
        config(['ra_postcode.reviewed_merchants'=>[27=>$pin,19=>[],21=>'bad',22=>$unrelated,39=>$unrelated]]);
        $this->assertSame(['card'],$check());
        config(['ra_postcode.reviewed_merchants'=>[27=>$pin]]);
        $this->assertSame(['card'],$check());
        $this->assertSame([],app(\App\Services\RaTestwebPaymentReview::class)->methods(27,'buy'));
        $this->assertTrue(\App\Services\RaCollectionOnlinePay::normalEnabled(27));
        config(['ra_stripe.website_wallets'=>true]);
        DB::table('ra_website_wallets')->insert(['ra_shop_id'=>27,'mode'=>'live','config_id'=>'pmc_synthetic',
            'key_print'=>hash_hmac('sha256',$secret,config('app.key')),'apple_pay'=>true,'google_pay'=>false,'synced_at'=>now()]);
        $this->assertSame(['card','apple_pay'],$check());
        $account->capabilities->klarna_payments='active';
        DB::table('ra_website_wallets')->where('ra_shop_id',27)->update(['google_pay'=>true]);
        foreach (range(0,15) as $mask) {
            foreach (['card','klarna','apple_pay','google_pay'] as $i=>$method) {
                DB::table('ra_payment_method_settings')->where('ra_shop_id',27)->where('method',$method)
                    ->update(['enabled'=>(bool)($mask & (1 << $i))]);
            }
            $expected=[];
            if ($mask&1) $expected[]='card';
            if ($mask&2) $expected[]='klarna';
            if (($mask&5)===5) $expected[]='apple_pay';
            if (($mask&9)===9) $expected[]='google_pay';
            $this->assertSame($expected,$check(),'Switch combination '.$mask);
        }
        DB::table('ra_payment_method_settings')->where('ra_shop_id',27)->update(['enabled'=>false]);
        $this->assertSame([],$check());
        $this->assertFalse($pay->normalOptions(27)['store']['payAtStore']);
        DB::table('ra_payment_method_settings')->where('ra_shop_id',27)->update(['enabled'=>true]);
        $account->capabilities->klarna_payments='inactive';
        $domain->domain_name=self::PAIRS[3][0];
        $this->assertSame(['card'],$check());
        $account->business_profile->name='Unapproved merchant';
        $this->assertSame([],$check());
        $account->business_profile->name='Synthetic merchant';
        $account->charges_enabled=false;
        $this->assertSame([],$check());
        $account->charges_enabled=true;
        $account->id='acct_Synthetic3';
        $this->assertSame([],$check());
        $account->id=$pin['account'];
        foreach(['ra_stripe.live_enabled','ra_stripe.website_checkout','ra_financial.actions_enabled','ra_postcode.local_enabled'] as $key){
            config([$key=>false]);$this->assertSame([],$check());config([$key=>true]);
        }
        $this->bind(27,$host,30);$this->assertSame([],$check());
        $this->bind(27,substr($host,8));$this->assertSame([],$check());
        $this->bind(27,$host);
        DB::table('ra_payment_method_settings')->where('ra_shop_id',27)->where('method','card')->update(['enabled'=>false]);
        $this->assertSame([],$check());
    }
}
