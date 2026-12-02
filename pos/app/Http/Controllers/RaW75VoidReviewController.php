<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W75: owner-only *read-only* sale VOID impact review. Never posts a reversal. */
final class RaW75VoidReviewController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active'
            && !$user->trashed() && $user->ra_role === 'owner', 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shopId)->where('status', 'approved')->exists(), 403);
        foreach (['ra_sales', 'ra_sale_lines', 'ra_sale_voids', 'ra_sale_returns',
            'ra_sale_refunds', 'ra_stocks', 'ra_serial_units', 'ra_stock_movements',
            'ra_cash_sessions', 'ra_branches', 'ra_payments'] as $name) {
            abort_unless(Schema::hasTable($name), 503, 'Financial review schema unavailable.');
        }
        $sale = DB::table('ra_sales')->where('id', $id)
            ->where('ra_shop_id', $shopId)->first();
        abort_unless($sale, 404);
        abort_unless(DB::table('ra_branches')->where('id', $sale->ra_branch_id)
            ->where('ra_shop_id', $shopId)->exists(), 403);

        $void = DB::table('ra_sale_voids')->where('ra_shop_id', $shopId)
            ->where('ra_sale_id', $id)->first();
        $returnCount = DB::table('ra_sale_returns')->where('ra_shop_id', $shopId)
            ->where('ra_sale_id', $id)->count();
        $refundCount = DB::table('ra_sale_refunds')->where('ra_shop_id', $shopId)
            ->where('ra_sale_id', $id)->count();
        $payments = DB::table('ra_payments')->where('ra_sale_id', $id)->get();
        $lines = DB::table('ra_sale_lines')->where('ra_sale_id', $id)->orderBy('id')->get();
        $warnings = [];
        if ($sale->status !== 'completed') $warnings[] = 'Sale is not completed; do not use the normal completed-sale reversal flow.';
        if (!$void) $warnings[] = 'No VOID request found. This page does not create a request.';
        elseif ($void->status !== 'pending') $warnings[] = 'VOID request is not pending.';
        if ($returnCount > 0) $warnings[] = 'This sale already has return activity (' . $returnCount . ').';
        if ($refundCount > 0) $warnings[] = 'This sale already has refund activity (' . $refundCount . ').';
        if ($lines->isEmpty()) $warnings[] = 'No sale lines found; manual investigation required.';
        if ($payments->isEmpty()) $warnings[] = 'No payment records found; manual investigation required.';
        $paymentMethods = $payments->pluck('method')->unique()->values()->all();
        $warnings[] = 'Customer repayment and external payment settlement are NOT verified by this page.';
        $warnings[] = 'VAT, margin-scheme postings, accounting documents and cash drawer must be reconciled separately.';

        $stockRows = [];
        $expectedByProduct = [];
        $hasSerialized = false;
        foreach ($lines as $line) {
            $productId = (int) $line->ra_product_id;
            $expectedByProduct[$productId] = ($expectedByProduct[$productId] ?? 0) + (int) $line->quantity;
            if ($line->ra_serial_unit_id) {
                $hasSerialized = true;
                $serial = DB::table('ra_serial_units')->where('id', $line->ra_serial_unit_id)
                    ->where('ra_shop_id', $shopId)->where('ra_branch_id', $sale->ra_branch_id)
                    ->where('ra_product_id', $productId)->first();
                if (!$serial || $serial->ra_sale_id != $id || $serial->status !== 'sold' || (int) $line->quantity !== 1) {
                    $warnings[] = 'Serialized unit for sale line #' . $line->id . ' is not in the exact sold state expected for reversal.';
                }
            }
        }
        foreach ($expectedByProduct as $productId => $quantity) {
            $stock = DB::table('ra_stocks')->where('ra_shop_id', $shopId)
                ->where('ra_branch_id', $sale->ra_branch_id)
                ->where('ra_product_id', $productId)->first();
            $movementTotal = (int) DB::table('ra_stock_movements')
                ->where('ra_shop_id', $shopId)->where('ra_branch_id', $sale->ra_branch_id)
                ->where('ra_product_id', $productId)->where('ra_sale_id', $id)
                ->where('reason', 'sale')->sum('quantity_change');
            $reverseExists = DB::table('ra_stock_movements')
                ->where('ra_shop_id', $shopId)->where('ra_branch_id', $sale->ra_branch_id)
                ->where('ra_product_id', $productId)->where('ra_sale_id', $id)
                ->whereIn('reason', ['sale_void', 'void', 'sale_reversal'])->exists();
            if ($movementTotal !== -$quantity) {
                $warnings[] = 'Sale movement mismatch for product #' . $productId . ' (expected -' . $quantity . ', observed ' . $movementTotal . ').';
            }
            if ($reverseExists) $warnings[] = 'Possible prior reversal movement for product #' . $productId . '; do not reverse twice.';
            if (!$stock) $warnings[] = 'Branch stock row missing for product #' . $productId . '.';
            $stockRows[] = [
                'product' => $productId, 'sold_qty' => $quantity,
                'sale_ledger_change' => $movementTotal,
                'current_branch_qty' => $stock ? (int)$stock->quantity : null,
                'prior_reverse_movement' => $reverseExists,
            ];
        }
        // Cash sessions are relevant to a recorded cash refund; their mere presence does not certify settlement.
        $cashSessions = DB::table('ra_cash_sessions')->where('ra_shop_id', $shopId)
            ->where('ra_branch_id', $sale->ra_branch_id)
            ->where('opened_at', '<=', $sale->created_at)
            ->where(function ($q) use ($sale) {
                $q->whereNull('closed_at')->orWhere('closed_at', '>=', $sale->created_at);
            })->orderByDesc('id')->limit(5)->get(['id', 'status', 'opened_at', 'closed_at']);
        if ($cashSessions->where('status', 'closed')->isNotEmpty()) {
            $warnings[] = 'A cash session spanning this sale has already been closed; historical cash-close figures need manual reconciliation.';
        }
        return view('ra.financial.w75-void-impact', compact(
            'sale', 'void', 'returnCount', 'refundCount', 'payments', 'paymentMethods',
            'stockRows', 'warnings', 'hasSerialized', 'cashSessions'
        ));
    }
}
