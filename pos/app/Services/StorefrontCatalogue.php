<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use App\Support\RaRepairServiceIdentity as Identity;
final class StorefrontCatalogue {
    /** "web" for the website, "app" for the customer app: the app uses its own price when one is set. */
    public static string $channel = 'web';
    public static function items(): array {
    // The shop comes from the website's domain; stock is the website's main branch.
    $shop = \App\Support\StorefrontTenant::shop();
    $branch = \App\Support\StorefrontTenant::branch();
    $available = DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()
        && DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)->where('is_active',1)->exists();
    if (!$available) throw new RuntimeException('Shop unavailable');
    $models = DB::table('ra_catalog_devices as m')->join('ra_device_types as t','m.device_type_id','=','t.id')
        ->join('ra_device_brands as b','m.device_brand_id','=','b.id')->where('m.active',1)
        ->where('m.ra_shop_id',$shop)->where('t.ra_shop_id',$shop)->where('b.ra_shop_id',$shop)
        ->whereColumn('b.device_type_id','t.id')->get(['m.id','m.model','t.name as category','b.name as brand'])->keyBy('id');
    $stock = DB::table('ra_products as p')->join('ra_catalog_product_details as d','d.product_id','=','p.id')
        ->join('ra_stocks as s','s.ra_product_id','=','p.id')->join('ra_catalog_categories as c','c.id','=','d.category_id')
        ->where('p.publish_website',1)->where('p.is_active',1)->where('c.active',1)
        ->where('s.ra_branch_id',$branch)->where('s.quantity','>',0)->whereIn('d.channel',['buy','accessories']);
    foreach (['p','c','s','d'] as $alias) $stock->where($alias.'.ra_shop_id',$shop);
    $items=[];
    $productRows=$stock->orderBy('p.id')->get(['p.*','d.channel','d.device_id','d.storage_gb','d.colour','d.condition','d.brand','c.name as category','s.quantity']);
    $links=DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->whereIn('product_id',$productRows->pluck('id'))->get(['product_id','device_id'])->groupBy('product_id');
    $reserved=DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
        ->where('status','reserved')->whereIn('ra_product_id',$productRows->pluck('id'))->groupBy('ra_product_id')
        ->selectRaw('ra_product_id, SUM(quantity) AS held')->pluck('held','ra_product_id');
    foreach($productRows as $p){
        $p->quantity-=(int)$reserved->get($p->id,0);
        if($p->quantity<=0) continue;
        $m=$models->get($p->device_id);
        if ($p->channel==='buy' && !$m) continue;
        $compat=$links->get($p->id,collect())->pluck('device_id');
        $items[]=['id'=>'stock-'.$p->id,'channel'=>$p->channel,'name'=>$p->name,'brand'=>$m->brand??$p->brand,'cat'=>$m->category??$p->category,'price'=>((self::$channel==='app' ? ($p->app_price_pence ?? null) : null) ?? $p->website_price_pence ?? $p->price_pence)/100,'stock'=>(int)$p->quantity,'storage'=>$p->storage_gb?$p->storage_gb.'GB':'','colour'=>$p->colour,'grade'=>$p->condition,'compatibleDevices'=>$compat->map(fn($id)=>$models->get($id))->filter()->map(fn($device)=>[
            'id'=>(int)$device->id, 'name'=>$device->model, 'type'=>$device->category, 'brand'=>$device->brand,
        ])->values(),'universal'=>$compat->isEmpty(),'models'=>$compat->map(fn($id)=>$models->get($id)->model??null)->filter()->values()];
    }
    $services=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',1)->where('publish_website',true)
        ->whereNotIn('id',DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->select('repair_service_id'))
        ->orderBy('repair_name')->get(['device_id','device_brand','device_model','repair_name','price_pence']);
    $legacyMap=[];
    if ($services->contains(fn($row)=>$row->device_id===null)) {
        foreach(DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->get(['id','brand','model']) as $device) {
            $label=Identity::textIdentity($device->brand,$device->model);
            $legacyMap[$label]=array_key_exists($label,$legacyMap)?null:$device->id;
        }
    }
    $byDevice=[];
    foreach ($services as $service) {
        $id=$service->device_id??($legacyMap[Identity::textIdentity($service->device_brand,$service->device_model)]??null);
        if (!$id || !$models->has($id)) continue;
        $name=Identity::key($service->repair_name);
        if (!isset($byDevice[$id][$name]) || $service->device_id!==null) $byDevice[$id][$name]=$service;
    }
    foreach ($models as $m) {
        $rows=collect($byDevice[$m->id]??[]);
        if ($rows->isEmpty()) continue;
        $items[]=['id'=>'repair-'.$m->id,'channel'=>'repair','name'=>$m->model,'cat'=>$m->category,'brand'=>$m->brand,'services'=>$rows->map(fn($r)=>[$r->repair_name,$r->price_pence/100,'wrench'])->values()];
    }
    foreach (app(RaTradeConditions::class)->publishedOffers($shop) as $offer) {
        $items[] = self::tradeItem($offer);
    }
    return $items;
}

    /** Recheck the exact priced option inside the intake transaction. */
    public static function selectedTradeOffer(string $publicId): ?array
    {
        if (!preg_match('/^sell-([1-9][0-9]{0,17})$/D', $publicId, $matches)) return null;
        $shop = StorefrontRequests::shop();
        $offers = app(RaTradeConditions::class)->publishedOffers($shop, (int)$matches[1], true);
        if (!$offers || !DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()
            || !DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',StorefrontRequests::branch())->where('is_active',true)->exists()) {
            return null;
        }
        return self::tradeItem(reset($offers));
    }

    private static function tradeItem(object $offer): array
    {
        $row = [
            'id'=>'sell-'.$offer->id, 'channel'=>'sell', 'modelId'=>(int)$offer->device_id,
            'name'=>$offer->model_name, 'brand'=>$offer->model_brand, 'cat'=>$offer->model_type,
            'storage'=>$offer->storage_gb===null ? '' : $offer->storage_gb.'GB',
            'memory'=>$offer->memory_gb===null ? '' : $offer->memory_gb.'GB',
            'colour'=>$offer->colour,
            'conditionId'=>(int)$offer->trade_condition_id, 'condition'=>$offer->condition_name,
            'conditionBullets'=>$offer->condition_bullets, 'price'=>((int)$offer->offer_pence)/100,
        ];
        $row['offerVersion'] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
        // Existing app clients read this key as the condition. It is never a second selection.
        $row['grade'] = $row['condition'];
        return $row;
    }
}
