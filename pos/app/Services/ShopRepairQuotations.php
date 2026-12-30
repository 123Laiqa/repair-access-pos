<?php

namespace App\Services;

use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class ShopRepairQuotations
{
    public const OFFERS = 'ra_shop_quote_offers';
    public const REQUESTS = 'ra_shop_quote_requests';
    public const HIDDEN = 'ra_repair_web_hidden_models';

    public static function repairWebsiteEnabled(int $shop): bool
    {
        // Older active storefronts predate the website plan feature and per-journey switches.
        if (array_key_exists('retail-website', \App\Support\RaShopFeatures::DEFINITIONS) &&
            !\App\Support\RaShopFeatures::allows($shop, 'retail-website')) {
            return false;
        }
        if (!Schema::hasColumn('ra_shops','website_journeys')) {
            return true;
        }
        if (class_exists(WebsiteJourneys::class) && Schema::hasColumn('ra_shops','website_journeys_revision')) {
            return in_array('repair', WebsiteJourneys::settings($shop)['visible'], true);
        }
        $value=DB::table('ra_shops')->where('id',$shop)->value('website_journeys');
        return $value === null || in_array('repair', json_decode($value,true) ?: [],true);
    }

    public static function modelLabel(string $brand, string $model): string
    {
        $brand = trim($brand);
        $model = trim($model);
        if ($brand === '' || preg_match('/^'.preg_quote($brand,'/').'(?=$|[\s\/–—-])/iu', $model)) {
            return $model;
        }
        return trim($brand.' '.$model);
    }

    public static function hiddenModels(int $shop): array
    {
        if (!Schema::hasTable(self::HIDDEN)) {
            return [];
        }
        return array_fill_keys(DB::table(self::HIDDEN)->where('ra_shop_id', $shop)->pluck('device_id')->all(), true);
    }

    public static function guardModelRemoval(int $shop, int $id): void
    {
        if (Schema::hasTable(self::OFFERS) && DB::table(self::OFFERS)->where('ra_shop_id',$shop)->where('device_id',$id)->exists()) {
            throw ValidationException::withMessages(['model'=>'This model has quotation services. Use website visibility to hide it.']);
        }
    }

    public static function offers(int $shop): Builder
    {
        return DB::table(self::OFFERS.' as q')
            ->join('ra_catalog_devices as d', function ($join) {
                $join->on('d.id', '=', 'q.device_id')->on('d.ra_shop_id', '=', 'q.ra_shop_id');
            })
            ->join('ra_device_brands as b', function ($join) {
                $join->on('b.id', '=', 'd.device_brand_id')->on('b.ra_shop_id', '=', 'd.ra_shop_id')
                    ->on('b.device_type_id', '=', 'd.device_type_id');
            })
            ->join('ra_device_types as t', function ($join) {
                $join->on('t.id', '=', 'd.device_type_id')->on('t.ra_shop_id', '=', 'd.ra_shop_id');
            })
            ->where('q.ra_shop_id', $shop);
    }

    public static function publicOffers(int $shop): Builder
    {
        return self::offers($shop)->where('q.published', true)->where('d.active', true)
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from(self::HIDDEN.' as h')->whereColumn('h.ra_shop_id', 'q.ra_shop_id')
                    ->whereColumn('h.device_id', 'q.device_id');
            })->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('ra_repair_services as f')->whereColumn('f.ra_shop_id', 'q.ra_shop_id')
                    ->whereColumn('f.device_id', 'q.device_id')->whereColumn('f.repair_key', 'q.service_key')
                    ->where('f.is_active', true)->where(fn($match)=>$match->where('f.publish_website',true)->orWhere('q.web_quote_override',false));
            });
    }

    public static function addResolved(int $shop, array $rows, bool $publish): array
    {
        // Caller holds the shop lock. The source adapter supplies canonical, persisted shop device IDs.
        $existingFixed = DB::table('ra_repair_services')->where('ra_shop_id', $shop)
            ->get(['device_id','device_brand','device_model','repair_key']);
        $fixed = [];
        $legacy = [];
        foreach ($existingFixed as $r) {
            if ($r->device_id) {
                $fixed[$r->device_id][$r->repair_key] = true;
            } else {
                $legacy[Identity::textIdentity($r->device_brand, $r->device_model)][$r->repair_key] = true;
            }
        }
        $devices = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', true)
            ->get(['id','brand','model'])->keyBy('id');
        $existing = [];
        foreach (DB::table(self::OFFERS)->where('ra_shop_id', $shop)->get(['device_id', 'service_key']) as $r) {
            $existing[$r->device_id][$r->service_key] = true;
        }
        $added = 0;
        $matched = 0;
        $deferred = 0;
        foreach ($rows as $row) {
            $id = (int) $row['device_id'];
            $device = $devices->get($id);
            $key = Identity::key($row['service']);
            if (!$device || (int)$row['target_id'] !== $shop || $row['price_status'] !== 'quote' ||
                $device->model !== $row['model'] || $device->brand !== $row['brand'] ||
                isset($fixed[$id][$key]) || isset($legacy[Identity::textIdentity($device->brand, $device->model)][$key])) {
                $deferred++;
                continue;
            }
            if (isset($existing[$id][$key])) {
                $matched++;
                continue;
            }
            DB::table(self::OFFERS)->insert(['ra_shop_id'=>$shop,'device_id'=>$id,'service'=>$row['service'],
                'service_key'=>$key,'published'=>$publish,'created_at'=>now(),'updated_at'=>now()]);
            $existing[$id][$key] = true;
            $added++;
        }
        return compact('added','matched','deferred');
    }

    public static function manualOffer(int $shop, int $id, string $service, bool $publish, bool $replaceWebFixed): int
    {
        return DB::transaction(function () use ($shop,$id,$service,$publish,$replaceWebFixed) {
            DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->firstOrFail();
            $model = DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$id)->where('active',true)->lockForUpdate()->first();
            abort_unless($model,404);
            $name = trim($service);
            $key = Identity::key($name);
            if ($key === '' || mb_strlen($name)>160) throw ValidationException::withMessages(['service'=>'Enter a service name of up to 160 characters.']);
            $linked = DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('device_id',$id)->where('repair_key',$key);
            $rates = $linked->lockForUpdate()->pluck('id')->all();
            $legacyRows = DB::table('ra_repair_services')->where('ra_shop_id',$shop)->whereNull('device_id')->where('repair_key',$key)
                ->lockForUpdate()->get(['id','device_brand','device_model']);
            foreach ($legacyRows as $legacy) {
                if (Identity::textIdentity($legacy->device_brand,$legacy->device_model) !== Identity::textIdentity($model->brand,$model->model)) continue;
                if (Identity::catalogueDeviceId($shop,$model->brand,$model->model) !== $id) {
                    throw ValidationException::withMessages(['service'=>'Review the existing unlinked service for this model first.']);
                }
                $rates[] = (int)$legacy->id;
            }
            $catalogMatch = DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('device_id',$id)
                ->pluck('name')->contains(fn($value)=>Identity::key($value)===$key);
            if (($rates || $catalogMatch) && !($replaceWebFixed && $publish)) {
                throw ValidationException::withMessages(['service'=>'This service has a fixed rate. To offer quotations online, confirm both website choices.']);
            }
            if ($rates && $publish && $replaceWebFixed) {
                DB::table('ra_repair_services')->where('ra_shop_id',$shop)->whereIn('id',$rates)
                    ->where('publish_website',true)->update(['publish_website'=>false,'updated_at'=>now()]);
            }
            $lookup = DB::table(self::OFFERS)->where('ra_shop_id',$shop)->where('device_id',$id)->where('service_key',$key);
            $old = (clone $lookup)->lockForUpdate()->first();
            if ($old) {
                $lookup->update(['published'=>$publish,'web_quote_override'=>$replaceWebFixed && $publish,'updated_at'=>now()]);
                return (int)$old->id;
            }
            return (int)DB::table(self::OFFERS)->insertGetId(['ra_shop_id'=>$shop,'device_id'=>$id,'service'=>$name,
                'service_key'=>$key,'origin'=>'manual','web_quote_override'=>$replaceWebFixed && $publish,'published'=>$publish,
                'created_at'=>now(),'updated_at'=>now()]);
        },3);
    }

    public static function removeUnused(int $shop, int $id): void
    {
        DB::transaction(function () use ($shop,$id) {
            $row=DB::table(self::OFFERS)->where('id',$id)->where('ra_shop_id',$shop);
            abort_unless((clone $row)->lockForUpdate()->first(),404);
            if (DB::table(self::REQUESTS)->where('ra_shop_id',$shop)->where('offer_id',$id)->exists()) {
                throw ValidationException::withMessages(['service'=>'A customer has requested this service. Hide the service to retain enquiry history.']);
            }
            $row->delete();
        },3);
    }

    public static function fixedToPublish(int $shop, array $rows, array $plan): array
    {
        $mapping = [];
        foreach ($plan['models'] as $node) {
            if ($node['model_id'] > 0) {
                $mapping[implode("\0", [$node['category'],$node['brand'],$node['model']])] = (int)$node['model_id'];
            }
        }
        $source = [];
        foreach ($rows as $r) {
            $path = implode("\0", array_map([Identity::class,'key'], [$r['category'],$r['brand'],$r['model']]));
            if (!isset($mapping[$path]) || $r['price_status'] === 'model_only') { continue; }
            $k = $mapping[$path]."\0".Identity::key($r['service']);
            $variant = $r['price_status'].'|'.$r['pence'];
            $source[$k][$variant] = true;
        }
        $rates = DB::table('ra_repair_services as r')
            ->where('r.ra_shop_id',$shop)->where('r.is_active',true)->where('r.publish_website',false)
            ->whereNotIn('r.id', DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->select('repair_service_id'))
            ->get(['r.id','r.device_id','r.repair_key','r.price_pence']);
        $catalog = [];
        foreach (DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->get(['device_id','name','price_pence']) as $row) {
            $catalog[$row->device_id."\0".Identity::key($row->name)][] = (int)$row->price_pence;
        }
        $overrides = [];
        foreach (DB::table(self::OFFERS)->where('ra_shop_id',$shop)->where('web_quote_override',true)->get(['device_id','service_key']) as $offer) {
            $overrides[$offer->device_id."\0".$offer->service_key] = true;
        }
        $ids = [];
        foreach ($rates as $rate) {
            $k = $rate->device_id."\0".$rate->repair_key;
            $price = (int)$rate->price_pence;
            if (!isset($overrides[$k]) && ($catalog[$k] ?? []) === [$price] && array_keys($source[$k] ?? []) === ['fixed|'.$price]) {
                $ids[] = (int)$rate->id;
            }
        }
        sort($ids);
        return $ids;
    }

    public static function receive(int $shop, array $data, ?int $signedBranch = null): void
    {
        DB::transaction(function () use ($shop, $data, $signedBranch) {
            abort_if($signedBranch !== null && (int) $data['branch'] !== $signedBranch, 404);
            $branches = DB::table('ra_branches')->where('id', $data['branch'])->where('ra_shop_id', $shop)
                ->where('is_active', true)->whereNull('deleted_at');
            if ($signedBranch !== null) {
                \App\Support\RaPublicBranches::only($branches);
            }
            $branch = $branches->lockForUpdate()->first();
            abort_unless($branch, 404);
            $offer = self::publicOffers($shop)->where('q.id', $data['offer'])
                ->when(isset($data['model']), fn($query) => $query->where('q.device_id',$data['model']))
                ->lockForUpdate()
                ->first(['q.id','q.service','b.name as brand','d.model']);
            abort_unless($offer, 404);
            $record = ['ra_shop_id'=>$shop,'ra_branch_id'=>(int)$branch->id,'offer_id'=>(int)$offer->id,
                'request_key'=>$data['request_key'],'customer_name'=>trim($data['name']),
                'customer_email'=>trim($data['email']),'brand'=>$offer->brand,'model'=>$offer->model,
                'service'=>$offer->service,'message'=>trim($data['message'] ?? '')];
            $hasRequest = DB::table(self::REQUESTS)->where('ra_shop_id', $shop)->where('request_key', $data['request_key'])
                ->lockForUpdate()->first();
            if ($hasRequest) {
                foreach ($record as $field => $value) {
                    if ((string)$hasRequest->$field !== (string)$value) {
                        throw ValidationException::withMessages(['request_key'=>'Reload the form to send a different enquiry.']);
                    }
                }
                return;
            }
            DB::table(self::REQUESTS)->insert($record + ['created_at'=>now(), 'updated_at'=>now()]);
        }, 3);
    }
}
