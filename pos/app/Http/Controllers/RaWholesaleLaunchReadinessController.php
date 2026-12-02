<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W58: Administrative operational snapshots. NEVER certifies readiness or posts data. */
class RaWholesaleLaunchReadinessController extends Controller
{
    public function index(Request $request)
    {
        $u=$request->user();
        abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403);
        $metrics=[];
        $safeCount=function(string $table, ?string $field=null, ?array $statuses=null): ?int {
            if (!Schema::hasTable($table)) return null;
            try {
                $q=DB::table($table);
                if($field!==null && $statuses!==null)$q->whereIn($field,$statuses);
                return (int)$q->count();
            } catch (\Throwable $e) { report($e); return null; }
        };
        $definitions=[
            ['Pending supplier approvals','ra_wholesale_supplier_applications','status',['pending']],
            ['Pending catalogue reviews','ra_wholesale_products','status',['pending']],
            ['Requested enquiries','ra_wholesale_order_requests','status',['requested']],
            ['Accepted enquiries','ra_wholesale_order_requests','status',['accepted']],
            ['Preparing handovers','ra_wholesale_handoffs','status',['preparing']],
            ['Dispatched handovers','ra_wholesale_handoffs','status',['dispatched']],
            ['Received handovers (reported)','ra_wholesale_handoffs','status',['received']],
            ['Open buyer disputes','ra_wholesale_disputes','status',['open','supplier_responded']],
            ['Intake inspection discrepancies','ra_wholesale_intake_inspections','status',['discrepancy']],
            ['Wholesale PO handoff links','ra_wholesale_grn_links',null,null],
            ['Fee estimate reviews','ra_wholesale_fee_estimates','status',['reviewed']],
            ['Reconciliation evidence cases','ra_wholesale_reconciliation_cases',null,null],
            ['Supplier reported quantity revisions','ra_wholesale_stock_revisions',null,null],
            ['Supplier CSV import batches','ra_wholesale_csv_import_batches',null,null],
        ];
        foreach($definitions as [$label,$table,$column,$values]) {
            $metrics[]=['label'=>$label,'count'=>$safeCount($table,$column,$values),'table'=>$table];
        }
        $grn=$safeCount('ra_goods_receipts');
        $inventoryDataPresent=Schema::hasTable('ra_goods_receipts');
        $checks=[
            ['title'=>'Real Goods Receipt & stock posting','status'=>'Not certified','detail'=>'W52 is read-only, W53 is SQLite HTTP regression. Native receipt and live inventory movement need controlled end-to-end validation. Native receipts table '.($inventoryDataPresent?'exists':'not found').'; current record count '.($grn??'unavailable').'.'],
            ['title'=>'MySQL concurrency & duplicate acceptance','status'=>'Deferred','detail'=>'W41 dedicated MySQL concurrency tests are deferred. W57 12/12 isolated tests do not establish real MySQL race safety.'],
            ['title'=>'Physical stock reservation / oversell prevention','status'=>'Incomplete','detail'=>'W56 enforces an acceptance cap against supplier-reported quantities; this is not a physical stock allocation or checkout reservation.'],
            ['title'=>'Payments, VAT invoices & settlements','status'=>'Incomplete','detail'=>'W45-W47 are nonposting discussion/estimate/evidence workflows. No verified payment, tax invoice, commission payable ledger or payout reconciliation.'],
            ['title'=>'Live authenticated role/tenant testing','status'=>'Pending','detail'=>'Production browser negative tests and cross-shop access checks still need controlled verification.'],
            ['title'=>'External supplier feed automation','status'=>'Incomplete','detail'=>'W54 supports manual pasted CSV preview and import, not automatic feed polling, secure APIs or reconciliation to POS stock.'],
        ];
        return view('ra.wholesale.w58-launch-readiness',compact('metrics','checks'));
    }
}
