<?php

namespace Tests\Unit;

use App\Services\RaInlineRepairCheckout as Checkout;
use PHPUnit\Framework\TestCase;

final class RaInlineRepairCheckoutContractTest extends TestCase
{
    private function fixture(): array
    {
        $row=(object)['id'=>91,'ra_shop_id'=>3,'customer_email'=>'synthetic@example.test','reference'=>'REP-ABCDE1234567'];
        $p=['host'=>'testweb.example.test','choice'=>'deposit','payment_types'=>['card','klarna'],'amount_pence'=>1100,
            'expires_at'=>1777777777,'payment_config'=>'pmc_fixture','wallets'=>['applePay'=>true,'googlePay'=>false]];
        $params=Checkout::parameters($row,$p,$row->reference);
        $mock=(object)['id'=>'cs_test_syntheticfixture','client_secret'=>'cs_test_syntheticfixture_secret_fixtureOnly',
            'ui_mode'=>'elements','status'=>'open','payment_status'=>'unpaid','livemode'=>false,'mode'=>'payment','currency'=>'gbp',
            'amount_total'=>1100,'client_reference_id'=>'collection-91','metadata'=>(object)$params['metadata']];
        return [$row,$p,$params,$mock];
    }

    public function test_elements_payload_pins_merchant_config_mode_amount_and_return(): void
    {
        [,,$params]=$this->fixture();
        $this->assertSame('elements',$params['ui_mode']);
        $this->assertSame(['card','klarna'],$params['allowed_payment_method_types']);
        $this->assertArrayNotHasKey('payment_method_types',$params);
        $this->assertFalse($params['adaptive_pricing']['enabled']);
        $this->assertSame('gbp',$params['line_items'][0]['price_data']['currency']);
        $this->assertSame(1100,$params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('https://testweb.example.test/shop-paid.php?ref=REP-ABCDE1234567&session_id={CHECKOUT_SESSION_ID}',$params['return_url']);
        $this->assertArrayNotHasKey('success_url',$params);
        $this->assertArrayNotHasKey('cancel_url',$params);
        $this->assertArrayNotHasKey('payment_method_configuration',$params);
        $this->assertSame('3',$params['metadata']['ra_shop_id']);
    }

    public function test_wallet_domain_matches_merchant_test_mode_and_eligible_method(): void
    {
        [,$p]=$this->fixture();
        $domain=(object)['domain_name'=>'testweb.example.test','enabled'=>true,'livemode'=>false,
            'apple_pay'=>(object)['status'=>'active'],'google_pay'=>(object)['status'=>'active']];
        $this->assertSame(['applePay'=>true,'googlePay'=>false],Checkout::activeWallets([$domain],$p['host'],['apple_pay']));
        $this->assertSame(['applePay'=>false,'googlePay'=>false],Checkout::activeWallets([$domain],'testweb.other.test',['apple_pay','google_pay']));
        $this->assertSame(['applePay'=>false,'googlePay'=>false],Checkout::activeWallets([$domain],$p['host'],['apple_pay','google_pay'],true));
        $domain->livemode=true;
        $this->assertSame(['applePay'=>true,'googlePay'=>true],Checkout::activeWallets([$domain],$p['host'],['apple_pay','google_pay'],true));
        $this->assertSame(['applePay'=>false,'googlePay'=>false],Checkout::activeWallets([$domain],$p['host'],['apple_pay','google_pay']));
    }

    public function test_provider_response_requires_exact_tenant_amount_unpaid_test_session(): void
    {
        [$row,$p,,$mock]=$this->fixture();
        $env=Checkout::browserEnvelope($mock,$row,$p,'pk_test_synthetic');
        $this->assertSame(1100,$env['duePence']);
        $this->assertSame($mock->id,$env['sessionId']);
        foreach(['amount_total'=>1,'currency'=>'usd','livemode'=>true,'payment_status'=>'paid','ui_mode'=>'hosted_page','client_secret'=>'unrelated'] as $key=>$value) {
            $m=clone $mock;$m->$key=$value;
            $this->assertNull(Checkout::browserEnvelope($m,$row,$p,'pk_test_synthetic'),$key);
        }
        $m=clone $mock;$m->metadata=clone $mock->metadata;$m->metadata->ra_shop_id='31';
        $this->assertNull(Checkout::browserEnvelope($m,$row,$p,'pk_test_synthetic'));
        $this->assertNull(Checkout::browserEnvelope($mock,$row,$p,'pk_live_synthetic'));
    }
}
