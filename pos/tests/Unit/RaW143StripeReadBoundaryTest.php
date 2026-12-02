<?php
namespace Tests\Unit;

use App\Services\RaW143StripeReadBoundary;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeReadBoundaryTest extends TestCase
{
    private function attempt(): array { return ['id'=>17,'ra_shop_id'=>4,'mode'=>'test','stripe_payment_intent_id'=>'pi_ABC123','stripe_checkout_session_id'=>'cs_test_ABC123']; }
    private function settings(): array { return ['ra_shop_id'=>4,'mode'=>'test','enabled'=>true,'secret_key_encrypted'=>'encrypted-placeholder']; }
    private function client(): object {
        $client = new \stdClass();
        foreach (['charges','refunds','disputes'] as $kind) {
            $client->{$kind} = new class { public function all(array $params): array { return ['data'=>[],'has_more'=>false]; } };
        }
        return $client;
    }
    private function check(?array $attempt = null, ?array $settings = null, ?callable $factory = null, ?callable $attemptLoader = null, ?callable $settingsLoader = null): array {
        return (new RaW143StripeReadBoundary())->evaluate(4,17,
            $attemptLoader ?? fn($shop,$id) => $attempt ?? $this->attempt(),
            $settingsLoader ?? fn($shop,$mode) => $settings ?? $this->settings(),
            $factory ?? fn($shop,$mode) => $this->client());
    }
    public function test_mock_read_boundary_never_authorizes(): void {
        $r=$this->check();
        self::assertFalse($r['audit']['snapshot_consistent']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $key) self::assertFalse($r[$key]);
    }
    public function test_loader_arguments_are_scoped(): void {
        $calls=[];
        $this->check(attemptLoader:function($shop,$id)use(&$calls){$calls[]=['attempt',$shop,$id];return $this->attempt();},settingsLoader:function($shop,$mode)use(&$calls){$calls[]=['settings',$shop,$mode];return $this->settings();},factory:function($shop,$mode)use(&$calls){$calls[]=['client',$shop,$mode];return $this->client();});
        self::assertSame([['attempt',4,17],['settings',4,'test'],['client',4,'test']],$calls);
    }
    public function test_wrong_shop_attempt_blocks_client(): void {
        $a=$this->attempt();$a['ra_shop_id']=5;$called=false;
        try {$this->check(attempt:$a,factory:function()use(&$called){$called=true;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_wrong_shop_settings_blocks_client(): void {
        $s=$this->settings();$s['ra_shop_id']=5;$called=false;
        try {$this->check(settings:$s,factory:function()use(&$called){$called=true;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_disabled_settings_blocks_client(): void {
        $s=$this->settings();$s['enabled']=false;$called=false;
        try {$this->check(settings:$s,factory:function()use(&$called){$called=true;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_missing_attempt_blocks_settings_and_client(): void {
        $settingsCalled=false;$clientCalled=false;
        try {$this->check(attemptLoader:fn()=>null,settingsLoader:function()use(&$settingsCalled){$settingsCalled=true;return $this->settings();},factory:function()use(&$clientCalled){$clientCalled=true;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($settingsCalled);self::assertFalse($clientCalled);}
    }
    public function test_missing_settings_blocks_client(): void {
        $called=false;
        try {$this->check(settingsLoader:fn()=>null,factory:function()use(&$called){$called=true;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_client_factory_failure_is_closed(): void {
        $this->expectException(RuntimeException::class);
        $this->check(factory:fn()=>throw new RuntimeException('test client failed'));
    }
    public function test_invalid_client_is_closed(): void {
        $this->expectException(RuntimeException::class);
        $this->check(factory:fn()=>null);
    }
    public function test_live_mode_attempt_is_closed(): void {
        $a=$this->attempt();$a['mode']='live';$this->expectException(RuntimeException::class);$this->check(attempt:$a);
    }
}
