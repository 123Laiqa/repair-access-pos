<?php
namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only shop/branch scoped operations dashboard; does not authorize any stock mutations. */
class RaProcurementOverviewController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed() && in_array($user->ra_role, ['owner','manager'], true), 403);
        $shopId = (int)$user->ra_shop_id;
        abort_unless(RaShop::query()->whereKey($shopId)->where('status','approved')->exists(),403);
        $branches = RaBranch::query()->where('ra_shop_id',$shopId)->where('is_active',true);
        if ($user->ra_role !== 'owner') {
            $branches->whereHas('employees', fn($q) => $q->where('users.id', $user->id));
        }
        $branchIds = $branches->pluck('id')->map(fn($v)=>(int)$v)->all();
        $count = function ($table, $extra = null) use ($shopId, $branchIds) {
            if (!Schema::hasTable($table)) return null;
            $q = DB::table($table)->where('ra_shop_id',$shopId);
            if (Schema::hasColumn($table,'ra_branch_id')) $q->whereIn('ra_branch_id',$branchIds);
            if ($extra) $extra($q);
            return $q->count();
        };
        // Owner/manager access is deliberately scoped to authorized active branches.
        $suppliers = null;
        if (Schema::hasTable('ra_po_suppliers') && Schema::hasTable('ra_purchase_orders')) {
            $suppliers = DB::table('ra_po_suppliers as s')->where('s.ra_shop_id',$shopId)->whereExists(function($q) use($shopId,$branchIds){
                $q->selectRaw('1')->from('ra_purchase_orders as p')->whereColumn('p.ra_po_supplier_id','s.id')->where('p.ra_shop_id',$shopId)->whereIn('p.ra_branch_id',$branchIds);
            })->count();
        }
        $orders = $count('ra_purchase_orders');
        $draftOrders = $count('ra_purchase_orders',fn($q)=>$q->where('status','draft'));
        $submittedOrders = $count('ra_purchase_orders',fn($q)=>$q->where('status','submitted'));
        $receipts = $count('ra_goods_receipts');
        $rma = $count('ra_supplier_rmas');
        $rmaOpen = $count('ra_supplier_rmas',fn($q)=>$q->whereIn('status',['requested','approved']));
        $countDrafts = $count('ra_stock_counts',fn($q)=>$q->where('status','draft'));
        $transfersTransit = null;
        if (Schema::hasTable('ra_stock_transfers')) {
            $transfersTransit = DB::table('ra_stock_transfers')->where('ra_shop_id',$shopId)->whereIn('source_branch_id',$branchIds)->whereIn('destination_branch_id',$branchIds)->where('status','in_transit')->count();
        }
        $negativeStock = $count('ra_stocks',fn($q)=>$q->where('quantity','<',0));
        $lowStock = null;
        if (Schema::hasTable('ra_stock_thresholds') && Schema::hasTable('ra_stocks')) {
            $lowStock = DB::table('ra_stock_thresholds as t')
                ->leftJoin('ra_stocks as s',fn($j)=>$j->on('s.ra_shop_id','=','t.ra_shop_id')->on('s.ra_branch_id','=','t.ra_branch_id')->on('s.ra_product_id','=','t.ra_product_id'))
                ->where('t.ra_shop_id',$shopId)->whereIn('t.ra_branch_id',$branchIds)->where('t.minimum_quantity','>',0)
                ->whereRaw('COALESCE(s.quantity,0) <= t.minimum_quantity')->count();
        }
        $links = [
            ['label'=>'Purchase Orders & Suppliers','name'=>'ra.po.index','detail'=>'Create suppliers, draft purchase orders and submit'],
            ['label'=>'Stock Controls','name'=>'ra.stock.index','detail'=>'Review stock counts, transfers and low-stock alerts'],
            ['label'=>'Inventory','name'=>'ra.inventory','detail'=>'Inspect branch stock and movements'],
        ];
        return view('ra.operations.procurement_overview',compact('suppliers','orders','draftOrders','submittedOrders','receipts','rma','rmaOpen','countDrafts','transfersTransit','negativeStock','lowStock','links'));
    }
}
