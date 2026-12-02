<?php
namespace Tests\Unit;
use App\Services\RaW142RepairReadinessService;
use PHPUnit\Framework\TestCase;
final class RaW142ReadinessPolicyTest extends TestCase {
    public function test_no_blockers_still_never_certifies_payment_or_handover(): void {
        $r=RaW142RepairReadinessService::result([], 7, 1000, 1000);
        $this->assertTrue($r['evidence_checks_passed']);
        $this->assertFalse($r['financial_settlement_verified']);
        $this->assertFalse($r['handover_authorized']);
        $this->assertSame('W84_HTTP_423',$r['handover_policy_lock']);
    }
    public function test_blockers_are_unique_and_prevent_evidence_pass(): void {
        $r=RaW142RepairReadinessService::result(['MISSING','MISSING'],null,0,0);
        $this->assertFalse($r['evidence_checks_passed']);
        $this->assertSame(['MISSING'],$r['blockers']);
        $this->assertFalse($r['financial_settlement_verified']);
    }
}
