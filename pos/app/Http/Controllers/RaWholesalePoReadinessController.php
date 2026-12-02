<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W51: read-only prerequisites and safe use of native PO draft creation form. */
class RaWholesalePoReadinessController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'owner' && $user->ra_status === 'active' && !$user->trashed() && $user->ra_shop_id, 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(), 403);
        foreach (['ra_wholesale_intake_inspections','ra_wholesale_intake_drafts','ra_wholesale_order_requests','ra_shops','ra_branches','ra_products','ra_po_suppliers','ra_purchase_orders','ra_purchase_order_lines','ra_wholesale_grn_links'] as $table) {
            abort_unless(Schema::hasTable($table),503);
        }
        $inspections = DB::table('ra_wholesale_intake_inspections as i')
            ->join('ra_wholesale_intake_drafts as d','d.id','=','i.intake_draft_id')
            ->join('ra_wholesale_order_requests as o','o.id','=','i.order_request_id')
            ->join('ra_shops as s','s.id','=','i.supplier_shop_id')
            ->leftJoin('ra_wholesale_grn_links as l','l.inspection_id','=','i.id')
            ->where('i.buyer_shop_id',$shop)->where('i.status','count_matched')->where('i.condition','good')
            ->where('o.status','accepted')->where('d.status','draft')
            ->whereNull('l.id')
            ->select('i.id as inspection_id','i.counted_quantity','i.order_request_id','d.supplier_sku','s.name as supplier_name')
            ->orderByDesc('i.id')->limit(30)->get();
        $branches = DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',true)->orderBy('name')->get(['id','name']);
        $suppliers = DB::table('ra_po_suppliers')->where('ra_shop_id',$shop)->get(['id','name']);
        $products = DB::table('ra_products')->where('ra_shop_id',$shop)->where('is_active',true)->get(['id','name','sku','cost_pence','serialized']);
        $rows=[];
        foreach ($inspections as $i) {
            $supplier = $suppliers->first(fn($s) => mb_strtolower(trim($s->name)) === mb_strtolower(trim($i->supplier_name)));
            $matchedProducts=$products->filter(fn($p)=>trim((string)$p->sku)===trim((string)$i->supplier_sku))->values();
            $matchingPos=[];
            if ($supplier && $matchedProducts->isNotEmpty()) {
                $matchingPos=DB::table('ra_purchase_orders as po')
                    ->join('ra_purchase_order_lines as pl','pl.ra_purchase_order_id','=','po.id')
                    ->where('po.ra_shop_id',$shop)->where('po.ra_po_supplier_id',$supplier->id)
                    ->whereIn('po.status',['draft','submitted'])
                    ->whereIn('pl.ra_product_id',$matchedProducts->pluck('id')->all())
                    ->where('pl.sku',$i->supplier_sku)->where('pl.quantity',$i->counted_quantity)
                    ->select('po.id','po.reference','po.status')->limit(10)->get()->all();
            }
            $rows[]=['inspection'=>$i,'supplier'=>$supplier,'products'=>$matchedProducts,'existingOrders'=>$matchingPos];
        }
        return view('ra.wholesale.w51-buyer',compact('rows','branches'));
    }
}
