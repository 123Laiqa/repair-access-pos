<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W90 is a read-only evidence report. Never labels a repair paid, never unlocks handover. */
class RaW90RepairFinancialReviewController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed(), 403);
        abort_unless(in_array($user->ra_role, ['owner', 'manager'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $repair = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $shop)->first();
        abort_unless($repair, 404);
        $branch = (int) $repair->ra_branch_id;
        abort_unless(DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $shop)->where('is_active', 1)->exists(), 403);
        if ($user->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('user_id', $user->id)->exists(), 403);
        }

        $ready = Schema::hasTable('ra_repair_sale_links');
        $link = $ready ? DB::table('ra_repair_sale_links')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_repair_id', $id)->first() : null;
        $sale = null;
        $paymentRows = collect();
        $refundRows = collect();
        $returnRows = collect();
        $voidRows = collect();
        $creditRows = collect();
        $warnings = [];
        if ($link) {
            $sale = DB::table('ra_sales')->where('id', $link->ra_sale_id)->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_customer_id', $repair->ra_customer_id)->first();
            if (!$sale) {
                $warnings[] = 'Linked sale no longer matches this exact shop/branch/customer. Financial evidence is withheld.';
            } else {
                if (Schema::hasTable('ra_payments')) {
                    $paymentRows = DB::table('ra_payments')->where('ra_sale_id', $sale->id)->select('id', 'amount_pence')->orderBy('id')->get();
                } else { $warnings[] = 'Payment ledger missing.'; }
                if (Schema::hasTable('ra_sale_refunds')) {
                    $refundRows = DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('ra_sale_id', $sale->id)->select('id', 'status', 'amount_pence')->orderBy('id')->get();
                } else { $warnings[] = 'Refund ledger missing.'; }
                if (Schema::hasTable('ra_sale_returns')) {
                    $returnRows = DB::table('ra_sale_returns')->where('ra_shop_id', $shop)->where('ra_sale_id', $sale->id)->select('id', 'status')->orderBy('id')->get();
                } else { $warnings[] = 'Return ledger missing.'; }
                if (Schema::hasTable('ra_sale_voids')) {
                    $voidRows = DB::table('ra_sale_voids')->where('ra_shop_id', $shop)->where('ra_sale_id', $sale->id)->select('id', 'status')->orderBy('id')->get();
                } else { $warnings[] = 'VOID ledger missing.'; }
                if (Schema::hasTable('ra_credit_notes')) {
                    $creditRows = DB::table('ra_credit_notes')->where('ra_shop_id', $shop)->where('ra_sale_id', $sale->id)->select('id', 'total_pence')->orderBy('id')->get();
                } else { $warnings[] = 'Credit note ledger missing.'; }
            }
        }
        $paymentTotal = $paymentRows->sum(fn ($p) => (int) $p->amount_pence);
        $completedRefundTotal = $refundRows->filter(fn ($r) => $r->status === 'completed')->sum(fn ($r) => (int) $r->amount_pence);
        $creditTotal = $creditRows->sum(fn ($c) => (int) $c->total_pence);
        // These are independent evidence totals, not allocated/net settlement. Do not combine/sum them as that double-counts credits/refunds.
        return view('ra.operations.w90_repair_financial_review', compact(
            'repair', 'ready', 'link', 'sale', 'paymentRows', 'refundRows', 'returnRows', 'voidRows', 'creditRows',
            'paymentTotal', 'completedRefundTotal', 'creditTotal', 'warnings'
        ));
    }
}
