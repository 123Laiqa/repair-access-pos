<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaTestwebExchangePreview;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class Ra5GExchangePreviewTest extends TestCase
{
    use RefreshDatabase;
    private const SECRET='synthetic-exchange-estimate';
    private const HOST='testweb.5gconnect.co.uk';
    private const MARKER='ra 5G exchange estimate only';

    public function test_exact_signed_shop_branch_default_off_and_no_mutations(): void
    {
        Http::preventStrayRequests();
        $this->assertFalse(config('ra_exchange.fiveg_review'));
        foreach ([[19,23],[20,24]] as [$id,$branch]) {
            RaShop::query()->forceCreate(['id'=>$id,'name'=>'Fixture '.$id,'slug'=>'fixture-'.$id,'contact_email'=>'shop'.$id.'@example.test','status'=>'approved']);
            RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$id,'name'=>'Fixture branch','is_active'=>true]);
        }
        foreach ([self::HOST=>19,'5gconnect.co.uk'=>19,'testweb.alias.invalid'=>19,'testweb.hexhalifax.co.uk'=>20] as $host=>$shop) {
            DB::table('ra_frontend_sites')->insert(['host'=>$host,'slug'=>str_replace('.','-',$host),'ra_shop_id'=>$shop,
                'default_branch_id'=>$shop===19?null:24,'secret'=>Crypt::encryptString(self::SECRET),'status'=>'active','storefront_enabled'=>true,
                'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        }
        config(['ra_quick_models.phonelabs'=>false,
            'ra_quick_models.targets'=>'testweb.5gconnect.co.uk=19:23,testweb.hexhalifax.co.uk=20:24',
            'ra_quick_models.checkout_sites'=>[self::HOST=>[19,23],'testweb.hexhalifax.co.uk'=>[20,24]]]);
        $get=function(string $host,bool $signed=true){
            StorefrontTenant::reset(); RaFrontendSites::forgetInstalled(); $this->flushHeaders();
            $ts=(string)time();$sig=hash_hmac('sha256',RaFrontendSites::signatureBase($ts,$host,'GET','/','203.0.113.9'),self::SECRET);
            return $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$signed?$sig:'invalid',
                'X-RA-Client-IP'=>'203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk/');
        };
        $get(self::HOST)->assertOk()->assertDontSee(self::MARKER,false);
        $tables=['ra_storefront_requests','ra_stocks','ra_sales','ra_payments','ra_stripe_stock_reservations'];
        $before=[];foreach($tables as $table)$before[$table]=DB::table($table)->count();
        config(['ra_exchange.fiveg_review'=>true]);
        $get(self::HOST)->assertOk()->assertSee(self::MARKER,false)->assertSee('No order, reservation, payment or payout is made.',false);
        foreach(['5gconnect.co.uk','testweb.alias.invalid','testweb.hexhalifax.co.uk'] as $host)
            $get($host)->assertOk()->assertDontSee(self::MARKER,false);
        $get(self::HOST,false)->assertDontSee(self::MARKER,false);
        config(['ra_quick_models.checkout_sites'=>[]]);
        $get(self::HOST)->assertOk()->assertDontSee(self::MARKER,false);
        config(['ra_quick_models.checkout_sites'=>[self::HOST=>[19,23]]]);
        DB::table('ra_frontend_sites')->where('host',self::HOST)->update(['preview_only'=>1]);
        $get(self::HOST)->assertDontSee(self::MARKER,false);
        foreach($tables as $table)$this->assertSame($before[$table],DB::table($table)->count(),$table);
        StorefrontTenant::reset();
    }
}
