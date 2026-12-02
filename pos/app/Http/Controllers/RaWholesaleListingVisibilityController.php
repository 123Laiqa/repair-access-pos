<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** W61: supplier-owned pause/resume of PREVIOUSLY APPROVED listings; no actual inventory posting. */
class RaWholesaleListingVisibilityController extends Controller
{
    private function supplier(Request $request): int
    {
        $u=$request->user();
        abort_unless($u && $u->ra_role==='owner' && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
        $shop=(int)$u->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(),403);
        abort_unless(Schema::hasTable('ra_wholesale_supplier_applications') && Schema::hasTable('ra_wholesale_products') && Schema::hasTable('ra_wholesale_listing_visibility_audits'),503);
        abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);
        return $shop;
    }
    public function index(Request $request)
    {
        $shop=$this->supplier($request);
        $items=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->whereIn('status',['approved','paused'])->orderByDesc('id')->paginate(25);
        $history=DB::table('ra_wholesale_listing_visibility_audits as a')->join('ra_wholesale_products as p','p.id','=','a.product_id')->where('a.supplier_shop_id',$shop)->where('p.ra_shop_id',$shop)->select('a.*','p.sku','p.name')->orderByDesc('a.id')->limit(30)->get();
        return view('ra.wholesale.w61-listing-visibility',compact('items','history'));
    }
    public function change(Request $request,int $id)
    {
        $shop=$this->supplier($request);
        $data=$request->validate(['action'=>['required',Rule::in(['pause','resume'])],'reason'=>['required','string','min:5','max:500']]);
        $from=$data['action']==='pause'?'approved':'paused';
        $to=$data['action']==='pause'?'paused':'approved';
        $outcome=DB::transaction(function()use($shop,$id,$from,$to,$data,$request){
            $p=DB::table('ra_wholesale_products')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
            if(!$p || $p->status!==$from)return false;
            // A previously rejected/pending listing cannot be reactivated by this endpoint.
            $updated=DB::table('ra_wholesale_products')->where('id',$id)->where('ra_shop_id',$shop)->where('status',$from)->update(['status'=>$to,'updated_at'=>now()]);
            if($updated!==1)return false;
            DB::table('ra_wholesale_listing_visibility_audits')->insert([
                'product_id'=>$id,'supplier_shop_id'=>$shop,'changed_by'=>$request->user()->id,
                'old_status'=>$from,'new_status'=>$to,'reason'=>$data['reason'],
                'created_at'=>now(),'updated_at'=>now()
            ]);
            return true;
        });
        return redirect()->route('ra.wholesale.visibility.index')->with($outcome?'success':'error',
            $outcome?'Listing '.$to.'. Buyer discovery and NEW enquiries use approved-only listings. Existing enquiries are unchanged.':'Listing not found, belongs to another supplier, or its status has changed.');
    }
}
