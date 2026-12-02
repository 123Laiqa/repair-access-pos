<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W93: fail-closed eligibility diagnostics; not payment certification. NO writes. */
final class RaW93RepairSettlementBlockersController extends Controller
{
    public function show(Request $request, int $id)
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner','manager'],true),403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
        $repair = DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first();
        abort_unless($repair,404);
        $branch = (int) $repair->ra_branch_id;
        abort_unless(DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
        if ($u->ra_role === 'manager') abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('user_id',$u->id)->exists(),403);

        $blockers=[]; $details=[];
        $add = function(string $code,string $description) use (&$blockers) { $blockers[]=['code'=>$code,'description'=>$description]; };
        $link = Schema::hasTable('ra_repair_sale_links') ? DB::table('ra_repair_sale_links')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_repair_id',$id)->first() : null;
        if (!$link) $add('NO_REPAIR_SALE_LINK','No documented W89 sale evidence mapping for this repair.');
        $sale=null;
        if ($link) {
            $sale = DB::table('ra_sales')->where('id',$link->ra_sale_id)->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_customer_id',$repair->ra_customer_id)->first();
            if (!$sale) $add('LINK_SCOPE_MISMATCH','Mapped sale does not match the same shop, branch and customer; no sale figures shown.');
        }
        if ($sale) {
            $details['sale_id'] = (int) $sale->id;
            $details['sale_status'] = $sale->status;
            $details['sale_total_pence'] = (int) $sale->total_pence;
            $details['stored_paid_pence'] = (int) $sale->paid_pence;
            if ($sale->status !== 'completed') $add('SALE_NOT_COMPLETED','Sale status is not completed.');
            if ((int) $sale->total_pence <= 0) $add('SALE_NONPOSITIVE','Sale total must be positive.');
            if (!Schema::hasTable('ra_payments')) $add('PAYMENT_LEDGER_MISSING','The POS payment entries table is missing.');
            else {
                $ledger=(int) DB::table('ra_payments')->where('ra_sale_id',$sale->id)->sum('amount_pence');
                $details['payment_entries_pence']=$ledger;
                if ($ledger !== (int)$sale->paid_pence) $add('PAYMENT_TOTAL_DISAGREEMENT','Stored POS paid total differs from payment entry sum.');
                if ($ledger === 0) $add('NO_SALE_PAYMENT_ENTRIES','No positive payment entries recorded on linked sale.');
            }
            if (Schema::hasTable('ra_sale_lines')) {
                $lines=DB::table('ra_sale_lines')->where('ra_sale_id',$sale->id)->count();
                $details['product_line_count']=$lines;
                if ($lines > 0) $add('SALE_HAS_PRODUCT_LINES','POS sale contains product lines; sale-wide payments cannot be assumed to cover the repair.');
            } else $add('SALE_LINES_TABLE_MISSING','Cannot inspect the POS sale lines.');
            foreach (['ra_sale_returns'=>'RETURN_RECORD_PRESENT','ra_sale_refunds'=>'REFUND_RECORD_PRESENT','ra_sale_voids'=>'VOID_RECORD_PRESENT','ra_credit_notes'=>'CREDIT_NOTE_PRESENT'] as $table=>$code) {
                if (!Schema::hasTable($table)) $add('FINANCIAL_TABLE_MISSING','Required '.$table.' table is missing.');
                elseif (DB::table($table)->where('ra_shop_id',$shop)->where('ra_sale_id',$sale->id)->exists()) $add($code, 'A '.$table.' record exists for this sale. Check statuses and amounts in W90.');
            }
        }
        if ((int) $repair->quote_pence <= 0) $add('REPAIR_QUOTE_NONPOSITIVE','Repair has no positive quote to reconcile.');
        $add('REPAIR_ALLOCATION_MISSING','Current POS payments are sale-level; no authoritative repair-specific allocation, verified charge and refund linkage exists.');
        $add('HANDOVER_POLICY_LOCK','W84 customer handover server-side lock remains in force; this report cannot override it.');
        // No path below can say paid/cleared. Never infer zero balance from a sale or a paid_pence field.
        return view('ra.operations.w93_repair_settlement_blockers', compact('repair','blockers','details','link','sale'));
    }
}
