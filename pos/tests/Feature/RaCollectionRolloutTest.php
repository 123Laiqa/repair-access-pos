<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaCollectionRollout;
use App\Services\RaLocalBookingPage;
use App\Services\RaStorefrontThemes;
use App\Services\StorefrontRequests;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RaCollectionRolloutTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;

    private const A='testweb.rollout-alpha.example';
    private const B='testweb.rollout-beta.example';
    private const MAIN='rollout-alpha.example';
    private const SECRET='fixture-only-secret';
    private array $branches=[];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([301=>'alpha',302=>'beta'] as $id=>$name) {
            RaShop::query()->forceCreate(['id'=>$id,'name'=>$name,'slug'=>$name,'contact_email'=>$name.'@example.test','status'=>'approved']);
            $b=RaBranch::create(['ra_shop_id'=>$id,'name'=>'Main','is_active'=>true]);
            $this->branches[$id]=(int)$b->id;
        }
        foreach ([self::A=>301,self::B=>302,self::MAIN=>301] as $host=>$id) {
            DB::table('ra_frontend_sites')->insert(['host'=>$host,'slug'=>str_replace('.','-',$host),'ra_shop_id'=>$id,
                'default_branch_id'=>$this->branches[$id],'secret'=>Crypt::encryptString(self::SECRET),'status'=>'active',
                'storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        }
        config(['ra_postcode.collection_payment_shop'=>0,'ra_postcode.collection_payment_host'=>'',
            'ra_postcode.local_enabled'=>true,'ra_postcode.local_shops'=>'301,302',
            'ra_postcode.collection_rollout_pairs'=>self::A.'=301,'.self::B.'=302',
            'ra_postcode.collection_payment_enabled'=>false,'ra_website_home.enabled'=>true,'ra_website_home.repair_modes_enabled'=>true]);
    }

    protected function tearDown(): void
    {
        $this->collectionScope(null);
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function bind(int $shop,string $host): void
    {
        $this->collectionScope($host);
        StorefrontTenant::use($shop,$this->branches[$shop],$host);
    }

    public function test_exact_pair_and_authenticated_bound_context_are_required(): void
    {
        $this->bind(301,self::A);
        $this->assertTrue(RaCollectionRollout::eligible(301));
        $this->assertFalse(RaCollectionRollout::eligible(302));
        $this->bind(302,self::B);
        $this->assertTrue(RaCollectionRollout::eligible(302));
        $this->bind(301,self::B); // mismatched signed site's tenant not trusted
        $this->assertFalse(RaCollectionRollout::eligible(301));
        $this->bind(301,self::A);
        request()->attributes->remove(\App\Support\RaDedicatedStorefront::ORIGIN);
        $this->assertFalse(RaCollectionRollout::eligible(301));
        $this->collectionScope(null);
        $this->assertFalse(RaCollectionRollout::eligible(301));
        $this->bind(301,self::MAIN);
        $this->assertFalse(RaCollectionRollout::eligible(301));
        $this->bind(301,self::A);
        DB::table('ra_frontend_sites')->where('host',self::A)->update(['preview_only'=>true]);
        $this->assertFalse(RaCollectionRollout::eligible(301));
        DB::table('ra_frontend_sites')->where('host',self::A)->update(['preview_only'=>false,'storefront_enabled'=>false]);
        $this->assertFalse(RaCollectionRollout::eligible(301));
        DB::table('ra_frontend_sites')->where('host',self::A)->update(['storefront_enabled'=>true,'status'=>'disabled']);
        $this->assertFalse(RaCollectionRollout::eligible(301));
        // Existing holds can still be reconciled even if release is rolled back.
        config(['ra_postcode.collection_rollout_pairs'=>'']);
        $this->assertSame([],RaCollectionRollout::pairs());
        $this->assertTrue(RaCollectionRollout::recordedHost(301,self::A));
        $this->assertFalse(RaCollectionRollout::recordedHost(302,self::A));
        $this->assertFalse(RaCollectionRollout::recordedHost(301,self::MAIN));
    }

    public function test_invalid_entries_and_conflicting_tenants_cannot_enrol(): void
    {
        config(['ra_postcode.collection_rollout_pairs'=>implode(',',[
            self::A.'=301',self::A.'=302',self::MAIN.'=301','www.'.self::B.'=302',self::B.':443=302',
            'https://'.self::B.'=302','testweb.example.com=all','testweb.example.net=0',self::B.'=302'
        ])]);
        $this->assertSame([self::B=>302],RaCollectionRollout::pairs());
    }

    public function test_signed_http_get_enrolment_for_two_shops_and_excludes_main_or_preview(): void
    {
        RaFrontendSites::forgetInstalled();
        $go=function(string $host){
            $this->flushHeaders();
            $ts=(string)time();
            $sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,'GET','/','203.0.113.9'),self::SECRET);
            return $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9'])
                ->get('https://pos-origin.phonelabsburnley.co.uk/');
        };
        $go(self::A)->assertOk()->assertSee('function raCollectionPopup()',false);
        $go(self::B)->assertOk()->assertSee('function raCollectionPopup()',false);
        $go(self::MAIN)->assertOk()->assertDontSee('function raCollectionPopup()',false);
        DB::table('ra_frontend_sites')->where('host',self::B)->update(['preview_only'=>true]);
        $go(self::B)->assertOk()->assertDontSee('function raCollectionPopup()',false);
        config(['ra_postcode.collection_rollout_pairs'=>self::B.'=302']);
        $go(self::A)->assertOk()->assertDontSee('function raCollectionPopup()',false);
    }

    public function test_every_ready_native_theme_injects_core_contract_and_legacy_is_unchanged(): void
    {
        config(['ra_storefront_themes.own_look_enabled'=>true,'ra_storefront_themes.spt_designs_enabled'=>true,
            'ra_storefront_themes.layout_designs_enabled'=>true,'ra_accessories_theme.enabled'=>true]);
        $this->bind(301,self::A);
        $native=0; $legacy=[]; $packaging=0;
        foreach (RaStorefrontThemes::all() as $t) {
            if ($t['status']!=='ready') { $packaging++; continue; }
            $html=RaStorefrontThemes::template($t);
            $this->assertNotNull($html,$t['slug']);
            $this->assertStringContainsString('Full name',$html,$t['slug']);
            $this->assertStringNotContainsString('First name',$html,$t['slug']);
            $this->assertStringNotContainsString('Last name',$html,$t['slug']);
            $got=RaLocalBookingPage::apply($html,301);
            if ($t['template']==='core:dedicated-shop') {
                $native++;
                $this->assertSame(1,substr_count($got,'function raCollectionPopup()'),$t['slug']);
                $this->assertSame(1,substr_count($got,'d.collection_payment=S.collectionPaymentChoice'),$t['slug']);
                $this->assertStringNotContainsString('__RA_LOCAL_BOOKING__',$got,$t['slug']);
                // Test every rendered text/skin/layout, without overriding the theme's only_shop access check.
                $this->assertStringContainsString('function header()',$got,$t['slug']);
                $this->assertStringContainsString('name:String(S.form.fullName',$got,$t['slug']);
                $this->assertStringNotContainsString('S.form.last',$got,$t['slug']);
            } else {
                $legacy[]=$t['slug'];
                $this->assertSame($html,$got,$t['slug']);
            }
        }
        fwrite(STDERR,"\nTheme rollout matrix: native={$native}; standalone=".implode(',',$legacy)."; packaging={$packaging}\n");
        $this->assertSame(72,$native);
        $this->assertContains('phonelabs-v3',$legacy);
        $this->assertContains('accessories',$legacy);
    }

    public function test_explicit_disabled_store_cannot_create_new_request(): void
    {
        $this->bind(301,self::A);
        app(\App\Services\RaServiceQuote::class)->saveMethods(301,['repair'=>['in_store'=>['enabled'=>0],'postal'=>['enabled'=>0],
            'collection'=>['enabled'=>0],'on_site'=>['enabled'=>0]]]);
        try {
            StorefrontRequests::submit(['key'=>(string)\Illuminate\Support\Str::uuid(),'type'=>'repair','name'=>'Fixture Only',
                'email'=>'nothing@example.test','phone'=>'07700900123','terms'=>true,'method'=>'store','branch'=>$this->branches[301],
                'model'=>'repair-1','service'=>'Screen','total'=>9000,'visit'=>'walk-in']);
            $this->fail('A disabled store visit must not create a booking');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('This repair option is not available',implode(' ',collect($e->errors())->flatten()->all()));
        }
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        $this->assertSame(0,DB::table('ra_public_repair_requests')->count());
    }
}
