<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only aggregate. All write operations delegate to existing module controllers. */
class RaUniversalJunkController extends Controller
{
    public function index(Request $request)
    {
        $user=$request->user();
        abort_unless($user && $user->ra_status==='active' && !$user->trashed() && $user->ra_shop_id,403);
        abort_unless(in_array($user->ra_role,['owner','manager','cashier','technician'],true),403);
        $shop=(int)$user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
        $items=collect();
        $retail=DB::table('ra_retail_junk as j')
            ->join('ra_products as p',function($q){$q->on('p.id','=','j.product_id')->on('p.ra_shop_id','=','j.ra_shop_id');})
            ->join('ra_catalog_product_details as d',function($q){$q->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');})
            ->where('j.ra_shop_id',$shop)->where('d.channel','buy')
            ->select('p.id','p.name','p.sku','j.junked_at')->get();
        foreach($retail as $r)$items->push((object)['kind'=>'buy','id'=>$r->id,'title'=>$r->name,'detail'=>$r->sku,'junked_at'=>$r->junked_at]);
        $repairs=DB::table('ra_counter_repair_junk as j')
            ->join('ra_repair_services as s',function($q){$q->on('s.id','=','j.repair_service_id')->on('s.ra_shop_id','=','j.ra_shop_id');})
            ->where('j.ra_shop_id',$shop)
            ->select('s.id','s.device_brand','s.device_model','s.repair_name','j.junked_at')->get();
        foreach($repairs as $r)$items->push((object)['kind'=>'repairs','id'=>$r->id,'title'=>$r->repair_name,'detail'=>trim($r->device_brand.' '.$r->device_model),'junked_at'=>$r->junked_at]);
        $accessories=DB::table('ra_accessory_junk as j')
            ->join('ra_products as p',function($q){$q->on('p.id','=','j.product_id')->on('p.ra_shop_id','=','j.ra_shop_id');})
            ->join('ra_catalog_product_details as d',function($q){$q->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');})
            ->where('j.ra_shop_id',$shop)->where('d.channel','accessories')
            ->select('p.id','p.name','p.sku','j.junked_at')->get();
        foreach($accessories as $r)$items->push((object)['kind'=>'accessories','id'=>$r->id,'title'=>$r->name,'detail'=>$r->sku,'junked_at'=>$r->junked_at]);
        $valuations=DB::table('ra_sell_valuations as v')
            ->join('ra_catalog_devices as d',function($q){$q->on('d.id','=','v.device_id')->on('d.ra_shop_id','=','v.ra_shop_id');})
            ->leftJoin('ra_trade_conditions as c',function($q){$q->on('c.id','=','v.trade_condition_id')->on('c.ra_shop_id','=','v.ra_shop_id');})
            ->where('v.ra_shop_id',$shop)->whereNotNull('v.junked_at')
            ->select('v.id','v.condition','v.storage_gb','v.memory_gb','v.colour','c.name as condition_name','d.brand','d.model','v.junked_at')->get();
        foreach($valuations as $r) {
            $specs=[$r->storage_gb===null ? null : $r->storage_gb.' GB', $r->memory_gb===null ? null : $r->memory_gb.' GB RAM',
                $r->colour, $r->condition_name ?? $r->condition];
            $items->push((object)['kind'=>'sell','id'=>$r->id,'title'=>trim($r->brand.' '.$r->model),
                'detail'=>implode(' · ',array_filter($specs,static fn($value)=>$value!==null && $value!=='')),'junked_at'=>$r->junked_at]);
        }
        // Category Junk is shared across Buy, Sell, Repairs and Accessories.
        // Reuse its existing protected Restore and Permanent Delete endpoints.
        $categories=DB::table('ra_category_junk as j')
            ->join('ra_catalog_categories as c',function($q){$q->on('c.id','=','j.category_id')->on('c.ra_shop_id','=','j.ra_shop_id');})
            ->leftJoin('ra_catalog_categories as parent',function($q){$q->on('parent.id','=','c.parent_id')->on('parent.ra_shop_id','=','c.ra_shop_id');})
            ->where('j.ra_shop_id',$shop)
            ->select('c.id','c.name','parent.name as parent_name','j.junked_at')->get();
        foreach($categories as $r)$items->push((object)[
            'kind'=>'categories','id'=>$r->id,'title'=>$r->name,
            'detail'=>$r->parent_name ? 'Subcategory of '.$r->parent_name : 'Top-level category',
            'junked_at'=>$r->junked_at
        ]);
        $counts=$items->countBy('kind');
        $kind=(string)$request->query('module','all');
        abort_unless(in_array($kind,['all','buy','repairs','accessories','sell','categories'],true),422);
        if($kind!=='all')$items=$items->filter(fn($i)=>$i->kind===$kind);
        $search=mb_strtolower(trim((string)$request->query('q','')));
        if($search!=='')$items=$items->filter(fn($i)=>str_contains(mb_strtolower($i->title.' '.$i->detail),$search));
        $items=$items->sortByDesc('junked_at')->values();
        return view('ra.catalog.universal_junk',[
            'items'=>$items,'counts'=>$counts,'kind'=>$kind,'search'=>$request->query('q',''),
            'canEdit'=>in_array($user->ra_role,['owner','manager'],true),
            'canPurge'=>$user->ra_role==='owner',
        ]);
    }
}
