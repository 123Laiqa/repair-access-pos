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
class RaCollectionWindowsTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\BindsSignedCollectionScope;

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
            'addresses' => [['line1' => '4 Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA', 'label' => 'x']],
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

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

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



    private function svc(): \App\Services\RaCollectionWindows { return app(\App\Services\RaCollectionWindows::class); }
    private function windows(string $day): array {return $this->svc()->publicDays($this->shops['pilot'][0],$this->shops['pilot'][1],$day);}
    private function turnOn(): void {config(['ra_postcode.collection_windows_enabled'=>true]);}
    public function test_defaults_and_custom_and_tenant_isolation(): void
    {
        $this->turnOn();$day=now('Europe/London')->addDay()->format('Y-m-d');[$shop,$branch]=$this->shops['pilot'];
        DB::table('ra_branch_hours')->where('ra_branch_id',$branch)->update(['opens'=>'09:30','closes'=>'18:00']);
        $p=$this->windows($day);
        $this->assertSame([
            ['id'=>'morning','label'=>'Morning','start'=>'09:30','end'=>'11:59','available'=>true],
            ['id'=>'afternoon','label'=>'Afternoon','start'=>'12:00','end'=>'16:59','available'=>true],
            ['id'=>'evening','label'=>'Evening','start'=>'17:00','end'=>'18:00','available'=>false],
        ],$p['days'][$day]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$p['version']);
        $this->svc()->save($shop,[['id'=>'morning','label'=>'Late morning','start'=>'10:00','end'=>'12:29'],['label'=>'After lunch','start'=>'13:00','end'=>'16:00']]);
        $new=$this->windows($day);$this->assertNotSame($p['version'],$new['version']);$this->assertSame('Late morning',$new['days'][$day][0]['label']);
        $this->assertMatchesRegularExpression('/^w-[a-z0-9]{20}$/',$new['days'][$day][1]['id']);
        $this->assertNull(DB::table('ra_shops')->where('id',$this->shops['other'][0])->value('collection_windows'));
        $this->assertFalse(\App\Services\RaCollectionWindows::settingsEnabled($this->shops['other'][0]));
        $this->bind('other');$this->assertFalse(\App\Services\RaCollectionWindows::enabled($shop));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->svc()->save($this->shops['other'][0],[['label'=>'Other','start'=>'09:00','end'=>'12:00']]);
    }
    public function test_validation_and_stale_or_tampered_submission(): void
    {
        $this->turnOn();$shop=$this->shops['pilot'][0];$day=now('Europe/London')->addDay()->format('Y-m-d');$p=$this->windows($day);
        $one=['id'=>'morning','label'=>'Morning','start'=>'09:00','end'=>'11:59'];
        $this->refused(fn()=>$this->svc()->save($shop,[$one,['label'=>'Overlap','start'=>'11:59','end'=>'12:00']]),'overlap');
        $this->refused(fn()=>$this->svc()->save($shop,[array_replace($one,['end'=>'08:00'])]),'after the start');
        $this->refused(fn()=>$this->svc()->save($shop,[array_replace($one,['label'=>'<script>'])]),'plain window name');
        $this->refused(fn()=>$this->svc()->save($shop,[array_replace($one,['id'=>'fake'])]),'settings have changed');
        $this->refused(fn()=>$this->svc()->save($shop,[$one,['label'=>'morning','start'=>'12:00','end'=>'13:00']]),'different name');
        $this->assertSame($p,$this->windows($day));
        $data=['visit'=>$day,'collection_window'=>'morning','collection_payment'=>'deposit'];
        $this->refused(fn()=>$this->book('collect','pilot',$data),'have changed');
        $this->svc()->save($shop,[array_replace($one,['label'=>'Pickup morning'])]);
        $this->refused(fn()=>$this->book('collect','pilot',$data+['collection_window_version'=>$p['version']]),'have changed');
        $p=$this->windows($day);
        $this->refused(fn()=>$this->book('collect','pilot',array_replace($data,['collection_window'=>'bad','collection_window_version'=>$p['version']])),'no longer available');
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());$this->assertSame(0,DB::table('ra_public_repair_requests')->count());Mail::assertNothingSent();
    }
    public function test_capacity_snapshot_and_new_name_does_not_change_pending_replay(): void
    {
        $this->turnOn();[$shop,$branch]=$this->shops['pilot'];$day=now('Europe/London')->addDay()->format('Y-m-d');
        DB::table('ra_branch_hours')->where('ra_branch_id',$branch)->update(['closes'=>'10:00']);$p=$this->windows($day);
        $data=['key'=>(string)Str::uuid(),'email'=>'window@example.test','visit'=>$day,'collection_window'=>'morning','collection_window_version'=>$p['version'],'collection_payment'=>'deposit'];
        $r=$this->book('collect','pilot',$data);$row=DB::table('ra_storefront_requests')->where('reference',$r['ref'])->first();
        $snapshot=json_decode($row->details,true)['repair_fulfilment']['collection_window'];
        $this->assertSame(['id'=>'morning','label'=>'Morning','start'=>'09:00','end'=>'10:00','date'=>$day,'timezone'=>'Europe/London','version'=>$p['version']],$snapshot);
        $this->assertStringContainsString('Morning (09:00–10:00 UK time)',json_decode($row->details,true)['visit']);
        $this->assertFalse($this->windows($day)['days'][$day][0]['available']);
        $this->refused(fn()=>$this->book('collect','pilot',array_replace($data,['key'=>(string)Str::uuid()])),'no longer available');
        $this->svc()->save($shop,[['id'=>'morning','label'=>'New name','start'=>'09:00','end'=>'10:00']]);
        $this->assertSame($r['ref'],$this->book('collect','pilot',$data)['ref']);
        $this->assertSame($snapshot,json_decode(DB::table('ra_storefront_requests')->where('id',$row->id)->value('details'),true)['repair_fulfilment']['collection_window']);
        $this->assertSame(1,DB::table('ra_public_repair_requests')->count());Mail::assertNothingSent();
    }
    public function test_old_pending_replay_and_closed_days(): void
    {
        [$shop,$branch]=$this->shops['pilot'];$day=now('Europe/London')->addDay()->format('Y-m-d');
        $data=['key'=>(string)Str::uuid(),'email'=>'legacy@example.test','visit'=>$day,'collection_window'=>'morning','collection_payment'=>'deposit'];
        $r=$this->book('collect','pilot',$data);$this->turnOn();
        DB::table('ra_branch_hours')->where('ra_branch_id',$branch)->update(['closed'=>true]);$this->assertSame([],$this->windows($day)['days'][$day]);
        $this->assertSame($r['ref'],$this->book('collect','pilot',$data)['ref']);$p=$this->windows($day);
        $this->refused(fn()=>$this->book('collect','pilot',array_replace($data,['key'=>(string)Str::uuid(),'collection_window_version'=>$p['version']])),'no longer available');
        $this->assertSame(1,DB::table('ra_public_repair_requests')->count());Mail::assertNothingSent();
    }
    public function test_custom_window_actual_slot_and_stale_branch_hours(): void
    {
        $this->turnOn();[$shop,$branch]=$this->shops['pilot'];$day=now('Europe/London')->addDay()->format('Y-m-d');
        $this->svc()->save($shop,[['label'=>'Custom pickup','start'=>'10:00','end'=>'11:00']]);$p=$this->windows($day);$window=$p['days'][$day][0];$this->assertTrue($window['available']);
        DB::table('ra_branch_hours')->where('ra_branch_id',$branch)->update(['opens'=>'10:00','closes'=>'12:00']);
        $data=['visit'=>$day,'collection_window'=>$window['id'],'collection_window_version'=>$p['version'],'collection_payment'=>'deposit'];
        $this->refused(fn()=>$this->book('collect','pilot',$data),'have changed');$p=$this->windows($day);
        $r=$this->book('collect','pilot',array_replace($data,['collection_window_version'=>$p['version']]));
        $row=DB::table('ra_storefront_requests')->where('reference',$r['ref'])->first();$snapshot=json_decode($row->details,true)['repair_fulfilment']['collection_window'];
        $this->assertSame('Custom pickup',$snapshot['label']);$this->assertSame('10:00',$snapshot['start']);$this->assertSame('11:00',$snapshot['end']);
        $held=DB::table('ra_public_repair_requests')->where('reference',$r['ref'])->first();
        $this->assertSame('10:00',\Illuminate\Support\Carbon::parse($held->appointment_at,'UTC')->setTimezone('Europe/London')->format('H:i'));
        $this->assertFalse($this->windows($day)['days'][$day][0]['available']);Mail::assertNothingSent();
    }
    public function test_owner_and_public_settings_entry_points(): void
    {
        $this->turnOn();[$shop,$branch]=$this->shops['pilot'];$day=now('Europe/London')->addDay()->format('Y-m-d');
        $request=\Illuminate\Http\Request::create('/shop-catalogue.php','GET',['times'=>'1','branch'=>$branch,'from'=>$day]);
        $public=\App\Http\Controllers\RaDedicatedStorefrontController::visitTimes($request,$shop);
        $this->assertSame($this->windows($day),$public->getData(true)['collection_windows']);$this->assertArrayHasKey('days',$public->getData(true));$this->assertStringContainsString('no-store',$public->headers->get('Cache-Control'));
        $this->bind('other');[$other,$otherBranch]=$this->shops['other'];
        $req=\Illuminate\Http\Request::create('/shop-catalogue.php','GET',['times'=>'1','branch'=>$otherBranch,'from'=>$day]);
        $this->assertArrayNotHasKey('collection_windows',\App\Http\Controllers\RaDedicatedStorefrontController::visitTimes($req,$other)->getData(true));
        $this->assertSame(422,\App\Http\Controllers\RaDedicatedStorefrontController::visitTimes($req,$shop)->getStatusCode());
        $owner=fn($s,$r)=>\App\Models\User::query()->forceCreate(['name'=>'Synthetic','email'=>Str::random(10).'@example.test','password'=>bcrypt('synthetic'), 'ra_role'=>$r,'ra_status'=>'active','ra_shop_id'=>$s]);
        $a=$owner($shop,'owner');$b=$owner($other,'owner');$staff=$owner($shop,'technician');
        $this->actingAs($a)->get('/pos/website/settings/services')->assertOk()->assertSee('Collection time windows')->assertSee('Morning');
        $rows=[['id'=>'morning','label'=>'Owner morning','start'=>'09:00','end'=>'11:59']];
        $this->actingAs($staff)->post('/pos/website/settings/services',['collection_windows'=>$rows])->assertForbidden();
        $this->actingAs($b)->get('/pos/website/settings/services')->assertOk()->assertDontSee('Collection time windows');
        $this->actingAs($b)->post('/pos/website/settings/services',['collection_windows'=>$rows])->assertForbidden();
        $this->actingAs($a)->post('/pos/website/settings/services',['collection_windows'=>$rows])->assertSessionHasNoErrors();
        $this->assertSame('Owner morning',$this->svc()->configured($shop)[0]['label']);$this->assertNull(DB::table('ra_shops')->where('id',$other)->value('collection_windows'));
    }
}
