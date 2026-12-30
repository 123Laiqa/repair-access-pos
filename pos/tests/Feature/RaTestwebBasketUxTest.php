<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaTestwebBasketUx;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class RaTestwebBasketUxTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;
    private const MARKER = 'ra signed testweb basket UX';

    public function test_native_basket_only_and_unknown_template_noop(): void
    {
        $source = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $changed = RaTestwebBasketUx::render($source);
        $this->assertStringContainsString(self::MARKER, $changed);
        $this->assertStringContainsString("p.channel==='accessories'?'Edit accessory':'Edit device'", $changed);
        $this->assertStringContainsString('Get your valuation in store', $changed);
        $this->assertStringContainsString('A purchase and a sale are separate requests.', $changed);
        $this->assertStringNotContainsString('use approved credit towards your new purchase.', $changed);
        $this->assertSame(strstr($source, 'function authGate(){'), strstr($changed, 'function authGate(){'));
        $this->assertSame(strstr($source, 'function basket(){', true), strstr($changed, 'function basket(){', true));
        $unexpected = str_replace('Edit device', 'Edit your product', $source);
        $this->assertSame($unexpected, RaTestwebBasketUx::render($unexpected));
        $this->assertSame('<html>Custom template</html>', RaTestwebBasketUx::render('<html>Custom template</html>'));
        $this->assertSame($changed, RaTestwebBasketUx::render($changed));
    }

    public function test_signed_preview_gate_and_all_native_layouts(): void
    {
        Http::preventStrayRequests();
        $host = 'testweb.phonelabs.co.uk';
        $secret = 'synthetic-fixture';
        $other = 'testweb.mobileboothsheffield.co.uk';
        $main = 'phonelabs.co.uk';
        $alias = 'testweb.alias.invalid';
        foreach ([[3,4],[27,31]] as [$id,$branch]) {
            RaShop::query()->forceCreate(['id'=>$id,'name'=>'Synthetic shop '.$id,'slug'=>'test-'.$id,
                'contact_email'=>'shop'.$id.'@example.test','status'=>'approved']);
            RaBranch::query()->forceCreate(['id'=>$branch,'ra_shop_id'=>$id,'name'=>'Fixture','is_active'=>true]);
        }
        foreach ([$host=>3,$other=>27,$main=>3,$alias=>3] as $name=>$shop) {
            DB::table('ra_frontend_sites')->insert(['host'=>$name,'slug'=>str_replace('.','-',$name),
                'ra_shop_id'=>$shop,'default_branch_id'=>$shop===3?4:31,'secret'=>Crypt::encryptString($secret),
                'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        }
        RaFrontendSites::forgetInstalled();
        config(['ra_quick_models.phonelabs'=>true,'ra_quick_models.targets'=>'']);
        $get = function (string $name, bool $signed=true) use ($secret) {
            StorefrontTenant::reset();
            $this->flushHeaders();
            $ts = (string)time();
            $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts,$name,'GET','/','203.0.113.9'),$secret);
            return $this->withHeaders(['X-RA-Site'=>$name,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$signed?$sig:'invalid',
                'X-RA-Client-IP'=>'203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk/');
        };
        $get($host)->assertOk()->assertSee(self::MARKER,false)->assertSee('ra signed testweb compatibility',false);
        foreach ([$main,$alias,$other] as $name) $get($name)->assertOk()->assertDontSee(self::MARKER,false)->assertDontSee('ra signed testweb compatibility',false);
        $get($host,false)->assertDontSee(self::MARKER,false)->assertDontSee('ra signed testweb compatibility',false);
        config(['ra_quick_models.phonelabs'=>false,'ra_quick_models.targets'=>$other.'=27:31']);
        $get($other)->assertOk()->assertSee(self::MARKER,false)->assertSee('ra signed testweb compatibility',false);
        $get($host)->assertOk()->assertDontSee(self::MARKER,false)->assertDontSee('ra signed testweb compatibility',false);
        StorefrontTenant::use(27,31,$other);
        $this->collectionScope($other);
        config(['ra_storefront_themes.own_look_enabled'=>true,'ra_storefront_themes.spt_designs_enabled'=>true,
            'ra_storefront_themes.layout_designs_enabled'=>true,'ra_accessories_theme.enabled'=>true]);
        $count=0;
        foreach (\App\Services\RaStorefrontThemes::all() as $theme) {
            if ($theme['status']!=='ready') continue;
            $html=\App\Services\RaStorefrontThemes::template($theme);
            $rendered=\App\Services\RaQuickModels::page($html,27,'synthetic');
            if ($theme['template']==='core:dedicated-shop') {
                $this->assertStringContainsString(self::MARKER,$rendered,$theme['slug']);
                $this->assertStringContainsString('ra signed testweb compatibility',$rendered,$theme['slug']);
                $this->assertStringContainsString('raTestwebEmptyHome()??home()',$rendered,$theme['slug']);
                ++$count;
            } else {
                $this->assertStringNotContainsString(self::MARKER,$rendered,$theme['slug']);
                $this->assertStringNotContainsString('ra signed testweb compatibility',$rendered,$theme['slug']);
                $this->assertStringNotContainsString('raTestwebEmptyHome()??home()',$rendered,$theme['slug']);
            }
        }
        $this->assertSame(72,$count);
        $this->collectionScope(null);
        StorefrontTenant::reset();
    }
}
