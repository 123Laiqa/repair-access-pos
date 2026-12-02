<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedOfflineEvidenceBoundary;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedOfflineEvidenceBoundaryTest extends TestCase
{
    private function attempt(): array { return ['mode'=>'test', 'stripe_payment_intent_id'=>'pi_ABC123']; }
    private function charge(): array { return ['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]; }
    private function pages(): array { return ['charges'=>[['data'=>[$this->charge()],'has_more'=>false]],'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]]; }
    private function inspectSnapshot(?array $attempt=null, ?array $pages=null, int $limit=20, int $size=100): array
    { return (new RaW143StripeSealedOfflineEvidenceBoundary())->inspect($attempt ?? $this->attempt(),$pages ?? $this->pages(),$limit,$size); }
    private function rejects(array $attempt, array $pages, int $limit=20, int $size=100): void
    {
        try { $this->inspectSnapshot($attempt,$pages,$limit,$size); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Sealed offline evidence boundary failed closed.',$e->getMessage()); self::assertNull($e->getPrevious()); }
    }
    public function test_clean_snapshot_still_has_no_authority(): void
    {
        $r=$this->inspectSnapshot(); self::assertTrue($r['snapshot_consistent']); self::assertTrue($r['sealed_array_only']);
        self::assertTrue($r['no_client_or_callback_accepted']); self::assertFalse($r['network_requests_performed']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
    }
    public function test_negative_amount_blocked(): void { $p=$this->pages();$p['charges'][0]['data'][0]['amount']=-1;$r=$this->inspectSnapshot(pages:$p);self::assertFalse($r['snapshot_consistent']);self::assertContains('charge_invalid_amount',$r['blockers']); }
    public function test_pending_charge_blocked(): void { $p=$this->pages();$p['charges'][0]['data'][0]['status']='pending';$r=$this->inspectSnapshot(pages:$p);self::assertFalse($r['snapshot_consistent']);self::assertContains('charge_status_not_succeeded',$r['blockers']); }
    public function test_refund_blocked(): void { $p=$this->pages();$p['refunds'][0]['data'][]=['id'=>'re_123','payment_intent'=>'pi_ABC123','livemode'=>false,'charge'=>'ch_123'];$r=$this->inspectSnapshot(pages:$p);self::assertContains('refund_present',$r['blockers']); }
    public function test_incomplete_pagination_blocked(): void { $p=$this->pages();$p['charges'][0]['has_more']=true;$r=$this->inspectSnapshot(pages:$p);self::assertContains('charges_pagination_incomplete',$r['blockers']); }
    public function test_wrong_intent_blocked(): void { $p=$this->pages();$p['charges'][0]['data'][0]['payment_intent']='pi_WRONG';$r=$this->inspectSnapshot(pages:$p);self::assertFalse($r['snapshot_consistent']); }
    public function test_live_attempt_rejected(): void { $a=$this->attempt();$a['mode']='live';$this->rejects($a,$this->pages()); }
    public function test_extra_evidence_kind_rejected(): void { $p=$this->pages();$p['other']=[];$this->rejects($this->attempt(),$p); }
    public function test_missing_evidence_kind_rejected(): void { $p=$this->pages();unset($p['disputes']);$this->rejects($this->attempt(),$p); }
    public function test_object_field_rejected_before_audit(): void { $p=$this->pages();$p['charges'][0]['data'][0]['payload']=new \stdClass();$this->rejects($this->attempt(),$p); }
    public function test_callable_field_rejected_before_audit(): void { $p=$this->pages();$p['charges'][0]['data'][0]['payload']=static fn()=>true;$this->rejects($this->attempt(),$p); }
    public function test_oversized_page_rejected(): void { $p=$this->pages();$this->rejects($this->attempt(),$p,20,0); }
    public function test_excess_pages_rejected(): void { $p=$this->pages();$p['charges'][]=['data'=>[],'has_more'=>false];$this->rejects($this->attempt(),$p,1,100); }
    public function test_malformed_has_more_rejected(): void { $p=$this->pages();$p['charges'][0]['has_more']='false';$this->rejects($this->attempt(),$p); }
    public function test_duplicate_charge_blocked(): void { $p=$this->pages();$p['charges'][0]['data'][]=$this->charge();$r=$this->inspectSnapshot(pages:$p);self::assertContains('charges_invalid_or_duplicate_item',$r['blockers']); }
}
