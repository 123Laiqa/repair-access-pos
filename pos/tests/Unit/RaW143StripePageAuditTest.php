<?php
namespace Tests\Unit;

use App\Services\RaW143StripePageAudit;
use PHPUnit\Framework\TestCase;

final class RaW143StripePageAuditTest extends TestCase
{
    private function attempt(): array { return ['mode'=>'test','stripe_payment_intent_id'=>'pi_123']; }
    private function charge(): array { return ['id'=>'ch_1','payment_intent'=>'pi_123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]; }
    private function page(array $items=[], bool $more=false): array { return ['data'=>$items,'has_more'=>$more]; }
    private function audit(array $charges, array $refunds, array $disputes, ?array $attempt=null): array {
        return (new RaW143StripePageAudit())->evaluate($attempt ?? $this->attempt(),$charges,$refunds,$disputes);
    }
    public function test_complete_offline_snapshot_never_authorizes_payment(): void {
        $r=$this->audit([$this->page([$this->charge()])],[$this->page()],[$this->page()]);
        self::assertTrue($r['snapshot_consistent']);
        self::assertFalse($r['authenticated_retrieval_proven']);
        self::assertFalse($r['pagination_scope_proven']);
        self::assertFalse($r['financial_settlement_verified']);
        self::assertFalse($r['stock_release_authorized']);
        self::assertFalse($r['handover_authorized']);
    }
    public function test_missing_pages_fail_closed(): void {
        $r=$this->audit([$this->page([$this->charge()])],[],[]);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('refunds_pages_missing',$r['blockers']);
    }
    public function test_incomplete_pagination_fails(): void {
        $r=$this->audit([$this->page([$this->charge()],true)],[$this->page()],[$this->page()]);
        self::assertContains('charges_pagination_incomplete',$r['blockers']);
    }
    public function test_invalid_page_schema_fails(): void {
        $r=$this->audit([['data'=>[],'has_more'=>'false']],[$this->page()],[$this->page()]);
        self::assertContains('charges_invalid_page',$r['blockers']);
    }
    public function test_duplicate_charge_fails(): void {
        $r=$this->audit([$this->page([$this->charge(),$this->charge()])],[$this->page()],[$this->page()]);
        self::assertContains('charges_invalid_or_duplicate_item',$r['blockers']);
    }
    public function test_wrong_charge_intent_fails(): void {
        $c=$this->charge(); $c['payment_intent']='pi_other';
        $r=$this->audit([$this->page([$c])],[$this->page()],[$this->page()]);
        self::assertContains('charge_identity_or_mode_mismatch',$r['blockers']);
    }
    public function test_refund_is_never_ignored(): void {
        $r=$this->audit([$this->page([$this->charge()])],[$this->page([['id'=>'re_1','payment_intent'=>'pi_123','charge'=>'ch_1','livemode'=>false]])],[$this->page()]);
        self::assertContains('refund_present',$r['blockers']);
    }
    public function test_dispute_is_never_ignored(): void {
        $r=$this->audit([$this->page([$this->charge()])],[$this->page()],[$this->page([['id'=>'dp_1','payment_intent'=>'pi_123','charge'=>'ch_1','livemode'=>false]])]);
        self::assertContains('dispute_present',$r['blockers']);
    }
    public function test_live_attempt_rejected(): void {
        $a=$this->attempt();$a['mode']='live';
        $r=$this->audit([$this->page([$this->charge()])],[$this->page()],[$this->page()],$a);
        self::assertContains('invalid_test_attempt',$r['blockers']);
        self::assertFalse($r['live_payments_enabled']);
    }
    public function test_unknown_charge_reversal_rejected(): void {
        $c=$this->charge();unset($c['disputed']);
        $r=$this->audit([$this->page([$c])],[$this->page()],[$this->page()]);
        self::assertContains('charge_reversal_or_unknown',$r['blockers']);
    }
}
