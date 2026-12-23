<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** W82 operational authorization: W142 is diagnostic evidence only. */
final class RaW82ReviewedInvoiceHandoverPolicy
{
    /** The counter stores the fulfilment fee within the quote. A later approved revision replaces that total. */
    public static function agreedTotal(object $repair): int
    {
        return (int) $repair->quote_pence;
    }

    public function reviewedReceiver(object $repair, string $method, string $receiver): string
    {
        // W108 records the person collecting in store. Courier handover records the delivery recipient separately.
        if ($method === 'courier') {
            return $receiver;
        }
        $expectedRelation = $method === 'customer_collection' ? 'customer' : 'authorized_representative';
        $identity = DB::table('ra_repair_collection_identity_checks')
            ->where('ra_shop_id', $repair->ra_shop_id)->where('ra_branch_id', $repair->ra_branch_id)
            ->where('ra_repair_id', $repair->id)->orderByDesc('id')->lockForUpdate()->first();
        $normalize = static fn(string $name): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
        if (!$identity || $identity->status !== 'verified' || $identity->reviewed_by === null
            || (int) $identity->recorded_by === (int) $identity->reviewed_by
            || $identity->recipient_relation !== $expectedRelation
            || $normalize($identity->recipient_name) !== $normalize($receiver)) {
            throw new HttpException(423, 'The collection name and collection method must match the latest independently reviewed recipient.');
        }
        return $identity->recipient_name;
    }

    public function authorize(object $repair): void
    {
        $shop=(int)$repair->ra_shop_id;
        $branch=(int)$repair->ra_branch_id;
        $id=(int)$repair->id;
        if ($repair->status !== 'completed') {
            throw new HttpException(423, 'Repair must be completed before collection.');
        }
        // W142 provides diagnostic evidence, never direct authorization.
        $result=app(RaW142RepairReadinessService::class)->evaluate($shop,$branch,$id);
        // Paid in full at the till: the receipt is the payment evidence. Quality check and recipient identity still apply.
        if (Till\RaTillExtras::paidAtTill($repair) !== null) {
            $left = array_diff($result['blockers'], ['VALID_ISSUED_INVOICE_MISSING', 'POS_SALE_LINK_REQUIRES_SEPARATE_RECONCILIATION']);
            if ($left || $result['invoice_id'] !== null) {
                throw new HttpException(423, 'This repair is paid, but its quality check or the recipient\'s identity has not been reviewed yet.');
            }
            return;
        }
        if (empty($result['evidence_checks_passed']) || !empty($result['blockers'])) {
            throw new HttpException(423, 'Collection blocked pending independently reviewed QC, identity, invoice and payment evidence.');
        }
        $invoice=DB::table('ra_repair_issued_invoices')->where('ra_shop_id',$shop)
            ->where('ra_branch_id',$branch)->where('ra_repair_id',$id)
            ->where('ra_customer_id',$repair->ra_customer_id)->first();
        $due=self::agreedTotal($repair);
        if (!$invoice || $due<=0 || $invoice->currency!=='GBP' || (int)$invoice->gross_pence!==$due ||
            (int)$result['reviewed_evidence_pence']!==$due || (int)$result['invoice_id']!==(int)$invoice->id) {
            throw new HttpException(423, 'Collection blocked: issued invoice and reviewed repair total do not reconcile.');
        }
        // Exactly one reviewed evidence chain is required; W142 rejects all current sale-links.
    }
}
