<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaQuickModels;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class RaQuickModelsTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;

    public function test_exact_unique_triples_only(): void
    {
        $valid = 'testweb.mobileboothsheffield.co.uk=27:31';
        $this->assertSame(['testweb.mobileboothsheffield.co.uk'=>[27,31]],RaQuickModels::targets($valid));
        $new = ['testweb.houseofrepairs.co.uk'=>[44,49],'testweb.houseofrepairs.uk'=>[44,49],'testweb.westendrepairs.co.uk'=>[45,50]];
        $this->assertSame($new,RaQuickModels::targets(implode(',',array_map(
            fn($name,$scope)=>$name.'='.implode(':',$scope),array_keys($new),$new
        ))));
        foreach (['','*','other.example=27:31','testweb.mobileboothsheffield.co.uk:443=27:31','TESTWEB.other.example=27:31',
            'houseofrepairs.co.uk=44:49','houseofrepairs.uk=44:49','westendrepairs.co.uk=45:50',
            'testweb.houseofrepairs.com=44:49','testweb.houseofrepairs.co.uk=45:50','testweb.houseofrepairs.uk=44:50',
            'testweb.westendrepairs.co.uk=44:49','testweb.houseofrepairs.co.uk=44:49,testweb.houseofrepairs.co.uk=44:49',
            'testweb.mobileboothsheffield.co.uk=27','testweb.mobileboothsheffield.co.uk=0:93','testweb.mobileboothsheffield.co.uk=27:0',
            'testweb.mobileboothsheffield.co.uk=27:31,'.$valid,$valid.',testweb.mobileboothsheffield.co.uk=28:93',
            'testweb.phonelabsburnley.co.uk=27:31','testweb.phonelabs.co.uk=99:4','testweb.alias.co.uk=3:4'] as $bad) {
            $this->assertSame([],RaQuickModels::targets($bad));
        }
    }

    public function test_marks_require_workflow_eligibility_and_explicit_website_options(): void
    {
        $wallets = (object)['google_pay'=>1, 'apple_pay'=>0];
        $all = ['card','klarna','apple_pay','google_pay','pay_at_store'];
        $this->assertSame([], RaQuickModels::marks([], $wallets, true));
        $this->assertSame(['visa','mastercard'], RaQuickModels::marks($all, null, false));
        $this->assertSame(['visa','mastercard','klarna','google_pay'], RaQuickModels::marks($all,$wallets,true));
        $this->assertSame([], RaQuickModels::marks(['apple_pay'],$wallets,true));
        $this->assertSame(['apple_pay'], RaQuickModels::marks(['apple_pay'],(object)['apple_pay'=>1],false));
    }

    public function test_signed_page_scope(): void
    {
        Http::preventStrayRequests();
        $host = 'testweb.phonelabs.co.uk';
        $other = 'testweb.mobileboothsheffield.co.uk';
        $main = 'phonelabs.co.uk';
        $alias = 'testweb.alias.example';
        $secret = 'fixture-only';
        foreach (RaQuickModels::VERIFIED as [$id,$branchId]) {
            // House has two independently signed preview hosts, not two shops/branches.
            if (isset($branch[$id])) {
                $this->assertSame($branchId,$branch[$id]);
                continue;
            }
            RaShop::query()->forceCreate(['id'=>$id,'name'=>'Fixture '.$id,'slug'=>'fixture-'.$id,
                'contact_email'=>'shop'.$id.'@example.test','status'=>'approved']);
            $branch[$id] = RaBranch::query()->forceCreate(['id'=>$branchId,'ra_shop_id'=>$id,'name'=>'Main','is_active'=>true])->id;
        }
        $targets = [];
        $sites = [$alias=>3,$main=>3,'topmobilerepair.co.uk'=>26,
            'houseofrepairs.co.uk'=>44,'houseofrepairs.uk'=>44,'testweb.houseofrepairs.com'=>44,
            'westendrepairs.co.uk'=>45,'testweb.westendrepairs.uk'=>45];
        foreach (RaQuickModels::VERIFIED as $name=>[$id,$bid]) {
            $sites[$name]=$id;
            $targets[]=$name.'='.$id.':'.$bid;
        }
        foreach ($sites as $name=>$id) {
            DB::table('ra_frontend_sites')->insert(['host'=>$name,'slug'=>str_replace('.','-',$name),
                'ra_shop_id'=>$id,'default_branch_id'=>in_array($id,[19,21],true)?null:$branch[$id],'secret'=>Crypt::encryptString($secret),
                'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        }
        config(['ra_quick_models.phonelabs'=>false,'ra_quick_models.targets'=>'', 'ra_postcode.collection_payment_shop'=>3,
            'ra_postcode.collection_payment_host'=>$host,'ra_postcode.collection_rollout_pairs'=>$other.'=27,'.$alias.'=3']);
        RaFrontendSites::forgetInstalled();
        $get = function (string $name, bool $valid=true) use ($secret) {
            StorefrontTenant::reset();
            $this->flushHeaders();
            $ts = (string)time();
            $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts,$name,'GET','/','203.0.113.9'),$secret);
            return $this->withHeaders(['X-RA-Site'=>$name,'X-RA-Ts'=>$ts,'X-RA-Sig'=>$valid?$sig:'invalid',
                'X-RA-Client-IP'=>'203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk/');
        };
        $get($host)->assertOk()->assertDontSee('raq-picker',false);
        // One switch gives every signed testweb the look, a shop outside the list included. Never a main website,
        // an unsigned request or another shop's address, and never payment logos or checkout for a shop outside the list.
        config(['ra_quick_models.all_testwebs'=>true]);
        foreach ([$host,$other,$alias,'testweb.westendrepairs.uk'] as $name)
            $get($name)->assertOk()->assertSee('raq-picker',false)->assertDontSee('__RA_MARKS__',false);
        $get($alias)->assertSee('const marks = [];',false);
        $this->collectionScope($alias);
        $this->assertFalse(RaQuickModels::eligible(3));
        foreach ([$main,'houseofrepairs.co.uk','westendrepairs.co.uk'] as $name) $get($name)->assertOk()->assertDontSee('raq-picker',false);
        $get($alias,false)->assertDontSee('raq-picker',false);
        DB::table('ra_storefront_domains')->insert(['domain'=>$alias,'ra_shop_id'=>45,'default_branch_id'=>50,'created_at'=>now(),'updated_at'=>now()]);
        $get($alias)->assertDontSee('raq-picker',false);
        DB::table('ra_storefront_domains')->where('domain',$alias)->delete();
        config(['ra_quick_models.all_testwebs'=>false]);
        $get($alias)->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_quick_models.phonelabs'=>true]);
        $get($host)->assertOk()->assertSee('raq-picker',false)->assertDontSee('__RA_MARKS__',false);
        foreach ([$other,$main,$alias,'testweb.houseofrepairs.co.uk','testweb.houseofrepairs.uk','testweb.westendrepairs.co.uk'] as $name)
            $get($name)->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_postcode.collection_rollout_pairs'=>'','ra_quick_models.full_name'=>true,
            'ra_quick_models.targets'=>$other.'=27:'.$branch[3]]);
        $get($other)->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_quick_models.targets'=>$other.'=28:'.$branch[27]]);
        $get($other)->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_quick_models.targets'=>$other.'=27:'.$branch[27]]);
        $get($other)->assertOk()->assertSee('raq-picker',false)->assertSee('Full name',false)
            ->assertDontSee('First name *',false)->assertDontSee('function raCollectionPopup()',false);
        $get($other,false)->assertDontSee('raq-picker',false);
        $get($main)->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_quick_models.phonelabs'=>false,'ra_quick_models.targets'=>implode(',',$targets)]);
        foreach (RaQuickModels::VERIFIED as $name=>[$id,$bid]) {
            $get($name)->assertOk()->assertSee('raq-picker',false)->assertSee('Full name',false);
        }
        foreach (['houseofrepairs.co.uk','houseofrepairs.uk','testweb.houseofrepairs.com',
            'westendrepairs.co.uk','testweb.westendrepairs.uk'] as $name) $get($name)->assertOk()->assertDontSee('raq-picker',false);
        foreach (['testweb.houseofrepairs.co.uk','testweb.houseofrepairs.uk','testweb.westendrepairs.co.uk'] as $name) {
            $get($name,false)->assertDontSee('raq-picker',false);
        }
        // Shared verified House aliases can link to the other domain's stored legal page; no other shop can.
        $get('testweb.houseofrepairs.co.uk')->assertSee('const policyAliases = ["houseofrepairs.uk"];',false);
        $get('testweb.houseofrepairs.uk')->assertSee('const policyAliases = ["houseofrepairs.co.uk"];',false);
        $get('testweb.westendrepairs.co.uk')->assertSee('const policyAliases = [];',false);
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['default_branch_id'=>50]);
        $get('testweb.houseofrepairs.co.uk')->assertSee('const policyAliases = [];',false);
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['default_branch_id'=>49]);
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['preview_only'=>true]);
        $get('testweb.houseofrepairs.co.uk')->assertSee('const policyAliases = [];',false);
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['preview_only'=>false]);
        // Enrollment stays per hostname even where two hosts share shop/branch.
        config(['ra_quick_models.targets'=>'testweb.houseofrepairs.co.uk=44:49']);
        $get('testweb.houseofrepairs.co.uk')->assertOk()->assertSee('raq-picker',false);
        $get('testweb.houseofrepairs.uk')->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_quick_models.targets'=>'testweb.houseofrepairs.uk=44:49']);
        $get('testweb.houseofrepairs.uk')->assertOk()->assertSee('raq-picker',false);
        $get('testweb.houseofrepairs.co.uk')->assertOk()->assertDontSee('raq-picker',false);
        config(['ra_quick_models.targets'=>implode(',',$targets)]);
        DB::table('ra_frontend_sites')->where('host','testweb.westendrepairs.co.uk')->update(['storefront_enabled'=>false]);
        $get('testweb.westendrepairs.co.uk')->assertDontSee('raq-picker',false);
        DB::table('ra_frontend_sites')->where('host','testweb.westendrepairs.co.uk')->update(['storefront_enabled'=>true]);
        $get('testweb.westendrepairs.co.uk')->assertOk()->assertSee('raq-picker',false);
        // A matching configured host cannot borrow another tenant/branch or activate a preview-only row.
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['default_branch_id'=>50]);
        $get('testweb.houseofrepairs.uk')->assertStatus(503)->assertDontSee('raq-picker',false);
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['default_branch_id'=>49,'preview_only'=>true]);
        $get('testweb.houseofrepairs.uk')->assertOk()->assertDontSee('raq-picker',false);
        DB::table('ra_frontend_sites')->where('host','testweb.houseofrepairs.uk')->update(['preview_only'=>false]);
        DB::table('ra_storefront_domains')->insert(['domain'=>'testweb.houseofrepairs.uk','ra_shop_id'=>45,'default_branch_id'=>50,'created_at'=>now(),'updated_at'=>now()]);
        $get('testweb.houseofrepairs.uk')->assertDontSee('raq-picker',false);
        DB::table('ra_storefront_domains')->where('domain','testweb.houseofrepairs.uk')->delete();
        $get('testweb.houseofrepairs.uk')->assertOk()->assertSee('raq-picker',false);
        // Same generic retail permissions, but only Top Mobile's online marks are on hold.
        $top='testweb.topmobilerepair.co.uk';
        config(['app.url'=>'https://pos.example.test','ra_stripe.mode'=>'test','ra_stripe.checkout_enabled'=>true,
            'ra_financial.actions_enabled'=>true,'ra_stripe.website_checkout'=>true,'ra_stripe.website_wallets'=>true]);
        foreach ([26=>$top,27=>$other] as $id=>$name) {
            $key='sk_test_fixture'.$id;
            DB::table('ra_stripe_settings')->insert(['ra_shop_id'=>$id,'mode'=>'test','enabled'=>true,
                'publishable_key'=>'pk_test_fixture'.$id,'secret_key_encrypted'=>Crypt::encryptString($key)]);
            DB::table('ra_website_wallets')->insert(['ra_shop_id'=>$id,'mode'=>'test','apple_pay'=>true,'google_pay'=>true,
                'config_id'=>'pmc_fixture'.$id,'key_print'=>hash_hmac('sha256',$key,config('app.key')),'synced_at'=>now()]);
            foreach (['card','apple_pay','google_pay','pay_at_store'] as $method) {
                DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>$id,'mode'=>'test','method'=>$method,'enabled'=>true]);
                DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$id,'workflow'=>'buy','method'=>$method,'allowed'=>true]);
            }
            // A signed merchant with no current inventory could publish stock later.
            StorefrontTenant::use($id,$branch[$id],$name);
            $checkout=app(\App\Services\RaStorefrontOnlinePay::class);
            $permissions=app(\App\Services\RaPaymentMethods::class);
            $this->assertTrue($checkout->available($id)); // Tenant alone, no signed website.
            $this->collectionScope($name);
            $this->assertSame($id!==26,$checkout->available($id));
            $this->assertContains('pay_at_store',$permissions->eligible($id,'buy'));
            if ($id===26) {
                $this->assertSame(['pay_at_store'],$permissions->eligible(26,'buy'));
                $existing=json_encode(['online_payment'=>['session_id'=>'cs_test_existing','mode'=>'test','status'=>'paid']],JSON_THROW_ON_ERROR);
                $rowId=\App\Services\StorefrontRequests::table()->insertGetId([
                    'ra_shop_id'=>26,'ra_branch_id'=>30,'kind'=>'buy','reference'=>'ORD-ABCDEF123456',
                    'request_key'=>(string)\Illuminate\Support\Str::uuid(),'fingerprint'=>hash('sha256','fixture'),
                    'customer_name'=>'Synthetic','customer_email'=>'buyer@example.test','customer_phone'=>'07700900012',
                    'details'=>$existing,'total_pence'=>1200,'created_at'=>now(),'updated_at'=>now()]);
                $this->assertNull($checkout->start(26,'ORD-ABCDEF123456'));
                $this->assertSame('paid',$checkout->confirm(26,'cs_test_existing'));
                $this->assertSame($existing,\App\Services\StorefrontRequests::table()->find($rowId)->details);
                $this->assertSame('pay_at_store',$permissions->assertAllowed(26,'buy','pay_at_store'));
                $this->assertSame([],$permissions->eligible(26,'sell'));
                StorefrontTenant::use(26,31,$name);
                $this->assertTrue($checkout->available(26));
                StorefrontTenant::use(26,30,$name);
                request()->attributes->set(\App\Support\RaDedicatedStorefront::CUSTOMER,false);
                $this->assertTrue($checkout->available(26));
                $this->collectionScope('topmobilerepair.co.uk');
                StorefrontTenant::use(26,30,'topmobilerepair.co.uk');
                $this->assertTrue($checkout->available(26));
                StorefrontTenant::reset();
                $this->assertTrue($checkout->available(26));
            }
            $this->collectionScope(null);
            StorefrontTenant::reset();
            $page=$get($name)->assertOk()->assertSee('raq-picker',false)->assertSee('Card at the counter',false)->getContent();
            $this->assertSame(1,preg_match('/const marks = (.*);/',$page,$match));
            $this->assertEqualsCanonicalizing($id===26?[]:['visa','mastercard','apple_pay','google_pay'],
                array_keys(json_decode($match[1],true,512,JSON_THROW_ON_ERROR)));
            if ($dir=getenv('RA_QUICK_MODELS_FIXTURES')) file_put_contents($dir.'/signed-'.$id.'.html',$page);
        }
        $get($top,false)->assertDontSee('raq-picker',false);
        $get('topmobilerepair.co.uk')->assertOk()->assertDontSee('raq-picker',false);
        foreach (['26:31','27:30'] as $wrong) {
            config(['ra_quick_models.targets'=>$top.'='.$wrong]);
            $get($top)->assertOk()->assertDontSee('raq-picker',false);
        }
        config(['ra_quick_models.targets'=>implode(',',$targets)]);
        DB::table('ra_frontend_sites')->where('host',$other)->update(['default_branch_id'=>null]);
        $get($other)->assertOk()->assertDontSee('raq-picker',false);
        DB::table('ra_frontend_sites')->where('host',$other)->update(['default_branch_id'=>$branch[27]]);
        RaBranch::query()->forceCreate(['id'=>2,'ra_shop_id'=>19,'name'=>'New first','is_active'=>true]);
        $get('testweb.5gconnect.co.uk')->assertOk()->assertDontSee('raq-picker',false);
        $get($host,false)->assertDontSee('raq-picker',false);
        DB::table('ra_frontend_sites')->where('host',$host)->update(['preview_only'=>true]);
        $get($host)->assertOk()->assertDontSee('raq-picker',false);
        StorefrontTenant::use(27,$branch[27],$other);
        $this->collectionScope($other);
        config(['ra_storefront_themes.own_look_enabled'=>true,'ra_storefront_themes.spt_designs_enabled'=>true,
            'ra_storefront_themes.layout_designs_enabled'=>true,'ra_accessories_theme.enabled'=>true]);
        $native=0;
        $legacy=[];
        foreach (\App\Services\RaStorefrontThemes::all() as $theme) {
            if ($theme['status']!=='ready') continue;
            $html=\App\Services\RaStorefrontThemes::template($theme);
            $got=RaQuickModels::page($html,27,'synthetic');
            $this->assertStringContainsString('Full name',$got,$theme['slug']);
            if ($theme['template']==='core:dedicated-shop') {
                ++$native;
                if ($dir = getenv('RA_QUICK_MODELS_FIXTURES')) {
                    $fields=['profile'=>['name'=>'Fixture','mainBranchId'=>31,
                        'branches'=>[['id'=>31,'name'=>'Fixture','address'=>'Sample Road']]],
                        'headline'=>'Repairs','intro'=>'Choose a device','canQuote'=>true];
                    $rendered=\App\Http\Controllers\RaDedicatedStorefrontController::fill($got,$fields,'synthetic','fixture-token');
                    file_put_contents($dir.'/'.basename($theme['slug']).'.html',$rendered);
                }
                $this->assertStringContainsString('raq-picker',$got,$theme['slug']);
                $this->assertStringNotContainsString('First name *',$got,$theme['slug']);
                $this->assertStringNotContainsString('__RA_MARKS__',$got,$theme['slug']);
            } else {
                $legacy[]=$theme['slug'];
                $this->assertSame($html,$got,$theme['slug']);
            }
        }
        $this->assertSame(72,$native);
        $this->assertEqualsCanonicalizing(['accessories','phonelabs-v3'],$legacy);
        $this->collectionScope(null);
        StorefrontTenant::reset();
    }
}
