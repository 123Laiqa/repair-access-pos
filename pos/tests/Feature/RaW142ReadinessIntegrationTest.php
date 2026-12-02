<?php

namespace Tests\Feature;

use App\Services\RaW142RepairReadinessService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Isolated W142 evaluator integration tests. No production migrations or writes. */
final class RaW142ReadinessIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'sqlite' || DB::getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('W142-B tests require SQLite :memory: only.');
        }
        Schema::create('ra_repairs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_customer_id'); $t->string('status');
        });
        Schema::create('ra_repair_qc_checks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('recorded_by'); $t->string('result');
        });
        Schema::create('ra_repair_qc_approvals', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_repair_qc_check_id');
            $t->unsignedBigInteger('approved_by');
        });
        Schema::create('ra_repair_collection_identity_checks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('recorded_by');
            $t->unsignedBigInteger('reviewed_by')->nullable(); $t->string('status');
        });
        Schema::create('ra_repair_issued_invoices', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_customer_id');
            $t->unsignedBigInteger('ra_repair_charge_authorization_id');
            $t->unsignedBigInteger('gross_pence'); $t->string('currency'); $t->string('status');
        });
        Schema::create('ra_repair_invoice_allocations', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_repair_issued_invoice_id');
            $t->unsignedBigInteger('ra_repair_receipt_review_id'); $t->unsignedBigInteger('allocated_by');
            $t->unsignedBigInteger('reviewed_by')->nullable(); $t->unsignedBigInteger('amount_pence');
            $t->string('status');
        });
        Schema::create('ra_repair_receipt_reviews', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_repair_charge_authorization_id');
            $t->unsignedBigInteger('recorded_by'); $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('amount_pence'); $t->string('status');
        });
        Schema::create('ra_repair_receipt_reversal_evidence', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_repair_receipt_review_id');
            $t->string('status');
        });
        Schema::create('ra_repair_sale_links', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id');
        });
        $this->seedValidEvidence();
    }

    private function seedValidEvidence(): void
    {
        DB::table('ra_repairs')->insert(['id'=>101,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_customer_id'=>50,'status'=>'completed']);
        DB::table('ra_repair_qc_checks')->insert(['id'=>201,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'recorded_by'=>1001,'result'=>'pass']);
        DB::table('ra_repair_qc_approvals')->insert(['id'=>202,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'ra_repair_qc_check_id'=>201,'approved_by'=>1002]);
        DB::table('ra_repair_collection_identity_checks')->insert(['id'=>301,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'recorded_by'=>1001,'reviewed_by'=>1002,'status'=>'verified']);
        DB::table('ra_repair_issued_invoices')->insert(['id'=>401,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'ra_customer_id'=>50,'ra_repair_charge_authorization_id'=>501,'gross_pence'=>10000,'currency'=>'GBP','status'=>'issued']);
        DB::table('ra_repair_receipt_reviews')->insert(['id'=>601,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'ra_repair_charge_authorization_id'=>501,'recorded_by'=>1001,'reviewed_by'=>1002,'amount_pence'=>10000,'status'=>'verified_evidence']);
        DB::table('ra_repair_invoice_allocations')->insert(['id'=>701,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'ra_repair_issued_invoice_id'=>401,'ra_repair_receipt_review_id'=>601,'allocated_by'=>1001,'reviewed_by'=>1002,'amount_pence'=>10000,'status'=>'reviewed_evidence']);
    }

    private function evaluate(int $shop = 1, int $branch = 10, int $repair = 101): array
    {
        return app(RaW142RepairReadinessService::class)->evaluate($shop, $branch, $repair);
    }

    private function assertLocked(array $r): void
    {
        $this->assertTrue($r['diagnostic_only']);
        $this->assertFalse($r['financial_settlement_verified']);
        $this->assertFalse($r['handover_authorized']);
        $this->assertSame('W84_HTTP_423', $r['handover_policy_lock']);
    }

    public function test_complete_evidence_still_does_not_authorize_handover(): void
    {
        $r=$this->evaluate();
        $this->assertTrue($r['evidence_checks_passed']);
        $this->assertSame([], $r['blockers']);
        $this->assertSame(10000, $r['reviewed_evidence_pence']);
        $this->assertLocked($r);
    }

    public function test_wrong_shop_and_branch_are_not_found(): void
    {
        foreach ([[2,10],[1,11]] as [$shop,$branch]) {
            $r=$this->evaluate($shop,$branch);
            $this->assertContains('REPAIR_NOT_FOUND_IN_SCOPE',$r['blockers']);
            $this->assertLocked($r);
        }
    }

    public function test_uncompleted_repair_and_missing_qc_are_blocked(): void
    {
        DB::table('ra_repairs')->where('id',101)->update(['status'=>'in_progress']);
        DB::table('ra_repair_qc_approvals')->where('id',202)->delete();
        $r=$this->evaluate();
        $this->assertContains('REPAIR_NOT_COMPLETED',$r['blockers']);
        $this->assertContains('QC_APPROVAL_MISSING_OR_INVALID',$r['blockers']);
        $this->assertLocked($r);
    }

    public function test_latest_identity_rejection_blocks_older_verification(): void
    {
        DB::table('ra_repair_collection_identity_checks')->insert(['id'=>302,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'recorded_by'=>1001,'reviewed_by'=>1002,'status'=>'rejected']);
        $r=$this->evaluate();
        $this->assertContains('RECIPIENT_IDENTITY_NOT_INDEPENDENTLY_VERIFIED',$r['blockers']);
        $this->assertLocked($r);
    }

    public function test_missing_invoice_and_pending_allocation_are_reported(): void
    {
        DB::table('ra_repair_issued_invoices')->where('id',401)->delete();
        $r=$this->evaluate();
        $this->assertContains('VALID_ISSUED_INVOICE_MISSING',$r['blockers']);
        $this->assertLocked($r);
        DB::table('ra_repair_issued_invoices')->insert(['id'=>401,'ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'ra_customer_id'=>50,'ra_repair_charge_authorization_id'=>501,'gross_pence'=>10000,'currency'=>'GBP','status'=>'issued']);
        DB::table('ra_repair_invoice_allocations')->where('id',701)->update(['status'=>'pending_review']);
        $r=$this->evaluate();
        $this->assertContains('ALLOCATION_PENDING_REVIEW',$r['blockers']);
        $this->assertContains('REVIEWED_EVIDENCE_NOT_EQUAL_INVOICE',$r['blockers']);
        $this->assertLocked($r);
    }

    public function test_invalid_receipt_review_and_amount_mismatch_are_blocked(): void
    {
        DB::table('ra_repair_receipt_reviews')->where('id',601)->update(['reviewed_by'=>1001]);
        $r=$this->evaluate();
        $this->assertContains('ALLOCATION_RECEIPT_EVIDENCE_INVALID',$r['blockers']);
        $this->assertLocked($r);
        DB::table('ra_repair_receipt_reviews')->where('id',601)->update(['reviewed_by'=>1002]);
        DB::table('ra_repair_invoice_allocations')->where('id',701)->update(['amount_pence'=>9000]);
        $r=$this->evaluate();
        $this->assertContains('ALLOCATION_RECEIPT_EVIDENCE_INVALID',$r['blockers']);
        $this->assertLocked($r);
    }

    public function test_reversal_evidence_blocks_reconciliation(): void
    {
        DB::table('ra_repair_receipt_reversal_evidence')->insert(['ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101,'ra_repair_receipt_review_id'=>601,'status'=>'pending_review']);
        $r=$this->evaluate();
        $this->assertContains('REVERSAL_EVIDENCE_REQUIRES_RECONCILIATION',$r['blockers']);
        $this->assertSame(0,$r['reviewed_evidence_pence']);
        $this->assertLocked($r);
    }

    public function test_pos_sale_link_always_requires_separate_reconciliation(): void
    {
        DB::table('ra_repair_sale_links')->insert(['ra_shop_id'=>1,'ra_branch_id'=>10,'ra_repair_id'=>101]);
        $r=$this->evaluate();
        $this->assertContains('POS_SALE_LINK_REQUIRES_SEPARATE_RECONCILIATION',$r['blockers']);
        $this->assertLocked($r);
    }
}
