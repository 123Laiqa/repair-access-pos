<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\{RaOwnerMerchant, RaStripePaymentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Schema};
use Tests\TestCase;

class RaOwnerMerchantTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private object $account;
    private const URL='/pos/stripe-settings/testweb';
    private const SETTINGS='/pos/settings/stripe';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_quick_models.checkout_sites'=>\App\Services\RaQuickModels::VERIFIED]);
        config(['app.url'=>'https://pos.example.test','ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,
            'ra_postcode.phonelabs_live_elements_account'=>'acct_Synthetic3','ra_postcode.reviewed_merchants'=>[]]);
        foreach ([20,26,39] as $shop) {
            RaShop::forceCreate(['id'=>$shop,'name'=>'Shop '.$shop,'slug'=>'fixture'.$shop,'contact_email'=>'shop'.$shop.'@example.test','status'=>'approved']);
        }
        $this->owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'synthetic-owner-only',
            'ra_shop_id'=>20,'ra_role'=>'owner','ra_status'=>'active']);
        $this->actingAs($this->owner);
        $this->account=(object)['id'=>'acct_Synthetic20','country'=>'GB','charges_enabled'=>true,
            'business_profile'=>(object)['name'=>'Synthetic Business'],'capabilities'=>(object)['card_payments'=>'active']];
        $client=\Mockery::mock(\Stripe\StripeClient::class);
        $client->paymentMethodDomains=\Mockery::mock();
        $client->paymentMethodDomains->shouldReceive('all')->andReturn((object)['data'=>[]]);
        $client->accounts=\Mockery::mock();
        $client->accounts->shouldReceive('retrieve')->andReturnUsing(fn()=>$this->account);
        $this->partialMock(RaStripePaymentService::class,fn($m)=>$m->shouldReceive('clientForShop')->with(20,'live')->andReturn($client));
        $this->post(self::SETTINGS,['publishable_key'=>'pk_live_synthetic20','secret_key'=>'sk_live_synthetic20'])->assertRedirect();
    }

    private function review(): array
    {
        $this->post(self::URL,['step'=>'review'])->assertRedirect()->assertSessionHasNoErrors();
        $page=$this->get(self::SETTINGS)->assertOk()->assertSee('Synthetic Business')->assertSee('GB account')
            ->assertSee('Charges enabled')->assertSee('Account ending ic20')->assertDontSee('acct_Synthetic20')
            ->assertDontSee('sk_live_synthetic20')->assertDontSee('pk_live_synthetic20');
        $this->assertSame(1,preg_match('/name="nonce" value="([a-f0-9]+)"/',$page->getContent(),$match));
        return ['step'=>'confirm','nonce'=>$match[1],'ownership'=>1,'account_id'=>'acct_Synthetic20',
            'dashboard_pk'=>'pk_live_synthetic20','current_password'=>'synthetic-owner-only'];
    }

    public function test_owner_review_confirmation_rotation_and_replay(): void
    {
        $confirm=$this->review();
        $this->assertNull(RaOwnerMerchant::pin(20));
        $this->post(self::URL,$confirm)->assertSessionHasNoErrors();
        $this->assertSame('acct_Synthetic20',RaOwnerMerchant::pin(20)['account']);
        $this->assertFalse((bool)DB::table('ra_stripe_settings')->where('ra_shop_id',20)->value('enabled'));
        $this->assertStringNotContainsString('acct_Synthetic20',json_encode(DB::table(RaOwnerMerchant::TABLE)->first()));
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->post(self::SETTINGS,['publishable_key'=>'pk_live_synthetic20','secret_key'=>'sk_live_rotation'])->assertRedirect();
        $this->assertNull(RaOwnerMerchant::pin(20));
        $this->assertNull(DB::table(RaOwnerMerchant::TABLE)->value('confirmed_at'));
    }

    public function test_owner_only_diagnostics_and_independent_card_approval(): void
    {
        config(['ra_postcode.reviewed_merchants'=>[39=>[],19=>'invalid']]);
        DB::table('ra_frontend_sites')->insert(['host'=>'testweb.hexhalifax.co.uk','slug'=>'merchant-review',
            'ra_shop_id'=>20,'secret'=>Crypt::encryptString('synthetic-only'),'status'=>'active',
            'storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>20,'mode'=>'live','method'=>'apple_pay','enabled'=>1]);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>20,'workflow'=>'repair','method'=>'apple_pay','allowed'=>1]);
        $confirm=$this->review();
        $this->get(self::SETTINGS)->assertSee('Register or activate this payment domain')
            ->assertDontSee(hash('sha256','pk_live_synthetic20'))->assertDontSee('acct_Synthetic20');
        $this->post(self::URL,$confirm)->assertSessionHasNoErrors();
        $this->assertSame('acct_Synthetic20',RaOwnerMerchant::pin(20)['account']);
        $this->account->business_profile->name='Renamed Business';
        $this->post(self::URL,['step'=>'review']);
        $this->get(self::SETTINGS)->assertSee('The Stripe business name changed');
        $this->account->id='acct_Different';
        $this->post(self::URL,['step'=>'review']);
        $this->get(self::SETTINGS)->assertSee('different merchant')->assertDontSee('acct_Different')
            ->assertDontSee('Confirm this merchant for my test website');
        $this->account->id='acct_Synthetic20';
        $this->post(self::SETTINGS,['publishable_key'=>'pk_live_synthetic20','secret_key'=>'sk_live_rotation'])->assertRedirect();
        $this->post(self::URL,['step'=>'review']);
        $this->get(self::SETTINGS)->assertSee('The saved keys changed');
    }

    public function test_stale_review_wrong_password_and_different_provider_fail_closed(): void
    {
        foreach (['ownership'=>0,'current_password'=>'wrong','dashboard_pk'=>'pk_live_wrong','account_id'=>'acct_wrong'] as $key=>$value) {
            $this->travel(2)->minutes();
            $this->post(self::URL,[$key=>$value]+$this->review())->assertSessionHasErrors('merchant')->assertSessionMissing('_old_input');
        }
        $confirm=$this->review();
        $this->account->business_profile->name='Different merchant';
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->account->business_profile->name='Synthetic Business';
        $this->travel(2)->minutes();
        $confirm=$this->review();
        DB::table('ra_stripe_settings')->where('ra_shop_id',20)->update(['secret_key_encrypted'=>Crypt::encryptString('sk_live_other')]);
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $confirm=$this->review();
        $this->travel(6)->minutes();
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->assertDatabaseCount(RaOwnerMerchant::TABLE,0);
    }

    public function test_held_shop_staff_and_duplicate_accounts_cannot_confirm(): void
    {
        $confirm=$this->review();
        DB::table(RaOwnerMerchant::TABLE)->insert(['ra_shop_id'=>39,'confirmed_by'=>1,'account_hash'=>hash('sha256','acct_Synthetic20'),
            'pk_hash'=>hash('sha256','pk_live_other'),'proof'=>'fixture']);
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->assertNull(RaOwnerMerchant::pin(20));
        $this->owner->update(['ra_shop_id'=>26]);
        $this->post(self::URL,['step'=>'review'])->assertForbidden();
        $this->owner->update(['ra_shop_id'=>20,'ra_role'=>'manager']);
        $this->post(self::URL,['step'=>'review'])->assertForbidden();
    }

    public function test_database_enforces_unique_accounts_and_publishable_keys_after_parallel_reviews(): void
    {
        $this->post(self::URL,$this->review())->assertSessionHasNoErrors();
        $record=(array)DB::table(RaOwnerMerchant::TABLE)->where('ra_shop_id',20)->first();
        foreach (['account_hash','pk_hash'] as $changed) {
            try {
                DB::table(RaOwnerMerchant::TABLE)->insert(['ra_shop_id'=>39,$changed=>hash('sha256','another')]+$record);
                $this->fail('A second shop claimed a reserved account or key.');
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $this->assertDatabaseCount(RaOwnerMerchant::TABLE,1);
            }
        }
        $this->assertSame('acct_Synthetic20',RaOwnerMerchant::pin(20)['account']);
    }

    public function test_provider_restrictions_and_recent_saved_key_conflict_are_checked_again(): void
    {
        $confirm=$this->review();
        $this->account->charges_enabled=false;
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->account->charges_enabled=true;
        $confirm=$this->review();
        $this->account->country='US';
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->account->country='GB';
        $confirm=$this->review();
        DB::table('ra_stripe_settings')->insert(['ra_shop_id'=>39,'mode'=>'live','publishable_key'=>'pk_live_synthetic20',
            'secret_key_encrypted'=>Crypt::encryptString('sk_live_synthetic39'),'enabled'=>false]);
        $this->post(self::URL,$confirm)->assertSessionHasErrors('merchant');
        $this->assertNull(RaOwnerMerchant::pin(20));
    }

    public function test_upgrade_with_saved_settings_starts_unapproved_and_does_not_change_keys(): void
    {
        $before=DB::table('ra_stripe_settings')->first();
        $migration=require database_path('migrations/2026_12_31_130000_create_ra_testweb_merchant_reviews.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable(RaOwnerMerchant::TABLE));
        $this->assertNull(RaOwnerMerchant::pin(20));
        $migration->up();
        $this->assertDatabaseCount(RaOwnerMerchant::TABLE,0);
        $this->assertEquals($before,DB::table('ra_stripe_settings')->first());
    }
    public function test_top_replacement_merchant_self_serve_blocks_each_old_fingerprint_and_keeps_store_independent(): void
    {
        $this->owner->update(['ra_shop_id'=>26]);
        config(['ra_stripe.website_checkout'=>true,'ra_stripe.checkout_enabled'=>true,'ra_financial.actions_enabled'=>true,
            'ra_postcode.collection_payment_enabled'=>true,'ra_postcode.top_mobile_rejected_merchant'=>[],
            'ra_quick_models.targets'=>'testweb.topmobilerepair.co.uk=26:30','ra_postcode.local_enabled'=>true,
            'ra_postcode.local_shops'=>\App\Services\RaLocalPostcodeLookup::TESTWEB_BATCH,
            'ra_website_home.repair_modes_enabled'=>true,'ra_stripe.website_wallets'=>true]);
        \App\Models\RaBranch::query()->forceCreate(['id'=>30,'ra_shop_id'=>26,'name'=>'Fixture Top branch','is_active'=>true]);
        DB::table('ra_frontend_sites')->insert(['host'=>'testweb.topmobilerepair.co.uk','slug'=>'top-review','ra_shop_id'=>26,'default_branch_id'=>30,
            'secret'=>Crypt::encryptString('fixture-only'),'status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        $this->post('/pos/website/settings/services',['methods'=>['repair'=>['in_store'=>['enabled'=>1,'charge_enabled'=>0]]]])->assertSessionHasNoErrors();
        $this->post('/pos/website/settings/payments',['methods'=>['pay_at_store'=>1],'workflow'=>['repair'=>['pay_at_store'=>1],'buy'=>['pay_at_store'=>1]]])->assertSessionHasNoErrors();
        // The owner can always save store counter payment and actual service choice without Stripe keys.
        $this->assertSame(['pay_at_store'],app(\App\Services\RaPaymentMethods::class)->eligible(26,'repair'));
        $this->assertTrue(app(\App\Services\RaServiceQuote::class)->methods(26)['repair']['in_store']['enabled']);
        $this->post(self::URL,['step'=>'review'])->assertForbidden();
        $rejected=['account_sha256'=>hash('sha256','acct_oldFixture26'),'pk_sha256'=>hash('sha256','pk_live_oldFixture26'),
            'business_sha256'=>hash('sha256','Wrong merchant fixture')];
        $proof=['account'=>'acct_newFixture26','pk_sha256'=>hash('sha256','pk_live_newFixture26'),'business_sha256'=>hash('sha256','Correct Top Fixture')];
        $this->assertFalse(\App\Services\RaTestwebPaymentReview::uniquePin(26,$proof));
        config(['ra_postcode.top_mobile_rejected_merchant'=>array_diff_key($rejected,['business_sha256'=>true])]);
        $this->post(self::URL,['step'=>'review'])->assertForbidden();
        config(['ra_postcode.top_mobile_rejected_merchant'=>$rejected]);
        $this->assertTrue(RaOwnerMerchant::available(26));
        $this->assertFalse(\App\Services\RaTestwebPaymentReview::uniquePin(26,['account'=>'acct_oldFixture26']+$proof));
        $this->assertFalse(\App\Services\RaTestwebPaymentReview::uniquePin(26,['pk_sha256'=>$rejected['pk_sha256']]+$proof));
        $this->assertFalse(\App\Services\RaTestwebPaymentReview::uniquePin(26,['business_sha256'=>$rejected['business_sha256']]+$proof));
        $this->assertTrue(\App\Services\RaTestwebPaymentReview::uniquePin(26,$proof));
        $this->account=(object)['id'=>'acct_oldFixture26','country'=>'GB','charges_enabled'=>true,
            'business_profile'=>(object)['name'=>'Wrong merchant fixture'],'capabilities'=>(object)['card_payments'=>'active']];
        $client=\Mockery::mock(\Stripe\StripeClient::class);
        $client->accounts=\Mockery::mock();
        $client->accounts->shouldReceive('retrieve')->andReturnUsing(fn()=>$this->account);
        $this->app->make(RaStripePaymentService::class)->shouldReceive('clientForShop')->with(26,'live')->andReturn($client);
        $this->post(self::SETTINGS,['publishable_key'=>'pk_live_newFixture26','secret_key'=>'sk_live_oldFixture26'])->assertRedirect();
        $this->post(self::URL,['step'=>'review'])->assertSessionHasNoErrors();
        $this->get(self::SETTINGS)->assertSee('previously incorrect merchant')->assertDontSee('Confirm this merchant for my test website');
        [$display,$oldPin]=RaOwnerMerchant::inspect(26);
        $this->assertFalse($display['allowed']);
        try { RaOwnerMerchant::confirm(26,$this->owner->id,$oldPin); $this->fail('Direct old merchant confirmation bypassed rejection.'); }
        catch (\RuntimeException) { $this->assertNull(RaOwnerMerchant::pin(26)); }
        DB::table(RaOwnerMerchant::TABLE)->insert(['ra_shop_id'=>26,'confirmed_by'=>$this->owner->id,'account_hash'=>hash('sha256',$oldPin['account']),
            'pk_hash'=>$oldPin['pk_sha256'],'proof'=>Crypt::encryptString(json_encode($oldPin,JSON_THROW_ON_ERROR)),'confirmed_at'=>now()]);
        $this->assertNull(RaOwnerMerchant::pin(26),'Historic old proof cannot survive the protected exclusion.');
        $this->account->business_profile->name='Renamed wrong merchant';
        $this->post(self::URL,['step'=>'review'])->assertSessionHasNoErrors();
        $this->get(self::SETTINGS)->assertSee('previously incorrect merchant')->assertDontSee('Confirm this merchant for my test website');
        $this->assertNull(RaOwnerMerchant::pin(26));
        $this->get('/pos/website/settings/payments')->assertOk()->assertSee('Merchant confirmation required')->assertSee('Pay at Store');
        $this->post('/pos/website/settings/card-payments',['on'=>1,'understood'=>1])->assertSessionHasErrors('card_payments');
        $this->post('/pos/stripe-settings/enabled',['mode'=>'live','enabled'=>1,'acceptance_confirmed'=>1])->assertStatus(409);
        $this->assertFalse((bool)DB::table('ra_stripe_settings')->where('ra_shop_id',26)->value('enabled'));
        $scope=config('ra_quick_models.checkout_sites');
        config(['ra_quick_models.checkout_sites'=>[]]);
        $this->assertTrue(\App\Services\RaTestwebPaymentReview::ownerConfigScope(26,'live'));
        $this->post('/pos/stripe-settings/enabled',['mode'=>'live','enabled'=>1,'acceptance_confirmed'=>1])->assertStatus(409);
        $this->post('/pos/website/settings/card-payments',['on'=>1,'understood'=>1])->assertSessionHasErrors('card_payments');
        $this->post('/pos/website/settings/wallets',['apple_pay'=>1])->assertSessionHasErrors('wallets');
        config(['ra_quick_models.checkout_sites'=>$scope]);
        // A stale wallet row and legacy enabled master flag must not mutate the wrong provider.
        DB::table('ra_stripe_settings')->where('ra_shop_id',26)->update(['enabled'=>true]);
        DB::table('ra_website_wallets')->updateOrInsert(['ra_shop_id'=>26,'mode'=>'live'],['config_id'=>'pmc_old_fixture','key_print'=>str_repeat('a',64),
            'apple_pay'=>true,'google_pay'=>true,'synced_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->post('/pos/website/settings/payments',['methods'=>['pay_at_store'=>1,'card'=>1],
            'workflow'=>['buy'=>['card'=>1,'pay_at_store'=>1],'repair'=>['pay_at_store'=>1]]])->assertSessionHasNoErrors();
        $this->post('/pos/website/settings/wallets',['apple_pay'=>1,'google_pay'=>1])->assertSessionHasErrors('wallets');
        $this->assertSame('pmc_old_fixture',DB::table('ra_website_wallets')->where('ra_shop_id',26)->value('config_id'));
        $this->assertFalse(app(\App\Services\RaWebsiteWallets::class)->refresh(26));
        DB::table('ra_stripe_settings')->where('ra_shop_id',26)->update(['enabled'=>false]);
        $this->account->id='acct_newFixture26';
        $this->account->business_profile->name='Correct Top Fixture';
        $this->post(self::SETTINGS,['publishable_key'=>'pk_live_newFixture26','secret_key'=>'sk_live_newFixture26'])->assertRedirect();
        $this->post(self::URL,['step'=>'review'])->assertSessionHasNoErrors();
        $page=$this->get(self::SETTINGS)->assertOk()->assertSee('Correct Top Fixture')->assertSee('Confirm this merchant for my test website')
            ->assertDontSee('acct_newFixture26')->assertDontSee('sk_live_newFixture26')->assertDontSee($rejected['account_sha256']);
        $this->assertSame(1,preg_match('/name="nonce" value="([a-f0-9]+)"/',$page->getContent(),$match));
        $this->post(self::URL,['step'=>'confirm','nonce'=>$match[1],'ownership'=>1,'account_id'=>'acct_newFixture26',
            'dashboard_pk'=>'pk_live_newFixture26','current_password'=>'synthetic-owner-only'])->assertSessionHasNoErrors();
        $this->assertSame('acct_newFixture26',RaOwnerMerchant::pin(26)['account']);
        $this->assertFalse((bool)DB::table('ra_stripe_settings')->where('ra_shop_id',26)->value('enabled'));
        $this->post('/pos/website/settings/payments',['methods'=>['pay_at_store'=>1,'card'=>1],
            'workflow'=>['repair'=>['pay_at_store'=>1,'card'=>1],'buy'=>['pay_at_store'=>1]]])->assertSessionHasNoErrors();
        $this->account->id='acct_oldFixture26';
        $this->post('/pos/website/settings/card-payments',['on'=>1,'understood'=>1])->assertSessionHasErrors('card_payments');
        $this->post('/pos/stripe-settings/enabled',['mode'=>'live','enabled'=>1,'acceptance_confirmed'=>1])->assertStatus(409);
        $this->assertFalse((bool)DB::table('ra_stripe_settings')->where('ra_shop_id',26)->value('enabled'));
        $this->account->id='acct_newFixture26';
        $this->post('/pos/website/settings/card-payments',['on'=>1,'understood'=>1])->assertSessionHasNoErrors();
        $this->post('/pos/stripe-settings/enabled',['mode'=>'live','enabled'=>0])->assertRedirect();
        $this->post('/pos/stripe-settings/enabled',['mode'=>'live','enabled'=>1,'acceptance_confirmed'=>1])->assertRedirect();

        $this->assertTrue((bool)DB::table('ra_stripe_settings')->where('ra_shop_id',26)->value('enabled'));
        $this->get('/pos/website/settings/payments')->assertOk()->assertSee('Card is configured on for Buy')->assertDontSee('Merchant confirmation required');
        // Verified own account saves wallet preferences from the OR of distinct
        // Repair/Buy permission combinations, without changing either matrix.
        $make=fn($id,$default,$apple,$google)=>\Stripe\PaymentMethodConfiguration::constructFrom([
            'id'=>$id,'object'=>'payment_method_configuration','active'=>true,'is_default'=>$default,'application'=>null,
            'apple_pay'=>['display_preference'=>['preference'=>$apple,'value'=>$apple]],'google_pay'=>['display_preference'=>['preference'=>$google,'value'=>$google]]]);
        $pmc=\Mockery::mock();$writes=[];$race=false;
        $pmc->shouldReceive('all')->andReturn((object)['data'=>[$make('pmc_fixture_default',true,'on','on')]]);
        $write=function($params)use($make,&$writes,&$race){
            $a=$params['apple_pay']['display_preference']['preference'];$g=$params['google_pay']['display_preference']['preference'];
            $writes[]=[$a,$g];
            if($race) DB::table('ra_stripe_settings')->where('ra_shop_id',26)->update(['secret_key_encrypted'=>Crypt::encryptString('sk_live_changed_during_provider_fixture')]);
            return $make('pmc_correct_fixture',false,$a,$g);
        };
        $pmc->shouldReceive('create')->once()->andReturnUsing($write);
        $pmc->shouldReceive('update')->andReturnUsing(fn($id,$p)=>$write($p));
        $client->paymentMethodConfigurations=$pmc;
        $client->paymentMethodDomains=\Mockery::mock();
        $client->paymentMethodDomains->shouldReceive('all')->andReturn((object)['data'=>[]]);
        $methods=['pay_at_store'=>1,'card'=>1,'apple_pay'=>1,'google_pay'=>1];
        $matrix=fn()=>app(\App\Services\RaPaymentMethods::class)->workflowMatrix(26);
        // Repair-only Apple Pay, including no Buy card, must enable provider Apple without enabling Buy.
        $this->post('/pos/website/settings/payments',['methods'=>$methods,
            'workflow'=>['repair'=>['pay_at_store'=>1,'card'=>1,'apple_pay'=>1],'buy'=>['pay_at_store'=>1]]])->assertSessionHasNoErrors();
        $this->assertSame([['on','off']],$writes);
        $this->assertTrue($matrix()['repair']['apple_pay']);$this->assertFalse($matrix()['buy']['apple_pay']);$this->assertFalse($matrix()['buy']['card']);
        // Reverse: Buy-only Google, Repair off. Explicit choices remain exactly as saved.
        $this->post('/pos/website/settings/payments',['methods'=>$methods,
            'workflow'=>['repair'=>['pay_at_store'=>1],'buy'=>['pay_at_store'=>1,'card'=>1,'google_pay'=>1]]])->assertSessionHasNoErrors();
        $this->assertSame(['off','on'],end($writes));
        $this->assertTrue($matrix()['buy']['google_pay']);$this->assertFalse($matrix()['repair']['google_pay']);$this->assertFalse($matrix()['repair']['card']);
        // Both workflows can choose different wallets; provider preference is the OR.
        $this->post('/pos/website/settings/payments',['methods'=>$methods,
            'workflow'=>['repair'=>['pay_at_store'=>1,'card'=>1,'apple_pay'=>1],'buy'=>['pay_at_store'=>1,'card'=>1,'google_pay'=>1]]])->assertSessionHasNoErrors();
        $this->assertSame(['on','on'],end($writes));
        $this->assertFalse($matrix()['buy']['apple_pay']);$this->assertFalse($matrix()['repair']['google_pay']);
        $this->assertSame('pmc_correct_fixture',DB::table('ra_website_wallets')->where('ra_shop_id',26)->value('config_id'));
        $this->account->id='acct_oldFixture26';
        $n=count($writes);
        $this->post('/pos/website/settings/wallets')->assertSessionHasErrors('wallets');
        $this->assertCount($n,$writes);
        $this->assertSame('pmc_correct_fixture',DB::table('ra_website_wallets')->where('ra_shop_id',26)->value('config_id'));
        $this->account->id='acct_newFixture26';

        // Fresh signed forwarding route reads owner confirmation and exact provider identity.
        $host='testweb.topmobilerepair.co.uk';$uri='/shop-catalogue.php';
        $get=function()use($host,$uri){
            \App\Support\StorefrontTenant::reset(); \App\Support\RaFrontendSites::forgetInstalled();$this->flushHeaders();
            $ts=(string)time();
            return $this->withHeaders(['X-RA-Site'=>$host,'X-RA-Ts'=>$ts,'X-RA-Sig'=>hash_hmac('sha256',
                \App\Support\RaFrontendSites::signatureBase($ts,$host,'GET',$uri,'203.0.113.9'),'fixture-only'),
                'X-RA-Client-IP'=>'203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk'.$uri)->assertOk();
        };
        $get()->assertJsonPath('shop.websiteFulfilment.repair.paymentOptions.store.payAtStore',true)
            ->assertJsonPath('shop.websiteFulfilment.repair.paymentOptions.store.online',true)->assertJsonPath('shop.websiteFulfilment.repair.inlineRepair',true);
        $this->account->id='acct_oldFixture26';
        $get()->assertJsonPath('shop.websiteFulfilment.repair.paymentOptions.store.payAtStore',true)
            ->assertJsonPath('shop.websiteFulfilment.repair.paymentOptions.store.online',false)->assertJsonPath('shop.websiteFulfilment.repair.inlineRepair',false);
        $this->assertSame(0,DB::table('ra_storefront_requests')->count());
        // A pre-existing independently reviewed pin cannot reauthorize the rejected merchant.
        config(['ra_postcode.reviewed_merchants'=>[26=>['account'=>'acct_oldFixture26','pk_sha256'=>$proof['pk_sha256'],'business_sha256'=>$proof['business_sha256']]]]);
        $get()->assertJsonPath('shop.websiteFulfilment.repair.paymentOptions.store.online',false);
        \App\Support\StorefrontTenant::reset();$this->flushHeaders();
        config(['ra_postcode.reviewed_merchants'=>[]]);
        $this->account->id='acct_newFixture26';
        $oldWallet=DB::table('ra_website_wallets')->where('ra_shop_id',26)->first();
        $oldMatrix=$matrix();$race=true;$n=count($writes);
        try {
            app(\App\Services\RaWebsiteWallets::class)->save(26,true,true);
            $this->fail('Rotated credentials must not receive the old provider configuration.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('wallets',$e->errors());
        }
        $this->assertCount($n+1,$writes,'Synthetic provider call completed before rotation was detected.');
        $this->assertEquals($oldWallet,DB::table('ra_website_wallets')->where('ra_shop_id',26)->first(),'Old remote configuration must not become associated with rotated credentials.');
        $this->assertSame($oldMatrix,$matrix(),'No local workflow flags changed during failed association.');
        $this->assertNull(RaOwnerMerchant::pin(26));
        $this->assertNull(app(\App\Services\RaWebsiteWallets::class)->configFor(26));
    }
    public function test_previous_review_and_pending_website_hold_block_key_rotation_after_scope_rollback(): void
    {
        $this->post(self::URL,$this->review())->assertSessionHasNoErrors();
        DB::table('ra_storefront_requests')->insert(['ra_shop_id'=>20,'ra_branch_id'=>24,'request_key'=>(string)\Illuminate\Support\Str::uuid(),
            'fingerprint'=>str_repeat('b',64),'reference'=>'REP-FIXTURE-HOLD','kind'=>'repair','status'=>'awaiting_payment',
            'customer_name'=>'Synthetic','customer_email'=>'fixture@example.test','customer_phone'=>'07700900123','total_pence'=>1000,
            'details'=>'{}','created_at'=>now(),'updated_at'=>now()]);
        config(['ra_quick_models.checkout_sites'=>[]]);
        $old=DB::table('ra_stripe_settings')->where('ra_shop_id',20)->first();
        $this->post(self::SETTINGS,['publishable_key'=>'pk_live_rotated20','secret_key'=>'sk_live_rotated20'])->assertStatus(409);
        $this->assertEquals($old,DB::table('ra_stripe_settings')->where('ra_shop_id',20)->first());
        $this->assertNotNull(DB::table(RaOwnerMerchant::TABLE)->where('ra_shop_id',20)->value('confirmed_at'));
    }
}
