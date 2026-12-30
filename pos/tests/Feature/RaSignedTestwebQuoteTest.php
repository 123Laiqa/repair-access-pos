<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\ShopRepairQuotations as Quotes;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RaSignedTestwebQuoteTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'isolated-quote-test-fixture';
    private const PATH = '/storefront/account/repair-quotations';
    private const FIRST = 'testweb.ifixrepairs.co.uk';
    private const SECOND = 'testweb.mobileboothsheffield.co.uk';
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        foreach ([21=>25,27=>31,90=>91] as $shop=>$branch) {
            RaShop::query()->forceCreate(['id'=>$shop, 'name'=>'Quote Fixture '.$shop,'slug'=>'quote-fixture-'.$shop,
                'contact_email'=>'shop'.$shop.'@example.test','status'=>'approved']);
            RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$shop,'name'=>'Main Branch '.$shop,'is_active'=>true]);
            RaBranch::query()->forceCreate(['id'=>$branch+100,'ra_shop_id'=>$shop,'name'=>'Second Branch '.$shop,'is_active'=>true]);
            $stamp = ['created_at'=>now(),'updated_at'=>now()];
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id'=>$shop,'name'=>'Phones']+$stamp);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id'=>$shop,'device_type_id'=>$type,'name'=>'Fixture']+$stamp);
            $model = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id'=>$shop,'brand'=>'Fixture','model'=>'Device '.$shop,
                'active'=>true,'device_type_id'=>$type,'device_brand_id'=>$brand]+$stamp);
            $offer = DB::table(Quotes::OFFERS)->insertGetId(['ra_shop_id'=>$shop,'device_id'=>$model,
                'service'=>'Quote service '.$shop,'service_key'=>'quote-'.$shop,'published'=>true]+$stamp);
            $this->records[$shop]=['branch'=>$branch,'model'=>$model,'offer'=>$offer];
            $this->assertTrue(Quotes::repairWebsiteEnabled($shop));
        }
        foreach ([self::FIRST=>[21,null],self::SECOND=>[27,31],'testweb.quote-alias.example'=>[21,25],'testweb.other-quote.example'=>[90,91]] as $host=>[$shop,$branch]) {
            DB::table('ra_frontend_sites')->insert(['host'=>$host,'slug'=>str_replace('.','-',$host),'ra_shop_id'=>$shop,
                'default_branch_id'=>$branch,'secret'=>Crypt::encryptString(self::SECRET),'status'=>'active',
                'storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        }
        RaFrontendSites::forgetInstalled();
        StorefrontTenant::reset();
    }

    private function signed(string $host, string $method='GET', string $uri=self::PATH, array $data=[], bool $valid=true)
    {
        $this->flushHeaders();
        $ts=(string)time();
        $sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,$method,$uri,'203.0.113.9'),self::SECRET);
        $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$valid?$sig:'invalid','X-RA-Client-IP'=>'203.0.113.9']);
        $url='https://pos-origin.phonelabsburnley.co.uk'.$uri;
        $response=$method==='GET'?$this->get($url):$this->post($url,$data);
        $this->assertFalse(StorefrontTenant::bound());
        return $response;
    }

    private function modelPath(int $shop): string
    {
        return self::PATH.'?model='.$this->records[$shop]['model'];
    }

    private function payload(int $shop): array
    {
        return ['branch'=>$this->records[$shop]['branch'],'offer'=>$this->records[$shop]['offer'],
            'name'=>'Synthetic Tester','email'=>'fixture@example.test','message'=>'Rollback fixture only','request_key'=>(string) Str::uuid()];
    }

    private function assertNoNotifications(): void
    {
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
    }

    public function test_exact_signed_pages_use_the_correct_branch_and_have_no_submission_side_effects(): void
    {
        foreach ([self::FIRST=>21,self::SECOND=>27] as $host=>$shop) {
            $other=$shop===21?27:21;
            $this->signed($host)->assertOk()->assertSee('Quote Fixture '.$shop)->assertSee('Device '.$shop)
                ->assertDontSee('Device '.$other)->assertHeader('X-Repair-Access-Portal','storefront')
                ->assertHeader('X-Robots-Tag','noindex, nofollow');
            $this->signed($host,'GET',$this->modelPath($shop))->assertOk()
                ->assertSee('Quote service '.$shop)->assertSee('Main Branch '.$shop)
                ->assertDontSee('Second Branch '.$shop)->assertDontSee('Main Branch '.$other)
                ->assertSee('href="/">Return to shop',false)->assertSee('Full name')
                ->assertSee('name="_token"',false);
            $this->signed($host,'GET',$this->modelPath($other))->assertNotFound();
        }
        $this->assertDatabaseCount(Quotes::REQUESTS,0);
        $this->assertNoNotifications();
    }

    public function test_unsigned_aliases_and_other_routes_stay_closed(): void
    {
        $this->get('https://'.self::FIRST.self::PATH)->assertNotFound();
        $this->get('http://'.self::SECOND.self::PATH)->assertNotFound();
        $this->signed(self::FIRST,'GET',self::PATH,[],false)->assertForbidden();
        foreach (['testweb.quote-alias.example','testweb.other-quote.example'] as $host) {
            $this->signed($host)->assertNotFound();
            $this->signed($host,'POST',self::PATH,$this->payload(21))->assertNotFound();
        }
        $this->signed(self::FIRST,'POST','/storefront/account/trade/order',[])->assertNotFound();
        $this->assertDatabaseCount(Quotes::REQUESTS,0);
        $this->assertNoNotifications();
    }

    public function test_binding_changes_and_no_published_offer_fail_closed(): void
    {
        $site=DB::table('ra_frontend_sites')->where('host',self::SECOND);
        $site->update(['ra_shop_id'=>90,'default_branch_id'=>91]);
        $this->signed(self::SECOND)->assertNotFound();
        $site->update(['ra_shop_id'=>27,'default_branch_id'=>131]);
        $this->signed(self::SECOND)->assertNotFound();
        $site->update(['default_branch_id'=>31,'preview_only'=>true]);
        $this->signed(self::SECOND)->assertNotFound();
        $this->signed(self::SECOND,'POST',self::PATH,$this->payload(27))->assertForbidden();
        $site->update(['preview_only'=>false,'storefront_enabled'=>false]);
        $this->signed(self::SECOND)->assertNotFound();
        $site->update(['storefront_enabled'=>true]);
        DB::table(Quotes::OFFERS)->where('ra_shop_id',27)->update(['published'=>false]);
        $this->signed(self::SECOND)->assertNotFound();
        $this->signed(self::SECOND,'POST',self::PATH,$this->payload(27))->assertNotFound();
        DB::table(Quotes::OFFERS)->where('ra_shop_id',27)->update(['published'=>true]);
        DB::table(Quotes::HIDDEN)->insert(['ra_shop_id'=>27,'device_id'=>$this->records[27]['model']]);
        $this->signed(self::SECOND)->assertNotFound();
        $this->signed(self::FIRST)->assertOk();
        $this->assertDatabaseCount(Quotes::REQUESTS,0);
        $this->assertNoNotifications();
    }

    public function test_existing_registered_main_domain_behaviour_is_unchanged_and_collisions_rejected(): void
    {
        DB::table('ra_storefront_domains')->insert(['domain'=>'registered-quote.example','ra_shop_id'=>21,'default_branch_id'=>25]);
        $this->get('https://registered-quote.example'.$this->modelPath(21))->assertOk()
            ->assertSee('href="/shop/">Return to shop',false)->assertSee('Your name')->assertSee('Second Branch 21');
        DB::table('ra_storefront_domains')->insert(['domain'=>self::FIRST,'ra_shop_id'=>27,'default_branch_id'=>31]);
        $this->signed(self::FIRST)->assertNotFound();
        $this->get('https://'.self::FIRST.self::PATH)->assertNotFound();
        $this->assertDatabaseCount(Quotes::REQUESTS,0);
        $this->assertNoNotifications();
    }

    public function test_synthetic_submissions_are_tenant_branch_offer_scoped_and_idempotent(): void
    {
        $data=$this->payload(21);
        $this->signed(self::FIRST,'POST',$this->modelPath(21),array_replace($data,['branch'=>125]))->assertNotFound();
        $this->signed(self::FIRST,'POST',$this->modelPath(21),array_replace($data,['branch'=>31]))->assertNotFound();
        $this->signed(self::FIRST,'POST',$this->modelPath(21),array_replace($data,['offer'=>$this->records[27]['offer']]))->assertNotFound();
        $this->signed(self::FIRST,'POST',$this->modelPath(27),$data)->assertNotFound();
        $this->assertDatabaseCount(Quotes::REQUESTS,0);
        $this->signed(self::FIRST,'POST',$this->modelPath(21),$data)->assertStatus(303)
            ->assertRedirect('https://'.self::FIRST.self::PATH);
        $this->signed(self::FIRST,'POST',$this->modelPath(21),$data)->assertStatus(303);
        $this->assertDatabaseCount(Quotes::REQUESTS,1);
        $this->assertDatabaseHas(Quotes::REQUESTS,['ra_shop_id'=>21,'ra_branch_id'=>25,'offer_id'=>$data['offer'],
            'request_key'=>$data['request_key'],'customer_email'=>'fixture@example.test']);
        $this->signed(self::FIRST,'POST',$this->modelPath(21),array_replace($data,['message'=>'Altered']))->assertStatus(302);
        $this->assertDatabaseCount(Quotes::REQUESTS,1);
        $other=$this->payload(27);
        $this->signed(self::SECOND,'POST',$this->modelPath(27),$other)->assertStatus(303);
        $this->assertDatabaseHas(Quotes::REQUESTS,['ra_shop_id'=>27,'ra_branch_id'=>31,'offer_id'=>$other['offer']]);
        $this->assertDatabaseCount(Quotes::REQUESTS,2);
        $this->assertNoNotifications();
    }

    public function test_missing_csrf_token_is_rejected_by_real_middleware(): void
    {
        // Laravel normally bypasses CSRF when running unit tests. Force the real check here.
        $this->app->bind(ValidateCsrfToken::class,fn($app)=>new class($app,$app['encrypter']) extends ValidateCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $this->signed(self::FIRST,'POST',$this->modelPath(21),$this->payload(21))->assertStatus(419);
        $this->assertDatabaseCount(Quotes::REQUESTS,0);
        $this->assertNoNotifications();
    }
}
