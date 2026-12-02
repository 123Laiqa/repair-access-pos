<?php
namespace Tests\Unit;

use App\Services\RaW143StripeEvidenceIntegrityGate;
use PHPUnit\Framework\TestCase;

final class RaW143StripeEvidenceIntegrityGateTest extends TestCase
{
    private function attempt(): array { return ['mode'=>'test','stripe_payment_intent_id'=>'pi_123']; }
    private function charge(): array { return ['id'=>'ch_123','payment_intent'=>'pi_123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]; }
    private function page(array $data=[], bool $more=false): array { return ['data'=>$data,'has_more'=>$more]; }
    private function runGate(?array $charges=null, ?array $refunds=null, ?array $disputes=null, ?array $attempt=null): array
    {
        return (new RaW143StripeEvidenceIntegrityGate())->inspect($attempt ?? $this->attempt(), $charges ?? [$this->page([$this->charge()])], $refunds ?? [$this->page()], $disputes ?? [$this->page()]);
    }
    private function blocked(string $blocker, ?array $charges=null, ?array $refunds=null, ?array $disputes=null): void
    {
        $result=$this->runGate($charges,$refunds,$disputes);
        self::assertFalse($result['snapshot_consistent']);
        self::assertContains($blocker,$result['blockers']);
        self::assertFalse($result['financial_settlement_verified']);
    }
    public function test_clean_offline_snapshot_is_consistent_but_never_authorized(): void
    {
        $r=$this->runGate();
        self::assertTrue($r['snapshot_consistent']);
        self::assertTrue($r['integrity_gate_offline_only']);
        foreach (['authenticated_retrieval_proven','pagination_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $key) self::assertFalse($r[$key]);
    }
    public function test_invalid_charge_id_prefix(): void { $c=$this->charge();$c['id']='re_123';$this->blocked('charges_invalid_id_prefix',[$this->page([$c])]); }
    public function test_invalid_refund_id_prefix(): void { $this->blocked('refunds_invalid_id_prefix',null,[$this->page([['id'=>'ch_456','payment_intent'=>'pi_123','livemode'=>false,'charge'=>'ch_123']])]); }
    public function test_invalid_dispute_id_prefix(): void { $this->blocked('disputes_invalid_id_prefix',null,null,[$this->page([['id'=>'re_456','payment_intent'=>'pi_123','livemode'=>false,'charge'=>'ch_123']])]); }
    public function test_wrong_refund_intent(): void { $this->blocked('refunds_scope_conflict',null,[$this->page([['id'=>'re_456','payment_intent'=>'pi_other','livemode'=>false,'charge'=>'ch_123']])]); }
    public function test_live_dispute(): void { $this->blocked('disputes_scope_conflict',null,null,[$this->page([['id'=>'dp_456','payment_intent'=>'pi_123','livemode'=>true,'charge'=>'ch_123']])]); }
    public function test_negative_charge_amount(): void { $c=$this->charge();$c['amount']=-1;$this->blocked('charge_invalid_amount',[$this->page([$c])]); }
    public function test_capture_greater_than_charge(): void { $c=$this->charge();$c['amount']=100;$c['amount_captured']=101;$this->blocked('charge_capture_exceeds_amount',[$this->page([$c])]); }
    public function test_unpaid_charge(): void { $c=$this->charge();$c['paid']=false;$this->blocked('charge_not_paid',[$this->page([$c])]); }
    public function test_pending_charge(): void { $c=$this->charge();$c['status']='pending';$this->blocked('charge_status_not_succeeded',[$this->page([$c])]); }
    public function test_incomplete_pagination_remains_blocked(): void { $this->blocked('charges_pagination_incomplete',[$this->page([$this->charge()],true)]); }
    public function test_duplicate_charge_remains_blocked(): void { $this->blocked('charges_invalid_or_duplicate_item',[$this->page([$this->charge(),$this->charge()])]); }
    public function test_refund_missing_charge_reference(): void { $this->blocked('refunds_invalid_charge_reference',null,[$this->page([['id'=>'re_456','payment_intent'=>'pi_123','livemode'=>false,'charge'=>'bad']])]); }
    public function test_dispute_missing_charge_reference(): void { $this->blocked('disputes_invalid_charge_reference',null,null,[$this->page([['id'=>'dp_456','payment_intent'=>'pi_123','livemode'=>false,'charge'=>'bad']])]); }
}
