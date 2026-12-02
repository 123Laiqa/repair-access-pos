<?php

namespace Tests\Unit;

use App\Services\RaW143StripeOfflineOrchestrator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeOfflineOrchestratorTest extends TestCase
{
    private function attempt(): array
    {
        return ['id'=>17, 'ra_shop_id'=>4, 'mode'=>'test', 'stripe_payment_intent_id'=>'pi_ABC123', 'stripe_checkout_session_id'=>'cs_test_ABC123'];
    }
    private function settings(): array
    {
        return ['ra_shop_id'=>4, 'mode'=>'test', 'enabled'=>true, 'secret_key_encrypted'=>'encrypted-placeholder'];
    }
    private function client(array $pages = [], ?array &$calls = null): object
    {
        $result = new \stdClass();
        foreach (['charges', 'refunds', 'disputes'] as $kind) {
            $page = $pages[$kind] ?? ['data'=>[], 'has_more'=>false];
            $result->{$kind} = new class($kind, $page, $calls) {
                public function __construct(private string $kind, private array $page, private mixed &$calls) {}
                public function all(array $params): array
                {
                    $this->calls[] = [$this->kind, $params];
                    return $this->page;
                }
            };
        }
        return $result;
    }
    private function evaluateScenario(?array $attempt = null, ?array $settings = null, ?object $client = null, int $shopId = 4, int $attemptId = 17, int $limit = 20, int $size = 100): array
    {
        return (new RaW143StripeOfflineOrchestrator())->evaluate($shopId, $attemptId, $attempt ?? $this->attempt(), $settings ?? $this->settings(), $client ?? $this->client(), $limit, $size);
    }
    public function test_empty_evidence_is_blocked_and_never_authorizes(): void
    {
        $r = $this->evaluateScenario();
        self::assertFalse($r['audit']['snapshot_consistent']);
        self::assertContains('no_charge_evidence', $r['audit']['blockers']);
        foreach (['authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $key) self::assertFalse($r[$key]);
    }
    public function test_complete_mock_snapshot_still_never_authorizes(): void
    {
        $charge = ['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0];
        $r = $this->evaluateScenario(client: $this->client(['charges'=>['data'=>[$charge],'has_more'=>false]]));
        self::assertTrue($r['audit']['snapshot_consistent']);
        self::assertFalse($r['authenticated_retrieval_proven']);
        self::assertFalse($r['financial_settlement_verified']);
        self::assertFalse($r['handover_authorized']);
    }
    public function test_each_list_is_called_with_intent_filter(): void
    {
        $calls = [];
        $this->evaluateScenario(client: $this->client([], $calls));
        self::assertCount(3, $calls);
        self::assertSame(['charges','refunds','disputes'], array_column($calls, 0));
        foreach ($calls as $call) self::assertSame(['payment_intent'=>'pi_ABC123','limit'=>100], $call[1]);
    }
    public function test_cross_shop_attempt_rejected_before_client_calls(): void
    {
        $calls = []; $attempt = $this->attempt(); $attempt['ra_shop_id'] = 5;
        try { $this->evaluateScenario(attempt: $attempt, client: $this->client([], $calls)); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame([], $calls); }
    }
    public function test_cross_shop_settings_rejected_before_client_calls(): void
    {
        $calls = []; $settings = $this->settings(); $settings['ra_shop_id'] = 5;
        try { $this->evaluateScenario(settings: $settings, client: $this->client([], $calls)); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame([], $calls); }
    }
    public function test_disabled_settings_rejected_before_client_calls(): void
    {
        $calls = []; $settings = $this->settings(); $settings['enabled'] = false;
        try { $this->evaluateScenario(settings: $settings, client: $this->client([], $calls)); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame([], $calls); }
    }
    public function test_live_mode_rejected_before_client_calls(): void
    {
        $calls = []; $attempt = $this->attempt(); $attempt['mode'] = 'live';
        try { $this->evaluateScenario(attempt: $attempt, client: $this->client([], $calls)); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame([], $calls); }
    }
    public function test_wrong_attempt_id_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->evaluateScenario(attemptId: 18);
    }
    public function test_missing_sdk_service_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->evaluateScenario(client: new \stdClass());
    }
    public function test_invalid_pagination_bounds_rejected_before_client_calls(): void
    {
        $calls = [];
        try { $this->evaluateScenario(client: $this->client([], $calls), size: 101); self::fail('Expected rejection'); }
        catch (InvalidArgumentException $e) { self::assertSame([], $calls); }
    }
    public function test_refund_presence_blocks(): void
    {
        $charge = ['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0];
        $refund = ['id'=>'re_123','payment_intent'=>'pi_ABC123','livemode'=>false,'charge'=>'ch_123'];
        $r = $this->evaluateScenario(client: $this->client(['charges'=>['data'=>[$charge],'has_more'=>false],'refunds'=>['data'=>[$refund],'has_more'=>false]]));
        self::assertContains('refund_present', $r['audit']['blockers']);
        self::assertFalse($r['stock_consumption_authorized']);
    }
}
