<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only indicative exposure: enquiries are NOT stock reservations or sales. */
class RaWholesaleExposureController extends Controller
{
    private function requiredTables(): void
    {
        foreach (['ra_wholesale_products', 'ra_wholesale_order_requests', 'ra_wholesale_handoffs', 'ra_wholesale_supplier_applications'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'Install W26/W27/W28/W32 before W55.');
        }
    }

    private function supplierShop(Request $request): int
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->trashed() && $u->ra_shop_id, 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    private function rows(?int $supplierId): array
    {
        $query = DB::table('ra_wholesale_products as p')
            ->join('ra_shops as s','s.id','=','p.ra_shop_id')
            ->where('p.status', 'approved')
            ->select(['p.id','p.ra_shop_id','p.name','p.sku','p.available_quantity','p.min_order_quantity','s.name as supplier_name'])
            ->orderBy('p.id');
        if ($supplierId !== null) $query->where('p.ra_shop_id',$supplierId);
        $products = $query->limit(300)->get();
        if ($products->isEmpty()) return [];
        $ids = $products->pluck('id')->all();
        $enquiries = DB::table('ra_wholesale_order_requests as o')
            ->leftJoin('ra_wholesale_handoffs as h','h.order_request_id','=','o.id')
            ->whereIn('o.product_id',$ids)
            ->whereIn('o.status',['requested','accepted'])
            ->select(['o.id','o.product_id','o.quantity','o.status','h.status as handoff_status'])
            ->get();
        $perProduct = [];
        foreach ($enquiries as $e) {
            // A confirmed Received handover no longer represents an outstanding enquiry.
            if ($e->status === 'accepted' && $e->handoff_status === 'received') continue;
            $id = (int)$e->product_id;
            if (!isset($perProduct[$id])) $perProduct[$id] = ['requested_qty'=>0,'accepted_qty'=>0,'open_enquiries'=>0];
            $perProduct[$id][$e->status.'_qty'] += (int)$e->quantity;
            $perProduct[$id]['open_enquiries']++;
        }
        $rows = [];
        foreach ($products as $p) {
            $d = $perProduct[(int)$p->id] ?? ['requested_qty'=>0,'accepted_qty'=>0,'open_enquiries'=>0];
            $demand = $d['requested_qty'] + $d['accepted_qty'];
            $qty = (int)$p->available_quantity;
            $rows[] = (object)[
                'supplier_name'=>$p->supplier_name, 'name'=>$p->name,'sku'=>$p->sku,
                'reported_qty'=>$qty, 'moq'=>(int)$p->min_order_quantity,
                'requested_qty'=>$d['requested_qty'], 'accepted_qty'=>$d['accepted_qty'],
                'open_enquiries'=>$d['open_enquiries'], 'open_qty'=>$demand,
                'headroom'=>$qty-$demand,
                'level'=>$qty===0?'out_of_stock':($demand>$qty?'exceeds_reported':($demand===$qty&&$demand>0?'at_limit':($qty< (int)$p->min_order_quantity?'below_moq':'informational')))
            ];
        }
        return $rows;
    }

    public function supplier(Request $request)
    {
        $this->requiredTables();
        $shop = $this->supplierShop($request);
        return view('ra.wholesale.w55-exposure',['rows'=>$this->rows($shop),'isAdmin'=>false]);
    }

    public function admin(Request $request)
    {
        $this->requiredTables();
        $u=$request->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(),403);
        return view('ra.wholesale.w55-exposure',['rows'=>$this->rows(null),'isAdmin'=>true]);
    }
}
