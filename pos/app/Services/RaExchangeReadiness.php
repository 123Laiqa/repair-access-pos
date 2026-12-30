<?php

namespace App\Services;

use App\Support\RaPublicBranches;
use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fixed pilot. No controller, stock mutation, account provisioning or provider call. */
final class RaExchangeReadiness
{
    public const BRANCH = 4;
    private const TABLES = [
        'ra_sale_extras','ra_trade_accounts','ra_account_entries','ra_account_money',
        'ra_phone_batches','ra_phone_batch_adds','ra_phone_returns','ra_phone_products',
        'ra_serial_units','ra_unit_events','ra_unit_details','ra_unit_costs','ra_po_suppliers',
        'ra_products','ra_stocks','ra_stock_movements','ra_sales','ra_payments',
        'ra_retail_sale_documents','ra_stripe_stock_reservations','ra_accessory_model_links',
    ];

    public static function missingTables(): array
    {
        return array_values(array_diff(self::TABLES, Schema::getTableListing(null,false)));
    }

    // The release CLI has no signed customer request. Validate the exact configured
    // profile here. Customer routes must still pass enabledFor() and eligible().
    public static function configuredPostcodes(): bool
    {
        $raw = (string)config('ra_postcode.local_shops');
        return config('ra_postcode.local_enabled') === true && ($raw === '3'
            || in_array(3, RaLocalPostcodeLookup::testwebProfile($raw) ?? [], true));
    }

    public static function bound(): bool
    {
        $host = RaPilotExchange::HOST;
        $sites = DB::table('ra_frontend_sites')->where('host',$host);
        $domains = DB::table('ra_storefront_domains')->where('domain',$host);
        return $host === 'testweb.phonelabs.co.uk' && $sites->count() === 1 && $domains->count() === 1
            && $sites->where('ra_shop_id',3)->where('default_branch_id',self::BRANCH)
                ->where('status','active')->where('storefront_enabled',true)->where('preview_only',false)->exists()
            && $domains->where('ra_shop_id',3)->where('default_branch_id',self::BRANCH)->exists()
            && DB::table('ra_shops')->where('id',3)->where('status','approved')->exists()
            && RaPublicBranches::only(DB::table('ra_branches')->where('id',self::BRANCH)
                ->where('ra_shop_id',3)->where('is_active',true)->whereNull('deleted_at'))->exists();
    }

    /** Only for exchange services. Never makes PhoneTrade::for() or Accounts::on() true. */
    public static function authorized(int $shop): bool
    {
        if ($shop !== 3 || !config('ra_financial.actions_enabled')) return false;
        if (RaPilotExchange::mode() === 'test') return Phones\Accounts::on(3);
        return config('ra_exchange.posting') === true && config('ra_exchange.reconcile') === true
            && config('ra_stripe.checkout_enabled') && self::bound() && !self::missingTables();
    }

    /**
     * Explain the first exclusion per shop-3 valuation without changing eligibility.
     * The production selectors, not this report, decide what customers can buy.
     */
    private static function sellCounts(\Illuminate\Support\Collection $offers): array
    {
        $conditions = app(RaTradeConditions::class);
        $definitions = collect($conditions->definitions(3))->keyBy('id');
        $published = collect($conditions->publishedOffers(3))->keyBy('id');
        $visible = $offers->keyBy('id');
        $models = DB::table('ra_catalog_devices as m')
            ->join('ra_device_types as t',fn($j) => $j->on('t.id','=','m.device_type_id')->on('t.ra_shop_id','=','m.ra_shop_id'))
            ->join('ra_device_brands as b',fn($j) => $j->on('b.id','=','m.device_brand_id')
                ->on('b.ra_shop_id','=','m.ra_shop_id')->on('b.device_type_id','=','t.id'))
            ->where('m.ra_shop_id',3)->where('m.active',true)
            ->get(['m.id','t.id as type_id','b.id as brand_id'])->keyBy('id');
        $counts = [];
        foreach (DB::table('ra_sell_valuations')->where('ra_shop_id',3)->get() as $v) {
            $model = $models->get($v->device_id);
            $condition = $definitions->get($v->trade_condition_id);
            $reason = match (true) {
                !$v->active => 'inactive',
                !$v->publish_website => 'unpublished',
                $v->junked_at !== null => 'junked',
                $v->condition_replacement_id !== null => 'replaced',
                $v->condition_review !== null => 'pending_review',
                !$v->trade_condition_id || $v->condition_variant_key === null => 'missing_mapping',
                !$model => 'inactive_or_unlinked_model',
                !$condition || !$condition['active'] => 'inactive_or_missing_condition',
                !$conditions->matches($condition,$model) => 'condition_out_of_scope',
                (int)$v->offer_pence <= 0 => 'no_positive_price',
                !hash_equals($conditions->variantKey((int)$v->device_id,(int)$v->trade_condition_id,(array)$v),
                    $v->condition_variant_key) => 'stale_variant_key',
                !$published->has($v->id) => 'blocked_by_variant_review',
                !empty($v->ask_quote) => 'quote_only',
                !$visible->has('sell-'.$v->id) => 'hidden_by_catalogue',
                default => 'priced',
            };
            $counts[$reason] = ($counts[$reason] ?? 0) + 1;
        }
        ksort($counts);
        return $counts;
    }

    /** Read-only CLI projection of the same branch catalogue consumed at reservation. */
    public static function catalogue(bool $explain = false): array
    {
        if (!app()->runningInConsole() || !self::bound()) throw new \RuntimeException('Invalid pilot binding.');
        try {
            // Dedicated signed sites are intentionally excluded from generic domain resolution.
            // Use the validated site's public branch only for this CLI catalogue projection.
            StorefrontTenant::use(3,self::BRANCH,RaPilotExchange::HOST);
            $settings = WebsiteFulfilment::settings(3);
            $rules = WebsiteFulfilment::channels($settings);
            $accepts = !in_array(self::BRANCH, WebsiteFulfilment::idList($settings->trade_disabled ?? null),true);
            $items = collect(StorefrontCatalogue::items(false,self::BRANCH));
            $offers = $items->filter(fn($p) => $p['channel'] === 'sell' && $p['price'] > 0
                && !empty($p['conditionId']) && !empty($p['offerVersion']));
            $serials = DB::table('ra_serial_units')->where('ra_shop_id',3)->where('ra_branch_id',self::BRANCH)
                ->where('status','in_stock')->where('serial','<>','')->distinct()->pluck('ra_product_id')->flip();
            $available = $items->filter(fn($p) => !empty($rules[$p['channel']]['collection'])
                && $p['price'] > 0 && $p['stock'] > 0 && (!$p['serialized'] || $serials->has((int)substr($p['id'],6))));
            $devices = $available->where('channel','buy')->whereNotNull('modelId');
            $models = $devices->pluck('modelId')->all();
            $extras = $available->where('channel','accessories')->filter(fn($p) =>
                array_intersect($models,collect($p['compatibleDevices'])->pluck('id')->all()));
            return ($explain ? ['valuation_counts'=>self::sellCounts($offers)] : []) + ['trade_accepted'=>$accepts,'priced_sell_offers'=>$offers->count(),
                'collectable_devices'=>$devices->count(),'linked_accessories'=>$extras->count(),
                'basket_possible'=>$accepts && $offers->isNotEmpty() && $devices->isNotEmpty()];
        } finally {
            StorefrontTenant::reset();
        }
    }
}
