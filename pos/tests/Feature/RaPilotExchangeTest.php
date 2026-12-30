<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaTradeConditions;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontRequests;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaPilotExchangeTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'testweb.phonelabs.co.uk';
    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private int $branch;
    private int $device;
    private int $case;
    private int $offer;
    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_exchange.enabled'=>true,'ra_exchange.reconcile'=>false,'ra_phone_trade.shops'=>'3','ra_financial.actions_enabled'=>true,'ra_stripe.mode'=>'test']);
        config(['ra_postcode.local_enabled'=>true,'ra_postcode.local_shops'=>'3',
            'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.repair_website_payment_enabled'=>true,
            'ra_postcode.inline_elements_enabled'=>true,'ra_postcode.inline_elements_pairs'=>self::HOST.'=3']);
        RaFrontendSites::forgetInstalled();
        $now = ['created_at'=>now(),'updated_at'=>now()];
        $tenant = ['ra_shop_id'=>3];
        DB::table('ra_shops')->insert(['id'=>3,'name'=>'Pilot','slug'=>'pilot','contact_email'=>'pilot@example.test','status'=>'approved']+$now);
        $this->branch = DB::table('ra_branches')->insertGetId($tenant+['id'=>4,'name'=>'Main','is_active'=>1]+$now);
        $site = $tenant+['default_branch_id'=>$this->branch]+$now;
        DB::table('ra_frontend_sites')->insert($site+['host'=>self::HOST,'slug'=>'pilot','secret'=>Crypt::encryptString('local-only'),
            'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'assets_version'=>1]);
        DB::table('ra_storefront_domains')->insert($site+['domain'=>self::HOST]);
        $this->actor = User::query()->forceCreate($tenant+['name'=>'Owner','email'=>'owner@example.test','password'=>bcrypt('test'),'ra_role'=>'owner','ra_status'=>'active'])->id;
        $type = DB::table('ra_device_types')->insertGetId($tenant+['name'=>'Phone']+$now);
        $brand = DB::table('ra_device_brands')->insertGetId($tenant+['device_type_id'=>$type,'name'=>'Example']+$now);
        $model = DB::table('ra_catalog_devices')->insertGetId($tenant+['device_type_id'=>$type,'device_brand_id'=>$brand,
            'device_type'=>'Phone','brand'=>'Example','model'=>'Example Phone','active'=>1]+$now);
        $conditions = app(RaTradeConditions::class);
        $good = $conditions->save(3,$this->actor,['name'=>'Good','bullets'=>'Works fully','scope_mode'=>'global','scopes'=>[]]);
        $this->offer = DB::table('ra_sell_valuations')->insertGetId($tenant+['device_id'=>$model,'storage_gb'=>128,'offer_pence'=>9000,
            'publish_website'=>true,'active'=>1]+$conditions->valuationFields(3,$model,$good,['storage_gb'=>128,'memory_gb'=>null,'colour'=>''])+$now);
        foreach (['buy'=>10000,'accessories'=>1200] as $channel=>$price) {
            $id = DB::table('ra_products')->insertGetId($tenant+['sku'=>$channel,'name'=>$channel==='buy'?'Example Phone':'Matching case',
                'price_pence'=>$price,'cost_pence'=>100,'vat_bps'=>2000,'serialized'=>false,'is_active'=>true,'publish_website'=>true]+$now);
            $cat = DB::table('ra_catalog_categories')->insertGetId($tenant+['name'=>$channel==='buy'?'Mobile Phones':'Cases','channel'=>$channel,'active'=>true]+$now);
            DB::table('ra_catalog_product_details')->insert($tenant+['product_id'=>$id,'category_id'=>$cat,'channel'=>$channel,'device_id'=>$channel==='buy'?$model:null]+$now);
            DB::table('ra_stocks')->insert($tenant+['ra_branch_id'=>$this->branch,'ra_product_id'=>$id,'quantity'=>1]+$now);
            if ($channel==='buy') $this->device = $id;
            else $this->case = $id;
        }
        DB::table('ra_accessory_model_links')->insert($tenant+['product_id'=>$this->case,'device_id'=>$model]);
        DB::table('ra_payment_method_settings')->insert($tenant+['mode'=>'test','method'=>'pay_at_store','enabled'=>1]+$now);
        DB::table('ra_workflow_payment_methods')->insert($tenant+['workflow'=>'buy','method'=>'pay_at_store','allowed'=>1]+$now);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function signed(string $method, string $uri, string $host=self::HOST): array
    {
        $ts = (string)time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts,$host,$method,$uri,'203.0.113.9'),'local-only');
        return ['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$sig,'X-RA-Client-IP'=>'203.0.113.9','Origin'=>'https://'.$host];
    }

    private function sendBasket(array $data)
    {
        $this->flushHeaders();
        return $this->withHeaders($this->signed('POST','/shop-request.php'))->postJson(self::ORIGIN.'/shop-request.php',$data);
    }

    private function basket(int $net): array
    {
        DB::table('ra_sell_valuations')->where('id',$this->offer)->update(['offer_pence'=>11200-$net]);
        StorefrontTenant::use(3,$this->branch,self::HOST);
        $trade = StorefrontCatalogue::selectedTradeOffer('sell-'.$this->offer);
        StorefrontTenant::reset();
        return ['type'=>'exchange','key'=>(string)Str::uuid(),'method'=>'store','branch'=>$this->branch,
            'name'=>'Test Person','phone'=>'07700900001','email'=>'person@example.test','terms'=>true,'ownership'=>true,
            'model'=>$trade['id'],'condition_id'=>$trade['conditionId'],'offer_version'=>$trade['offerVersion'],
            'items'=>[['id'=>'stock-'.$this->device,'qty'=>1,'price'=>10000],['id'=>'stock-'.$this->case,'qty'=>1,'price'=>1200]],
            'net_pence'=>$net,'choice'=>$net>0?'pay_at_store':($net<0?'bank':null)];
    }

    public function test_signed_exchange_replay_balance_and_release(): void
    {
        foreach ([2200,-500,0] as $net) {
            $data = $this->basket($net);
            $response = $this->sendBasket($data)->assertOk()->assertJsonPath('net_pence',$net)
                ->assertJsonPath('choice',$data['choice'])->assertJsonPath('status','pending_inspection')
                ->assertJsonPath('trade.condition','Good')->assertJsonMissingPath('payUrl');
            $this->sendBasket($data)->assertExactJson($response->json());
            $this->sendBasket(['name'=>'Changed']+$data)->assertStatus(422);
            $this->sendBasket(['key'=>(string)Str::uuid()]+$data)->assertStatus(422);
            $this->assertSame(0, (int)DB::table('ra_stocks')->sum('quantity'));
            $row = StorefrontRequests::table()->where('reference',$response->json('ref'));
            $this->assertSame(max(0,$net),(int)$row->value('total_pence'));
            for ($i=0;$i<2;$i++) DB::transaction(fn()=>\App\Services\RaPilotExchange::cancel($row->lockForUpdate()->first(),$this->actor));
            $this->assertSame(2, (int)DB::table('ra_stocks')->sum('quantity'));
            $this->sendBasket($data)->assertJsonPath('status','cancelled');
        }
        $this->assertSame(3,StorefrontRequests::table()->count());
    }

    public function test_staff_inspection_changes_only_the_amount_due_state(): void
    {
        foreach ([2200=>'payment_due',-500=>'payout_due',0=>'even_ready'] as $net=>$status) {
            $ref = $this->sendBasket($this->basket($net))->assertOk()->json('ref');
            $row = StorefrontRequests::table()->where('reference',$ref)->first();
            $this->flushHeaders();
            $this->app['url']->forceRootUrl(config('app.url'));
            $this->actingAs(User::findOrFail($this->actor))->get(route('ra.storefront.inbox'))->assertOk()->assertSee($ref);
            $url = route('ra.storefront.update',$row->id);
            $this->post($url,['decision'=>'confirm_inspection','serial'=>'350000000000014','id_checked'=>true])->assertRedirect();
            $this->assertSame($status,StorefrontRequests::table()->find($row->id)->status);
            $this->assertSame(0,(int)DB::table('ra_stocks')->sum('quantity'));
            $this->post($url,['decision'=>'cancelled'])->assertRedirect();
            $this->assertSame(2,(int)DB::table('ra_stocks')->sum('quantity'));
        }
    }

    public function test_invalid_inputs_do_not_reserve_stock(): void
    {
        $data = $this->basket(2200);
        foreach ([['branch'=>9999],['net_pence'=>0],['choice'=>'card'],['condition_id'=>999],['offer_version'=>str_repeat('0',64)],
            ['items'=>array_merge($data['items'],$data['items'])],['ownership'=>false],['method'=>'delivery']] as $bad) {
            $this->sendBasket($bad+$data)->assertStatus(422);
        }
        config(['ra_postcode.collection_payment_shop'=>27]);
        $this->sendBasket($data)->assertStatus(422);
        config(['ra_postcode.collection_payment_shop'=>3]);
        $edited = $data;
        $edited['items'][0]['price']--;
        $this->sendBasket($edited)->assertStatus(422);
        DB::table('ra_sell_valuations')->where('id',$this->offer)->update(['offer_pence'=>8999]);
        $this->sendBasket($data)->assertStatus(422);
        DB::table('ra_sell_valuations')->where('id',$this->offer)->update(['offer_pence'=>9000]);
        DB::table('ra_accessory_model_links')->delete();
        $this->sendBasket($data)->assertStatus(422);
        $this->assertSame(0,StorefrontRequests::table()->count());
        $this->assertSame(2,(int)DB::table('ra_stocks')->sum('quantity'));
    }

    public function test_signed_nonpilot_host_has_neither_exchange_ui_nor_checkout(): void
    {
        $data = $this->basket(2200);
        $host = 'testweb.other.example';
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['host'=>$host]);
        DB::table('ra_storefront_domains')->where('domain',self::HOST)->update(['domain'=>$host]);
        config(['ra_postcode.collection_rollout_pairs'=>$host.'=3']);
        $this->withHeaders($this->signed('GET','/',$host))->get(self::ORIGIN.'/')->assertOk()->assertDontSee('exchange-order');
        $this->flushHeaders();
        $this->withHeaders($this->signed('POST','/shop-request.php',$host))->postJson(self::ORIGIN.'/shop-request.php',$data)->assertStatus(422);
        $this->assertSame(0,StorefrontRequests::table()->count());
    }

    public function test_browser_both_journeys_through_signed_storefront(): void
    {
        if (!getenv('RA_EXCHANGE_BROWSER')) $this->markTestSkipped('Set RA_EXCHANGE_BROWSER=1 with Playwright and Chromium installed.');
        config(['ra_quick_models.phonelabs'=>true,'ra_quick_models.full_name'=>true,'ra_website_home.repair_modes_enabled'=>true,
            'ra_stripe.checkout_enabled'=>true,'ra_stripe.website_checkout'=>true]);
        $now=['created_at'=>now(),'updated_at'=>now(),'ra_shop_id'=>3];
        DB::table('ra_workflow_service_methods')->insert(['workflow'=>'repair','method'=>'in_store','enabled'=>true,'charge_enabled'=>false]+$now);
        DB::table('ra_stripe_settings')->insert(['mode'=>'test','enabled'=>true,
            'publishable_key'=>'pk_test_fixture','secret_key_encrypted'=>Crypt::encryptString('sk_test_fixture')]+$now);
        DB::table('ra_payment_method_settings')->insert(['mode'=>'test','method'=>'card','enabled'=>1]+$now);
        foreach (['buy','repair'] as $workflow) {
            DB::table('ra_workflow_payment_methods')->insert(['workflow'=>$workflow,'method'=>'card','allowed'=>1]+$now);
        }
        $this->partialMock(\App\Services\RaStripePaymentService::class,function($mock){
            $mock->shouldReceive('localReadiness')->andReturn(['available'=>true]);
            $mock->shouldNotReceive('clientForShop');
        });
        $process = proc_open(['node',base_path('tests/browser/phonelabs-exchange.cjs')], [['pipe','r'],['pipe','w'],STDERR],$pipes);
        try {
            foreach (['buy','sell'] as $start) foreach ([2200,-500,0] as $net) {
                $this->basket($net);
                $get = function($uri) {
                    $this->flushHeaders();
                    return $this->withHeaders($this->signed('GET',$uri))->get(self::ORIGIN.$uri)->assertOk();
                };
                $html = $get('/')->getContent();
                $this->assertStringContainsString('raq-picker',$html);
                $this->assertStringContainsString('exchange-order',$html);
                $this->assertStringContainsString('function raCollectionPopup()', $html);
                $catalogue = $get('/shop-catalogue.php')->json();
                fwrite($pipes[0],json_encode(compact('html','catalogue','start','net'),JSON_THROW_ON_ERROR)."\n");
                $payload = json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
                $response = $this->sendBasket($payload)->assertOk()->assertJsonPath('net_pence',$net)
                    ->assertJsonPath('status','pending_inspection')->assertJsonMissingPath('payUrl');
                fwrite($pipes[0],json_encode($response->json(),JSON_THROW_ON_ERROR)."\n");
                $this->assertSame("ok\n",fgets($pipes[1]));
                $row = StorefrontRequests::table()->where('reference',$response->json('ref'));
                DB::transaction(fn()=>\App\Services\RaPilotExchange::cancel($row->lockForUpdate()->first(),$this->actor));
            }
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            proc_close($process);
        }
    }

    private function staff(object $row, string $decision, array $input=[])
    {
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        return $this->actingAs(User::findOrFail($this->actor))->post(route('ra.storefront.update',$row->id),['decision'=>$decision]+$input);
    }

    private function inspect(string $ref): object
    {
        $row = StorefrontRequests::table()->where('reference',$ref)->first();
        $this->staff($row,'confirm_inspection',['serial'=>'350000000000014','id_checked'=>true])->assertSessionHasNoErrors();
        return $row;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('directions')]
    public function test_native_settlement_once(int $net, string $choice, bool $scoped=false): void
    {
        if ($scoped) {
            config(['ra_phone_trade.shops'=>'24','ra_exchange.posting'=>true,'ra_exchange.reconcile'=>true,
                'ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,'ra_stripe.website_checkout'=>true,
                'ra_stripe.checkout_enabled'=>true,'ra_postcode.phonelabs_live_elements_account'=>'acct_fixture3']);
            DB::table('ra_payment_method_settings')->where('ra_shop_id',3)->update(['mode'=>'live']);
            $this->assertFalse(\App\Services\Phones\Accounts::on(3));
        }
        $this->mock(\App\Services\RaStripePaymentService::class, function($mock){
            $mock->shouldReceive('assertMode')->with(config('ra_stripe.mode'));
            $mock->shouldReceive('localReadiness')->andReturn(['available'=>false]);
            $mock->shouldReceive('creationAvailable')->andReturn(false);
            $mock->shouldNotReceive('clientForShop');
        });
        $basket = $this->basket($net);
        if ($choice) $basket['choice']=$choice;
        $ref=$this->sendBasket($basket)->assertOk()->json('ref');
        $row=StorefrontRequests::table()->where('reference',$ref)->first();
        $this->staff($row,'settle_exchange',['confirmed'=>true])->assertSessionHasErrors();
        $this->inspect($ref);
        $this->sendBasket(['action'=>'exchange_pay','ref'=>$ref,'email'=>$basket['email']])->assertStatus(422);
        $this->assertSame(0,DB::table('ra_sales')->count());
        $this->assertSame(0,DB::table('ra_account_money')->count());
        $this->staff($row,'settle_exchange')->assertSessionHasErrors();
        DB::table('ra_products')->where('id',$this->device)->update(['price_pence'=>25000]);
        for ($i=0;$i<2;$i++) {
            $response=$this->staff($row,'settle_exchange',['confirmed'=>true,'counter_method'=>'cash','payout_reference'=>'LOCAL-1']);
            $response->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertSame('settled',StorefrontRequests::table()->find($row->id)->status);
        $this->assertSame(1,DB::table('ra_sales')->count());
        $this->assertSame(11200,(int)DB::table('ra_sales')->value('total_pence'));
        $this->assertSame(11200-$net,(int)DB::table('ra_phone_batches')->sum('cost_pence'));
        $this->assertSame(1,DB::table('ra_phone_batches')->count());
        $this->assertSame(2,DB::table('ra_stock_movements')->where('reason','sale')->count());
        $this->assertSame(0,(int)DB::table('ra_stocks')->whereIn('ra_product_id',[$this->device,$this->case])->sum('quantity'));
        $this->assertSame(max(0,$net),(int)DB::table('ra_payments')->where('method','cash')->sum('amount_pence'));
        $this->assertSame(max(0,-$net),(int)DB::table('ra_account_money')->where('direction','out')->sum('pence'));
        $this->assertSame(11200-max(0,$net),(int)DB::table('ra_payments')->where('method','trade_in')->sum('amount_pence'));
        $this->assertSame('qc',DB::table('ra_serial_units')->where('serial','350000000000014')->value('status'));
        $this->get($response->headers->get('Location'))->assertOk()->assertSee($ref);
    }

    public static function directions(): array
    {
        return [[2200,'pay_at_store'],[-500,'bank'],[-500,'cash'],[0,''],
            [2200,'pay_at_store',true],[-500,'bank',true],[-500,'cash',true],[0,'',true]];
    }

    private function browserPayment(string $ref): void
    {
        $get = function($uri) {
            $this->flushHeaders();
            return $this->withHeaders($this->signed('GET',$uri))->get(self::ORIGIN.$uri)->assertOk();
        };
        $html = $get('/')->getContent();
        $catalogue = $get('/shop-catalogue.php')->json();
        $process = proc_open(['node',base_path('tests/browser/phonelabs-exchange.cjs'),'payment'], [['pipe','r'],['pipe','w'],STDERR],$pipes);
        try {
            fwrite($pipes[0],json_encode(compact('html','catalogue','ref'),JSON_THROW_ON_ERROR)."\n");
            foreach (['exchange_status','exchange_pay'] as $action) {
                $payload = json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
                $this->assertSame($action,$payload['action']);
                $result = $this->sendBasket($payload)->assertOk()->assertJsonPath('net_pence',2200);
                fwrite($pipes[0],json_encode($result->json(),JSON_THROW_ON_ERROR)."\n");
            }
            $this->assertSame("ok\n",fgets($pipes[1]));
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            proc_close($process);
        }
    }

    private function paidIntent(array $session): array
    {
        return ['object'=>'payment_intent','id'=>'pi_Fixture1','status'=>'succeeded','amount'=>2200,
            'amount_received'=>2200,'livemode'=>$session['livemode'],'currency'=>'gbp','metadata'=>$session['metadata'],
            'latest_charge'=>['object'=>'charge','id'=>'ch_Fixture1','payment_intent'=>'pi_Fixture1','livemode'=>$session['livemode'],
                'amount'=>2200,'amount_captured'=>2200,'currency'=>'gbp','paid'=>true,'captured'=>true,'status'=>'succeeded',
                'refunded'=>false,'amount_refunded'=>0,'disputed'=>false]];
    }

    public function test_verified_net_payment_and_rollback(): void
    {
        config(['ra_stripe.checkout_enabled'=>true,'ra_stripe.website_checkout'=>true,'ra_postcode.repair_website_payment_enabled'=>false]);
        $now=['created_at'=>now(),'updated_at'=>now()];
        DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>3,'mode'=>'test','method'=>'card','enabled'=>1]+$now);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>3,'workflow'=>'buy','method'=>'card','allowed'=>1]+$now);
        $sessions=\Mockery::mock();
        $client=\Mockery::mock(\Stripe\StripeClient::class);
        $client->checkout=(object)['sessions'=>$sessions];
        $this->partialMock(\App\Services\RaStripePaymentService::class, function($m)use($client){
            $m->shouldReceive('localReadiness')->andReturn(['available'=>true]);
            $m->shouldReceive('clientForShop')->with(3,'test')->andReturn($client);
        });
        $answer=[];
        $sessions->shouldReceive('create')->once()->andReturnUsing(function($params,$opts)use(&$answer){
            $this->assertSame(2200,$params['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
            $this->assertStringStartsWith('exchange-test-3-',$opts['idempotency_key']);
            $answer=['id'=>'cs_test_Local1','object'=>'checkout.session','mode'=>'payment','livemode'=>false,
                'status'=>'open','payment_status'=>'unpaid','amount_total'=>2200,'currency'=>'gbp',
                'client_reference_id'=>$params['client_reference_id'],'metadata'=>$params['metadata'],
                'url'=>'https://checkout.stripe.com/c/pay/cs_test_Local1'];
            return \Stripe\Checkout\Session::constructFrom($answer);
        });
        $sessions->shouldReceive('retrieve')->with('cs_test_Local1',['expand'=>['payment_intent.latest_charge']])->andReturnUsing(function()use(&$answer){
            return \Stripe\Checkout\Session::constructFrom($answer);
        });
        $basket=['choice'=>'card']+$this->basket(2200);
        $ref=$this->sendBasket($basket)->assertOk()->json('ref');
        $pay=['action'=>'exchange_pay','email'=>$basket['email'],'ref'=>$ref,'total'=>1];
        $this->sendBasket(['action'=>'exchange_status']+$pay)->assertOk()->assertJsonPath('canPay',false)->assertJsonPath('payUrl',null);
        $this->sendBasket($pay)->assertStatus(422);
        $row=$this->inspect($ref);
        if (getenv('RA_EXCHANGE_BROWSER')) $this->browserPayment($ref);
        $this->sendBasket($pay)->assertOk()->assertJsonPath('payUrl',$answer['url']);
        $this->sendBasket($pay)->assertOk()->assertJsonPath('payUrl',$answer['url']);
        $this->staff($row,'cancelled');
        $this->assertSame('checkout_open',StorefrontRequests::table()->find($row->id)->status);
        $this->staff($row,'settle_exchange',['confirmed'=>true])->assertSessionHasErrors();
        $answer['status']='complete';
        $answer['payment_status']='paid';
        $answer['payment_intent']=$this->paidIntent($answer);
        $valid=$answer;
        foreach (['amount_total'=>11200,'currency'=>'usd','livemode'=>true,'id'=>'cs_test_Other','metadata'=>['shop'=>'9']] as $k=>$bad) {
            $answer=[$k=>$bad]+$valid;
            $this->sendBasket(['action'=>'exchange_status']+$pay)->assertStatus(422);
        }
        $answer=$valid;
        foreach (['refunded'=>true,'disputed'=>true,'amount_captured'=>2199,'paid'=>false] as $key=>$value) {
            $answer=$valid;
            $answer['payment_intent']['latest_charge'][$key]=$value;
            $this->sendBasket(['action'=>'exchange_status']+$pay)->assertStatus(422);
        }
        $answer=$valid;
        $job=app(\App\Services\RaExchangeCheckout::class);
        $this->assertSame(0,$job->sweep()['checked']);
        config(['ra_exchange.reconcile'=>true]);
        $this->assertSame(1,$job->sweep()['verified']);
        $this->assertSame(0,$job->sweep()['checked']);
        $this->staff($row,'verify_exchange')->assertSessionHasNoErrors();
        $this->sendBasket(['action'=>'exchange_status']+$pay)->assertJsonPath('status','payment_verified');
        $answer['payment_intent']['latest_charge']['refunded']=true;
        $this->staff($row,'settle_exchange',['confirmed'=>true])->assertSessionHasErrors();
        $answer=$valid;
        DB::table('ra_products')->where('id',$this->device)->update(['serialized'=>true]);
        $this->staff($row,'settle_exchange',['confirmed'=>true])->assertSessionHasErrors();
        $this->assertSame(0,DB::table('ra_sales')->count());
        $this->assertSame(0,DB::table('ra_phone_batches')->count());
        $this->assertSame(0,(int)DB::table('ra_stocks')->sum('quantity'));
        DB::table('ra_serial_units')->insert(['ra_shop_id'=>3,'ra_branch_id'=>$this->branch,'ra_product_id'=>$this->device,
            'serial'=>'OUTGOING1','status'=>'in_stock']+$now);
        for ($i=0;$i<2;$i++) $this->staff($row,'settle_exchange',['confirmed'=>true,'serials'=>[$this->device=>'OUTGOING1']])->assertSessionHasNoErrors();
        $this->assertSame(1,DB::table('ra_sales')->count());
        $this->assertSame(2200,(int)DB::table('ra_payments')->where('method','card_recorded')->sum('amount_pence'));
        $this->assertSame('sold',DB::table('ra_serial_units')->where('serial','OUTGOING1')->value('status'));
        $this->sendBasket(['action'=>'exchange_status']+$pay)->assertJsonPath('status','settled');
        $this->sendBasket($pay)->assertStatus(422);
    }

    public function test_scheduler_defaults_off_and_ignores_other_tenants(): void
    {
        config(['ra_exchange.enabled'=>false,'ra_exchange.reconcile'=>false]);
        $this->sendBasket($this->basket(2200))->assertStatus(422);
        $this->artisan('ra:exchange-payment-reconcile')->assertExitCode(0);
        config(['ra_exchange.enabled'=>true]);
        $row=$this->inspect($this->sendBasket($this->basket(2200))->assertOk()->json('ref'));
        $query=StorefrontRequests::table()->where('id',$row->id);
        $query->update(['status'=>'checkout_open','ra_shop_id'=>42]);
        config(['ra_exchange.reconcile'=>true]);
        $stripe=$this->partialMock(\App\Services\RaStripePaymentService::class);
        $stripe->shouldNotReceive('clientForShop');
        $service=app(\App\Services\RaExchangeCheckout::class);
        $this->assertSame(0,$service->sweep()['checked']);
        $query->update(['ra_shop_id'=>3]);
        $d=json_decode($query->value('details'),true);
        $d['provider']=['mode'=>'test','account'=>null,'session'=>'cs_test_Closed1'];
        $d['choice']='card';
        $d['exchange_origin']['host']='testweb.other.example';
        $query->update(['details'=>json_encode($d)]);
        $this->assertSame(1,$service->sweep()['errors']);
        $d['exchange_origin']['host']=self::HOST;
        $d['provider']['mode']='live';
        $query->update(['details'=>json_encode($d)]);
        $this->assertSame(1,$service->sweep()['errors']);
        $d['provider']['mode']='test';
        $query->update(['details'=>json_encode($d)]);
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['status'=>'disabled']);
        $this->assertSame(1,$service->sweep()['errors']);
        $this->assertSame('checkout_open',StorefrontRequests::table()->find($row->id)->status);
        $this->assertSame(0,DB::table('ra_sales')->count());
    }

    public function test_serialized_purchase_needs_an_available_branch_unit_before_reservation(): void
    {
        DB::table('ra_products')->where('id',$this->device)->update(['serialized'=>true]);
        $this->sendBasket($this->basket(2200))->assertStatus(422);
        $this->assertSame(0,StorefrontRequests::table()->where('kind','exchange')->count());
        $this->assertSame(2,(int)DB::table('ra_stocks')->where('ra_shop_id',3)->sum('quantity'));
    }

    public function test_signed_catalogue_and_readiness_share_only_eligible_merchant_offers(): void
    {
        config(['ra_exchange.enabled'=>false,'ra_exchange.posting'=>false]);
        $row = DB::table('ra_sell_valuations')->where('id',$this->offer);
        $original = $row->first();
        $catalogue = function () {
            $this->flushHeaders();
            $uri = '/shop-catalogue.php';
            return $this->withHeaders($this->signed('GET',$uri))->get(self::ORIGIN.$uri)->assertOk()->json();
        };
        $check = function (string $reason) use ($catalogue) {
            $data = $catalogue();
            $sell = collect($data['items'])->where('channel','sell');
            $this->assertCount($reason === 'priced' ? 1 : 0,$sell);
            $this->assertArrayNotHasKey('valuation_counts',$data);
            $this->assertSame([$reason=>1],\App\Services\RaExchangeReadiness::catalogue(true)['valuation_counts']);
            return $sell->first();
        };
        $item = $check('priced');
        $this->assertSame((int)$original->offer_pence,(int)round($item['price']*100));
        $this->assertSame((int)$original->trade_condition_id,$item['conditionId']);
        $row->update(['ask_quote'=>true]);
        $check('quote_only');
        $this->assertArrayNotHasKey('price',collect($catalogue()['quotes'])->firstWhere('channel','sell'));
        $row->update(['ask_quote'=>false,'condition_variant_key'=>str_repeat('a',64)]);
        $check('stale_variant_key');
        $row->update(['condition_variant_key'=>$original->condition_variant_key]);
        $condition = DB::table('ra_trade_conditions')->where('id',$original->trade_condition_id);
        $condition->update(['active'=>false]);
        $check('inactive_or_missing_condition');
        $condition->update(['active'=>true,'scope_mode'=>'selected']);
        $check('condition_out_of_scope');
        $condition->update(['scope_mode'=>'global']);
        $device = DB::table('ra_catalog_devices')->where('id',$original->device_id);
        $device->update(['active'=>false]);
        $check('inactive_or_unlinked_model');
        $device->update(['active'=>true]);
        $row->update(['publish_website'=>false]);
        $check('unpublished');
        $this->artisan('ra:exchange-readiness')->expectsOutputToContain('"valuation_counts":{"unpublished":1}')->assertExitCode(1);
        $row->update(['publish_website'=>true]);
        $this->assertSame($item['offerVersion'],$check('priced')['offerVersion']);
        $this->assertFalse(config('ra_exchange.enabled'));
    }

    public function test_local_readiness_does_not_provision_accounts_or_reserve_stock(): void
    {
        config(['ra_phone_trade.shops'=>'24','ra_exchange.enabled'=>false]);
        $this->assertFalse(config('ra_exchange.posting'));
        $this->assertSame([], \App\Services\RaExchangeReadiness::missingTables());
        $this->assertTrue(\App\Services\RaExchangeReadiness::catalogue()['basket_possible']);
        $this->artisan('ra:exchange-readiness')->expectsOutputToContain('"trade_listed":false')
            ->expectsOutputToContain('"linked_accessories":1')->assertExitCode(0);
        DB::table('ra_accessory_model_links')->where('ra_shop_id',3)->delete();
        $this->artisan('ra:exchange-readiness')->expectsOutputToContain('"linked_accessories":0')->assertExitCode(0);
        DB::table('ra_products')->where('id',$this->device)->update(['serialized'=>true]);
        $this->artisan('ra:exchange-readiness')->expectsOutputToContain('"collectable_devices":0')->assertExitCode(1);
        DB::table('ra_sell_valuations')->where('id',$this->offer)->update(['publish_website'=>false]);
        $this->artisan('ra:exchange-readiness')->expectsOutputToContain('"priced_sell_offers":0')->assertExitCode(1);
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['default_branch_id'=>5]);
        $this->artisan('ra:exchange-readiness')->expectsOutputToContain('"site_binding":false')->assertExitCode(1);
        $this->assertSame(2,(int)DB::table('ra_stocks')->where('ra_shop_id',3)->sum('quantity'));
        foreach (['ra_trade_accounts','ra_sales','ra_phone_batches','ra_payments','ra_account_money'] as $table) {
            $this->assertSame(0,DB::table($table)->count());
        }
    }

    public function test_live_mode_requires_exact_account_and_closed_browser_recovery(): void
    {
        if (!method_exists(\App\Services\RaCollectionOnlinePay::class,'retailOptions')) {
            $this->markTestSkipped('Joint test requires the #453 account pin and retail options.');
        }
        config(['ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,'ra_stripe.website_checkout'=>true,
            'ra_stripe.checkout_enabled'=>true,'ra_postcode.phonelabs_live_elements_account'=>'acct_merchant3',
            'ra_exchange.reconcile'=>true]);
        $now=['created_at'=>now(),'updated_at'=>now()];
        DB::table('ra_stripe_settings')->insert(['ra_shop_id'=>3,'mode'=>'live','enabled'=>true,
            'publishable_key'=>'pk_live_fixture','secret_key_encrypted'=>Crypt::encryptString('sk_live_fixture')]+$now);
        DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>3,'mode'=>'live','method'=>'card','enabled'=>1]+$now);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>3,'workflow'=>'buy','method'=>'card','allowed'=>1]+$now);
        $client=\Mockery::mock(\Stripe\StripeClient::class);
        $accounts=\Mockery::mock();
        $merchant='acct_other';
        $accounts->shouldReceive('retrieve')->andReturnUsing(function()use(&$merchant){return (object)['id'=>$merchant];});
        $client->accounts=$accounts;
        $sessions=\Mockery::mock();
        $client->checkout=(object)['sessions'=>$sessions];
        $this->partialMock(\App\Services\RaStripePaymentService::class,function($m)use($client){
            $m->shouldReceive('localReadiness')->andReturn(['available'=>true]);
            $m->shouldReceive('clientForShop')->with(3,'live')->andReturn($client);
        });
        $answer=[];
        $sessions->shouldReceive('create')->once()->andReturnUsing(function($params,$opts)use(&$answer){
            $this->assertSame(2200,$params['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('acct_merchant3',$params['metadata']['account']);
            $this->assertStringStartsWith('exchange-live-3-',$opts['idempotency_key']);
            $answer=['id'=>'cs_live_Fixture1','object'=>'checkout.session','mode'=>'payment','livemode'=>true,
                'status'=>'open','payment_status'=>'unpaid','amount_total'=>2200,'currency'=>'gbp',
                'client_reference_id'=>$params['client_reference_id'],'metadata'=>$params['metadata'],
                'url'=>'https://checkout.stripe.com/c/pay/cs_live_Fixture1'];
            return \Stripe\Checkout\Session::constructFrom($answer);
        });
        $fail=false;
        $sessions->shouldReceive('retrieve')->with('cs_live_Fixture1',['expand'=>['payment_intent.latest_charge']])->andReturnUsing(function()use(&$answer,&$fail){
            if ($fail) throw new \RuntimeException('Simulated interruption');
            return \Stripe\Checkout\Session::constructFrom($answer);
        });
        $release = fn() => $this->artisan('ra:exchange-release-check', [
            'key'=>'RA_PHONELABS_EXCHANGE_ENABLED','value'=>'true','pin'=>'acct_merchant3',
        ]);
        $release()->assertExitCode(1);
        $merchant='acct_merchant3';
        config(['ra_phone_trade.shops'=>'24','ra_exchange.posting'=>false]);
        $release()->assertExitCode(1);
        $this->sendBasket(['choice'=>'card']+$this->basket(2200))->assertStatus(422);
        $this->artisan('ra:exchange-release-check',[
            'key'=>'RA_PHONELABS_EXCHANGE_POSTING','value'=>'true','pin'=>'acct_merchant3',
        ])->assertExitCode(0);
        config(['ra_exchange.posting'=>true,'ra_postcode.local_shops'=>'3,19']);
        $this->assertFalse(\App\Services\Phones\Accounts::on(3));
        $this->assertFalse(\App\Services\Phones\PhoneTrade::for(User::find($this->actor)));
        $this->assertFalse(\App\Services\RaExchangeReadiness::authorized(19));
        $this->assertFalse(\App\Services\RaLocalPostcodeLookup::enabledFor(3));
        $release()->assertExitCode(0);
        config(['ra_postcode.local_shops'=>'3, 19']);
        $release()->assertExitCode(1);
        config(['ra_postcode.local_shops'=>'3,19']);
        DB::table('ra_sell_valuations')->where('id',$this->offer)->update(['publish_website'=>false]);
        $release()->assertExitCode(1);
        DB::table('ra_sell_valuations')->where('id',$this->offer)->update(['publish_website'=>true]);
        $this->sendBasket(['branch'=>5,'choice'=>'card']+$this->basket(2200))->assertStatus(422);
        config(['ra_exchange.reconcile'=>false]);
        $release()->assertExitCode(1);
        config(['ra_exchange.reconcile'=>true]);
        DB::table('ra_storefront_domains')->where('domain',self::HOST)->update(['ra_shop_id'=>4]);
        $release()->assertExitCode(1);
        DB::table('ra_storefront_domains')->where('domain',self::HOST)->update(['ra_shop_id'=>3]);
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['preview_only'=>true]);
        $release()->assertExitCode(1);
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['preview_only'=>false]);
        $this->artisan('ra:exchange-release-check', [
            'key'=>'RA_PHONELABS_EXCHANGE_ENABLED','value'=>'false','pin'=>'applied',
        ])->assertExitCode(1);
        $basket=['choice'=>'card']+$this->basket(2200);
        $ref=$this->sendBasket($basket)->assertOk()->json('ref');
        $row=$this->inspect($ref);
        $pay=['action'=>'exchange_pay','email'=>$basket['email'],'ref'=>$ref];
        $merchant='acct_other';
        $this->sendBasket($pay)->assertStatus(422);
        $merchant='acct_merchant3';
        $this->sendBasket($pay)->assertOk();
        $answer['status']='complete';
        $answer['payment_status']='paid';
        $answer['payment_intent']=$this->paidIntent($answer);
        StorefrontTenant::reset();
        config(['ra_exchange.enabled'=>false]);
        $job=app(\App\Services\RaExchangeCheckout::class);
        $fail=true;
        $this->artisan('ra:exchange-payment-reconcile')->assertExitCode(1);
        $fail=false;
        $merchant='acct_other';
        $this->assertSame(1,$job->sweep()['errors']);
        $merchant='acct_merchant3';
        $answer['metadata']['account']='acct_wrong';
        $this->assertSame(1,$job->sweep()['errors']);
        $answer['metadata']['account']=$merchant;
        $answer['payment_status']='unpaid';
        $this->assertSame(0,$job->sweep()['verified']);
        $this->assertSame('checkout_open',StorefrontRequests::table()->find($row->id)->status);
        $answer['payment_status']='paid';
        $this->artisan('ra:exchange-payment-reconcile')->assertExitCode(0);
        $this->assertSame('payment_verified',StorefrontRequests::table()->find($row->id)->status);
        $this->assertSame(0,$job->sweep()['checked']);
        $this->assertSame(0,DB::table('ra_sales')->count());
        $this->assertSame(0,DB::table('ra_account_money')->count());
        for ($i=0;$i<2;$i++) $this->staff($row,'settle_exchange',['confirmed'=>true])->assertSessionHasNoErrors();
        $this->assertSame(1,DB::table('ra_sales')->count());
        $this->assertSame(1,DB::table('ra_phone_batches')->count());
        $this->assertSame(1,DB::table('ra_retail_sale_documents')->count());
        $this->assertSame(2200,(int)DB::table('ra_payments')->where('method','card_recorded')->sum('amount_pence'));
    }
}
