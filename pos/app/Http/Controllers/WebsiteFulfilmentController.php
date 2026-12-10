<?php

namespace App\Http\Controllers;

use App\Services\WebsiteFulfilment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WebsiteFulfilmentController extends Controller
{
    private function shop(Request $request): int
    {
        $u=$request->user();
        abort_unless($u && !$u->trashed() && $u->ra_role==='owner' && $u->ra_status==='active'
            && DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$u->ra_shop_id;
    }
    private function branches(int $shop)
    {
        return DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',true)->whereNull('deleted_at');
    }
    public function index(Request $request)
    {
        $shop=$this->shop($request);
        $row=WebsiteFulfilment::settings($shop);
        $branches=$this->branches($shop)->orderBy('name')->pluck('name','id');
        $products=DB::table('ra_products')->where('ra_shop_id',$shop);
        $postage=$row?->postage_product_id?(clone $products)->where('id',$row->postage_product_id)->value('sku'):'';
        $skus=$row?(clone $products)->whereIn('id',WebsiteFulfilment::idList($row->products))->pluck('sku')->implode("\n"):'';
        $channels=WebsiteFulfilment::channels($row);
        $sellPostal=WebsiteFulfilment::sellPostal($row);
        return view('ra.website_fulfilment',compact('row','branches','postage','skus','channels','sellPostal'));
    }
    public function save(Request $request)
    {
        $shop=$this->shop($request);
        $data=$request->validate(['dispatch'=>'nullable|integer','enabled'=>'sometimes|accepted','free'=>'sometimes|accepted',
            'all'=>'sometimes|accepted','postage'=>'nullable|string|max:100','tariff'=>['nullable',\Illuminate\Validation\Rule::in(array_keys(WebsiteFulfilment::tariffs()))],'parcel_limit'=>'nullable|integer|min:1|max:150',
            'excluded'=>'nullable|string|max:1200','skus'=>'nullable|string|max:20000','trade_disabled'=>'sometimes|array|max:250',
            'trade_disabled.*'=>'integer|distinct','channels'=>'sometimes|accepted',
            'buy_collection'=>'sometimes|accepted','buy_standard'=>'sometimes|accepted','buy_payer'=>'nullable|in:customer,shop',
            'accessories_collection'=>'sometimes|accepted','accessories_standard'=>'sometimes|accepted','accessories_payer'=>'nullable|in:customer,shop',
            'sell_post'=>'sometimes|accepted','sell_payer'=>'nullable|in:customer,shop','sell_fee'=>'nullable|numeric|min:0|max:100',
            'sell_eta'=>'nullable|string|max:120','sell_branch'=>'nullable|integer']);
        $fail=fn($field,$message)=>throw ValidationException::withMessages([$field=>$message]);
        DB::transaction(function () use ($request,$data,$shop,$fail) {
            DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
            $branches=$this->branches($shop)->pluck('id')->map(fn($id)=>(int)$id)->all();
            $disabled=array_map('intval',$data['trade_disabled']??[]);
            $enabled=$request->boolean('enabled'); $free=$request->boolean('free'); $all=$request->boolean('all');
            $channelMethods=null;
            if ($request->boolean('channels')) {
                // Per-channel form: delivery is on when any channel offers Royal Mail; "free" only when every delivering channel is shop-paid.
                $channelMethods=[];
                foreach (WebsiteFulfilment::CHANNELS as $ch) $channelMethods[$ch]=['collection'=>$request->boolean($ch.'_collection'),
                    'standard'=>$request->boolean($ch.'_standard'),'payer'=>($data[$ch.'_payer']??'customer')==='shop'?'shop':'customer'];
                $delivering=array_filter($channelMethods,fn($c)=>$c['standard']);
                $enabled=$delivering!==[];
                $free=$enabled && collect($delivering)->every(fn($c)=>$c['payer']==='shop');
                if (!$channelMethods['buy']['collection'] && !$channelMethods['buy']['standard'] && !$channelMethods['accessories']['collection'] && !$channelMethods['accessories']['standard'])
                    $fail('channels','Offer at least one way for customers to get Buy or Accessories orders, or unpublish those products.');
            }
            $sellPostal=null;
            if ($request->boolean('channels')) {
                $sellOn=$request->boolean('sell_post'); $sellPayer=($data['sell_payer']??'shop')==='customer'?'customer':'shop';
                $sellFee=(int)round(((float)($data['sell_fee']??0))*100); $sellBranch=(int)($data['sell_branch']??0);
                if ($sellBranch && !in_array($sellBranch,$branches,true)) $fail('sell_branch','Choose an active branch in this shop to receive posted devices.');
                if ($sellOn && !$sellBranch && !in_array((int)($data['dispatch']??0),$branches,true)) $fail('sell_branch','Choose the branch that receives posted devices.');
                if ($sellOn && $sellPayer==='customer' && $sellFee<1) $fail('sell_fee','Enter the postage price the customer pays, or choose that the shop pays.');
                $sellPostal=['enabled'=>$sellOn,'payer'=>$sellPayer,'fee_pence'=>$sellFee,'eta'=>trim((string)($data['sell_eta']??'')),'branch'=>$sellBranch];
            }
            $branch=(int)($data['dispatch']??0);
            if (array_diff($disabled,$branches) || (($enabled || $branch) && !in_array($branch,$branches,true)))
                $fail('dispatch','Choose an active branch in this shop.');
            $products=DB::table('ra_products')->where('ra_shop_id',$shop)->where('is_active',true);
            $postage=null;
            if (!$free && filled($data['postage']??null)) {
                $postage=(clone $products)->where('sku',trim($data['postage']))->where('serialized',false)->where('publish_website',false)->value('id');
                if (!$postage) $fail('postage','Use a non-serialised postage charge SKU in this shop with website publishing off.');
            }
            $codes=array_values(array_unique(preg_split('/[\r\n,]+/',trim($data['skus']??''),-1,PREG_SPLIT_NO_EMPTY)));
            $ids=[];
            if (!$all && $codes) {
                $codes=array_values(array_unique(array_map('trim',$codes)));
                $ids=(clone $products)->whereIn('sku',$codes)->pluck('id')->map(fn($id)=>(int)$id)->all();
                if (count($ids)!==count($codes)) $fail('skus','Check the SKU list. Each SKU must be active in this shop.');
            }
            $areas=array_values(array_unique(preg_split('/[\s,]+/',strtoupper(trim($data['excluded']??'')),-1,PREG_SPLIT_NO_EMPTY)));
            foreach ($areas as $area) if (!preg_match('/^[A-Z]{1,2}(?:[0-9][0-9A-Z]?)?$/D',$area))
                $fail('excluded','Enter postcode areas or whole outward districts, for example BT or IV27.');
            $needsPostage=$channelMethods!==null ? collect($channelMethods)->contains(fn($c)=>$c['standard'] && $c['payer']==='customer') : !$free;
            if ($channelMethods!==null && !$needsPostage) $postage=null;
            if ($channelMethods!==null && $needsPostage && !$postage) $fail('postage','Customer-paid delivery needs the postage charge SKU.');
            if ($enabled && (($needsPostage && !$postage) || (!$all && !$ids) || !filled($data['tariff']??null)))
                $fail('enabled','Choose products, select the Royal Mail parcel tariff and select free delivery or a postage SKU.');
            DB::table('ra_website_fulfilment')->updateOrInsert(['ra_shop_id'=>$shop],['enabled'=>$enabled,'dispatch_branch_id'=>$branch?:null,
                'free_delivery'=>$free,'postage_product_id'=>$postage,'all_products'=>$all,'tariff'=>$data['tariff']??null,'parcel_limit'=>(int)($data['parcel_limit']??1),
                'excluded_areas'=>json_encode($areas),'products'=>json_encode($ids),'trade_disabled'=>json_encode($disabled),'updated_at'=>now()]
                + ($channelMethods!==null ? ['channel_methods'=>json_encode($channelMethods),'sell_postal'=>json_encode($sellPostal)] : []));
        },3);
        return back()->with('message','Website fulfilment settings saved.');
    }
}
