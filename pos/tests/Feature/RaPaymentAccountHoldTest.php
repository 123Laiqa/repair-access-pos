<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Services\RaPaymentAccountHold;
use App\Services\RaPaymentMethods;
use App\Services\RaStorefrontOnlinePay;
use App\Services\RaStripePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// Shops 26 and 27 had another business's Stripe account saved: no new live payment on any route until it is their own.
final class RaPaymentAccountHoldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url'=>'https://pos.example.test','ra_stripe.mode'=>'live','ra_stripe.live_enabled'=>true,'ra_stripe.checkout_enabled'=>true,
            'ra_financial.actions_enabled'=>true,'ra_stripe.website_checkout'=>true,'ra_postcode.reviewed_merchants'=>[],
            'ra_postcode.phonelabs_live_elements_account'=>'acct_phonelabs1']);
        foreach ([3,20,26,27] as $id) {
            RaShop::query()->forceCreate(['id'=>$id,'name'=>'Fixture '.$id,'slug'=>'fixture-'.$id,'contact_email'=>'s'.$id.'@example.test','status'=>'approved']);
            foreach (['test','live'] as $mode) {
                DB::table('ra_stripe_settings')->insert(['ra_shop_id'=>$id,'mode'=>$mode,'publishable_key'=>'pk_'.$mode.'_shop'.$id,
                    'secret_key_encrypted'=>Crypt::encryptString('sk_'.$mode.'_shop'.$id),'enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
                foreach (['card','pay_at_store'] as $m) DB::table('ra_payment_method_settings')->insert(['ra_shop_id'=>$id,'mode'=>$mode,'method'=>$m,'enabled'=>1]);
            }
            foreach (['repair','buy'] as $w) foreach (['card','pay_at_store'] as $m)
                DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id'=>$id,'workflow'=>$w,'method'=>$m,'allowed'=>1]);
        }
    }

    private function stripe(): RaStripePaymentService { return app(RaStripePaymentService::class); }
    private function pin(int $shop,array $over=[]): void
    {
        config(['ra_postcode.reviewed_merchants'=>[$shop=>$over+['account'=>'acct_own'.$shop,'pk_sha256'=>hash('sha256','pk_live_shop'.$shop),
            'business_sha256'=>hash('sha256','Fixture '.$shop)]]]);
    }

    public function test_held_shops_cannot_create_a_payment_but_keep_counter_refunds_and_settings(): void
    {
        foreach ([26,27] as $shop) {
            $this->assertFalse($this->stripe()->creationAvailable($shop));
            $this->assertFalse(app(RaStorefrontOnlinePay::class)->available($shop));
            foreach (['repair','buy'] as $w) $this->assertSame(['pay_at_store'],app(RaPaymentMethods::class)->eligible($shop,$w));
            try { $this->stripe()->assertCreation($shop,'live'); $this->fail('Held shop could create a payment.'); }
            catch (ValidationException $e) { $this->assertStringContainsString('Pay at Store',$e->getMessage()); }
            // Refunds and checks on payments already taken still open the shop's own saved account.
            $this->assertInstanceOf(\Stripe\StripeClient::class,$this->stripe()->clientForShop($shop,'live'));
            // The owner can still save and switch on the right keys, then confirm them.
            $this->assertTrue($this->stripe()->localReadiness($shop,'live')['can_enable']);
        }
        foreach ([3,20] as $shop) {
            $this->assertTrue($this->stripe()->creationAvailable($shop));
            $this->assertSame(['card','pay_at_store'],app(RaPaymentMethods::class)->eligible($shop,'buy'));
        }
        $this->assertFalse(RaPaymentAccountHold::held(27,'test'));
    }

    public function test_only_the_shops_own_confirmed_account_ends_the_hold(): void
    {
        $this->pin(27);
        $this->assertTrue($this->stripe()->creationAvailable(27));
        $this->assertFalse($this->stripe()->creationAvailable(26));
        $this->pin(27,['account'=>'acct_phonelabs1']);
        $this->assertTrue(RaPaymentAccountHold::held(27));
        $this->pin(27);
        DB::table('ra_stripe_settings')->where(['ra_shop_id'=>27,'mode'=>'live'])->update(['publishable_key'=>'pk_live_changed']);
        $this->assertTrue(RaPaymentAccountHold::held(27));
        // Phone Labs' key saved under shop 27, even with a review naming that key.
        DB::table('ra_stripe_settings')->where(['ra_shop_id'=>27,'mode'=>'live'])->update(['publishable_key'=>'pk_live_shop3']);
        $this->pin(27,['pk_sha256'=>hash('sha256','pk_live_shop3')]);
        $this->assertTrue(RaPaymentAccountHold::held(27));
        $this->assertTrue($this->stripe()->creationAvailable(3));
        // No safeguard configured, or no table to read: stay held.
        $this->pin(27); config(['ra_postcode.phonelabs_live_elements_account'=>'']);
        $this->assertTrue(RaPaymentAccountHold::held(27));
    }
}
