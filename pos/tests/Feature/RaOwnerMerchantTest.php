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
}
