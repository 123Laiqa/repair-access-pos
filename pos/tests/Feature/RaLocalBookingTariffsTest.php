<?php
namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaServiceQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class RaLocalBookingTariffsTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_legacy_tariffs_and_boundary_parity_without_real_requests(): void
    {
        $a=RaShop::query()->forceCreate(['id'=>3,'name'=>'Synthetic tariff pilot','slug'=>'synthetic-tariff-a','contact_email'=>'a@example.test','status'=>'approved']);
        $b=RaShop::query()->forceCreate(['id'=>4,'name'=>'Synthetic neighbouring shop','slug'=>'synthetic-tariff-b','contact_email'=>'b@example.test','status'=>'approved']);
        $branch=RaBranch::create(['ra_shop_id'=>$a->id,'name'=>'Synthetic branch pin','is_active'=>true]);
        $lat=53.80000000; $lng=-2.25000000;
        DB::table('ra_branches')->where('id',$branch->id)->update(['postcode'=>'BB11 1ZZ','latitude'=>$lat,'longitude'=>$lng]);
        config(['ra_postcode.local_enabled'=>true,'ra_postcode.local_shops'=>(string)$a->id,'ra_postcode.dataset_epoch'=>'synthetic-tariff']);
        $points=[
            'BB111AA'=>[0,0,5000], 'BB111AB'=>[2.99,0,5000], 'BB111AD'=>[3,1000,5000],
            'BB111AE'=>[4.99,1000,5000], 'BB111AF'=>[5,1500,10000], 'BB111AG'=>[6,1500,10000],
            'BB111AH'=>[6.99,1500,10000], 'BB111AL'=>[7,2000,10000], 'BB111AN'=>[9.99,2000,10000],
            'BB111AP'=>[10,null,null], 'BB111AQ'=>[10.01,null,null], 'BB111AR'=>[12,null,null]
        ];
        Http::preventStrayRequests();
        Http::fake(function($request)use($points,$lat,$lng){
            $p=parse_url($request->url()); parse_str($p['query']??'', $q);
            if(($p['host']??'')!=='lookup.xyzmart.shop') throw new \RuntimeException('Unexpected provider');
            $code=$q['postcode']??''; $row=$points[$code]??null;
            if(!$row) return Http::response(['status'=>'unavailable'],503);
            return Http::response(['status'=>'no_matches','source'=>'local_index','postcode'=>substr($code,0,-3).' '.substr($code,-3),'addresses'=>[],
                'postcode_location'=>['latitude'=>$lat+rad2deg($row[0]/3958.8),'longitude'=>$lng,'source'=>'ONSPD_NOV_2026_GB','quality'=>1,'approximate'=>true],
                'postcode_unverified'=>false,'manual_entry'=>true,'dataset_version'=>'synthetic-tariff'],200);
        });
        $q=app(RaServiceQuote::class);
        $methods=[];
        foreach(['repair','buy','sell','accessories'] as $w) $methods[$w]['in_store']=['enabled'=>1,'charge_enabled'=>0];
        foreach(['repair','buy','accessories','sell'] as $w) $methods[$w]['postal']=['enabled'=>1,'charge_enabled'=>1];
        $methods['repair']['collection']=['enabled'=>1,'charge_enabled'=>1];
        $methods['repair']['on_site']=['enabled'=>0,'charge_enabled'=>1];
        $q->saveMethods($a->id,$methods);
        $q->saveCharges($a->id,['postal_repair'=>['price'=>'10.00','active'=>1],'collection_repair'=>['price'=>'0.00','active'=>1],
            'buy_by_post'=>['price'=>'11.00','active'=>1],'accessory_postage'=>['price'=>'10.99','active'=>1],
            'sell_by_post'=>['price'=>'0.00','active'=>1],'sell_collection'=>['price'=>'0.00','active'=>1],
            'on_site_repair'=>['price'=>'0.00','active'=>1]]);
        $q->setFeeMode($a->id,'replace');
        // Legacy distance rounded to 2 decimals and upper bound exclusive. Express final 10-mile boundary as
        // 9.99 in the new last-band-inclusive storage; document original [7,10) or [5,10) clearly in UI/notes.
        $q->saveBands($a->id,'collect_my_device',[['min'=>0,'max'=>3,'price'=>'0'],['min'=>3,'max'=>5,'price'=>'10'],
            ['min'=>5,'max'=>7,'price'=>'15'],['min'=>7,'max'=>9.99,'price'=>'20']]);
        $q->saveBands($a->id,'fix_at_my_address',[['min'=>0,'max'=>5,'price'=>'0'],['min'=>5,'max'=>9.99,'price'=>'0']]);
        foreach($points as $code=>[$miles,$collect,$legacyOnsite]){
            $ctx=['postcode'=>substr($code,0,-3).' '.substr($code,-3),'branch_id'=>$branch->id,
                'miles'=>0,'latitude'=>0,'longitude'=>0,'town'=>'untrusted browser value'];
            foreach(['collection'=>$collect,'on_site'=>null] as $m=>$fee){
                $result=$q->quote($a->id,'repair',$m,$ctx);
                $this->assertSame($fee!==null,$result['available'],"$m at $miles");
                if($fee!==null){
                    $this->assertSame($fee,$result['fee_pence'],"$m at $miles");
                    $this->assertSame($miles+0.0,$result['snapshot']['parts'][0]['miles']);
                    $this->assertCount(1,$result['snapshot']['parts']);
                } else $this->assertNull($result['snapshot']);
            }
        }
        foreach(['repair'=>1000,'buy'=>1100,'accessories'=>1099] as $workflow=>$amount){
            $result=$q->quote($a->id,$workflow,'postal',['branch_id'=>$branch->id]);
            $this->assertTrue($result['available']); $this->assertSame($amount,$result['fee_pence']);
            $this->assertCount(1,$result['snapshot']['parts']); // no invented second return postage
        }
        foreach(['repair','buy','sell','accessories'] as $workflow) $this->assertSame(0,$q->quote($a->id,$workflow,'in_store')['fee_pence']);
        foreach(['buy','sell','accessories'] as $workflow) $this->assertFalse($q->quote($a->id,$workflow,'collection',['postcode'=>'BB11 1AA'])['available']);
        $sell=$q->quote($a->id,'sell','postal',['branch_id'=>$branch->id]);
        $this->assertTrue($sell['available']);
        $this->assertSame(0,$sell['fee_pence']);
        $this->assertSame('deduct_from_offer',$sell['snapshot']['direction']);
        $this->assertSame(0,(int)DB::table('ra_service_charges')->where(['ra_shop_id'=>$a->id,'charge_key'=>'sell_by_post'])->value('price_pence'));
        $this->assertSame(0,(int)DB::table('ra_service_charges')->where(['ra_shop_id'=>$a->id,'charge_key'=>'sell_collection'])->value('price_pence'));
        $this->assertFalse($q->quote($a->id,'sell','collection',['postcode'=>'BB11 1AA'])['available']);
        $this->assertFalse($q->quote($b->id,'repair','collection',['postcode'=>'BB11 1AA'])['available']);
        $this->assertSame(0,DB::table('ra_distance_bands')->where('ra_shop_id',$b->id)->count());
        $this->assertSame(0,DB::table('ra_service_charges')->where('ra_shop_id',$b->id)->count());
        $this->assertSame([0,0],array_column($q->bands($a->id,'fix_at_my_address'),'price_pence'));
        $this->assertSame(0,(int)DB::table('ra_service_charges')->where(['ra_shop_id'=>$a->id,'charge_key'=>'on_site_repair'])->value('price_pence'));
        $this->assertFalse($q->methods($a->id)['repair']['on_site']['enabled']);
        // In this synthetic fixture only, show the shop can later set its own prices then enable.
        $q->saveBands($a->id,'fix_at_my_address',[['min'=>0,'max'=>5,'price'=>'12.34'],['min'=>5,'max'=>9.99,'price'=>'23.45']]);
        $methods['repair']['on_site']['enabled']=1;
        $q->saveMethods($a->id,$methods);
        $this->assertSame(1234,$q->quote($a->id,'repair','on_site',['postcode'=>'BB11 1AD','branch_id'=>$branch->id])['fee_pence']);
        $this->assertSame(2345,$q->quote($a->id,'repair','on_site',['postcode'=>'BB11 1AG','branch_id'=>$branch->id])['fee_pence']);
        $this->assertFalse($q->quote($a->id,'repair','on_site',['postcode'=>'BB11 1AP','branch_id'=>$branch->id])['available']);
        Http::assertNotSent(fn($request)=>str_contains($request->url(),'api.postcodes.io'));
    }
}
