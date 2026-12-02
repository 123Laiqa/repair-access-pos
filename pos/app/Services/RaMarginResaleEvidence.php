<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Validates recorded return/refund evidence; never decides tax eligibility. */
class RaMarginResaleEvidence
{
    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages(['resale' => $message]);
        }
    }

    public function hasConsumedHistory(int $shopId, string $serial, bool $lock = false): bool
    {
        return (bool) DB::table('ra_margin_sale_postings')->where('ra_shop_id', $shopId)
            ->where('serial', $serial)->when($lock, fn ($q) => $q->lockForUpdate())->first(['id'])
            || (bool) DB::table('ra_margin_evidence')->where('ra_shop_id', $shopId)
                ->where('serial', $serial)->whereNotNull('ra_sale_line_id')
                ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id']);
    }

    public function context(int $shopId, int $returnLineId, bool $lock = false): array
    {
        $reference = DB::table('ra_sale_return_lines as l')
            ->join('ra_sale_returns as r', 'r.id', '=', 'l.ra_sale_return_id')
            ->join('ra_sale_lines as s', 's.id', '=', 'l.ra_sale_line_id')
            ->where('l.id', $returnLineId)->where('r.ra_shop_id', $shopId)
            ->select('r.id as return_id', 'r.ra_sale_id', 's.ra_product_id')->first();
        abort_unless($reference, 404);

        // Checkout locks the product before its margin evidence. Use the same
        // order here. All subsequent integrity evidence uses current locking
        // reads: callers may already have an older InnoDB REPEATABLE READ snapshot.
        $product = DB::table('ra_products')->where('id', $reference->ra_product_id)
            ->where('ra_shop_id', $shopId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure($product && $product->serialized && $product->is_active,
            'This return must relate to an active serialized product.');
        $sale = DB::table('ra_sales')->where('id', $reference->ra_sale_id)
            ->where('ra_shop_id', $shopId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $return = DB::table('ra_sale_returns')->where('id', $reference->return_id)
            ->where('ra_shop_id', $shopId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $returnLine = DB::table('ra_sale_return_lines')->where('id', $returnLineId)
            ->where('ra_sale_return_id', $reference->return_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure($sale && $sale->status === 'completed' && $return && $returnLine
            && in_array($return->status, ['approved', 'completed'], true)
            && (int) $return->ra_sale_id === (int) $sale->id
            && (int) $return->ra_branch_id === (int) $sale->ra_branch_id,
            'The original completed sale and approved return must match.');
        $line = DB::table('ra_sale_lines')->where('id', $returnLine->ra_sale_line_id)
            ->where('ra_sale_id', $sale->id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure($line && (int) $line->quantity === 1 && (int) $returnLine->quantity === 1
            && (int) $line->ra_product_id === (int) $product->id
            && $line->ra_serial_unit_id && (int) $line->line_pence > 0
            && (int) $returnLine->amount_pence === (int) $line->line_pence
            && (int) $returnLine->vat_pence === (int) $line->vat_pence,
            'The return must cover the entire original serialized sale line.');
        $posting = DB::table('ra_margin_sale_postings')->where('ra_shop_id', $shopId)
            ->where('ra_sale_line_id', $line->id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure((bool) $posting, 'The original sale has no recorded margin posting.');
        $source = DB::table('ra_margin_evidence')->where('id', $posting->ra_margin_evidence_id)
            ->where('ra_shop_id', $shopId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure($source && $source->eligibility_status === 'tax_approved'
            && (int) $source->ra_sale_line_id === (int) $line->id
            && (int) $source->ra_branch_id === (int) $sale->ra_branch_id
            && (int) $source->ra_product_id === (int) $product->id
            && (int) $posting->ra_sale_id === (int) $sale->id
            && (int) $posting->ra_branch_id === (int) $sale->ra_branch_id
            && (int) $posting->sale_pence === (int) $line->line_pence
            && (int) $posting->vat_pence === (int) $line->vat_pence
            && (int) $posting->purchase_pence > 0
            && (int) $posting->purchase_pence === (int) $source->purchase_pence
            && $posting->serial === $source->serial
            && in_array($source->supplier_type, ['private_individual', 'non_vat_registered_business', 'eligible_margin_dealer'], true),
            'Original acquisition evidence and its recorded margin posting must agree.');

        $serial = DB::table('ra_serial_units')->where('id', $line->ra_serial_unit_id)
            ->where('ra_shop_id', $shopId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure($serial && $serial->serial === $posting->serial
            && (int) $serial->ra_product_id === (int) $product->id
            && (int) $serial->ra_branch_id === (int) $sale->ra_branch_id
            && $serial->status === 'in_stock' && $serial->ra_sale_id === null,
            'The same IMEI/serial must be back in stock at the original branch.');
        $latestLine = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')
            ->where('s.ra_shop_id', $shopId)->where('s.status', 'completed')
            ->where('l.ra_serial_unit_id', $serial->id)->orderByDesc('l.id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['l.id']);
        $this->ensure((int) ($latestLine->id ?? 0) === (int) $line->id,
            'A later sale exists for this serial. Review its latest return instead.');
        $this->ensure((bool) DB::table('ra_branches')->where('id', $sale->ra_branch_id)
            ->where('ra_shop_id', $shopId)->whereNull('deleted_at')->where('is_active', true)
            ->when($lock, fn ($q) => $q->sharedLock())->first(['id']),
            'The original branch must be active.');
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shopId)
            ->where('ra_branch_id', $sale->ra_branch_id)->where('ra_product_id', $product->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['quantity']);
        $this->ensure((int) ($stock->quantity ?? 0) > 0,
            'The returned device has no available branch stock.');
        $this->ensure(!DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shopId)
            ->where('serial', $serial->serial)->where('status', 'reserved')
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id']),
            'This device is reserved for an online order. Resolve that reservation before resale review.');
        $this->ensure(!DB::table('ra_sale_voids')->where('ra_shop_id', $shopId)
            ->where('ra_sale_id', $sale->id)->whereNotIn('status', ['rejected', 'cancelled'])
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id']),
            'Resolve the original sale void request before preparing resale evidence.');

        $inspection = DB::table('ra_return_inspections')->where('ra_shop_id', $shopId)
            ->where('ra_sale_return_line_id', $returnLineId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $condition = DB::table('ra_return_condition_checks')->where('ra_shop_id', $shopId)
            ->where('ra_sale_return_line_id', $returnLineId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->ensure($inspection && $condition && $inspection->disposition === 'restock'
            && (bool) $returnLine->restock && in_array($inspection->condition, ['sealed', 'good'], true)
            && $inspection->condition === $condition->condition
            && $inspection->condition === $returnLine->condition,
            'Complete a matching sealed/good inspection and restock decision first.');

        $returnLines = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get(['amount_pence', 'vat_pence']);
        $accountSummary = app(RaRetailTenderService::class)->current($shopId, (int)$sale->id, $lock);
        if ($accountSummary !== null) {
            $credit = $accountSummary['credits']->firstWhere('ra_sale_return_id', $return->id);
            $this->ensure($credit && (int)$credit->total_pence === (int)$returnLines->sum('amount_pence')
                && (int)$credit->vat_pence === (int)$returnLines->sum('vat_pence'),
                'The full returned goods and recorded VAT need their original account credit before resale review.');
            $this->ensure($accountSummary['balance_due_pence'] === 0 && $accountSummary['refund_due_pence'] === 0
                && $accountSummary['pending_refund_pence'] === 0,
                'Settle the original payment account and complete any money due back before preparing resale evidence.');
        } else {
        $refunds = DB::table('ra_sale_refunds')->where('ra_sale_return_id', $return->id)
            ->whereIn('status', ['pending', 'completed'])->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $this->ensure($refunds->isNotEmpty() && $refunds->every(fn ($r) => $r->status === 'completed'),
            'Complete every refund for this return before preparing resale evidence.');
        $refunded = 0;
        $creditedVat = 0;
        foreach ($refunds as $refund) {
            $this->ensure((int) $refund->ra_shop_id === $shopId
                && (int) $refund->ra_branch_id === (int) $sale->ra_branch_id
                && (int) $refund->ra_sale_id === (int) $sale->id && (int) $refund->amount_pence > 0,
                'A refund has mismatched sale or branch details.');
            $notes = DB::table('ra_credit_notes')->where('ra_sale_refund_id', $refund->id)
                ->when($lock, fn ($q) => $q->lockForUpdate())->get();
            $note = $notes->first();
            $this->ensure($notes->count() === 1 && $note
                && (int) $note->ra_shop_id === $shopId
                && (int) $note->ra_branch_id === (int) $sale->ra_branch_id
                && (int) $note->ra_sale_id === (int) $sale->id
                && (int) $note->ra_sale_return_id === (int) $return->id
                && (int) $note->total_pence === (int) $refund->amount_pence
                && (int) $note->net_pence + (int) $note->vat_pence === (int) $note->total_pence,
                'Each completed refund needs its matching credit note before resale review.');
            $refunded += (int) $refund->amount_pence;
            $creditedVat += (int) $note->vat_pence;
        }
        $this->ensure($refunded === (int) $returnLines->sum('amount_pence')
            && $creditedVat === (int) $returnLines->sum('vat_pence'),
            'The full return amount and recorded VAT must be credited before resale review.');
        }

        return compact('product', 'sale', 'return', 'returnLine', 'line', 'posting', 'source', 'serial');
    }

    public function assertVersion(object $evidence, array $context): void
    {
        $source = $context['source'];
        $this->ensure((int) $evidence->resale_source_evidence_id === (int) $source->id
            && (int) $evidence->resale_return_line_id === (int) $context['returnLine']->id
            && (int) $evidence->ra_shop_id === (int) $source->ra_shop_id
            && (int) $evidence->ra_branch_id === (int) $source->ra_branch_id
            && (int) $evidence->ra_product_id === (int) $source->ra_product_id
            && (int) $evidence->purchase_pence === (int) $context['posting']->purchase_pence
            && $evidence->supplier_type === $source->supplier_type
            && $evidence->purchase_reference === $source->purchase_reference
            && $evidence->purchase_date === $source->purchase_date
            && $evidence->serial === $source->serial
            && $evidence->ra_catalog_buy_intake_id === null && $evidence->ra_sale_line_id === null,
            'Resale evidence must preserve the original acquisition details and verified return link.');
    }

    public function assertSaleCandidate(object $candidate, int $shopId, int $branchId, int $productId, string $serial): void
    {
        if (empty($candidate->resale_source_evidence_id) && empty($candidate->resale_return_line_id)) {
            $this->ensure(!$this->hasConsumedHistory($shopId, $serial, true),
                'This serial needs reviewed resale evidence linked to its latest fully refunded return.');
            return;
        }
        $this->ensure(!empty($candidate->resale_source_evidence_id) && !empty($candidate->resale_return_line_id)
            && $candidate->eligibility_status === 'tax_approved'
            && (int) $candidate->ra_shop_id === $shopId && (int) $candidate->ra_branch_id === $branchId
            && (int) $candidate->ra_product_id === $productId && $candidate->serial === $serial,
            'The approved resale evidence does not match this checkout.');
        $context = $this->context($shopId, (int) $candidate->resale_return_line_id, true);
        $this->assertVersion($candidate, $context);
    }
}
