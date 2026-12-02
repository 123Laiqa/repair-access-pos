<?php
namespace Tests\Unit;

use App\Services\RaW143StripeShopScopeGate;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeShopScopeGateTest extends TestCase
{
    private function attempt(): array { return ['id'=>17,'ra_shop_id'=>4,'mode'=>'test','stripe_payment_intent_id'=>'pi_ABC123','stripe_checkout_session_id'=>'cs_test_ABC123']; }
    private function settings(): array { return ['ra_shop_id'=>4,'mode'=>'test','enabled'=>true,'secret_key_encrypted'=>'encrypted-placeholder']; }
    private function rejected(array $attempt, array $settings, int $shop=4, int $id=17): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeShopScopeGate())->validate($shop,$id,$attempt,$settings);
    }
    public function test_valid_offline_preflight_never_authorizes(): void
    {
        $r=(new RaW143StripeShopScopeGate())->validate(4,17,$this->attempt(),$this->settings());
        self::assertSame(4,$r['shop_id']);
        self::assertTrue($r['offline_preflight_only']);
        foreach (['authenticated_retrieval_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $field) self::assertFalse($r[$field]);
    }
    public function test_cross_shop_attempt_rejected(): void { $a=$this->attempt();$a['ra_shop_id']=5;$this->rejected($a,$this->settings()); }
    public function test_cross_shop_settings_rejected(): void { $s=$this->settings();$s['ra_shop_id']=5;$this->rejected($this->attempt(),$s); }
    public function test_wrong_attempt_rejected(): void { $this->rejected($this->attempt(),$this->settings(),4,18); }
    public function test_live_attempt_rejected(): void { $a=$this->attempt();$a['mode']='live';$this->rejected($a,$this->settings()); }
    public function test_live_settings_rejected(): void { $s=$this->settings();$s['mode']='live';$this->rejected($this->attempt(),$s); }
    public function test_disabled_settings_rejected(): void { $s=$this->settings();$s['enabled']=false;$this->rejected($this->attempt(),$s); }
    public function test_missing_secret_rejected(): void { $s=$this->settings();$s['secret_key_encrypted']='';$this->rejected($this->attempt(),$s); }
    public function test_missing_intent_rejected(): void { $a=$this->attempt();$a['stripe_payment_intent_id']=null;$this->rejected($a,$this->settings()); }
    public function test_invalid_session_rejected(): void { $a=$this->attempt();$a['stripe_checkout_session_id']='cs_live_abc';$this->rejected($a,$this->settings()); }
}
