<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W52: read-only receipt safety review; never posts stock/GRN. */
class RaWholesaleReceiptReadinessController extends Controller
{
    private function role(Request $request, string $role): ?int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed() && $user->ra_role === $role, 403);
        if ($role === 'super_admin') return null;
        abort_unless($user->ra_shop_id && RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $user->ra_shop_id;
    }

    private function data(?int $shop)
    {
        foreach (['ra_wholesale_grn_links','ra_wholesale_intake_inspections','ra_purchase_orders','ra_purchase_order_lines','ra_products','ra_branches','ra_goods_receipts'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'Goods receipt prerequisites missing.');
        }
        $query = DB::table('ra_wholesale_grn_links as link')
          ->join('ra_wholesale_intake_inspections as inspection','inspection.id','=','link.inspection_id')
          ->join('ra_purchase_orders as po','po.id','=','link.po_id')
          ->join('ra_purchase_order_lines as line','line.id','=','link.po_line_id')
          ->join('ra_products as product','product.id','=','line.ra_product_id')
          ->join('ra_branches as branch','branch.id','=','po.ra_branch_id')
          ->whereColumn('link.buyer_shop_id','po.ra_shop_id')
          ->whereColumn('line.ra_purchase_order_id','po.id')
          ->whereColumn('product.ra_shop_id','po.ra_shop_id')
          ->whereColumn('branch.ra_shop_id','po.ra_shop_id')
          ->whereColumn('inspection.buyer_shop_id','po.ra_shop_id')
          ->select('link.id as link_id','link.inspection_id','link.buyer_shop_id','link.po_id','link.po_line_id',
            'link.status as link_status','link.expected_quantity','po.reference as po_reference','po.status as po_status',
            'po.ra_branch_id','line.sku','line.product_name','line.quantity as ordered_qty','line.ra_product_id',
            'product.serialized','branch.name as branch_name','branch.is_active as branch_active','inspection.status as inspection_status',
            'inspection.condition as inspection_condition','inspection.counted_quantity');
        if ($shop !== null) $query->where('link.buyer_shop_id',$shop);
        $rows = $query->orderByDesc('link.id')->limit(100)->get();
        $lineIds = $rows->pluck('po_line_id')->unique()->all();
        $receipts = empty($lineIds) ? collect() : DB::table('ra_goods_receipts')
          ->whereIn('ra_purchase_order_line_id',$lineIds)
          ->select('ra_shop_id','ra_purchase_order_line_id',DB::raw('SUM(quantity) as total'))
          ->groupBy('ra_shop_id','ra_purchase_order_line_id')->get();
        $lookup=[];
        foreach ($receipts as $receipt) $lookup[$receipt->ra_shop_id . ':' . $receipt->ra_purchase_order_line_id] = (int)$receipt->total;
        foreach ($rows as $r) {
            $r->received_qty=$lookup[$r->buyer_shop_id.':'.$r->po_line_id]??0;
            $r->remaining_qty=max(0,(int)$r->ordered_qty-$r->received_qty);
            $r->eligible = $r->po_status==='submitted' && $r->link_status==='linked_for_manual_grn' &&
              $r->inspection_status==='count_matched' && $r->inspection_condition==='good' &&
              (bool)$r->branch_active && $r->remaining_qty>0 && (int)$r->counted_quantity===(int)$r->expected_quantity &&
              (int)$r->ordered_qty===(int)$r->expected_quantity;
            $r->reason = $r->eligible ? 'Readiness checks passed — physical receipt still requires separate authorization' :
              ($r->remaining_qty<=0 ? 'Purchase order line already fully received' : 'Receipt blocked for review: PO, branch, link, or inspection condition no longer valid');
        }
        return $rows;
    }

    public function buyer(Request $r) { $shop=$this->role($r,'owner'); $rows=$this->data($shop); return view('ra.wholesale.w52-buyer',compact('rows')); }
    public function admin(Request $r) { $this->role($r,'super_admin'); $rows=$this->data(null); return view('ra.wholesale.w52-admin',compact('rows')); }
}
