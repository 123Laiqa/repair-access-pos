<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W63 / W04: buyer marketplace home. Read-only, no inventory or commercial posting. */
class RaWholesaleMarketplaceHomeController extends Controller
{
    public function index(Request $request)
    {
        $user=$request->user();
        abort_unless($user && $user->ra_role==='owner' && $user->ra_status==='active' && !$user->trashed() && $user->ra_shop_id,403);
        $shop=(int)$user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(),403);
        foreach(['ra_wholesale_products','ra_wholesale_supplier_applications','ra_shops'] as $table) {
            abort_unless(Schema::hasTable($table),503,'Wholesale catalogue prerequisite missing');
        }
        $source=DB::table('ra_wholesale_products as p')
            ->join('ra_wholesale_supplier_applications as a','a.ra_shop_id','=','p.ra_shop_id')
            ->join('ra_shops as s','s.id','=','p.ra_shop_id')
            ->where('p.status','approved')->where('a.status','approved')->where('s.status','approved')
            ->where('p.ra_shop_id','!=',$shop);
        $counts=(clone $source)->selectRaw('p.category, COUNT(*) as item_count')->groupBy('p.category')->pluck('item_count','p.category');
        $featured=(clone $source)->select('p.id','p.sku','p.name','p.category','p.unit_price','p.min_order_quantity','p.available_quantity','p.lead_time_days','s.name as supplier_name')
            ->orderByDesc('p.id')->limit(6)->get();
        return view('ra.wholesale.w63-marketplace-home',[
           'partsCount'=>(int)($counts['parts']??0),
           'accessoriesCount'=>(int)($counts['accessories']??0),
           'featured'=>$featured,
        ]);
    }
}
