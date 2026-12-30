<?php
namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\RaBranch;
use App\Models\User;
use App\Services\RaServiceQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class RaServiceBandPrecisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_decimal_bands_render_with_matching_step_and_round_trip(): void
    {
        Http::preventStrayRequests();
        $shop=RaShop::create(['name'=>'Fixture band shop','slug'=>'fixture-band-shop','contact_email'=>'shop@example.test','status'=>'approved']);
        RaBranch::create(['ra_shop_id'=>$shop->id,'name'=>'Fixture branch','is_active'=>true]);
        $owner=User::query()->forceCreate(['name'=>'Owner','email'=>'band-owner@example.test','password'=>bcrypt('synthetic-only'),'ra_role'=>'owner','ra_status'=>'active','ra_shop_id'=>$shop->id]);
        $payload=['methods'=>['repair'=>['in_store'=>['enabled'=>1,'charge_enabled'=>0],'collection'=>['enabled'=>1,'charge_enabled'=>1]]],
            'charges'=>['postal_repair'=>['price'=>'10.00','active'=>1]],
            'bands'=>['collect_my_device'=>[['up_to'=>'3','price'=>'0'],['up_to'=>'5','price'=>'10'],['up_to'=>'7','price'=>'15'],['up_to'=>'9.99','price'=>'20']],
                'fix_at_my_address'=>[['up_to'=>'3','price'=>'0'],['up_to'=>'9.99','price'=>'0']]]];
        $this->actingAs($owner)->post('/pos/website/settings/services',$payload)->assertSessionHasNoErrors();
        $page=$this->actingAs($owner)->get('/pos/website/settings/services')->assertOk();
        $doc=new \DOMDocument();
        @$doc->loadHTML($page->getContent());
        $xpath=new \DOMXPath($doc);
        $form=$xpath->query('//form[.//button[normalize-space(text())="Save services"]]')->item(0);
        $this->assertNotNull($form);
        $limits=['bands[collect_my_device][3][up_to]'=>'bands[collect_my_device][3][price]',
            'bands[fix_at_my_address][1][up_to]'=>'bands[fix_at_my_address][1][price]'];
        foreach($limits as $name=>$price){
            $input=$xpath->query('.//input[@name="'.$name.'"]',$form)->item(0);
            $this->assertSame('9.99',$input->getAttribute('value'));
            $this->assertSame('0.01',$input->getAttribute('step'));
            $this->assertSame(str_contains($name,'collect_my_device')?'20.00':'0.00',$xpath->query('.//input[@name="'.$price.'"]',$form)->item(0)->getAttribute('value'));
        }
        $svc=app(RaServiceQuote::class);$collect=$svc->bands($shop->id,'collect_my_device');$home=$svc->bands($shop->id,'fix_at_my_address');
        $this->assertSame(9.99,$collect[3]['max']);$this->assertSame(2000,$collect[3]['price_pence']);
        $this->assertSame(9.99,$home[1]['max']);$this->assertSame(0,$home[1]['price_pence']);
        $this->actingAs($owner)->post('/pos/website/settings/services',$payload)->assertSessionHasNoErrors();
        $this->assertSame($collect,$svc->bands($shop->id,'collect_my_device'));
        $this->assertSame($home,$svc->bands($shop->id,'fix_at_my_address'));
        // Optional real browser validation uses this exact owner-route form, not hand-written inputs.
        if($file=getenv('RA_SERVICE_BAND_BROWSER_FIXTURE')) file_put_contents($file,$doc->saveHTML($form));
    }
}
