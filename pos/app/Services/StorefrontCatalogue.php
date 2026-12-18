<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use App\Support\RaRepairServiceIdentity as Identity;
final class StorefrontCatalogue {
    /** Quote-only repairs are kept apart only while the repair price grid is switched on. */
    public static function askQuoteOn(): bool
    {
        return (bool) config('ra_pos_tools.repair_price_grid') && \Illuminate\Support\Facades\Schema::hasColumn('ra_repair_services', 'ask_quote');
    }

    /** "web" for the website, "app" for the customer app: the app uses its own price when one is set. */
    public static string $channel = 'web';
    /** 0125: shops can choose app items separately (ra_products.publish_app; null follows the website). */
    private static ?bool $appChoice = null;
    private static function appChoice(): bool { return self::$appChoice ??= \Illuminate\Support\Facades\Schema::hasColumn('ra_products','publish_app'); }
    public static function items(bool $allBranches = false, ?int $selectedBranch = null): array {
    // Existing clients receive the main branch unless they request a branch-aware catalogue.
    $shop = \App\Support\StorefrontTenant::shop();
    $branch = \App\Support\StorefrontTenant::branch();
    $available = DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()
        && DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)->where('is_active',1)->exists();
    if (!$available) throw new RuntimeException('Shop unavailable');
    $active = \App\Support\StorefrontTenant::branches()->pluck('id')->map(fn($id)=>(int)$id)->all();
    $branches = $allBranches ? $active : array_values(array_intersect([$selectedBranch ?? $branch], $active));
    $models = DB::table('ra_catalog_devices as m')->join('ra_device_types as t','m.device_type_id','=','t.id')
        ->join('ra_device_brands as b','m.device_brand_id','=','b.id')->where('m.active',1)
        ->where('m.ra_shop_id',$shop)->where('t.ra_shop_id',$shop)->where('b.ra_shop_id',$shop)
        ->whereColumn('b.device_type_id','t.id')->get(['m.id','m.model','m.device_type_id','m.device_brand_id','t.name as category','b.name as brand'])->keyBy('id');
    $stock = DB::table('ra_products as p')->join('ra_catalog_product_details as d','d.product_id','=','p.id')
        ->join('ra_stocks as s','s.ra_product_id','=','p.id')->join('ra_catalog_categories as c','c.id','=','d.category_id')
        ->when(self::$channel==='app' && self::appChoice(), fn($q)=>$q->whereRaw('COALESCE(p.publish_app, p.publish_website) = 1'), fn($q)=>$q->where('p.publish_website',1))->where('p.is_active',1)->where('c.active',1)
        ->whereIn('s.ra_branch_id',$branches)->whereIn('d.channel',['buy','accessories']);
    foreach (['p','c','s','d'] as $alias) $stock->where($alias.'.ra_shop_id',$shop);
    // Trade POS: a shop can keep app prices for approved trade accounts only (website price for everyone else).
    $appPrices = self::$channel==='app' && \App\Services\RaTradeBuyers::appPricesAllowed($shop);
    $items=[];
    $productRows=$stock->orderBy('p.id')->get(['p.*','d.channel','d.device_id','d.storage_gb','d.colour','d.condition','d.brand','c.name as category','s.quantity','s.ra_branch_id as stock_branch']);
    $links=DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->whereIn('product_id',$productRows->pluck('id'))->get(['product_id','device_id'])->groupBy('product_id');
    $reserved=DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches)
        ->where('status','reserved')->whereIn('ra_product_id',$productRows->pluck('id'))
        ->groupBy('ra_product_id','ra_branch_id')->selectRaw('ra_product_id, ra_branch_id, SUM(quantity) AS held')
        ->get()->keyBy(fn($r)=>$r->ra_product_id.':'.$r->ra_branch_id);
    $requestHolds=\App\Support\RaStockRequestHolds::byProductBranch((int)$shop,(array)$branches,$productRows->pluck('id')->all());
    foreach ($productRows->groupBy('id') as $rows) {
        $p = $rows->first();
        $branchStock = [];
        foreach ($rows as $row) {
            $held = ($reserved->get($row->id.':'.$row->stock_branch)->held ?? 0) + ($requestHolds[$row->id.':'.$row->stock_branch] ?? 0);
            $branchStock[(int)$row->stock_branch] = max(0,(int)$row->quantity-(int)$held);
        }
        $largest = max($branchStock);
        if (!$largest && !$allBranches) continue;
        $m=$models->get($p->device_id);
        if ($p->channel==='buy' && !$m) continue;
        $compat=$links->get($p->id,collect())->pluck('device_id');
        $items[]=['id'=>'stock-'.$p->id,'channel'=>$p->channel,'modelId'=>$m?(int)$m->id:null,'name'=>$p->name,'brand'=>$m->brand??$p->brand,'cat'=>$m->category??$p->category,'price'=>(($appPrices ? ($p->app_price_pence ?? null) : null) ?? $p->website_price_pence ?? $p->price_pence)/100,'stock'=>$largest,'branchStock'=>(object)$branchStock,'serialized'=>(bool)$p->serialized,'storage'=>$p->storage_gb?$p->storage_gb.'GB':'','colour'=>$p->colour,'grade'=>$p->condition,'compatibleDevices'=>$compat->map(fn($id)=>$models->get($id))->filter()->map(fn($device)=>[
            'id'=>(int)$device->id, 'name'=>$device->model, 'type'=>$device->category, 'brand'=>$device->brand,
        ])->values(),'universal'=>$compat->isEmpty(),'models'=>$compat->map(fn($id)=>$models->get($id)->model??null)->filter()->values()];
    }
    $services=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',1)->where('publish_website',true)
        ->whereNotIn('id',DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->select('repair_service_id'))
        ->orderBy('repair_name')->orderBy('id')->get(array_merge(['id','device_id','device_brand','device_model','repair_name','price_pence'], self::askQuoteOn() ? ['ask_quote'] : []));
    $bookingOffers=DB::table('ra_repair_booking_offers')->where('ra_shop_id',$shop)->get()->keyBy('device_id');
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
    $rules = BranchRepairRules::index($shop);
    $requirePositive = (self::$channel !== 'app') && (int)$shop === 1
        && DB::table('ra_shops')->where('id',$shop)->where('name','Phone Fix Zone')->exists();
    $webHidden = (self::$channel === 'app') ? [] : ShopRepairQuotations::hiddenModels($shop);
    foreach ($models as $m) {
        if (isset($webHidden[$m->id])) continue;
        $servicesForModel = [];
        $quotes = [];
        $askQuote = [];
        foreach ($byDevice[$m->id] ?? [] as $row) {
            // Repair price grid (RA_REPAIR_PRICE_GRID_ENABLED): quote-only repairs show as an "Ask for quote" card.
            if (!empty($row->ask_quote)) { $askQuote[] = $row->repair_name; continue; }
            $prices = BranchRepairRules::prices($rules,$m,$row,$branches);
            if ($requirePositive) {
                $prices = array_filter($prices, static fn($pence) => is_numeric($pence) && (int)$pence > 0);
            }
            if (!$prices) continue;
            $servicesForModel[] = [$row->repair_name,min($prices)/100,'wrench'];
            $quotes[$row->repair_name] = (object)$prices;
        }
        if (!$servicesForModel && !$askQuote) continue;
        $item = ['id'=>'repair-'.$m->id,'channel'=>'repair','repairOffers'=>array_values(RepairBookingOffers::forRow($bookingOffers->get($m->id))),'name'=>$m->model,'cat'=>$m->category,'brand'=>$m->brand,
            'services'=>$servicesForModel,'branchRepairPrices'=>(object)$quotes];
        if ($askQuote) $item['askQuote'] = $askQuote;
        $items[] = $item;
    }
    foreach (app(RaTradeConditions::class)->publishedOffers($shop) as $offer) {
        $items[] = self::tradeItem($offer);
    }
    // Trade website batch 2: parts catalogue (RA_TRADE_PARTS_SECTION_ENABLED, off by default). Parts already
    // shown under Buy or Accessories are not repeated.
    if (\App\Services\RaTradeWebsite::partsEnabled()) {
        $seen = array_flip(array_column($items, 'id'));
        foreach (\App\Services\RaTradeWebsite::partItems($shop, $branches) as $part) if (!isset($seen[$part['id']])) $items[] = $part;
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
