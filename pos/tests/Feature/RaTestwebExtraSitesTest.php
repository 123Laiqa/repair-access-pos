<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaCollectionWindows;
use App\Services\RaLocalPostcodeLookup;
use App\Services\RaQuickModels;
use App\Services\RaTestwebPaymentReview;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// A new shop's test website gets the shared Phone Labs journey from one setting, with no release.
final class RaTestwebExtraSitesTest extends TestCase
{
    use RefreshDatabase;

    private const HOST='testweb.sample-shop.example';
    private const SECRET='synthetic-extra-site';
    private const LINE=self::HOST.'=190:290';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach ([[190,290],[191,291],[19,23]] as [$shop,$branch]) {
            RaShop::query()->forceCreate(['id'=>$shop,'name'=>'Fixture '.$shop,'slug'=>'fixture-'.$shop,'contact_email'=>'s'.$shop.'@example.test','status'=>'approved']);
            RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$shop,'name'=>'Main','is_active'=>true]);
        }
        foreach ([self::HOST=>[190,290],'sample-shop.example'=>[190,290],'testweb.second.example'=>[191,291],'testweb.5gconnect.co.uk'=>[19,null]] as $host=>[$shop,$branch])
            DB::table('ra_frontend_sites')->insert(['host'=>$host,'slug'=>str_replace('.','-',$host),'ra_shop_id'=>$shop,'default_branch_id'=>$branch,
                'secret'=>Crypt::encryptString(self::SECRET),'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        config(['ra_website_home.enabled'=>true,'ra_website_home.repair_modes_enabled'=>true,'ra_quick_models.phonelabs'=>false,'ra_quick_models.full_name'=>true,
            'ra_quick_models.checkout_sites'=>['testweb.5gconnect.co.uk'=>[19,23]],'ra_quick_models.targets'=>'testweb.5gconnect.co.uk=19:23',
            'ra_postcode.local_enabled'=>true,'ra_postcode.local_shops'=>RaLocalPostcodeLookup::TESTWEB_BATCH,'ra_postcode.collection_windows_enabled'=>true,
            'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.collection_rollout_pairs'=>'']);
        RaFrontendSites::forgetInstalled();
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function visit(string $host, string $uri='/', array $body=[]): \Illuminate\Testing\TestResponse
    {
        StorefrontTenant::reset(); $this->flushHeaders();
        $ts=(string)time();
        $sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,$body?'POST':'GET',$uri,'203.0.113.9'),self::SECRET);
        $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.$host]);
        $url='https://pos-origin.phonelabsburnley.co.uk'.$uri;
        return $body ? $this->postJson($url,$body) : $this->get($url);
    }

    public function test_one_mistake_closes_the_whole_list_and_audited_sites_cannot_be_redefined(): void
    {
        $this->assertSame([],RaQuickModels::extraSites());
        $this->assertSame(RaQuickModels::VERIFIED,RaQuickModels::sites());
        $this->assertSame([self::HOST=>[190,290],'testweb.second.example'=>[191,291]],RaQuickModels::extraSites(self::LINE.',testweb.second.example=191:291'));
        foreach (['off','sample-shop.example=190:290','testweb.sample-shop.example=0190:290',self::HOST.'=190',self::HOST.'=190:0',self::LINE.',',self::LINE.' ',
            self::LINE.','.self::LINE,self::LINE.',testweb.second.example=190:290','testweb.phonelabs.co.uk=190:290','testweb.other.example=3:4',
            'testweb.other.example=26:30',self::LINE.',testweb.UPPER.example=191:291',self::HOST.':443=190:290','all','*'] as $bad)
            $this->assertSame([],RaQuickModels::extraSites($bad),$bad);
    }

    public function test_an_added_site_gets_the_shared_journey_and_nothing_else_changes(): void
    {
        $before=$this->visit('testweb.5gconnect.co.uk')->assertOk()->assertSee('raq-picker',false)->getContent();
        $this->visit(self::HOST)->assertOk()->assertDontSee('raq-picker',false)->assertDontSee('function raCollectionPopup()',false);
        $this->assertFalse(RaCollectionWindows::settingsEnabled(190));
        config(['ra_quick_models.extra_sites'=>self::LINE]);
        $this->visit(self::HOST)->assertOk()->assertSee('raq-picker',false)
            ->assertSee('Full name',false)->assertDontSee('First name *',false)->assertSee('function raCollectionPopup()',false);
        $this->assertTrue(RaCollectionWindows::settingsEnabled(190));
        $this->assertTrue(RaQuickModels::checkoutShop(190));
        $this->assertTrue(RaTestwebPaymentReview::candidate(190));
        $this->assertFalse(RaTestwebPaymentReview::scoped(190)); // no payment until this owner confirms this shop's account
        foreach (['sample-shop.example','testweb.second.example'] as $host)
            $this->visit($host)->assertOk()->assertDontSee('raq-picker',false)->assertDontSee('function raCollectionPopup()',false);
        $strip=fn(string $h)=>preg_replace(['/nonce="[^"]+"/','/[a-f0-9]{32,}|[A-Za-z0-9+\/=_-]{40,}/'],'',$h);
        $after=$this->visit('testweb.5gconnect.co.uk')->getContent();
        $this->assertSame($strip($before),$strip($after));
    }

    public function test_one_shop_with_two_branch_websites_measures_and_books_from_each_websites_own_branch(): void
    {
        // Branch 290 is the shop's main branch; 292 is about 20 miles away with its own website.
        DB::table('ra_branches')->where('id',290)->update(['latitude'=>53.789,'longitude'=>-2.24]);
        RaBranch::query()->forceCreate(['id'=>292,'ra_shop_id'=>190,'name'=>'Second','is_active'=>true,'latitude'=>54.079,'longitude'=>-2.24]);
        DB::table('ra_shops')->where('id',190)->update(['main_branch_id'=>290]);
        DB::table('ra_frontend_sites')->where('host','testweb.second.example')->update(['ra_shop_id'=>190,'default_branch_id'=>292]);
        RaFrontendSites::forgetInstalled();
        Http::fake(['https://lookup.xyzmart.shop/*'=>function ($r) {
            parse_str(parse_url($r->url(),PHP_URL_QUERY)??'',$q);
            $pc=RaLocalPostcodeLookup::format($q['postcode']??'');
            return Http::response(['status'=>'ok','source'=>'local_index','postcode'=>$pc,'postcode_unverified'=>false,'manual_entry'=>true,'addresses'=>[],
                'postcode_location'=>['latitude'=>$pc==='HG4 1AA'?54.079:53.789,'longitude'=>-2.24,'source'=>'ONSPD_NOV_2026_GB','approximate'=>true]],200);
        }]);
        $svc=app(\App\Services\RaServiceQuote::class);
        $svc->saveMethods(190,['repair'=>['in_store'=>['enabled'=>true,'charge_enabled'=>false],'collection'=>['enabled'=>true,'charge_enabled'=>true]]]);
        $svc->saveBands(190,'collect_my_device',[['min'=>0,'max'=>3,'price'=>'4.25']]);
        config(['ra_quick_models.extra_sites'=>self::LINE.',testweb.second.example=190:292','ra_postcode.dataset_epoch'=>'fixture-two-branches']);
        foreach ([self::HOST=>[290,'BB11 1AA','HG4 1AA'],'testweb.second.example'=>[292,'HG4 1AA','BB11 1AA']] as $host=>[$branch,$near,$far]) {
            $this->visit($host)->assertOk()->assertSee('function raCollectionPopup()',false);
            $ask=fn($pc)=>$this->visit($host,'/shop-request.php',['action'=>'repair_quote','method'=>'collect','address'=>['postcode'=>$pc,'town'=>'']]);
            $ask($near)->assertOk()->assertJsonPath('available',true)->assertJsonPath('feePence',425);
            $ask($far)->assertOk()->assertJsonPath('available',false)->assertJsonPath('reason_code','outside_service_area');
            $from=now('Europe/London')->addDay()->format('Y-m-d');
            foreach ([290,292] as $asked) {
                $times=$this->visit($host,'/shop-catalogue.php?times=1&branch='.$asked.'&from='.$from)->assertOk();
                $asked===$branch ? $times->assertJsonStructure(['collection_windows'=>['version','days']]) : $times->assertJsonMissingPath('collection_windows');
            }
        }
        StorefrontTenant::reset();
        $this->assertSame(290,RaQuickModels::repairBranch(190)); // outside those websites nothing changes
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
    }

    public function test_the_saved_site_shop_and_branch_must_agree(): void
    {
        $off=fn()=>$this->visit(self::HOST)->assertDontSee('raq-picker',false);
        foreach (['190:291','191:290','191:291'] as $wrong) { config(['ra_quick_models.extra_sites'=>self::HOST.'='.$wrong]); $off(); }
        config(['ra_quick_models.extra_sites'=>self::LINE]);
        $site=fn()=>DB::table('ra_frontend_sites')->where('host',self::HOST);
        $this->visit(self::HOST)->assertSee('raq-picker',false);
        foreach ([['preview_only'=>true],['storefront_enabled'=>false],['status'=>'disabled'],['default_branch_id'=>null]] as $change) {
            $old=(array)$site()->first(array_keys($change));
            $site()->update($change); RaFrontendSites::forgetInstalled(); $off(); $site()->update($old); RaFrontendSites::forgetInstalled();
        }
        DB::table('ra_branches')->where('id',290)->update(['is_active'=>false]); $off();
    }

    public function test_a_payment_already_taken_still_settles_after_the_site_is_removed_from_the_setting(): void
    {
        $this->assertTrue(RaQuickModels::recordedSite(self::HOST,190,290));
        $this->assertFalse(RaQuickModels::recordedSite(self::HOST,191,291));
        $this->assertFalse(RaQuickModels::recordedSite(self::HOST,190,291));
        $this->assertFalse(RaQuickModels::recordedSite('sample-shop.example',190,290));
        $this->assertFalse(RaQuickModels::recordedSite('testweb.5gconnect.co.uk',190,290));
        $this->assertTrue(RaQuickModels::recordedSite('testweb.5gconnect.co.uk',19,23));
    }
}
