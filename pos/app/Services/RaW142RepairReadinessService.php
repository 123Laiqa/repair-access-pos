<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W142-A: diagnostic only. NEVER authorizes payment, collection, or handover. */
final class RaW142RepairReadinessService
{
    public function evaluate(int $shopId, int $branchId, int $repairId): array
    {
        $codes = [];
        $add = static function (string $code) use (&$codes): void { if (!in_array($code, $codes, true)) $codes[] = $code; };
        $tables = ['ra_repairs','ra_repair_qc_checks','ra_repair_qc_approvals',
            'ra_repair_collection_identity_checks','ra_repair_issued_invoices',
            'ra_repair_invoice_allocations','ra_repair_receipt_reviews',
            'ra_repair_receipt_reversal_evidence','ra_repair_sale_links'];
        foreach ($tables as $table) if (!Schema::hasTable($table)) $add('SCHEMA_MISSING_'.strtoupper($table));
        if (count($codes)) return self::result($codes, null, 0, 0);

        $repair = DB::table('ra_repairs')->where('id',$repairId)->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$branchId)->first();
        if (!$repair) return self::result(['REPAIR_NOT_FOUND_IN_SCOPE'], null, 0, 0);
        if ($repair->status !== 'completed') $add('REPAIR_NOT_COMPLETED');

        $approval = DB::table('ra_repair_qc_approvals')->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)->first();
        $qc = $approval ? DB::table('ra_repair_qc_checks')->where('id',$approval->ra_repair_qc_check_id)
            ->where('ra_shop_id',$shopId)->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)->first() : null;
        if (!$approval || !$qc || $qc->result !== 'pass' || (int)$qc->recorded_by === (int)$approval->approved_by) $add('QC_APPROVAL_MISSING_OR_INVALID');

        $identity = DB::table('ra_repair_collection_identity_checks')->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)->orderByDesc('id')->first();
        if (!$identity || $identity->status !== 'verified' || $identity->reviewed_by === null ||
            (int)$identity->recorded_by === (int)$identity->reviewed_by) $add('RECIPIENT_IDENTITY_NOT_INDEPENDENTLY_VERIFIED');

        $invoice = DB::table('ra_repair_issued_invoices')->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)
            ->where('ra_customer_id',$repair->ra_customer_id)->first();
        $gross = 0; $reviewed = 0;
        if (!$invoice || $invoice->status !== 'issued' || $invoice->currency !== 'GBP' || (int)$invoice->gross_pence <= 0) {
            $add('VALID_ISSUED_INVOICE_MISSING');
        } else {
            $gross = (int)$invoice->gross_pence;
            $allocations = DB::table('ra_repair_invoice_allocations')->where('ra_shop_id',$shopId)
                ->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)
                ->where('ra_repair_issued_invoice_id',$invoice->id)->get();
            if ($allocations->contains(fn($a) => $a->status === 'pending_review')) $add('ALLOCATION_PENDING_REVIEW');
            foreach ($allocations->where('status','reviewed_evidence') as $a) {
                $receipt = DB::table('ra_repair_receipt_reviews')->where('id',$a->ra_repair_receipt_review_id)
                    ->where('ra_shop_id',$shopId)->where('ra_branch_id',$branchId)
                    ->where('ra_repair_id',$repairId)
                    ->where('ra_repair_charge_authorization_id',$invoice->ra_repair_charge_authorization_id)->first();
                if (!$receipt || $receipt->status !== 'verified_evidence' || $receipt->reviewed_by === null ||
                    (int)$receipt->recorded_by === (int)$receipt->reviewed_by ||
                    (int)$receipt->amount_pence !== (int)$a->amount_pence ||
                    $a->reviewed_by === null || (int)$a->allocated_by === (int)$a->reviewed_by) {
                    $add('ALLOCATION_RECEIPT_EVIDENCE_INVALID'); continue;
                }
                $reversals = DB::table('ra_repair_receipt_reversal_evidence')->where('ra_shop_id',$shopId)
                    ->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)
                    ->where('ra_repair_receipt_review_id',$receipt->id)->get();
                if ($reversals->contains(fn($r) => $r->status !== 'rejected')) {
                    $add('REVERSAL_EVIDENCE_REQUIRES_RECONCILIATION'); continue;
                }
                $reviewed += (int)$a->amount_pence;
            }
            if ($reviewed !== $gross) $add('REVIEWED_EVIDENCE_NOT_EQUAL_INVOICE');
        }
        if (DB::table('ra_repair_sale_links')->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$branchId)->where('ra_repair_id',$repairId)->exists()) $add('POS_SALE_LINK_REQUIRES_SEPARATE_RECONCILIATION');
        return self::result($codes, $invoice ? (int)$invoice->id : null, $gross, $reviewed);
    }

    public static function result(array $codes, ?int $invoiceId, int $grossPence, int $reviewedEvidencePence): array
    {
        return ['diagnostic_only'=>true,'financial_settlement_verified'=>false,
            'handover_authorized'=>false,'handover_policy_lock'=>'W84_HTTP_423',
            'evidence_checks_passed'=>count($codes)===0,'blockers'=>array_values(array_unique($codes)),
            'invoice_id'=>$invoiceId,'invoice_gross_pence'=>$grossPence,
            'reviewed_evidence_pence'=>$reviewedEvidencePence];
    }
}
