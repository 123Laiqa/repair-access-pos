<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use App\Support\RaRepairServiceIdentity as Identity;
final class StorefrontCatalogue {
    /** Quote-only repairs are kept apart only while the repair price grid, or the one price page, is switched on. */
    public static function askQuoteOn(): bool
    {
        return (config('ra_pos_tools.repair_price_grid') || \App\Services\Prices\RaPriceGrades::split((int) \App\Support\StorefrontTenant::shop())) && \Illuminate\Support\Facades\Schema::hasColumn('ra_repair_services', 'ask_quote');
    }

    /**
     * Phones for sale, and phones customers sell, that show "Ask for quote" instead of a price (one price page). They are never
     * in items(): no client can put them in a basket. Filled by items(), without a price.
     */
    public static array $quotes = [];
    /** Pictures the shop picked for its device types and brands (one price page). Filled by items(). */
    public static array $pictures = [];
    /** Accessory categories in the shop's order, once set up on the price page, and the phones they fit: ['list' => [['n', 'goes', 'subs']], 'phones' => [...]]. */
    public static array $accessories = [];
    /** True when items() came back in the order set on the price page. */
    public static bool $ordered = false;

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
    // One price page: hidden device types and brands are left out, and models come in the shop's own order.
    $place = null; self::$pictures = []; self::$ordered = false; self::$accessories = []; $acc = null;
    if (\App\Services\Prices\RaPriceModels::on((int)$shop)) {
        $place = \App\Services\RepairPrices\RaRepairPriceSheet::models((int)$shop)->pluck('id')->flip();
        $models = $models->filter(fn($m)=>isset($place[$m->id]))->sortBy(fn($m)=>$place[$m->id]);
        self::$ordered = true;
        self::$pictures = \App\Services\Prices\RaPriceModels::forWebsite((int)$shop);
        $acc = \App\Services\Prices\RaPriceAccessories::forWebsite((int)$shop);
    }
    $stock = DB::table('ra_products as p')->join('ra_catalog_product_details as d','d.product_id','=','p.id')
        ->join('ra_stocks as s','s.ra_product_id','=','p.id')->join('ra_catalog_categories as c','c.id','=','d.category_id')
        ->when(self::$channel==='app' && self::appChoice(), fn($q)=>$q->whereRaw('COALESCE(p.publish_app, p.publish_website) = 1'), fn($q)=>$q->where('p.publish_website',1))->where('p.is_active',1)->where('c.active',1)
        ->whereIn('s.ra_branch_id',$branches)->whereIn('d.channel',['buy','accessories']);
    foreach (['p','c','s','d'] as $alias) $stock->where($alias.'.ra_shop_id',$shop);
    // Trade POS: a shop can keep app prices for approved trade accounts only (website price for everyone else).
    $appPrices = self::$channel==='app' && \App\Services\RaTradeBuyers::appPricesAllowed($shop);
    $items=[]; self::$quotes=[]; $sorted=[];
    $words = \App\Services\Prices\RaPriceGrades::ownWords((int)$shop, 'buy');
    $grades = \App\Services\Prices\RaPriceGrades::split((int)$shop) ? collect(\App\Services\Prices\RaPriceGrades::columns((int)$shop, 'buy'))->flatMap(fn ($g) => [\App\Services\Prices\RaPriceGrades::fold($g['name']) => $g, \App\Services\Prices\RaPriceGrades::fold($g['label']) => $g]) : collect();
    $productRows=$stock->orderBy('p.id')->get(['p.*','d.channel','d.device_id','d.storage_gb','d.colour','d.condition','d.brand','d.category_id','c.name as category','s.quantity','s.ra_branch_id as stock_branch']);
    $links=DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->whereIn('product_id',$productRows->pluck('id'))->get(['product_id','device_id'])->groupBy('product_id');
    $reserved=DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches)
        ->where('status','reserved')->whereIn('ra_product_id',$productRows->pluck('id'))
        ->groupBy('ra_product_id','ra_branch_id')->selectRaw('ra_product_id, ra_branch_id, SUM(quantity) AS held')
        ->get()->keyBy(fn($r)=>$r->ra_product_id.':'.$r->ra_branch_id);
    $requestHolds=\App\Support\RaStockRequestHolds::byProductBranch((int)$shop,(array)$branches,$productRows->pluck('id')->all());
    // The phones there are accessories for, in the shop's order, for the website's "Your phone" filter.
    if ($acc) { $fits = $links->flatten(1)->pluck('device_id')->flip(); self::$accessories = ['list' => $acc['list'], 'phones' => $models->filter(fn($m)=>isset($fits[$m->id]))->map(fn($m)=>['id'=>(int)$m->id,'name'=>$m->model,'brand'=>$m->brand])->values()->all()]; }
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
        $item=['id'=>'stock-'.$p->id,'channel'=>$p->channel,'modelId'=>$m?(int)$m->id:null,'name'=>$p->name,'brand'=>$m->brand??$p->brand,'cat'=>$m->category??$p->category,'price'=>(($appPrices ? ($p->app_price_pence ?? null) : null) ?? $p->website_price_pence ?? $p->price_pence)/100,'stock'=>$largest,'branchStock'=>(object)$branchStock,'serialized'=>(bool)$p->serialized,'storage'=>$p->storage_gb?$p->storage_gb.'GB':'','colour'=>$p->colour,'grade'=>$p->condition,'compatibleDevices'=>$compat->map(fn($id)=>$models->get($id))->filter()->map(fn($device)=>[
            'id'=>(int)$device->id, 'name'=>$device->model, 'type'=>$device->category, 'brand'=>$device->brand,
        ])->values(),'universal'=>$compat->isEmpty(),'models'=>$compat->map(fn($id)=>$models->get($id)->model??null)->filter()->values()];
        // The grade in the shop's own name, with the words customers read for this brand or type.
        if ($p->channel==='buy' && $m && ($g = $grades->get(\App\Services\Prices\RaPriceGrades::fold($p->condition)))) {
            $item['grade'] = $g['label'];
            $item['gradeWords'] = $words["$m->device_type_id:$m->device_brand_id:{$g['id']}"] ?? $words["$m->device_type_id:0:{$g['id']}"] ?? $words["0:0:{$g['id']}"] ?? implode("\n", $g['lines']);
        }
        // Accessories set up on the price page: the category, then the type, and a case without models does not claim to fit every phone.
        if ($p->channel==='accessories' && ($a = $acc['by'][$p->category_id] ?? null)) {
            $item['cat'] = $a['n']; $item['type'] = $a['sub'];
            if ($a['goes']==='model' && $compat->isEmpty()) $item['universal'] = false;
            $sorted[$item['id']] = [$a['at'], $compat->map(fn($id)=>$place[$id] ?? PHP_INT_MAX)->min() ?? PHP_INT_MAX];
        }
        if (!empty($p->ask_quote) && ($p->channel==='buy' || $acc)) { unset($item['price']); if ($largest) self::$quotes[] = $item; continue; }
        $items[]=$item;
    }
    $services=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',1)->where('publish_website',true)
        ->whereNotIn('id',DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->select('repair_service_id'))
        ->orderBy('repair_name')->orderBy('id')->get(array_merge(['id','device_id','device_brand','device_model','repair_name','price_pence'], self::askQuoteOn() ? ['ask_quote'] : []));
    $bookingOffers=DB::table('ra_repair_booking_offers')->where('ra_shop_id',$shop)->get()->keyBy('device_id');
    $offerPrices=RepairBookingOffers::websitePrices((int)$shop);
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
        $item = ['id'=>'repair-'.$m->id,'channel'=>'repair']+RepairBookingOffers::forWebsite($bookingOffers->get($m->id),$offerPrices,$m->category,$m->model)+['name'=>$m->model,'cat'=>$m->category,'brand'=>$m->brand,
            'services'=>$servicesForModel,'branchRepairPrices'=>(object)$quotes];
        if ($askQuote) $item['askQuote'] = $askQuote;
        $items[] = $item;
    }
    $own = \App\Services\Prices\RaPriceGrades::ownWords((int)$shop, 'sell');
    foreach (app(RaTradeConditions::class)->publishedOffers($shop) as $offer) {
        if ($place !== null && !isset($place[$offer->device_id])) continue;
        if (empty($offer->ask_quote)) $items[] = self::tradeItem($offer, $own);
        else self::$quotes[] = array_diff_key(self::tradeItem($offer, $own), ['price' => 1, 'offerVersion' => 1]);
    }
    // Trade website batch 2: parts catalogue (RA_TRADE_PARTS_SECTION_ENABLED, off by default). Parts already
    // shown under Buy or Accessories are not repeated.
    if (\App\Services\RaTradeWebsite::partsEnabled()) {
        $seen = array_flip(array_column($items, 'id'));
        foreach (\App\Services\RaTradeWebsite::partItems($shop, $branches) as $part) if (!isset($seen[$part['id']])) $items[] = $part;
    }
    if ($place !== null) {
        $at = fn(array $x) => $place[(int)($x['modelId'] ?? ($x['channel']==='repair' ? substr($x['id'], 7) : 0))] ?? PHP_INT_MAX;
        $channels = array_flip(array_values(array_unique(array_column($items, 'channel'))));
        usort($items, fn($a,$b)=>[$channels[$a['channel']], $sorted[$a['id']] ?? [PHP_INT_MAX, $at($a)]] <=> [$channels[$b['channel']], $sorted[$b['id']] ?? [PHP_INT_MAX, $at($b)]]);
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
        $offer = reset($offers);
        $own = \App\Services\Prices\RaPriceGrades::ownWords((int)$shop, 'sell');
        return empty($offer->ask_quote) ? self::tradeItem($offer, $own) : null;
    }

    /** The words for this condition: the brand's, else the device type's, else the usual ones. */
    public static function bullets(object $offer, array $own): array
    {
        $c = $offer->trade_condition_id;
        $w = $own["$offer->model_type_id:$offer->model_brand_id:$c"] ?? $own["$offer->model_type_id:0:$c"] ?? null;
        return $w === null ? $offer->condition_bullets : array_values(array_filter(array_map('trim', explode("\n", $w)), 'strlen'));
    }

    private static function tradeItem(object $offer, array $own): array
    {
        $row = [
            'id'=>'sell-'.$offer->id, 'channel'=>'sell', 'modelId'=>(int)$offer->device_id,
            'name'=>$offer->model_name, 'brand'=>$offer->model_brand, 'cat'=>$offer->model_type,
            'storage'=>$offer->storage_gb===null ? '' : $offer->storage_gb.'GB',
            'memory'=>$offer->memory_gb===null ? '' : $offer->memory_gb.'GB',
            'colour'=>$offer->colour,
            'conditionId'=>(int)$offer->trade_condition_id, 'condition'=>$offer->condition_name,
            'conditionBullets'=>self::bullets($offer, $own), 'price'=>((int)$offer->offer_pence)/100,
        ];
        $row['offerVersion'] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
        // Existing app clients read this key as the condition. It is never a second selection.
        $row['grade'] = $row['condition'];
        return $row;
    }
}
