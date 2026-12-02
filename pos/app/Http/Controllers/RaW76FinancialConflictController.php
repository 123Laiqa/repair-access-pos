<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W76 owner-only sale-level reconciliation: strictly reads existing records, never approves/refunds/voids. */
final class RaW76FinancialConflictController extends Controller
{
    public function show(Request $request, int $id)
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && $u->ra_role === 'owner', 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        foreach (['ra_sales','ra_branches','ra_sale_returns','ra_sale_return_lines','ra_sale_refunds','ra_credit_notes','ra_sale_voids','ra_payments'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'W76 reconciliation schema unavailable: '.$table);
        }
        $sale = DB::table('ra_sales')->where('id', $id)->where('ra_shop_id', $shop)->first();
        abort_unless($sale, 404);
        abort_unless(DB::table('ra_branches')->where('id', $sale->ra_branch_id)->where('ra_shop_id', $shop)->exists(), 403);
        $scope = fn($q) => $q->where('ra_shop_id', $shop)->where('ra_branch_id', $sale->ra_branch_id)->where('ra_sale_id', $id);
        $returns = $scope(DB::table('ra_sale_returns'))->orderBy('id')->get();
        $refunds = $scope(DB::table('ra_sale_refunds'))->orderBy('id')->get();
        $notes = $scope(DB::table('ra_credit_notes'))->orderBy('id')->get();
        $voids = DB::table('ra_sale_voids')->where('ra_shop_id', $shop)->where('ra_sale_id', $id)->orderBy('id')->get();
        $payments = DB::table('ra_payments')->where('ra_sale_id', $id)->get();
        $returnLines = $returns->isEmpty() ? collect() : DB::table('ra_sale_return_lines')
            ->whereIn('ra_sale_return_id', $returns->pluck('id')->all())->get();
        $warnings = [];
        $refundTotals = ['pending'=>0,'completed'=>0,'other'=>0];
        $notesByRefund = $notes->groupBy('ra_sale_refund_id');
        $returnIds = $returns->pluck('id')->map(fn($i)=>(int)$i)->all();
        foreach ($refunds as $refund) {
            $status = (string)$refund->status;
            $bucket = in_array($status, ['pending','completed'], true) ? $status : 'other';
            $refundTotals[$bucket] += (int)$refund->amount_pence;
            $matchingNotes = $notesByRefund->get($refund->id, collect());
            if ($status === 'completed') {
                if ($matchingNotes->count() !== 1) $warnings[] = 'Completed refund #'.$refund->id.' has '.$matchingNotes->count().' related credit note(s); requires investigation.';
                if (!$refund->completed_at) $warnings[] = 'Completed refund #'.$refund->id.' has no completion timestamp.';
                if (count($returnIds) && (!in_array((int)$refund->ra_sale_return_id, $returnIds, true))) $warnings[] = 'Completed refund #'.$refund->id.' has a missing/mismatched return.';
            } elseif ($matchingNotes->isNotEmpty()) $warnings[] = 'Non-completed refund #'.$refund->id.' has a credit note: inspect manually.';
            if ((int)$refund->amount_pence <= 0) $warnings[] = 'Refund #'.$refund->id.' has nonpositive amount.';
        }
        foreach ($notes as $note) {
            $refund = $refunds->firstWhere('id', $note->ra_sale_refund_id);
            if (!$refund || $refund->status !== 'completed') $warnings[] = 'Credit note #'.$note->id.' is not associated with a completed sale refund.';
            if ((int)$note->net_pence + (int)$note->vat_pence !== (int)$note->total_pence) $warnings[] = 'Credit note #'.$note->id.' VAT/net total does not reconcile.';
            if ($refund && (int)$refund->amount_pence !== (int)$note->total_pence) $warnings[] = 'Credit note #'.$note->id.' amount differs from refund #'.$refund->id.'.';
        }
        foreach ($returns as $return) {
            $gross = $returnLines->where('ra_sale_return_id', $return->id)->sum('amount_pence');
            $completedForReturn = $refunds->where('ra_sale_return_id', $return->id)->where('status','completed')->sum('amount_pence');
            if ($completedForReturn > $gross) $warnings[] = 'Completed refund amount for return #'.$return->id.' exceeds associated return-line value.';
            if ($return->status === 'approved' && $gross <= 0) $warnings[] = 'Approved return #'.$return->id.' has no positive return-line value.';
        }
        if ($returns->isNotEmpty() || $refunds->isNotEmpty() || $notes->isNotEmpty()) {
            $warnings[] = 'Existing return/refund/credit-note history blocks automated full-sale VOID until reconciled.';
        }
        if ($voids->isNotEmpty()) $warnings[] = 'Existing VOID request/history: duplicate full-sale reversal must be prevented.';
        if ($refundTotals['completed'] > (int)$sale->total_pence) $warnings[] = 'Completed refunds exceed sale gross.';
        $warnings[] = 'Recorded settlement references and payment records do not prove external transfers or cash actually occurred.';
        $warnings[] = 'Stock, serial, VAT journal and drawer reconciliation require separate stage acceptance before approving any VOID.';
        return view('ra.financial.w76-conflict-review', compact('sale','returns','refunds','notes','voids','payments','returnLines','warnings','refundTotals'));
    }
}
